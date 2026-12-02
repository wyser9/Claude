<?php
/**
 * CLI-Tests für Kaliber-Erkennung und Schalldämpfer-/Waffenart-Regeln des Armatum Konfigurators.
 * Aufruf: php wordpress/tests/ak-kaliber-test.php   (ohne WordPress, mit kleinen Platzhalter-Funktionen)
 */

define( 'ABSPATH', __DIR__ . '/' );

// --- Minimaler Ersatz für WordPress/WooCommerce ---------------------------------------------
$GLOBALS['ak_test_products'] = array();

function wp_specialchars_decode( $s ) { return html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function is_wp_error( $x ) { return false; }
function get_post_type( $id ) { return isset( $GLOBALS['ak_test_products'][ $id ] ) ? 'product' : false; }
function wp_get_post_parent_id( $id ) { return 0; }
function get_the_title( $id ) { return $GLOBALS['ak_test_products'][ $id ]['name'] ?? ''; }
function get_post_meta( $id, $key, $single = false ) {
	$k = substr( $key, 4 ); // ohne _ak_
	return $GLOBALS['ak_test_products'][ $id ]['meta'][ $k ] ?? '';
}
function wp_get_post_terms( $id, $tax, $args = array() ) {
	return $GLOBALS['ak_test_products'][ $id ]['terms'][ $tax ] ?? array();
}
class AK_Test_Product {
	public $id;
	public function __construct( $id ) { $this->id = $id; }
	public function get_name() { return $GLOBALS['ak_test_products'][ $this->id ]['name']; }
	public function get_attribute( $a ) { return $GLOBALS['ak_test_products'][ $this->id ]['attr'][ $a ] ?? ''; }
}
function get_option( $k, $d = false ) { return 'ak_cache_ver' === $k ? 1 : $d; }
// Rollen-Listen für compute_options_for_weapon (ab 1.0.13, HUB-Test): $GLOBALS['ak_test_roles'][ Rolle ] = IDs.
function get_transient( $k ) {
	return 0 === strpos( $k, 'ak_role_' ) ? array( 'v' => 1, 'ids' => $GLOBALS['ak_test_roles'][ substr( $k, 8 ) ] ?? array() ) : false;
}
function set_transient( $k, $v, $t = 0 ) {}
function wc_get_product( $id ) { return isset( $GLOBALS['ak_test_products'][ $id ] ) ? new AK_Test_Product( $id ) : false; }

require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php';

function product( $id, $name, $meta = array(), $attr = array(), $terms = array() ) {
	$GLOBALS['ak_test_products'][ $id ] = compact( 'name', 'meta', 'attr', 'terms' );
}

$fails = 0;
$count = 0;
function check( $label, $got, $want ) {
	global $fails, $count;
	$count++;
	$ok = is_float( $want ) ? abs( $got - $want ) < 0.001 : $got === $want;
	if ( ! $ok ) {
		$fails++;
		echo "FEHLER  $label: erhalten " . var_export( $got, true ) . ', erwartet ' . var_export( $want, true ) . "\n";
	} else {
		echo "ok      $label\n";
	}
}

// --- 1. Kaliber-Schreibweisen (Shop-Team) -------------------------------------------------------
$cal = array(
	'9x19 mm'          => array( 9.1, array( 'pistole' ) ),
	'9 mm Luger'       => array( 9.1, array( 'pistole' ) ),
	'9mm Para'         => array( 9.1, array( 'pistole' ) ),
	'9x19mm'           => array( 9.1, array( 'pistole' ) ),
	'9×19 mm'          => array( 9.1, array( 'pistole' ) ),
	'.308 Win'         => array( 7.8, array( 'gewehr' ) ),
	'7.62x51 mm NATO'  => array( 7.8, array( 'gewehr' ) ),
	'.223 Rem'         => array( 5.7, array( 'gewehr' ) ),
	'5.56x45 mm NATO'  => array( 5.7, array( 'gewehr' ) ),
	'.243 Win'         => array( 6.2, array( 'gewehr' ) ),
	'.22 LR'           => array( 5.7, array( 'kk' ) ),
	'.22LR'            => array( 5.7, array( 'kk' ) ),
	'5.6 mm lfB'       => array( 5.7, array( 'kk' ) ),
	'.22 WMR'          => array( 5.7, array( 'kk' ) ),
	'.22 Hornet'       => array( 5.7, array( 'gewehr' ) ),
	'.22-250 Rem'      => array( 5.7, array( 'gewehr' ) ),
	'.17 HMR'          => array( 5.7, array( 'kk' ) ),
	'.45 ACP'          => array( 11.5, array( 'pistole' ) ),
	'.45-70 Govt'      => array( 11.5, array( 'gewehr' ) ),
	'.40 S&W'          => array( 10.2, array( 'pistole' ) ),
	'.300 AAC Blackout' => array( 7.8, array( 'gewehr' ) ),
	'.30-06 Springfield' => array( 7.8, array( 'gewehr' ) ),
	'6.5 Creedmoor'    => array( 6.7, array( 'gewehr' ) ),
	'7.62x39 mm'       => array( 7.8, array( 'gewehr' ) ),
	'.338 Lapua Magnum' => array( 8.6, array( 'gewehr' ) ),
	'9.3x62'           => array( 9.5, array( 'gewehr' ) ),
	'5.7x28 mm'        => array( 5.7, array( 'pistole' ) ),
	'.357 Magnum'      => array( 9.1, array( 'pistole' ) ),
	'.380 ACP'         => array( 9.1, array( 'pistole' ) ),
	'5.56 / 9mm'       => array( 9.1, array( 'gewehr', 'pistole' ) ),
	'.224 and 9mm'     => array( 9.1, array( 'pistole', 'gewehr' ) ),
	'7mm - .30 (.308)' => array( 7.8, array( 'gewehr' ) ),
	'bis 9.3 mm'       => array( 9.3, array() ),
	// 1.0.13: «.45» darf nicht in «5.45» treffen (WBP Jack 5.45x39 wurde als 11.5 mm gelesen).
	'5.45x39 mm'       => array( 5.7, array( 'gewehr' ) ),
	'5.45x39'          => array( 5.7, array( 'gewehr' ) ),
	'5,45x39 mm'       => array( 5.7, array( 'gewehr' ) ),
	'.45 Auto'         => array( 11.5, array( 'pistole' ) ),
);
foreach ( $cal as $text => $want ) {
	check( "kaliber_mm «{$text}»", AK_Data::caliber_from_text( $text, true ), $want[0] );
	$got = AK_Data::caliber_classes_from_text( $text );
	sort( $got );
	sort( $want[1] );
	check( "klasse «{$text}»", $got, $want[1] );
}
// Produktname (ohne lockere Erkennung).
check( 'Name «Glock 17 MOS Gen5 9x19mm»', AK_Data::caliber_from_text( 'Glock 17 MOS Gen5 9x19mm' ), 9.1 );
check( 'Name «Glock 45» (Modell, kein Kaliber)', AK_Data::caliber_from_text( 'Glock 45' ), 0.0 );
check( 'Name «HK416 A5 .223»', AK_Data::caliber_from_text( 'HK416 A5 .223' ), 5.7 );
check( 'Name «WBP Jack 5.45x39 Tactical»', AK_Data::caliber_from_text( 'WBP Jack 5.45x39 Tactical' ), 5.7 );
check( 'Name «Mini Jack 5.45x39 Wood»', AK_Data::caliber_from_text( 'Mini Jack 5.45x39 Wood' ), 5.7 );

// --- 2. Waffen und Teile ------------------------------------------------------------------------
$pistol_cat = array( 'product_cat' => array( 'Pistolen' ) );
$long_cat   = array( 'product_cat' => array( 'Halbautomaten' ) );
product( 1, 'SIG516 G3 Bronze', array( 'role' => 'waffe', 'plattform' => 'ar15' ), array( 'pa_kaliber' => '5.56x45 mm NATO' ), $long_cat );
product( 2, 'Glock 17 MOS Gen5', array( 'role' => 'waffe', 'plattform' => 'pistole' ), array( 'pa_kaliber' => '9 mm Luger' ), $pistol_cat );
product( 3, 'SIG Sauer P320 X-Carry', array( 'role' => 'waffe' ), array(), $pistol_cat ); // Kaliber unbekannt
product( 4, 'B&T APC9 Pro', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm' ), $long_cat ); // Pistolenkaliber-Karabiner
product( 5, 'Ruger 10/22', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '.22 LR' ), $long_cat );
product( 6, 'Sig Cross', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '.308 Win' ), $long_cat );
product( 8, 'WBP Jack 5.45x39 Tactical', array( 'role' => 'waffe', 'plattform' => 'ak' ), array( 'pa_kaliber' => '5.45x39 mm' ), $long_cat );
product( 7, 'Walther PDP .22', array( 'role' => 'waffe', 'waffenart' => 'pistole' ), array( 'pa_kaliber' => '.22 LR' ) );

