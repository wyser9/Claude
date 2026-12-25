<?php
/**
 * Integrationstest 1.0.26.2 (Ivo, Texter-Runde 24.12.: fünf Neubauten aller Waffen in 12 Minuten):
 * Änderungen an einem Teil (Rolle ausser «waffe») erhöhen ak_cache_ver nur noch, wenn der Konfigurator sie liest.
 *  - Begriffe/Attribute ausserhalb CONFIG_TAXONOMIES (pa_material): gleich, auch in _product_attributes und attribute_pa_*.
 *  - pa_montage, pa_muendungsgewinde (Begriffe, _product_attributes, Variantenfeld): +1.
 *  - Beschreibung, Kurzbeschreibung (WC-Speichern) und Yoast-Felder: gleich.
 *  - Unlesbares _product_attributes: +1 (sicher). Filter ak_config_taxonomies wirkt.
 *  - Waffe: pa_material verwirft wie bisher nur diese Waffe (ak_cache_ver gleich, Merker «Auswahl leer» weg).
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (Testumgebung). Stellt Begriffe, Felder, Texte und
 * ak_cache_ver am Ende wieder her:
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-teilaenderung-test.php
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
define( 'DOING_CRON', true ); // Kein Seitenaufruf: keine Ausgabe-Haken.
$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = '/wp-cron.php';
require $load;
add_filter( 'ak_bump_debounce', '__return_zero' ); // 1.0.27: hier jede Änderung einzeln messen, nicht bündeln.

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . json_encode( $want ) . "\n  erhalten: " . json_encode( $got ) . "\n";
	} else {
		echo "ok   $name\n";
	}
}
function set_static( $prop, $value ) {
	$r = new ReflectionProperty( 'AK_Data', $prop );
	$r->setAccessible( true );
	$r->setValue( null, $value );
}
/** Änderung ausführen, Zuwachs von ak_cache_ver zurückgeben (bump_cache wirkt nur einmal je Anfrage: Merker zurück). */
function delta( $fn ) {
	set_static( 'bumped', false );
	wp_cache_delete( 'ak_cache_ver', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	$before = AK_Data::cache_version();
	$fn();
	wp_cache_delete( 'ak_cache_ver', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	return AK_Data::cache_version() - $before;
}
global $wpdb;

// Ein einfaches Zubehör und eine Waffe.
$part = 0;
foreach ( $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_ak_role' AND m.meta_value = 'zubehoer' AND p.post_type = 'product' AND p.post_status = 'publish' ORDER BY p.ID LIMIT 50" ) as $id ) {
	$p = wc_get_product( (int) $id );
	if ( $p && $p->is_type( 'simple' ) ) {
		$part = (int) $id;
		break;
	}
}
$weapon = (int) $wpdb->get_var( "SELECT post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_ak_role' AND m.meta_value = 'waffe' AND p.post_type = 'product' AND p.post_status = 'publish' ORDER BY p.ID LIMIT 1" );
if ( ! $part || ! $weapon ) {
	echo "Übersprungen: kein einfaches Zubehör oder keine Waffe in der Testumgebung.\n";
	exit( 0 );
}
echo "Zubehör $part, Waffe $weapon\n";

// Konstante und Filter.
check( 'CONFIG_TAXONOMIES enthält pa_montage, pa_muendungsgewinde, product_cat', array_values( array_intersect( array( 'pa_montage', 'pa_muendungsgewinde', 'product_cat' ), AK_Data::config_taxonomies() ) ), array( 'pa_montage', 'pa_muendungsgewinde', 'product_cat' ) );
check( 'pa_material nicht in CONFIG_TAXONOMIES', AK_Data::config_taxonomy( 'pa_material' ), false );

// pa_material gibt es in der Testumgebung nicht: wie ein WooCommerce-Attribut anlegen (nur in dieser Anfrage).
foreach ( array( 'pa_material', 'pa_montage', 'pa_muendungsgewinde' ) as $tax ) {
	if ( ! taxonomy_exists( $tax ) ) {
		register_taxonomy( $tax, array( 'product', 'product_variation' ), array( 'hierarchical' => false, 'public' => false ) );
	}
}

// Stand sichern.
$ver_saved = (int) get_option( 'ak_cache_ver', 1 );
$warm_was  = wp_next_scheduled( 'ak_warm_cache' );
$saved     = array();
foreach ( array( $part, $weapon ) as $id ) {
	$saved[ $id ] = array(
		'attrs'   => get_post_meta( $id, '_product_attributes', true ),
		'content' => get_post_field( 'post_content', $id, 'raw' ),
		'excerpt' => get_post_field( 'post_excerpt', $id, 'raw' ),
		'terms'   => array(),
		'meta'    => array(),
	);
	foreach ( array( 'pa_material', 'pa_montage', 'pa_muendungsgewinde' ) as $tax ) {
		$t = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
		$saved[ $id ]['terms'][ $tax ] = is_wp_error( $t ) ? array() : array_map( 'intval', $t );
	}
	foreach ( array( '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_title' ) as $k ) {
		$saved[ $id ]['meta'][ $k ] = metadata_exists( 'post', $id, $k ) ? get_post_meta( $id, $k, true ) : null;
	}
}
$terms_before = array();
foreach ( array( 'pa_material', 'pa_montage', 'pa_muendungsgewinde' ) as $tax ) {
	$terms_before[ $tax ] = array_map( 'intval', get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids' ) ) );
}
$attrs0 = is_array( $saved[ $part ]['attrs'] ) ? $saved[ $part ]['attrs'] : array();
$entry  = function ( $tax, $pos ) {
	return array( 'name' => $tax, 'value' => '', 'position' => $pos, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 1 );
};

// --- Material (nicht gelesen) ---
check( 'Zubehör pa_material Begriff setzen: gleich', delta( function () use ( $part ) { wp_set_object_terms( $part, array( 'AK Test Aluminium' ), 'pa_material' ); } ), 0 );
check( 'Zubehör pa_material in _product_attributes: gleich', delta( function () use ( $part, $attrs0, $entry ) { update_post_meta( $part, '_product_attributes', array_merge( $attrs0, array( 'pa_material' => $entry( 'pa_material', 90 ) ) ) ); } ), 0 );
check( 'Zubehör pa_material ändern: gleich', delta( function () use ( $part ) { wp_set_object_terms( $part, array( 'AK Test Stahl' ), 'pa_material' ); } ), 0 );
check( 'Zubehör pa_material Eintrag (Sichtbarkeit) ändern: gleich', delta( function () use ( $part, $attrs0, $entry ) { $e = $entry( 'pa_material', 90 ); $e['is_visible'] = 0; update_post_meta( $part, '_product_attributes', array_merge( $attrs0, array( 'pa_material' => $e ) ) ); } ), 0 );
check( 'Zubehör attribute_pa_material (Variantenfeld): gleich', delta( function () use ( $part ) { update_post_meta( $part, 'attribute_pa_material', 'ak-test-stahl' ); delete_post_meta( $part, 'attribute_pa_material' ); } ), 0 );

// --- Texte und Yoast ---
check( 'Zubehör Beschreibung und Kurzbeschreibung (WC speichern): gleich', delta( function () use ( $part ) {
	$p = wc_get_product( $part );
	$p->set_description( 'AK Test Beschreibung ' . wp_rand() );
	$p->set_short_description( 'AK Test Kurztext ' . wp_rand() );
	$p->save();
} ), 0 );
check( 'Zubehör Beschreibung (wp_update_post): gleich', delta( function () use ( $part ) { wp_update_post( array( 'ID' => $part, 'post_content' => 'AK Test Text ' . wp_rand() ) ); } ), 0 );
check( 'Zubehör Yoast-Felder: gleich', delta( function () use ( $part ) {
	update_post_meta( $part, '_yoast_wpseo_metadesc', 'AK Test Meta ' . wp_rand() );
	update_post_meta( $part, '_yoast_wpseo_focuskw', 'AK Test Fokus' );
	update_post_meta( $part, '_yoast_wpseo_title', 'AK Test Titel %%sep%%' );
} ), 0 );

// --- Gelesene Taxonomien ---
// 1.0.27: Bei Teilen zählt nur noch, was der Konfigurator wirklich liest (AK_Data::attr_fingerprint). Das Testteil hat
// _ak_schnittstelle (Vorrang vor pa_montage), ein Begriff ohne Eintrag in _product_attributes liest WooCommerce nicht
// (get_attribute), und «AK Test M-LOK» ist keine bekannte Schnittstelle: darum hier 0. Wirksame Fälle weiter unten.
check( 'Zubehör pa_montage Begriff ändern (1.0.27 liest dasselbe): gleich', delta( function () use ( $part ) { wp_set_object_terms( $part, array( 'AK Test M-LOK' ), 'pa_montage' ); } ), 0 );
check( 'Zubehör pa_montage gleich gesetzt: gleich', delta( function () use ( $part ) { wp_set_object_terms( $part, array( 'AK Test M-LOK' ), 'pa_montage' ); } ), 0 );
check( 'Zubehör pa_muendungsgewinde Begriff ändern (1.0.27 liest dasselbe): gleich', delta( function () use ( $part ) { wp_set_object_terms( $part, array( 'AK Test 1/2-28' ), 'pa_muendungsgewinde' ); } ), 0 );
$attrs1 = get_post_meta( $part, '_product_attributes', true );
check( 'Zubehör pa_montage neu in _product_attributes (1.0.27 liest dasselbe): gleich', delta( function () use ( $part, $attrs1, $entry ) { update_post_meta( $part, '_product_attributes', array_merge( (array) $attrs1, array( 'pa_montage' => $entry( 'pa_montage', 91 ) ) ) ); } ), 0 );
$attrs2 = get_post_meta( $part, '_product_attributes', true );
check( 'Zubehör nur pa_material daneben geändert: gleich', delta( function () use ( $part, $attrs2, $entry ) { $a = (array) $attrs2; $a['pa_material']['position'] = 95; update_post_meta( $part, '_product_attributes', $a ); } ), 0 );
check( 'Zubehör pa_montage aus _product_attributes entfernt (1.0.27 liest dasselbe): gleich', delta( function () use ( $part, $attrs2 ) { $a = (array) $attrs2; unset( $a['pa_montage'] ); update_post_meta( $part, '_product_attributes', $a ); } ), 0 );
check( 'Zubehör attribute_pa_muendungsgewinde (Variantenfeld) (1.0.27 liest dasselbe): gleich', delta( function () use ( $part ) { update_post_meta( $part, 'attribute_pa_muendungsgewinde', 'ak-test' ); } ), 0 );
delete_post_meta( $part, 'attribute_pa_muendungsgewinde' );
check( 'Zubehör _product_attributes unlesbar (1.0.27 liest dasselbe): gleich', delta( function () use ( $part ) { update_post_meta( $part, '_product_attributes', 'kaputt' ); } ), 0 );
check( 'Zubehör _product_attributes gelöscht (vorher unlesbar) (1.0.27 liest dasselbe): gleich', delta( function () use ( $part ) { delete_post_meta( $part, '_product_attributes' ); } ), 0 );
check( 'Zubehör eigenes Variantenfeld attribute_farbe: +1 (unbekannt, wie bisher)', delta( function () use ( $part ) { update_post_meta( $part, 'attribute_farbe', 'rot' ); } ), 1 );
delete_post_meta( $part, 'attribute_farbe' );
check( 'Zubehör _ak_ Feld: +1 (wie bisher)', delta( function () use ( $part ) { update_post_meta( $part, '_ak_test_feld', (string) wp_rand() ); } ), 1 );
delete_post_meta( $part, '_ak_test_feld' );

// 1.0.27: wirksame Attribut-Änderungen bauen neu.
$ifs_saved = get_post_meta( $part, '_ak_schnittstelle', true );
$grp_saved = get_post_meta( $part, '_ak_gruppe', true );
delete_post_meta( $part, '_ak_schnittstelle' );
update_post_meta( $part, '_ak_gruppe', 'muendungsaufsatz' );
check( '1.0.27 Mündungsgewinde wirksam (Eintrag + Begriff, ohne eigenes Feld): +1', delta( function () use ( $part, $entry ) {
	wp_set_object_terms( $part, array( 'AK Test 5/8-24' ), 'pa_muendungsgewinde' );
	update_post_meta( $part, '_product_attributes', array( 'pa_muendungsgewinde' => $entry( 'pa_muendungsgewinde', 0 ) ) );
} ), 1 );
check( '1.0.27 dasselbe nochmal, nur Position: gleich', delta( function () use ( $part, $entry ) {
	update_post_meta( $part, '_product_attributes', array( 'pa_muendungsgewinde' => $entry( 'pa_muendungsgewinde', 7 ) ) );
} ), 0 );
update_post_meta( $part, '_ak_schnittstelle', $ifs_saved );
update_post_meta( $part, '_ak_gruppe', $grp_saved );
check( '1.0.27 eigenes Feld _ak_schnittstelle zurück: Gewinde-Attribut wieder Ersatz, Abdruck neu gespeichert', '' !== (string) get_post_meta( $part, '_ak_fp', true ), true );

// Filter.
$f = function ( $list ) { $list[] = 'pa_material'; return $list; };
add_filter( 'ak_config_taxonomies', $f );
check( 'Filter ak_config_taxonomies + pa_material (1.0.27 liest dasselbe): gleich', delta( function () use ( $part ) { wp_set_object_terms( $part, array( 'AK Test Aluminium' ), 'pa_material' ); } ), 0 );
remove_filter( 'ak_config_taxonomies', $f );

// --- Waffe: wie bisher nur diese Waffe ---
update_option( AK_Data::EMPTY_MARK . $weapon, array( 'v' => AK_Data::cache_version(), 'e' => 0 ), false );
check( 'Waffe pa_material: ak_cache_ver gleich', delta( function () use ( $weapon ) { wp_set_object_terms( $weapon, array( 'AK Test Stahl' ), 'pa_material' ); } ), 0 );
check( 'Waffe pa_material: Merker «Auswahl leer» verworfen (drop_weapon)', get_option( AK_Data::EMPTY_MARK . $weapon, 'weg' ), 'weg' );

// --- Zurücksetzen ---
foreach ( $saved as $id => $s ) {
	foreach ( $s['terms'] as $tax => $ids ) {
		wp_set_object_terms( $id, $ids, $tax );
	}
	if ( '' === $s['attrs'] ) {
		delete_post_meta( $id, '_product_attributes' );
	} else {
		update_post_meta( $id, '_product_attributes', $s['attrs'] );
	}
	foreach ( $s['meta'] as $k => $v ) {
		if ( null === $v ) {
			delete_post_meta( $id, $k );
		} else {
			update_post_meta( $id, $k, $v );
		}
	}
	$wpdb->update( $wpdb->posts, array( 'post_content' => $s['content'], 'post_excerpt' => $s['excerpt'] ), array( 'ID' => $id ) );
	clean_post_cache( $id );
}
foreach ( $terms_before as $tax => $ids ) {
	foreach ( array_diff( array_map( 'intval', get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids' ) ) ), $ids ) as $tid ) {
		wp_delete_term( $tid, $tax );
	}
}
update_option( 'ak_cache_ver', $ver_saved, false );
if ( ! $warm_was ) {
	wp_clear_scheduled_hook( 'ak_warm_cache' );
}

echo "\n$n Prüfungen, $fail Fehler\n";
exit( $fail ? 1 : 0 );
