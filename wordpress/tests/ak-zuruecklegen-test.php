<?php
/**
 * CLI-Tests für AK_Zuruecklegen (ab 1.0.27, Pascal 28.12., Julia 28.12.: «Zurücklegen, im Laden bezahlen»),
 * ohne WordPress (Platzhalter-Funktionen wie ak-anfrage-test.php).
 * Aufruf: php wordpress/tests/ak-zuruecklegen-test.php
 *
 * Geprüft: Wunschtag (nur Do/Sa, frühestens erster Do/Sa ab heute + 2 Tage, höchstens 30 Tage, Europe/Zurich, andere Wochentage, ungültige
 * Daten), Lagerprüfung (nur «instock», «onbackorder» abgelehnt, auch serverseitig), Betreff und Inhalt (Escaping,
 * Lagerstand, Art.-Nr., Wunschtag, Erwerb, Vorlage für Kevin mit Kauf-Satz und Erwerbsdokumenten), Empfänger nur info@,
 * Reply-To, Honeypot, Nonce, Sperre (gesalzen, 60 s, eigene), Pflichtfelder inkl. Telefon, kein «Reservation» in Texten.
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
$GLOBALS['mails']       = array();
$GLOBALS['transients']  = array();
$GLOBALS['options_set'] = array();
$GLOBALS['mail_ok']     = true;
$GLOBALS['filters']     = array();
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
$GLOBALS['opts'] = array( 'woocommerce_email_from_address' => 'shop@armatum.ch', 'woocommerce_email_from_name' => 'Armatum' );
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['options_set'][] = $k; return true; }
function wp_specialchars_decode( $s ) { return $s; }
function get_transient( $k ) { $t = $GLOBALS['transients'][ $k ] ?? null; return ( $t && $t[1] > $GLOBALS['now'] ) ? $t[0] : false; }
function set_transient( $k, $v, $ttl ) { $GLOBALS['transients'][ $k ] = array( $v, $GLOBALS['now'] + $ttl ); return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_create_nonce( $a ) { return 'N-' . $a; }
function wp_verify_nonce( $n, $a ) { return $n === 'N-' . $a ? 1 : false; }
function wp_list_pluck( $l, $k ) { return array_map( function ( $x ) use ( $k ) { return $x[ $k ]; }, $l ); }
function get_privacy_policy_url() { return 'https://armatum.ch/datenschutz/'; }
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
// Produkte: 10 Waffe, 20 Optik, 21 Montage (Bestand 3), 22 Optik auf Bestellung, 23 nicht lieferbar, 11 Waffe auf Bestellung.
$GLOBALS['lager'] = array( 10 => 'instock', 11 => 'onbackorder', 20 => 'instock', 21 => 'instock', 22 => 'onbackorder', 23 => 'outofstock' );
class T_Prod {
	public $id;
	public function __construct( $id ) { $this->id = $id; }
	public function get_parent_id() { return 0; }
	public function get_name() { return array( 10 => 'SIG MCX Spear LT 11.5"', 11 => 'Ruger SFAR', 20 => 'Aimpoint <CompM5>', 21 => 'Unity FAST Micro', 22 => 'EOTech EXPS3', 23 => 'Leupold LCO' )[ $this->id ]; }
	public function get_sku() { return array( 10 => 'MCX-LT-11B', 11 => '5613', 20 => '200715', 21 => 'FST-MCR', 22 => 'EXPS3-0', 23 => '' )[ $this->id ]; }
	public function get_price() { return array( 10 => 3290.0, 11 => 1490.0, 20 => 949.0, 21 => 219.0, 22 => 799.0, 23 => 999.0 )[ $this->id ]; }
	public function get_stock_status() { return $GLOBALS['lager'][ $this->id ]; }
	public function managing_stock() { return 21 === $this->id; }
	public function get_stock_quantity() { return 21 === $this->id ? 3 : null; }
}
function wc_get_product( $id ) { return in_array( (int) $id, array( 10, 11, 20, 21, 22, 23 ), true ) ? new T_Prod( (int) $id ) : false; }
function get_post_status( $id ) { return 'publish'; }
function wc_get_price_to_display( $p ) { return $p->get_price(); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
class AK_Data {
	public static $visible = true;
	public static function visible_for_current_user() { return self::$visible; }
	public static function role( $id ) { return array( 10 => 'waffe', 11 => 'waffe', 20 => 'optik', 21 => 'montage', 22 => 'optik', 23 => 'optik' )[ (int) $id ] ?? ''; }
	public static function sellable( $id ) { return true; }
}
class AK_Erwerb { // Stufen und Wortlaute wie class-ak-erwerb.php (geprüft unten, H5)
	const KEINE = 0; const AUSWEIS = 1; const VERTRAG = 2; const STRAF = 3; const WES = 4; const AB = 5; const KANTON = 6;
	const TEXT_AB = 'Ausnahmebewilligung für Sportschützen oder Sammler (Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler)';
	const TEXT_KANTON = 'kantonale Ausnahmebewilligung';
	const TEXT_WES = 'WES (Waffenerwerbsschein)';
	const ABKLAERUNG_KUNDE = 'Wir klären die Erwerbsbedingung für diese Waffe ab und melden uns vor der Bestellung.';
	public static $sperre = array();
	public static function for_selection( $w, $ids ) { return array( 'sperre' => self::$sperre, 'satz' => 'Für diese Zusammenstellung brauchst du mindestens: WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID).' ); }
	public static function kauf_liste( $r ) { return 'WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID)'; }
}
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-eigene-waffe.php'; // 1.0.28
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-herkunft.php'; // 1.0.28
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-mail.php';
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-anfrage.php';
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-zuruecklegen.php';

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
$Z = 'AK_Zuruecklegen';

// --- Datumsregeln (28.12.2026 ist ein Montag) ---
check( 'heute Europe/Zurich (23:30 UTC = nächster Tag)', AK_Zuruecklegen::today( strtotime( '2026-12-28 23:30:00 UTC' ) ), '2026-12-29' );
check( 'heute Europe/Zurich (Sommerzeit, 22:30 UTC)', AK_Zuruecklegen::today( strtotime( '2026-07-01 22:30:00 UTC' ) ), '2026-07-02' );
check( 'heute Europe/Zurich (22:30 UTC Winter = gleicher Tag)', AK_Zuruecklegen::today( strtotime( '2026-12-28 22:30:00 UTC' ) ), '2026-12-28' );
// --- Einstellungen (Viktor 28.12.): Wochentage und einzelne Daten, streng geprüft ---
check( 'Wochentage: Text', AK_Zuruecklegen::parse_wochentage( '4' ), array( 4 ) );
check( 'Wochentage: Liste, doppelt, sortiert', AK_Zuruecklegen::parse_wochentage( '6, 4;4 2' ), array( 2, 4, 6 ) );
check( 'Wochentage: Häkchen-Array', AK_Zuruecklegen::parse_wochentage( array( '4', '6' ) ), array( 4, 6 ) );
check( 'Wochentage: ungültige verworfen', AK_Zuruecklegen::parse_wochentage( array( '0', '8', '44', 'Do', '-1', '4.5', '<b>', '7' ) ), array( 7 ) );
check( 'Wochentage: leer', AK_Zuruecklegen::parse_wochentage( '' ), array() );
check( 'Daten: Zeilen und Kommas', AK_Zuruecklegen::parse_daten( "2027-01-16\n2027-01-02, 2027-01-16\r\n2027-01-30" ), array( '2027-01-02', '2027-01-16', '2027-01-30' ) );
check( 'Daten: ungültige verworfen', AK_Zuruecklegen::parse_daten( "2027-02-30, 16.01.2027, 2027-1-16, 2027-01-16x, <script>, 2027-13-01, 2027-01-09" ), array( '2027-01-09' ) );
check( 'Daten: Array', AK_Zuruecklegen::parse_daten( array( '2027-01-02', 'x' ) ), array( '2027-01-02' ) );
check( 'Standard nie gespeichert: Donnerstag', AK_Zuruecklegen::wochentage(), array( 4 ) );
$GLOBALS['opts']['ak_zur_wochentage'] = array();
check( 'gespeichert leer: keine Wochentage', AK_Zuruecklegen::wochentage(), array() );
$GLOBALS['opts']['ak_zur_wochentage'] = array( 4, 9 );
check( 'gespeichert: ungültige verworfen', AK_Zuruecklegen::wochentage(), array( 4 ) );
unset( $GLOBALS['opts']['ak_zur_wochentage'] );
check( 'Snippet-Funktion fehlt, keine Daten: leer', AK_Zuruecklegen::daten(), array() );
$GLOBALS['opts']['ak_zur_daten'] = array( '2027-01-09' );
check( 'eigene Daten ohne Snippet', AK_Zuruecklegen::daten(), array( '2027-01-09' ) );
if ( ! function_exists( 'armatum_samstage_liste' ) ) {
	// Wie Snippet 109 «Shortcode [armatum_samstage]» (Stand 28.12.), mit einem ungültigen Eintrag.
	function armatum_samstage_liste() { return array( '2026-12-05', '2026-12-19', '2027-01-02', '2027-01-16', '2027-01-30', 'kaputt' ); }
}
check( 'eigene Daten haben Vorrang vor dem Snippet', AK_Zuruecklegen::daten(), array( '2027-01-09' ) );
$GLOBALS['opts']['ak_zur_daten'] = array();
check( 'leer: Daten aus dem Snippet (ungültige verworfen)', AK_Zuruecklegen::daten(), array( '2026-12-05', '2026-12-19', '2027-01-02', '2027-01-16', '2027-01-30' ) );
$GLOBALS['opts']['ak_zur_daten'] = "2027-01-02\nfalsch";
check( 'Text in der Option: streng gelesen', AK_Zuruecklegen::daten(), array( '2027-01-02' ) );
$GLOBALS['opts']['ak_zur_daten'] = array();
$cfg = AK_Zuruecklegen::cfg( '2026-12-28' );
check( 'cfg fürs JavaScript: vergangene Daten weg', $cfg, array( 'wt' => array( 4 ), 'daten' => array( '2027-01-02', '2027-01-16', '2027-01-30' ), 'zu' => array( '2027-05-27' ) ) ); // 1.0.28 (P5): mit Schliesstagen

// --- Wunschtag: Fenster [heute+2, heute+30], Do plus offene Samstage ---
$wt = array( 4 );
$sa = array( '2026-12-05', '2026-12-19', '2027-01-02', '2027-01-16', '2027-01-30' );
check( 'Fenster', AK_Zuruecklegen::fenster( '2026-12-28' ), array( '2026-12-30', '2027-01-27' ) );
check( 'Tage im Fenster (Mo 28.12.)', AK_Zuruecklegen::tage( '2026-12-28', $wt, $sa ), array( '2026-12-31', '2027-01-02', '2027-01-07', '2027-01-14', '2027-01-16', '2027-01-21' ) );
check( 'Tage: Do 31.12. ist erst ab heute+2 (Di 29.12.: ja)', AK_Zuruecklegen::tage( '2026-12-29', $wt, $sa )[0], '2026-12-31' );
check( 'Tage: Mi 30.12. → Do 31.12. zu früh, erster Sa 02.01.', AK_Zuruecklegen::tage( '2026-12-30', $wt, $sa )[0], '2027-01-02' );
check( 'Fenster leer (keine Wochentage, keine Daten)', AK_Zuruecklegen::tage( '2026-12-28', array(), array() ), array() );
check( 'Fenster leer (nur alte Daten)', AK_Zuruecklegen::tage( '2026-12-28', array(), array( '2026-12-19' ) ), array() );
check( 'Datum mit Wochentag', AK_Zuruecklegen::datum( '2026-12-31' ), 'Donnerstag, 31.12.2026' );
$t = '2026-12-28';
check( 'gültig: Do', AK_Zuruecklegen::tag_fehler( '2026-12-31', $t, $wt, $sa ), '' );
check( 'gültig: offener Sa', AK_Zuruecklegen::tag_fehler( '2027-01-02', $t, $wt, $sa ), '' );
check( 'gültig: zweiter offener Sa', AK_Zuruecklegen::tag_fehler( '2027-01-16', $t, $wt, $sa ), '' );
check( 'gültig: letzter Do im Fenster', AK_Zuruecklegen::tag_fehler( '2027-01-21', $t, $wt, $sa ), '' );
$kein = 'Bitte wähle einen Donnerstag oder einen unserer offenen Samstage. Die aktuellen Öffnungszeiten findest du auf armatum.ch.';
foreach ( array( '2027-01-09' => 'anderer Sa', '2027-01-23' => 'anderer Sa 2', '2027-01-03' => 'So', '2027-01-04' => 'Mo', '2027-01-05' => 'Di', '2027-01-06' => 'Mi', '2027-01-08' => 'Fr' ) as $d => $w ) {
	check( $w . ' abgelehnt (Julias Satz)', AK_Zuruecklegen::tag_fehler( $d, $t, $wt, $sa ), $kein );
}
check( 'Sa wählbar, wenn als Wochentag eingestellt', AK_Zuruecklegen::tag_fehler( '2027-01-09', $t, array( 4, 6 ), array() ), '' );
check( 'einzelnes Datum auch an einem Mo', AK_Zuruecklegen::tag_fehler( '2027-01-04', $t, $wt, array( '2027-01-04' ) ), '' );
check( 'Do zu früh: ab erstem wählbaren Tag', AK_Zuruecklegen::tag_fehler( '2027-01-07', '2027-01-06', $wt, $sa ), 'Bitte wähle einen Tag ab Donnerstag, 14.01.2027. So haben wir Zeit, das Paket bereitzustellen.' );
check( 'Vergangenheit zu früh', AK_Zuruecklegen::tag_fehler( '2026-12-19', $t, $wt, $sa ), 'Bitte wähle einen Tag ab Donnerstag, 31.12.2026. So haben wir Zeit, das Paket bereitzustellen.' );
check( 'offener Sa nach 30 Tagen zu spät', AK_Zuruecklegen::tag_fehler( '2027-01-30', $t, $wt, $sa ), 'Bitte wähle einen Tag bis spätestens Donnerstag, 21.01.2027.' );
check( 'Fenster leer: Hinweis Anfrage', AK_Zuruecklegen::tag_fehler( '2027-01-30', $t, array(), array( '2027-01-30' ) ), AK_Zuruecklegen::KEIN_TAG );
check( 'Hinweistext leeres Fenster', AK_Zuruecklegen::KEIN_TAG, 'Zurzeit kein Abholtag wählbar, bitte schick uns eine Anfrage.' );
foreach ( array( '', '30.12.2026', '2026-02-30', '2026-13-01', '2026-12-31x', "2026-12-31\n" ) as $bad ) {
	check( 'ungültiges Datum: ' . var_export( $bad, true ), AK_Zuruecklegen::tag_fehler( $bad, $t, $wt, $sa ), 'Bitte wähle einen Wunschtag für die Abholung.' );
}
check( 'ohne Angabe: aus den Einstellungen (Do + Snippet)', AK_Zuruecklegen::tag_fehler( '2027-01-16', $t ), '' );
// Feiertage bewusst nicht: ob ein Do/Sa offen ist, klärt Kevins Bestätigung.

// --- Lagerprüfung ---
check( 'alles an Lager', AK_Zuruecklegen::nicht_an_lager( array( array( 'name' => 'A', 'lager' => 'instock' ), array( 'name' => 'B', 'lager' => 'instock' ) ) ), array() );
check( 'Bestellware und nicht lieferbar', AK_Zuruecklegen::nicht_an_lager( array( array( 'name' => 'A', 'lager' => 'instock' ), array( 'name' => 'B', 'lager' => 'onbackorder' ), array( 'name' => 'C', 'lager' => 'outofstock' ) ) ), array( 'B', 'C' ) );
check( 'ohne Lagerstatus = nicht an Lager', AK_Zuruecklegen::nicht_an_lager( array( array( 'name' => 'A' ) ) ), array( 'A' ) );
check( 'Lagertext mit Bestand', AK_Zuruecklegen::lager_text( array( 'lager' => 'instock', 'menge' => 3 ) ), 'An Lager (3 Stk.)' );
check( 'Lagertext ohne Bestandsführung', AK_Zuruecklegen::lager_text( array( 'lager' => 'instock', 'menge' => null ) ), 'An Lager' );
$ln = AK_Zuruecklegen::lines( array( 10, 21, 22 ) );
check( 'lines: Lagerstatus je Position', array_column( $ln, 'lager' ), array( 'instock', 'instock', 'onbackorder' ) );
check( 'lines: Bestand nur bei Bestandsführung', array_column( $ln, 'menge' ), array( null, 3, null ) );

// --- Betreff und Inhalt ---
$lines = AK_Zuruecklegen::lines( array( 10, 20, 21 ) );
check( 'Betreff', AK_Zuruecklegen::subject( $lines, 'Hans Muster', '2026-12-30' ), 'Zurücklegen: SIG MCX Spear LT 11.5" – Hans Muster – Abholung Mittwoch 30.12.2026' );
check( 'Betreff einzeilig (Injection)', 0 === preg_match( "/[\r\n]/", AK_Zuruecklegen::subject( $lines, "Eva\r\nBcc: x@y.ch", '2026-12-30' ) ), true );
check( 'Betreff ohne Tags', false === strpos( AK_Zuruecklegen::subject( $lines, '<b>Eva</b>', '2026-12-30' ), '<' ), true );
$c    = array( 'name' => 'Eva <script>x</script>', 'email' => 'eva@example.ch', 'phone' => '079 123 45 67', 'message' => "Hallo\n<img src=x onerror=alert(1)>", 'tag' => '2026-12-30' );
$wes  = array( 'stufe' => AK_Erwerb::WES, 'sperre' => array(), 'abklaerung' => array() );
$body = AK_Zuruecklegen::body( $lines, 'https://armatum.ch/konfigurator/?waffe=10&teile=20,21', $c, 'Für diese Zusammenstellung brauchst du mindestens: WES.', $wes, 'wc_price' );
check( 'Body: kein <script>', false === strpos( $body, '<script' ), true );
check( 'Body: kein <img>', false === strpos( $body, '<img' ), true );
check( 'Body: Name escaped', false !== strpos( $body, 'Eva &lt;script&gt;' ), true );
check( 'Body: Teilename escaped', false !== strpos( $body, 'SIG MCX Spear LT 11.5&quot;' ) && false === strpos( $body, '<CompM5>' ), true );
foreach ( array( 'MCX-LT-11B', '200715', 'FST-MCR', 'An Lager (3 Stk.)', 'CHF 3\'290.00', 'CHF 4\'458.00', 'Mittwoch, 30.12.2026', '079 123 45 67', 'eva@example.ch', 'waffe=10&amp;teile=20,21', 'Erwerb laut Konfigurator', 'Der Kauf kommt erst bei Bezahlung im Laden zustande.', 'Für die Waffe bringst du bitte mit: WES (Waffenerwerbsschein) im Original und deinen gültigen Ausweis (Pass/ID).', '10 Tage', 'keine Lagerbuchung' ) as $want ) {
	check( 'Body enthält: ' . $want, false !== strpos( $body, $want ), true );
}
$b = AK_Zuruecklegen::bestaetigung( $lines, 'Hans', '2026-12-30', $wes );
check( 'Vorlage: Kauf-Satz', false !== strpos( $b, AK_Zuruecklegen::KAUF_SATZ ), true );
check( 'H5: Ausweis nur einmal, keine Ausweiskopie', array( substr_count( $b, 'Ausweis' ), false === strpos( $b, 'Ausweiskopie' ), false === strpos( $b, 'dazu deinen Ausweis' ) ), array( 1, true, true ) );

// --- H5 (Julia 02.01.2027): Dokumentensatz aus der Erwerbsbedingung, je Fall ---
$fall = function ( $stufe, $extra = array() ) {
	return array_merge( array( 'stufe' => $stufe, 'sperre' => array(), 'abklaerung' => array() ), $extra );
};
$mit = ' im Original und deinen gültigen Ausweis (Pass/ID).';
foreach ( array(
	'WES'               => array( $fall( AK_Erwerb::WES ), 'Für die Waffe bringst du bitte mit: WES (Waffenerwerbsschein)' . $mit ),
	'kantonal (Bst. d)' => array( $fall( AK_Erwerb::KANTON ), 'Für die Waffe bringst du bitte mit: kantonale Ausnahmebewilligung' . $mit ),
	'Sportschütze/Sammler' => array( $fall( AK_Erwerb::AB ), 'Für die Waffe bringst du bitte mit: kantonale Ausnahmebewilligung für Sportschützen oder Sammler' . $mit ),
	'Vertrag'           => array( $fall( AK_Erwerb::VERTRAG ), 'Für die Waffe bringst du bitte mit: unterschriebenen Vertrag, Strafregisterauszug (höchstens 3 Monate alt)' . $mit ),
	'Strafregister'     => array( $fall( AK_Erwerb::STRAF ), 'Für die Waffe bringst du bitte mit: unterschriebenen Vertrag, Strafregisterauszug (höchstens 3 Monate alt)' . $mit ),
	'nur Ausweis'       => array( $fall( AK_Erwerb::AUSWEIS ), 'Für die Waffe bringst du bitte mit: deinen gültigen Ausweis (Pass/ID).' ),
	'keine Dokumente'   => array( $fall( AK_Erwerb::KEINE ), '' ),
	'Abklärung'         => array( $fall( AK_Erwerb::WES, array( 'abklaerung' => array( 'Waffenart nicht erfasst' ) ) ), AK_Erwerb::ABKLAERUNG_KUNDE ),
	'Sperre'            => array( $fall( AK_Erwerb::KANTON, array( 'sperre' => array( 'x' ) ) ), AK_Erwerb::ABKLAERUNG_KUNDE ),
	'unbekannt'         => array( null, AK_Erwerb::ABKLAERUNG_KUNDE ),
	'alter Text statt Prüfung' => array( 'WES + Ausweis', AK_Erwerb::ABKLAERUNG_KUNDE ),
) as $was => $f ) {
	check( 'H5 Satz: ' . $was, AK_Zuruecklegen::dokumente_satz( $f[0] ), $f[1] );
}
check( 'H5 Vorlage Abklärung: Abklärungssatz, keine Dokumentenliste', array( false !== strpos( AK_Zuruecklegen::bestaetigung( $lines, 'Hans', '2026-12-30', $fall( AK_Erwerb::WES, array( 'abklaerung' => array( 'x' ) ) ) ), AK_Erwerb::ABKLAERUNG_KUNDE ), false === strpos( AK_Zuruecklegen::bestaetigung( $lines, 'Hans', '2026-12-30', $fall( AK_Erwerb::WES, array( 'abklaerung' => array( 'x' ) ) ) ), 'bringst du' ) ), array( true, true ) );
check( 'H5 Vorlage ohne Dokumente: kein Satz, Gruss direkt', false !== strpos( AK_Zuruecklegen::bestaetigung( $lines, 'Hans', '2026-12-30', $fall( AK_Erwerb::KEINE ) ), "im Laden.\n\nFreundliche Grüsse" ), true );
check( 'H5 Kundenwaffe: «Für die Teile»', false !== strpos( AK_Zuruecklegen::bestaetigung( $lines, 'Hans', '2026-12-30', $fall( AK_Erwerb::KANTON ), 'Glock 17' ), 'gratis. Für die Teile bringst du bitte mit: kantonale Ausnahmebewilligung' . $mit ), true );
check( 'H5 Kundenwaffe ohne bewilligungspflichtige Teile: kein Satz', false === strpos( AK_Zuruecklegen::bestaetigung( $lines, 'Hans', '2026-12-30', $fall( AK_Erwerb::KEINE ), 'Glock 17' ), 'bringst du' ), true );
// Stub-Konstanten = echte Werte in class-ak-erwerb.php.
$esrc = (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-erwerb.php' );
foreach ( array( 'KEINE', 'AUSWEIS', 'VERTRAG', 'STRAF', 'WES', 'AB', 'KANTON', 'TEXT_AB', 'TEXT_KANTON', 'TEXT_WES', 'ABKLAERUNG_KUNDE' ) as $k ) {
	$v = constant( 'AK_Erwerb::' . $k );
	check( "Stub AK_Erwerb::$k wie im Plugin", 1 === preg_match( '/const ' . $k . '\s*=\s*' . preg_quote( is_int( $v ) ? (string) $v : "'" . $v . "'", '/' ) . ';/', $esrc ), true );
}

// --- Kein «Reservation»/«reservier» in Texten (Julia 28.12.) ---
$f     = AK_Zuruecklegen::form_html();
// Alle Zeichenketten im PHP-Code (Meldungen, Formular-HTML), ohne Kommentare.
$lit = '';
foreach ( token_get_all( file_get_contents( __DIR__ . '/../armatum-konfigurator/includes/class-ak-zuruecklegen.php' ) ) as $tok ) {
	if ( is_array( $tok ) && in_array( $tok[0], array( T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML, T_ENCAPSED_AND_WHITESPACE ), true ) ) {
		$lit .= $tok[1] . "\n";
	}
}
check( 'PHP-Zeichenketten gelesen', false !== strpos( $lit, 'Wunschtag für die Abholung' ), true );
$texts = array( $f, AK_Zuruecklegen::DANKE, $body, AK_Zuruecklegen::subject( $lines, 'Hans', '2026-12-30' ), $lit );
$src   = file_get_contents( __DIR__ . '/../armatum-konfigurator/assets/konfigurator.js' );
// Nur der Zurücklegen-Teil im JavaScript (ab dem Kommentar bis zur Mail-Funktion).
$a     = strpos( $src, 'Wunschtag für «Zurücklegen»' );
$texts[] = substr( $src, $a, strpos( $src, 'prototype.mailMe' ) - $a );
foreach ( $texts as $i => $tx ) {
	check( 'kein «reserv…» in Text ' . $i, preg_match( '/reserv/i', preg_replace( '#\s//.*|/\*[\s\S]*?\*/#', '', $tx ) ), 0 );
}
check( 'Formular: R1', false !== strpos( $f, '>Zurücklegen, im Laden bezahlen<' ), true );
check( 'Formular: R2', false !== strpos( $f, 'Du möchtest das Paket ansehen und erst bei der Abholung bezahlen? Wir legen es dir zurück. Für die Waffe bringst du die nötigen Erwerbsdokumente im Original und einen Ausweis mit.' ), true );
foreach ( array( '>Name<', '>E-Mail<', '>Telefon<', '>Wunschtag für die Abholung<', '>Nachricht (freiwillig)<' ) as $lab ) {
	check( 'Formular: R3 ' . $lab, false !== strpos( $f, $lab ), true );
}
check( 'Formular: Telefon Pflicht', 1 === preg_match( '/class="ak-zur-tel"[^>]*required/', $f ), true );
check( 'Formular: Auswahlliste Pflicht', 1 === preg_match( '/<select[^>]*class="ak-zur-tag"[^>]*required/', $f ), true );
check( 'Formular: kein Datumsfeld mehr', false === strpos( $f, 'type="date"' ), true );
check( 'R4', AK_Zuruecklegen::DANKE, 'Danke. Wir prüfen die Verfügbarkeit und bestätigen dir innert 1 Arbeitstag, dass wir das Paket zurückgelegt haben.' );
check( 'Formular: R5', false !== strpos( $f, 'Das Zurücklegen ist kostenlos und unverbindlich. Wir halten das Paket 10 Tage ab unserer Bestätigung bereit. Der Kauf kommt erst bei Bezahlung im Laden zustande.' ), true );
check( 'Formular: R5 unter dem Knopf', strpos( $f, 'ak-zur-send' ) < strpos( $f, 'ak-zur-hinweis' ), true );
check( 'Formular: Datenschutz-Satz', false !== strpos( $f, 'Mit dem Senden verwenden wir deine Angaben und die Zusammenstellung nur, um deine Anfrage zu beantworten. Mehr in der <a href="https://armatum.ch/datenschutz/" target="_blank" rel="noopener">Datenschutzerklärung</a>.' ), true );
check( 'Formular: zuerst ausgeblendet', false !== strpos( $f, '<details class="ak-zur" hidden>' ), true );
check( 'Formular: Honeypot', false !== strpos( $f, 'name="website" tabindex="-1"' ), true );
check( 'Formular: keine Nonce im HTML', false === strpos( $f, 'N-ak_zuruecklegen' ), true );
check( 'Formular: kein Häkchen', false === strpos( $f, 'type="checkbox"' ), true );
check( 'Formular: eigene Klassen (nicht .ak-anfrage)', false === strpos( $f, 'class="ak-anfrage' ), true );
check( 'Formular 1.0.28: Einleitung mit data-kunde/data-pflicht (Julia 30.12.)', false !== strpos( $f, 'data-kunde="Du möchtest die Teile ansehen' ) && false !== strpos( $f, 'data-pflicht=" Für bewilligungspflichtige Teile' ) && false !== strpos( $f, '>Du möchtest das Paket ansehen' ), true );

