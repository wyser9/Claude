<?php
/**
 * Integrationstest Waffenauswahl-Speicher (ab 1.0.20): Merker «Auswahl leer» (ak_emp_<id>) und Filter-Speicher
 * (ak_weapons_cache) bleiben aktuell, wenn eine Waffe über /ak/v1/setup ein- oder ausgeblendet wird.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-picker-cache-test.php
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

/** Waffenauswahl wie ein Besucher (nur veröffentlichte Waffen). */
function picker() {
	wp_set_current_user( 0 );
	return AK_Frontend::render_picker( 0 );
}
function listed( $html, $id ) {
	return false !== strpos( $html, 'waffe=' . $id . '"' );
}
/** Karte der Waffe (für Filterwerte). */
function card( $html, $id ) {
	return preg_match( '/<a class="ak-weapon-card" href="[^"]*waffe=' . $id . '"[^>]*>/s', $html, $m ) ? $m[0] : '';
}
function setup( $id, $set ) {
	wp_set_current_user( 1 );
	$r = new WP_REST_Request( 'POST', '/ak/v1/setup' );
	$r->set_param( 'ids', array( $id ) );
	$r->set_param( 'set', $set );
	$r->set_param( 'measure', false );
	$res = rest_do_request( $r );
	wp_set_current_user( 0 );
	return $res->get_status();
}
/** known_empty_map muss für alle Waffen dasselbe sagen wie known_empty je Waffe. */
function same_as_known_empty() {
	$ws  = AK_Frontend::weapons();
	$map = AK_Data::known_empty_map( $ws );
	foreach ( $ws as $w ) {
		if ( $map[ $w ] !== AK_Frontend::known_empty( $w ) ) {
			return $w;
		}
	}
	return true;
}

// --- Testwaffe anlegen -------------------------------------------------------------------------
wp_set_current_user( 1 );
$parent = get_term_by( 'slug', 'waffen', 'product_cat' );
if ( ! $parent ) {
	$t      = wp_insert_term( 'Waffen', 'product_cat', array( 'slug' => 'waffen' ) );
	$parent = get_term( $t['term_id'], 'product_cat' );
}
$cat1 = wp_insert_term( 'AK Testkategorie ' . wp_rand(), 'product_cat', array( 'parent' => $parent->term_id ) );
$cat1 = (int) $cat1['term_id'];
$img  = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'ak-test', 'post_mime_type' => 'image/png' ) );
update_post_meta( $img, '_wp_attached_file', 'ak-test.png' );
$p = new WC_Product_Simple();
$p->set_name( 'AAA Testwaffe Cache' );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$p->set_image_id( $img );
$p->set_category_ids( array( $cat1 ) );
$w = $p->save();

check( 'setup: als Waffe einrichten', setup( $w, array( 'role' => 'waffe', 'p1' => '10,50', 'p2' => '900,50', 'ref_mm' => '500', 'anchor' => '300,40', 'schnittstelle' => 'xyz-test' ) ), 200 );
check( 'eingerichtet', AK_Data::is_ready( $w ), true );
$h = picker();
check( 'eingeblendet (Auswahl noch nicht gerechnet)', listed( $h, $w ), true );
check( 'Filter: Kategorie', false !== strpos( card( $h, $w ), 'data-cat="' . esc_attr( get_term( $cat1 )->name ) . '"' ), true );

// Auswahl rechnen: nichts passt auf «xyz-test» → sicher leer → ausgeblendet.
$o = AK_Data::options_for_weapon( $w, false );
check( 'Auswahl leer', AK_Data::options_empty( $o ), true );
AK_Data::release( $w );
check( 'Merker geschrieben', is_array( get_transient( 'ak_emp_' . $w ) ), true );
check( 'leer → ausgeblendet', listed( picker(), $w ), false );
check( 'known_empty_map = known_empty (alle Waffen)', same_as_known_empty(), true );

// Über setup ändern: Eintrag der Waffe wird verworfen (drop_weapon) → Merker weg → wieder eingeblendet.
setup( $w, array( 'schnittstelle' => 'picatinny' ) );
check( 'setup: Merker gelöscht', get_transient( 'ak_emp_' . $w ), false );
check( 'nach setup wieder eingeblendet', listed( picker(), $w ), true );
check( 'known_empty_map = known_empty nach setup', same_as_known_empty(), true );

// Über setup ausblenden (nicht mehr eingerichtet) und wieder einblenden.
setup( $w, array( 'ref_mm' => '' ) );
check( 'setup ref_mm leer → ausgeblendet', listed( picker(), $w ), false );
setup( $w, array( 'ref_mm' => '500' ) );
check( 'setup ref_mm 500 → eingeblendet', listed( picker(), $w ), true );

// Wieder leer rechnen, dann ändert sich ein Teil (bump_cache): Merker veraltet → nicht mehr «sicher leer».
setup( $w, array( 'schnittstelle' => 'xyz-test' ) );
AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
check( 'wieder leer → ausgeblendet', listed( picker(), $w ), false );
update_option( 'ak_cache_ver', AK_Data::cache_version() + 1, false ); // Teil geändert (bump_cache in einer anderen Anfrage).
check( 'nach bump_cache: eingeblendet (Auswahl unbekannt)', listed( picker(), $w ), true );
check( 'known_empty_map = known_empty nach bump', same_as_known_empty(), true );

// Filter-Speicher: andere Kategorie an der Waffe (Fingerabdruck) und Umbenennen des Begriffs (Version).
$cat2 = wp_insert_term( 'AK Testkategorie B ' . wp_rand(), 'product_cat', array( 'parent' => $parent->term_id ) );
$cat2 = (int) $cat2['term_id'];
wp_set_object_terms( $w, array( $cat2 ), 'product_cat' );
$h = picker();
check( 'Kategorie gewechselt → neuer Filterwert', false !== strpos( card( $h, $w ), 'data-cat="' . esc_attr( get_term( $cat2 )->name ) . '"' ), true );
$ver = AK_Frontend::weapons_cache_version();
wp_update_term( $cat2, 'product_cat', array( 'name' => 'AK Umbenannt ' . $cat2 ) );
check( 'Umbenennen erhöht Version', AK_Frontend::weapons_cache_version(), $ver + 1 );
check( 'Umbenennen → neuer Name im Filter', false !== strpos( card( picker(), $w ), 'data-cat="AK Umbenannt ' . $cat2 . '"' ), true );
$idx = get_option( 'ak_weapons_cache' );
check( 'Filter-Speicher gefüllt', isset( $idx['f'][ $w ]['f']['cat'] ), true );

// Filter aus dem Speicher = frisch gerechnet (alle Waffen).
$ws    = AK_Frontend::weapons();
$cache = AK_Frontend::facets_for( $ws );
$diff  = 0;
foreach ( $ws as $x ) {
	if ( AK_Frontend::weapon_facets( $x ) !== $cache[ $x ] ) {
		$diff++;
	}
}
check( 'Filter-Speicher = weapon_facets für alle Waffen', $diff, 0 );

// --- Aufräumen ------------------------------------------------------------------------------------
wp_set_current_user( 1 );
wp_delete_post( $w, true );
wp_delete_post( $img, true );
wp_delete_term( $cat1, 'product_cat' );
wp_delete_term( $cat2, 'product_cat' );

echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
