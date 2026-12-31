<?php
/**
 * Test GA4-Messung im Konfigurator (ab 1.0.28, Abbruch-Analyse 31.12.): konfigurator_preis_gesehen,
 * konfigurator_erwerb_details, konfigurator_kaufablauf und waffe_name in komponente_gewaehlt.
 * Baut die Testseite aus ak-mobile/gen.php (Platzhalter-WP, echte konfigurator.js) und prüft im Browser (Playwright).
 * Aufruf aus dem Repo-Stamm: php wordpress/tests/ak-messung-test.php
 * Ohne node/Playwright wird der Browserteil übersprungen (Meldung), die statischen Prüfungen laufen immer.
 */
$root   = dirname( __DIR__, 2 );
$plugin = $root . '/wordpress/armatum-konfigurator';
$js     = (string) file_get_contents( $plugin . '/assets/konfigurator.js' );
$fail   = 0;
$n      = 0;
function check( $name, $ok ) {
	global $fail, $n;
	$n++;
	if ( ! $ok ) {
		$fail++;
		echo "FEHLER $name\n";
	}
}
check( 'JS: initMessung im Konstruktor', false !== strpos( $js, 'this.initMessung();' ) );
check( 'JS: konfigurator_preis_gesehen', false !== strpos( $js, "track('konfigurator_preis_gesehen'" ) );
check( 'JS: konfigurator_erwerb_details', false !== strpos( $js, "track('konfigurator_erwerb_details'" ) );
check( 'JS: konfigurator_kaufablauf', 2 === substr_count( $js, "track('konfigurator_kaufablauf'" ) );
check( 'JS: komponente_gewaehlt mit waffe_name', 1 === preg_match( "/track\('komponente_gewaehlt',\s*\{[^}]*waffe_name:/s", $js ) );
check( 'JS: keine Personendaten in den neuen Ereignissen', 0 === preg_match( "/konfigurator_(preis_gesehen|erwerb_details|kaufablauf)[^;]*(email|name:\s*\\\$|tel)/", $js ) );

$tmp  = sys_get_temp_dir() . '/ak-messung-' . getmypid();
@mkdir( $tmp );
$html = $tmp . '/seite.html';
$out  = array();
$rc   = 0;
exec( 'cd ' . escapeshellarg( $tmp ) . ' && php ' . escapeshellarg( $root . '/wordpress/tests/ak-mobile/gen.php' ) . ' ' . escapeshellarg( $plugin ) . ' ' . escapeshellarg( $html ) . ' 1 2>&1', $out, $rc );
check( 'Testseite gebaut (ak-mobile/gen.php): ' . implode( ' ', array_slice( $out, 0, 3 ) ), 0 === $rc && file_exists( $html ) );

exec( 'command -v node', $o2, $has_node );
if ( 0 !== $has_node ) {
	echo "Browserteil übersprungen: node fehlt.\n";
} elseif ( file_exists( $html ) ) {
	$np  = trim( (string) shell_exec( 'npm root -g 2>/dev/null' ) );
	$cmd = ( $np ? 'NODE_PATH=' . escapeshellarg( $np ) . ' ' : '' ) . 'node ' . escapeshellarg( __DIR__ . '/ak-messung/check.js' ) . ' ' . escapeshellarg( $html ) . ' 2>&1';
	$o3  = array();
	exec( $cmd, $o3, $rc3 );
	echo implode( "\n", $o3 ) . "\n";
	check( 'Browser: ak-messung/check.js', 0 === $rc3 );
}
array_map( 'unlink', glob( $tmp . '/*' ) ?: array() );
@rmdir( $tmp );
echo ( $fail ? "$fail von $n Prüfungen FEHLGESCHLAGEN\n" : "Alle $n Prüfungen OK\n" );
exit( $fail ? 1 : 0 );
