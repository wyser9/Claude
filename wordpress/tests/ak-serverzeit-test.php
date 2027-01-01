<?php
/**
 * Integrationstest Serverzeit (02.01.2027, Viktor: ?waffe= ungecacht rund 8 s unter Last):
 *  - AK_Data::term_names(): gleiche Namen und Reihenfolge wie wp_get_post_terms(fields=names), nach prime_items()
 *    ohne Datenbankabfrage (bis dahin fragte brand() je Karte die Datenbank).
 *  - AK_Frontend::render(): Zahl der Abfragen wächst nicht mit der Zahl der Teile (Lagerstatus erst nach prime_items).
 *  - AK_Data::note_visit(): schreibt nur bei Los 1 (VISIT_SAMPLE) und zählt dann VISIT_SAMPLE.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-serverzeit-test.php
 * Ohne AK_WP_LOAD wird der Test übersprungen.
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
$_SERVER['HTTP_HOST']       = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI']     = '/konfigurator/';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Test)';
require $load;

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

global $wpdb;
$created = array();
$img     = wp_insert_attachment( array( 'post_title' => 'ak-serverzeit', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), 'ak-serverzeit.png' );
update_post_meta( $img, '_wp_attachment_metadata', array( 'width' => 1000, 'height' => 300, 'file' => 'ak-serverzeit.png', 'sizes' => array() ) );
$base = array( 'image_id' => (string) $img, 'p1' => '10,50', 'p2' => '900,50', 'ref_mm' => '300', 'anchor' => '450,40' );
function ak_t_product( $name, $meta, $brands = array() ) {
	global $created;
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( '100' );
	$p->set_stock_status( 'instock' );
	$id = $p->save();
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, '_ak_' . $k, $v );
	}
	if ( $brands && taxonomy_exists( 'product_brand' ) ) {
		wp_set_object_terms( $id, $brands, 'product_brand' );
	}
	$created[] = $id;
	return $id;
}
$weapon = ak_t_product( 'AK Serverzeit Testwaffe', $base + array( 'role' => 'waffe', 'plattform' => 'ar15', 'waffenart' => 'langwaffe', 'schnittstelle' => 'ak-st-test' ) );
$optics = array();
$brand_sets = array( array(), array( 'Zeiss' ), array( 'Steiner', 'aimpoint', 'Burris' ) );
for ( $i = 0; $i < 10; $i++ ) {
	$optics[] = ak_t_product( 'AK Serverzeit Rotpunkt ' . $i, $base + array( 'role' => 'optik', 'direkt' => 'yes', 'schnittstelle' => 'ak-st-test' ), $brand_sets[ $i % 3 ] );
}

// term_names() wie wp_get_post_terms, nach prime_items ohne Abfrage.
if ( taxonomy_exists( 'product_brand' ) ) {
	$want = array();
	foreach ( $optics as $id ) {
		$want[ $id ] = array_map( 'strval', (array) wp_get_post_terms( $id, 'product_brand', array( 'fields' => 'names' ) ) );
	}
	wp_cache_flush();
	AK_Data::prime_items( $optics );
	$q0  = $wpdb->num_queries;
	$got = array();
	foreach ( $optics as $id ) {
		$got[ $id ] = AK_Data::term_names( $id, 'product_brand' );
	}
	check( 'term_names: gleiche Namen und Reihenfolge wie wp_get_post_terms', $got, $want );
	check( 'term_names: nach prime_items keine Abfrage', $wpdb->num_queries - $q0, 0 );
	wp_cache_flush();
	check( 'term_names: ohne Cache wie wp_get_post_terms', AK_Data::term_names( $optics[2], 'product_brand' ), $want[ $optics[2] ] );
	check( 'brand(): mehrere Marken mit Komma', AK_Data::brand( $optics[2] ), 'aimpoint, Burris, Steiner' );
} else {
	echo "Hinweis: Taxonomie product_brand fehlt, Markenprüfung übersprungen.\n";
}

// render(): Abfragen unabhängig von der Zahl der Teile.
$queries = function () use ( $weapon, $wpdb ) {
	AK_Data::drop_weapon( $weapon );
	AK_Data::options_for_weapon( $weapon ); // Auswahl rechnen (nicht gezählt)
	wp_cache_flush();
	AK_Data::options_for_weapon( $weapon ); // wie ein Aufruf mit gespeicherter Auswahl
	$q0 = $wpdb->num_queries;
	$h  = AK_Frontend::render( $weapon );
	return array( $wpdb->num_queries - $q0, substr_count( $h, 'AK Serverzeit Rotpunkt' ) > 0 );
};
list( $q10, $ok10 ) = $queries();
for ( $i = 10; $i < 40; $i++ ) {
	$optics[] = ak_t_product( 'AK Serverzeit Rotpunkt ' . $i, $base + array( 'role' => 'optik', 'direkt' => 'yes', 'schnittstelle' => 'ak-st-test' ), $brand_sets[ $i % 3 ] );
}
AK_Data::bump_cache();
list( $q40, $ok40 ) = $queries();
check( 'render: Optiken im Konfigurator', array( $ok10, $ok40 ), array( true, true ) );
check( 'render: 30 Optiken mehr, höchstens 5 Abfragen mehr (' . $q10 . ' → ' . $q40 . ')', $q40 - $q10 <= 5, true );

// note_visit(): nur Los 1 schreibt, zählt VISIT_SAMPLE.
$old = get_option( 'ak_visits', null );
update_option( 'ak_visits', array(), false );
check( 'note_visit: Los 2 schreibt nicht', array( AK_Data::note_visit( $weapon, 2 ), get_option( 'ak_visits' ) ), array( false, array() ) );
check( 'note_visit: Los 1 zählt VISIT_SAMPLE', array( AK_Data::note_visit( $weapon, 1 ), get_option( 'ak_visits' ) ), array( true, array( $weapon => AK_Data::VISIT_SAMPLE ) ) );
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
check( 'note_visit: Bots zählen nie', AK_Data::note_visit( $weapon, 1 ), false );
if ( null === $old ) {
	delete_option( 'ak_visits' );
} else {
	update_option( 'ak_visits', $old, false );
}

foreach ( $created as $id ) {
	AK_Data::drop_weapon( $id );
	wp_delete_post( $id, true );
}
wp_delete_attachment( $img, true );
echo $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n";
exit( $fail ? 1 : 0 );