// --- Ablauf (ajax) ---
$GLOBALS['now'] = 2000000000;
$tag            = AK_Zuruecklegen::tage( AK_Zuruecklegen::today(), AK_Zuruecklegen::wochentage(), AK_Zuruecklegen::daten() )[0];
function zur( $post, $ip = '85.1.2.3', $cf = '' ) {
	global $tag;
	$_POST   = array_merge(
		array(
			'nonce'   => 'N-ak_zuruecklegen',
			'name'    => 'Hans Muster',
			'email'   => 'hans@example.ch',
			'phone'   => '079 123 45 67',
			'tag'     => $tag,
			'message' => "Komme am Nachmittag\nGruss",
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
		AK_Zuruecklegen::ajax();
	} catch ( Json_Out $e ) {
		return array( $e->ok, is_array( $e->data ) ? ( $e->data['message'] ?? '' ) : '', $e->status );
	}
	return array( null, 'keine Antwort', 0 );
}
function reset_all() {
	$GLOBALS['mails']       = array();
	$GLOBALS['transients']  = array();
	$GLOBALS['options_set'] = array();
	$GLOBALS['mail_ok']     = true;
	$GLOBALS['now']        += 3600;
	AK_Erwerb::$sperre      = array();
}

$r = zur( array() );
check( 'Erfolg', array( $r[0], $r[1] ), array( true, AK_Zuruecklegen::DANKE ) );
check( 'genau 1 Mail', count( $GLOBALS['mails'] ), 1 );
$m = $GLOBALS['mails'][0];
check( 'Empfänger nur info@', $m['to'], 'info@armatum.ch' );
check( 'Konstante TO', AK_Zuruecklegen::TO, 'info@armatum.ch' );
check( 'kein Cc/Bcc', count( preg_grep( '/^(cc|bcc)\s*:/i', $m['headers'] ) ), 0 );
check( 'Reply-To Kunde', in_array( 'Reply-To: Hans Muster <hans@example.ch>', $m['headers'], true ), true );
check( 'Absender Shop-Adresse', $m['from'], 'shop@armatum.ch' );
check( 'Betreff mit Abholtag', $m['subject'], 'Zurücklegen: SIG MCX Spear LT 11.5" – Hans Muster – Abholung ' . str_replace( ',', '', AK_Zuruecklegen::datum( $tag ) ) );
check( 'Mail: Lagerstand', false !== strpos( $m['msg'], 'An Lager (3 Stk.)' ), true );
check( 'Mail: Link ohne fremde Parameter', false === strpos( $m['msg'], 'einstieg' ), true );
check( 'nichts gespeichert ausser Sperre', $GLOBALS['options_set'], array() );
check( 'Sperre gesalzen, eigene', array_keys( $GLOBALS['transients'] ), array( 'ak_zur_ip_' . wp_hash( 'ak_zuruecklegen|85.1.2.3' ) ) );
check( 'Sperre 60 s', $GLOBALS['transients'][ AK_Zuruecklegen::sperre_key( '85.1.2.3' ) ][1] - $GLOBALS['now'], 60 );
check( 'keine Personendaten im Transient', false === strpos( serialize( $GLOBALS['transients'] ), 'hans' ), true );
$r = zur( array() );
check( 'zweites Mal gleiche IP: 429', array( $r[0], $r[2], count( $GLOBALS['mails'] ) ), array( false, 429, 1 ) );
check( 'Sperre der Anfrage unabhängig', AK_Anfrage::sperre_key( '85.1.2.3' ) !== AK_Zuruecklegen::sperre_key( '85.1.2.3' ), true );
$GLOBALS['now'] += 61;
$r = zur( array() );
check( 'nach 61 s wieder möglich', $r[0], true );

// Lager serverseitig
reset_all();
$r = zur( array( 'ids' => '22,21' ) );
check( 'Teil auf Bestellung: abgelehnt 409', array( $r[0], $r[2] ), array( false, 409 ) );
check( 'Teil auf Bestellung: klare Meldung', $r[1], 'Zurücklegen geht nur, wenn alles an Lager ist. Nicht an Lager: EOTech EXPS3. Du kannst das Paket in den Warenkorb legen oder als Anfrage senden.' );
check( 'Teil auf Bestellung: keine Mail, keine Sperre', array( count( $GLOBALS['mails'] ), count( $GLOBALS['transients'] ) ), array( 0, 0 ) );
$r = zur( array( 'weapon' => '11', 'ids' => '20', 'url' => 'https://armatum.ch/konfigurator/?waffe=11&teile=20' ) );
check( 'Waffe auf Bestellung: abgelehnt', array( $r[2], false !== strpos( $r[1], 'Ruger SFAR' ) ), array( 409, true ) );
$r = zur( array( 'ids' => '23' ) );
check( 'nicht lieferbar: abgelehnt', $r[2], 409 );
$GLOBALS['lager'][20] = 'onbackorder';
$r = zur( array() );
check( 'Lager hat sich seit dem Laden der Seite geändert: abgelehnt', $r[2], 409 );
$GLOBALS['lager'][20] = 'instock';

// Wunschtag serverseitig
$morgen = gmdate( 'Y-m-d', strtotime( AK_Zuruecklegen::today() . ' +1 day' ) );
$spaet  = strtotime( AK_Zuruecklegen::today() . ' 12:00 UTC +31 days' ); // erster Donnerstag nach dem Fenster
while ( 4 !== (int) gmdate( 'N', $spaet ) ) {
	$spaet += 86400;
}
$spaet = gmdate( 'Y-m-d', $spaet );
$cases = array(
	'Wunschtag fehlt'    => array( array( 'tag' => '' ), 'Wunschtag' ),
	'Wunschtag morgen'   => array( array( 'tag' => $morgen ), AK_Zuruecklegen::ladentag( new DateTimeImmutable( $morgen ), AK_Zuruecklegen::wochentage(), AK_Zuruecklegen::daten() ) ? 'ab ' : 'Donnerstag oder' ),
	'Wunschtag zu spät'  => array( array( 'tag' => $spaet ), 'spätestens' ),
	'Name fehlt'         => array( array( 'name' => ' ' ), 'Namen' ),
	'E-Mail umgebaut'    => array( array( 'email' => 'a@b.ch<x>' ), 'E-Mail' ),
	'Telefon fehlt'      => array( array( 'phone' => '' ), 'Telefonnummer' ),
	'Telefon mit Text'   => array( array( 'phone' => 'ruf an' ), 'Telefonnummer' ),
	'nur Waffe'          => array( array( 'ids' => '' ), 'Zusammenstellung' ),
	'Teil statt Waffe'   => array( array( 'weapon' => '20', 'ids' => '21' ), 'Zusammenstellung' ),
	'fremder Link'       => array( array( 'url' => 'https://evil.example/?waffe=10' ), 'Zusammenstellung' ),
);
$so = strtotime( AK_Zuruecklegen::today() . ' 12:00 UTC' );
while ( 1 !== (int) gmdate( 'N', $so ) || gmdate( 'Y-m-d', $so ) < AK_Zuruecklegen::fenster( AK_Zuruecklegen::today() )[0] ) {
	$so += 86400;
}
$cases['Wunschtag Montag'] = array( array( 'tag' => gmdate( 'Y-m-d', $so ) ), 'Donnerstag oder' );
foreach ( $cases as $name => $cs ) {
	reset_all();
	$r = zur( $cs[0] );
	check( $name . ': abgelehnt', array( $r[0], $r[2], false !== strpos( $r[1], $cs[1] ) ), array( false, 400, true ) );
	check( $name . ': keine Mail', count( $GLOBALS['mails'] ), 0 );
}
reset_all();
AK_Erwerb::$sperre = array( 'Gesperrt.' );
$r = zur( array() );
check( 'Erwerbssperre: abgelehnt', array( $r[2], count( $GLOBALS['mails'] ) ), array( 400, 0 ) );

// Honeypot, Nonce, Testmodus, Versandfehler
reset_all();
$r = zur( array( 'website' => 'http://spam.example' ) );
check( 'Honeypot: wie Erfolg, keine Mail', array( $r[0], count( $GLOBALS['mails'] ) ), array( true, 0 ) );
$r = zur( array( 'nonce' => 'N-ak_anfrage' ) );
check( 'Nonce der Anfrage gilt nicht: 403', array( $r[2], count( $GLOBALS['mails'] ), count( $GLOBALS['transients'] ) ), array( 403, 0, 0 ) );
try {
	AK_Zuruecklegen::ajax_nonce();
} catch ( Json_Out $e ) {
	check( 'Nonce-Endpunkt', $e->data['nonce'], 'N-ak_zuruecklegen' );
}
AK_Data::$visible = false;
$r = zur( array() );
check( 'Testmodus: 403', array( $r[2], count( $GLOBALS['mails'] ) ), array( 403, 0 ) );
AK_Data::$visible = true;
$GLOBALS['mail_ok'] = false;
$r = zur( array() );
check( 'Versandfehler: 500 mit info@, Sperre frei', array( $r[2], false !== strpos( $r[1], 'info@armatum.ch' ), count( $GLOBALS['transients'] ) ), array( 500, true, 0 ) );

// Header-Injection
reset_all();
$r = zur( array( 'name' => "Eva\r\nBcc: alle@example.ch" ) );
$m = $GLOBALS['mails'][0];
check( 'Injection: Erfolg', $r[0], true );
check( 'Injection: kein Zeilenumbruch in Headern', preg_grep( "/[\r\n]/", $m['headers'] ), array() );
check( 'Injection: Betreff einzeilig', 0 === preg_match( "/[\r\n]/", $m['subject'] ), true );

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
	list( $ok, $msg, $st ) = zur( array(), '85.9.9.' . ( $ip++ ) );
	if ( $c[1] ) {
		check( 'Herkunft Zurücklegen ' . $name . ': angenommen', array( $ok, count( $GLOBALS['mails'] ) > 0 ), array( true, true ) );
	} else {
		check( 'Herkunft Zurücklegen ' . $name . ': 403, keine Mail', array( $ok, $st, $msg, count( $GLOBALS['mails'] ) ), array( false, 403, AK_Herkunft::MELDUNG, 0 ) );
	}
}
unset( $GLOBALS['herkunft'] );

