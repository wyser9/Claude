<?php
/**
 * CLI-Tests für 1.0.28 (Viktor 30.12.): Schalter «Ich habe die Waffe schon» (AK_Eigene_Waffe, AK_Cart, AK_Erwerb)
 * und Link «Konfigurieren» in Produktlisten (AK_Frontend::loop_link_html), ohne WordPress.
 * Aufruf: php wordpress/tests/ak-eigene-waffe-test.php
 *
 * Geprüft: Zeilen ohne Waffe (Reihenfolge, Adapter, mindestens 1 Teil), Schalter-Feld, Montage-Vermerk bleibt ohne
 * Waffenposition, Kundenwaffe in Warenkorb und Bestellung, Werkstatt-Notiz «Kundenwaffe: … (bringt Kunde zur Montage)»,
 * Erwerb ohne Bedingung der Waffe aber mit Kombinationsregeln (Brace an Pistole, Klappschaft-Länge, Magazin, Sperre),
 * GA4 teile_in_warenkorb und add_to_cart ohne Waffe, konfigurator_kauf mit Kundenwaffe, Loop-Link nur für sichtbare
 * Waffen (einstieg=liste), Hook nach dem Warenkorb-Knopf, Text als Konstante.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// --- Minimaler Ersatz für WordPress/WooCommerce ---------------------------------------------
$GLOBALS['opts']    = array();
$GLOBALS['titles']  = array( 1 => 'SIG MCX Spear LT', 2 => 'Glock 17 Gen5' );
$GLOBALS['actions'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function wc_get_product_id_by_sku( $s ) { return 0; }
function get_the_title( $id ) { return $GLOBALS['titles'][ $id ] ?? ''; }
function get_post_meta( $id, $k, $single = false ) { return ''; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_specialchars_decode( $s ) { return html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function gmdate_stub() { return '2026-12-30'; }
function wc_get_order( $id ) { return $GLOBALS['order'] ?? false; }
function add_action( $hook, $cb, $prio = 10 ) { $GLOBALS['actions'][] = array( $hook, $cb, $prio ); }
function add_filter( $hook, $cb, $prio = 10 ) { $GLOBALS['actions'][] = array( $hook, $cb, $prio ); }
function add_shortcode() {}

class T_Cart {
	public $cart_contents = array();
	public function get_cart() { return $this->cart_contents; }
}
class T_WC { public $cart; }
function WC() { return $GLOBALS['wc']; }

class T_Product {
	private $sku;
	public function __construct( $sku ) { $this->sku = $sku; }
	public function get_sku() { return $this->sku; }
}
class T_OrderItem {
	public $meta = array();
	private $name, $pid, $sku, $qty, $total;
	public function __construct( $name = '', $pid = 0, $sku = '', $meta = array(), $qty = 1, $total = 0.0 ) {
		$this->name = $name; $this->pid = $pid; $this->sku = $sku; $this->meta = $meta; $this->qty = $qty; $this->total = $total;
	}
	public function add_meta_data( $k, $v, $unique = false ) { $this->meta[ $k ] = $v; }
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	public function get_name() { return $this->name; }
	public function get_product_id() { return $this->pid; }
	public function get_product() { return new T_Product( $this->sku ); }
	public function get_quantity() { return $this->qty; }
	public function get_total() { return $this->total; }
	public function get_total_tax() { return 0; }
}
class T_Order {
	public $items = array();
	public $notes = array();
	public $meta  = array();
	public function get_items() { return $this->items; }
	public function add_order_note( $t, $customer = 0, $by_user = false ) { $this->notes[] = array( $t, $customer ); }
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function save() {}
	public function get_order_number() { return '4711'; }
	public function get_currency() { return 'CHF'; }
}

require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-erwerb.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-eigene-waffe.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-cart.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-frontend.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-zuruecklegen.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-technik.php';

$fails = 0;
$count = 0;
function check( $name, $ok ) {
	global $fails, $count;
	$count++;
	echo ( $ok ? 'ok   ' : 'FEHL ' ) . $name . "\n";
	if ( ! $ok ) {
		$fails++;
	}
}

// --- Schalter und Text -----------------------------------------------------------------------
check( 'Text unter dem Schalter genau nach Pascals Regel', 'Bring deine Waffe zur Montage in den Laden. Jede Optik, die du bei uns kaufst, montieren wir gratis, auch ohne Waffenkauf.' === AK_Eigene_Waffe::TEXT );
check( 'Schalter-Beschriftung', 'Ich habe die Waffe schon' === AK_Eigene_Waffe::SCHALTER );
check( 'Schalter aktiv: own_weapon=1', AK_Eigene_Waffe::aktiv( array( 'own_weapon' => '1' ) ) );
check( 'Schalter aus: own_weapon=0', ! AK_Eigene_Waffe::aktiv( array( 'own_weapon' => '0' ) ) );
check( 'Schalter aus: Feld fehlt', ! AK_Eigene_Waffe::aktiv( array( 'weapon' => 1 ) ) );
check( 'Schalter aus: kein Array', ! AK_Eigene_Waffe::aktiv( null ) );

// --- Zeilen ohne Waffe -----------------------------------------------------------------------
$sel = array(
	'optic'     => 20,
	'mount'     => 21,
	'basis'     => 22,
	'mag'       => 23,
	'mag_mount' => 24,
	'parts'     => array( 'schaft' => 30, 'lampe' => 31, 'leer' => 0 ),
	'adapters'  => array( 'lampe' => 32 ),
);
$mit  = AK_Eigene_Waffe::lines( 1, $sel, false );
$ohne = AK_Eigene_Waffe::lines( 1, $sel, true );
check( 'Paket: Waffe zuerst', array( 'waffe', 'basis', 'montage', 'optik', 'magnifier_montage', 'magnifier', 'schaft', 'lampe', 'adapter_lampe' ) === array_keys( $mit ) && 1 === $mit['waffe'] );
check( 'Kundenwaffe: keine Waffenposition', ! isset( $ohne['waffe'] ) && ! in_array( 1, $ohne, true ) );
check( 'Kundenwaffe: alle Teile in gleicher Reihenfolge (Basis, Montage, Optik, Magnifier, Zubehör, Adapterplatte)', array_slice( $mit, 1, null, true ) === $ohne );
check( 'Leere Gruppe fällt weg', ! isset( $ohne['leer'] ) );
check( 'Anzahl Teile 8 (mit und ohne Waffe gleich)', 8 === AK_Eigene_Waffe::teile( $ohne ) && 8 === AK_Eigene_Waffe::teile( $mit ) );
$nur_waffe = AK_Eigene_Waffe::lines( 1, array(), true );
check( 'Ohne Teile: keine Zeile, 0 Teile (Server lehnt ab, Knopf aus)', array() === $nur_waffe && 0 === AK_Eigene_Waffe::teile( $nur_waffe ) );
check( 'Meldung ohne Teil', 'Wähle mindestens ein Teil, zum Beispiel eine Optik oder Zubehör.' === AK_Eigene_Waffe::OHNE_TEIL );
$nur_lampe = AK_Eigene_Waffe::lines( 1, array( 'parts' => array( 'lampe' => 31 ) ), true );
check( 'Nur Zubehör ohne Optik: 1 Teil', array( 'lampe' => 31 ) === $nur_lampe && 1 === AK_Eigene_Waffe::teile( $nur_lampe ) );

// --- Warenkorb: Montage bleibt ohne Waffenposition ----------------------------------------------
function has_entry( $data, $key, $val = null ) {
	foreach ( $data as $d ) {
		if ( $key === $d['key'] && ( null === $val || $val === $d['value'] ) ) {
			return true;
		}
	}
	return false;
}
$GLOBALS['wc']       = new T_WC();
$GLOBALS['wc']->cart = new T_Cart();
$own                 = array( 'ak_group' => 'k1', 'ak_weapon' => 1, 'ak_own' => 1, 'ak_own_name' => 'SIG MCX Spear LT', 'ak_own_sku' => 'SIG-123' );
$GLOBALS['wc']->cart->cart_contents = array(
	'o' => array_merge( $own, array( 'product_id' => 20, 'ak_role' => 'optik', 'ak_erwerb' => 'Für diese Zusammenstellung sind keine Erwerbsdokumente nötig.' ) ),
	'm' => array_merge( $own, array( 'product_id' => 21, 'ak_role' => 'montage' ) ),
	'x' => array( 'product_id' => 3, 'ak_group' => 'p2', 'ak_role' => 'optik', 'ak_weapon' => 2 ), // Paket, Waffe entfernt
);
$cart = $GLOBALS['wc']->cart->cart_contents;
check( 'Montage gratis ohne Waffenposition (Kundenwaffe)', AK_Cart::package_complete( 'k1' ) );
check( 'Paket ohne Waffe und ohne Kundenwaffe: weiter keine Montage', ! AK_Cart::package_complete( 'p2' ) );
$d = AK_Cart::item_data( array(), $cart['o'] );
check( 'Warenkorb: Vermerk «Montage im Paket: gratis» an der Optik', has_entry( $d, 'Montage im Paket', 'gratis' ) );
check( 'Warenkorb: «Kundenwaffe: SIG MCX Spear LT (bringt Kunde zur Montage)»', has_entry( $d, 'Kundenwaffe', 'SIG MCX Spear LT (bringt Kunde zur Montage)' ) );
check( 'Warenkorb: kein «Paket» mit Waffe', ! has_entry( $d, 'Paket' ) );
check( 'Warenkorb: Erwerb an der ersten Position', has_entry( $d, 'Erwerb (Paket)' ) );
check( 'Warenkorb: Erwerb nur einmal (nicht an der Montage)', ! has_entry( AK_Cart::item_data( array(), $cart['m'] ), 'Erwerb (Paket)' ) );

$oi = new T_OrderItem();
AK_Cart::order_item_meta( $oi, 'o', $cart['o'] );
check( 'Bestellposition: Montage gratis', 'gratis' === ( $oi->meta['Montage im Paket'] ?? '' ) );
check( 'Bestellposition: Kundenwaffe sichtbar', 'SIG MCX Spear LT (bringt Kunde zur Montage)' === ( $oi->meta['Kundenwaffe'] ?? '' ) );
check( 'Bestellposition: _ak_own, Name, Art.-Nr., Paket-ID', '1' === $oi->meta['_ak_own'] && 'SIG MCX Spear LT' === $oi->meta['_ak_own_name'] && 'SIG-123' === $oi->meta['_ak_own_sku'] && 'k1' === $oi->meta['_ak_group'] );
$oi2 = new T_OrderItem();
AK_Cart::order_item_meta( $oi2, 'x', $cart['x'] );
check( 'Normale Position: keine Kundenwaffe', ! isset( $oi2->meta['Kundenwaffe'] ) && ! isset( $oi2->meta['_ak_own'] ) );

// --- Werkstatt-Notiz -------------------------------------------------------------------------
check( 'Notiz-Satz', 'Kundenwaffe: SIG MCX Spear LT (bringt Kunde zur Montage)' === AK_Eigene_Waffe::notiz( 'SIG MCX Spear LT' ) );
$om    = array( '_ak_group' => 'k1', '_ak_own' => '1', '_ak_own_name' => 'SIG MCX Spear LT', '_ak_own_sku' => 'SIG-123' );
$bestellung = new T_Order();
$bestellung->items = array(
	new T_OrderItem( 'Aimpoint CompM5', 20, 'AIM-5', array_merge( $om, array( '_ak_role' => 'optik' ) ), 1, 800.0 ),
	new T_OrderItem( 'Unity FAST Mount', 21, '', array_merge( $om, array( '_ak_role' => 'montage' ) ), 1, 200.0 ),
	new T_OrderItem( 'Glock 17 Gen5', 2, 'GL-17', array( '_ak_group' => 'p1', '_ak_role' => 'waffe' ), 1, 900.0 ),
	new T_OrderItem( 'Holosun 507K', 25, 'HS-507', array( '_ak_group' => 'p1', '_ak_role' => 'optik' ), 1, 300.0 ),
);
$notes = AK_Cart::workshop_notes( $bestellung );
check( 'Zwei Notizen (Kundenwaffe und normales Paket)', 2 === count( $notes ) );
check(
	'Notiz Kundenwaffe genau',
	isset( $notes[0] ) && 'Konfigurator-Teile: Montage gratis. Kundenwaffe: SIG MCX Spear LT (bringt Kunde zur Montage). Art.-Nr. der Waffe: SIG-123. Montieren: Aimpoint CompM5 (AIM-5), Unity FAST Mount. (Paket k1)' === $notes[0]
);
check( 'Notiz normales Paket unverändert', isset( $notes[1] ) && 'Konfigurator-Paket: Montage gratis. Waffe: Glock 17 Gen5 (Art.-Nr. GL-17). Montieren: Holosun 507K (HS-507). (Paket p1)' === $notes[1] );
check( 'Notiz ohne Art.-Nr.', false === strpos( AK_Eigene_Waffe::werkstatt_notiz( 'X', '', array( 'A' ), 'g' ), 'Art.-Nr.' ) );

// --- GA4 konfigurator_kauf mit Kundenwaffe ---------------------------------------------------
$kauf = new T_Order();
$kauf->items = array_slice( $bestellung->items, 0, 2 );
$GLOBALS['order'] = $kauf;
ob_start();
AK_Cart::ga_purchase( 1 );
$js = ob_get_clean();
check( 'konfigurator_kauf: Kundenwaffe als waffe_name/artikelnummer, kundenwaffe 1', false !== strpos( $js, '"waffe_name":"SIG MCX Spear LT"' ) && false !== strpos( $js, '"artikelnummer":"SIG-123"' ) && false !== strpos( $js, '"kundenwaffe":1' ) );
check( 'konfigurator_kauf: Wert nur der Teile', false !== strpos( $js, '"value":1000' ) && false !== strpos( $js, '"anzahl_teile":2' ) );
$GLOBALS['order'] = $bestellung;
ob_start();
AK_Cart::ga_purchase( 1 );
$js = ob_get_clean();
check( 'konfigurator_kauf gemischt: gekaufte Waffe hat Vorrang, kundenwaffe 0', false !== strpos( $js, '"waffe_name":"Glock 17 Gen5"' ) && false !== strpos( $js, '"kundenwaffe":0' ) );

// --- GA4 teile_in_warenkorb -------------------------------------------------------------------
$out = array(
	array( 'id' => 20, 'sku' => 'AIM-5', 'name' => 'Aimpoint CompM5', 'price' => 799.9, 'role' => 'optik' ),
	array( 'id' => 21, 'sku' => '', 'name' => 'Unity FAST Mount', 'price' => 200.004, 'role' => 'montage' ),
);
$ga = AK_Eigene_Waffe::ga( array( 'id' => 1, 'name' => 'SIG MCX Spear LT', 'sku' => 'SIG-123' ), $out, 999.904, 'k1' );
check( 'GA4 Ereignis teile_in_warenkorb', 'teile_in_warenkorb' === $ga['event'] );
check(
	'GA4 Parameter (waffe_id, waffe_name, artikelnummer, value, currency CHF, anzahl_teile)',
	array( 'waffe_id' => 1, 'waffe_name' => 'SIG MCX Spear LT', 'artikelnummer' => 'SIG-123', 'value' => 999.9, 'currency' => 'CHF', 'anzahl_teile' => 2, 'paket_id' => 'k1' ) === $ga['params']
);
check( 'GA4 add_to_cart: 2 Positionen, keine Waffe', 2 === count( $ga['items'] ) && array( '20', '21' ) === array_column( $ga['items'], 'item_id' ) );
check( 'GA4 add_to_cart: Felder wie bisher', array( 'item_id' => '20', 'item_name' => 'Aimpoint CompM5', 'price' => 799.9, 'quantity' => 1, 'item_category' => 'optik', 'item_list_id' => 'konfigurator', 'item_list_name' => 'Konfigurator' ) === $ga['items'][0] );
$ga2 = AK_Eigene_Waffe::ga( array( 'id' => 1 ), array_merge( array( array( 'id' => 1, 'name' => 'W', 'price' => 1, 'role' => 'waffe' ) ), $out ), 1, 'x' );
check( 'GA4: Waffenposition würde herausgefiltert', 2 === $ga2['params']['anzahl_teile'] && 2 === count( $ga2['items'] ) );

// --- Erwerb: ohne Bedingung der Waffe, Kombinationsregeln bleiben ---------------------------------
function w( $over = array() ) {
	return array_merge(
		array(
			'id' => 1, 'name' => 'SIG MCX', 'terms' => array( 617 => 'WES (Waffenerwerbsschein)', 272 => 'gültige Ausweiskopie (Pass/ID)' ),
			'art' => 'gewehr', 'funktion' => 'halbautomat', 'randfeuer' => false, 'magazin' => 10, 'laenge_ohne_schaft' => 0.0,
			'laenge_geschaetzt' => false, 'laenge_eingeklappt' => 0.0, 'schaft_art' => '',
		),
		$over
	);
}
function p( $over = array() ) {
	return array_merge(
		array(
			'id' => 20, 'name' => 'Teil', 'gruppe' => 'optik', 'terms' => array(), 'schalldaempfer' => false, 'laser' => false,
			'nachtsicht' => false, 'schaft_art' => '', 'brace' => false, 'laenge_eingeklappt' => 0.0, 'eingeklappt_funktion' => true,
			'magazin' => 0, 'magazin_plus' => 0,
		),
		$over
	);
}
$r = AK_Erwerb::evaluate( w(), array( p() ) );
check( 'Paket mit Waffe: WES nötig', AK_Erwerb::WES === $r['stufe'] );
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true ) ), array( p() ) );
check( 'Kundenwaffe + Optik: keine Dokumente (Waffe fällt aus der Kaufliste)', AK_Erwerb::KEINE === $r['stufe'] && 'Für diese Zusammenstellung sind keine Erwerbsdokumente nötig.' === $r['satz'] && '' === AK_Erwerb::kauf_liste( $r ) );
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true, 'terms' => array() ) ), array( p() ) );
check( 'Kundenwaffe ohne Attribut: keine Abklärung «keine Erwerbsbedingung hinterlegt»', ! $r['abklaerung'] );
$r = AK_Erwerb::evaluate( w( array( 'terms' => array() ) ), array( p() ) );
check( 'Paket mit Waffe ohne Attribut: Abklärung wie bisher', in_array( 'Für die Waffe ist keine Erwerbsbedingung hinterlegt.', $r['abklaerung'], true ) );
// Brace an Faustfeuerwaffe mit 17 Schuss (R2 + R3): Ausnahmebewilligung wegen der Kundenwaffe.
$pist  = w( array( 'eigene' => true, 'name' => 'Glock 17', 'art' => 'pistole', 'magazin' => 17 ) );
$brace = p( array( 'id' => 30, 'name' => 'SB Brace', 'gruppe' => 'schaft', 'schaft_art' => 'fest', 'brace' => true ) );
$r     = AK_Erwerb::evaluate( $pist, array( $brace ) );
check( 'Brace an Kundenpistole: Ausnahmebewilligung (Kombiregel bleibt)', AK_Erwerb::AB === $r['stufe'] );
check( 'Brace an Kundenpistole: Zeile «Kundenwaffe» mit Grund Art. 4a WV', isset( $r['zeilen'][0] ) && 'Kundenwaffe' === $r['zeilen'][0]['fuer'] && false !== strpos( $r['zeilen'][0]['grund'], 'Art. 4a Abs. 1 WV' ) );
check( 'Brace an Kundenpistole: Satz nennt «(Kundenwaffe)»', false !== strpos( $r['satz'], '(Kundenwaffe)' ) && '' !== AK_Erwerb::kauf_liste( $r ) );
// Magazin über 20 an Kundenwaffe (Halbautomat).
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true, 'art' => 'pistole', 'magazin' => 10 ) ), array( p( array( 'gruppe' => 'magazin', 'magazin' => 33 ) ) ) );
check( 'Magazin 33 an Kundenpistole: Ausnahmebewilligung', AK_Erwerb::AB === $r['stufe'] );
// Klappschaft eingeklappt unter 60 cm (R4).
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true, 'laenge_ohne_schaft' => 400.0 ) ), array( p( array( 'gruppe' => 'schaft', 'schaft_art' => 'klapp', 'laenge_eingeklappt' => 50.0 ) ) ) );
check( 'Klappschaft an Kundenwaffe, 45 cm: kantonale Ausnahmebewilligung', AK_Erwerb::KANTON === $r['stufe'] );
// Laser als Teil: eigene Bedingung des Teils bleibt.
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true ) ), array( p( array( 'gruppe' => 'laser', 'laser' => true, 'name' => 'PEQ-15' ) ) ) );
check( 'Laser zur Kundenwaffe: kantonale Ausnahmebewilligung', AK_Erwerb::KANTON === $r['stufe'] );
// Erwerbssperre sperrt auch mit Kundenwaffe (R5).
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true ) ), array( p( array( 'gruppe' => 'schaft', 'schaft_art' => 'ohne' ) ) ) );
check( 'Langwaffe ohne Schulterstütze: Sperre auch mit Kundenwaffe', ! empty( $r['sperre'] ) );

// --- Nachauftrag Julia 30.12.: Teile behalten ihre Bedingung, Kundenwaffe mit Ausnahmebewilligung ----------
$kw = w( array( 'eigene' => true ) );
$r  = AK_Erwerb::evaluate( $kw, array( p( array( 'gruppe' => 'laser', 'laser' => true, 'name' => 'PEQ-15' ) ) ) );
check( 'Laser: eigene Bedingung im Satz (Warenkorb/Checkout)', false !== strpos( $r['satz'], 'kantonale Ausnahmebewilligung (Laser)' ) );
check( 'Laser ohne Attribut (R1): Zusatz (Nachauftrag 3), Kundenwaffe nicht', true === $r['teile_pflicht'] && false === $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( $kw, array( p( array( 'gruppe' => 'laser', 'laser' => true, 'name' => 'PEQ-15', 'terms' => array( 658 => 'kantonale Ausnahmebewilligung' ) ) ) ) );
check( 'Laser mit Attribut: Zusatz', true === $r['teile_pflicht'] && AK_Erwerb::KANTON === $r['stufe'] );
$r = AK_Erwerb::evaluate( $kw, array( p( array( 'gruppe' => 'schalldaempfer', 'schalldaempfer' => true, 'name' => 'Rotex' ) ) ) );
check( 'Schalldämpfer ohne Attribut (R1): kantonal, Zusatz', AK_Erwerb::KANTON === $r['stufe'] && $r['teile_pflicht'] && false !== strpos( $r['satz'], 'kantonale Ausnahmebewilligung' ) );
$r = AK_Erwerb::evaluate( $kw, array( p( array( 'gruppe' => 'magazin', 'terms' => array( 617 => 'WES (Waffenerwerbsschein)' ), 'name' => 'Teil mit WES' ) ) ) );
check( 'Teil mit eigenem Attribut WES: bleibt WES', AK_Erwerb::WES === $r['stufe'] && false !== strpos( $r['satz'], 'WES' ) && $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( $kw, array( p() ) );
check( 'Nur Optik: nichts bewilligungspflichtig', false === $r['teile_pflicht'] && false === $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( $pist, array( $brace ) );
check( 'R2 Brace an Kundenpistole (17 Schuss): kundenwaffe_ab', true === $r['kundenwaffe_ab'] && false === $r['teile_pflicht'] );
check( 'R2: Zeile «Kundenwaffe» mit Julias Satz', 'Kundenwaffe' === $r['zeilen'][0]['fuer'] && 'Mit diesem Umbau braucht deine Waffe eine Ausnahmebewilligung. Bring sie zur Montage mit.' === $r['zeilen'][0]['hinweis'] );
$h = AK_Erwerb::html( $r );
check( 'R2: Satz sichtbar (nicht nur unter Details) und in der Zeile', false !== strpos( $h, '<p class="ak-erwerb-kunde"><strong>Kundenwaffe:</strong> Mit diesem Umbau braucht deine Waffe eine Ausnahmebewilligung. Bring sie zur Montage mit.</p>' ) && false !== strpos( $h, 'Glock 17: Mit diesem Umbau braucht deine Waffe' ) );
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true, 'art' => 'pistole' ) ), array( p( array( 'gruppe' => 'magazin', 'magazin' => 33, 'name' => 'Magazin 33' ) ) ) );
check( 'R3 Magazin 33 (ohne Attribut): Kundenwaffe mit Ausnahmebewilligung, Zusatz', $r['kundenwaffe_ab'] && $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( w( array( 'eigene' => true, 'laenge_ohne_schaft' => 400.0 ) ), array( p( array( 'gruppe' => 'schaft', 'schaft_art' => 'klapp', 'laenge_eingeklappt' => 50.0 ) ) ) );
check( 'R4 Klappschaft 45 cm: kundenwaffe_ab, Schaft selbst nicht', $r['kundenwaffe_ab'] && ! $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( w( array( 'art' => 'pistole', 'magazin' => 17, 'terms' => array( 617 => 'WES' ) ) ), array( $brace ) );
check( 'Paket mit Waffe (ohne Schalter): kein Kundenwaffe-Satz', false === $r['kundenwaffe_ab'] && empty( $r['zeilen'][0]['hinweis'] ) );
check(
	'Werkstatt-Notiz mit Ausnahmebewilligung (Art. 9e WV)',
	'Konfigurator-Teile: Montage gratis. Kundenwaffe: Glock 17 (bringt Kunde zur Montage). Art.-Nr. der Waffe: GL-17. Montieren: SB Brace. Montage nur mit Kopie der Ausnahmebewilligung für genau diese Waffe (Art. 9e WV). (Paket k9)' === AK_Eigene_Waffe::werkstatt_notiz( 'Glock 17', 'GL-17', array( 'SB Brace' ), 'k9', true )
);
$oi3 = new T_OrderItem();
AK_Cart::order_item_meta( $oi3, 'b', array( 'ak_group' => 'k9', 'ak_weapon' => 2, 'ak_role' => 'schaft', 'ak_own' => 1, 'ak_own_name' => 'Glock 17', 'ak_own_sku' => 'GL-17', 'ak_own_ab' => 1 ) );
check( 'Bestellposition: _ak_own_ab', '1' === ( $oi3->meta['_ak_own_ab'] ?? '' ) );
$ab_order = new T_Order();
$ab_order->items = array( new T_OrderItem( 'SB Brace', 30, '', $oi3->meta ) );
$ab_notes = AK_Cart::workshop_notes( $ab_order );
check( 'workshop_notes: Zusatz Art. 9e WV', isset( $ab_notes[0] ) && false !== strpos( $ab_notes[0], 'Montage nur mit Kopie der Ausnahmebewilligung für genau diese Waffe (Art. 9e WV).' ) );
check( 'workshop_notes ohne Umbau: kein Zusatz', isset( $notes[0] ) && false === strpos( $notes[0], 'Art. 9e' ) );
check( 'Zurücklegen-Einleitung Kundenwaffe', 'Du möchtest die Teile ansehen und erst bei der Abholung bezahlen? Wir legen sie dir zurück. Deine Waffe kannst du zur Montage mitbringen.' === AK_Zuruecklegen::intro( true, false ) );
check( 'Zurücklegen-Einleitung Kundenwaffe mit bewilligungspflichtigem Teil', 'Du möchtest die Teile ansehen und erst bei der Abholung bezahlen? Wir legen sie dir zurück. Deine Waffe kannst du zur Montage mitbringen. Für bewilligungspflichtige Teile bringst du die nötigen Erwerbsdokumente im Original mit.' === AK_Zuruecklegen::intro( true, true ) );
check( 'Zurücklegen-Einleitung Paket unverändert (R2)', 'Du möchtest das Paket ansehen und erst bei der Abholung bezahlen? Wir legen es dir zurück. Für die Waffe bringst du die nötigen Erwerbsdokumente im Original und einen Ausweis mit.' === AK_Zuruecklegen::intro( false, true ) );
check( 'JS: Einleitung schaltet um (zurIntro bei Schalter und Erwerb)', 2 <= substr_count( (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/assets/konfigurator.js' ), 'this.zurIntro()' ) + substr_count( (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/assets/konfigurator.js' ), 'self.zurIntro()' ) );

// --- Nachauftrag 2 (Julia 28.11./30.12.): Brace an der Kundenpistole, Zusatz ab jedem Erwerbsattribut ----------
$kp = function ( $mag ) { return w( array( 'eigene' => true, 'name' => 'Glock 17', 'art' => 'pistole', 'magazin' => $mag, 'terms' => array() ) ); };
$br = function ( $art, $over = array() ) { return p( array_merge( array( 'id' => 30, 'name' => 'Brace', 'gruppe' => 'schaft', 'schaft_art' => $art, 'brace' => true ), $over ) ); };
$r = AK_Erwerb::evaluate( $kp( 10 ), array( $br( 'klapp' ) ) );
check( 'Brace klappbar, Magazin 10: kantonale Ausnahmebewilligung (Bst. d), Satz Kundenwaffe', AK_Erwerb::KANTON === $r['stufe'] && $r['kundenwaffe_ab'] && false !== strpos( $r['zeilen'][0]['grund'], 'Art. 5 Abs. 1 Bst. d WG' ) && AK_Erwerb::KUNDENWAFFE_AB === $r['zeilen'][0]['hinweis'] );
check( 'Brace klappbar: ohne Abklärung zur Länge', ! $r['abklaerung'] );
$r = AK_Erwerb::evaluate( $kp( 10 ), array( $br( 'teleskop' ) ) );
check( 'Brace einschiebbar, Magazin 10: kantonale Ausnahmebewilligung', AK_Erwerb::KANTON === $r['stufe'] && $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( $kp( 10 ), array( $br( '' ) ) );
check( 'Brace Bauart unbekannt: strenger (klappbar), Grund nennt es, keine Abklärung zur Bauart', AK_Erwerb::KANTON === $r['stufe'] && $r['kundenwaffe_ab'] && false !== strpos( $r['zeilen'][0]['grund'], 'wir rechnen mit klappbar' ) && ! $r['abklaerung'] );
$r = AK_Erwerb::evaluate( $kp( 10 ), array( $br( 'fest' ) ) );
check( 'Brace fest, Magazin 10: nur Brace-Hinweis, kein Satz', AK_Erwerb::KEINE === $r['stufe'] && ! $r['kundenwaffe_ab'] && isset( $r['zeilen'][0] ) && false !== strpos( $r['zeilen'][0]['grund'], 'Art. 4a Abs. 1 WV' ) && empty( $r['zeilen'][0]['hinweis'] ) );
$r = AK_Erwerb::evaluate( $kp( 15 ), array( $br( 'fest' ) ) );
check( 'Brace fest, Magazin 15 (Zentralfeuer): Ausnahmebewilligung (Bst. c), Satz', AK_Erwerb::AB === $r['stufe'] && $r['kundenwaffe_ab'] && false !== strpos( $r['zeilen'][0]['grund'], 'Art. 5 Abs. 1 Bst. c WG' ) );
$r = AK_Erwerb::evaluate( array_merge( $kp( 15 ), array( 'randfeuer' => true ) ), array( $br( 'fest' ) ) );
check( 'Brace fest, Magazin 15 Randfeuer: kein Satz', ! $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( $kp( 10 ), array( $br( 'klapp', array( 'eingeklappt_funktion' => false ) ) ) );
check( 'Brace klappbar, eingeklappt nicht schussfähig (Feld «nein»): kein Satz', ! $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( $kp( 10 ), array( p( array( 'gruppe' => 'schaft', 'schaft_art' => 'klapp', 'name' => 'Klappschaft' ) ) ) );
check( 'Klapp-Schulterstütze (kein Brace) an Kundenpistole: gleich wie Brace', AK_Erwerb::KANTON === $r['stufe'] && $r['kundenwaffe_ab'] );
// Ohne Schalter (Waffe gekauft): R4 wie bisher, Abweichung zu Julias Regel (gemeldet, nicht geändert).
$r = AK_Erwerb::evaluate( array_merge( $kp( 10 ), array( 'eigene' => false, 'terms' => array( 617 => 'WES' ) ) ), array( $br( 'klapp' ) ) );
check( 'Ohne Schalter gleich gerechnet: Brace klappbar ohne Längen = kantonal, keine Abklärung (Nachauftrag 3)', AK_Erwerb::KANTON === $r['stufe'] && ! $r['abklaerung'] && false === $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( $kw, array( p( array( 'terms' => array( 272 => 'gültige Ausweiskopie (Pass/ID)' ) ) ) ) );
check( 'Zusatz: Teil nur mit Ausweis-Attribut', true === $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( $kw, array( p( array( 'terms' => array( 11242 => 'schriftlicher Vertrag, ab 18 Jahren' ) ) ) ) );
check( 'Zusatz: Teil mit Vertrag', true === $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( $kw, array( p(), p( array( 'id' => 21 ) ) ) );
check( 'Zusatz: Teile ohne Attribut, keiner', false === $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( $kw, array( p( array( 'gruppe' => 'magazin', 'magazin' => 10 ) ) ) );
check( 'Zusatz: Magazin bis zur Grenze ohne Attribut, keiner', false === $r['teile_pflicht'] );
$r = AK_Erwerb::evaluate( $kp( 10 ), array( $br( 'klapp', array( 'laenge_eingeklappt' => 300.0 ) ) ) );
check( 'Brace klappbar, Waffenlänge fehlt (Schaftlänge da): kantonal', AK_Erwerb::KANTON === $r['stufe'] && $r['kundenwaffe_ab'] );
$r = AK_Erwerb::evaluate( array_merge( $kp( 10 ), array( 'laenge_ohne_schaft' => 400.0 ) ), array( $br( 'klapp', array( 'laenge_eingeklappt' => 250.0 ) ) ) );
check( 'Brace klappbar, beide Längen erfasst, 65 cm: kein Bst. d', AK_Erwerb::KEINE === $r['stufe'] && ! $r['kundenwaffe_ab'] );

// --- Nachauftrag 4: Schalldämpfer ohne Rückstossverstärker an Pistole mit kippendem Lauf ---------------------------
check( 'Hinweistext genau', 'Dieser Schalldämpfer hat keinen Rückstossverstärker. An einer Pistole mit kippendem Lauf lädt sie damit nicht zuverlässig nach. Frag uns nach einer passenden Lösung.' === AK_Technik::RUECKSTOSS );
check( 'Kipplauf automatisch: Pistole + Halbautomat (Walther PDP, Glock, P320)', AK_Technik::kipplauf( '', 'pistole', 'halbautomat', array() ) );
check( 'Kipplauf automatisch: nicht bei AR-/AK-Pistole', ! AK_Technik::kipplauf( '', 'pistole', 'halbautomat', array( 'ar15' ) ) && ! AK_Technik::kipplauf( '', 'pistole', 'halbautomat', array( 'ak' ) ) );
check( 'Kipplauf automatisch: nicht bei Langwaffe, Revolver, Funktion unbekannt', ! AK_Technik::kipplauf( '', 'langwaffe', 'halbautomat' ) && ! AK_Technik::kipplauf( '', 'pistole', 'andere' ) && ! AK_Technik::kipplauf( '', 'pistole', '' ) );
check( 'Kipplauf Feld «nein» (Beretta 92) schlägt die Annahme', ! AK_Technik::kipplauf( 'nein', 'pistole', 'halbautomat' ) );
check( 'Kipplauf Feld «ja» von Hand', AK_Technik::kipplauf( 'ja', 'langwaffe', '' ) );
check( 'Booster nur bei «ja»', AK_Technik::booster( 'ja' ) && ! AK_Technik::booster( 'nein' ) && ! AK_Technik::booster( '' ) );
check( 'SD-988100 ohne Booster-Feld an PDP: Hinweis', array( AK_Technik::RUECKSTOSS ) === AK_Technik::hinweise( true, array( '' ) ) );
check( 'Dämpfer «nein» an Kipplauf: Hinweis', array( AK_Technik::RUECKSTOSS ) === AK_Technik::hinweise( true, array( 'nein' ) ) );
check( 'Dämpfer mit Booster: kein Hinweis', array() === AK_Technik::hinweise( true, array( 'ja' ) ) );
check( 'Kein Dämpfer gewählt: kein Hinweis', array() === AK_Technik::hinweise( true, array() ) );
check( 'Waffe ohne kippenden Lauf: kein Hinweis', array() === AK_Technik::hinweise( false, array( '' ) ) );
check( 'Zwei Dämpfer, einer ohne Booster: ein Hinweis', 1 === count( AK_Technik::hinweise( true, array( 'ja', 'nein' ) ) ) );
check( 'HTML escaped, eigene Klasse', '<p class="ak-technik-hinweis">a &lt;b&gt;</p>' === AK_Technik::html( array( 'a <b>' ) ) && '' === AK_Technik::html( array() ) );
$adm = (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-admin.php' );
check( 'Admin: Felder booster und kipplauf gespeichert und auf ja/nein begrenzt', false !== strpos( $adm, "'booster', 'kipplauf' );" ) && false !== strpos( $adm, 'name="ak[booster]"' ) && false !== strpos( $adm, 'name="ak[kipplauf]"' ) && false !== strpos( $adm, 'AK_Technik::JA_NEIN[ $val ]' ) );
$fe = (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-frontend.php' );
check( 'Frontend: ak_erwerb liefert technik, Box .ak-technik im Konfigurator', false !== strpos( $fe, "'technik'       => AK_Technik::html( AK_Technik::for_selection( \$weapon_id, \$ids ) )" ) && false !== strpos( $fe, '<div class="ak-technik"' ) );
check( 'JS: Hinweis wird gesetzt, Dämpfer bleibt wählbar (nur Anzeige)', false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/assets/konfigurator.js' ), "find('.ak-technik').html(res.data.technik" ) );

// --- Loop-Link «Konfigurieren» -----------------------------------------------------------------
$vis  = array( 5 => true, 7 => true );
$base = 'https://armatum.ch/konfigurator/';
check( 'Loop-Link für sichtbare Waffe', '<a class="ak-loop-link" href="https://armatum.ch/konfigurator/?waffe=5&amp;einstieg=liste">Konfigurieren</a>' === AK_Frontend::loop_link_html( 5, $vis, $base ) );
check( 'Loop-Link: keiner für nicht sichtbare Waffe / Zubehör', '' === AK_Frontend::loop_link_html( 6, $vis, $base ) );
check( 'Loop-Link: keiner ohne Konfigurator-Seite', '' === AK_Frontend::loop_link_html( 5, $vis, '' ) );
check( 'Loop-Link: keiner für ID 0', '' === AK_Frontend::loop_link_html( 0, array( 0 => true ), $base ) );
check( 'Loop-Link: Seite mit Parameter (?page_id=)', false !== strpos( AK_Frontend::loop_link_html( 7, $vis, 'https://armatum.ch/?page_id=9' ), '?page_id=9&amp;waffe=7&amp;einstieg=liste' ) );
AK_Frontend::init();
$hook = array_values( array_filter( $GLOBALS['actions'], function ( $a ) { return 'woocommerce_after_shop_loop_item' === $a[0]; } ) );
check( 'Hook woocommerce_after_shop_loop_item nach dem Warenkorb-Knopf (Priorität > 10)', 1 === count( $hook ) && array( 'AK_Frontend', 'loop_link' ) === $hook[0][1] && $hook[0][2] > 10 );
$js = (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/assets/konfigurator.js' );
check( 'JS: EINSTIEG übernimmt jeden Wert aus ?einstieg= (also auch «liste»)', false !== strpos( $js, "get('einstieg')" ) );
check( 'JS: sendet own_weapon (Warenkorb, Erwerb, Zurücklegen)', 3 <= substr_count( $js, 'own_weapon' ) );

echo $fails ? "\n$fails von $count Prüfungen fehlgeschlagen\n" : "\nAlle $count Prüfungen ok\n";
exit( $fails ? 1 : 0 );