$sd = function ( $id, $name, $meta = array(), $attr = array() ) {
	product( $id, $name, array_merge( array( 'role' => 'zubehoer', 'gruppe' => 'schalldaempfer' ), $meta ), $attr );
};
$sd( 101, 'SD-988006-M9A3 Schalldämpfer', array( 'plattform' => 'pistole' ), array( 'pa_kaliber' => '9 mm Luger' ) );
$sd( 102, 'Schalldämpfer 9mm ohne Plattform', array(), array( 'pa_kaliber' => '9x19 mm' ) );
$sd( 103, 'B&T Tiger OK1079 .22LR', array( 'kaliber' => '.243 Win' ), array( 'pa_kaliber' => '.22 LR' ) );
$sd( 104, 'KK-Dämpfer .22 LR', array(), array( 'pa_kaliber' => '.22 LR' ) );
$sd( 105, 'Rifle Can 5.56', array(), array( 'pa_kaliber' => '5.56x45 mm NATO' ) );
$sd( 106, 'Rifle Can .30', array(), array( 'pa_kaliber' => '7.62x51 mm NATO' ) );
$sd( 107, 'Dämpfer ohne Kaliber' );
$sd( 108, 'Kurzwaffen-Dämpfer (Feld)', array( 'waffenart' => 'pistole' ) );
$sd( 109, 'Multi 9mm/.22LR', array(), array( 'pa_kaliber' => '9 mm Luger, .22 LR' ) );
$sd( 110, '.45 ACP Dämpfer', array(), array( 'pa_kaliber' => '.45 ACP' ) );

