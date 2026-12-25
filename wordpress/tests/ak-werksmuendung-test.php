<?php
/**
 * Integrationstest Werks-Mündungsteil (ab 1.0.20, Feld _ak_werks_muendung) und Storno-Satz in der Waffenauswahl.
 * Prüft: /ak/v1/setup setzt und normalisiert das Rechteck, ungültige Werte löschen es, wirkt nur mit Steckplatz Mündung
 * (Gewinde + Punkt M), Hinweis zur Lage von M, kein Leeren des Auswahl-Caches (Bilanz «known_empty» unverändert),
 * Feld in der Vorschau (data-config), Storno-Satz auf der Karte «Auf Bestellung».
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-werksmuendung-test.php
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
	return $res;
}
function state( $res ) {
	$d = $res->get_data();
	return $d['results'][0]['state'];
}

wp_set_current_user( 1 );
$img = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'ak-test-wm', 'post_mime_type' => 'image/png' ) );
update_post_meta( $img, '_wp_attached_file', 'ak-test-wm.png' );
update_post_meta( $img, '_wp_attachment_metadata', array( 'width' => 2000, 'height' => 600, 'file' => 'ak-test-wm.png' ) );
$p = new WC_Product_Simple();
$p->set_name( 'AAA Testwaffe Werksmündung' );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$p->set_image_id( $img );
$p->set_stock_status( 'onbackorder' );
$w = $p->save();

$res = setup( $w, array( 'role' => 'waffe', 'p1' => '10,50', 'p2' => '1900,50', 'ref_mm' => '900', 'anchor' => '900,180', 'schnittstelle' => 'picatinny' ) );
check( 'setup: Waffe', $res->get_status(), 200 );

// Ohne Steckplatz Mündung: Feld gespeichert, aber ohne Wirkung und mit Hinweis.
$ver = AK_Data::cache_version();
AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
$emp = get_option( AK_Data::EMPTY_MARK . $w );
check( 'Merker «Auswahl leer» vorhanden', is_array( $emp ), true );
$st  = state( setup( $w, array( 'werks_muendung' => '1845,265,1700.04,205' ) ) );
check( 'normalisiert (links, oben, rechts, unten)', get_post_meta( $w, '_ak_werks_muendung', true ), '1700,205,1845,265' );
check( 'ohne Steckplatz Mündung: nicht aktiv', AK_Data::werks_muendung( $w ), null );
check( 'ohne Steckplatz Mündung: Hinweis', false !== strpos( $st['werks_muendung_hinweis'], 'Steckplatz Mündung' ), true );
check( 'kein Leeren des Auswahl-Caches (Version)', AK_Data::cache_version(), $ver );
check( 'Merker «Auswahl leer» unverändert', get_option( AK_Data::EMPTY_MARK . $w ), $emp );

// Mit Gewinde und M an der Gewindeschulter (hinteres Ende des Rechtecks).
setup( $w, array( 'slot_muendung_if' => '1/2x28', 'slot_muendung_anchor' => '1700,235' ) );
AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
$emp2 = get_option( AK_Data::EMPTY_MARK . $w );
$st   = state( setup( $w, array( 'werks_muendung' => '1700,205,1845,265' ) ) );
check( 'mit Gewinde: Merker «Auswahl leer» bleibt (Bilanz unverändert)', is_array( $emp2 ) && get_option( AK_Data::EMPTY_MARK . $w ) === $emp2, true );
check( 'aktiv', AK_Data::werks_muendung( $w ), array( 1700.0, 205.0, 1845.0, 265.0 ) );
check( 'REST: Feld und aktiv', array( $st['werks_muendung'], $st['werks_muendung_aktiv'], $st['werks_muendung_hinweis'] ), array( '1700,205,1845,265', true, '' ) );
// M am vorderen Ende (wie bisher oft eingemessen): Hinweis.
setup( $w, array( 'slot_muendung_anchor' => '1845,235' ) );
check( 'M vorne: Hinweis', '' !== AK_Data::werks_muendung_hinweis( $w ), true );
// Gespiegeltes Bild: hinteres Ende ist rechts im Originalbild.
setup( $w, array( 'flip' => true ) );
check( 'flip, M rechts im Original: kein Hinweis', AK_Data::werks_muendung_hinweis( $w ), '' );
setup( $w, array( 'flip' => false, 'slot_muendung_anchor' => '1700,235' ) );

// Vorschau: Feld in data-config der Waffe.
wp_set_current_user( 1 );
$html = AK_Frontend::render( $w, 0, array() );
// 1.0.27: Daten als <script type="application/json" class="ak-config"> statt Attribut data-config.
preg_match( '#<script type="application/json" class="ak-config">(.*?)</script>#s', $html, $m );
$cfg = json_decode( $m[1] ?? '', true );
check( 'data-config: werksMuendung', $cfg['weapon']['werksMuendung'] ?? null, array( 1700, 205, 1845, 265 ) );
check( 'data-config: Storno-Satz (Waffe auf Bestellung)', $cfg['bestellText'] ?? '', AK_Frontend::STORNO );

// Ungültig oder leer: gelöscht.
setup( $w, array( 'werks_muendung' => '1700,205' ) );
check( 'ungültig → gelöscht', get_post_meta( $w, '_ak_werks_muendung', true ), '' );
setup( $w, array( 'werks_muendung' => '1700,205,1845,265' ) );
setup( $w, array( 'werks_muendung' => '' ) );
check( 'leer → gelöscht', get_post_meta( $w, '_ak_werks_muendung', true ), '' );

// Waffenauswahl: Karte «Auf Bestellung» mit Storno-Satz (Auswahl der Waffe noch offen → eingeblendet).
delete_option( AK_Data::EMPTY_MARK . $w );
AK_Data::drop_weapon( $w );
wp_set_current_user( 1 );
$pick = AK_Frontend::render_picker( 0 );
check( 'Waffenauswahl: Storno-Satz auf der Karte', (bool) preg_match( '/waffe=' . $w . '"[^>]*>.*?<span class="ak-card-bestellung">Auf Bestellung<\/span>\s*<span class="ak-card-storno">Storno und Rückgabe ausgeschlossen, sobald wir beim Lieferanten bestellt haben\.<\/span>/s', $pick ), true );

wp_set_current_user( 1 );
wp_delete_post( $w, true );
wp_delete_post( $img, true );
echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
