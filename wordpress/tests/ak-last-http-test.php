<?php
/**
 * HTTP-Test 1.0.26 (Ivo 23.12., Punkte 1 und 2): Konfigurator einer Waffe (?waffe=) als Gast über einen laufenden
 * Webserver (gleiche Datenbank wie AK_WP_LOAD), Entscheid vor der ersten Ausgabe (AK_Frontend::early_weapon):
 *  - Sperre frei, kein Stand: 200, Konfigurator gerechnet, Sicherung ak_opt_db_<id> geschrieben, Sperre wieder frei.
 *  - Sperre belegt, Transient weg (APCu-Leerung), aktuelle Sicherung: 200 aus der Sicherung, ohne no-cache.
 *  - Sperre belegt, nur veralteter Stand: 200 mit letztem Stand und no-cache (nicht in den Seiten-Cache).
 *  - Sperre belegt, kein Stand: nach rund 3 s Warten Hinweisseite mit 503, Retry-After: 5, noindex, no-cache, nichts
 *    gespeichert (vorher rechnete jede gleichzeitige Anfrage selbst).
 *  - dasselbe mit klassischem Theme ohne Ausgabepuffer (?akflush=1, MU-Plugin wie ak-hinweis-test.php).
 *
 * NUR Testumgebung (setzt Sperren, löscht gespeicherte Stände, erhöht ak_cache_ver, wechselt kurz das Theme):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php AK_TEST_URL=http://localhost:8899/konfigurator/ php wordpress/tests/ak-last-http-test.php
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

function clear_state( $w ) {
	delete_transient( 'ak_opt_' . $w );
	AK_Data::delete_stored_options( $w );
}
function is_config( $body ) {
	return false !== strpos( $body, 'class="ak-config"' ) && false === strpos( $body, 'ak-picker-wait' );
}

// Waffe mit Auswahl (nicht leer), als Gast sichtbar.
wp_set_current_user( 0 );
$weapon = 0;
foreach ( AK_Frontend::weapons() as $w ) {
	if ( AK_Data::sellable( $w ) && ! AK_Data::options_empty( AK_Data::options_for_weapon( $w ) ) ) {
		$weapon = (int) $w;
		break;
	}
}
check( 'Testwaffe gefunden', $weapon > 0, true );
$mu = WPMU_PLUGIN_DIR . '/ak-test-ohne-puffer.php';
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents( $mu, "<?php\n// Nur Test (ak-last-http-test.php): ohne Ausgabepuffer wie ein klassisches Theme mit output_buffering=0.\nadd_action( 'wp_head', function () { if ( isset( \$_GET['akflush'] ) ) { while ( ob_get_level() ) { ob_end_flush(); } flush(); } }, 0 );\n" );
$theme0 = get_stylesheet();
$lock   = 'ak_lock_' . $weapon;
$base   = add_query_arg( 'waffe', $weapon, $url );
foreach ( array( array( $theme0, $base ), array( 'twentytwentyone', add_query_arg( 'akflush', '1', $base ) ) ) as $run ) {
	list( $theme, $u ) = $run;
	if ( get_stylesheet() !== $theme ) {
		switch_theme( $theme );
	}
	$t = ' (' . $theme . ( false !== strpos( $u, 'akflush' ) ? ', ohne Puffer' : '' ) . ')';
	AK_Data::release_lock( $lock );

	// Frei, kein Stand: diese Anfrage rechnet vor der Ausgabe und speichert (Transient und Sicherung).
	clear_state( $weapon );
	list( $code, $h, $body ) = get( $u );
	check( 'frei, ohne Stand: 200' . $t, $code, 200 );
	check( 'frei: Konfigurator' . $t, is_config( $body ), true );
	check( 'frei: kein no-cache' . $t, nocache( $h ), false );
	check( 'frei: Sicherung geschrieben' . $t, AK_Data::entry_fresh( AK_Data::stored_options( $weapon ), opt( 'ak_cache_ver' ) ), true );
	check( 'frei: Sperre wieder frei' . $t, AK_Data::try_lock( $lock, 60 ), true );
	$ref = $body;

	// Sperre belegt (try_lock oben), Transient weg (APCu geleert), Sicherung aktuell: gleiche Seite aus der Sicherung.
	delete_transient( 'ak_opt_' . $weapon );
	$t0                      = microtime( true );
	list( $code, $h, $body ) = get( $u );
	check( 'Sicherung + gesperrt: 200' . $t, $code, 200 );
	check( 'Sicherung + gesperrt: gleiche Konfiguration' . $t, preg_match( '#class="ak-config">.*?</script>#s', $body, $a ) && preg_match( '#class="ak-config">.*?</script>#s', $ref, $b ) && $a[0] === $b[0], true );
	check( 'Sicherung + gesperrt: ohne Warten' . $t, microtime( true ) - $t0 < 2.5, true );
	check( 'Sicherung + gesperrt: kein no-cache' . $t, nocache( $h ), false );

	// Sperre belegt, nur veralteter Stand (Teil geändert: ak_cache_ver +1): letzter Stand mit no-cache.
	update_option( 'ak_cache_ver', (int) opt( 'ak_cache_ver' ) + 1, false );
	delete_transient( 'ak_opt_' . $weapon );
	list( $code, $h, $body ) = get( $u );
	check( 'veraltet + gesperrt: 200' . $t, $code, 200 );
	check( 'veraltet + gesperrt: letzter Stand' . $t, is_config( $body ), true );
	check( 'veraltet + gesperrt: no-cache' . $t, nocache( $h ), true );
	check( 'veraltet + gesperrt: kein noindex' . $t, isset( $h['x-robots-tag'] ), false );

	// Sperre belegt, kein Stand: nach kurzem Warten Hinweisseite mit 503.
	clear_state( $weapon );
	$t0                      = microtime( true );
	list( $code, $h, $body ) = get( $u );
	$dt                      = microtime( true ) - $t0;
	check( 'ohne Stand + gesperrt: 503' . $t, $code, 503 );
	check( 'ohne Stand + gesperrt: rund 3 s gewartet' . $t, $dt > 2.8 && $dt < 8, true );
	check( 'ohne Stand + gesperrt: Retry-After 5' . $t, $h['retry-after'] ?? '', '5' );
	check( 'ohne Stand + gesperrt: X-Robots-Tag noindex' . $t, false !== strpos( $h['x-robots-tag'] ?? '', 'noindex' ), true );
	check( 'ohne Stand + gesperrt: Meta noindex' . $t, (bool) preg_match( '/<meta name=[\'"]robots[\'"] content=[\'"][^\'"]*noindex/', $body ), true );
	check( 'ohne Stand + gesperrt: no-cache' . $t, nocache( $h ), true );
	check( 'ohne Stand + gesperrt: Hinweis' . $t, false !== strpos( $body, 'wird gerade vorbereitet' ), true );
	check( 'ohne Stand + gesperrt: nicht mitgerechnet' . $t, null === AK_Data::stored_options( $weapon ) && false === get_transient( 'ak_opt_' . $weapon ), true );
	check( 'ohne Stand + gesperrt: fremde Sperre bleibt' . $t, false === AK_Data::try_lock( $lock, 60 ), true );
	AK_Data::release_lock( $lock );
}
if ( get_stylesheet() !== $theme0 ) {
	switch_theme( $theme0 );
}
unlink( $mu );
AK_Data::release_lock( $lock );
echo $fail ? "\n$fail von $n Prüfungen fehlgeschlagen.\n" : "\nAlle $n Prüfungen bestanden.\n";
exit( $fail ? 1 : 0 );
