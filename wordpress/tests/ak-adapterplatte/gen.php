<?php
/**
 * Testseiten für die Adapterplatte (ab 1.0.24, Viktor 19.12.: Optik schwebt bei Pistolen mit Adapterplatte): rendert
 * AK_Frontend::render() mit Platzhalter-WP und nachgebildeten Bildern (keine Herstellerbilder):
 *  - Pistole 1200×400 px auf Weiss, Schlitten blau (40,40,160), Oberkante y = 150 (Ankerpunkt), 0.2 mm/px.
 *  - Rotpunkt 250×150 px, grün (40,140,40), Unterseite y = 140 (Ankerpunkt), 0.2 mm/px (50 mm lang).
 *  - Platte als Produktfoto wie im Shop: schräges rotes Viereck (180,30,30), Anker unten (y 480), gemessene Oberseite
 *    y 80 = 40 mm über dem Anker, eingetragene Achshöhe 3 mm (_ak_achshoehe). So liefert item_payload() Rohrmitte
 *    3 mm über dem Anker, das Foto reicht aber 40 mm hoch (wie CZ 1091-1420-01, Holosun 78005310/78006409).
 * Varianten: pistole (Pistole, Foto), pistole-flip (Waffe und Optik gespiegelt), pistole-ohne-hoehe (Platte ohne
 * Achshöhe: 3 mm), langwaffe (keine Pistole, Foto bleibt), platzhalter (Langwaffe, Platte mit Bildhinweis winkel).
 * Aufruf (aus dem Repo-Stamm):
 *   php wordpress/tests/ak-adapterplatte/gen.php wordpress/armatum-konfigurator /tmp/akap
 *   NODE_PATH=$(npm root -g) node wordpress/tests/ak-adapterplatte/check.js /tmp/akap [shotdir]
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
function get_the_title( $id ) { return 'Pistole (Nachbildung)'; }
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

const S       = 0.2;  // mm pro Pixel (Waffe, Optik)
const W       = 1200;
const H       = 400;
const TOP     = 150;  // Oberkante Schlitten = Ankerpunkt der Waffe
const AX      = 700;  // x des Ankerpunkts
const PLATE_S = 0.1;  // mm pro Pixel im Plattenfoto (400 px = 40 mm)

function weapon_png( $file, $flip ) {
	$im = imagecreatetruecolor( W, H );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	$blue = imagecolorallocate( $im, 40, 40, 160 );
	$X    = function ( $x ) use ( $flip ) { return $flip ? W - 1 - $x : $x; };
	imagefilledrectangle( $im, min( $X( 200 ), $X( 1100 ) ), TOP, max( $X( 200 ), $X( 1100 ) ), 260, $blue ); // Schlitten
	imagefilledrectangle( $im, min( $X( 300 ), $X( 500 ) ), 260, max( $X( 300 ), $X( 500 ) ), 390, $blue );  // Griff
	imagepng( $im, $file );
}
/** Rotpunkt: grünes Gehäuse 20..230 × 40..140, Unterseite y = 140 (Anker 125,140). */
function optic_png( $file ) {
	$im = imagecreatetruecolor( 250, 150 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledrectangle( $im, 20, 40, 230, 140, imagecolorallocate( $im, 40, 140, 40 ) );
	imagepng( $im, $file );
}
/** Plattenfoto: schräges rotes Viereck (Schrägansicht), Anker unten Mitte 300,480, Oberseite y 80. */
function plate_png( $file ) {
	$im = imagecreatetruecolor( 600, 500 );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledpolygon( $im, array( 120, 480, 420, 480, 520, 80, 220, 80 ), imagecolorallocate( $im, 180, 30, 30 ) );
	imagepng( $im, $file );
}
weapon_png( "$outdir/waffe.png", false );
weapon_png( "$outdir/waffe-flip.png", true );
optic_png( "$outdir/optik.png" );
plate_png( "$outdir/platte.png" );

class AK_Data {
	public static function prime_items( $ids ) { return 0; } // 1.0.26
	public static function check_time() {} // 1.0.26
	public static $pistol = true;
	const SLOTS  = array( 'muendung' => 1, 'unten' => 1 );
	const GROUPS = array();
	const MAG_GAP = 5;
	const MAG_TOL = 10;
	public static function note_visit() {}
	public static function matchable( $list ) { return array_values( (array) $list ); }
	public static function options_for_weapon( $w ) {
		return array( 'optics' => array( 2 => array( 3 ) ), 'optic_mags' => array(), 'mounts' => array( 3 ), 'magnifiers' => array(), 'mag_mounts' => array(),
			'parts' => array(), 'slots' => array(), 'adapters' => array() );
	}
	public static function item_payload( $id ) { return $GLOBALS['items'][ $id ]; }
	public static function sellable( $id ) { return true; } // 1.0.24 (H14): Waffe mit Preis
	public static function weapon_slot( $w, $slot ) { return null; }
	public static function split( $s ) { return array(); }
	public static function meta( $id, $k, $d = '' ) { return ''; }
	public static function point( $id, $k ) { return null; }
	public static function werks_muendung( $id ) { return null; }
	public static function werks_griff( $id ) { return null; }
	public static function angle( $id, $k ) { return 0.0; }
	public static function available_options( $o ) { return $o; }
	public static function weapon_x( $id, $k ) { return null; }
	public static function weapon_type( $id ) { return self::$pistol ? 'pistole' : 'repetierer'; }
	public static function platforms( $id ) { return self::$pistol ? array( 'pistole' ) : array(); }
	public static function group_slots( $g ) { return array(); }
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

// name => array( Pistole, Waffe/Optik gespiegelt, Achshöhe Platte, Platzhalter )
$variants = array(
	'pistole'           => array( true, false, 3.0, false ),
	'pistole-flip'      => array( true, true, 3.0, false ),
	'pistole-ohne-hoehe' => array( true, false, 0.0, false ),
	'langwaffe'         => array( false, false, 3.0, false ),
	'platzhalter'       => array( false, false, 3.0, true ),
);
$meta = array();
foreach ( $variants as $name => $v ) {
	list( $pistol, $flip, $axis, $ph ) = $v;
	AK_Data::$pistol  = $pistol;
	$GLOBALS['items'] = array();
	item( 1, array( 'name' => 'Pistole (Nachbildung, ' . $name . ')', 'img' => "file://$outdir/" . ( $flip ? 'waffe-flip.png' : 'waffe.png' ), 'imgW' => W, 'imgH' => H, 'mmPerPx' => S, 'anchor' => array( $flip ? W - 1 - AX : AX, TOP ), 'flip' => $flip, 'ifs' => array( 'test-or' ) ) );
	item( 2, array( 'name' => 'Rotpunkt (Nachbildung)', 'img' => "file://$outdir/optik.png", 'thumb' => "file://$outdir/optik.png", 'imgW' => 250, 'imgH' => 150, 'mmPerPx' => S, 'anchor' => array( 125, 140 ), 'flip' => $flip, 'direct' => true, 'ifs' => array( 'rmr' ), 'length' => 42 ) );
	// Wie item_payload(): mit Achshöhe von Hand liegt die Rohrmitte (Ausgang) Achshöhe über dem Anker, sonst gemessen (Foto).
	$tube = $axis > 0 ? array( 300, 480 - $axis / PLATE_S ) : array( 300, 80 );
	item( 3, array( 'name' => 'Adapterplatte (Nachbildung)', 'short' => 'Adapterplatte', 'img' => "file://$outdir/platte.png", 'thumb' => "file://$outdir/platte.png", 'imgW' => 600, 'imgH' => 500, 'mmPerPx' => PLATE_S, 'anchor' => array( 300, 480 ), 'tubeAnchor' => $tube, 'ifs' => array( 'test-or' ), 'outs' => array( 'rmr' ), 'length' => 45, 'axis' => $axis, 'axisHeight' => $axis > 0 ? $axis : 40.0, 'mountType' => 'footprint', 'ph' => $ph ) );
	$html = AK_Frontend::render( 1, 0, array() );
	$page = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' .
		'<link rel="stylesheet" href="file://' . $plugin . '/assets/konfigurator.css"><style>' . $GLOBALS['inline_css'] . '</style></head><body style="font-family:Arial,sans-serif">' .
		$html . '<script src="file://' . ( getenv( 'AK_JQUERY' ) ?: '/usr/share/javascript/jquery/jquery.min.js' ) . '"></script>' .
		'<script>(function($){var o=$.post;$.post=function(u){var d=$.Deferred();if(/ak_erwerb/.test(u)){setTimeout(function(){d.resolve({success:true,data:{html:"<p class=\"ak-erwerb-kurz\">Test</p>",satz:"",sperre:false}});},10);return d.promise();}return o.apply(this,arguments);};})(jQuery);</script>' .
		'<script src="file://' . $plugin . '/assets/konfigurator.js"></script></body></html>';
	file_put_contents( "$outdir/$name.html", $page );
	$meta[ $name ] = array( 'pistol' => $pistol, 'flip' => $flip, 'axis' => $axis, 'ph' => $ph );
}
file_put_contents( "$outdir/varianten.json", json_encode( $meta ) );
echo "ok\n";
