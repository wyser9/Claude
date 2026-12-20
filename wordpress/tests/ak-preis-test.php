<?php
/**
 * CLI-Test 1.0.24 H9/H11 (ohne WordPress, mit kleinen Platzhaltern):
 *  - H9: AK_Data::sellable(): nur Waffen mit Preis und kaufbar (Grundlage für Waffenauswahl und Knopf).
 *  - H11: Preis (_price) oder Status einer Waffe ändert sich → Waffenauswahl ungültig (ak_picker_gen +1) und die
 *    Konfigurator-Seite (ak_page_id) wird am Ende der Anfrage genau einmal aus dem Cache von WP Super Cache genommen,
 *    auch bei vielen Änderungen. Preis eines Teils und Felder ohne Bezug: keine Seiten-Leerung.
 *  - Ivo H12: sellable() ohne WC-Objekt für einfache und variable Produkte (Status und Feld _price), gleiche Regel wie
 *    is_purchasable(); andere Typen und ein fremder Filter woocommerce_is_purchasable über wc_get_product().
 *  - Ivo H13: Lagerstatus einer Waffe (_stock_status, stock) leert die Seite ebenfalls und macht die Auswahl ungültig.
 * Aufruf: php wordpress/tests/ak-preis-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['opts']     = array( 'ak_page_id' => 32961, 'ak_picker_gen' => 5 );
$GLOBALS['actions']  = array();
$GLOBALS['purged']   = array();
$GLOBALS['products'] = array(
	10 => array( 'role' => 'waffe', 'price' => '1200', 'purchasable' => true, 'status' => 'publish', 'type' => 'simple' ),
	11 => array( 'role' => 'waffe', 'price' => '', 'purchasable' => false, 'status' => 'publish', 'type' => 'simple' ),
	12 => array( 'role' => 'waffe', 'price' => '900', 'purchasable' => false, 'status' => 'draft', 'type' => 'simple' ),
	13 => array( 'role' => 'waffe', 'price' => '900', 'purchasable' => true, 'status' => 'publish', 'type' => 'variable' ),
	14 => array( 'role' => 'waffe', 'price' => '', 'purchasable' => false, 'status' => 'publish', 'type' => 'variable' ),
	15 => array( 'role' => 'waffe', 'price' => '900', 'purchasable' => false, 'status' => 'publish', 'type' => 'external' ),
	16 => array( 'role' => 'waffe', 'price' => '900', 'purchasable' => true, 'status' => 'publish', 'type' => null ),
	20 => array( 'role' => 'optik', 'price' => '300', 'purchasable' => true, 'status' => 'publish', 'type' => 'simple' ),
);
$GLOBALS['wc_calls'] = 0;
$GLOBALS['filters']  = array();
$GLOBALS['can_edit'] = false;
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_action( $hook, $cb, $prio = 10, $n = 1 ) { $GLOBALS['actions'][ $hook ][] = $cb; }
function do_action( $hook, ...$args ) { if ( 'ak_page_cache_purged' === $hook ) { $GLOBALS['purged_hook'][] = $args[0]; } }
function wp_next_scheduled( $h ) { return true; }
function get_post_type( $id ) { return isset( $GLOBALS['products'][ $id ] ) ? 'product' : false; }
function wp_get_post_parent_id( $id ) { return 0; }
function get_post_meta( $id, $key, $single = false ) {
	if ( '_price' === $key ) {
		return $GLOBALS['products'][ $id ]['price'] ?? '';
	}
	return '_ak_role' === $key ? ( $GLOBALS['products'][ $id ]['role'] ?? '' ) : '';
}
function get_post( $id ) {
	if ( ! isset( $GLOBALS['products'][ $id ] ) ) {
		return null;
	}
	return (object) array( 'ID' => $id, 'post_type' => 'product', 'post_status' => $GLOBALS['products'][ $id ]['status'] );
}
function get_the_terms( $id, $tax ) {
	$t = $GLOBALS['products'][ $id ]['type'] ?? null;
	return ( 'product_type' === $tax && $t ) ? array( (object) array( 'slug' => $t ) ) : false;
}
function is_wp_error( $x ) { return false; }
function has_filter( $hook ) { return ! empty( $GLOBALS['filters'][ $hook ] ); }
function current_user_can( $cap, $id = 0 ) { return $GLOBALS['can_edit']; }
class T_Product {
	private $id;
	public function __construct( $id ) { $this->id = $id; }
	public function is_purchasable() { return $GLOBALS['products'][ $this->id ]['purchasable']; }
	public function get_price() { return $GLOBALS['products'][ $this->id ]['price']; }
	public function is_type( $t ) { return false; }
}
function wc_get_product( $id ) { $GLOBALS['wc_calls']++; return isset( $GLOBALS['products'][ $id ] ) ? new T_Product( $id ) : false; }
function get_post_status( $id ) { return 'draft'; }
function get_transient( $k ) { return array( 'v' => 1, 'ids' => array() ); }
function set_transient( $k, $v, $t = 0 ) {}
function delete_transient( $k ) { return true; }
function delete_option( $k ) { return true; }
function wpsc_delete_post_cache( $id ) { $GLOBALS['purged'][] = $id; }

require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php';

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
function shutdown() {
	$cbs = $GLOBALS['actions']['shutdown'] ?? array();
	$GLOBALS['actions']['shutdown'] = array();
	foreach ( $cbs as $cb ) {
		call_user_func( $cb );
	}
}

// H9
check( 'H9 mit Preis, kaufbar', AK_Data::sellable( 10 ), true );
check( 'H9 ohne Preis', AK_Data::sellable( 11 ), false );
check( 'H9 Preis, aber nicht kaufbar', AK_Data::sellable( 12 ), false );
check( 'H9 unbekannt', AK_Data::sellable( 99 ), false );

// H12: einfache und variable Produkte ohne WC-Objekt, gleiche Regel wie is_purchasable()
$GLOBALS['wc_calls'] = 0;
check( 'H12 variabel mit Preis', AK_Data::sellable( 13 ), true );
check( 'H12 variabel ohne Variante mit Preis', AK_Data::sellable( 14 ), false );
check( 'H12 ohne Produkttyp = einfach', AK_Data::sellable( 16 ), true );
check( 'H12 kein wc_get_product für einfach/variabel', $GLOBALS['wc_calls'], 0 );
check( 'H12 extern über WC-Objekt (nie kaufbar)', AK_Data::sellable( 15 ), false );
check( 'H12 extern: wc_get_product benutzt', $GLOBALS['wc_calls'], 1 );
$GLOBALS['can_edit'] = true;
check( 'H12 Entwurf für Bearbeiter kaufbar (wie is_viewable)', AK_Data::sellable( 12 ), true );
$GLOBALS['can_edit'] = false;
$GLOBALS['filters']['woocommerce_is_purchasable'] = true;
check( 'H12 fremder Filter: Ergebnis des WC-Objekts', AK_Data::sellable( 10 ), true );
check( 'H12 fremder Filter: WC-Objekt sagt nein', AK_Data::sellable( 12 ), false );
check( 'H12 fremder Filter: wc_get_product benutzt', $GLOBALS['wc_calls'], 3 );
$GLOBALS['filters'] = array();

// H11: Preis einer Waffe, mehrfach in einer Anfrage (bexio-Abgleich)
$gen = (int) get_option( 'ak_picker_gen' );
AK_Data::product_changed( 10, '_price' );
AK_Data::product_changed( 11, '_price' );
AK_Data::product_changed( 12, '_price' );
check( 'H11 Waffenauswahl ungültig', (int) get_option( 'ak_picker_gen' ) > $gen, true );
check( 'H11 vor Ende der Anfrage nichts geleert', $GLOBALS['purged'], array() );
shutdown();
check( 'H11 Konfigurator-Seite genau einmal geleert', $GLOBALS['purged'], array( 32961 ) );
check( 'H11 Hook ak_page_cache_purged', $GLOBALS['purged_hook'] ?? array(), array( 32961 ) );

// Status einer Waffe (Entwurf/veröffentlicht): ebenfalls
$GLOBALS['purged'] = array();
AK_Data::product_changed( 10, 'status' );
shutdown();
check( 'H11 Status Waffe', $GLOBALS['purged'], array( 32961 ) );

// H13: Lagerstatus einer Waffe (Feld _stock_status bzw. Haken woocommerce_product_set_stock_status): ebenfalls
foreach ( array( '_stock_status', 'stock' ) as $what ) {
	$GLOBALS['purged'] = array();
	$gen               = AK_Data::picker_gen();
	AK_Data::product_changed( 10, $what );
	AK_Data::product_changed( 11, $what );
	// Mehrere Änderungen in derselben Sekunde werden zusammengefasst, picker_gen() schreibt Ausstehendes vor dem Lesen.
	check( "H13 $what Waffe: Waffenauswahl ungültig", AK_Data::picker_gen() > $gen, true );
	shutdown();
	check( "H13 $what Waffe: Seite genau einmal geleert", $GLOBALS['purged'], array( 32961 ) );
}

// Preis oder Lager eines Teils, Produkt ohne Rolle: keine Seiten-Leerung
$GLOBALS['purged'] = array();
AK_Data::product_changed( 20, '_price' );
AK_Data::product_changed( 20, '_stock_status' );
AK_Data::product_changed( 20, 'stock' );
AK_Data::product_changed( 99, '_price' );
AK_Data::product_changed( 99, '_stock_status' );
shutdown();
check( 'H11/H13 Teil/ohne Rolle: Seite bleibt', $GLOBALS['purged'], array() );

// Ohne Konfigurator-Seite: nichts
$GLOBALS['opts']['ak_page_id'] = 0;
AK_Data::product_changed( 10, '_price' );
shutdown();
check( 'H11 ohne Seite nichts', $GLOBALS['purged'], array() );

echo "\n$n Prüfungen, $fail Fehler\n";
exit( $fail ? 1 : 0 );
