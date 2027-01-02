<?php
/**
 * CLI-Tests für die Erwerbs-Zusammenfassung des Armatum Konfigurators (AK_Erwerb, ab 1.0.9).
 * Aufruf: php wordpress/tests/ak-erwerb-test.php   (ohne WordPress, mit kleinen Platzhalter-Funktionen)
 *
 * Fälle nach Julia (recht/julia-entscheide-2026-11-27.md) und Walters Rechtscheck (Hero-Kombinationen).
 */

define( 'ABSPATH', __DIR__ . '/' );

// --- Minimaler Ersatz für WordPress/WooCommerce ---------------------------------------------
$GLOBALS['ak_test_products'] = array();

function wp_specialchars_decode( $s ) { return html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function is_wp_error( $x ) { return false; }
function absint( $x ) { return abs( (int) $x ); }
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
function get_the_terms( $id, $tax ) {
	$out = array();
	foreach ( $GLOBALS['ak_test_products'][ $id ]['erwerb'] ?? array() as $tid ) {
		$out[] = (object) array( 'term_id' => $tid, 'name' => AK_TEST_TERMS[ $tid ] );
	}
	return $out ? $out : false;
}
class AK_Test_Product {
	public $id;
	public function __construct( $id ) { $this->id = $id; }
	public function get_name() { return $GLOBALS['ak_test_products'][ $this->id ]['name']; }
	public function get_attribute( $a ) { return $GLOBALS['ak_test_products'][ $this->id ]['attr'][ $a ] ?? ''; }
}
function wc_get_product( $id ) { return isset( $GLOBALS['ak_test_products'][ $id ] ) ? new AK_Test_Product( $id ) : false; }

// Terms des Attributs 12 wie im Shop (27.11.2026).
const AK_TEST_TERMS = array(
	272   => 'gültige Ausweiskopie (Pass/ID)',
	11242 => 'schriftlicher Vertrag, ab 18 Jahren',
	271   => 'Auszug aus dem zentralen Strafregister (nicht älter als 3 Monate)',
	617   => 'WES (Waffenerwerbschein)', // so heisst der Begriff im Shop (ohne Fugen-s); AK_Erwerb::schreibweise() korrigiert ihn
	649   => 'Kleine Ausn.-Bewilligung Sportschütze',
	10794 => 'Ausnahmebewilligung klein (Sammler)',
	658   => 'kantonale Ausnahmebewilligung',
);

require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-erwerb.php';

function product( $id, $name, $meta = array(), $attr = array(), $cats = array(), $erwerb = array() ) {
	$terms = array( 'product_cat' => $cats );
	$GLOBALS['ak_test_products'][ $id ] = compact( 'name', 'meta', 'attr', 'terms', 'erwerb' );
}

$fails = 0;
$count = 0;
function check( $label, $got, $want ) {
	global $fails, $count;
	$count++;
	if ( $got !== $want ) {
		$fails++;
		echo "FEHLER  $label: erhalten " . var_export( $got, true ) . ', erwartet ' . var_export( $want, true ) . "\n";
	} else {
		echo "ok      $label\n";
	}
}
function has( $list, $needle ) {
	foreach ( (array) $list as $s ) {
		if ( false !== strpos( is_array( $s ) ? $s['text'] . ' ' . $s['grund'] : $s, $needle ) ) {
			return true;
		}
	}
	return false;
}
function run( $w, $parts ) {
	return AK_Erwerb::for_selection( $w, $parts );
}

// --- Waffen ------------------------------------------------------------------------------------
$semi = array( 'Halbautomaten', 'Sturmgewehre' ); // «Halbautomaten» = Funktionsweise aus der Kategorie; ab Julia 01.01.2027 dazu die echte Kategorie «Sturmgewehre» für die Waffenart
$pist = array( 'Pistolen' );
product( 1, 'SIG516 G3 Bronze 5.56 16"', array( 'role' => 'waffe', 'plattform' => 'ar15', 'laenge_ohne_schaft' => '760' ), array( 'pa_kaliber' => '5.56x45 mm NATO', 'pa_magazinkapazitaet' => '30 Schuss' ), $semi, array( 649, 272 ) );
product( 2, 'Glock 17 Gen5 MOS', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '17 Schuss' ), $pist, array( 617, 272 ) );
product( 3, 'WBP Mini Jack 5.56', array( 'role' => 'waffe', 'plattform' => 'ak', 'laenge_ohne_schaft' => '520' ), array( 'pa_kaliber' => '5.56x45 mm NATO', 'pa_magazinkapazitaet' => '30 Schuss' ), $semi, array( 649, 10794, 272 ) );
product( 4, 'AXSR .338 LM', array( 'role' => 'waffe', 'plattform' => 'repetierer' ), array( 'pa_kaliber' => '.338 Lapua Magnum', 'pa_magazinkapazitaet' => '10 Schuss' ), array( 'Repetierer' ), array( 11242, 271, 272 ) );
product( 5, 'AR15 ohne Längenangabe', array( 'role' => 'waffe', 'plattform' => 'ar15' ), array( 'pa_kaliber' => '.223 Rem', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
product( 6, 'Ruger 10/22 Takedown', array( 'role' => 'waffe', 'laenge_ohne_schaft' => '480' ), array( 'pa_kaliber' => '.22 LR', 'pa_magazinkapazitaet' => '25 Schuss' ), $semi, array( 617, 272 ) );
product( 7, 'SIG P211 GTO', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '21/23 Schuss' ), $pist, array( 649, 272 ) );
product( 8, 'Waffe ohne Attribut', array( 'role' => 'waffe', 'plattform' => 'ar15' ), array( 'pa_kaliber' => '.223 Rem' ), $semi, array() );
// Geschätzte Länge aus Bildpunkten: Gesamtlänge 900 mm (p1-p2 = 900 px, 1 mm/px), Schaftaufnahme 250 mm vor dem Schaftende.
product( 9, 'AR15 Länge geschätzt', array( 'role' => 'waffe', 'plattform' => 'ar15', 'p1' => '1000,100', 'p2' => '100,100', 'ref_mm' => '900', 'slot_schaft_anchor' => '350,100' ), array( 'pa_kaliber' => '.223 Rem', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
product( 10, 'AR Pistol 7.5"', array( 'role' => 'waffe', 'waffenart' => 'pistole', 'laenge_ohne_schaft' => '480' ), array( 'pa_kaliber' => '5.56x45 mm NATO', 'pa_magazinkapazitaet' => '30 Schuss' ), $pist, array( 649, 272 ) );

// --- Teile -------------------------------------------------------------------------------------
$z = function ( $id, $name, $gruppe, $meta = array(), $erwerb = array(), $attr = array() ) {
	product( $id, $name, array_merge( array( 'role' => 'zubehoer', 'gruppe' => $gruppe ), $meta ), $attr, array(), $erwerb );
};
$z( 101, 'B&T Rotex Schalldämpfer', 'schalldaempfer', array(), array( 658, 272 ) );
$z( 102, 'Schalldämpfer ohne Attribut', 'schalldaempfer' );
$z( 103, 'B&T HUB 1/2x28', 'hub' );
$z( 104, 'SureFire X400U-A-GN', 'lampe', array(), array( 658, 272 ) );
$z( 105, 'Streamlight TLR-8 X (ohne Attribut)', 'lampe' );
$z( 106, 'Streamlight TLR-1 HL', 'lampe' );
$z( 107, 'Magpul Zhukov-S Klappschaft', 'schaft', array( 'laenge_eingeklappt' => '40' ) );
$z( 108, 'Magpul MOE SL-K Carbine Stock', 'schaft', array( 'laenge_eingeklappt' => '180' ) );
$z( 109, 'Magpul MOE SL-K ohne Länge', 'schaft' );
$z( 110, 'Magpul PRS Gen3 Rifle Stock', 'schaft' );
$z( 111, 'Schulterstütze unbekannt', 'schaft' );
$z( 112, 'SB Tactical Pistol Brace', 'schaft', array( 'schaft_art' => 'fest' ) );
$z( 113, 'Buffer Tube Abdeckung', 'schaft', array( 'schaft_art' => 'ohne' ) );
$z( 114, 'Magazinboden +5', 'muendungsaufsatz', array( 'magazin_plus' => '5' ) ); // Gruppe egal, Feld zählt
$z( 115, 'Klappadapter AR15 (eingeklappt nicht schussfähig)', 'schaft', array( 'schaft_art' => 'klapp', 'laenge_eingeklappt' => '30', 'eingeklappt_funktion' => 'nein' ) );
$z( 116, 'Wechsellauf mit WES', 'griff', array(), array( 617, 272 ) );
$z( 117, 'Zweibein Harris', 'zweibein' );
product( 201, 'Pulsar Thermion Wärmebild-Zielfernrohr', array( 'role' => 'optik' ) );
product( 202, 'Holosun 510C', array( 'role' => 'optik' ) );

// 1. Einzelteil: nur Bedingung der Waffe.
$r = run( 2, array( 202 ) );
check( 'Glock + Rotpunkt: Stufe WES', $r['stufe'], AK_Erwerb::WES );
check( 'Glock + Rotpunkt: Satz', $r['satz'], 'Für diese Zusammenstellung brauchst du mindestens: WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID).' );
check( 'Glock + Rotpunkt: keine Abklärung', $r['abklaerung'], array() );

// 2. Schalldämpfer = kantonale AB, auch ohne Attribut; HUB frei. Hero 1 (Walter): SIG516 + HUB + Dämpfer.
$r = run( 1, array( 103, 101 ) );
check( 'SIG516 + Dämpfer: Stufe kantonal', $r['stufe'], AK_Erwerb::KANTON );
check( 'SIG516 + Dämpfer: Satz nennt beide Bewilligungen', $r['satz'], 'Für diese Zusammenstellung brauchst du mindestens: kantonale Ausnahmebewilligung (Schalldämpfer) + Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler (Waffe) + gültige Ausweiskopie (Pass/ID).' );
check( 'SIG516 + Dämpfer: HUB keine Zeile', count( $r['zeilen'] ), 2 );
$r = run( 2, array( 102 ) );
check( 'Dämpfer ohne Attribut: kantonal', $r['stufe'], AK_Erwerb::KANTON );
check( 'Dämpfer ohne Attribut: Grund', has( $r['zeilen'], 'Art. 5 Abs. 2 Bst. d WG' ), true );

// 3. Laser = kantonale AB (Attribut gesetzt oder am Namen erkannt), Lampe ohne Laser frei.
check( 'X400 mit Attribut', run( 2, array( 104 ) )['stufe'], AK_Erwerb::KANTON );
check( 'TLR-8 X ohne Attribut', run( 2, array( 105 ) )['stufe'], AK_Erwerb::KANTON );
check( 'TLR-1 ohne Laser', run( 2, array( 106 ) )['stufe'], AK_Erwerb::WES );
$r = run( 1, array( 101, 104 ) );
check( 'Dämpfer + Laser: eine Angabe, beide Teile genannt', strpos( $r['satz'], 'kantonale Ausnahmebewilligung (Schalldämpfer, Laser)' ) !== false, true );
check( 'Wärmebild-Optik = kantonal', run( 1, array( 201 ) )['stufe'], AK_Erwerb::KANTON );

// 4. Klapp-/Teleskopschaft an Halbautomat.
$r = run( 3, array( 107 ) );
check( 'Mini Jack + Klappschaft (56 cm): kantonal', $r['stufe'], AK_Erwerb::KANTON );
check( 'Mini Jack + Klappschaft: keine Sportschützen-Ausnahme', has( $r['zeilen'], 'Sportschützen gilt dafür nicht' ), true );
check( 'Mini Jack + Klappschaft: Satz', $r['satz'], 'Für diese Zusammenstellung brauchst du mindestens: kantonale Ausnahmebewilligung + gültige Ausweiskopie (Pass/ID).' );
$r = run( 1, array( 108 ) );
check( 'SIG516 + Teleskop (94 cm): bleibt Sportschütze', $r['stufe'], AK_Erwerb::AB );
check( 'SIG516 + Teleskop: keine Abklärung', $r['abklaerung'], array() );
// Ab 1.0.13: Waffe ohne Schaft belegt ≥ 60 cm (SIG516 760 mm) → eingeklappt sicher ≥ 60 cm, keine Abklärung (Julia C, 28.11.).
$r = run( 1, array( 109 ) );
check( 'SIG516 760 mm + Schaftlänge fehlt: keine Abklärung (1.0.13)', $r['abklaerung'], array() );
check( 'SIG516 760 mm + Schaftlänge fehlt: Stufe unverändert', $r['stufe'], AK_Erwerb::AB );
$r = run( 1, array( 107 ) );
check( 'SIG516 760 mm + Zhukov: keine Abklärung, bleibt AB', array( $r['abklaerung'], $r['stufe'] ), array( array(), AK_Erwerb::AB ) );
product( 17, 'AR15 genau 600 mm ohne Schaft', array( 'role' => 'waffe', 'plattform' => 'ar15', 'laenge_ohne_schaft' => '600' ), array( 'pa_kaliber' => '.223 Rem', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
check( 'Genau 600 mm + Schaftlänge fehlt: keine Abklärung', run( 17, array( 109 ) )['abklaerung'], array() );
product( 18, 'AR15 599 mm ohne Schaft', array( 'role' => 'waffe', 'plattform' => 'ar15', 'laenge_ohne_schaft' => '599' ), array( 'pa_kaliber' => '.223 Rem', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
$r = run( 18, array( 109 ) );
// 1.0.28 (Julia 30.12., Nachauftrag 3): Länge oder Bauart nicht belegt = Bst. d (kantonal) statt Abklärung.
check( '599 mm + Schaftlänge fehlt: keine Abklärung mehr (1.0.28)', has( $r['abklaerung'], 'keine belegte Länge' ), false );
check( '599 mm + Schaftlänge fehlt: kantonal (1.0.28)', $r['stufe'], AK_Erwerb::KANTON );
check( 'Mini Jack 520 mm + Schaftlänge fehlt: kantonal, keine Abklärung (1.0.28)', array( run( 3, array( 109 ) )['stufe'], has( run( 3, array( 109 ) )['abklaerung'], 'keine belegte Länge' ) ), array( AK_Erwerb::KANTON, false ) );
$r = run( 5, array( 108 ) );
check( 'Waffenlänge fehlt: kantonal, keine Abklärung (1.0.28)', array( $r['stufe'], has( $r['abklaerung'], 'ohne Schulterstütze ist nicht erfasst' ) ), array( AK_Erwerb::KANTON, false ) );
check( 'Fester Schaft: keine Längenregel', run( 3, array( 110 ) )['abklaerung'], array() );
check( 'Bauart unbekannt, Waffenlänge fehlt: kantonal, keine Abklärung (1.0.28)', array( run( 5, array( 111 ) )['stufe'], has( run( 5, array( 111 ) )['abklaerung'], 'Bauart' ) ), array( AK_Erwerb::KANTON, false ) );
check( 'Bauart unbekannt, Mini Jack 520 mm: kantonal, keine Abklärung (1.0.28)', array( run( 3, array( 111 ) )['stufe'], has( run( 3, array( 111 ) )['abklaerung'], 'Bauart' ) ), array( AK_Erwerb::KANTON, false ) );
// Ab 1.0.13 (Julia/Karl 28.11.): Waffe ohne Schaft belegt ≥ 60 cm → auch bei unbekannter Bauart keine Abklärung.
check( 'Bauart unbekannt, SIG516 760 mm: keine Abklärung (1.0.13)', run( 1, array( 111 ) )['abklaerung'], array() );
check( 'Bauart unbekannt, SIG516 760 mm: Stufe unverändert', run( 1, array( 111 ) )['stufe'], AK_Erwerb::AB );
check( 'Bauart unbekannt, genau 600 mm: keine Abklärung', run( 17, array( 111 ) )['abklaerung'], array() );
check( 'Bauart unbekannt, 599 mm: kantonal (1.0.28)', array( run( 18, array( 111 ) )['stufe'], has( run( 18, array( 111 ) )['abklaerung'], 'Bauart' ) ), array( AK_Erwerb::KANTON, false ) );
check( 'Bauart unbekannt, geschätzt 650 mm: kantonal (1.0.28)', array( run( 9, array( 111 ) )['stufe'], has( run( 9, array( 111 ) )['abklaerung'], 'Bauart' ) ), array( AK_Erwerb::KANTON, false ) );
check( 'Eingeklappt nicht schussfähig: keine Erhöhung', run( 3, array( 115 ) )['stufe'], AK_Erwerb::AB );
// 1.0.28 (Julia 30.12.): «nein» befreit auch ohne Längen; leeres Feld = schussfähig = Bst. d.
$z( 119, 'Klappadapter ohne Länge, nicht schussfähig', 'schaft', array( 'schaft_art' => 'klapp', 'eingeklappt_funktion' => 'nein' ) );
check( 'Nicht schussfähig ausdrücklich, Länge fehlt: keine Erhöhung (1.0.28)', array( run( 5, array( 119 ) )['stufe'], run( 5, array( 119 ) )['abklaerung'] ), array( AK_Erwerb::WES, array() ) );
$z( 120, 'Klappadapter ohne Länge, Feld leer', 'schaft', array( 'schaft_art' => 'klapp' ) );
check( 'Feld eingeklappt schussfähig leer: Bst. d (1.0.28)', run( 5, array( 120 ) )['stufe'], AK_Erwerb::KANTON );
check( 'Brace klapp an Pistole ohne Längen, Waffe gekauft: kantonal (1.0.28)', run( 2, array( 107 ) )['stufe'], AK_Erwerb::KANTON );
// Schätzung aus Bild (Karl 27.11.: nie stillschweigend erlauben): 650 + 180 = 83 cm → trotzdem Abklärung; nur klar unter 60 cm entscheidet.
check( 'Länge geschätzt', AK_Erwerb::length_without_stock( 9 ), array( 650.0, true ) );
// 1.0.28 (Julia 30.12.): geschätzte Länge ist nicht «erfasst», also Bst. d, auch wenn die Schätzung 83 cm ergibt.
check( 'Geschätzt 83 cm: keine Abklärung mehr (1.0.28)', has( run( 9, array( 108 ) )['abklaerung'], 'nur geschätzt' ), false );
check( 'Geschätzt 83 cm: kantonal (1.0.28)', run( 9, array( 108 ) )['stufe'], AK_Erwerb::KANTON );
// Geschätzte Länge zählt nicht als Beleg: 650 mm geschätzt + Schaft ohne Länge → Abklärung bleibt (1.0.13).
check( 'Geschätzt 650 mm + Schaftlänge fehlt: kantonal (1.0.28)', array( run( 9, array( 109 ) )['stufe'], has( run( 9, array( 109 ) )['abklaerung'], 'keine belegte Länge' ) ), array( AK_Erwerb::KANTON, false ) );
product( 12, 'Kurze AR geschätzt', array( 'role' => 'waffe', 'plattform' => 'ar15', 'p1' => '500,100', 'p2' => '100,100', 'ref_mm' => '400', 'slot_schaft_anchor' => '150,100' ), array( 'pa_kaliber' => '.223 Rem', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
check( 'Geschätzt 39 cm (klar unter 50): kantonal', run( 12, array( 107 ) )['stufe'], AK_Erwerb::KANTON );
// Randfeuer-Halbautomat mit Klappschaft: Längenregel gilt auch (Art. 5 Abs. 1 Bst. d WG kennt keine Kaliberausnahme).
check( '10/22 + Klappschaft (52 cm): kantonal', run( 6, array( 107 ) )['stufe'], AK_Erwerb::KANTON );

// Originalschaft: Waffenfeld laenge_eingeklappt (Gesamtlänge eingeklappt laut Waffenhersteller).
product( 13, 'Jack KRUK (Klappschaft eingeklappt 590 mm)', array( 'role' => 'waffe', 'plattform' => 'ak', 'laenge_eingeklappt' => '590' ), array( 'pa_kaliber' => '5.56x45 mm NATO', 'pa_magazinkapazitaet' => '30 Schuss' ), $semi, array( 649, 272 ) );
product( 14, 'Geissele 08-522S (eingeschoben 737 mm)', array( 'role' => 'waffe', 'plattform' => 'ar15', 'laenge_eingeklappt' => '737', 'laenge_ohne_schaft' => '640' ), array( 'pa_kaliber' => '5.56x45 mm NATO' ), $semi, array( 617, 272 ) );
check( 'Originalschaft 59 cm: kantonal', run( 13, array( 202 ) )['stufe'], AK_Erwerb::KANTON );
check( 'Originalschaft 74 cm: unverändert', run( 14, array( 202 ) )['stufe'], AK_Erwerb::WES );
$z( 118, 'Strike FSA Dual Folder', 'schaft', array( 'schaft_art' => 'klapp', 'laenge_eingeklappt' => '26' ) );
check( 'Fremdschaft +26 mm an 640 mm: 67 cm, keine Abklärung', run( 14, array( 118 ) )['abklaerung'], array() );
check( 'Fremdschaft +26 mm an 520 mm: kantonal', run( 3, array( 118 ) )['stufe'], AK_Erwerb::KANTON );
check( 'Fremdschaft ohne Wert an Waffe mit Originallänge: kantonal (1.0.28)', array( run( 13, array( 109 ) )['stufe'], has( run( 13, array( 109 ) )['abklaerung'], 'keine belegte Länge' ) ), array( AK_Erwerb::KANTON, false ) );

// 5. Repetierer mit Klapp-/Teleskopschaft oder Brace = WES (Julia C5), auch Originalschaft (Waffenfeld schaft_art).
$r = run( 4, array( 108 ) );
check( 'AXSR + Teleskop: WES', $r['stufe'], AK_Erwerb::WES );
check( 'AXSR + Teleskop: keine Abklärung', $r['abklaerung'], array() );
check( 'AXSR + Teleskop: Satz', $r['satz'], 'Für diese Zusammenstellung brauchst du mindestens: WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID).' );
check( 'AXSR + Brace (fest): WES', run( 4, array( 112 ) )['stufe'], AK_Erwerb::WES );
check( 'AXSR + PRS fest: bleibt Strafregister', run( 4, array( 110 ) )['stufe'], AK_Erwerb::STRAF );
check( 'AXSR + Schaft unbekannt: Abklärung', has( run( 4, array( 111 ) )['abklaerung'], 'Bauart' ), true );
// 1.0.20 (Julia 14.12.): Fall Vertrag/Strafregister = genau ein Satz, alle drei Dokumente zusammen.
check( 'AXSR ohne Schaft: Satz Vertrag/Strafregister', run( 4, array( 117 ) )['satz'], 'Für diese Zusammenstellung brauchst du einen schriftlichen Vertrag, einen Strafregisterauszug (höchstens 3 Monate alt) und eine Ausweiskopie, ab 18 Jahren.' );
product( 15, 'Accuracy AXSR (Originalschaft klappbar)', array( 'role' => 'waffe', 'plattform' => 'repetierer', 'schaft_art' => 'klapp' ), array( 'pa_kaliber' => '.338 Lapua Magnum' ), array( 'Repetierer' ), array( 11242, 271, 272 ) );
check( 'AXSR Originalklappschaft: WES', run( 15, array( 117 ) )['stufe'], AK_Erwerb::WES );
check( 'AXSR Originalklappschaft + fester Fremdschaft: Strafregister', run( 15, array( 110 ) )['stufe'], AK_Erwerb::STRAF );
product( 16, 'Halbautomat mit Originalklappschaft ohne Länge', array( 'role' => 'waffe', 'plattform' => 'ak', 'schaft_art' => 'klapp' ), array( 'pa_kaliber' => '7.62x39 mm', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
check( 'Halbautomat Originalklappschaft ohne Länge: kantonal (1.0.28)', array( run( 16, array( 202 ) )['stufe'], has( run( 16, array( 202 ) )['abklaerung'], 'Originalschaft ist nicht erfasst' ) ), array( AK_Erwerb::KANTON, false ) );
product( 19, 'Halbautomat Originalklappschaft, ohne Schaft 640 mm', array( 'role' => 'waffe', 'plattform' => 'ak', 'schaft_art' => 'klapp', 'laenge_ohne_schaft' => '640' ), array( 'pa_kaliber' => '7.62x39 mm', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
check( 'Originalklappschaft ohne eingeklappte Länge, Waffe 640 mm: keine Abklärung (1.0.13)', run( 19, array( 202 ) )['abklaerung'], array() );

// Karl 28.11.: PCC/MP mit Schaft als Langwaffe erfasst (Pistolenkaliber) = Handfeuerwaffe, Magazingrenze 10.
product( 20, 'B&T APC9 PRO (Langwaffe, 9 mm)', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'funktion' => 'halbautomat', 'laenge_eingeklappt' => '400' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '30 Schuss' ), $semi, array( 658, 272 ) );
product( 21, 'PCC 9 mm Langwaffe, 15er', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'funktion' => 'halbautomat', 'laenge_ohne_schaft' => '700' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '15 Schuss' ), $semi, array( 617, 272 ) );
product( 22, 'PCC 9 mm Langwaffe, 10er', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'funktion' => 'halbautomat', 'laenge_ohne_schaft' => '700' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 617, 272 ) );
check( 'PCC Langwaffe 9 mm: Waffenart langwaffe', AK_Data::weapon_type( 21 ), 'langwaffe' );
$r = run( 21, array( 202 ) );
check( 'PCC Langwaffe 9 mm, 15er: AB (Grenze 10, nicht 20)', $r['stufe'], AK_Erwerb::AB );
check( 'PCC Langwaffe 9 mm, 15er: Grund nennt 10 Schuss', has( $r['zeilen'], 'mehr als 10 Schuss' ), true );
check( 'PCC Langwaffe 9 mm, 10er: bleibt WES', run( 22, array( 202 ) )['stufe'], AK_Erwerb::WES );
check( 'APC9 eingeklappt 40 cm: kantonal', run( 20, array( 202 ) )['stufe'], AK_Erwerb::KANTON );

// 6. Brace/Schaft an Faustfeuerwaffe = Handfeuerwaffe; Magazin > 10 = AB.
$r = run( 2, array( 112 ) );
check( 'Glock 17 + Brace: Ausnahmebewilligung', $r['stufe'], AK_Erwerb::AB );
check( 'Glock 17 + Brace: Grund Handfeuerwaffe', has( $r['zeilen'], 'Art. 4a Abs. 1 WV' ), true );
check( 'Glock 17 + Brace: Zeile heisst Brace', $r['zeilen'][0]['fuer'], 'Waffe' );
$r = run( 10, array( 108 ) );
check( 'AR-Pistole + Teleskop (66 cm): bleibt AB', $r['stufe'], AK_Erwerb::AB );
$r = run( 10, array( 107 ) );
check( 'AR-Pistole + Klappschaft (52 cm): kantonal', $r['stufe'], AK_Erwerb::KANTON );

// 7. Magazin mit Verlängerung.
$r = run( 2, array( 114 ) );
check( 'Glock 17 + Boden +5 = 22 Schuss: AB', $r['stufe'], AK_Erwerb::AB );
check( 'Glock 17 + Boden +5: Grund', has( $r['zeilen'], '22 Schuss' ), true );
check( 'P211 (23 Schuss) bleibt AB aus Attribut', run( 7, array( 202 ) )['stufe'], AK_Erwerb::AB );
check( '10/22 mit 25er (Randfeuer): keine Magazinregel', run( 6, array( 202 ) )['stufe'], AK_Erwerb::WES );

// 8. Langwaffe ohne Schaft gesperrt.
$r = run( 1, array( 113 ) );
check( 'Langwaffe ohne Schaft: Sperre', has( $r['sperre'], 'Art. 33 Abs. 3 WV' ), true );
check( 'Langwaffe ohne Schaft: Satz', $r['satz'], 'Diese Zusammenstellung können wir so nicht anbieten.' );

// 9. Weitere Teile mit eigener Bedingung, Waffe ohne Attribut.
$r = run( 2, array( 116 ) );
check( 'Teil mit WES: eigene Zeile', count( $r['zeilen'] ), 2 );
$r = run( 8, array( 202 ) );
check( 'Waffe ohne Attribut: Abklärung', has( $r['abklaerung'], 'keine Erwerbsbedingung' ), true );

// 9b. IR-Strahler, Laserrail, Fernschalter und Lampen ohne Laser sind kein Laser (Julia C1); Namen wie im Shop.
foreach ( array(
	301 => 'SureFire X300V-B Hybrid Weisslicht & IR Waffenlampe Schwarz',
	302 => 'SureFire Mini Infrared Scout Light Pro Schwarz – Waffenlampe Weisslicht & Infrarot',
	303 => 'SureFire M640V Infrared Scout Light Pro Waffenlampe Schwarz Weisslicht & Infrarot',
	304 => 'Lampenkopf IR / Weiss SureFire KM1 3V Schwarz',
	305 => 'Holosun P.ID',
	306 => 'Glock Tactical Lampe GTL II',
	307 => 'Acheron M-LOK Laserrail 85 mm',
	308 => 'SureFire Fernschalter SR07-D-IT',
) as $id => $name ) {
	$z( $id, $name, 'lampe' );
	check( "kein Laser: {$name}", AK_Erwerb::is_laser( $id ), false );
}
$z( 309, 'Holosun IRIS-3-GR-IR – Dual Laser Zielgerät Grün & IR', 'lampe' );
check( 'IRIS-3 Dual Laser = Laser', AK_Erwerb::is_laser( 309 ), true );
check( 'IR-Strahler an Glock: bleibt WES', run( 2, array( 301 ) )['stufe'], AK_Erwerb::WES );
// 1.0.13: Blast Regulator (SureFire Warden) ist kein Schalldämpfer: frei (Julia 28.11.), nur eigenes Attribut.
$z( 310, 'SureFire Warden Blast Regulator', 'blastregulator' );
$r = run( 1, array( 310 ) );
check( 'SIG516 + Warden: bleibt AB (kein kantonal)', $r['stufe'], AK_Erwerb::AB );
check( 'SIG516 + Warden: keine Zeile für den Warden', count( $r['zeilen'] ), 1 );
check( 'Karte Warden ohne Attribut: frei', AK_Erwerb::product_text( 310 ), '' );
check( 'Vorwärm-IDs', AK_Data::parse_warm_ids( '13269, 32948;13269 abc 0' ), array( 13269, 32948 ) );

// 10. Texte je Teil und Terms.
// Ab 1.0.25 (Julia 21.12., T1 Frage 2): 649 nie ohne Sammler, immer «oder Ausnahmebewilligung Sammler».
check( 'Text Sportschütze oder Sammler', AK_Erwerb::terms_text( array( 649 => AK_TEST_TERMS[649], 10794 => AK_TEST_TERMS[10794], 272 => AK_TEST_TERMS[272] ) ), 'Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler' );
check( 'Text nur 649: Sammler ergänzt', AK_Erwerb::terms_text( array( 649 => AK_TEST_TERMS[649], 272 => AK_TEST_TERMS[272] ) ), 'Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler' );
check( 'Text 10794 vor 649: gleiche Reihenfolge', AK_Erwerb::terms_text( array( 10794 => AK_TEST_TERMS[10794], 649 => AK_TEST_TERMS[649] ) ), 'Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler' );
check( 'Text nur 10794: Shop-Begriff', AK_Erwerb::terms_text( array( 10794 => AK_TEST_TERMS[10794], 272 => AK_TEST_TERMS[272] ) ), 'Ausnahmebewilligung klein (Sammler)' );
check( 'Text 649 + WES: Sammler ergänzt', AK_Erwerb::terms_text( array( 617 => AK_TEST_TERMS[617], 649 => AK_TEST_TERMS[649] ) ), 'Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler + ' . AK_TEST_TERMS[617] );
check( 'Text Druckluft mit Dämpfer', AK_Erwerb::terms_text( array( 658 => AK_TEST_TERMS[658], 11242 => AK_TEST_TERMS[11242], 271 => AK_TEST_TERMS[271], 272 => AK_TEST_TERMS[272] ) ), 'kantonale Ausnahmebewilligung + Auszug aus dem zentralen Strafregister (nicht älter als 3 Monate) + schriftlicher Vertrag, ab 18 Jahren' );
check( 'Karte Dämpfer ohne Attribut', AK_Erwerb::product_text( 102 ), 'kantonale Ausnahmebewilligung + Ausweiskopie' );
check( 'Karte Lampe ohne Laser', AK_Erwerb::product_text( 106 ), '' );
check( 'Karte Waffe', AK_Erwerb::product_text( 2 ), 'WES (Waffenerwerbsschein) + Ausweiskopie' );
check( 'Unbekannter Term aus Name', AK_Erwerb::term_stufe( 99999, 'Kantonale Ausnahmebewilligung (neu)' ), AK_Erwerb::KANTON );
check( 'Bauart aus Name: Zhukov', AK_Erwerb::stock_type( 107 ), 'klapp' );
check( 'Bauart aus Name: SL-K', AK_Erwerb::stock_type( 108 ), 'teleskop' );
check( 'Bauart aus Name: PRS', AK_Erwerb::stock_type( 110 ), 'fest' );
check( 'Funktion aus Kategorie', AK_Erwerb::function_type( 4 ), 'repetierer' );
check( 'Funktion Pistole', AK_Erwerb::function_type( 2 ), 'halbautomat' );
check( 'Magazin «21/23 Schuss»', AK_Erwerb::magazine( 7 ), 23 );

// Ab 1.0.20: Kurzfassung (sichtbar unter dem Paket-Knopf), voller Satz unter «Details».
check( 'Kurz Glock + Rotpunkt', run( 2, array( 202 ) )['kurz'], 'Für diese Zusammenstellung brauchst du einen Waffenerwerbsschein (WES) und eine Ausweiskopie.' );
check( 'Kurz SIG516 + Dämpfer: strengstes + weitere', run( 1, array( 103, 101 ) )['kurz'], 'Für diese Zusammenstellung brauchst du eine kantonale Ausnahmebewilligung und weitere Dokumente.' );
check( 'Kurz AXSR ohne Schaft: Vertrag/Strafregister = gleicher Satz', run( 4, array( 117 ) )['kurz'], 'Für diese Zusammenstellung brauchst du einen schriftlichen Vertrag, einen Strafregisterauszug (höchstens 3 Monate alt) und eine Ausweiskopie, ab 18 Jahren.' );
check( 'Leiste AXSR ohne Schaft', AK_Erwerb::bar_sentence( run( 4, array( 117 ) ) ), 'Erwerb: Vertrag + Strafregisterauszug + Ausweiskopie' );
check( 'Kurz AXSR + PRS fest (Strafregister)', run( 4, array( 110 ) )['kurz'], AK_Erwerb::SATZ_VERTRAG );
check( 'HTML Vertrag/Strafregister: Satz nur einmal', substr_count( AK_Erwerb::html( run( 4, array( 117 ) ) ), 'brauchst du' ), 1 );
product( 23, 'Luftgewehr (nur Vertrag)', array( 'role' => 'waffe', 'plattform' => 'repetierer' ), array( 'pa_kaliber' => '4.5 mm' ), array( 'Repetierer' ), array( 11242, 272 ) );
check( 'Nur Vertrag: gleicher Satz (immer alle drei zusammen)', run( 23, array( 117 ) )['kurz'], AK_Erwerb::SATZ_VERTRAG );
check( 'Nur Vertrag: Leiste', AK_Erwerb::bar_sentence( run( 23, array( 117 ) ) ), 'Erwerb: Vertrag + Strafregisterauszug + Ausweiskopie' );
check( 'Strafregister + WES-Teil: WES gilt (strengster)', run( 4, array( 116 ) )['kurz'], 'Für diese Zusammenstellung brauchst du einen Waffenerwerbsschein (WES) und weitere Dokumente.' );
// 1.0.20 (Julia 14.12.): Schreibweise «Waffenerwerbsschein», auch wenn der Shop-Begriff noch ohne s ist.
check( 'Schreibweise im Text je Teil', AK_Erwerb::terms_text( AK_Erwerb::terms( 2 ) ), 'WES (Waffenerwerbsschein)' );
check( 'Schreibweise korrekt bleibt korrekt', AK_Erwerb::schreibweise( 'Waffenerwerbsschein' ), 'Waffenerwerbsschein' );
check( 'Kein «Waffenerwerbschein» im HTML', false === stripos( AK_Erwerb::html( run( 2, array( 116 ) ) ), 'erwerbschein' ), true );
check( 'Kurz gesperrt = voller Satz', run( 1, array( 113 ) )['kurz'], 'Diese Zusammenstellung können wir so nicht anbieten.' );
check( 'HTML gesperrt: Grund sichtbar', false !== strpos( AK_Erwerb::html( run( 1, array( 113 ) ) ), '<p class="ak-erwerb-sperre">' ), true );
check( 'Leiste Glock + Rotpunkt', AK_Erwerb::bar_sentence( run( 2, array( 202 ) ) ), 'Erwerb: WES + Ausweiskopie' );
check( 'Leiste SIG516 + Dämpfer', AK_Erwerb::bar_sentence( run( 1, array( 103, 101 ) ) ), 'Erwerb: kantonale Ausnahmebewilligung + weitere' );
check( 'Leiste gesperrt = voller Satz', AK_Erwerb::bar_sentence( run( 1, array( 113 ) ) ), 'Diese Zusammenstellung können wir so nicht anbieten.' );
$h = AK_Erwerb::html( run( 2, array( 202 ) ) );
check( 'HTML: Kurzfassung sichtbar, voller Satz in Details', (bool) preg_match( '#^<p class="ak-erwerb-kurz" data-leiste="Erwerb: WES \+ Ausweiskopie">Für diese.*?</p>.*<details class="ak-erwerb-details"><summary>Details</summary><p class="ak-erwerb-satz">Für diese Zusammenstellung brauchst du mindestens: #s', $h ), true );

// Ab 1.0.25 (Viktor 21.12.): Kauf-Hinweis beim Paket-Knopf «Für den Kauf brauchst du: …» (Liste = voller Satz, nie weniger).
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); } }
check( 'Kauf Glock + Rotpunkt', AK_Erwerb::kauf_satz( run( 2, array( 202 ) ) ), 'Für den Kauf brauchst du: WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID). Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente.' );
$r = run( 1, array( 103, 101 ) );
check( 'Kauf SIG516 + Dämpfer = Liste aus vollem Satz', AK_Erwerb::kauf_liste( $r ) . '.', substr( $r['satz'], strlen( 'Für diese Zusammenstellung brauchst du mindestens: ' ) ) );
check( 'Kauf SIG516 + Dämpfer: Sportschütze oder Sammler', false !== strpos( AK_Erwerb::kauf_liste( $r ), 'Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler (Waffe)' ), true );
check( 'Kauf SIG516 + Dämpfer: zweiter Satz', AK_Erwerb::kauf_satz( $r ), 'Für den Kauf brauchst du: ' . AK_Erwerb::kauf_liste( $r ) . '. Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente.' );
check( 'Kauf SIG516 + Dämpfer nennt kantonale Ausnahmebewilligung', false !== strpos( AK_Erwerb::kauf_liste( $r ), 'kantonale Ausnahmebewilligung' ), true );
check( 'Kauf Vertrag/Strafregister', AK_Erwerb::kauf_liste( run( 4, array( 117 ) ) ), 'schriftlicher Vertrag + Strafregisterauszug (höchstens 3 Monate alt) + Ausweiskopie, ab 18 Jahren' );
check( 'Kauf Vertrag/Strafregister (T1b): zweiter Satz', AK_Erwerb::kauf_satz( run( 4, array( 117 ) ) ), 'Für den Kauf brauchst du: schriftlicher Vertrag + Strafregisterauszug (höchstens 3 Monate alt) + Ausweiskopie, ab 18 Jahren. Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente.' );
check( 'Kauf: nie «Die Waffe liefern wir»', false === strpos( AK_Erwerb::kauf_html( run( 1, array( 103, 101 ) ) ) . AK_Erwerb::kauf_html( run( 4, array( 117 ) ) ), 'Die Waffe liefern' ), true );
check( 'Kauf gesperrt: kein Hinweis', AK_Erwerb::kauf_html( run( 1, array( 113 ) ) ), '' );
$h = AK_Erwerb::kauf_html( run( 2, array( 202 ) ) );
check( 'Kauf HTML mit Link /waffenerwerb/', (bool) preg_match( '#^<p class="ak-kauf">Für den Kauf brauchst du: <strong>WES \(Waffenerwerbsschein\) \+ gültige Ausweiskopie \(Pass/ID\)</strong>\. Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente\. <a class="ak-kauf-link" href="/waffenerwerb/">So läuft der Kauf ab</a></p>$#', $h ), true );
check( 'Kauf: Schreibweise Waffenerwerbsschein', false === stripos( $h, 'erwerbschein' ), true );
product( 24, 'Waffe ohne Erwerbsangabe', array( 'role' => 'waffe', 'plattform' => 'repetierer' ), array(), array( 'Repetierer' ), array() );
check( 'Kauf nur Abklärung: kein Hinweis (Satz «klären wir ab» bleibt)', AK_Erwerb::kauf_html( run( 24, array() ) ), '' );


// --- 1.0.28 (Julia 31.12.): Kundentext bei Abklärung, interner Grund nur für die Werkstatt ---
product( 25, 'Sturmgewehr ohne Funktionsweise', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'laenge_ohne_schaft' => '700' ), array( 'pa_kaliber' => '5.56x45 mm NATO', 'pa_magazinkapazitaet' => '30 Schuss' ), array( 'Sturmgewehre' ), array( 649, 272 ) );
$r = run( 25, array() );
check( 'Abklärung: Funktionsweise fehlt (Fixture)', has( $r['abklaerung'], 'Funktionsweise der Waffe nicht erfasst' ), true );
$h = AK_Erwerb::html( $r );
check( 'Abklärung: Kundentext sichtbar', false !== strpos( $h, AK_Erwerb::ABKLAERUNG_KUNDE ), true );
check( 'Abklärung: Kundentext wörtlich', AK_Erwerb::ABKLAERUNG_KUNDE, 'Wir klären die Erwerbsbedingung für diese Waffe ab und melden uns vor der Bestellung.' );
check( 'Abklärung: interner Grund nicht beim Kunden', false === strpos( $h, 'nicht erfasst' ) && false === strpos( $h, 'Abklärung durch Armatum' ), true );
$all = $h . ' ' . $r['satz'] . ' ' . $r['kurz'] . ' ' . AK_Erwerb::bar_sentence( $r ) . ' ' . AK_Erwerb::kauf_html( $r ) . ' ' . AK_Erwerb::kunden_text( $r );
check( 'Abklärung: nirgends «frei», «ohne Bewilligung», «keine Erwerbsdokumente»', 0 === preg_match( '/\bfrei\b|ohne Bewilligung|keine Erwerbsdokumente/iu', $all ), true );
check( 'Abklärung: Dokumente-Zusatz Zurücklegen aktiv (teile_pflicht)', $r['teile_pflicht'], true );
check( 'Abklärung: Text für Warenkorb mit Kundentext, ohne Grund', array( false !== strpos( AK_Erwerb::kunden_text( $r ), AK_Erwerb::ABKLAERUNG_KUNDE ), false !== strpos( AK_Erwerb::kunden_text( $r ), 'nicht erfasst' ) ), array( true, false ) );
check( 'Abklärung: interner Grund für die Werkstatt', AK_Erwerb::abklaerung_intern( $r ), 'Magazin über 10 Schuss: Funktionsweise der Waffe nicht erfasst.' );
$r24 = run( 24, array() );
check( 'Nur Abklärung: Satz = Kundentext, nicht doppelt', array( $r24['satz'], substr_count( strip_tags( AK_Erwerb::html( $r24 ) ), AK_Erwerb::ABKLAERUNG_KUNDE ), AK_Erwerb::kunden_text( $r24 ) ), array( AK_Erwerb::ABKLAERUNG_KUNDE, 1, AK_Erwerb::ABKLAERUNG_KUNDE ) );
check( 'Nur Abklärung: auch hier kein «keine Erwerbsdokumente»', false === strpos( AK_Erwerb::html( $r24 ) . $r24['kurz'], 'keine Erwerbsdokumente' ), true );
check( 'Ohne Abklärung: teile_pflicht wie bisher (Glock + nichts)', run( 2, array() )['teile_pflicht'], false );
check( 'Ohne Abklärung: Text für Warenkorb = Satz', AK_Erwerb::kunden_text( run( 2, array() ) ), run( 2, array() )['satz'] );

// --- 1.0.28 (Runde 01.01., P4): Waffe mit Ausnahmebewilligung -> Anfrage-Knopf neben dem Warenkorb ------------------
check( 'P4: SIG516 (Sportschütze/Sammler) = waffe_ausnahme', run( 1, array() )['waffe_ausnahme'], true );
check( 'P4: WBP Mini Jack = waffe_ausnahme', run( 3, array() )['waffe_ausnahme'], true );
check( 'P4: Glock 17 (WES) = keine', run( 2, array() )['waffe_ausnahme'], false );
check( 'P4: AXSR (Vertrag/Strafregister) = keine', run( 4, array() )['waffe_ausnahme'], false );
check( 'P4: Kundenwaffe zählt nicht (nicht gekauft)', AK_Erwerb::for_selection( 1, array(), true )['waffe_ausnahme'], false );
product( 90, 'Testwaffe kantonal', array( 'role' => 'waffe', 'plattform' => 'repetierer' ), array(), array( 'Repetierer' ), array( 658, 272 ) );
check( 'P4: kantonale Ausnahmebewilligung = waffe_ausnahme', run( 90, array() )['waffe_ausnahme'], true );

// --- Runde 3 (01.01.2027): Setup-Check Erwerb (Magazin, Waffenart, Funktion) ----------------------------------------
// Wie B&T SPC9 (BT-500001) vor der Korrektur: PCC-Kategorie, Magazin leer, Waffenart leer.
product( 91, 'B&T SPC9 Selbstladekarabiner', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19mm / 9mm Para', 'pa_art' => 'Halbautomat' ), array( 'Brügger &amp; Thomet', 'Pistolenkaliber-Karabiner (PCC)' ) );
$sw = AK_Erwerb::setup_warnungen( 91 );
check( 'Setup: SPC9 ohne Magazin = Warnung magazin', isset( $sw['magazin'] ), true );
check( 'Setup: SPC9 ohne Feld = «Waffenart nicht erfasst (Abklärung: …)» (PCC_SICHER false)', 0 === strpos( $sw['waffenart'] ?? '', 'Waffenart nicht erfasst (Abklärung: Kategorie «Pistolenkaliber-Karabiner (PCC)»: Pistole oder Karabiner nicht erfasst)' ), true );
check( 'Setup: «Selbstlade» im Namen = Halbautomat, keine Warnung funktion', isset( $sw['funktion'] ), false );
// Nach der Korrektur (wie heute im Shop): Magazin 30, Waffenart Langwaffe.
product( 92, 'B&T SPC9 Selbstladekarabiner', array( 'role' => 'waffe', 'magazin' => '30', 'waffenart' => 'langwaffe' ), array( 'pa_kaliber' => '9x19mm / 9mm Para' ), array( 'Pistolenkaliber-Karabiner (PCC)' ) );
check( 'Setup: SPC9 korrigiert = keine Warnung', AK_Erwerb::setup_warnungen( 92 ), array() );
product( 93, 'Glock 19 Gen5', array( 'role' => 'waffe' ), array( 'pa_magazinkapazitaet' => '15 (17)', 'pa_kaliber' => '9mm Para' ), array( 'Pistolen' ) );
check( 'Setup: Pistole ohne Feld = Vermutung Pistole aus «Pistolen»', AK_Erwerb::setup_warnungen( 93 ), array( 'waffenart' => 'Waffenart nicht erfasst (Vermutung: Pistole, aus Kategorie «Pistolen»). Bitte im Feld «Waffenart» setzen.' ) );
product( 95, 'Testbüchse .308', array( 'role' => 'waffe', 'magazin' => '5' ), array( 'pa_kaliber' => '.308 Win' ), array( 'Testmarke' ) );
$sw = AK_Erwerb::setup_warnungen( 95 );
check( 'Setup: nur Marken-Kategorie = «Waffenart nicht erfasst (Abklärung …)»', 0 === strpos( $sw['waffenart'] ?? '', 'Waffenart nicht erfasst (Abklärung: keine Kategorie mit Waffenart)' ), true );
check( 'Setup: Repetierbüchse ohne Funktion = Warnung funktion', isset( $sw['funktion'] ), true );
product( 96, 'Testoptik', array( 'role' => 'optik' ) );
check( 'Setup: nur für Waffen', AK_Erwerb::setup_warnungen( 96 ), array() );

// --- Julia 01.01.2027: Waffenart ohne Feld nur aus eindeutigen Kategorien, sonst Abklärung ---------------------------
check( 'Kategorien: Faust = Pistolen, Revolver', AK_Data::KAT_FAUST, array( 'Pistolen', 'Revolver' ) );
check( 'Kategorien: Langwaffen ohne PCC', array_values( array_intersect( array( 'Sturmgewehre', 'Präzisionsgewehre', 'Unterhebelrepetierer', 'Flinten', 'Maschinenpistolen', 'Pistolenkaliber-Karabiner (PCC)' ), AK_Data::KAT_LANG ) ), array( 'Sturmgewehre', 'Präzisionsgewehre', 'Unterhebelrepetierer', 'Flinten' ) );
check( 'Kategorien: PCC mit Alias Maschinenpistolen', AK_Data::KAT_PCC, array( 'Pistolenkaliber-Karabiner (PCC)', 'Maschinenpistolen' ) );
// Pistole nur in «Gebrauchtwaffen / Occasionen» (und Marke): Abklärung, strengere Bedingung, Kundentext, Dokumente-Zusatz.
product( 100, 'Glock 17 Gen4 (Occasion)', array( 'role' => 'waffe', 'funktion' => 'halbautomat' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '17 Schuss' ), array( 'Gebrauchtwaffen / Occasionen', 'Glock' ), array( 617, 272 ) );
$i = AK_Data::weapon_type_info( 100 );
check( 'Occasion: keine Waffenart, Abklärung', array( $i['art'], $i['quelle'] ), array( '', 'abklaerung' ) );
check( 'Occasion: Vermutung nur für die Teile-Auswahl (wie bis 1.0.28 Langwaffe)', AK_Data::weapon_type( 100 ), 'langwaffe' );
$r = run( 100, array() );
check( 'Occasion: Abklärung mit Grund «Waffenart nicht erfasst»', has( $r['abklaerung'], 'Waffenart nicht erfasst (keine Kategorie mit Waffenart)' ), true );
check( 'Occasion: strengere Bedingung (als Langwaffe 17 > 10 Schuss = Ausnahmebewilligung)', $r['stufe'], AK_Erwerb::AB );
check( 'Occasion: Kundentext der Abklärung', false !== strpos( AK_Erwerb::kunden_text( $r ), 'Wir klären die Erwerbsbedingung für diese Waffe ab und melden uns vor der Bestellung.' ), true );
check( 'Occasion: Dokumente-Zusatz bleibt (teile_pflicht)', $r['teile_pflicht'], true );
check( 'Occasion: keine Sperre', $r['sperre'], array() );
check( 'Occasion: Feld «Waffenart» hat Vorrang', ( function () { product( 101, 'Glock 17 Gen4 (Occasion)', array( 'role' => 'waffe', 'waffenart' => 'pistole', 'funktion' => 'halbautomat' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '17 Schuss' ), array( 'Gebrauchtwaffen / Occasionen' ), array( 617, 272 ) ); $r = run( 101, array() ); return array( $r['stufe'], $r['abklaerung'] ); } )(), array( AK_Erwerb::WES, array() ) );
// PCC (Julia 02.01.2027): nur PCC ohne Feld = Abklärung, solange AK_Data::PCC_SICHER false ist (auch TP9/APC9-Pistolen in PCC).
check( 'PCC_SICHER steht auf false', AK_Data::PCC_SICHER, false );
product( 102, 'CZ Scorpion EVO 3 S1 Carbine', array( 'role' => 'waffe', 'funktion' => 'halbautomat', 'laenge_ohne_schaft' => '700' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '10 Schuss' ), array( 'CZ', 'Pistolenkaliber-Karabiner (PCC)' ), array( 617, 272 ) );
$i = AK_Data::weapon_type_info( 102 );
check( 'PCC: Abklärung statt Langwaffe', array( $i['art'], $i['quelle'], $i['grund'] ), array( '', 'abklaerung', 'Kategorie «Pistolenkaliber-Karabiner (PCC)»: Pistole oder Karabiner nicht erfasst' ) );
check( 'PCC: Vermutung für die Teile-Auswahl bleibt Langwaffe', AK_Data::weapon_type( 102 ), 'langwaffe' );
$r = run( 102, array() );
check( 'PCC: Abklärung im Ergebnis', has( $r['abklaerung'], 'Waffenart nicht erfasst (Kategorie «Pistolenkaliber-Karabiner (PCC)»' ), true );
check( 'PCC: Kundentext der Abklärung', false !== strpos( AK_Erwerb::kunden_text( $r ), 'Wir klären die Erwerbsbedingung für diese Waffe ab' ), true );
product( 108, 'CZ Scorpion EVO 3 S1 Carbine', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'funktion' => 'halbautomat', 'laenge_ohne_schaft' => '700' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '10 Schuss' ), array( 'Pistolenkaliber-Karabiner (PCC)' ), array( 617, 272 ) );
check( 'PCC mit Feld «Waffenart» = Langwaffe: keine Abklärung', array( AK_Data::weapon_type_info( 108 )['art'], run( 108, array() )['abklaerung'] ), array( 'langwaffe', array() ) );
product( 109, 'Grand Power Stribog SP9A3 Pistole', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm' ), array( 'Pistolenkaliber-Karabiner (PCC)', 'Pistolen' ) );
check( 'PCC + Pistolen: Pistole aus Kategorie', array( AK_Data::weapon_type_info( 109 )['art'], AK_Data::weapon_type_info( 109 )['grund'] ), array( 'pistole', 'Kategorie «Pistolen»' ) );
product( 110, 'Testkarabiner PCC', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm' ), array( 'Pistolenkaliber-Karabiner (PCC)', 'Gewehre' ) );
check( 'PCC + Gewehre: Langwaffe aus Kategorie', AK_Data::weapon_type_info( 110 )['art'], 'langwaffe' );
// Alter Name «Maschinenpistolen» = Alias, Texte mit neuem Namen.
product( 103, 'B&T GHM9 Maschinenpistole Karabiner', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm' ), array( 'Maschinenpistolen' ) );
$i = AK_Data::weapon_type_info( 103 );
check( 'Alias Maschinenpistolen: wie PCC, Grund mit neuem Namen', array( $i['art'], $i['grund'] ), array( '', 'Kategorie «Pistolenkaliber-Karabiner (PCC)»: Pistole oder Karabiner nicht erfasst' ) );
check( 'Kein «Maschinenpistolen» mehr in KAT_LANG', in_array( 'Maschinenpistolen', AK_Data::KAT_LANG, true ), false );
// PCC mit Brace: Abklärung, Vermutung Pistole.
product( 104, 'CZ Scorpion EVO 3 S1 mit Brace', array( 'role' => 'waffe', 'funktion' => 'halbautomat' ), array( 'pa_kaliber' => '9x19 mm', 'pa_magazinkapazitaet' => '20 Schuss' ), array( 'Pistolenkaliber-Karabiner (PCC)' ), array( 617, 272 ) );
$i = AK_Data::weapon_type_info( 104 );
check( 'PCC mit Brace: Abklärung, Vermutung Pistole', array( $i['art'], $i['vermutung'] ), array( '', 'pistole' ) );
$r = run( 104, array() );
check( 'PCC mit Brace: Abklärung im Ergebnis, strengere Bedingung (20 > 10 als Pistole)', array( has( $r['abklaerung'], 'Waffenart nicht erfasst' ), $r['stufe'] ), array( true, AK_Erwerb::AB ) );
product( 105, 'PCC Karabiner (Brace-Feld)', array( 'role' => 'waffe', 'brace' => 'yes' ), array( 'pa_kaliber' => '9x19 mm' ), array( 'Pistolenkaliber-Karabiner (PCC)' ) );
check( 'PCC mit Feld Brace = ja: Abklärung', AK_Data::weapon_type_info( 105 )['quelle'], 'abklaerung' );
// Brace in Langwaffen-Kategorie: neue Suchwörter Armstütze, Pistol Brace (Julia 02.01.2027).
foreach ( array( 'AR-15 Pistole mit Armstütze', 'AR-15 Pistole mit Armstuetze', 'AR-15 Pistol-Brace Kit', 'AR-15 mit SBA3 Pistol Brace', 'AR-15 mit Arm&shy;stütze', 'AR-15 Stabiliser' ) as $k => $nm ) {
	product( 120 + $k, $nm, array( 'role' => 'waffe' ), array( 'pa_kaliber' => '5.56x45 mm' ), array( 'Sturmgewehre' ) );
	check( 'Brace im Namen «' . $nm . '»: Abklärung', AK_Data::weapon_type_info( 120 + $k )['quelle'], 'abklaerung' );
}
check( 'name_has_brace: Armstütze', AK_Data::name_has_brace( 'Armstütze SB Tactical' ), true );
check( 'name_has_brace: Embrace/Bracelet nicht', array( AK_Data::name_has_brace( 'Embrace Holster' ), AK_Data::name_has_brace( 'Bracelet' ) ), array( false, false ) );
product( 130, 'SB Tactical Armstütze SBA4', array( 'role' => 'teil' ), array(), array() );
check( 'Teil «Armstütze»: is_brace', AK_Erwerb::is_brace( 130 ), true );
// Zwei Kategorien mit widersprüchlicher Art.
product( 106, 'Testwaffe doppelt', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '9x19 mm' ), array( 'Pistolen', 'Sturmgewehre' ) );
check( 'Konflikt Pistolen + Sturmgewehre: Abklärung', array( AK_Data::weapon_type_info( 106 )['art'], AK_Data::weapon_type_info( 106 )['grund'] ), array( '', 'Kategorien «Pistolen» und «Sturmgewehre» widersprechen sich' ) );
product( 107, 'Testwaffe Luft', array( 'role' => 'waffe' ), array( 'pa_kaliber' => '4.5 mm' ), array( 'Luftpistolen / Luftgewehr' ) );
check( '«Luftpistolen / Luftgewehr»: keine Art, Abklärung', AK_Data::weapon_type_info( 107 )['quelle'], 'abklaerung' );

// --- H5 (Julia 02.01.2027): Dokumentensatz der Zurücklegen-Bestätigung aus der echten Erwerbsprüfung -------------
require_once dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-zuruecklegen.php';
$mit = ' im Original und deinen gültigen Ausweis (Pass/ID).';
$ds  = function ( $w, $parts = array() ) {
	return AK_Zuruecklegen::dokumente_satz( AK_Erwerb::for_selection( $w, $parts ) );
};
check( 'H5 echt: Glock 17 (WES)', $ds( 2 ), 'Für die Waffe bringst du bitte mit: WES (Waffenerwerbsschein)' . $mit );
check( 'H5 echt: AXSR (Vertrag + Strafregister)', $ds( 4 ), 'Für die Waffe bringst du bitte mit: unterschriebenen Vertrag, Strafregisterauszug (höchstens 3 Monate alt)' . $mit );
check( 'H5 echt: Mini Jack (Sportschütze/Sammler)', $ds( 3 ), 'Für die Waffe bringst du bitte mit: kantonale Ausnahmebewilligung für Sportschützen oder Sammler' . $mit );
check( 'H5 echt: SIG P211 (Sportschütze)', $ds( 7 ), 'Für die Waffe bringst du bitte mit: kantonale Ausnahmebewilligung für Sportschützen oder Sammler' . $mit );
check( 'H5: Text in AK_Erwerb unverändert', AK_Erwerb::TEXT_AB, 'Ausnahmebewilligung für Sportschützen oder Sammler (Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler)' );
check( 'H5 echt: Waffe ohne Attribut = Abklärungssatz', $ds( 8 ), AK_Erwerb::ABKLAERUNG_KUNDE );
check( 'H5 echt: Waffenart offen (Occasion) = Abklärungssatz', $ds( 100 ), AK_Erwerb::ABKLAERUNG_KUNDE );
product( 140, 'Testwaffe kantonal', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'funktion' => 'halbautomat' ), array( 'pa_kaliber' => '5.56x45 mm NATO', 'pa_magazinkapazitaet' => '10 Schuss' ), $semi, array( 658, 272 ) );
check( 'H5 echt: kantonale Ausnahmebewilligung', $ds( 140 ), 'Für die Waffe bringst du bitte mit: kantonale Ausnahmebewilligung' . $mit );
product( 141, 'Testwaffe nur Ausweis', array( 'role' => 'waffe', 'waffenart' => 'langwaffe', 'funktion' => 'repetierer' ), array( 'pa_kaliber' => '.22 LR', 'pa_magazinkapazitaet' => '5 Schuss' ), array( 'Repetierer' ), array( 272 ) );
check( 'H5 echt: nur Ausweis', $ds( 141 ), 'Für die Waffe bringst du bitte mit: deinen gültigen Ausweis (Pass/ID).' );

echo "\n{$count} Prüfungen, {$fails} Fehler\n";
exit( $fails ? 1 : 0 );
