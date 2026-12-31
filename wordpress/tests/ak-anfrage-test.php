<?php
/**
 * CLI-Tests für AK_Anfrage (ab 1.0.25, «Paket als Anfrage senden»), ohne WordPress (Platzhalter-Funktionen).
 * Aufruf: php wordpress/tests/ak-anfrage-test.php
 *
 * Geprüft: Empfänger nur info@armatum.ch (genau eine Mail, keine an den Kunden, kein Cc/Bcc), Reply-To = Kunde,
 * Inhalt (Waffe und Teile mit Art.-Nr. und Preis, Total, Link, Kontakt, Nachricht), Honeypot (keine Mail),
 * Sperre 1 Anfrage pro Minute je IP (Transient 60 s, über Cloudflare die Besucher-IP), Nonce, Pflichtfelder,
 * Header-Injection über Name/Betreff, fremder Link, Teile ohne Waffe, keine gespeicherten Daten ausser der Sperre.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class Json_Out extends Exception {
	public $ok;
	public $data;
	public $status;
	public function __construct( $ok, $data, $status ) {
		parent::__construct( 'json' );
		$this->ok     = $ok;
		$this->data   = $data;
		$this->status = $status;
	}
}
$GLOBALS['mails']      = array();
$GLOBALS['transients'] = array();
$GLOBALS['options_set'] = array();
$GLOBALS['mail_ok']    = true;
$GLOBALS['filters']    = array();
function add_action() {}
function add_filter( $h, $f ) { $GLOBALS['filters'][ $h ][] = $f; }
function remove_filter( $h, $f ) { $GLOBALS['filters'][ $h ] = array_filter( $GLOBALS['filters'][ $h ] ?? array(), function ( $x ) use ( $f ) { return $x !== $f; } ); }
function apply_filters( $h, $v ) { foreach ( $GLOBALS['filters'][ $h ] ?? array() as $f ) { $v = $f( $v ); } return $v; }
function wp_next_scheduled() { return 1; }
function wp_parse_url( $u ) { return parse_url( $u ); }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_email( $e ) { return preg_replace( '/[^a-z0-9+_.@-]/i', '', (string) $e ); }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function absint( $v ) { return abs( (int) $v ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function wp_kses_post( $s ) { return $s; }
function wc_price( $n ) { return 'CHF ' . number_format( (float) $n, 2, '.', "'" ); }
function home_url( $p = '' ) { return 'https://armatum.ch' . $p; }
function nocache_headers() {}
function get_option( $k, $d = false ) { $o = array( 'woocommerce_email_from_address' => 'shop@armatum.ch', 'woocommerce_email_from_name' => 'Armatum' ); return $o[ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['options_set'][] = $k; return true; }
function wp_specialchars_decode( $s ) { return $s; }
function get_transient( $k ) { $t = $GLOBALS['transients'][ $k ] ?? null; return ( $t && $t[1] > $GLOBALS['now'] ) ? $t[0] : false; }
function set_transient( $k, $v, $ttl ) { $GLOBALS['transients'][ $k ] = array( $v, $GLOBALS['now'] + $ttl ); return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_create_nonce( $a ) { return 'N-' . $a; }
function wp_verify_nonce( $n, $a ) { return $n === 'N-' . $a ? 1 : false; }
function wp_list_pluck( $l, $k ) { return array_map( function ( $x ) use ( $k ) { return $x[ $k ]; }, $l ); }
function get_privacy_policy_url() { return 'https://armatum.ch/datenschutz/'; }
// wie WordPress: HMAC mit dem Salt der Website (hier fester Test-Salt).
function wp_hash( $d, $scheme = 'auth' ) { return hash_hmac( 'md5', (string) $d, 'test-salt-' . $scheme ); }
function wp_send_json_success( $d = null, $s = null ) { throw new Json_Out( true, $d, $s ?: 200 ); }
function wp_send_json_error( $d = null, $s = null ) { throw new Json_Out( false, $d, $s ?: 400 ); }
function wp_mail( $to, $subject, $msg, $headers = array() ) {
	$GLOBALS['mails'][] = array(
		'to'      => $to,
		'subject' => $subject,
		'msg'     => $msg,
		'headers' => $headers,
		'from'    => apply_filters( 'wp_mail_from', 'wordpress@armatum.ch' ),
	);
	return $GLOBALS['mail_ok'];
}
// Produkte: 10 Waffe, 20 Optik, 21 Montage, 99 nicht veröffentlicht.
class T_Prod {
	public $id;
	public function __construct( $id ) { $this->id = $id; }
	public function get_parent_id() { return 0; }
	public function get_name() { return array( 10 => 'SIG MCX Spear LT 11.5"', 20 => 'Aimpoint CompM5', 21 => 'Unity FAST Micro', 99 => 'Entwurf' )[ $this->id ]; }
	public function get_sku() { return array( 10 => 'MCX-LT-11B', 20 => '200715', 21 => 'FST-MCR', 99 => '' )[ $this->id ]; }
	public function get_price() { return array( 10 => 3290.0, 20 => 949.0, 21 => 219.0, 99 => 1.0 )[ $this->id ]; }
}
function wc_get_product( $id ) { return in_array( (int) $id, array( 10, 20, 21, 99 ), true ) ? new T_Prod( (int) $id ) : false; }
function get_post_status( $id ) { return 99 === (int) $id ? 'draft' : 'publish'; }
function wc_get_price_to_display( $p ) { return $p->get_price(); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
class AK_Data {
	public static $visible = true;
	public static function visible_for_current_user() { return self::$visible; }
	public static function role( $id ) { return array( 10 => 'waffe', 20 => 'optik', 21 => 'montage' )[ (int) $id ] ?? ''; }
	public static function parent_of( $id ) { return 0; }
}
class AK_Erwerb {
	public static $calls = array();
	public static function for_selection( $w, $ids ) { self::$calls[] = array( $w, $ids ); return array( 'satz' => 'Für diese Zusammenstellung brauchst du mindestens: WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID).' ); }
}
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-herkunft.php'; // 1.0.28
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-mail.php';
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-anfrage.php';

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
/** Eine Anfrage absenden, Antwort als [ok, message, status]. */
function anfrage( $post, $ip = '85.1.2.3', $cf = '' ) {
	$_POST   = array_merge(
		array(
			'nonce'   => 'N-ak_anfrage',
			'name'    => 'Hans Muster',
			'email'   => 'hans@example.ch',
			'phone'   => '079 123 45 67',
			'message' => "Passt das?\nGruss",
			'website' => '',
			'weapon'  => '10',
			'ids'     => '20,21',
			'url'     => 'https://armatum.ch/konfigurator/?waffe=10&teile=20,21&einstieg=teilen',
		),
		$post
	);
	$_SERVER = array( 'REMOTE_ADDR' => $ip ) + ( $GLOBALS['herkunft'] ?? array( 'HTTP_ORIGIN' => 'https://armatum.ch' ) ); // 1.0.28: Herkunft
	if ( '' !== $cf ) {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = $cf;
	}
	try {
		AK_Anfrage::ajax();
	} catch ( Json_Out $e ) {
		return array( $e->ok, is_array( $e->data ) ? ( $e->data['message'] ?? '' ) : '', $e->status );
	}
	return array( null, 'keine Antwort', 0 );
}
function reset_all() {
	$GLOBALS['mails']      = array();
	$GLOBALS['transients'] = array();
	$GLOBALS['options_set'] = array();
	$GLOBALS['mail_ok']    = true;
	$GLOBALS['now']       += 3600;
}
$GLOBALS['now'] = 2000000000;

