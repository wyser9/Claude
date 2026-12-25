<?php
/**
 * Integrationstest Basis / Schiene (ab 1.0.23, Montage-Art «basis»): zweistufige Kette für Optiken wie an der Mündung.
 * Waffe mit eigener Optik-Aufnahme (z.B. M1A) → Basis (Schnittstelle = Aufnahme, Ausgang picatinny) → darauf
 * Rotpunkt direkt, Rotpunkt mit Adapterplatte, Zielfernrohr mit Montage (Ringe) und Magnifier.
 * Prüft: Kompatibilität (Kette, nur über die Basis), Prüfung der Auswahl (validate_selection mit Basis), lieferbar,
 * known_empty bzw. Merker «Auswahl leer» mit und ohne Basis (Sackgassen), Pistole nur Rotpunkte, Waffe mit eigener
 * Schiene braucht keine Basis, Vorschau (data-config: bases je Optik), Knopf auf der Produktseite der Basis.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-basis-test.php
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
function setup( $id, $set ) {
	wp_set_current_user( 1 );
	$r = new WP_REST_Request( 'POST', '/ak/v1/setup' );
	$r->set_param( 'ids', array( $id ) );
	$r->set_param( 'set', $set );
	$r->set_param( 'measure', false );
	$res = rest_do_request( $r );
	wp_set_current_user( 0 );
	return $res;
}
/** Neue Anfrage: bump_cache() wirkt nur einmal je Anfrage, Zwischenspeicher im Prozess leeren. */
function new_request() {
	foreach ( array( 'bumped' => false, 'options_memo' => array(), 'role_memo' => array() ) as $prop => $val ) {
		$r = new ReflectionProperty( 'AK_Data', $prop );
		$r->setAccessible( true );
		$r->setValue( null, $val );
	}
}
/** Auswahl frisch rechnen (wie warm_cache) und den Merker «Auswahl leer» lesen. */
function fresh( $w ) {
	new_request();
	AK_Data::bump_cache();
	new_request();
	$o = AK_Data::options_for_weapon( $w, false );
	AK_Data::release( $w );
	return $o;
}
function known_empty( $w ) {
	$map = AK_Data::known_empty_map( array( $w ) );
	return $map[ $w ];
}
function err( $r ) {
	return is_wp_error( $r ) ? $r->get_error_code() : $r;
}
$created = array();
function product( $name, $set, $price = '100' ) {
	global $created, $img;
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( $price );
	$p->set_image_id( $img );
	$p->set_stock_status( 'instock' );
	$id        = $p->save();
	$created[] = $id;
	setup( $id, array_merge( array( 'p1' => '10,50', 'p2' => '410,50', 'ref_mm' => '100', 'anchor' => '200,100' ), $set ) );
	return $id;
}

wp_set_current_user( 1 );
$img = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'ak-test-basis', 'post_mime_type' => 'image/png' ) );
update_post_meta( $img, '_wp_attached_file', 'ak-test-basis.png' );
update_post_meta( $img, '_wp_attachment_metadata', array( 'width' => 420, 'height' => 200, 'file' => 'ak-test-basis.png' ) );

