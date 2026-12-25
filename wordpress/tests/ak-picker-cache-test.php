<?php
/**
 * Integrationstest Waffenauswahl-Speicher (ab 1.0.20): Merker «Auswahl leer» (ak_emp_last_<id>) und Filter-Speicher
 * (ak_weapons_cache) bleiben aktuell, wenn eine Waffe über /ak/v1/setup ein- oder ausgeblendet wird.
 * Ab 1.0.20 (Ivo F1): Sackgassen bleiben nach Teil-Änderungen (Preis, Lager, Bestellung) und Rollenänderungen anderer
 * Waffen ausgeblendet (letzter bekannter Merker gilt), und solche Änderungen rechnen nicht alle Waffen neu.
 * Ab 1.0.20 (Ivo F2): nicht lieferbare Waffe (outofstock) nicht in der Auswahl, Direktaufruf mit Hinweis und
 * gesperrtem Knopf, nicht lieferbare Teile nicht wählbar, Warenkorb mit klarem Grund.
 * Ab 1.0.22 (Ausfall 14.12.): Sperre beim Neubau der Waffenauswahl (andere Anfragen bekommen den letzten Stand oder
 * einen Hinweis, nie einen zweiten Neubau), Sperre des Vorrechnens, Ivo B1 (Bild in der Mediathek bearbeitet),
 * B2 (ak_cache_ver im Schlüssel), N1 (Teilname ohne HTML-Entity in der Meldung).
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, legt Produkte an und löscht sie):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-picker-cache-test.php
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
add_filter( 'pre_wp_mail', '__return_false' ); // Testbestellung: keine Mails.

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

/** Waffenauswahl wie ein Besucher (nur veröffentlichte Waffen). */
function picker() {
	wp_set_current_user( 0 );
	return AK_Frontend::render_picker( 0 );
}
function listed( $html, $id ) {
	return false !== strpos( $html, 'waffe=' . $id . '"' );
}
/** Karte der Waffe (für Filterwerte). */
function card( $html, $id ) {
	return preg_match( '/<a class="ak-weapon-card" href="[^"]*waffe=' . $id . '"[^>]*>/s', $html, $m ) ? $m[0] : '';
}
function setup( $id, $set ) {
	wp_set_current_user( 1 );
	$r = new WP_REST_Request( 'POST', '/ak/v1/setup' );
	$r->set_param( 'ids', array( $id ) );
	$r->set_param( 'set', $set );
	$r->set_param( 'measure', false );
	$res = rest_do_request( $r );
	wp_set_current_user( 0 );
	return $res->get_status();
}
/** bump_cache() wirkt nur einmal je Anfrage: für den Test wie eine neue Anfrage zurücksetzen. */
function new_request() {
	$r = new ReflectionProperty( 'AK_Data', 'bumped' );
	$r->setAccessible( true );
	$r->setValue( null, false );
}
/** known_empty_map muss für alle Waffen dasselbe sagen wie known_empty je Waffe. */
function same_as_known_empty() {
	$ws  = AK_Frontend::weapons();
	$map = AK_Data::known_empty_map( $ws );
	foreach ( $ws as $w ) {
		if ( $map[ $w ] !== AK_Frontend::known_empty( $w ) ) {
			return $w;
		}
	}
	return true;
}

// --- Testwaffe anlegen -------------------------------------------------------------------------
wp_set_current_user( 1 );
$parent = get_term_by( 'slug', 'waffen', 'product_cat' );
if ( ! $parent ) {
	$t      = wp_insert_term( 'Waffen', 'product_cat', array( 'slug' => 'waffen' ) );
	$parent = get_term( $t['term_id'], 'product_cat' );
}
$cat1 = wp_insert_term( 'AK Testkategorie ' . wp_rand(), 'product_cat', array( 'parent' => $parent->term_id ) );
$cat1 = (int) $cat1['term_id'];
$img  = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'ak-test', 'post_mime_type' => 'image/png' ) );
update_post_meta( $img, '_wp_attached_file', 'ak-test.png' );
$p = new WC_Product_Simple();
$p->set_name( 'AAA Testwaffe Cache' );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$p->set_image_id( $img );
$p->set_category_ids( array( $cat1 ) );
$w = $p->save();

