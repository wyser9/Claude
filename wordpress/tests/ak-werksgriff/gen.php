<?php
/**
 * Testseiten für den Werksgriff (ab 1.0.23, Feld _ak_werks_griff, Winkel _ak_griff_winkel und _ak_neigung): rendert
 * AK_Frontend::render() mit Platzhalter-WP und nachgebildeten Bildern (keine Herstellerbilder):
 *  - Pistole 1200×600 px auf Weiss, Werks-Griffschale rot (180,30,30) als schräges Viereck (Griffwinkel rund 14°).
 *  - Griff grün (40,140,40): schräg wie die Schale (Bild schon gedreht) oder senkrecht (wird über Neigung gedreht).
 * Varianten: schraeg, neigung (Teil-Feld), winkel (Waffen-Feld), flip (Waffenbild gespiegelt), flipteil (Griffbild
 * gespiegelt + Neigung), vflip (Waffenbild senkrecht gespiegelt), ohne (ohne Feld: nur Information, wie bis 1.0.22).
 * Aufruf (aus dem Repo-Stamm):
 *   php wordpress/tests/ak-werksgriff/gen.php wordpress/armatum-konfigurator /tmp/akwg
 *   NODE_PATH=$(npm root -g) node wordpress/tests/ak-werksgriff/check.js /tmp/akwg [shotdir]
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
function get_the_title( $id ) { return 'Pistole 1911 (Nachbildung)'; }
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
const W = 1200;
const H = 600;
// Werks-Griffschale im ungespiegelten Bild (Mündung rechts): oben 700..820 auf y=300, unten 640..760 auf y=540.
const SHELL = array( array( 700, 300 ), array( 820, 300 ), array( 760, 540 ), array( 640, 540 ) );
const G     = array( 820, 300 ); // Punkt G: Griffaufnahme oben vorne
const TILT  = 14.036; // atan(60/240)
function weapon_png( $file, $flip, $vflip ) {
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
	$box( 300, 150, 1100, 250, $gray ); // Schlitten
	$box( 600, 250, 1000, 300, $gray ); // Rahmen
	$box( 850, 300, 900, 360, $gray );  // Abzugsbügel
	$pts = array();
	foreach ( SHELL as $p ) {
		$pts[] = $X( $p[0] );
		$pts[] = $Y( $p[1] );
	}
	imagefilledpolygon( $im, $pts, $red );
	imagepng( $im, $file );
}
/** Griff schräg wie die Schale, 5 px grösser (Anker = G in Bildkoordinaten 225,10). */
function grip_slanted_png( $file ) {
	$im = imagecreatetruecolor( 260, 280 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledpolygon( $im, array( 95, 5, 230, 5, 170, 255, 30, 255 ), imagecolorallocate( $im, 40, 140, 40 ) );
	imagepng( $im, $file );
}
/** Griff senkrecht (Rechteck 5..160 × 5..285), Anker oben vorne bei 155,10; $flip = Bild gespiegelt gespeichert. */
function grip_upright_png( $file, $flip ) {
	$im = imagecreatetruecolor( 170, 290 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledrectangle( $im, $flip ? 9 : 5, 5, $flip ? 164 : 160, 285, imagecolorallocate( $im, 40, 140, 40 ) );
	imagepng( $im, $file );
}
grip_slanted_png( "$outdir/griff-schraeg.png" );
grip_upright_png( "$outdir/griff-senkrecht.png", false );
grip_upright_png( "$outdir/griff-senkrecht-gespiegelt.png", true );

// Varianten: Waffe flip, vflip, Polygon gesetzt, Griffbild, Griff gespiegelt, Neigung Teil, Winkel Waffe.
$variants = array(
	'schraeg'  => array( false, false, true, 'schraeg', false, 0, 0 ),
	'neigung'  => array( false, false, true, 'senkrecht', false, TILT, 0 ),
	'winkel'   => array( false, false, true, 'senkrecht', false, 0, TILT ),
	'flip'     => array( true, false, true, 'schraeg', false, 0, 0 ),
	'flipteil' => array( false, false, true, 'senkrecht-gespiegelt', true, TILT, 0 ),
	'vflip'    => array( false, true, true, 'schraeg-v', false, 0, 0 ),
	'ohne'     => array( false, false, false, 'senkrecht', false, 0, 0 ),
);
// Für vflip: Waffenbild senkrecht gespiegelt gespeichert, Griff schräg ebenso (Teil auch vflip).
$imv = imagecreatefrompng( "$outdir/griff-schraeg.png" );
imageflip( $imv, IMG_FLIP_VERTICAL );
imagepng( $imv, "$outdir/griff-schraeg-v.png" );

class AK_Data {
	public static function prime_items( $ids ) { return 0; } // 1.0.26
	public static function check_time() {} // 1.0.26
	public static $w;
	const SLOTS  = array( 'muendung' => 1, 'unten' => 1, 'seite' => 1, 'vorne' => 1, 'schaft' => 1, 'griff' => 1 );
	const GROUPS = array( 'griff' => array( 'griff', 'Pistolengriff (beim Abzug)', 2 ) );
	const MAG_GAP = 5;
	const MAG_TOL = 10;
	public static function note_visit() {}
	public static function matchable( $list ) { return array_values( (array) $list ); }
	public static function options_for_weapon( $w ) {
		return array( 'optics' => array(), 'optic_mags' => array(), 'mounts' => array(), 'magnifiers' => array(), 'mag_mounts' => array(),
			'parts' => array( 'griff' => array( 201 ) ), 'slots' => array( 201 => 'griff' ), 'adapters' => array() );
	}
	public static function item_payload( $id ) { return $GLOBALS['items'][ $id ]; }
	public static function sellable( $id ) { return true; } // 1.0.24 (H14): Waffe mit Preis
	public static function weapon_slot( $w, $slot ) { return 'griff' === $slot ? array( 'anchor' => self::$w['g'], 'interfaces' => array( '1911-griff' ) ) : null; }
	public static function split( $s ) { return array(); }
	public static function meta( $id, $k, $d = '' ) { return ''; }
	public static function point( $id, $k ) { return null; }
	public static function werks_muendung( $id ) { return null; }
	public static function werks_griff( $id ) { return self::$w['poly']; }
	public static function angle( $id, $k ) { return 'griff_winkel' === $k ? (float) self::$w['winkel'] : 0.0; }
	public static function available_options( $o ) { return $o; }
	public static function weapon_x( $id, $k ) { return 0; }
	public static function weapon_type( $id ) { return 'pistole'; }
	public static function platforms( $id ) { return array( 'pistole' ); }
	public static function group_slots( $g ) { return array( 'griff' ); }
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
			'img' => '', 'imgW' => 0, 'imgH' => 0, 'thumb' => '', 'mmPerPx' => 0.2, 'anchor' => array( 0, 0 ), 'tubeAnchor' => null, 'flip' => false, 'vflip' => false,
			'direct' => false, 'tube' => 0, 'group' => '', 'ifs' => array(), 'outs' => array(), 'hinweis' => '', 'cutout' => false, 'brand' => '', 'ph' => false,
			'short' => '', 'length' => 0, 'axis' => 0, 'axisHeight' => 0, 'mountType' => '', 'neigung' => 0,
		),
		$extra
	);
}
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return $p; } } // Ab 1.0.25.
require $plugin . '/includes/class-ak-anfrage.php'; // Ab 1.0.25.
require $plugin . '/includes/class-ak-frontend.php';