// --- Erfolg: genau eine Mail, nur an info@ ---
$r = anfrage( array() );
check( 'Erfolg', $r[0], true );
check( 'Bestätigung', $r[1], 'Danke, wir melden uns innert 1 Arbeitstag.' );
check( 'genau 1 Mail', count( $GLOBALS['mails'] ), 1 );
$m = $GLOBALS['mails'][0];
check( 'Empfänger nur info@', $m['to'], 'info@armatum.ch' );
check( 'Konstante TO', AK_Anfrage::TO, 'info@armatum.ch' );
check( 'keine Mail an den Kunden', count( array_filter( $GLOBALS['mails'], function ( $x ) { return false !== stripos( (string) ( is_array( $x['to'] ) ? implode( ',', $x['to'] ) : $x['to'] ), 'hans@' ); } ) ), 0 );
check( 'kein Cc/Bcc', count( preg_grep( '/^(cc|bcc)\s*:/i', $m['headers'] ) ), 0 );
check( 'Reply-To Kunde', in_array( 'Reply-To: Hans Muster <hans@example.ch>', $m['headers'], true ), true );
check( 'Absender Shop-Adresse', $m['from'], 'shop@armatum.ch' );
check( 'Absender-Filter wieder weg', apply_filters( 'wp_mail_from', 'x' ), 'x' );
check( 'Betreff', $m['subject'], 'Konfigurator-Anfrage: SIG MCX Spear LT 11.5" (Hans Muster)' );
foreach ( array( 'SIG MCX Spear LT 11.5&quot;', 'MCX-LT-11B', 'CHF 3\'290.00', 'Aimpoint CompM5', '200715', 'CHF 949.00', 'Unity FAST Micro', 'FST-MCR', 'CHF 219.00', 'CHF 4\'458.00', 'hans@example.ch', 'Hans Muster', '079 123 45 67', 'Passt das?<br />', 'waffe=10&amp;teile=20%2C21', 'WES (Waffenerwerbsschein)' ) as $want ) {
	check( 'Inhalt: ' . $want, false !== strpos( $m['msg'], $want ), true );
}
check( 'Link ohne fremde Parameter', false === strpos( $m['msg'], 'einstieg' ), true );
check( 'Erwerb für die gewählten Teile', AK_Erwerb::$calls[0], array( 10, array( 20, 21 ) ) );
check( 'nichts gespeichert ausser Sperre', $GLOBALS['options_set'], array() );
check( 'Sperre gesalzen (wp_hash)', array_keys( $GLOBALS['transients'] ), array( 'ak_anf_ip_' . wp_hash( 'ak_anfrage|85.1.2.3' ) ) );
check( 'Sperre nicht als md5 der IP (Julia 21.12.)', isset( $GLOBALS['transients'][ 'ak_anf_ip_' . md5( '85.1.2.3' ) ] ), false );
check( 'IP nicht im Schlüssel', false === strpos( implode( ',', array_keys( $GLOBALS['transients'] ) ), '85.1.2.3' ), true );
check( 'Sperre 60 s', $GLOBALS['transients'][ AK_Anfrage::sperre_key( '85.1.2.3' ) ][1] - $GLOBALS['now'], 60 );
check( 'keine Personendaten im Transient', false === strpos( serialize( $GLOBALS['transients'] ), 'hans' ), true );