check( 'setup: als Waffe einrichten', setup( $w, array( 'role' => 'waffe', 'p1' => '10,50', 'p2' => '900,50', 'ref_mm' => '500', 'anchor' => '300,40', 'schnittstelle' => 'xyz-test' ) ), 200 );
check( 'eingerichtet', AK_Data::is_ready( $w ), true );
$h = picker();
check( 'eingeblendet (Auswahl noch nicht gerechnet)', listed( $h, $w ), true );
check( 'Filter: Kategorie', false !== strpos( card( $h, $w ), 'data-cat="' . esc_attr( get_term( $cat1 )->name ) . '"' ), true );

// Auswahl rechnen: nichts passt auf «xyz-test» → sicher leer → ausgeblendet.
$o = AK_Data::options_for_weapon( $w, false );
check( 'Auswahl leer', AK_Data::options_empty( $o ), true );
AK_Data::release( $w );
check( 'Merker geschrieben', is_array( get_option( AK_Data::EMPTY_MARK . $w ) ), true );
check( 'leer → ausgeblendet', listed( picker(), $w ), false );
check( 'known_empty_map = known_empty (alle Waffen)', same_as_known_empty(), true );

// Über setup ändern: Eintrag der Waffe wird verworfen (drop_weapon) → Merker weg → wieder eingeblendet.
setup( $w, array( 'schnittstelle' => 'picatinny' ) );
check( 'setup: Merker gelöscht', get_option( AK_Data::EMPTY_MARK . $w ), false );
check( 'nach setup wieder eingeblendet', listed( picker(), $w ), true );
check( 'known_empty_map = known_empty nach setup', same_as_known_empty(), true );

// Über setup ausblenden (nicht mehr eingerichtet) und wieder einblenden.
setup( $w, array( 'ref_mm' => '' ) );
check( 'setup ref_mm leer → ausgeblendet', listed( picker(), $w ), false );
setup( $w, array( 'ref_mm' => '500' ) );
check( 'setup ref_mm 500 → eingeblendet', listed( picker(), $w ), true );

// Wieder leer rechnen, dann ändert sich ein Teil (bump_cache): 1.0.20 (Ivo F1) letzter Merker gilt weiter.
setup( $w, array( 'schnittstelle' => 'xyz-test' ) );
AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
check( 'wieder leer → ausgeblendet', listed( picker(), $w ), false );
update_option( 'ak_cache_ver', AK_Data::cache_version() + 1, false ); // Teil geändert (bump_cache in einer anderen Anfrage).
check( 'F1: nach bump_cache weiter ausgeblendet (letzter Merker gilt)', listed( picker(), $w ), false );
check( 'F1: known_empty (Produktseite) gleich', AK_Frontend::known_empty( $w ), true );
check( 'known_empty_map = known_empty nach bump', same_as_known_empty(), true );
$missing = array();
AK_Data::known_empty_map( AK_Frontend::weapons(), $missing );
check( 'F1: veraltete Sackgasse wird nachgerechnet (in missing)', in_array( $w, $missing, true ), true );
AK_Data::options_for_weapon( $w, false ); // wie warm_cache
AK_Data::release( $w );
$missing = array();
AK_Data::known_empty_map( array( $w ), $missing );
check( 'F1: nach Nachrechnen aktuell', $missing, array() );

