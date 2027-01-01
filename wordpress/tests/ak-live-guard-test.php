<?php
/**
 * Test Live-Sperre (Pascal 02.01.2027): Prüfskripte rufen armatum.ch ohne AK_LIVE_OK=1 nie auf.
 * Aufruf: php wordpress/tests/ak-live-guard-test.php   (ohne Netz: Abbruch passiert vor jedem Abruf)
 */
require __DIR__ . '/live-guard.php';
$n = 0;
$f = 0;
function check( $label, $got, $want ) {
	global $n, $f;
	$n++;
	if ( $got !== $want ) {
		$f++;
		echo "FEHLER  $label: erhalten " . var_export( $got, true ) . ', erwartet ' . var_export( $want, true ) . "\n";
	} else {
		echo "ok      $label\n";
	}
}
foreach ( array( 'https://armatum.ch/konfigurator/' => true, 'http://www.armatum.ch' => true, 'https://ARMATUM.CH./x' => true, 'https://staging.armatum.ch/' => true,
	'https://armatum.ch:8443/' => true, 'http://localhost:8899/konfigurator/' => false, 'https://nicht-armatum.ch/' => false, 'https://armatum.ch.boese.example/' => false, '' => false ) as $u => $want ) {
	check( 'PHP ak_ist_live ' . ( '' === $u ? '(leer)' : $u ), ak_ist_live( $u ), $want );
}
// PHP-Tests mit AK_TEST_URL: Abbruch vor jedem Abruf (ohne AK_WP_LOAD würden sie sonst nur «übersprungen» melden).
foreach ( array( 'ak-last-http-test.php', 'ak-hinweis-test.php' ) as $t ) {
	exec( 'AK_TEST_URL=https://armatum.ch/konfigurator/ AK_WP_LOAD=/gibt/es/nicht php ' . escapeshellarg( __DIR__ . '/' . $t ) . ' 2>&1', $o, $rc );
	check( $t . ': Abbruch bei armatum.ch (Exit 2)', $rc, 2 );
	$o = array();
	exec( 'AK_TEST_URL=https://armatum.ch/konfigurator/ AK_LIVE_OK=1 AK_WP_LOAD=/gibt/es/nicht php ' . escapeshellarg( __DIR__ . '/' . $t ) . ' 2>&1', $o, $rc );
	check( $t . ': mit AK_LIVE_OK=1 kein Abbruch der Sperre (übersprungen ohne WP)', $rc, 0 );
	$o = array();
}
// Browser-Prüfungen: Abbruch vor dem Start des Browsers.
exec( 'command -v node', $o, $has_node );
if ( 0 === $has_node ) {
	$js = __DIR__ . '/live-guard.js';
	$tmp = sys_get_temp_dir() . '/ak-live-guard-' . getmypid() . '.js';
	file_put_contents( $tmp, "require(" . var_export( $js, true ) . ").playwright(); console.log('weiter');\n" );
	exec( 'node ' . escapeshellarg( $tmp ) . ' /tmp/seiten https://www.armatum.ch/konfigurator/?waffe=1 2>&1', $o1, $rc );
	@unlink( $tmp );
	check( 'JS: Argument armatum.ch = Abbruch (Exit 2)', $rc, 2 );
	exec( 'AK_TEST_URL=https://armatum.ch/ node -e ' . escapeshellarg( "require(" . var_export( $js, true ) . ").pruefeArgs([]); console.log('weiter');" ) . ' 2>&1', $o2, $rc );
	check( 'JS: AK_TEST_URL armatum.ch = Abbruch', $rc, 2 );
	exec( 'node -e ' . escapeshellarg( "const g=require(" . var_export( $js, true ) . "); console.log([g.istLive('https://armatum.ch/a'), g.istLive('//cdn.armatum.ch/x.js'), g.istLive('file:///tmp/a.html'), g.istLive('https://nicht-armatum.ch/')].join(','));" ) . ' 2>&1', $o3, $rc );
	check( 'JS: istLive erkennt Shop, Subdomain, nicht Datei und fremde Domain', trim( implode( '', $o3 ) ), 'true,true,false,false' );
	// Prüfskripte binden die Sperre ein (kein direktes require('playwright')).
	foreach ( glob( __DIR__ . '/*/check*.js' ) as $c ) {
		$s = (string) file_get_contents( $c );
		check( 'Sperre eingebunden: ' . basename( dirname( $c ) ) . '/' . basename( $c ), false !== strpos( $s, "require('../live-guard').playwright()" ) && false === strpos( $s, "require('playwright')" ), true );
	}
} else {
	echo "JS-Teil übersprungen: node fehlt.\n";
}
echo "\n{$n} Prüfungen, {$f} Fehler\n";
exit( $f ? 1 : 0 );
