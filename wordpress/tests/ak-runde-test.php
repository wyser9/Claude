<?php
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
/**
 * 1.0.28, Runde 01.01. (Pascal, Viktor): Verbesserungen aus der Abbruch-Analyse.
 * Aufruf: php wordpress/tests/ak-runde-test.php
 * Baut Testseiten mit ak-mobile/gen.php und prüft sie mit Playwright (ak-runde/check.js) am Computer und am Handy.
 * Screenshots: AK_SHOTS (Ordner), sonst temporär.
 */
$root   = dirname( __DIR__, 2 );
$plugin = $root . '/wordpress/armatum-konfigurator';
$count  = 0;
$fails  = 0;
function check( $label, $ok ) {
	global $count, $fails;
	$count++;
	if ( ! $ok ) {
		$fails++;
	}
	echo ( $ok ? 'ok      ' : 'FEHLER  ' ) . $label . "\n";
}
$tmp = sys_get_temp_dir() . '/ak-runde-' . getmypid();
@mkdir( $tmp );
/** Testseite bauen: $env = Umgebungsvariablen für gen.php. */
function seite( $name, $env ) {
	global $tmp, $root, $plugin;
	$e = '';
	foreach ( $env as $k => $v ) {
		$e .= $k . '=' . escapeshellarg( $v ) . ' ';
	}
	exec( 'cd ' . escapeshellarg( $tmp ) . ' && ' . $e . 'php ' . escapeshellarg( $root . '/wordpress/tests/ak-mobile/gen.php' ) . ' ' . escapeshellarg( $plugin ) . ' ' . escapeshellarg( $tmp . '/' . $name ) . ' 1 2>&1', $o, $rc );
	check( 'Testseite ' . $name . ( $rc ? ': ' . implode( ' ', $o ) : '' ), 0 === $rc );
}
$bestell = array( 'AK_WAFFE_LAGER' => 'onbackorder', 'AK_LIEFERTERMIN' => 'im Februar 2027' );

// P1: mitlaufende Zusammenfassung am Computer
seite( 'p1-aktiv.html', $bestell );
seite( 'p1-leer.html', $bestell + array( 'AK_RESTORE' => '' ) );
seite( 'p1-lager.html', array( 'AK_WAFFE_LAGER' => 'instock' ) );
$css = (string) file_get_contents( $plugin . '/assets/konfigurator.css' );
check( 'P1 CSS: Leiste am Computer nur mit body.ak-desk-bar', false !== strpos( $css, 'body.ak-desk-bar .ak-bar {' ) && false !== strpos( $css, '.ak-bar { display: none; }' ) );
check( 'P1 CSS: Lieferzeit-Zeile am Handy aus', false !== strpos( $css, '@media (max-width: 860px) { .ak-bar-liefer { display: none !important; } }' ) );

// P2: Montage-Empfehlung (ohne vorgewählte Teile)
seite( 'p2-ar.html', array( 'AK_RESTORE' => '' ) );
seite( 'p2-repetierer.html', array( 'AK_RESTORE' => '', 'AK_PLATTFORM' => '' ) );
seite( 'p2-freiraum.html', array( 'AK_RESTORE' => '', 'AK_PLATTFORM' => '', 'AK_FREIRAUM' => '10' ) );
seite( 'p2-link.html', array( 'AK_RESTORE' => '106,301' ) );
$js = (string) file_get_contents( $plugin . '/assets/konfigurator.js' );
check( 'P2 JS: Zielfernrohr ohne Vorwahl, Adapterplatte wie bisher', false !== strpos( $js, "if (!\$pick.length && this.optic.direct) { \$pick = \$step.find('.ak-mounts input').first(); }" ) );
$data = (string) file_get_contents( $plugin . '/includes/class-ak-data.php' );
check( 'P2 PHP: Tiefe der Optik im Payload (nur Optiken)', false !== strpos( $data, "'optik' === self::role( \$product_id ) ? array( 'depth' => round( self::optic_depth( \$product_id ), 1 ) ) : array()" ) );
check( 'P2 PHP: Freiraum der Waffe in den Daten', false !== strpos( (string) file_get_contents( $plugin . '/includes/class-ak-frontend.php' ), "\$weapon['clearance']    = AK_Data::clearance( \$weapon_id );" ) );

// P4: Waffe mit Ausnahmebewilligung
seite( 'p4-ausnahme.html', array( 'AK_AUSNAHME' => '1' ) );
require_once $plugin . '/includes/class-ak-anfrage.php';
check( 'P4 Texte als Konstanten (Julia prüft)', 'Paket als Anfrage senden' === AK_Anfrage::AUSNAHME_KNOPF && 'Unverbindlich: Wir prüfen deine Anfrage und melden uns.' === AK_Anfrage::AUSNAHME_SATZ );
check( 'P4 Server liefert ausnahme im Erwerb-Aufruf', false !== strpos( (string) file_get_contents( $plugin . '/includes/class-ak-frontend.php' ), "'ausnahme'      => ! empty( \$r['waffe_ausnahme'] )," ) );

