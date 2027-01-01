<?php
/**
 * Testseite für das Handy-Layout: rendert AK_Frontend::render() mit Platzhalter-WP und Beispieldaten.
 * Aufruf (aus dem Repo-Stamm):
 *   php wordpress/tests/ak-mobile/gen.php wordpress/armatum-konfigurator /tmp/ak-mobile.html 1
 *   NODE_PATH=$(npm root -g) node wordpress/tests/ak-mobile/check.js /tmp/ak-mobile.html nachher /tmp
 * Drittes Argument 1 = mit theme-sim.css (Nachbildung typischer Blocksy-/WooCommerce-Regeln, nicht das Original).
 * jQuery: /usr/share/javascript/jquery/jquery.min.js oder Umgebungsvariable AK_JQUERY.
 * Optionen als JSON in AK_OPTS, z.B. AK_OPTS='{"ak_flycart_mode":"lift"}'.
 * Ab 1.0.28: AK_ALLES_LAGER=1 (alles an Lager, Zurücklegen sichtbar).
 * Ab 1.0.28: AK_AUSNAHME=1 (Waffe mit Ausnahmebewilligung), AK_PLATTFORM ('' = keine), AK_FREIRAUM (mm).
 * Ab 1.0.28: AK_WAFFE_LAGER=onbackorder|instock (Lagerstatus Waffe), AK_LIEFERTERMIN / AK_LIEFFRIST (Produkt-Meta der Waffe).
 * Ab 1.0.27: AK_LZ=1 = Daten wie 1.0.27 (ohne priceHtml, srcset mit verkleinerten Bildkopien im Ausgabe-Ordner).
 * Ab 1.0.11: Nachbau des schwebenden Warenkorb-Knopfs von «WooCommerce Modal Fly Cart PRO» (Markup wie live, CSS in theme-sim.css).
 */
define( 'ABSPATH', __DIR__ . '/' );
$plugin = realpath( $argv[1] );
$out    = $argv[2];
$theme  = ! empty( $argv[3] );

define( 'AK_URL', '' );
define( 'AK_T', 'file://' . __DIR__ . '/' );
define( 'AK_VERSION', 'x' );
function add_action() {}
function add_filter() {}
$GLOBALS['inline_css'] = '';
function wp_add_inline_style( $h, $css ) { $GLOBALS['inline_css'] .= $css; }
function add_shortcode() {}
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return esc_attr( $s ); }
function wp_json_encode( $x ) { return json_encode( $x ); }
function get_the_title( $id ) { return 'Daniel Defense DDM4 V7 Pro 5.56 NATO 16"'; }
function remove_query_arg() { return '?'; }
function wc_get_cart_url() { return '/warenkorb/'; }
function get_woocommerce_currency_symbol() { return 'CHF'; }
function wc_get_price_thousand_separator() { return "'"; } // 1.0.27
function wc_get_price_decimal_separator() { return '.'; } // 1.0.27
function wc_get_price_decimals() { return 2; }
function get_option( $k, $d = false ) { $o = array( 'ak_testmode' => 'yes' ); $o = array_merge( $o, json_decode( (string) getenv( 'AK_OPTS' ), true ) ?: array() ); return array_key_exists( $k, $o ) ? $o[ $k ] : $d; }
if ( ! function_exists( 'get_privacy_policy_url' ) ) { function get_privacy_policy_url() { return '/datenschutz/'; } } // Ab 1.0.16.
class AK_Merkliste { public static function page_url() { return '/merkliste/'; } } // Ab 1.0.15.
// Ab 1.0.20: Lieferhinweis für Artikel auf Bestellung (Text wie live, Store-API 14.12.).
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
class T_Avail { public function get_availability() { return array( 'availability' => 'Auf Bestellung: Ist der Artikel beim Lieferanten an Lager, ist er in 3–5 Arbeitstagen bei dir. Andernfalls melden wir uns innert 1 Arbeitstag mit dem genauen Liefertermin. Diesen Artikel bestellen wir extra für dich beim Lieferanten. Danach sind Storno und Rückgabe nicht mehr möglich.' ); } }
function wc_get_product( $id ) { return new T_Avail(); }
class WC_AJAX { public static function get_endpoint( $e ) { return '/?wc-ajax=' . $e; } }