$want = array(
	// Waffe => array( SD-ID => passt? )  (nur Waffenart-/Klassen-Regel, ohne Bohrung und Gewinde)
	1 => array( 101 => false, 102 => false, 103 => true, 104 => false, 105 => true, 106 => true, 107 => true, 108 => false, 109 => false, 110 => false ),
	2 => array( 101 => true, 102 => true, 103 => true, 104 => false, 105 => true, 106 => true, 107 => true, 108 => true, 109 => true, 110 => true ),
	3 => array( 101 => true, 102 => true, 104 => false, 108 => true ),
	4 => array( 101 => true, 102 => true, 104 => false, 105 => true ),
	5 => array( 101 => false, 102 => false, 103 => true, 104 => true, 109 => true ),
	6 => array( 101 => false, 102 => false, 104 => false, 106 => true ),
	7 => array( 101 => false, 104 => true, 109 => true ),
);
foreach ( $want as $w => $list ) {
	foreach ( $list as $p => $ok ) {
		check( 'SD ' . get_the_title( $p ) . ' an ' . get_the_title( $w ), AK_Data::suppressor_ok( $w, $p ), $ok );
	}
}
// Bohrungsregel bleibt: .243-Dämpfer an .22-Waffe ja, 9-mm-Dämpfer an .45 nein.
check( 'Bohrung .243-SD an 10/22', AK_Data::caliber_ok( 5, 103 ), true );
check( 'Bohrung 5.56-SD an .308', AK_Data::caliber_ok( 6, 105 ), false );
check( 'Bohrung 5.56-SD an 5.45x39 (1.0.13)', AK_Data::caliber_ok( 8, 105 ), true );
check( 'SD 5.56 an 5.45x39 (Klasse Gewehr)', AK_Data::suppressor_ok( 8, 105 ), true );
check( '.45-ACP-SD nicht an 5.45x39 (Pistolenklasse)', AK_Data::suppressor_ok( 8, 110 ), false );

// Zweibein / Frontgriff nur Langwaffen, Lampe nach Waffenart.
product( 201, 'Harris Zweibein', array( 'role' => 'zubehoer', 'gruppe' => 'zweibein' ) );
product( 202, 'Magpul AFG', array( 'role' => 'zubehoer', 'gruppe' => 'handgriff' ) );
product( 203, 'Streamlight TLR-7', array( 'role' => 'zubehoer', 'gruppe' => 'lampe' ) );
check( 'Zweibein an Glock', AK_Data::weapon_type_ok( 2, 201 ), false );
check( 'Zweibein an SIG516', AK_Data::weapon_type_ok( 1, 201 ), true );
check( 'Frontgriff an P320', AK_Data::weapon_type_ok( 3, 202 ), false );
check( 'Frontgriff an APC9 (Karabiner)', AK_Data::weapon_type_ok( 4, 202 ), true );
check( 'TLR-7 an Glock', AK_Data::weapon_type_ok( 2, 203 ), true );
check( 'TLR-7 an SIG516', AK_Data::weapon_type_ok( 1, 203 ), false );