// --- F1: Preis- und Lageränderungen eines Teils, Bestellung, Rollenänderung einer anderen Waffe -------------
$part_id = 0;
foreach ( AK_Data::products_by_role( 'zubehoer' ) as $cand ) {
	$cp = wc_get_product( $cand );
	if ( $cp && $cp->is_type( 'simple' ) && 'instock' === $cp->get_stock_status() && ! $cp->get_manage_stock() ) {
		$part_id = (int) $cand;
		break;
	}
}
check( 'F1: Testteil gefunden', $part_id > 0, true );
$pp        = wc_get_product( $part_id );
$old_price = $pp->get_regular_price();
$ver       = AK_Data::cache_version();
$pp->set_regular_price( (string) ( (float) $old_price + 7 ) );
$pp->save();
check( 'F1: Teilpreis geändert → keine neue Version (kein Neurechnen aller Waffen)', AK_Data::cache_version(), $ver );
check( 'F1: Teilpreis geändert → Sackgasse bleibt ausgeblendet', listed( picker(), $w ), false );
new_request();
$pp = wc_get_product( $part_id );
$pp->set_regular_price( '' );
$pp->save();
check( 'F1: Preis leer (nicht mehr kaufbar) → neue Version', AK_Data::cache_version(), $ver + 1 );
check( 'F1: Preis leer → Sackgasse bleibt ausgeblendet', listed( picker(), $w ), false );
check( 'F1: Preis leer → Teil nicht mehr in der Liste der Rolle', in_array( $part_id, AK_Data::products_by_role( 'zubehoer' ), true ), false );
new_request();
$pp = wc_get_product( $part_id );
$pp->set_regular_price( $old_price );
$pp->save();
check( 'F1: Preis wieder gesetzt → neue Version', AK_Data::cache_version(), $ver + 2 );
check( 'F1: Teil wieder in der Liste der Rolle', in_array( $part_id, AK_Data::products_by_role( 'zubehoer' ), true ), true );
new_request();
$ver = AK_Data::cache_version();
$pp  = wc_get_product( $part_id );
$pp->set_stock_status( 'onbackorder' );
$pp->save();
check( 'F1: Teil auf Bestellung → keine neue Version', AK_Data::cache_version(), $ver );

// Bestellung: letztes Stück verkauft → Teil nicht vorrätig.
$pp = wc_get_product( $part_id );
$pp->set_manage_stock( true );
$pp->set_stock_quantity( 1 );
$pp->set_backorders( 'no' );
$pp->save();
$order = wc_create_order();
$order->add_product( wc_get_product( $part_id ), 1 );
$order->calculate_totals();
$order->save();
wc_reduce_stock_levels( $order->get_id() );
$pp = wc_get_product( $part_id );
check( 'F1: Bestellung → Teil nicht vorrätig', $pp->get_stock_status(), 'outofstock' );
check( 'F1: Bestellung → keine neue Version (kein Neurechnen aller Waffen)', AK_Data::cache_version(), $ver );
check( 'F1: Bestellung → Sackgasse bleibt ausgeblendet', listed( picker(), $w ), false );
check( 'F1: Bestellung → Teil nicht lieferbar', AK_Data::orderable( $part_id ), false );
$order->delete( true );
$pp = wc_get_product( $part_id );
$pp->set_manage_stock( false );
$pp->set_stock_status( 'instock' );
$pp->save();
check( 'F1: Teil wieder an Lager → keine neue Version', AK_Data::cache_version(), $ver );

// Rolle einer anderen Waffe entfernen und wieder setzen: betrifft nur diese Waffe.
$other = 0;
foreach ( AK_Frontend::weapons() as $cand ) {
	if ( $cand !== $w && AK_Data::orderable( $cand ) ) {
		$other = (int) $cand;
		break;
	}
}
setup( $other, array( 'role' => '' ) );
check( 'F1: Rolle einer anderen Waffe leer → keine neue Version', AK_Data::cache_version(), $ver );
$h = picker();
check( 'F1: … Waffe weg, Sackgasse bleibt ausgeblendet', array( listed( $h, $other ), listed( $h, $w ) ), array( false, false ) );
setup( $other, array( 'role' => 'waffe' ) );
check( 'F1: Rolle wieder «waffe» → keine neue Version', AK_Data::cache_version(), $ver );
$h = picker();
check( 'F1: … Waffe wieder da, Sackgasse bleibt ausgeblendet', array( listed( $h, $other ), listed( $h, $w ) ), array( true, false ) );

