<?php
/**
 * Integrationstest Handy-Ladezeit (ab 1.0.27):
 *  - img_srcset(): nur proportionale Zwischengrössen (medium_large 768, large 1024) + Original, kleiner als das Original,
 *    Dateinamen relativ zum Ordner des Originals; kleines Bild ohne Zwischengrösse → leer (Original wie bisher).
 *  - item_payload(): imgW/imgH weiter vom Original, priceHtml nur noch, wenn die Anzeige nicht aus den Zahlen entsteht
 *    (kein Preis, «Preis auf Anfrage» per Filter), Aktion mit Streichpreis «reg».
 *  - preload_tag(): <link rel="preload" as="image"> mit gleichen Kandidaten (ganze URLs) und STAGE_SIZES, fetchpriority high.
 *  - config_json(): JSON ohne «<» (kein </script> im Block), Rundlauf json_decode gleich wie die Daten.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte und Bilder an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-ladezeit-test.php
 * Ohne AK_WP_LOAD wird der Test übersprungen.
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = '/konfigurator/';
require $load;
require_once ABSPATH . 'wp-admin/includes/image.php';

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

/** Bild anlegen (GD), als Anhang mit allen Zwischengrössen. */
function make_image( $name, $w, $h, $png = false ) {
	$up   = wp_upload_dir();
	$file = $up['path'] . '/' . $name . ( $png ? '.png' : '.jpg' );
	$im   = imagecreatetruecolor( $w, $h );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
	imagefilledrectangle( $im, (int) ( $w * 0.1 ), (int) ( $h * 0.4 ), (int) ( $w * 0.9 ), (int) ( $h * 0.6 ), imagecolorallocate( $im, 30, 30, 30 ) );
	$png ? imagepng( $im, $file ) : imagejpeg( $im, $file, 85 );
	$id = wp_insert_attachment( array( 'post_mime_type' => $png ? 'image/png' : 'image/jpeg', 'post_title' => $name, 'post_status' => 'inherit' ), $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return $id;
}

$created = array();
$sq      = make_image( 'ak-lz-quadrat-' . wp_rand(), 1600, 1600 );
$wide    = make_image( 'ak-lz-breit-' . wp_rand(), 1200, 478, true );
$small   = make_image( 'ak-lz-klein-' . wp_rand(), 600, 200 );
$created = array( $sq, $wide, $small );

// --- srcset -----------------------------------------------------------------------------------------------------
$src = wp_get_attachment_image_src( $sq, 'full' );
$set = AK_Data::img_srcset( $sq, $src );
$c   = explode( ', ', $set );
check( 'Quadrat: 3 Kandidaten (768, 1024, Original)', count( $c ), 3 );
check( 'Quadrat: Breiten', array_map( function ( $x ) { return (int) substr( strrchr( $x, ' ' ), 1 ); }, $c ), array( 768, 1024, 1600 ) );
check( 'Quadrat: nur Dateinamen (relativ)', 0 === count( array_filter( $c, function ( $x ) { return false !== strpos( $x, '/' ); } ) ), true );
check( 'Quadrat: letzter = Original', explode( ' ', end( $c ) )[0], basename( $src[0] ) );
$meta = wp_get_attachment_metadata( $sq );
check( 'Quadrat: beschnittene woocommerce_thumbnail nicht drin', isset( $meta['sizes']['woocommerce_thumbnail'] ) ? false === strpos( $set, $meta['sizes']['woocommerce_thumbnail']['file'] ) : true, true );
check( 'Quadrat: thumbnail 150 nicht drin', isset( $meta['sizes']['thumbnail'] ) ? false === strpos( $set, $meta['sizes']['thumbnail']['file'] ) : true, true );

$wsrc = wp_get_attachment_image_src( $wide, 'full' );
$wset = AK_Data::img_srcset( $wide, $wsrc );
check( 'Breit (1200×478 PNG): 768, 1024, 1200', array_map( function ( $x ) { return (int) substr( strrchr( $x, ' ' ), 1 ); }, explode( ', ', $wset ) ), array( 768, 1024, 1200 ) );
check( 'Klein (600 px): kein srcset', AK_Data::img_srcset( $small, wp_get_attachment_image_src( $small, 'full' ) ), '' );
$full_set = AK_Data::img_srcset_full( $src[0], $set );
check( 'ganze URLs: alle im Ordner des Originals', 3 === count( array_filter( explode( ', ', $full_set ), function ( $x ) use ( $src ) { return 0 === strpos( $x, dirname( $src[0] ) . '/' ); } ) ), true );

// --- Produkte -----------------------------------------------------------------------------------------------------
function product( $name, $reg, $sale, $img ) {
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( $reg );
	if ( '' !== $sale ) {
		$p->set_sale_price( $sale );
	}
	$p->set_image_id( $img );
	return $p->save();
}
$normal = product( 'AK LZ normal', '1019', '', $sq );
$aktion = product( 'AK LZ Aktion', '1789', '1609', $wide );
$leer   = product( 'AK LZ ohne Preis', '', '', $small );
$anfr   = product( 'AK LZ auf Anfrage', '500', '', $small );
$created_p = array( $normal, $aktion, $leer, $anfr );

$p1 = AK_Data::item_payload( $normal );
check( 'normal: ohne priceHtml', array_key_exists( 'priceHtml', $p1 ), false );
check( 'normal: ohne reg', array_key_exists( 'reg', $p1 ), false );
check( 'normal: price', $p1['price'], 1019.0 );
check( 'normal: imgW/imgH vom Original', array( $p1['imgW'], $p1['imgH'] ), array( 1600, 1600 ) );
check( 'normal: imgSet', $p1['imgSet'], $set );
$p2 = AK_Data::item_payload( $aktion );
check( 'Aktion: reg 1789, price 1609, ohne priceHtml', array( $p2['reg'] ?? null, $p2['price'], array_key_exists( 'priceHtml', $p2 ) ), array( 1789.0, 1609.0, false ) );
$p3 = AK_Data::item_payload( $leer );
check( 'ohne Preis: priceHtml bleibt (wie WooCommerce)', array_key_exists( 'priceHtml', $p3 ) && $p3['priceHtml'] === wc_get_product( $leer )->get_price_html(), true );
check( 'ohne Preis: kein imgSet (Bild klein)', $p3['imgSet'], '' );
$f = function ( $html, $p ) use ( $anfr ) { return $p->get_id() === $anfr ? 'Preis auf Anfrage' : $html; };
add_filter( 'woocommerce_get_price_html', $f, 10, 2 );
$p4 = AK_Data::item_payload( $anfr );
remove_filter( 'woocommerce_get_price_html', $f, 10 );
check( '«Preis auf Anfrage» per Filter: priceHtml bleibt', $p4['priceHtml'] ?? null, 'Preis auf Anfrage' );
// Wrapper eines Staffelpreis-Plugins (wie live): Betrag bleibt drin → kompakte Felder.
$g = function ( $html ) { return '<span class="tiered-pricing-dynamic-price-wrapper">' . $html . '</span>'; };
add_filter( 'woocommerce_get_price_html', $g );
$p5 = AK_Data::item_payload( $aktion );
remove_filter( 'woocommerce_get_price_html', $g );
check( 'Wrapper um den Preis: trotzdem ohne priceHtml', array( array_key_exists( 'priceHtml', $p5 ), $p5['reg'] ?? null ), array( false, 1789.0 ) );

// --- Preload ------------------------------------------------------------------------------------------------------
$tag = AK_Frontend::preload_tag( $normal );
check( 'Preload: rel/as/fetchpriority', (bool) preg_match( '#^<link rel="preload" as="image" href="[^"]+" imagesrcset="[^"]+" imagesizes="[^"]+" fetchpriority="high">#', $tag ), true );
check( 'Preload: gleiche Kandidaten wie JS', false !== strpos( $tag, 'imagesrcset="' . esc_attr( $full_set ) . '"' ), true );
check( 'Preload: sizes = STAGE_SIZES', false !== strpos( $tag, 'imagesizes="' . esc_attr( AK_Frontend::STAGE_SIZES ) . '"' ), true );
check( 'Preload ohne srcset: nur href', (bool) preg_match( '#^<link rel="preload" as="image" href="[^"]+" fetchpriority="high">#', AK_Frontend::preload_tag( $leer ) ), true );

// --- JSON-Block -----------------------------------------------------------------------------------------------------
$data = array( 'name' => 'A </script><script>alert(1)</script> <!-- ü «x»', 'url' => 'https://example.ch/a/b', 'n' => 1.5 );
$js   = AK_Frontend::config_json( $data );
check( 'JSON: kein < im Block', false === strpos( $js, '<' ), true );
check( 'JSON: Rundlauf', json_decode( $js, true ), $data );
check( 'JSON: Schrägstriche ungeschützt', false !== strpos( $js, 'https://example.ch/a/b' ), true );

// Aufräumen.
foreach ( $created_p as $id ) {
	wp_delete_post( $id, true );
}
foreach ( $created as $id ) {
	wp_delete_attachment( $id, true );
}
echo $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n";
exit( $fail ? 1 : 0 );