// --- 3. Mündungskette (1.0.13): HUB nur, wenn mindestens ein passender Dämpfer darauf sitzt -------------
$mz = function ( $id, $name, $gruppe, $meta = array(), $attr = array() ) {
	product( $id, $name, array_merge( array( 'role' => 'zubehoer', 'gruppe' => $gruppe ), $meta ), $attr );
};
product( 401, 'PCC 9 mm 1/2x28', array( 'role' => 'waffe', 'slot_muendung_anchor' => '100,100', 'slot_muendung_if' => '1/2x28' ), array( 'pa_kaliber' => '9x19 mm' ), $long_cat );
product( 402, 'AR15 5.56 1/2x28', array( 'role' => 'waffe', 'plattform' => 'ar15', 'slot_muendung_anchor' => '100,100', 'slot_muendung_if' => '1/2x28' ), array( 'pa_kaliber' => '5.56x45 mm NATO' ), $long_cat );
$mz( 411, 'HUB 1/2x28 auf 1.375x24', 'hub', array( 'schnittstelle' => '1/2x28', 'ausgang' => '1.375x24' ) );
$mz( 412, 'HUB 1/2x28 auf 3-Lug', 'hub', array( 'schnittstelle' => '1/2x28', 'ausgang' => '3-lug' ) );
$mz( 421, 'Rifle Can 5.56 HUB', 'schalldaempfer', array( 'schnittstelle' => '1.375x24' ), array( 'pa_kaliber' => '5.56x45 mm NATO' ) );
$mz( 422, 'Pistolendämpfer 9 mm 3-Lug', 'schalldaempfer', array( 'schnittstelle' => '3-lug', 'waffenart' => 'pistole' ), array( 'pa_kaliber' => '9x19 mm' ) );
$mz( 423, 'Rifle Can 5.56 direkt 1/2x28', 'schalldaempfer', array( 'schnittstelle' => '1/2x28' ), array( 'pa_kaliber' => '5.56x45 mm NATO' ) );
$GLOBALS['ak_test_roles'] = array( 'zubehoer' => array( 411, 412, 421, 422, 423 ) );
$o = AK_Data::compute_options_for_weapon( 401 );
check( 'PCC 9 mm: HUB 1.375x24 ohne 9-mm-Dämpfer nicht wählbar, 3-Lug-HUB schon', $o['parts']['hub'] ?? array(), array( 412 ) );
check( 'PCC 9 mm: nur 9-mm-Dämpfer', $o['parts']['schalldaempfer'] ?? array(), array( 422 ) );
$o = AK_Data::compute_options_for_weapon( 402 );
check( 'AR15 5.56: HUB 1.375x24 mit Dämpfer wählbar, 3-Lug ohne passenden Dämpfer nicht', $o['parts']['hub'] ?? array(), array( 411 ) );
check( 'AR15 5.56: Dämpfer über HUB und direkt', $o['parts']['schalldaempfer'] ?? array(), array( 421, 423 ) );
$GLOBALS['ak_test_roles'] = array( 'zubehoer' => array( 411, 412 ) );
$memo = new ReflectionProperty( 'AK_Data', 'role_memo' );
$memo->setAccessible( true );
$memo->setValue( null, array() );
$o = AK_Data::compute_options_for_weapon( 402 );
check( 'Kein Dämpfer im Sortiment: kein HUB-Schritt', isset( $o['parts']['hub'] ), false );
$GLOBALS['ak_test_roles'] = array();