// --- 1.0.28 (Runde 01.01., P5): Geschlossene Tage ----------------------------------------------------------------
$GLOBALS['opts'] = array();
check( 'P5: Vorbelegung 2027-05-27 (nie gespeichert)', AK_Zuruecklegen::geschlossen(), array( '2027-05-27' ) );
check( 'P5: Tage ohne Schliesstag (Do 27.05. fällt weg)', AK_Zuruecklegen::tage( '2027-05-20', array( 4 ), array(), array( '2027-05-27' ) ), array( '2027-06-03', '2027-06-10', '2027-06-17' ) );
check( 'P5: Schliesstag schlägt einzelnes Datum', AK_Zuruecklegen::tage( '2027-05-20', array(), array( '2027-05-27', '2027-05-29' ), array( '2027-05-27' ) ), array( '2027-05-29' ) );
check( 'P5: tag_fehler Schliesstag', AK_Zuruecklegen::tag_fehler( '2027-05-27', '2027-05-20', array( 4 ), array() ), AK_Zuruecklegen::GESCHLOSSEN_TEXT );
check( 'P5: tag_fehler nächster Donnerstag ok', AK_Zuruecklegen::tag_fehler( '2027-06-03', '2027-05-20', array( 4 ), array() ), '' );
check( 'P5: Text', AK_Zuruecklegen::GESCHLOSSEN_TEXT, 'An diesem Tag ist unser Laden geschlossen. Bitte wähle einen anderen Abholtag.' );
$GLOBALS['opts'] = array( 'ak_zur_geschlossen' => array() );
check( 'P5: leer gespeichert = keine Schliesstage', AK_Zuruecklegen::geschlossen(), array() );
check( 'P5: tag_fehler ohne Schliesstage: 27.05. ok', AK_Zuruecklegen::tag_fehler( '2027-05-27', '2027-05-20', array( 4 ), array() ), '' );
$GLOBALS['opts'] = array( 'ak_zur_geschlossen' => array( '2027-01-07', 'unsinn', '2027-02-30' ) );
check( 'P5: gespeicherte Liste, Ungültiges fällt weg', AK_Zuruecklegen::geschlossen(), array( '2027-01-07' ) );
check( 'P5: cfg() enthält künftige Schliesstage (zu)', AK_Zuruecklegen::cfg( '2027-01-01' )['zu'], array( '2027-01-07' ) );
check( 'P5: cfg() ohne vergangene Schliesstage', AK_Zuruecklegen::cfg( '2027-01-08' )['zu'], array() );
$GLOBALS['opts'] = array();

// Ivo 02.01. H4/H6: Mail an info@ ohne white-space:pre-wrap neben nl2br (Zeilen doppelt), Ladenzeit Do 16–19 Uhr.
$src = (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-zuruecklegen.php' );
check( 'H4: Mail nur nl2br, kein pre-wrap', array( false !== strpos( $src, 'nl2br( esc_html( $c[\'message\'] ) )' ), false === strpos( $src, 'pre-wrap' ) ), array( true, true ) );
check( 'H6: keine Ladenzeit 17–21 Uhr mehr', false === strpos( $src, '17–21' ), true );

echo ( $fail ? "\n$fail von $n Prüfungen fehlgeschlagen\n" : "\nAlle $n Prüfungen ok\n" );
exit( $fail ? 1 : 0 );