// Schnittstellen nur für diesen Test, damit keine anderen Teile der Testumgebung passen (ausser über picatinny).
$IF  = 'ak-test-m1a';
$FP  = 'ak-test-fp';
$w   = product( 'AAA Testwaffe M1A Basis', array( 'role' => 'waffe', 'p2' => '1900,50', 'ref_mm' => '1100', 'anchor' => '900,100', 'schnittstelle' => $IF, 'waffenart' => 'langwaffe', 'kaliber' => '7.62x51' ) );
$pw  = product( 'AAA Testpistole Basis', array( 'role' => 'waffe', 'ref_mm' => '200', 'schnittstelle' => $IF, 'waffenart' => 'pistole', 'kaliber' => '9mm' ) );
$rw  = product( 'AAA Testwaffe mit eigener Schiene', array( 'role' => 'waffe', 'p2' => '1900,50', 'ref_mm' => '1000', 'anchor' => '900,100', 'schnittstelle' => 'picatinny', 'waffenart' => 'langwaffe' ) );
// Teile: Zielfernrohr 31.7 mm, Ringmontage 31.7 mm (Mass nur für diesen Test) auf picatinny, Rotpunkt direkt picatinny, Rotpunkt mit Footprint
// und Adapterplatte picatinny → Footprint, Magnifier mit Halterung picatinny.
$zf    = product( 'AAA Test-Zielfernrohr 31.7', array( 'role' => 'optik', 'mittelrohr' => '31.7', 'direkt' => false ) );
$ring  = product( 'AAA Test-Ringmontage 31.7', array( 'role' => 'montage', 'mittelrohr' => '31.7', 'schnittstelle' => 'picatinny', 'tube_anchor' => '200,40' ) );
$rd    = product( 'AAA Test-Rotpunkt Picatinny', array( 'role' => 'optik', 'direkt' => true, 'schnittstelle' => 'picatinny', 'achshoehe' => '39' ) );
$rdfp  = product( 'AAA Test-Rotpunkt Footprint', array( 'role' => 'optik', 'direkt' => true, 'schnittstelle' => $FP ) );
$plate = product( 'AAA Test-Adapterplatte', array( 'role' => 'montage', 'montage_art' => 'footprint', 'schnittstelle' => 'picatinny', 'ausgang' => $FP, 'tube_anchor' => '200,80' ) );
$mag   = product( 'AAA Test-Magnifier', array( 'role' => 'magnifier', 'direkt' => true, 'schnittstelle' => 'picatinny', 'achshoehe' => '39' ) );

// --- Ohne Basis: Sackgasse -------------------------------------------------------------------------
$o = fresh( $w );
check( 'ohne Basis: keine Optik', array_keys( $o['optics'] ), array() );
check( 'ohne Basis: Merker «Auswahl leer»', known_empty( $w ), true );
check( 'ohne Basis: bases leer', $o['bases'], array() );

// --- Basis anlegen ----------------------------------------------------------------------------------
$base = product( 'AAA Test-Basis M1A Picatinny', array( 'role' => 'montage', 'montage_art' => 'basis', 'schnittstelle' => $IF, 'ausgang' => 'picatinny', 'tube_anchor' => '200,70' ) );
check( 'Basis eingerichtet', AK_Data::is_ready( $base ), true );
check( 'Basis: Montage-Art', AK_Data::mount_type( $base ), 'basis' );
$st = setup( $base, array() )->get_data()['results'][0]['state'];
check( 'REST: montage_art basis', $st['montage_art'], 'basis' );
$base_noout = product( 'AAA Test-Basis ohne Ausgang', array( 'role' => 'montage', 'montage_art' => 'basis', 'schnittstelle' => $IF, 'tube_anchor' => '200,70' ) );
check( 'Basis ohne Ausgang: nicht eingerichtet', in_array( 'Ausgang (Schiene der Basis, z.B. picatinny)', AK_Data::missing( $base_noout ), true ), true );

$o = fresh( $w );
check( 'mit Basis: Zielfernrohr über Basis', isset( $o['optics'][ $zf ] ), true );
check( 'mit Basis: Rotpunkt direkt über Basis', isset( $o['optics'][ $rd ] ), true );
check( 'mit Basis: Rotpunkt mit Platte über Basis', isset( $o['optics'][ $rdfp ] ), true );
check( 'optic_bases Zielfernrohr', $o['optic_bases'][ $zf ] ?? null, array( $base ) );
check( 'bases', in_array( $base, $o['bases'], true ) && ! in_array( $base_noout, $o['bases'], true ), true );
check( 'via: Ringmontage für ZF', $o['via'][ $base ]['optics'][ $zf ] ?? null, array( $ring ) );
check( 'via: Rotpunkt direkt (ohne Montage)', $o['via'][ $base ]['optics'][ $rd ] ?? null, array() );
check( 'via: Platte für Footprint-Rotpunkt', $o['via'][ $base ]['optics'][ $rdfp ] ?? null, array( $plate ) );
check( 'via: Magnifier hinter Rotpunkt', in_array( $mag, $o['via'][ $base ]['optic_mags'][ $rd ] ?? array(), true ), true );
check( 'Basis nicht als Ringmontage', in_array( $base, $o['via'][ $base ]['optics'][ $zf ], true ), false );
check( 'mounts enthält Ring und Platte', in_array( $ring, $o['mounts'], true ) && in_array( $plate, $o['mounts'], true ), true );
check( 'mit Basis: keine Sackgasse mehr (Merker)', known_empty( $w ), false );
check( 'Knopf Produktseite: Basis passt zur Waffe', AK_Frontend::part_fits_weapon( $w, $base ), true );
check( 'Knopf Produktseite: Magnifier über Basis', AK_Frontend::part_fits_weapon( $w, $mag ), true );