// --- Rate-Limit: 1 pro Minute je IP ---
$r = anfrage( array( 'email' => 'zweite@example.ch' ) );
check( 'zweite Anfrage gleiche IP: 429', array( $r[0], $r[2] ), array( false, 429 ) );
check( 'zweite Anfrage: Meldung', false !== strpos( $r[1], 'eine Minute' ), true );
check( 'zweite Anfrage: keine Mail', count( $GLOBALS['mails'] ), 1 );
$r = anfrage( array(), '85.9.9.9' );
check( 'andere IP geht', $r[0], true );
$GLOBALS['now'] += 61;
$r = anfrage( array() );
check( 'nach 61 s wieder möglich', $r[0], true );
check( 'jetzt 3 Mails, alle an info@', array_unique( array_column( $GLOBALS['mails'], 'to' ) ), array( 'info@armatum.ch' ) );
reset_all();
// über Cloudflare zählt die Besucher-IP, gefälschter Kopf von aussen nicht
anfrage( array(), '162.158.1.2', '85.1.2.3' );
$r = anfrage( array(), '162.158.1.3', '85.1.2.3' );
check( 'Cloudflare: gleiche Besucher-IP gesperrt', $r[2], 429 );
$r = anfrage( array(), '85.7.7.7', '85.1.2.4' );
check( 'gefälschter CF-Kopf: eigene IP zählt', $r[0], true );
$r = anfrage( array(), '85.7.7.7', '85.1.2.5' );
check( 'gefälschter CF-Kopf umgeht Sperre nicht', $r[2], 429 );