// --- F2: nicht lieferbare Waffe und Teile ----------------------------------------------------------------
setup( $w, array( 'schnittstelle' => 'picatinny' ) );
$o = AK_Data::options_for_weapon( $w, false );
AK_Data::release( $w );
check( 'F2: Testwaffe hat Auswahl (picatinny)', AK_Data::options_empty( $o ), false );
check( 'F2: an Lager → in der Auswahl', listed( picker(), $w ), true );
$pw = wc_get_product( $w );
$pw->set_stock_status( 'outofstock' );
$pw->save();
check( 'F2: nicht vorrätig → nicht in der Waffenauswahl', listed( picker(), $w ), false );
wp_set_current_user( 0 );
$html = AK_Frontend::render( $w, 0, array() );
// 1.0.27: Daten als <script type="application/json" class="ak-config"> statt Attribut data-config.
preg_match( '#<script type="application/json" class="ak-config">(.*?)</script>#s', $html, $m );
$cfg = json_decode( $m[1] ?? '', true );
check( 'F2: Direktaufruf zeigt «Zurzeit nicht lieferbar»', false !== strpos( $html, 'Zurzeit nicht lieferbar' ), true );
check( 'F2: Waffe im Konfigurator «Nicht lieferbar» (nicht «An Lager»)', array( $cfg['weapon']['stock'] ?? '', $cfg['weapon']['lager'] ?? '' ), array( 'Nicht lieferbar', 'outofstock' ) );
check( 'F2: kein Storno-Satz für nicht lieferbare Waffe', $cfg['bestellText'] ?? null, '' );
$first = $o['parts'] ? reset( $o['parts'] )[0] : 0;
$opt   = $first ? 0 : array_key_first( $o['optics'] );
$grp   = $first ? array( AK_Data::group( $first ) => $first ) : array();
$mnt   = $opt && $o['optics'][ $opt ] ? $o['optics'][ $opt ][0] : 0;
$r     = AK_Data::validate_selection( $w, $opt, $mnt, $grp );
check( 'F2: Warenkorb: Waffe nicht lieferbar mit Grund', is_wp_error( $r ) ? $r->get_error_code() . ' ' . $r->get_error_message() : $r, 'ak_stock Diese Waffe ist zurzeit nicht lieferbar.' );
check( 'F2: Knopf im JavaScript gesperrt mit Grund', false !== strpos( file_get_contents( AK_DIR . 'assets/konfigurator.js' ), "why = 'Zurzeit nicht lieferbar: Diese Waffe können wir im Moment nicht bestellen.';" ), true );
$pw = wc_get_product( $w );
$pw->set_stock_status( 'onbackorder' );
$pw->save();
check( 'F2: auf Bestellung → wieder in der Auswahl', listed( picker(), $w ), true );
check( 'F2: auf Bestellung → Text und Storno', array( AK_Data::item_payload( $w )['stock'], AK_Frontend::backorder_text( array( AK_Data::item_payload( $w ) ) ) ), array( 'Lieferbar auf Bestellung', AK_Frontend::STORNO ) );
$pw = wc_get_product( $w );
$pw->set_stock_status( 'instock' );
$pw->save();
check( 'F2: Validierung ok, wenn alles lieferbar', AK_Data::validate_selection( $w, $opt, $mnt, $grp ), true );

// Teil nicht vorrätig: bleibt in der gespeicherten Auswahl, wird aber nicht angeboten.
$tid = $first ? $first : $opt;
$tp  = wc_get_product( $tid );
$ver = AK_Data::cache_version();
$tp->set_stock_status( 'outofstock' );
$tp->save();
check( 'F2: Teil nicht vorrätig → keine neue Version', AK_Data::cache_version(), $ver );
$avail = AK_Data::available_options( AK_Data::options_for_weapon( $w ) );
AK_Data::release( $w );
$in    = isset( $avail['optics'][ $tid ] ) || in_array( $tid, array_merge( array(), ...array_values( $avail['parts'] ) ), true );
check( 'F2: nicht vorrätiges Teil nicht wählbar', $in, false );
$r = AK_Data::validate_selection( $w, $opt, $mnt, $grp );
check( 'F2: Warenkorb: Teil nicht lieferbar mit Grund', is_wp_error( $r ) ? $r->get_error_code() : $r, 'ak_stock' );
$tp = wc_get_product( $tid );
$tp->set_stock_status( 'instock' );
$tp->save();
$avail = AK_Data::available_options( AK_Data::options_for_weapon( $w ) );
AK_Data::release( $w );
check( 'F2: wieder an Lager → wählbar', isset( $avail['optics'][ $tid ] ) || in_array( $tid, array_merge( array(), ...array_values( $avail['parts'] ) ), true ), true );
setup( $w, array( 'schnittstelle' => 'xyz-test' ) );

