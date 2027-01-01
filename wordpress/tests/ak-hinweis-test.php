<?php
/**
 * HTTP-Test Hinweisseite der Waffenauswahl (ab 1.0.23, Ivo H5 und H6). Ruft /konfigurator/ als Gast über einen
 * laufenden Webserver auf (gleiche Datenbank wie AK_WP_LOAD) und prüft Statuscode und Header:
 *  - H5: Kein gespeicherter Stand und eine andere Anfrage rechnet (Sperre belegt) → 503, Retry-After: 5, noindex
 *    (Header X-Robots-Tag und Meta-Tag), no-cache.
 *  - Veralteter Stand und Sperre belegt → 200 mit letztem Stand und no-cache.
 *  - Sperre frei → 200, Stand wird gerechnet und gespeichert, ohne no-cache.
 *  - H6: dasselbe mit einem klassischen Theme ohne Ausgabepuffer (Entscheid vor der ersten Ausgabe, template_redirect).
 *    Ohne Puffer: Der Test legt dafür kurz das MU-Plugin ak-test-ohne-puffer.php an, das bei ?akflush=1 vor wp_head alle
 *    Ausgabepuffer schliesst (lokal puffern php -S und WordPress sonst, dann kämen die Header auch zu spät noch an).
 *
 * NUR Testumgebung (setzt Sperren, löscht den gespeicherten Stand, wechselt kurz das Theme):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php AK_TEST_URL=http://localhost:8899/konfigurator/ php wordpress/tests/ak-hinweis-test.php
 * Ohne AK_WP_LOAD oder AK_TEST_URL wird der Test übersprungen.
 */

$load = getenv( 'AK_WP_LOAD' );
$url  = getenv( 'AK_TEST_URL' );
require_once __DIR__ . '/live-guard.php'; // Live-Sperre (Pascal 02.01.2027): nie ungefragt gegen armatum.ch
ak_live_guard( (string) $url );
if ( ! $load || ! file_exists( $load ) || ! $url ) {
	echo "Übersprungen: AK_WP_LOAD und AK_TEST_URL (laufender Webserver der Testumgebung) nötig.\n";
	exit( 0 );
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require $load;

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . json_encode( $want ) . "\n  erhalten: " . json_encode( $got ) . "\n";
	}
}
/** GET als Gast: array( Status, Header (klein, letzter Wert), Body ). */
function get( $url ) {
	$h  = array();
	$ch = curl_init( $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'nc=' . wp_rand() );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 120,
			CURLOPT_HEADERFUNCTION => function ( $c, $line ) use ( &$h ) {
				if ( false !== strpos( $line, ':' ) ) {
					list( $k, $v ) = explode( ':', $line, 2 );
					$h[ strtolower( trim( $k ) ) ] = trim( $v );
				}
				return strlen( $line );
			},
		)
	);
	$body = (string) curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	curl_close( $ch );
	return array( $code, $h, $body );
}
function opt( $name ) {
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	return get_option( $name );
}
function nocache( $h ) {
	return false !== strpos( $h['cache-control'] ?? '', 'no-cache' );
}

$mu = WPMU_PLUGIN_DIR . '/ak-test-ohne-puffer.php';
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents( $mu, "<?php\n// Nur Test (ak-hinweis-test.php): ohne Ausgabepuffer wie ein klassisches Theme mit output_buffering=0.\nadd_action( 'wp_head', function () { if ( isset( \$_GET['akflush'] ) ) { while ( ob_get_level() ) { ob_end_flush(); } flush(); } }, 0 );\n" );
$theme0 = get_stylesheet();
$lock   = AK_Frontend::picker_lock( 'g' );
$keep   = opt( 'ak_picker_html_g' );
foreach ( array( array( $theme0, $url ), array( 'twentytwentyone', add_query_arg( 'akflush', '1', $url ) ) ) as $run ) {
	list( $theme, $url ) = $run;
	if ( get_stylesheet() !== $theme ) {
		switch_theme( $theme );
	}
	$t = ' (' . $theme . ( false !== strpos( $url, 'akflush' ) ? ', ohne Puffer' : '' ) . ')';
	AK_Data::release_lock( $lock );

	// Frei, kein Stand: diese Anfrage rechnet (vor der Ausgabe) und speichert.
	delete_option( 'ak_picker_html_g' );
	list( $code, $h, $body ) = get( $url );
	check( 'frei, ohne Stand: 200' . $t, $code, 200 );
	check( 'frei: Waffenauswahl' . $t, false !== strpos( $body, 'ak-weapon-card' ) && false === strpos( $body, 'ak-picker-wait' ), true );
	check( 'frei: kein no-cache' . $t, nocache( $h ), false );
	check( 'frei: Stand gespeichert' . $t, is_array( opt( 'ak_picker_html_g' ) ), true );
	check( 'frei: Sperre wieder frei' . $t, AK_Data::try_lock( $lock, 60 ), true );

	// Sperre belegt (try_lock oben), Stand veraltet: letzter Stand mit no-cache.
	$hit      = opt( 'ak_picker_html_g' );
	$hit['k'] = 'veraltet';
	update_option( 'ak_picker_html_g', $hit, false );
	list( $code, $h, $body ) = get( $url );
	check( 'veraltet + gesperrt: 200' . $t, $code, 200 );
	check( 'veraltet + gesperrt: letzter Stand' . $t, false !== strpos( $body, 'ak-weapon-card' ), true );
	check( 'veraltet + gesperrt: no-cache (H6)' . $t, nocache( $h ), true );
	check( 'veraltet + gesperrt: kein noindex' . $t, isset( $h['x-robots-tag'] ), false );

	// Sperre belegt, kein Stand: Hinweisseite mit 503 (H5).
	delete_option( 'ak_picker_html_g' );
	list( $code, $h, $body ) = get( $url );
	check( 'ohne Stand + gesperrt: 503 (H5)' . $t, $code, 503 );
	check( 'ohne Stand + gesperrt: Retry-After 5' . $t, $h['retry-after'] ?? '', '5' );
	check( 'ohne Stand + gesperrt: X-Robots-Tag noindex' . $t, false !== strpos( $h['x-robots-tag'] ?? '', 'noindex' ), true );
	check( 'ohne Stand + gesperrt: Meta noindex' . $t, (bool) preg_match( '/<meta name=[\'"]robots[\'"] content=[\'"][^\'"]*noindex/', $body ), true );
	check( 'ohne Stand + gesperrt: no-cache (H6)' . $t, nocache( $h ), true );
	check( 'ohne Stand + gesperrt: Hinweis' . $t, false !== strpos( $body, 'ak-picker-wait' ), true );
	check( 'ohne Stand + gesperrt: kein Neubau' . $t, opt( 'ak_picker_html_g' ), false );
	AK_Data::release_lock( $lock );
}
if ( get_stylesheet() !== $theme0 ) {
	switch_theme( $theme0 );
}
unlink( $mu );
AK_Data::release_lock( $lock );
if ( is_array( $keep ) ) {
	update_option( 'ak_picker_html_g', $keep, false );
}
echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