function price_html( $reg, $sale = null ) {
	$f = function ( $n ) {
		return '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">CHF</span>&nbsp;' . number_format( $n, 2, '.', '&#039;' ) . '</bdi></span>';
	};
	if ( null === $sale ) {
		return $f( $reg );
	}
	return '<del aria-hidden="true">' . $f( $reg ) . '</del> <span class="screen-reader-text">Ursprünglicher Preis war: CHF&nbsp;' . number_format( $reg, 2, '.', '&#039;' ) . '.</span><ins aria-hidden="true">' . $f( $sale ) . '</ins><span class="screen-reader-text">Aktueller Preis ist: CHF&nbsp;' . number_format( $sale, 2, '.', '&#039;' ) . '.</span>';
}

$GLOBALS['items'] = array();
function item( $id, $name, $brand, $reg, $sale, $extra = array() ) {
	$GLOBALS['items'][ $id ] = array_merge(
		array(
			'id' => $id, 'name' => $name, 'sku' => 'SKU' . $id, 'erwerb' => '', 'price' => (float) ( null === $sale ? $reg : $sale ),
			'priceHtml' => price_html( $reg, $sale ), 'stock' => $id % 3 ? 'Lieferbar auf Bestellung' : 'An Lager', 'url' => '#',
			'img' => AK_T . 'thumb.png', 'imgW' => 300, 'imgH' => 300, 'thumb' => AK_T . 'thumb.png', 'mmPerPx' => 0.2, 'anchor' => array( 150, 150 ),
			'tubeAnchor' => null, 'flip' => false, 'direct' => true, 'tube' => 30, 'group' => '', 'ifs' => array( 'picatinny' ), 'outs' => array(),
			'hinweis' => '', 'cutout' => false, 'brand' => $brand, 'ph' => false, 'short' => $name, 'length' => 0, 'axis' => 0, 'axisHeight' => 0, 'mountType' => '',
		),
		$extra
	);
}