// Filter-Speicher: andere Kategorie an der Waffe (Fingerabdruck) und Umbenennen des Begriffs (Version).
$cat2 = wp_insert_term( 'AK Testkategorie B ' . wp_rand(), 'product_cat', array( 'parent' => $parent->term_id ) );
$cat2 = (int) $cat2['term_id'];
wp_set_object_terms( $w, array( $cat2 ), 'product_cat' );
$h = picker();
check( 'Kategorie gewechselt → neuer Filterwert', false !== strpos( card( $h, $w ), 'data-cat="' . esc_attr( get_term( $cat2 )->name ) . '"' ), true );
$ver = AK_Frontend::weapons_cache_version();
wp_update_term( $cat2, 'product_cat', array( 'name' => 'AK Umbenannt ' . $cat2 ) );
check( 'Umbenennen erhöht Version', AK_Frontend::weapons_cache_version(), $ver + 1 );
check( 'Umbenennen → neuer Name im Filter', false !== strpos( card( picker(), $w ), 'data-cat="AK Umbenannt ' . $cat2 . '"' ), true );
$idx = get_option( 'ak_weapons_cache' );
check( 'Filter-Speicher gefüllt', isset( $idx['f'][ $w ]['f']['cat'] ), true );

// Filter aus dem Speicher = frisch gerechnet (alle Waffen).
$ws    = AK_Frontend::weapons();
$cache = AK_Frontend::facets_for( $ws );
$diff  = 0;
foreach ( $ws as $x ) {
	if ( AK_Frontend::weapon_facets( $x ) !== $cache[ $x ] ) {
		$diff++;
	}
}
check( 'Filter-Speicher = weapon_facets für alle Waffen', $diff, 0 );

// --- 1.0.22: Sperren, letzter Stand, B1, B2, N1 ---------------------------------------------------
$L = 'ak_lock_test_' . wp_rand();
check( '1.0.22 Sperre: erste erhält', AK_Data::try_lock( $L, 60 ), true );
check( '1.0.22 Sperre: zweite nicht', AK_Data::try_lock( $L, 60 ), false );
AK_Data::release_lock( $L );
check( '1.0.22 Sperre: nach Freigabe wieder', AK_Data::try_lock( $L, 60 ), true );
$wpdb->update( $wpdb->options, array( 'option_value' => (string) ( time() - 100 ) ), array( 'option_name' => $L ) );
check( '1.0.22 Sperre: verwaiste wird übernommen', AK_Data::try_lock( $L, 60 ), true );
check( '1.0.22 Sperre: danach wieder belegt', AK_Data::try_lock( $L, 60 ), false );
AK_Data::release_lock( $L );

$PL   = AK_Frontend::picker_lock( 'g' );
picker(); // gültiger Stand
$name = wc_get_product( $w )->get_name();
$pw   = wc_get_product( $w );
$pw->set_name( $name . ' Neu' );
$pw->save();
check( '1.0.22: Name geändert → Speicher veraltet', AK_Frontend::cached_picker( 'g' ), null );
$t0 = get_option( 'ak_picker_html_g' )['t'];
check( '1.0.22: andere Anfrage hält die Sperre', AK_Data::try_lock( $PL, AK_Frontend::PICKER_LOCK_TTL ), true );
$h = picker();
check( '1.0.22: gesperrt → letzter Stand (alter Name)', array( false !== strpos( $h, $name . '<' ), false !== strpos( $h, $name . ' Neu' ) ), array( true, false ) );
check( '1.0.22: gesperrt → kein zweiter Neubau (Speicher unverändert)', get_option( 'ak_picker_html_g' )['t'], $t0 );
check( '1.0.22: letzter Stand nicht in WP Super Cache', defined( 'DONOTCACHEPAGE' ), true );
check( '1.0.22: letzter Stand mit Links der Anfrage', listed( $h, $w ), true );
AK_Frontend::refresh_picker();
check( '1.0.22: Cron rechnet nicht, solange gesperrt', AK_Frontend::cached_picker( 'g' ), null );
AK_Data::release_lock( $PL );
$h = picker();
check( '1.0.22: frei → neu gerechnet (neuer Name)', false !== strpos( $h, $name . ' Neu<' ), true );
check( '1.0.22: Sperre danach frei', AK_Data::try_lock( $PL, 60 ), true );
AK_Data::release_lock( $PL );
delete_option( 'ak_picker_html_g' );
AK_Data::try_lock( $PL, 60 );
check( '1.0.22: noch kein Stand und gesperrt → Hinweis statt Neubau', array( false !== strpos( picker(), 'ak-picker-wait' ), get_option( 'ak_picker_html_g' ) ), array( true, false ) );
AK_Data::release_lock( $PL );
AK_Frontend::refresh_picker();
check( '1.0.22: Cron rechnet, wenn frei und veraltet', null !== AK_Frontend::cached_picker( 'g' ), true );
$t1 = get_option( 'ak_picker_html_g' )['t'];
sleep( 1 );
AK_Frontend::refresh_picker();
check( '1.0.22: Cron rechnet nicht, wenn gültig', get_option( 'ak_picker_html_g' )['t'], $t1 );
$pw = wc_get_product( $w );
$pw->set_name( $name );
$pw->save();