// --- Honeypot ---
reset_all();
$r = anfrage( array( 'website' => 'http://spam.example' ) );
check( 'Honeypot: Antwort wie Erfolg', array( $r[0], $r[1] ), array( true, 'Danke, wir melden uns innert 1 Arbeitstag.' ) );
check( 'Honeypot: keine Mail', count( $GLOBALS['mails'] ), 0 );

// --- Nonce ---
reset_all();
$r = anfrage( array( 'nonce' => 'falsch' ) );
check( 'Nonce falsch: 403', array( $r[0], $r[2] ), array( false, 403 ) );
check( 'Nonce falsch: keine Mail, keine Sperre', array( count( $GLOBALS['mails'] ), count( $GLOBALS['transients'] ) ), array( 0, 0 ) );
$r = anfrage( array( 'nonce' => '' ) );
check( 'Nonce fehlt: 403', $r[2], 403 );
try {
	AK_Anfrage::ajax_nonce();
} catch ( Json_Out $e ) {
	check( 'Nonce-Endpunkt', $e->data['nonce'], 'N-ak_anfrage' );
}

// --- Pflichtfelder und Prüfungen ---
$cases = array(
	'Name fehlt'          => array( array( 'name' => '  ' ), 'Namen' ),
	'E-Mail fehlt'        => array( array( 'email' => '' ), 'E-Mail' ),
	'E-Mail umgebaut'     => array( array( 'email' => 'a@b.ch<x>' ), 'E-Mail' ),
	'Telefon mit Text'    => array( array( 'phone' => 'ruf mich an' ), 'Telefon' ),
	'fremder Link'        => array( array( 'url' => 'https://evil.example/?waffe=10' ), 'Zusammenstellung' ),
	'Teil statt Waffe'    => array( array( 'weapon' => '20', 'ids' => '21' ), 'Zusammenstellung' ),
	'Waffe unbekannt'     => array( array( 'weapon' => '555' ), 'Zusammenstellung' ),
);
foreach ( $cases as $name => $c ) {
	reset_all();
	$r = anfrage( $c[0] );
	check( $name . ': abgelehnt', array( $r[0], $r[2], false !== strpos( $r[1], $c[1] ) ), array( false, 400, true ) );
	check( $name . ': keine Mail', count( $GLOBALS['mails'] ), 0 );
}
reset_all();
$r = anfrage( array() );
check( 'ohne Häkchen/consent: gesendet (T7)', array( $r[0], count( $GLOBALS['mails'] ) ), array( true, 1 ) );
reset_all();
$r = anfrage( array( 'phone' => '', 'message' => '' ) );
check( 'Telefon und Nachricht freiwillig', $r[0], true );
check( 'ohne Telefon: Strich', false !== strpos( $GLOBALS['mails'][0]['msg'], '<td>–</td>' ), true );
reset_all();
$r = anfrage( array( 'ids' => '20,99' ) );
check( 'Entwurf fällt weg', array( $r[0], false === strpos( $GLOBALS['mails'][0]['msg'], 'Entwurf' ) ), array( true, true ) );
reset_all();
AK_Data::$visible = false;
$r = anfrage( array() );
check( 'Testmodus: 403', array( $r[2], count( $GLOBALS['mails'] ) ), array( 403, 0 ) );
AK_Data::$visible = true;

// --- Header-Injection, HTML ---
reset_all();
$r = anfrage( array( 'name' => "Eva\r\nBcc: alle@example.ch", 'message' => '<script>alert(1)</script><b>fett</b>' ) );
$m = $GLOBALS['mails'][0];
check( 'Injection: Erfolg', $r[0], true );
check( 'Injection: kein Zeilenumbruch in Headern', preg_grep( "/[\r\n]/", $m['headers'] ), array() );
check( 'Injection: kein Bcc-Header', count( preg_grep( '/^bcc/i', $m['headers'] ) ), 0 );
check( 'Injection: Betreff einzeilig', 0 === preg_match( "/[\r\n]/", $m['subject'] ), true );
check( 'Injection: Reply-To ohne Sonderzeichen', in_array( 'Reply-To: Eva Bcc alle@example.ch <hans@example.ch>', $m['headers'], true ), true );
check( 'Nachricht ohne Script', false === strpos( $m['msg'], '<script' ) && false === strpos( $m['msg'], '<b>' ), true );
check( 'Nachricht max. 2000 Zeichen', mb_strlen( AK_Anfrage::message( str_repeat( 'x', 5000 ) ) ), 2000 );