class AK_Data {
	public static function prime_items( $ids ) { return 0; } // 1.0.26
	public static function check_time() {} // 1.0.26
	const SLOTS  = array( 'muendung' => 1, 'unten' => 1, 'seite' => 1, 'vorne' => 1, 'schaft' => 1, 'griff' => 1 );
	const GROUPS = array(
		'muendungsaufsatz' => array( 'muendung', 'Mündungsaufsatz', 2 ),
		'blastregulator'   => array( 'muendung', 'Blast Regulator', 3 ),
		'hub'              => array( 'muendung', 'HUB (Schalldämpfer-Adapter)', 3 ),
		'schalldaempfer'   => array( 'muendung', 'Schalldämpfer', 4 ),
		'handgriff'        => array( 'unten', 'Frontgriff (am Handschutz)', 3 ),
		'lampe'            => array( 'unten,seite', 'Lampe (Waffenlicht)', 3 ),
		'zweibein'         => array( 'vorne,unten', 'Zweibein', 3 ),
		'schaft'           => array( 'schaft', 'Schulterstütze', 2 ),
	);
	const MAG_GAP = 5;
	const MAG_TOL = 10;
	public static function note_visit() {}
	// Ab 1.0.14: Abgleich ohne Gewinde mit offener Drehrichtung (Platzhalter wie im Plugin).
	public static function matchable( $list ) { return array_values( array_diff( (array) $list, array( 'm13.5x1' ) ) ); }
	public static function options_for_weapon( $w ) {
		$optics = array();
		foreach ( range( 101, 112 ) as $id ) {
			// Ab 1.0.13: Zielfernrohre (Mittelrohr) mit Montagen, für Art-Filter und Montage-Sortierung.
			$optics[ $id ] = $GLOBALS['items'][ $id ]['direct'] ? array() : range( 301, 308 );
		}
		return array(
			'optics' => $optics, 'optic_mags' => array(), 'mounts' => range( 301, 308 ), 'magnifiers' => array(), 'mag_mounts' => array(),
			'parts'  => array(
				'muendungsaufsatz' => range( 201, 204 ),
				'blastregulator'   => array( 205 ),
				'hub'              => range( 211, 213 ),
				'schalldaempfer'   => range( 221, 229 ),
				'handgriff'        => range( 231, 238 ),
				'lampe'            => range( 241, 243 ),
				'zweibein'         => range( 251, 252 ),
				'schaft'           => range( 261, 263 ),
			),
			'slots'  => getenv( 'AK_LAMPE_SLOT' ) ? array( 241 => (string) getenv( 'AK_LAMPE_SLOT' ), 242 => (string) getenv( 'AK_LAMPE_SLOT' ) ) : array(),
			'adapters' => array(),
		);
	}
	public static function item_payload( $id ) { return $GLOBALS['items'][ $id ]; }
	// Runde 3 (01.01.2027): variables Produkt 200 (nicht im Konfigurator) mit den Varianten 299 (passt nicht) und 202.
	public static function variations( $id ) { return 200 === (int) $id ? array( 299, 202 ) : array(); }
	public static function sellable( $id ) { return true; } // 1.0.24 (H14): Waffe mit Preis
	public static function weapon_slot( $w, $slot ) { return array( 'anchor' => array( 'muendung' => array( 1950, 235 ), 'unten' => array( 1300, 270 ), 'seite' => array( 1300, 235 ), 'vorne' => array( 1700, 270 ), 'schaft' => array( 420, 250 ), 'griff' => array( 740, 270 ) )[ $slot ], 'interfaces' => array( '1/2x28' ) ); }
	public static function split( $s ) { return array(); }
	public static function meta( $id, $k, $d = '' ) { return ''; }
	public static function point( $id, $k ) { return array( 1950, 235 ); }
	public static function werks_muendung( $id ) { return null; } // 1.0.20
	public static function werks_griff( $id ) { return null; } // 1.0.23
	public static function angle( $id, $k ) { return 0.0; } // 1.0.23
	public static function available_options( $o ) { return $o; } // 1.0.20 (Ivo F2): alles lieferbar
	public static function weapon_x( $id, $k ) { return 'rail_front' === $k ? 1500 : 500; }
	public static function weapon_type( $id ) { return 'langwaffe'; }
	public static function platforms( $id ) { return getenv( 'AK_PLATTFORM' ) !== false ? array_filter( array( (string) getenv( 'AK_PLATTFORM' ) ) ) : array( 'ar15' ); } // 1.0.28: AK_PLATTFORM='' = keine
	public static function clearance( $id ) { return (float) getenv( 'AK_FREIRAUM' ); } // 1.0.28 (P2)
	public static function group_slots( $g ) { return explode( ',', self::GROUPS[ $g ][0] ); }
}
class AK_Erwerb {
	const KAUF_INFO_PFAD = '/waffenerwerb/'; // Ab 1.0.25: Kauf-Hinweis beim Knopf (Text wie AK_Erwerb::kauf_html).
	public static function kauf_html( $r ) { return '<p class="ak-kauf">Für den Kauf brauchst du: <strong>WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID)</strong>. Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente. <a class="ak-kauf-link" href="/waffenerwerb/">So läuft der Kauf ab</a></p>'; }
	public static function for_selection() { return array( 'waffe_ausnahme' => (bool) getenv( 'AK_AUSNAHME' ) ); } // 1.0.28 (P4): AK_AUSNAHME=1
	public static function html( $r ) {
		// Ab 1.0.20: Kurzfassung sichtbar, voller Satz und Angaben je Teil unter «Details» (wie AK_Erwerb::html).
		return '<p class="ak-erwerb-kurz" data-leiste="Erwerb: WES + Ausweiskopie">Für diese Zusammenstellung brauchst du einen Waffenerwerbsschein (WES) und eine Ausweiskopie.</p><details class="ak-erwerb-details"><summary>Details</summary><p class="ak-erwerb-satz">Für diese Zusammenstellung brauchst du mindestens: WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID).</p><ul><li><strong>Waffe</strong> Daniel Defense DDM4 V7 Pro: WES (Waffenerwerbsschein)</li></ul></details>';
	}
}

