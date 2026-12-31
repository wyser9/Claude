<?php
/**
 * Integrationstest 1.0.25 «Paket als Anfrage senden» in einer WordPress-Testumgebung (echte Nonce, Transients,
 * sanitize_email, Produkte, wp_mail über pre_wp_mail abgefangen, nichts wird wirklich gesendet).
 * Aufruf: AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-anfrage-wp-test.php
 * Ohne AK_WP_LOAD wird der Test übersprungen.
 */
$load = getenv( 'AK_WP_LOAD' );
if ( ! $load ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
define( 'DOING_AJAX', true );
require $load;
if ( ! class_exists( 'AK_Anfrage' ) ) {
	echo "FEHLER: AK_Anfrage nicht geladen (Plugin 1.0.25 aktiv?)\n";
	exit( 1 );
}
wp_set_current_user( 0 );
$testmode = get_option( 'ak_testmode', 'yes' );
update_option( 'ak_testmode', 'no' ); // Gast soll den Konfigurator sehen
register_shutdown_function( function () use ( $testmode ) { update_option( 'ak_testmode', $testmode ); } );

class T_Json extends Exception {}
add_filter( 'wp_die_ajax_handler', function () { return function () { throw new T_Json(); }; } );
$mails = array();
add_filter(
	'pre_wp_mail',
	function ( $r, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true; // nicht senden
	},
	10,
	2
);

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . var_export( $want, true ) . "\n  erhalten: " . var_export( $got, true ) . "\n";
	} else {
		echo "ok   $name\n";
	}
}
function call( $fn, $post = array(), $ip = '10.9.8.7' ) {
	$_POST                  = $post;
	$_SERVER['REMOTE_ADDR'] = $ip;
	$_SERVER['HTTP_ORIGIN']  = home_url(); // 1.0.28: Herkunftsprüfung (AK_Herkunft)
	ob_start();
	try {
		AK_Anfrage::$fn();
	} catch ( T_Json $e ) {
		// wp_send_json beendet hier
	}
	return json_decode( ob_get_clean(), true );
}

// Waffe und zwei Teile aus der Testumgebung
$weapon = (int) get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'meta_key' => '_ak_role', 'meta_value' => 'waffe', 'numberposts' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_price', 'value' => '', 'compare' => '!=' ) ) ) )[0];
$parts  = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'meta_key' => '_ak_role', 'meta_value' => 'optik', 'numberposts' => 2, 'fields' => 'ids' ) );
check( 'Testdaten vorhanden', $weapon > 0 && count( $parts ) === 2, true );
$url = add_query_arg( array( 'waffe' => $weapon, 'teile' => implode( ',', $parts ) ), home_url( '/konfigurator/' ) );

$nonce = call( 'ajax_nonce' )['data']['nonce'] ?? '';
check( 'Nonce geholt', strlen( $nonce ) > 5, true );
delete_transient( AK_Anfrage::sperre_key( '10.9.8.7' ) );
$opts_before = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options}" );

$post = array(
	'nonce' => $nonce, 'name' => 'Hans Muster', 'email' => 'hans@example.ch', 'phone' => '+41 79 123 45 67', 'message' => 'Test',
	'website' => '', 'weapon' => (string) $weapon, 'ids' => implode( ',', $parts ), 'url' => $url,
);
$r = call( 'ajax', $post );
check( 'Erfolg', $r['success'] ?? null, true );
check( 'Bestätigung', $r['data']['message'] ?? '', 'Danke, wir melden uns innert 1 Arbeitstag.' );
check( 'genau 1 Mail', count( $mails ), 1 );
check( 'nur an info@', $mails[0]['to'] ?? '', 'info@armatum.ch' );
check( 'Reply-To Kunde', in_array( 'Reply-To: Hans Muster <hans@example.ch>', (array) $mails[0]['headers'], true ), true );
$p = wc_get_product( $weapon );
check( 'Mail: Waffe mit Art.-Nr.', false !== strpos( $mails[0]['message'], esc_html( $p->get_name() ) ) && ( '' === $p->get_sku() || false !== strpos( $mails[0]['message'], esc_html( $p->get_sku() ) ) ), true );
check( 'Mail: Link zur Zusammenstellung', false !== strpos( $mails[0]['message'], 'waffe=' . $weapon ), true );
// Julia 21.12.: Sperre gesalzen (wp_hash), nicht md5 der IP.
check( 'Sperre gesalzen gespeichert', (bool) get_transient( 'ak_anf_ip_' . wp_hash( 'ak_anfrage|10.9.8.7' ) ), true );
check( 'keine Sperre unter md5 der IP', get_transient( 'ak_anf_ip_' . md5( '10.9.8.7' ) ), false );
$opts_after = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options}" );
check( 'gespeichert nur die Sperre (Transient + Ablauf)', $opts_after - $opts_before <= 2, true );

$r = call( 'ajax', array_merge( $post, array( 'email' => 'zwei@example.ch' ) ) );
check( 'zweite Anfrage innert 1 Minute: abgelehnt', $r['success'] ?? null, false );
check( 'zweite Anfrage: keine Mail', count( $mails ), 1 );

delete_transient( AK_Anfrage::sperre_key( '10.9.8.7' ) );
$r = call( 'ajax', array_merge( $post, array( 'website' => 'spam' ) ) );
check( 'Honeypot: Erfolg vorgetäuscht, keine Mail', array( $r['success'] ?? null, count( $mails ) ), array( true, 1 ) );
$r = call( 'ajax', array_merge( $post, array( 'nonce' => 'abc' ) ) );
check( 'falsche Nonce: abgelehnt, keine Mail', array( $r['success'] ?? null, ! empty( $r['data']['nonce'] ), count( $mails ) ), array( false, true, 1 ) );
delete_transient( AK_Anfrage::sperre_key( '10.9.8.7' ) );

echo ( $fail ? "\n$fail von $n Prüfungen fehlgeschlagen\n" : "\nAlle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