// --- Versand schlägt fehl: Sperre wieder frei ---
reset_all();
$GLOBALS['mail_ok'] = false;
$r = anfrage( array() );
check( 'Versandfehler: 500 mit info@', array( $r[2], false !== strpos( $r[1], 'info@armatum.ch' ) ), array( 500, true ) );
check( 'Versandfehler: Sperre frei', count( $GLOBALS['transients'] ), 0 );

// --- Formular ---
$f = AK_Anfrage::form_html();
check( 'Formular: Knopf-Text', false !== strpos( $f, '>Paket als Anfrage senden<' ), true );
check( 'Formular: Datenschutz-Link', false !== strpos( $f, 'href="https://armatum.ch/datenschutz/"' ), true );
// T7 (Julia 21.12.): kein Häkchen, Hinweis unter dem Knopf.
check( 'Formular: kein Häkchen', false === strpos( $f, 'type="checkbox"' ), true );
check( 'Formular: Hinweis-Text', false !== strpos( $f, 'Mit dem Senden verwenden wir deine Angaben und die Zusammenstellung nur, um deine Anfrage zu beantworten. Mehr in der <a href="https://armatum.ch/datenschutz/" target="_blank" rel="noopener">Datenschutzerklärung</a>.' ), true );
check( 'Formular: Hinweis unter dem Knopf', strpos( $f, 'ak-anf-send' ) < strpos( $f, 'ak-anf-ds' ), true );
check( 'Formular: Honeypot', false !== strpos( $f, 'name="website" tabindex="-1"' ), true );
check( 'Formular: Telefon freiwillig', false !== strpos( $f, 'Telefon (freiwillig)' ), true );
check( 'Formular: keine Nonce im HTML (Seite im Cache)', false === strpos( $f, 'N-ak_anfrage' ), true );

// --- 1.0.28 (Ivo 31.12.): Herkunft (Origin/Referer) statt Nonce aus der gecachten Seite ---------------------------
$herk = array(
	'fremder Origin'                 => array( array( 'HTTP_ORIGIN' => 'https://boese.example' ), false ),
	'Origin null'                    => array( array( 'HTTP_ORIGIN' => 'null' ), false ),
	'Subdomain-Trick'                => array( array( 'HTTP_ORIGIN' => 'https://armatum.ch.boese.example' ), false ),
	'fremder Origin, Referer Shop'   => array( array( 'HTTP_ORIGIN' => 'https://boese.example', 'HTTP_REFERER' => 'https://armatum.ch/konfigurator/' ), false ),
	'ohne Origin und Referer'        => array( array(), false ),
	'ohne Origin, fremder Referer'   => array( array( 'HTTP_REFERER' => 'https://boese.example/armatum.ch/' ), false ),
	'Origin Shop'                    => array( array( 'HTTP_ORIGIN' => 'https://armatum.ch' ), true ),
	'Origin www.'                    => array( array( 'HTTP_ORIGIN' => 'https://www.armatum.ch' ), true ),
	'ohne Origin, Referer alte Seite' => array( array( 'HTTP_REFERER' => 'https://armatum.ch/konfigurator/?waffe=10&teile=20,21&einstieg=teilen' ), true ),
);
$ip = 10;
foreach ( $herk as $name => $c ) {
	reset_all();
	$GLOBALS['herkunft'] = $c[0];
	list( $ok, $msg, $st ) = anfrage( array(), '85.9.9.' . ( $ip++ ) );
	if ( $c[1] ) {
		check( 'Herkunft Anfrage ' . $name . ': angenommen', array( $ok, count( $GLOBALS['mails'] ) > 0 ), array( true, true ) );
	} else {
		check( 'Herkunft Anfrage ' . $name . ': 403, keine Mail', array( $ok, $st, $msg, count( $GLOBALS['mails'] ) ), array( false, 403, AK_Herkunft::MELDUNG, 0 ) );
	}
}
unset( $GLOBALS['herkunft'] );

echo ( $fail ? "\n$fail von $n Prüfungen fehlgeschlagen\n" : "\nAlle $n Prüfungen ok\n" );
exit( $fail ? 1 : 0 );