// Waffe
item( 1, 'Daniel Defense DDM4 V7 Pro 5.56 NATO 16"', 'Daniel Defense', 2490, null, array( 'img' => AK_T . 'rifle.png', 'imgW' => 2000, 'imgH' => 600, 'mmPerPx' => 0.45, 'anchor' => array( 1200, 200 ) ) );
// Optiken (Namen und Preise wie im Screenshot)
$optic_names = array(
	array( 'Eotech EXPS3-2 Schwarz', 'Eotech', 1019.5, 999 ),
	array( 'Sig Sauer Tango-MSR LPVO 1-10x28 FFP Coyote (FDE) mit ALPHA-MSR Montage', 'Sig Sauer', 1042, 899 ),
	array( 'Aimpoint CompM5s 2 MOA', 'Aimpoint', 1042, 1019.5 ),
	array( 'Vortex Strike Eagle 1-8x24 AR-BDC3', 'Vortex', 649, null ),
	array( 'Holosun HS510C', 'Holosun', 429, null ),
	array( 'Leupold Mark 5HD 5-25x56 (35mm) M5C3 FFP Tremor 3', 'Leupold', 3290, 2990 ),
	array( 'Trijicon ACOG 4x32 BAC Dual Illuminated Chevron .223 Ballistic Reticle', 'Trijicon', 1890, null ),
	array( 'Schmidt&Bender PM II 5-25x56 Ultra Short P4FL-MOA', 'Schmidt&Bender', 4290, null ),
	array( 'Aimpoint Micro T-2 2 MOA', 'Aimpoint', 869, null ),
	array( 'Eotech Vudu 1-6x24 FFP SR3', 'Eotech', 1690, 1590 ),
	array( 'Steiner T6Xi 1-6x24 KSR', 'Steiner', 1590, null ),
	array( 'Zeiss LRP S5 3-18x50 ZF-MRi', 'Zeiss', 3150, null ),
);
// Ab 1.0.13: Zielfernrohre mit Mittelrohr (direct = false), Rest direkt (Rotpunkt, eigene Halterung).
$zf = array( 104, 106, 108, 110, 111, 112 );
// 1.0.28 (P2): Tiefe unter der Rohrachse (Objektiv/2 + 4 mm): 106/108 = 56 mm, 112 = 50 mm, übrige ZF 24 mm.
$depths = array( 106 => 32.0, 108 => 32.0, 112 => 29.0 );
foreach ( $optic_names as $i => $o ) {
	item( 101 + $i, $o[0], $o[1], $o[2], $o[3], array( 'img' => AK_T . 'optic.png', 'imgW' => 900, 'imgH' => 260, 'mmPerPx' => 0.3, 'anchor' => array( 450, 250 ), 'erwerb' => $i % 4 ? '' : 'ohne Bewilligung', 'direct' => ! in_array( 101 + $i, $zf, true ), 'depth' => in_array( 101 + $i, $zf, true ) ? ( $depths[ 101 + $i ] ?? 16.0 ) : 0.0 ) );
}
// Montagen (Achshöhe in mm, Reihenfolge absichtlich durcheinander; AR-Waffe: 38.1-39.9 mm zuerst, nahe 39.0 vorne).
$mounts = array(
	301 => array( 'Spuhr QDP 30mm 30mm hoch', 30.0 ), 302 => array( 'Geissele Super Precision 30mm 1.93"', 49.0 ),
	303 => array( 'Badger Condition One 30mm 1.535"', 39.0 ), 304 => array( 'Recknagel Ringe 30mm 25mm', 25.0 ),
	305 => array( 'Scalarworks LEAP 30mm 1.57"', 39.9 ), 306 => array( 'Aimpoint ohne Höhenangabe', 0.0 ),
	307 => array( 'Arken Ringe 30mm 1.5"', 38.1 ), 308 => array( 'Warne Mountain Tech 30mm Low', 22.0 ),
);
foreach ( $mounts as $id => $m ) {
	item( $id, $m[0], strtok( $m[0], ' ' ), 199 + $id % 7 * 20, null, array( 'direct' => false, 'axisHeight' => $m[1], 'ifs' => array( 'picatinny' ), 'tubeAnchor' => array( 150, 100 ) ) );
}
$parts = array(
	201 => 'SureFire SF3P Flash Hider 1/2x28', 202 => 'B&T Mündungsbremse Kompensator 1/2-28 UNEF', 203 => 'Daniel Defense Superior Suppression Device', 204 => 'Original-Mündungsfeuerdämpfer A2',
	205 => 'SureFire Warden Direct 1/2x28 Blast Regulator', 211 => 'HUB-Adapter 1/2x28 auf 1.375x24', 212 => 'Rugged Mündungsbremse HUB 1/2x28', 213 => 'Hausken Adapter',
	241 => 'SureFire M640V-BK-PRO Scout Light Pro', 242 => 'Streamlight TLR-1 HL', 243 => 'Cloud Defensive REIN 3.0',
	251 => 'Harris Zweibein S-BRM 6-9"', 252 => 'Magpul MOE Bipod',
	261 => 'Magpul CTR Schaft', 262 => 'B5 Systems Bravo', 263 => 'Daniel Defense Buttstock',
);
foreach ( range( 221, 229 ) as $i ) { $parts[ $i ] = 'Hausken JD184 XTRM MKII Schalldämpfer ' . $i; }
foreach ( range( 231, 238 ) as $i ) { $parts[ $i ] = 'Magpul RVG Rail Vertical Grip ' . $i; }
foreach ( $parts as $id => $n ) {
	item( $id, $n, strtok( $n, ' ' ), 89 + $id, $id % 4 ? null : 70 + $id, array( 'ph' => true, 'length' => 60, 'group' => '', 'ifs' => array( '1/2x28' ) ) );
}