$meta = array();
foreach ( $variants as $name => $v ) {
	list( $flip, $vflip, $with, $grip, $gflip, $neigung, $winkel ) = $v;
	weapon_png( "$outdir/waffe-$name.png", $flip, $vflip );
	// Punkte im Originalbild (vor dem Spiegeln), wie Ruedi sie im gespeicherten Bild klickt.
	$fx   = function ( $x ) use ( $flip ) { return $flip ? W - 1 - $x : $x; };
	$fy   = function ( $y ) use ( $vflip ) { return $vflip ? H - 1 - $y : $y; };
	$poly = array();
	foreach ( SHELL as $p ) {
		$poly[] = array( $fx( $p[0] ), $fy( $p[1] ) );
	}
	AK_Data::$w = array( 'g' => array( $fx( G[0] ), $fy( G[1] ) ), 'poly' => $with ? $poly : null, 'winkel' => $winkel );
	$GLOBALS['items'] = array();
	item( 1, array( 'name' => 'Pistole 1911 (Nachbildung, ' . $name . ')', 'img' => "file://$outdir/waffe-$name.png", 'imgW' => W, 'imgH' => H, 'anchor' => array( $fx( 700 ), $fy( 150 ) ), 'flip' => $flip, 'vflip' => $vflip ) );
	if ( 'schraeg' === $grip || 'schraeg-v' === $grip ) {
		$g = array( 'img' => "file://$outdir/griff-$grip.png", 'imgW' => 260, 'imgH' => 280, 'anchor' => array( 225, 'schraeg-v' === $grip ? 280 - 10 : 10 ), 'vflip' => 'schraeg-v' === $grip );
	} else {
		$g = array( 'img' => "file://$outdir/griff-$grip.png", 'imgW' => 170, 'imgH' => 290, 'anchor' => array( $gflip ? 170 - 155 : 155, 10 ), 'flip' => $gflip );
	}
	item( 201, array_merge( array( 'name' => 'Griff (Nachbildung)', 'thumb' => $g['img'], 'group' => 'griff', 'ifs' => array( '1911-griff' ), 'neigung' => $neigung ), $g ) );
	$html = AK_Frontend::render( 1, 0, array() );
	$page = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' .
		'<link rel="stylesheet" href="file://' . $plugin . '/assets/konfigurator.css"><style>' . $GLOBALS['inline_css'] . '</style></head><body style="font-family:Arial,sans-serif">' .
		$html . '<script src="file://' . ( getenv( 'AK_JQUERY' ) ?: '/usr/share/javascript/jquery/jquery.min.js' ) . '"></script>' .
		'<script>(function($){var o=$.post;$.post=function(u){var d=$.Deferred();if(/ak_erwerb/.test(u)){setTimeout(function(){d.resolve({success:true,data:{html:"<p class=\"ak-erwerb-kurz\">Test</p>",satz:"",sperre:false}});},10);return d.promise();}return o.apply(this,arguments);};})(jQuery);</script>' .
		'<script src="file://' . $plugin . '/assets/konfigurator.js"></script></body></html>';
	file_put_contents( "$outdir/$name.html", $page );
	$meta[ $name ] = array( 'with' => $with, 'flip' => $flip, 'vflip' => $vflip, 'neigung' => $neigung, 'winkel' => $winkel );
}
file_put_contents( "$outdir/varianten.json", json_encode( $meta ) );
echo "ok\n";