// --- 4. Blast Regulator (1.0.13): QD auf Aufsatz-Ausgang, Direct aufs Gewinde, Kettenende -------------------
$mz( 431, 'SureFire WARCOMP 556 1/2x28', 'muendungsaufsatz', array( 'schnittstelle' => '1/2x28', 'ausgang' => 'surefire-socom' ), array( 'pa_kaliber' => '5.56x45 mm NATO' ) );
$mz( 432, 'SureFire Warden QD', 'blastregulator', array( 'schnittstelle' => 'surefire-socom, surefire-socom-762', 'ausgang' => 'keine', 'kaliber' => '5.56x45mm - 7.62x51mm' ) );
$mz( 433, 'SureFire Warden Direct 1/2x28', 'blastregulator', array( 'schnittstelle' => '1/2x28', 'ausgang' => 'keine', 'kaliber' => '5.56x45mm - 7.62x51mm' ) );
$GLOBALS['ak_test_roles'] = array( 'zubehoer' => array( 411, 421, 423, 431, 432, 433 ) );
$memo->setValue( null, array() );
$o = AK_Data::compute_options_for_weapon( 402 );
check( 'AR15: beide Warden wählbar (QD über Aufsatz, Direct aufs Gewinde)', $o['parts']['blastregulator'] ?? array(), array( 432, 433 ) );
check( 'AR15: Aufsatz bleibt', $o['parts']['muendungsaufsatz'] ?? array(), array( 431 ) );
check( 'AR15: HUB/Dämpfer unverändert', array( $o['parts']['hub'] ?? array(), $o['parts']['schalldaempfer'] ?? array() ), array( array( 411 ), array( 421, 423 ) ) );
$o = AK_Data::compute_options_for_weapon( 401 );
check( 'PCC 9 mm: kein Warden (Kaliberbereich 5.56-7.62)', isset( $o['parts']['blastregulator'] ), false );
check( 'Kette Aufsatz + Warden QD gültig', AK_Data::muzzle_chain_valid( 402, array( 'muendungsaufsatz' => 431, 'blastregulator' => 432 ) ), true );
check( 'Warden QD ohne Aufsatz aufs Gewinde ungültig', AK_Data::muzzle_chain_valid( 402, array( 'blastregulator' => 432 ) ), false );
check( 'Warden Direct aufs Gewinde gültig', AK_Data::muzzle_chain_valid( 402, array( 'blastregulator' => 433 ) ), true );
check( 'Warden Direct + Dämpfer ungültig (Kettenende)', AK_Data::muzzle_chain_valid( 402, array( 'blastregulator' => 433, 'schalldaempfer' => 423 ) ), false );
check( 'Aufsatz + Warden QD + HUB ungültig', AK_Data::muzzle_chain_valid( 402, array( 'muendungsaufsatz' => 431, 'blastregulator' => 432, 'hub' => 411 ) ), false );
$GLOBALS['ak_test_roles'] = array();

// --- 5. Freigegebene Kaliber (1.0.13, _ak_kaliber_frei) -------------------------------------------------
product( 501, 'Sig Cross .308', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '.308 Win' ), $long_cat );
product( 502, 'AR15 .300 BLK', array( 'role' => 'waffe', 'plattform' => 'ar15' ), array( 'pa_kaliber' => '.300 AAC Blackout' ), $long_cat );
product( 503, 'AR15 7.62x35', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '7.62x35mm' ), $long_cat );
product( 504, 'Waffe ohne Kaliber', array( 'role' => 'waffe' ), array(), $long_cat );
$sd( 511, 'Acheron ACS E1 .300 BLK', array( 'kaliber_frei' => '.300 AAC Blackout, 7.62x35 mm' ), array( 'pa_kaliber' => '.30' ) );
$sd( 512, 'KK-Freigabe (Klasse)', array( 'kaliber_frei' => 'kk' ), array( 'pa_kaliber' => '.30' ) );
$sd( 513, 'Dämpfer .30 ohne Freigabe-Feld', array(), array( 'pa_kaliber' => '.30' ) );
check( 'Kaliber-Schlüssel', AK_Data::caliber_key( ' 7,62×35 mm ' ), '7.62x35' );
check( '.300-BLK-Dämpfer nicht an .308 (gleiche Bohrung)', AK_Data::caliber_ok( 501, 511 ), false );
check( '.300-BLK-Dämpfer an .300 AAC Blackout', AK_Data::caliber_ok( 502, 511 ), true );
check( '.300-BLK-Dämpfer an 7.62x35mm (Schreibweise)', AK_Data::caliber_ok( 503, 511 ), true );
check( 'Freigabe gesetzt, Waffe ohne Kaliber: passt nicht', AK_Data::caliber_ok( 504, 511 ), false );
check( 'Freigabe Klasse kk an 10/22', AK_Data::caliber_ok( 5, 512 ), true );
check( 'Freigabe Klasse kk nicht an .308', AK_Data::caliber_ok( 501, 512 ), false );
check( 'Ohne Feld: Bohrungsregel wie bisher (.30 an .308)', AK_Data::caliber_ok( 501, 513 ), true );