// --- Prüfung der Auswahl (Warenkorb) ----------------------------------------------------------------
check( 'ZF ohne Basis → Basis verlangt', err( AK_Data::validate_selection( $w, $zf, $ring ) ), 'ak_basis' );
check( 'ZF mit Basis und Ring → ok', err( AK_Data::validate_selection( $w, $zf, $ring, array(), array(), 0, 0, $base ) ), true );
check( 'ZF mit Basis ohne Ring → Montage verlangt', err( AK_Data::validate_selection( $w, $zf, 0, array(), array(), 0, 0, $base ) ), 'ak_mount' );
check( 'ZF mit falscher Basis', err( AK_Data::validate_selection( $w, $zf, $ring, array(), array(), 0, 0, $base_noout ) ), 'ak_basis' );
check( 'Rotpunkt direkt auf Basis → ok', err( AK_Data::validate_selection( $w, $rd, 0, array(), array(), 0, 0, $base ) ), true );
check( 'Rotpunkt direkt auf Basis mit Ring → Fehler', err( AK_Data::validate_selection( $w, $rd, $ring, array(), array(), 0, 0, $base ) ), 'ak_mount' );
check( 'Footprint-Rotpunkt mit Platte auf Basis → ok', err( AK_Data::validate_selection( $w, $rdfp, $plate, array(), array(), 0, 0, $base ) ), true );
check( 'Rotpunkt + Magnifier auf Basis → ok', err( AK_Data::validate_selection( $w, $rd, 0, array(), array(), $mag, 0, $base ) ), true );
check( 'Basis ohne Optik → Fehler', err( AK_Data::validate_selection( $w, 0, 0, array(), array(), 0, 0, $base ) ), 'ak_basis' );

// --- Waffe mit eigener Schiene: keine Basis nötig -----------------------------------------------------
$o = fresh( $rw );
check( 'eigene Schiene: ZF direkt', $o['optics'][ $zf ] ?? null, array( $ring ) );
check( 'eigene Schiene: keine optic_bases für ZF', isset( $o['optic_bases'][ $zf ] ), false );
check( 'eigene Schiene: Basis passt nicht (Aufnahme fehlt)', in_array( $base, $o['bases'], true ), false );
check( 'eigene Schiene: Basis abgelehnt', err( AK_Data::validate_selection( $rw, $zf, $ring, array(), array(), 0, 0, $base ) ), 'ak_basis' );
check( 'eigene Schiene: wie bisher ok', err( AK_Data::validate_selection( $rw, $zf, $ring ) ), true );

// --- Pistole: nur Rotpunkte, auch über die Basis -------------------------------------------------------
$o = fresh( $pw );
check( 'Pistole: kein ZF über Basis', isset( $o['optics'][ $zf ] ), false );
check( 'Pistole: Rotpunkt über Basis', ( $o['optic_bases'][ $rd ] ?? null ) === array( $base ), true );
check( 'Pistole: kein Magnifier', $o['via'][ $base ]['optic_mags'] ?? array(), array() );

