<?php
/**
 * Integrationstest Werksgriff (ab 1.0.23, Felder _ak_werks_griff, _ak_griff_winkel, _ak_neigung).
 * Prüft: /ak/v1/setup setzt und normalisiert das Polygon (Rechteck wird zu 4 Ecken), ungültige Werte löschen es, wirkt
 * nur mit Steckplatz Griff (Schnittstelle + Punkt G), Hinweis zur Lage von G, Winkel begrenzt (±45°), kein Leeren des
 * Auswahl-Caches (Version und Merker «Auswahl leer» unverändert), Felder in der Vorschau (data-config).
 * Die Darstellung (Abdeckung, Drehen, Spiegeln) prüft ak-werksgriff/check.js im Browser.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-werksgriff-test.php
 * Ohne AK_WP_LOAD wird der Test übersprungen.
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = '/konfigurator/';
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
function setup( $id, $set ) {
	wp_set_current_user( 1 );
	$r = new WP_REST_Request( 'POST', '/ak/v1/setup' );
	$r->set_param( 'ids', array( $id ) );
	$r->set_param( 'set', $set );
	$r->set_param( 'measure', false );
	$res = rest_do_request( $r );
	wp_set_current_user( 0 );
	return $res->get_data()['results'][0]['state'];
}

wp_set_current_user( 1 );
$img = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'ak-test-wg', 'post_mime_type' => 'image/png' ) );
update_post_meta( $img, '_wp_attached_file', 'ak-test-wg.png' );
update_post_meta( $img, '_wp_attachment_metadata', array( 'width' => 1200, 'height' => 600, 'file' => 'ak-test-wg.png' ) );
$mk = function ( $name ) use ( $img ) {
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( '100' );
	$p->set_image_id( $img );
	return $p->save();
};
$w = $mk( 'AAA Testpistole Werksgriff' );
$g = $mk( 'AAA Testgriff 1911' );
setup( $w, array( 'role' => 'waffe', 'p1' => '10,50', 'p2' => '1190,50', 'ref_mm' => '220', 'anchor' => '700,150', 'waffenart' => 'pistole' ) );
setup( $g, array( 'role' => 'zubehoer', 'gruppe' => 'griff', 'schnittstelle' => 'ak-test-1911-griff', 'p1' => '0,10', 'p2' => '0,250', 'ref_mm' => '48', 'anchor' => '225,10' ) );

// Ohne Steckplatz Griff: gespeichert, aber ohne Wirkung und mit Hinweis.
AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
$ver = AK_Data::cache_version();
$emp = get_option( AK_Data::EMPTY_MARK . $w );
$st  = setup( $w, array( 'werks_griff' => '700,300; 820,300; 760.04,540; 640,540' ) );
check( 'normalisiert', get_post_meta( $w, '_ak_werks_griff', true ), '700,300;820,300;760,540;640,540' );
check( 'ohne Steckplatz Griff: nicht aktiv', AK_Data::werks_griff( $w ), null );
check( 'ohne Steckplatz Griff: Hinweis', false !== strpos( $st['werks_griff_hinweis'], 'Steckplatz Griff' ), true );
check( 'kein Leeren des Auswahl-Caches (Version)', AK_Data::cache_version(), $ver );
check( 'Merker «Auswahl leer» unverändert', get_option( AK_Data::EMPTY_MARK . $w ), $emp );

// Mit Steckplatz Griff und G oben vorne an der Schale.
setup( $w, array( 'slot_griff_if' => 'ak-test-1911-griff', 'slot_griff_anchor' => '820,300' ) );
AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
$ver = AK_Data::cache_version();
$emp = get_option( AK_Data::EMPTY_MARK . $w );
$st  = setup( $w, array( 'werks_griff' => '700,300;820,300;760,540;640,540', 'griff_winkel' => '14,04' ) );
check( 'aktiv', AK_Data::werks_griff( $w ), array( array( 700.0, 300.0 ), array( 820.0, 300.0 ), array( 760.0, 540.0 ), array( 640.0, 540.0 ) ) );
check( 'REST: Feld, aktiv, kein Hinweis', array( $st['werks_griff'], $st['werks_griff_aktiv'], $st['werks_griff_hinweis'] ), array( '700,300;820,300;760,540;640,540', true, '' ) );
check( 'Griffwinkel mit Komma', array( get_post_meta( $w, '_ak_griff_winkel', true ), $st['griff_winkel'] ), array( '14.04', 14.04 ) );
check( 'Werksgriff/Winkel: Cache-Version unverändert', AK_Data::cache_version(), $ver );
check( 'Werksgriff/Winkel: Merker unverändert', get_option( AK_Data::EMPTY_MARK . $w ), $emp );
check( 'Griff passt (Teil der Auswahl)', in_array( $g, AK_Data::options_for_weapon( $w, false )['parts']['griff'] ?? array(), true ), true );
AK_Data::release( $w );

// G weit weg: Hinweis.
setup( $w, array( 'slot_griff_anchor' => '200,100' ) );
check( 'G ausserhalb: Hinweis', '' !== AK_Data::werks_griff_hinweis( $w ), true );
setup( $w, array( 'slot_griff_anchor' => '820,300' ) );

// Rechteck → 4 Ecken; ungültig/leer → gelöscht; Winkel begrenzt.
setup( $w, array( 'werks_griff' => '820,540,640,300' ) );
check( 'Rechteck → Polygon', get_post_meta( $w, '_ak_werks_griff', true ), '640,300;820,300;820,540;640,540' );
setup( $w, array( 'werks_griff' => '700,300;820,300' ) );
check( 'zwei Punkte → gelöscht', get_post_meta( $w, '_ak_werks_griff', true ), '' );
setup( $w, array( 'werks_griff' => '700,300;800,300;900,300' ) );
check( 'Fläche 0 → gelöscht', get_post_meta( $w, '_ak_werks_griff', true ), '' );
setup( $w, array( 'werks_griff' => '700,300;820,300;760,540;640,540' ) );
$st = setup( $g, array( 'neigung' => '70' ) );
check( 'Neigung auf 45° begrenzt', array( get_post_meta( $g, '_ak_neigung', true ), $st['neigung'] ), array( '45', 45.0 ) );
setup( $g, array( 'neigung' => 'abc' ) );
check( 'Neigung ungültig → gelöscht', get_post_meta( $g, '_ak_neigung', true ), '' );
setup( $g, array( 'neigung' => '-3.5' ) );

// Vorschau: Felder in data-config.
wp_set_current_user( 1 );
$html = AK_Frontend::render( $w, 0, array() );
// 1.0.27: Daten als <script type="application/json" class="ak-config"> statt Attribut data-config.
preg_match( '#<script type="application/json" class="ak-config">(.*?)</script>#s', $html, $m );
$cfg = json_decode( $m[1] ?? '', true );
check( 'data-config: werksGriff', $cfg['weapon']['werksGriff'] ?? null, array( array( 700, 300 ), array( 820, 300 ), array( 760, 540 ), array( 640, 540 ) ) );
check( 'data-config: griffWinkel', $cfg['weapon']['griffWinkel'] ?? null, 14.04 );
$grp = array_values( array_filter( $cfg['groups'] ?? array(), function ( $x ) { return 'griff' === $x['key']; } ) );
check( 'data-config: Neigung am Griff', $grp[0]['items'][0]['neigung'] ?? null, -3.5 );

// Leer → gelöscht.
setup( $w, array( 'werks_griff' => '', 'griff_winkel' => '0' ) );
check( 'leer → gelöscht', array( get_post_meta( $w, '_ak_werks_griff', true ), get_post_meta( $w, '_ak_griff_winkel', true ) ), array( '', '' ) );

wp_set_current_user( 1 );
foreach ( array( $w, $g ) as $id ) {
	wp_delete_post( $id, true );
	delete_option( AK_Data::EMPTY_MARK . $id );
}
wp_delete_post( $img, true );
echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
