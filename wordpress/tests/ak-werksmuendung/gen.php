<?php
/**
 * Testseiten für das Werks-Mündungsteil (ab 1.0.20, Feld _ak_werks_muendung): rendert AK_Frontend::render() mit
 * Platzhalter-WP und nachgebildeten Bildern (keine Herstellerbilder):
 *  - Waffe 2000×600 px auf Weiss, Werks-Mündungsbremse rot (180,30,30) vor der Gewindeschulter M.
 *  - Kompensator 300×120 px, grün (40,140,40).
 * Varianten: ak (Rechteck ab M), pistole (Werkskomp reicht 45 px hinter M), flip (Bild gespiegelt), vflip,
 * alt (ohne Feld: Schnitt ab M wie seit 1.0.15, zum Vergleich).
 * Aufruf (aus dem Repo-Stamm):
 *   php wordpress/tests/ak-werksmuendung/gen.php wordpress/armatum-konfigurator /tmp/akwm
 *   NODE_PATH=$(npm root -g) node wordpress/tests/ak-werksmuendung/check.js /tmp/akwm [shotdir]
 */
define( 'ABSPATH', __DIR__ . '/' );
$plugin = realpath( $argv[1] );
$outdir = rtrim( $argv[2], '/' );
@mkdir( $outdir, 0777, true );

define( 'AK_URL', '' );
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
function get_the_title( $id ) { return 'WBP Jack (Nachbildung)'; }
function remove_query_arg() { return '?'; }
function wc_get_cart_url() { return '/warenkorb/'; }
function get_woocommerce_currency_symbol() { return 'CHF'; }
function wc_get_price_thousand_separator() { return "'"; } // 1.0.27
function wc_get_price_decimal_separator() { return '.'; } // 1.0.27
function wc_get_price_decimals() { return 2; }
function get_option( $k, $d = false ) { return 'ak_testmode' === $k ? 'yes' : $d; }
function get_privacy_policy_url() { return ''; }
class AK_Merkliste { public static function page_url() { return ''; } }
class WC_AJAX { public static function get_endpoint( $e ) { return '/?wc-ajax=' . $e; } }

// --- Nachgebildete Bilder -------------------------------------------------------------------------
const W = 2000;
const H = 600;
function weapon_png( $file, $comp_from, $flip, $vflip ) {
	$im    = imagecreatetruecolor( W, H );
	$white = imagecolorallocate( $im, 255, 255, 255 );
	$gray  = imagecolorallocate( $im, 60, 60, 60 );
	$red   = imagecolorallocate( $im, 180, 30, 30 );
	imagefill( $im, 0, 0, $white );
	$X = function ( $x ) use ( $flip ) { return $flip ? W - 1 - $x : $x; };
	$Y = function ( $y ) use ( $vflip ) { return $vflip ? H - 1 - $y : $y; };
	$box = function ( $x1, $y1, $x2, $y2, $c ) use ( $im, $X, $Y ) {
		imagefilledrectangle( $im, min( $X( $x1 ), $X( $x2 ) ), min( $Y( $y1 ), $Y( $y2 ) ), max( $X( $x1 ), $X( $x2 ) ), max( $Y( $y1 ), $Y( $y2 ) ), $c );
	};
	$box( 150, 200, 500, 330, $gray );   // Schaft
	$box( 500, 180, 1100, 300, $gray );  // Gehäuse
	$box( 600, 300, 680, 420, $gray );   // Magazin
	$box( 1100, 200, 1600, 270, $gray ); // Handschutz
	$box( 1600, 225, 1700, 245, $gray ); // Lauf bis Gewindeschulter (x = 1700)
	$box( $comp_from, 212, 1840, 258, $red ); // Werks-Mündungsteil
	imagepng( $im, $file );
}
function comp_png( $file ) {
	$im = imagecreatetruecolor( 300, 120 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledrectangle( $im, 0, 35, 260, 85, imagecolorallocate( $im, 40, 140, 40 ) );
	imagepng( $im, $file );
}
comp_png( "$outdir/comp.png" );

// Varianten: Werksteil ab x, Spiegelung, Rechteck im Originalbild (vor dem Spiegeln) oder null.
$variants = array(
	'ak'      => array( 1700, false, false, array( 1700, 205, 1845, 265 ) ),
	'pistole' => array( 1655, false, false, array( 1655, 205, 1845, 265 ) ),
	'flip'    => array( 1700, true, false, array( W - 1845, 205, W - 1700, 265 ) ),
	'vflip'   => array( 1700, false, true, array( 1700, H - 265, 1845, H - 205 ) ),
	'alt'     => array( 1655, false, false, null ),
);

class AK_Data {
	public static function prime_items( $ids ) { return 0; } // 1.0.26
	public static function check_time() {} // 1.0.26
	public static $w;
	const SLOTS  = array( 'muendung' => 1, 'unten' => 1, 'seite' => 1, 'vorne' => 1, 'schaft' => 1, 'griff' => 1 );
	const GROUPS = array( 'muendungsaufsatz' => array( 'muendung', 'Mündungsaufsatz', 2 ) );
	const MAG_GAP = 5;
	const MAG_TOL = 10;
	public static function note_visit() {}
	public static function matchable( $list ) { return array_values( (array) $list ); }
	public static function options_for_weapon( $w ) {
		return array( 'optics' => array(), 'optic_mags' => array(), 'mounts' => array(), 'magnifiers' => array(), 'mag_mounts' => array(),
			'parts' => array( 'muendungsaufsatz' => array( 201 ) ), 'slots' => array(), 'adapters' => array() );
	}
	public static function item_payload( $id ) { return $GLOBALS['items'][ $id ]; }
	public static function sellable( $id ) { return true; } // 1.0.24 (H14): Waffe mit Preis
	public static function weapon_slot( $w, $slot ) { return 'muendung' === $slot ? array( 'anchor' => self::$w['m'], 'interfaces' => array( '1/2x28' ) ) : null; }
	public static function split( $s ) { return array(); }
	public static function meta( $id, $k, $d = '' ) { return ''; }
	public static function point( $id, $k ) { return null; }
	public static function werks_muendung( $id ) { return self::$w['rect']; }
	public static function werks_griff( $id ) { return null; } // 1.0.23
	public static function angle( $id, $k ) { return 0.0; } // 1.0.23
	public static function available_options( $o ) { return $o; } // 1.0.20 (Ivo F2): alles lieferbar
	public static function weapon_x( $id, $k ) { return 0; }
	public static function weapon_type( $id ) { return 'langwaffe'; }
	public static function platforms( $id ) { return array( 'ak' ); }
	public static function group_slots( $g ) { return array( 'muendung' ); }
}
class AK_Erwerb {
	const KAUF_INFO_PFAD = '/waffenerwerb/'; // Ab 1.0.25.
	public static function kauf_html( $r ) { return ''; }
	public static function for_selection() { return array(); }
	public static function html( $r ) { return '<p class="ak-erwerb-kurz">Test</p>'; }
}
function item( $id, $extra ) {
	$GLOBALS['items'][ $id ] = array_merge(
		array(
			'id' => $id, 'name' => 'Teil ' . $id, 'sku' => '', 'erwerb' => '', 'price' => 100.0, 'priceHtml' => 'CHF 100.00', 'stock' => 'An Lager', 'url' => '#',
			'img' => '', 'imgW' => 0, 'imgH' => 0, 'thumb' => '', 'mmPerPx' => 0.45, 'anchor' => array( 0, 0 ), 'tubeAnchor' => null, 'flip' => false, 'vflip' => false,
			'direct' => false, 'tube' => 0, 'group' => '', 'ifs' => array(), 'outs' => array(), 'hinweis' => '', 'cutout' => false, 'brand' => '', 'ph' => false,
			'short' => '', 'length' => 0, 'axis' => 0, 'axisHeight' => 0, 'mountType' => '',
		),
		$extra
	);
}
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return $p; } } // Ab 1.0.25.
require $plugin . '/includes/class-ak-anfrage.php'; // Ab 1.0.25.
require $plugin . '/includes/class-ak-frontend.php';

