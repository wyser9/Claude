<?php
/**
 * Ab 1.0.28 (Ivo 31.12.): Herkunftsprüfung der schreibenden bzw. mailsendenden wc-ajax-Endpunkte (AK_Herkunft).
 * Aufruf: php wordpress/tests/ak-herkunft-test.php
 * Kein Nonce aus der gecachten Seite: eine veraltete Seite (Stunden/Tage im WP Super Cache) darf keinen Fehlalarm geben.
 * Ende-zu-Ende mit Mail: ak-anfrage-test.php und ak-zuruecklegen-test.php (Abschnitt «Herkunft»).
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['home'] = 'https://armatum.ch';
$GLOBALS['site'] = 'https://armatum.ch';
$GLOBALS['filters'] = array();
$GLOBALS['actions'] = array();
function home_url( $p = '' ) { return $GLOBALS['home'] . $p; }
function site_url( $p = '' ) { return $GLOBALS['site'] . $p; }
function apply_filters( $h, $v ) { foreach ( $GLOBALS['filters'][ $h ] ?? array() as $f ) { $v = $f( $v ); } return $v; }
function do_action( $h, ...$a ) { $GLOBALS['actions'][] = array( $h, $a ); }
class Json_Out extends Exception { public $data; public $status; public function __construct( $d, $s ) { $this->data = $d; $this->status = $s; parent::__construct( 'json' ); } }
function wp_send_json_error( $d = null, $s = null ) { throw new Json_Out( $d, $s ); }
$plugin = dirname( __DIR__ ) . '/armatum-konfigurator';
require $plugin . '/includes/class-ak-herkunft.php';

$n = 0;
$fail = 0;
function check( $name, $got, $want ) {
	global $n, $fail;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . var_export( $want, true ) . "\n  erhalten: " . var_export( $got, true ) . "\n";
	} else {
		echo "ok   $name\n";
	}
}
function pruefe( $server ) {
	$_SERVER = $server;
	try {
		AK_Herkunft::pruefen( 'test' );
	} catch ( Json_Out $e ) {
		return $e->status;
	}
	return 'durch';
}

// --- Hosts ---------------------------------------------------------------------------------------------------
check( 'Hosts: Shop mit und ohne www', AK_Herkunft::hosts(), array( 'armatum.ch', 'www.armatum.ch' ) );
$GLOBALS['home'] = 'https://www.armatum.ch/shop';
check( 'Hosts: home mit www und Pfad, site ohne', AK_Herkunft::hosts(), array( 'www.armatum.ch', 'armatum.ch' ) );
$GLOBALS['home'] = 'http://localhost:8080';
$GLOBALS['site'] = 'http://localhost:8080';
check( 'Hosts: Testumgebung mit Port', AK_Herkunft::hosts(), array( 'localhost:8080', 'www.localhost:8080' ) );
$GLOBALS['home'] = $GLOBALS['site'] = 'https://armatum.ch';
$GLOBALS['filters']['ak_erlaubte_hosts'][] = function ( $h ) { $h[] = 'staging.armatum.ch'; return $h; };
check( 'Hosts: Filter ak_erlaubte_hosts', in_array( 'staging.armatum.ch', AK_Herkunft::hosts(), true ), true );
$GLOBALS['filters'] = array();

check( 'host_of: Gross/Punkt am Ende', AK_Herkunft::host_of( 'https://ARMATUM.CH./konfigurator/' ), 'armatum.ch' );
check( 'host_of: Standardport weg', AK_Herkunft::host_of( 'https://armatum.ch:443' ), 'armatum.ch' );
check( 'host_of: anderer Port bleibt', AK_Herkunft::host_of( 'https://armatum.ch:8443' ), 'armatum.ch:8443' );
check( 'host_of: kein http(s)', AK_Herkunft::host_of( 'file:///tmp/x.html' ), '' );
check( 'host_of: Unsinn', AK_Herkunft::host_of( 'null' ), '' );

// --- erlaubt() -----------------------------------------------------------------------------------------------
$h     = array( 'armatum.ch', 'www.armatum.ch' );
$faelle = array(
	'Origin Shop'                                 => array( array( 'HTTP_ORIGIN' => 'https://armatum.ch' ), true ),
	'Origin www'                                  => array( array( 'HTTP_ORIGIN' => 'https://www.armatum.ch' ), true ),
	'Origin http (Weiterleitung, gleicher Host)'  => array( array( 'HTTP_ORIGIN' => 'http://armatum.ch' ), true ),
	'Origin fremd'                                => array( array( 'HTTP_ORIGIN' => 'https://boese.example' ), false ),
	'Origin Subdomain-Trick'                      => array( array( 'HTTP_ORIGIN' => 'https://armatum.ch.boese.example' ), false ),
	'Origin Vorsilbe'                             => array( array( 'HTTP_ORIGIN' => 'https://nicht-armatum.ch' ), false ),
	'Origin anderer Port'                         => array( array( 'HTTP_ORIGIN' => 'https://armatum.ch:8443' ), false ),
	'Origin null (Sandbox, Datei)'                => array( array( 'HTTP_ORIGIN' => 'null' ), false ),
	'Origin fremd schlägt Referer Shop'           => array( array( 'HTTP_ORIGIN' => 'https://boese.example', 'HTTP_REFERER' => 'https://armatum.ch/' ), false ),
	'ohne Origin, Referer Shop'                   => array( array( 'HTTP_REFERER' => 'https://armatum.ch/konfigurator/?waffe=1' ), true ),
	'ohne Origin, Referer fremd mit Shop im Pfad' => array( array( 'HTTP_REFERER' => 'https://boese.example/https://armatum.ch/' ), false ),
	'ohne Origin, Referer mit Benutzerteil'       => array( array( 'HTTP_REFERER' => 'https://armatum.ch@boese.example/' ), false ),
	'ohne Origin und Referer'                     => array( array(), false ),
	'leere Header'                                => array( array( 'HTTP_ORIGIN' => '', 'HTTP_REFERER' => '' ), false ),
);
foreach ( $faelle as $name => $c ) {
	check( 'erlaubt: ' . $name, AK_Herkunft::erlaubt( $c[0], $h ), $c[1] );
}

// --- Veraltete Seite aus dem Cache: kein Fehlalarm -------------------------------------------------------------
// Die Seite trägt keinen Nonce; Origin/Referer hängen nicht vom Alter der Seite ab. Simuliert: Seite vor 3 Tagen gecacht,
// Knopf heute gedrückt (Browser schickt Origin; ältere Browser nur den Referer mit der alten Adresse samt Auswahl).
check( 'Veraltete Seite (Origin): durch', pruefe( array( 'HTTP_ORIGIN' => 'https://armatum.ch' ) ), 'durch' );
check( 'Veraltete Seite (nur Referer, alte Adresse): durch', pruefe( array( 'HTTP_REFERER' => 'https://armatum.ch/konfigurator/?waffe=32067&teile=101,201&einstieg=teilen' ) ), 'durch' );
check( 'Fremde Seite: 403', pruefe( array( 'HTTP_ORIGIN' => 'https://boese.example' ) ), 403 );
check( 'Fremde Seite: Aktion ak_herkunft_abgelehnt', end( $GLOBALS['actions'] ), array( 'ak_herkunft_abgelehnt', array( 'test' ) ) );
check( 'Ohne Header: 403', pruefe( array() ), 403 );

// --- Statisch: welche Endpunkte prüfen ---------------------------------------------------------------------------
$inc  = $plugin . '/includes/';
$soll = array(
	'class-ak-cart.php'         => array( 'ajax_add_package', 'ak_add_package' ),
	'class-ak-mail.php'         => array( 'ajax', 'ak_mail' ),
	'class-ak-anfrage.php'      => array( 'ajax', 'ak_anfrage' ),
	'class-ak-zuruecklegen.php' => array( 'ajax', 'ak_zuruecklegen' ),
	'class-ak-merkliste.php'    => array( 'ajax', 'ak_merkliste' ),
	'class-ak-report.php'       => array( 'ajax', 'ak_report' ),
);
foreach ( $soll as $f => $c ) {
	$src  = (string) file_get_contents( $inc . $f );
	$a    = strpos( $src, 'public static function ' . $c[0] . '()' );
	$body = substr( $src, $a, 900 );
	$p    = strpos( $body, "AK_Herkunft::pruefen( '" . $c[1] . "' );" );
	// Vor jedem Lesen der Formulardaten und vor jeder Mail.
	$post = strpos( $body, '$_POST' );
	check( 'Endpunkt ' . $c[1] . ': prüft Herkunft vor $_POST', false !== $a && false !== $p && ( false === $post || $p < $post ), true );
	check( 'Endpunkt ' . $c[1] . ': registriert', false !== strpos( $src, "'wc_ajax_" . $c[1] . "'" ), true );
}
check( 'Erwerb (nur lesen) ohne Herkunftsprüfung', false === strpos( (string) file_get_contents( $inc . 'class-ak-frontend.php' ), 'AK_Herkunft::pruefen' ), true );
$all = '';
foreach ( glob( $inc . '*.php' ) as $f ) { $all .= file_get_contents( $f ); }
preg_match_all( "/'wc_ajax_(ak_[a-z_]+)'/", $all, $m );
sort( $m[1] );
check( 'Alle wc-ajax-Endpunkte erfasst', $m[1], array( 'ak_add_package', 'ak_anfrage', 'ak_anfrage_nonce', 'ak_erwerb', 'ak_mail', 'ak_merkliste', 'ak_report', 'ak_zuruecklegen', 'ak_zuruecklegen_nonce' ) );
check( 'Plugin lädt AK_Herkunft', false !== strpos( (string) file_get_contents( $plugin . '/armatum-konfigurator.php' ), "includes/class-ak-herkunft.php'" ), true );
$js = (string) file_get_contents( $plugin . '/assets/konfigurator.js' );
check( 'JS: Paket ohne Nonce aus der Seite', 0 === preg_match( '/nonce/i', substr( $js, strpos( $js, 'cfg.ajaxUrl, data' ) - 600, 600 ) ), true );

echo ( $fail ? "\n$fail von $n Prüfungen fehlgeschlagen\n" : "\nAlle $n Prüfungen ok\n" );
exit( $fail ? 1 : 0 );
