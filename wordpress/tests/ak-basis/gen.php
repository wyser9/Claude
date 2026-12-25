<?php
/**
 * Testseite für die Basis / Schiene (ab 1.0.23, Montage-Art «basis»): rendert AK_Frontend::render() mit Platzhalter-WP
 * und nachgebildeten Bildern (keine Herstellerbilder). Waffe ohne Schiene (Aufnahme «m1a»), Basis blau (Ausgang
 * picatinny), Ringmontage grau, Zielfernrohr grün (Mittelrohr 30), Rotpunkt rot (direkt), Magnifier violett.
 * Auswahl wie AK_Data::compute_options_for_weapon sie für diese Teile liefert (siehe ak-basis-test.php).
 * Aufruf (aus dem Repo-Stamm):
 *   php wordpress/tests/ak-basis/gen.php wordpress/armatum-konfigurator /tmp/akbasis
 *   NODE_PATH=$(npm root -g) node wordpress/tests/ak-basis/check.js /tmp/akbasis [shotdir]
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
function get_the_title( $id ) { return 'Springfield M1A (Nachbildung)'; }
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

// --- Nachgebildete Bilder (alle 0.5 mm/px) ---------------------------------------------------------------
function png( $file, $w, $h, $rgb, $box ) {
	$im = imagecreatetruecolor( $w, $h );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledrectangle( $im, $box[0], $box[1], $box[2], $box[3], imagecolorallocate( $im, $rgb[0], $rgb[1], $rgb[2] ) );
	imagepng( $im, $file );
}
png( "$outdir/waffe.png", 2200, 400, array( 90, 60, 30 ), array( 100, 200, 2100, 260 ) );  // Schaft/Lauf, Oberkante y=200
png( "$outdir/basis.png", 300, 60, array( 30, 60, 200 ), array( 0, 20, 299, 59 ) );        // Basis 20..59, Schiene oben y=20
png( "$outdir/ring.png", 200, 120, array( 120, 120, 120 ), array( 20, 40, 180, 119 ) );    // Ringe, Unterseite y=119, Rohrmitte y=40
png( "$outdir/zf.png", 700, 120, array( 40, 150, 40 ), array( 0, 30, 699, 90 ) );          // Zielfernrohr, Achse y=60
png( "$outdir/rd.png", 120, 100, array( 200, 30, 30 ), array( 10, 10, 110, 99 ) );         // Rotpunkt, Unterseite y=99
png( "$outdir/mag.png", 160, 100, array( 140, 40, 160 ), array( 10, 10, 150, 99 ) );       // Magnifier, Unterseite y=99

const WEAPON = 1, BASE = 10, RING = 20, ZF = 30, RD = 40, MAG = 50, RD2 = 41;

class AK_Data {
	public static function prime_items( $ids ) { return 0; } // 1.0.26
	public static function check_time() {} // 1.0.26
	const SLOTS  = array( 'muendung' => 1, 'unten' => 1, 'seite' => 1, 'vorne' => 1, 'schaft' => 1, 'griff' => 1 );
	const GROUPS = array();
	const MAG_GAP = 10;
	const MAG_TOL = 1.5;
	public static function note_visit() {}
	public static function matchable( $list ) { return array_values( (array) $list ); }
	public static function options_for_weapon( $w ) {
		$via = array(
			'optics'     => array( ZF => array( RING ), RD => array() ),
			'mounts'     => array( RING ),
			'magnifiers' => array( MAG => array() ),
			'mag_mounts' => array(),
			'optic_mags' => array( RD => array( MAG ) ),
		);
		return array(
			'optics' => array( RD2 => array(), ZF => array( RING ), RD => array() ), 'mounts' => array( RING ), 'magnifiers' => array(), 'mag_mounts' => array(), 'optic_mags' => array(),
			'via' => array( BASE => $via ), 'optic_bases' => array( ZF => array( BASE ), RD => array( BASE ) ), 'bases' => empty( $GLOBALS['no_bases'] ) ? array( BASE ) : array(),
			'parts' => array(), 'slots' => array(), 'adapters' => array(),
		);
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
	public static function weapon_type( $id ) { return 'langwaffe'; }
	public static function platforms( $id ) { return array( 'repetierer' ); }
	public static function group_slots( $g ) { return array(); }
	public static function variations( $id ) { return array(); }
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
			'img' => '', 'imgW' => 0, 'imgH' => 0, 'thumb' => '', 'mmPerPx' => 0.5, 'anchor' => array( 0, 0 ), 'tubeAnchor' => null, 'flip' => false, 'vflip' => false,
			'direct' => false, 'tube' => 0, 'group' => '', 'ifs' => array(), 'outs' => array(), 'hinweis' => '', 'cutout' => true, 'brand' => '', 'ph' => false,
			'short' => '', 'length' => 0, 'axis' => 0, 'axisHeight' => 0, 'mountType' => '', 'neigung' => 0,
		),
		$extra
	);
}
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return $p; } } // Ab 1.0.25.
require $plugin . '/includes/class-ak-anfrage.php'; // Ab 1.0.25.
require $plugin . '/includes/class-ak-frontend.php';
$f = function ( $n ) use ( $outdir ) { return "file://$outdir/$n.png"; };
item( WEAPON, array( 'name' => 'Springfield M1A (Nachbildung)', 'img' => $f( 'waffe' ), 'imgW' => 2200, 'imgH' => 400, 'anchor' => array( 1000, 200 ), 'cutout' => false, 'ifs' => array( 'm1a' ) ) );
item( BASE, array( 'name' => 'Basis M1A Picatinny', 'img' => $f( 'basis' ), 'thumb' => $f( 'basis' ), 'imgW' => 300, 'imgH' => 60, 'anchor' => array( 150, 59 ), 'tubeAnchor' => array( 150, 20 ), 'ifs' => array( 'm1a' ), 'outs' => array( 'picatinny' ), 'mountType' => 'basis', 'axisHeight' => 19.5 ) );
item( RING, array( 'name' => 'Ringmontage 30', 'img' => $f( 'ring' ), 'thumb' => $f( 'ring' ), 'imgW' => 200, 'imgH' => 120, 'anchor' => array( 100, 119 ), 'tubeAnchor' => array( 100, 40 ), 'tube' => 30, 'ifs' => array( 'picatinny' ), 'axisHeight' => 39.5 ) );
item( ZF, array( 'name' => 'Zielfernrohr 30', 'img' => $f( 'zf' ), 'thumb' => $f( 'zf' ), 'imgW' => 700, 'imgH' => 120, 'anchor' => array( 350, 60 ), 'tube' => 30 ) );
item( RD, array( 'name' => 'Rotpunkt Picatinny', 'img' => $f( 'rd' ), 'thumb' => $f( 'rd' ), 'imgW' => 120, 'imgH' => 100, 'anchor' => array( 60, 99 ), 'direct' => true, 'ifs' => array( 'picatinny' ), 'axis' => 39, 'length' => 60 ) );
item( RD2, array( 'name' => 'Rotpunkt M1A direkt', 'img' => $f( 'rd' ), 'thumb' => $f( 'rd' ), 'imgW' => 120, 'imgH' => 100, 'anchor' => array( 60, 99 ), 'direct' => true, 'ifs' => array( 'm1a' ), 'axis' => 39, 'length' => 60 ) );
item( MAG, array( 'name' => 'Magnifier', 'img' => $f( 'mag' ), 'thumb' => $f( 'mag' ), 'imgW' => 160, 'imgH' => 100, 'anchor' => array( 80, 99 ), 'direct' => true, 'ifs' => array( 'picatinny' ), 'axis' => 39, 'length' => 80 ) );

// «fehlt»: Basis-Daten fehlen in der Seite (z.B. nicht lieferbar), die Optik verlangt aber eine Basis.
$pages = array( 'basis' => array( 0, array() ), 'teil' => array( BASE, array() ), 'teile' => array( 0, array( RD, BASE, MAG ) ), 'fehlt' => array( 0, array() ) );
foreach ( $pages as $name => $p ) {
	$GLOBALS['no_bases'] = 'fehlt' === $name;
	$html = AK_Frontend::render( WEAPON, $p[0], $p[1] );
	$page = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' .
		'<link rel="stylesheet" href="file://' . $plugin . '/assets/konfigurator.css"><style>' . $GLOBALS['inline_css'] . '</style></head><body style="font-family:Arial,sans-serif">' .
		$html . '<script src="file://' . ( getenv( 'AK_JQUERY' ) ?: '/usr/share/javascript/jquery/jquery.min.js' ) . '"></script>' .
		'<script>(function($){var o=$.post;window.akPosts=[];$.post=function(u,data){var d=$.Deferred();window.akPosts.push({u:u,data:data});if(/ak_erwerb/.test(u)){setTimeout(function(){d.resolve({success:true,data:{html:"<p class=\"ak-erwerb-kurz\">Test</p>",satz:"",sperre:false}});},10);return d.promise();}if(/ak_add_package/.test(u)){setTimeout(function(){d.resolve({success:true,data:{message:"Paket liegt im Warenkorb.",count:3,lines:[]}});},10);return d.promise();}return o.apply(this,arguments);};})(jQuery);</script>' .
		'<script src="file://' . $plugin . '/assets/konfigurator.js"></script></body></html>';
	file_put_contents( "$outdir/$name.html", $page );
}
echo "ok\n";