// Ab 1.0.27 (Handy-Ladezeit): AK_LZ=1 = Daten wie 1.0.27 (ohne priceHtml, Streichpreis in reg; srcset für Waffe und
// Optiken mit verkleinerten Kopien im Ordner der Ausgabe). Ohne AK_LZ wie bisher (priceHtml, nur Original).
if ( getenv( 'AK_LZ' ) ) {
	$dir = dirname( realpath( dirname( $out ) ) . '/x' ) . '/';
	foreach ( array( 'rifle' => array( 2000, 600 ), 'optic' => array( 900, 260 ) ) as $f => $wh ) {
		copy( __DIR__ . '/' . $f . '.png', $dir . $f . '.png' );
		$im = imagecreatefrompng( __DIR__ . '/' . $f . '.png' );
		foreach ( array( 768, 1024 ) as $w ) {
			if ( $w < $wh[0] ) {
				imagepng( imagescale( $im, $w, (int) round( $wh[1] * $w / $wh[0] ), IMG_BICUBIC ), $dir . $f . '-' . $w . 'x' . (int) round( $wh[1] * $w / $wh[0] ) . '.png' );
			}
		}
	}
	$GLOBALS['items'][1]['img']    = 'file://' . $dir . 'rifle.png';
	$GLOBALS['items'][1]['imgSet'] = 'rifle-768x230.png 768w, rifle-1024x307.png 1024w, rifle.png 2000w';
	foreach ( $GLOBALS['items'] as $id => $it ) {
		if ( $id > 100 && $id < 200 && false !== strpos( $it['img'], 'optic.png' ) ) {
			$GLOBALS['items'][ $id ]['img']    = 'file://' . $dir . 'optic.png';
			$GLOBALS['items'][ $id ]['imgSet'] = 'optic-768x222.png 768w, optic.png 900w';
		}
		if ( preg_match_all( '/&nbsp;([\d&#039;.]+)</', $it['priceHtml'], $m ) && count( $m[1] ) > 1 ) {
			$GLOBALS['items'][ $id ]['reg'] = (float) str_replace( '&#039;', '', $m[1][0] );
		}
		unset( $GLOBALS['items'][ $id ]['priceHtml'] );
	}
}

// Ab 1.0.28 (Storno-Satz, Julia 31.12.): AK_WAFFE_LAGER=onbackorder|instock setzt den Lagerstatus der Waffe,
// AK_LIEFERTERMIN / AK_LIEFFRIST = Produkt-Meta _armatum_liefertermin / _armatum_lieffrist der Waffe (sonst leer).
// 1.0.28 (Runde 3, Seitenmontage): AK_LAMPE_SLOT=seite|unten: Lampen 241 und 242 als echtes Foto lamp.png (400 x 200,
// Körper y 30-110, Klemme y 110-180) im angegebenen Slot. 241: Anker an der Klemme unten (y 180, wie SureFire M340C),
// 242: Anker oben am Körper (y 30, wie Streamlight HL-X).
if ( getenv( 'AK_LAMPE_SLOT' ) ) {
	foreach ( array( 241 => 180, 242 => 30 ) as $i => $ay ) {
		$GLOBALS['items'][ $i ] = array_merge( $GLOBALS['items'][ $i ], array( 'ph' => false, 'img' => AK_T . 'lamp.png', 'thumb' => AK_T . 'thumb.png', 'imgW' => 400, 'imgH' => 200, 'mmPerPx' => 0.3, 'anchor' => array( 200, $ay ), 'length' => 120 ) );
	}
}
if ( getenv( 'AK_ALLES_LAGER' ) ) { // 1.0.28 (P5): alle Artikel an Lager (Zurücklegen sichtbar)
	foreach ( $GLOBALS['items'] as $i => $it ) { $GLOBALS['items'][ $i ]['lager'] = 'instock'; $GLOBALS['items'][ $i ]['stock'] = 'An Lager'; }
}
if ( getenv( 'AK_WAFFE_LAGER' ) ) {
	$GLOBALS['items'][1]['lager'] = (string) getenv( 'AK_WAFFE_LAGER' );
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $k = '', $single = false ) {
		$m = array( '_armatum_liefertermin' => (string) getenv( 'AK_LIEFERTERMIN' ), '_armatum_lieffrist' => (string) getenv( 'AK_LIEFFRIST' ) );
		return 1 === (int) $id && isset( $m[ $k ] ) ? $m[ $k ] : '';
	}
}
if ( ! function_exists( 'wp_get_post_parent_id' ) ) { function wp_get_post_parent_id( $id ) { return 0; } }
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return $p; } } // Ab 1.0.25.
require $plugin . '/includes/class-ak-zuruecklegen.php'; // Ab 1.0.27.
require $plugin . '/includes/class-ak-eigene-waffe.php'; // Ab 1.0.28.
require $plugin . '/includes/class-ak-anfrage.php'; // Ab 1.0.25.
require $plugin . '/includes/class-ak-frontend.php';
// Ab 1.0.25: AK_RESTORE='' = ohne vorgewählte Teile (Zustand vor dem ersten Teil), sonst Optik 102.
$restore = false !== getenv( 'AK_RESTORE' ) ? array_map( 'intval', array_filter( explode( ',', (string) getenv( 'AK_RESTORE' ) ) ) ) : array( 102 );
$html    = AK_Frontend::render( 1, 0, $restore );