// --- 6. Tiefe manuell (1.0.13, _ak_tiefe) --------------------------------------------------------------
product( 601, 'Optik Schrägbild', array( 'role' => 'optik', 'anchor' => '0,0', 'bottom' => '0,90', 'p1' => '0,0', 'p2' => '100,0', 'ref_mm' => '100' ) );
product( 602, 'Optik Schrägbild mit Tiefe manuell', array( 'role' => 'optik', 'anchor' => '0,0', 'bottom' => '0,90', 'p1' => '0,0', 'p2' => '100,0', 'ref_mm' => '100', 'tiefe' => '29,5' ) );
product( 603, 'Montage 39 mm', array( 'role' => 'montage', 'achshoehe' => '39' ) );
check( 'Tiefe aus Bild', AK_Data::optic_depth( 601 ), 90.0 );
check( 'Tiefe manuell ersetzt Bildpunkt', AK_Data::optic_depth( 602 ), 29.5 );
check( 'Montage 39 mm: ohne Tiefe manuell zu tief', AK_Data::height_ok( 1, 603, 601 ), false );
check( 'Montage 39 mm: mit Tiefe manuell passt', AK_Data::height_ok( 1, 603, 602 ), true );

// --- 7. Gewinde und ZF-Schienen (1.0.14) --------------------------------------------------------------
$norm = array(
	'M13.5 x 1 mm'  => array( 'm13.5x1' ),
	'M13.5x1 LH'    => array( 'm13.5x1-lh' ),
	'M13.5x1LH'     => array( 'm13.5x1-lh' ),
	'M13.5x1 RH'    => array( 'm13.5x1-rh' ),
	'M13.5x1 rechts' => array( 'm13.5x1-rh' ),
	'M16x1 LH'      => array( 'm16x1-lh' ),
	'M16x1LH'       => array( 'm16x1-lh' ),
	'M16 x 1 links' => array( 'm16x1-lh' ),
	'M14x1 left'    => array( 'm14x1-lh' ),
	'M15x1 RH'      => array( 'm15x1' ),
	'.578x28'       => array( '.578x28' ),
	'.578-28 UNEF'  => array( '.578x28' ),
	'0.578x28'      => array( '.578x28' ),
	'1/2-28 RH'     => array( '1/2x28' ),
	'5/8-24 LH'     => array( '5/8x24-lh' ),
	'1/2-28"'       => array( '1/2x28' ),
	'Zeiss-Schiene' => array( 'zeiss-schiene' ),
	'ZM/VM'         => array( 'zeiss-schiene' ),
	'Swarovski SR'  => array( 'swarovski-schiene' ),
	'SR-Schiene'    => array( 'swarovski-schiene' ),
);
foreach ( $norm as $raw => $exp ) {
	check( 'Schreibweise «' . $raw . '»', AK_Data::split( $raw ), $exp );
}
check( 'Art .578x28 = gewinde', AK_Data::interface_kind( '.578x28' ), 'gewinde' );
check( 'Art m16x1-lh = gewinde', AK_Data::interface_kind( 'm16x1-lh' ), 'gewinde' );
check( 'Art zeiss-schiene = optik', AK_Data::interface_kind( 'zeiss-schiene' ), 'optik' );
product( 701, 'SIG MPX 9 mm (Drehrichtung offen)', array( 'role' => 'waffe', 'slot_muendung_anchor' => '1,1' ), array( 'pa_kaliber' => '9 mm Luger', 'pa_muendungsgewinde' => 'M13.5 x 1 mm' ), $long_cat );
product( 702, 'SIG MPX 9 mm LH', array( 'role' => 'waffe', 'slot_muendung_anchor' => '1,1', 'slot_muendung_if' => 'M13.5x1 LH' ), array( 'pa_kaliber' => '9 mm Luger' ), $long_cat );
product( 703, 'KRISS Vector .45 Gen2', array( 'role' => 'waffe', 'slot_muendung_anchor' => '1,1' ), array( 'pa_kaliber' => '.45 ACP', 'pa_muendungsgewinde' => 'M16x1 LH' ), $long_cat );
product( 704, 'KRISS Vector .45 Gen3', array( 'role' => 'waffe', 'slot_muendung_anchor' => '1,1' ), array( 'pa_kaliber' => '.45 ACP', 'pa_muendungsgewinde' => '.578x28' ), $long_cat );
$mz( 711, 'Dämpfer 9 mm M13.5x1 (offen)', 'schalldaempfer', array( 'waffenart' => 'pistole' ), array( 'pa_kaliber' => '9x19 mm', 'pa_muendungsgewinde' => 'M13.5x1' ) );
$mz( 712, 'Dämpfer 9 mm M13.5x1 LH', 'schalldaempfer', array( 'waffenart' => 'pistole' ), array( 'pa_kaliber' => '9x19 mm', 'pa_muendungsgewinde' => 'M13.5x1 LH' ) );
$mz( 713, 'Dämpfer .45 M16x1 LH', 'schalldaempfer', array( 'waffenart' => 'pistole' ), array( 'pa_kaliber' => '.45 ACP', 'pa_muendungsgewinde' => 'M16x1 LH' ) );
$mz( 714, 'Dämpfer .45 .578x28', 'schalldaempfer', array( 'waffenart' => 'pistole' ), array( 'pa_kaliber' => '.45 ACP', 'pa_muendungsgewinde' => '.578-28' ) );
check( 'MPX offen: kein Gewinde für den Abgleich', AK_Data::weapon_slot( 701, 'muendung' )['interfaces'], array() );
check( 'MPX offen + Dämpfer offen: passt nicht', AK_Data::muzzle_chain_valid( 701, array( 'schalldaempfer' => 711 ) ), false );
check( 'MPX offen + Dämpfer LH: passt nicht', AK_Data::muzzle_chain_valid( 701, array( 'schalldaempfer' => 712 ) ), false );
check( 'MPX LH + Dämpfer LH: passt', AK_Data::muzzle_chain_valid( 702, array( 'schalldaempfer' => 712 ) ), true );
check( 'Vector Gen2 Kaliberklasse', AK_Data::caliber_classes( 703 ), array( 'pistole' ) );
check( 'Vector Gen2 + Dämpfer M16x1 LH', AK_Data::muzzle_chain_valid( 703, array( 'schalldaempfer' => 713 ) ) && AK_Data::suppressor_ok( 703, 713 ), true );
check( 'Vector Gen2 + Dämpfer .578x28: nein', AK_Data::muzzle_chain_valid( 703, array( 'schalldaempfer' => 714 ) ), false );
check( 'Vector Gen3 + Dämpfer .578x28', AK_Data::muzzle_chain_valid( 704, array( 'schalldaempfer' => 714 ) ) && AK_Data::suppressor_ok( 704, 714 ), true );
check( 'Vector Gen3 + 9-mm-Dämpfer: Bohrung zu klein', AK_Data::caliber_ok( 704, 712 ), false );
product( 721, 'Steiner ZF mit Zeiss-Schiene', array( 'role' => 'optik', 'direkt' => 'yes', 'schnittstelle' => 'Zeiss-Schiene' ) );
product( 722, 'Rotpunkt', array( 'role' => 'optik', 'direkt' => 'yes', 'schnittstelle' => 'picatinny' ) );
check( 'ZF mit Schiene ist Schienen-ZF', AK_Data::is_rail_scope( 721 ), true );
check( 'ZF mit Schiene nimmt keinen Magnifier', AK_Data::takes_magnifier( 721 ), false );
check( 'Rotpunkt nimmt Magnifier', AK_Data::takes_magnifier( 722 ), true );

// Platzhalter und Kurzname.
product( 301, 'Vortex Razor HD Gen III 6-36x56 FFP', array( 'role' => 'optik', 'warn' => 'hintergrund winkel' ) );
product( 302, 'Aimpoint Micro T-2', array( 'role' => 'optik', 'warn' => 'klein' ) );
check( 'Platzhalter bei «winkel»', AK_Data::shows_placeholder( 301 ), true );
check( 'kein Platzhalter ohne «winkel»', AK_Data::shows_placeholder( 302 ), false );
check( 'Kurzname', AK_Data::short_name( 'Vortex Razor HD Gen III 6-36x56 FFP' ), 'Vortex Razor HD Gen' );

echo "\n{$count} Prüfungen, {$fails} Fehler\n";
exit( $fails ? 1 : 0 );