// Vorrechnen: nie zwei Etappen gleichzeitig.
wp_clear_scheduled_hook( 'ak_warm_cache' );
AK_Data::try_lock( AK_Data::WARM_LOCK, 60 );
$t   = microtime( true );
AK_Data::warm_cache();
check( '1.0.22: Vorrechnen gesperrt → kehrt sofort zurück', microtime( true ) - $t < 1, true );
check( '1.0.22: Vorrechnen gesperrt → später neu geplant', (bool) wp_next_scheduled( 'ak_warm_cache' ), true );
AK_Data::release_lock( AK_Data::WARM_LOCK );
AK_Data::warm_cache();
check( '1.0.22: Vorrechnen gibt die Sperre frei', AK_Data::try_lock( AK_Data::WARM_LOCK, 60 ), true );
AK_Data::release_lock( AK_Data::WARM_LOCK );

// B1: Bild in der Mediathek bearbeitet (wp_save_image ändert nur Felder am Anhang).
picker();
check( 'B1: Speicher gültig vorher', null !== AK_Frontend::cached_picker( 'g' ), true );
update_post_meta( $img, '_wp_attachment_metadata', array( 'width' => 10, 'height' => 10, 'file' => 'ak-test-e1.png' ) );
check( 'B1: Anhang-Metadaten geändert → Speicher veraltet', AK_Frontend::cached_picker( 'g' ), null );
picker();
update_post_meta( $img, '_wp_attached_file', 'ak-test-e2.png' );
check( 'B1: Anhang-Datei geändert → Speicher veraltet', AK_Frontend::cached_picker( 'g' ), null );

// B2: ak_cache_ver im Schlüssel (steigt bei jedem Versionswechsel, auch Rückstufung und zurück).
picker();
update_option( 'ak_cache_ver', AK_Data::cache_version() + 1, false );
check( 'B2: Cache-Version +1 → Speicher veraltet', AK_Frontend::cached_picker( 'g' ), null );

// N1: Teilname mit «1/2x28» in der Meldung ohne HTML-Entity.
$tp    = wc_get_product( $tid );
$tname = $tp->get_name();
$tp->set_name( 'Test Kompensator 1/2x28 "Spezial"' );
$tp->set_stock_status( 'outofstock' );
$tp->save();
$r = AK_Data::validate_selection( $w, $opt, $mnt, $grp );
check( 'N1: Meldung mit reinem Namen', is_wp_error( $r ) ? $r->get_error_message() : $r, 'Test Kompensator 1/2x28 "Spezial" ist zurzeit nicht lieferbar. Bitte ein anderes Teil wählen.' );
$tp = wc_get_product( $tid );
$tp->set_name( $tname );
$tp->set_stock_status( 'instock' );
$tp->save();

// --- Aufräumen ------------------------------------------------------------------------------------
wp_set_current_user( 1 );
wp_delete_post( $w, true );
wp_delete_post( $img, true );
wp_delete_term( $cat1, 'product_cat' );
wp_delete_term( $cat2, 'product_cat' );

echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n" );
exit( $fail ? 1 : 0 );