$theme_css = $theme ? file_get_contents( __DIR__ . '/theme-sim.css' ) : '';
$page      = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' .
	'<link rel="stylesheet" href="file://' . $plugin . '/assets/konfigurator.css"><style>' . $theme_css . '</style><style id="ak-front-inline-css">' . $GLOBALS['inline_css'] . '</style></head><body>' .
	'<main class="site-main"><div class="ct-container"><article class="entry-content"><h1>Konfigurator</h1>' . $html . '</article></div></main>' .
	'<div id="wcspc-area" class="wcspc-area wcspc-effect-01"></div><div id="wcspc-count" class="wcspc-count wcspc-count-bottom-left"><i class="wcspc-icon-cart1"></i><span id="wcspc-count-number">10</span></div>' .
	'<script src="file://' . ( getenv( 'AK_JQUERY' ) ?: '/usr/share/javascript/jquery/jquery.min.js' ) . '"></script>' .
	// Server-Antworten nachgebildet (asynchron wie echt): Erwerb und Paket in den Warenkorb.
	'<script>(function($){var o=$.post;window.__akPosts=0;$.post=function(u){var d=$.Deferred();if(/ak_erwerb/.test(u)){setTimeout(function(){d.resolve({success:true,data:{html:' . json_encode( AK_Erwerb::kauf_html( array() ) . AK_Erwerb::html( array() ) ) . ',satz:"",sperre:false,ausnahme:' . ( getenv( 'AK_AUSNAHME' ) ? 'true' : 'false' ) . '}});},30);return d.promise();}' .
	// Ab 1.0.25: Anfrage (Nonce per GET, dann POST; Antworten wie der Server). window.__akAnf zählt Aufrufe und hält die Daten.
	'if(/ak_anfrage/.test(u)){var a=arguments[1]||{};window.__akAnf=(window.__akAnf||[]);window.__akAnf.push(a);setTimeout(function(){if(a.nonce!=="n1"){d.reject({status:403,responseJSON:{success:false,data:{message:"Die Seite war zu lange offen.",nonce:true}}});return;}if(window.__akAnf.length>1&&window.__akAnfLimit){d.reject({status:429,responseJSON:{success:false,data:{message:"Du hast gerade eine Anfrage gesendet. Bitte warte eine Minute, bevor du die nächste schickst."}}});return;}d.resolve({success:true,data:{message:"Danke, wir melden uns innert 1 Arbeitstag."}});},40);return d.promise();}' .
	'if(/ak_add_package/.test(u)){window.__akPosts++;setTimeout(function(){d.resolve({success:true,data:{message:"Paket liegt im Warenkorb.",count:13,package:"p1",value:3389,lines:[{id:1,name:"Waffe",price:2490,role:"waffe"},{id:102,name:"Optik",price:899,role:"optik"}]}});},80);return d.promise();}return o.apply(this,arguments);};var oa=$.ajax;window.__akNonce=0;$.ajax=function(x){if(x&&/ak_anfrage_nonce/.test(x.url)){window.__akNonce++;var d=$.Deferred();setTimeout(function(){d.resolve({success:true,data:{nonce:window.__akNonce>1||!window.__akNonceAlt?"n1":"alt"}});},20);return d.promise();}return oa.apply(this,arguments);};})(jQuery);</script>' .
	'<script src="file://' . $plugin . '/assets/konfigurator.js"></script></body></html>';
file_put_contents( $out, $page );
echo "ok\n";