// --- Lieferbar: Basis nicht lieferbar → Optiken über diese Basis fallen weg ------------------------------
$bp = wc_get_product( $base );
$bp->set_stock_status( 'outofstock' );
$bp->save();
new_request();
$o = AK_Data::options_for_weapon( $w, false );
$a = AK_Data::available_options( $o );
check( 'Basis nicht lieferbar: ZF nicht angeboten', isset( $a['optics'][ $zf ] ), false );
check( 'Basis nicht lieferbar: Warenkorb-Prüfung', err( AK_Data::validate_selection( $w, $zf, $ring, array(), array(), 0, 0, $base ) ), 'ak_stock' );
check( 'Basis nicht lieferbar: Render «nicht lieferbar»', false !== strpos( AK_Frontend::render( $w, 0, array() ), 'zurzeit kein passendes Zubehör lieferbar' ), true );
check( 'Lager zählt nicht für Sackgasse (Merker bleibt)', known_empty( $w ), false );
$bp->set_stock_status( 'instock' );
$bp->save();
new_request();
// Ring nicht lieferbar: ZF fällt weg, Rotpunkt auf der Basis bleibt.
$rp = wc_get_product( $ring );
$rp->set_stock_status( 'outofstock' );
$rp->save();
new_request();
$a = AK_Data::available_options( AK_Data::options_for_weapon( $w, false ) );
check( 'Ring nicht lieferbar: ZF weg', isset( $a['optics'][ $zf ] ), false );
check( 'Ring nicht lieferbar: Rotpunkt bleibt (über Basis)', ( $a['optic_bases'][ $rd ] ?? null ) === array( $base ) && isset( $a['optics'][ $rd ] ), true );
$rp->set_stock_status( 'instock' );
$rp->save();
new_request();

// --- Vorschau: data-config -------------------------------------------------------------------------------
wp_set_current_user( 1 );
$html = AK_Frontend::render( $w, 0, array() );
// 1.0.27: Daten als <script type="application/json" class="ak-config"> statt Attribut data-config.
preg_match( '#<script type="application/json" class="ak-config">(.*?)</script>#s', $html, $m );
$cfg = json_decode( $m[1] ?? '', true );
$byid = array();
foreach ( $cfg['optics'] ?? array() as $it ) {
	$byid[ $it['id'] ] = $it;
}
check( 'data-config: bases enthält die Basis', in_array( $base, array_column( $cfg['bases'] ?? array(), 'id' ), true ), true );
check( 'data-config: ZF.bases', array( $byid[ $zf ]['bases'][0]['id'] ?? 0, $byid[ $zf ]['bases'][0]['mounts'] ?? null ), array( $base, array( $ring ) ) );
check( 'data-config: Rotpunkt.bases Magnifier', in_array( $mag, $byid[ $rd ]['bases'][0]['mags'] ?? array(), true ), true );
check( 'data-config: Magnifier-Payload vorhanden', in_array( $mag, array_column( $cfg['mags'] ?? array(), 'id' ), true ), true );
check( 'data-config: Basis Ausgang', ( array_values( array_filter( $cfg['bases'], function ( $b ) use ( $base ) { return $b['id'] === $base; } ) )[0]['outs'] ?? null ), array( 'picatinny' ) );
// Teilen-Link / ?teil=Basis: Waffe gilt als passend.
check( 'resolve_part Basis', AK_Frontend::resolve_part( $w, $base ), $base );

// --- Basis in den Papierkorb: wieder Sackgasse -------------------------------------------------------------
wp_trash_post( $base );
fresh( $w );
check( 'Basis im Papierkorb: wieder Sackgasse (Merker)', known_empty( $w ), true );
check( 'known_empty_map gleich wie known_empty', AK_Frontend::known_empty( $w ), true );

// Aufräumen.
wp_set_current_user( 1 );
foreach ( array_merge( $created, array( $base ) ) as $id ) {
	wp_delete_post( $id, true );
	delete_option( AK_Data::EMPTY_MARK . $id );
}
wp_delete_post( $img, true );
new_request();
AK_Data::bump_cache();
echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