$meta = array();
foreach ( $variants as $name => $v ) {
	list( $from, $flip, $vflip, $rect ) = $v;
	weapon_png( "$outdir/waffe-$name.png", $from, $flip, $vflip );
	$m = array( $flip ? W - 1700 : 1700, $vflip ? H - 235 : 235 );
	AK_Data::$w = array( 'm' => $m, 'rect' => $rect );
	$GLOBALS['items'] = array();
	item( 1, array( 'name' => 'WBP Jack (Nachbildung, ' . $name . ')', 'img' => "file://$outdir/waffe-$name.png", 'imgW' => W, 'imgH' => H, 'anchor' => array( $flip ? W - 900 : 900, $vflip ? H - 180 : 180 ), 'flip' => $flip, 'vflip' => $vflip ) );
	item( 201, array( 'name' => 'Kompensator (Nachbildung)', 'img' => "file://$outdir/comp.png", 'imgW' => 300, 'imgH' => 120, 'thumb' => "file://$outdir/comp.png", 'mmPerPx' => 0.3, 'anchor' => array( 0, 60 ), 'tubeAnchor' => array( 260, 60 ), 'group' => 'muendungsaufsatz', 'ifs' => array( '1/2x28' ) ) );
	$html = AK_Frontend::render( 1, 0, array() );
	$page = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' .
		'<link rel="stylesheet" href="file://' . $plugin . '/assets/konfigurator.css"><style>' . $GLOBALS['inline_css'] . '</style></head><body style="font-family:Arial,sans-serif">' .
		$html . '<script src="file://' . ( getenv( 'AK_JQUERY' ) ?: '/usr/share/javascript/jquery/jquery.min.js' ) . '"></script>' .
		'<script>(function($){var o=$.post;$.post=function(u){var d=$.Deferred();if(/ak_erwerb/.test(u)){setTimeout(function(){d.resolve({success:true,data:{html:"<p class=\"ak-erwerb-kurz\">Test</p>",satz:"",sperre:false}});},10);return d.promise();}return o.apply(this,arguments);};})(jQuery);</script>' .
		'<script src="file://' . $plugin . '/assets/konfigurator.js"></script></body></html>';
	file_put_contents( "$outdir/$name.html", $page );
	$meta[ $name ] = array( 'rect' => $rect, 'flip' => $flip, 'vflip' => $vflip );
}
file_put_contents( "$outdir/varianten.json", json_encode( $meta ) );
echo "ok\n";