// P5: Geschlossene Tage beim Zurücklegen (Uhr im Browser auf Do 20.05.2027)
seite( 'p5-standard.html', array( 'AK_ALLES_LAGER' => '1' ) );
seite( 'p5-offen.html', array( 'AK_ALLES_LAGER' => '1', 'AK_OPTS' => '{"ak_zur_geschlossen":[]}' ) );
seite( 'p5-liste.html', array( 'AK_ALLES_LAGER' => '1', 'AK_OPTS' => '{"ak_zur_geschlossen":["2027-06-03","2027-06-10"]}' ) );
$set = (string) file_get_contents( $plugin . '/includes/class-ak-settings.php' );
check( 'P5 Einstellung «Geschlossene Tage» unter WooCommerce → Konfigurator', false !== strpos( $set, '<label for="ak_zur_geschlossen">Geschlossene Tage</label>' ) && false !== strpos( $set, "update_option( 'ak_zur_geschlossen', \$zur_zu, false );" ) );
// 1.0.27.1 (Ivo 02.01.): Speichern leert den Seiten-Cache immer (Samstage aus Snippet 109), auch mit Schliesstagen.
check( 'P5 Speichern speichert die Schliesstage und leert den Seiten-Cache immer', (bool) preg_match( "/update_option\\( 'ak_zur_geschlossen', \\\$zur_zu, false \\);\\s*(\\/\\/[^\\n]*\\s*)*AK_Data::purge_page_cache\\(\\);/", $set ) && false === strpos( $set, '$zur_alt' ) );

// Runde 3, P6: Lampe je Slot (unten/seite), 241 Klemme unten, 242 Klemme oben
foreach ( array( 'unten', 'seite' ) as $sl ) {
	foreach ( array( 241, 242 ) as $li ) {
		seite( 'p6-' . $sl . '-' . $li . '.html', array( 'AK_RESTORE' => '102,' . $li, 'AK_LAMPE_SLOT' => $sl ) );
	}
}
check( 'P6 JS: Lampe/Laser je Slot platziert', false !== strpos( $js, "var FLEX_GROUPS = ['lampe', 'laser'];" ) && false !== strpos( $js, 'flex = flexPlacement(x.item, x.item.slot || x.g.slot);' ) );

// Runde 3, P7: ?teile= mit Eltern-ID eines variablen Produkts (200 → Variante 202)
seite( 'p7-eltern.html', array( 'AK_RESTORE' => '102,200,202' ) );
$h7 = (string) file_get_contents( $tmp . '/p7-eltern.html' );
check( 'P7 Eltern-ID in ?teile= wird zur passenden Variante (ohne Doppel)', false !== strpos( $h7, '"restore":[102,202]' ) );
seite( 'p7-eltern-allein.html', array( 'AK_RESTORE' => '102,200' ) );
check( 'P7 Eltern-ID allein wird zur Variante', false !== strpos( (string) file_get_contents( $tmp . '/p7-eltern-allein.html' ), '"restore":[102,202]' ) );
seite( 'p7-fremd.html', array( 'AK_RESTORE' => '102,777' ) );
check( 'P7 unbekannte ID bleibt unverändert', false !== strpos( (string) file_get_contents( $tmp . '/p7-fremd.html' ), '"restore":[102,777]' ) );

exec( 'command -v node', $o2, $has_node );
if ( 0 !== $has_node ) {
	echo "Browserteil übersprungen: node fehlt.\n";
} else {
	$np    = trim( (string) shell_exec( 'npm root -g 2>/dev/null' ) );
	$shots = getenv( 'AK_SHOTS' ) ? getenv( 'AK_SHOTS' ) : $tmp;
	$cmd   = ( $np ? 'NODE_PATH=' . escapeshellarg( $np ) . ' ' : '' ) . 'node ' . escapeshellarg( __DIR__ . '/ak-runde/check.js' ) . ' ' . escapeshellarg( $tmp ) . ' ' . escapeshellarg( $shots ) . ' 2>&1';
	exec( $cmd, $o3, $r3 );
	echo implode( "\n", $o3 ) . "\n";
	check( 'Browser: ak-runde/check.js', 0 === $r3 );
}
array_map( 'unlink', glob( $tmp . '/*' ) ?: array() );
@rmdir( $tmp );
echo "\n{$count} Prüfungen, {$fails} Fehler\n";
exit( $fails ? 1 : 0 );
