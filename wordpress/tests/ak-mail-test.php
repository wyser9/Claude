<?php
/**
 * CLI-Tests für AK_Mail (ab 1.0.16): Link-Prüfung, ID-Liste, Preishinweis.
 * Aufruf: php wordpress/tests/ak-mail-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
function wp_next_scheduled(){return 1;} function add_action(){}
function wp_parse_url( $u ) { return parse_url( $u ); }
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-mail.php';

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . var_export( $want, true ) . "\n  erhalten: " . var_export( $got, true ) . "\n";
	}
}
$home = 'https://armatum.ch/';
check( 'Link ok', AK_Mail::clean_url( 'https://armatum.ch/konfigurator/?waffe=32948&teile=1,2', $home ), 'https://armatum.ch/konfigurator/?waffe=32948&teile=1%2C2' );
check( 'fremde Domain', AK_Mail::clean_url( 'https://evil.example/konfigurator/?waffe=1', $home ), '' );
check( 'Subdomain-Trick', AK_Mail::clean_url( 'https://armatum.ch.evil.example/?waffe=1', $home ), '' );
check( 'fremde Parameter weg', AK_Mail::clean_url( 'https://armatum.ch/konfigurator/?waffe=1&x=<script>&einstieg=teilen', $home ), 'https://armatum.ch/konfigurator/?waffe=1' );
check( 'teile mit Text weg', AK_Mail::clean_url( 'https://armatum.ch/k/?waffe=1&teile=1,abc', $home ), 'https://armatum.ch/k/?waffe=1' );
check( 'http wird https', AK_Mail::clean_url( 'http://ARMATUM.ch/k/', $home ), 'https://armatum.ch/k/' );
check( 'kein Link', AK_Mail::clean_url( 'javascript:alert(1)', $home ), '' );
check( 'IDs', AK_Mail::ids( '5,7,5,0,-3,x,9' ), array( 5, 7, 9 ) );
check( 'IDs max 30', count( AK_Mail::ids( implode( ',', range( 1, 50 ) ) ) ), 30 );
check( 'günstiger', AK_Mail::price_note( 3000, 2899 ) !== '' && strpos( AK_Mail::price_note( 3000, 2899 ), 'günstiger' ) !== false, true );
check( 'teurer', strpos( AK_Mail::price_note( 3000, 3100 ), 'geändert' ) !== false, true );
check( 'gleich', AK_Mail::price_note( 3000, 3000.4 ), '' );
$now = 2000000000;
$q   = array( 'a' => array( 'time' => $now - 86400 ), 'b' => array( 'time' => $now - 8 * 86400 ), 'c' => 'kaputt', 'd' => array() );
check( 'prune 7 Tage', array_keys( AK_Mail::prune( $q, $now ) ), array( 'a' ) );
check( 'genau 7 Tage bleibt', array_keys( AK_Mail::prune( array( 'x' => array( 'time' => $now - 604800 ) ), $now ) ), array( 'x' ) );
check( 'knapp tiefer kein Hinweis', AK_Mail::price_note( 3000, 2999.5 ), '' );
check( 'F2 Teil fehlt: kein günstiger', strpos( AK_Mail::price_note( 4448, 3358, 1 ), 'günstiger' ), false );
check( 'F2 Teil fehlt: Hinweis', strpos( AK_Mail::price_note( 4448, 3358, 1 ), 'Ein Teil' ) !== false, true );
check( 'F2 zwei Teile fehlen', strpos( AK_Mail::price_note( 4448, 3358, 2 ), 'Einige Teile' ) !== false, true );
check( 'R1 Cloudflare v4', AK_Mail::client_ip( '162.158.1.2', '85.1.2.3' ), '85.1.2.3' );
check( 'R1 Cloudflare 172.64', AK_Mail::client_ip( '172.71.255.1', '85.1.2.3' ), '85.1.2.3' );
check( 'R1 Cloudflare v6', AK_Mail::client_ip( '2a06:98c1::5', '2001:db8::1' ), '2001:db8::1' );
check( 'R1 gefälschter Kopf', AK_Mail::client_ip( '85.9.9.9', '1.1.1.1' ), '85.9.9.9' );
check( 'R1 knapp ausserhalb', AK_Mail::client_ip( '172.72.0.1', '85.1.2.3' ), '172.72.0.1' );
check( 'R1 Kopf ungültig', AK_Mail::client_ip( '162.158.1.2', 'abc' ), '162.158.1.2' );
echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen\n" : "Alle $n Prüfungen ok\n" );
exit( $fail ? 1 : 0 );
