<?php
// Nur für die Kommandozeile: im Browser nie ausführen.
if ( 'cli' !== PHP_SAPI ) { http_response_code( 404 ); exit; }
/**
 * Integrationstest mit gemockter bexio-API (verändert die Datenbank – nur in einer Test-Installation ausführen!):
 *   wp eval-file wp-content/plugins/bexio-woocommerce-sync/tests/integration.php
 */
$GLOBALS['bws_requests'] = array();
$GLOBALS['bws_next_id']  = 100;
$GLOBALS["fail"] = 0;
function t( $label, $cond, $extra = '' ) { if ( ! $cond ) { $GLOBALS["fail"]++; echo "FAIL $label $extra\n"; } else { echo "ok   $label\n"; } }
function resp( $data, $code = 200 ) { return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null ); }

add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.bexio.com/' ) ) { return $pre; }
	$path = preg_replace( '#\?.*$#', '', substr( $url, strlen( 'https://api.bexio.com/' ) ) );
	$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
	$GLOBALS['bws_requests'][] = array( $args['method'], $path, $body, $args['headers'] );
	$m = $args['method'];
	if ( ! empty( $GLOBALS['bws_maintenance'] ) ) return resp( array( 'error_code' => 403, 'message' => 'Scheduled maintenance in progress.' ), 403 );
	if ( 'GET' === $m && '3.0/users/me' === $path ) return resp( array( 'id' => 7, 'firstname' => 'Max', 'lastname' => 'Muster', 'email' => 'm@x.ch' ) );
	if ( 'GET' === $m && '3.0/taxes' === $path && false !== strpos( $url, 'pre_tax' ) ) return resp( array( array( 'id' => 21, 'code' => 'VM81', 'name' => 'VM81', 'value' => 8.1 ), array( 'id' => 22, 'code' => 'VM26', 'name' => 'VM26', 'value' => 2.6 ) ) );
	if ( 'GET' === $m && '3.0/accounts' === $path ) return resp( array( array( 'id' => 43, 'account_no' => '3200', 'name' => 'Handelserlös' ), array( 'id' => 42, 'account_no' => '4200', 'name' => 'Einkauf Handelsware' ), array( 'id' => 68, 'account_no' => '6840', 'name' => 'Kommissionen' ), array( 'id' => 105, 'account_no' => '1091', 'name' => 'TWINT' ) ) );
	if ( 'GET' === $m && '3.0/taxes' === $path ) return resp( array( array( 'id' => 11, 'value' => 8.1, 'name' => 'UN81' ), array( 'id' => 12, 'value' => 2.6, 'name' => 'UR26' ), array( 'id' => 14, 'value' => 0, 'name' => 'UN00' ) ) );
	if ( 'GET' === $m && '2.0/country' === $path ) return resp( array( array( 'id' => 1, 'name' => 'Schweiz', 'name_short' => 'CH', 'iso3166_alpha2' => 'CH' ), array( 'id' => 2, 'name' => 'Deutschland', 'name_short' => 'DE', 'iso3166_alpha2' => 'DE' ) ) );
	if ( 'GET' === $m && '3.0/purchase_orders' === $path ) return resp( array( array( 'id' => 501, 'document_nr' => 'LB-00501', 'contact_id' => 900, 'title' => 'Bestellung Arxma' ) ) );
	if ( 'GET' === $m && '3.0/purchase_orders/501' === $path ) return resp( array( 'id' => 501, 'document_nr' => 'LB-00501', 'contact_id' => 900, 'is_valid_from' => '2026-03-01', 'positions' => array( array( 'id' => 1, 'type' => 'KbPositionArticle', 'article_id' => 77, 'text' => 'Adapter', 'amount' => '3', 'unit_price' => '12.50', 'position_total' => '37.50' ) ) ) );
	if ( 'GET' === $m && '2.0/contact/900' === $path && ! empty( $GLOBALS['po_contact_fail'] ) ) return resp( array( 'message' => 'Too many requests' ), 429 );
	if ( 'GET' === $m && '2.0/contact/900' === $path ) return resp( array( 'id' => 900, 'name_1' => 'Arxma', 'name_2' => 'AG' ) );
	if ( 'GET' === $m && '3.0/currencies' === $path ) return resp( array( array( 'id' => 1, 'name' => 'CHF' ), array( 'id' => 2, 'name' => 'EUR' ) ) );
	if ( 'GET' === $m && '2.0/article' === $path ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $qa );
		return resp( array_slice( $GLOBALS['bws_bexio_articles'] ?? array(), (int) ( $qa['offset'] ?? 0 ), isset( $qa['limit'] ) ? (int) $qa['limit'] : null ) );
	}
	if ( 'POST' === $m && '2.0/article/search' === $path ) {
		if ( 'KAPUTT-1' === $body[0]['value'] ) return resp( array( 'message' => 'Serverfehler' ), 400 );
		$known = array( 'EXIST-1' => 55, 'BEXIO-2575' => 2575, 'VIS-TAKEN' => 6001, 'DEL-1' => 1980, 'B240' => 1395 );
		$names = array( 'B240' => 'Modifizierte Hülsen Hornady Lock-N-Load 240 Wby Mag' );
		return resp( isset( $known[ $body[0]['value'] ] ) ? array( array( 'id' => $known[ $body[0]['value'] ], 'intern_code' => $body[0]['value'], 'intern_name' => $names[ $body[0]['value'] ] ?? '' ) ) : array() );
	}
	if ( 'POST' === $m && '2.0/article' === $path ) return resp( array_merge( $body, array( 'id' => ++$GLOBALS['bws_next_id'] ) ) );
	if ( 'POST' === $m && preg_match( '#^2\.0/article/(\d+)$#', $path, $mm ) ) {
		if ( 9404 === (int) $mm[1] ) return resp( array( 'message' => 'not found' ), 404 );
		// Wie das echte bexio: Artikelart ist beim Bearbeiten nicht erlaubt.
		if ( isset( $body['intern_code'] ) && ( ( 'VIS-TAKEN' === $body['intern_code'] && 4327 === (int) $mm[1] ) || ( 'B240' === $body['intern_code'] && 4328 === (int) $mm[1] ) ) ) return resp( array( 'error_code' => 422, 'message' => 'The form could not be saved due to the following errors:', 'errors' => array( 'intern_code: Produktcode bereits in Gebrauch' ) ), 422 );
		if ( isset( $body['article_type_id'] ) ) return resp( array( 'error_code' => 422, 'message' => 'The form could not be saved due to the following errors:', 'errors' => array( 'Widget schema does not include the following field(s): article_type_id' ) ), 422 );
		return resp( array_merge( $body, array( 'id' => (int) $mm[1] ) ) );
	}
	if ( 'POST' === $m && '2.0/contact/search' === $path ) {
		return resp( array_values( array_filter( $GLOBALS['bws_contacts'] ?? array(), function ( $c ) use ( $body ) { return isset( $c[ $body[0]['field'] ] ) && strtolower( (string) $c[ $body[0]['field'] ] ) === strtolower( (string) $body[0]['value'] ); } ) ) );
	}
	if ( 'POST' === $m && preg_match( '#^2\.0/contact/(\d+)$#', $path, $mm ) ) return resp( array_merge( $body, array( 'id' => (int) $mm[1] ) ) );
	if ( 'POST' === $m && '2.0/contact' === $path ) return resp( array_merge( $body, array( 'id' => 500 ) ) );
	if ( 'POST' === $m && '2.0/kb_order/search' === $path ) {
		// bexio "like" = Teilstring-Suche.
		return resp( array_values( array_filter( $GLOBALS['bws_bexio_orders'] ?? array(), function ( $o ) use ( $body ) { return false !== strpos( $o['title'], (string) $body[0]['value'] ); } ) ) );
	}
	if ( 'POST' === $m && '2.0/kb_order' === $path ) {
		$total = 0;
		foreach ( $body['positions'] as $p ) {
			if ( 'KbPositionDiscount' === $p['type'] ) { $total -= (float) $p['value']; } else { $total += (float) $p['amount'] * (float) $p['unit_price']; }
		}
		return resp( array( 'id' => 900, 'document_nr' => 'AU-00001', 'total' => number_format( $total, 2, '.', '' ) ) );
	}
	if ( 'GET' === $m && preg_match( '#^2\.0/article/(\d+)$#', $path, $mm ) ) { foreach ( $GLOBALS['bws_bexio_articles'] ?? array() as $a ) { if ( (int) $a['id'] === (int) $mm[1] ) return resp( $a ); } return resp( array( 'message' => 'not found' ), 404 ); }
	if ( 'GET' === $m && preg_match( '#^2\.0/kb_order/(\d+)$#', $path, $mm ) && isset( $GLOBALS['bws_kb'][ (int) $mm[1] ] ) ) return resp( $GLOBALS['bws_kb'][ (int) $mm[1] ] );
	if ( 'POST' === $m && preg_match( '#^2\.0/kb_order/(\d+)/comment$#', $path, $mm ) ) {
		if ( empty( $body['text'] ) || empty( $body['user_id'] ) || empty( $body['user_name'] ) ) return resp( array( 'message' => 'missing' ), 422 );
		return resp( array_merge( $body, array( 'id' => 1 ) ) );
	}
	if ( 'POST' === $m && '2.0/kb_invoice/search' === $path ) {
		return resp( array_values( array_filter( $GLOBALS['bws_invoices'] ?? array(), function ( $i ) use ( $body ) { return (int) $i['contact_id'] === (int) $body[0]['value']; } ) ) );
	}
	if ( 'POST' === $m && preg_match( '#^2\.0/kb_order/(\d+)/invoice$#', $path, $mm ) ) {
		foreach ( (array) ( $body['positions'] ?? array() ) as $bp ) {
			if ( in_array( $bp['type'], array( 'KbPositionArticle', 'KbPositionCustom' ), true ) && ! isset( $bp['amount'] ) ) return resp( array( 'message' => 'positions: ' . $bp['type'] . '_' . $bp['id'] . ' [amount [Pflichtfeld]]' ), 422 );
		}
	}
	if ( 'POST' === $m && preg_match( '#^2\.0/kb_order/(\d+)/invoice$#', $path, $mm ) ) return resp( array( 'id' => 7000 + (int) $mm[1], 'document_nr' => 'RE-' . $mm[1], 'kb_item_status_id' => 7, 'total' => $GLOBALS['bws_kb'][ (int) $mm[1] ]['total'] ?? '0' ) );
	if ( 'POST' === $m && preg_match( '#^2\.0/kb_invoice/(\d+)/issue$#', $path ) ) return ! empty( $GLOBALS['bws_issue_fail'] ) ? resp( array( 'message' => 'Rechnung kann nicht ausgestellt werden' ), 422 ) : resp( array( 'success' => true ) );
	if ( 'GET' === $m && '3.0/banking/accounts' === $path ) return resp( $GLOBALS['bws_banks'] ?? array( array( 'id' => 3, 'name' => 'Raiffeisen', 'account_id' => 101 ), array( 'id' => 5, 'name' => 'TWINT Durchlauf', 'account_id' => 105 ) ) );
	if ( 'GET' === $m && preg_match( '#^2\.0/kb_invoice/(\d+)$#', $path, $mm ) && isset( $GLOBALS['bws_inv_state'][ (int) $mm[1] ] ) ) return resp( $GLOBALS['bws_inv_state'][ (int) $mm[1] ] );
	if ( 'POST' === $m && preg_match( '#^2\.0/kb_invoice/(\d+)/payment$#', $path, $mm ) ) {
		if ( ! empty( $GLOBALS['bws_pay_fail'] ) ) return resp( array( 'message' => 'Serverfehler' ), 500 );
		if ( ! empty( $GLOBALS['bws_pay_noid'] ) ) return resp( array( 'ok' => true ) );
		if ( isset( $GLOBALS['bws_inv_state'][ (int) $mm[1] ] ) ) { $GLOBALS['bws_inv_state'][ (int) $mm[1] ]['kb_item_status_id'] = 9; $GLOBALS['bws_inv_state'][ (int) $mm[1] ]['total_remaining_payments'] = '0.00'; }
		return resp( array_merge( $body, array( 'id' => 600 + (int) $mm[1] % 100 ) ) );
	}
	if ( 'POST' === $m && '3.0/accounting/manual_entries' === $path && ! empty( $GLOBALS['bws_fee_fail'] ) ) return resp( array( 'message' => 'Fehler' ), (int) $GLOBALS['bws_fee_fail'] );
	if ( 'POST' === $m && '3.0/accounting/manual_entries' === $path ) return resp( array_merge( $body, array( 'id' => ++$GLOBALS['bws_next_id'] ) ) );
	return resp( array( 'message' => 'not mocked ' . $m . ' ' . $path ), 404 );
}, 10, 3 );

// Shop: Schweiz, Preise inkl. MWST, 8.1 % Normalsatz / 2.6 % reduziert.
update_option( 'woocommerce_default_country', 'CH:ZH' );
update_option( 'woocommerce_currency', 'CHF' );
update_option( 'woocommerce_weight_unit', 'kg' );
update_option( 'woocommerce_calc_taxes', 'yes' );
update_option( 'woocommerce_prices_include_tax', 'yes' );
update_option( 'woocommerce_tax_based_on', 'base' );
WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'CH', 'tax_rate' => '8.1', 'tax_rate_name' => 'MWST', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 1, 'tax_rate_class' => '' ) );
WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'CH', 'tax_rate' => '2.6', 'tax_rate_name' => 'MWST red.', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 0, 'tax_rate_class' => 'reduced-rate' ) );

BWS_Settings::save( array( 'api_token' => 'test-token', 'unit_id' => '3', 'stock_id' => '1', 'stock_place_id' => '2', 'price_mode' => 'gross', 'stock_mode' => 'to_bexio' ) );
update_option( 'bws_sales_installed', time() ); // Testumgebung: frisch installiert (sonst Befund «noch nie gelaufen», wenn die Basis-DB älter als 36 h ist).
BWS_Lookup::flush();

// --- Artikel ---
$p1 = new WC_Product_Simple();
$p1->set_props( array( 'name' => 'Kaffeebohnen 1kg', 'sku' => 'KAF-1000', 'regular_price' => '32.50', 'manage_stock' => true, 'stock_quantity' => 20, 'tax_class' => 'reduced-rate', 'weight' => '1' ) );
$p1->save();

$p2 = new WC_Product_Simple();
$p2->set_props( array( 'name' => 'Bestehender Artikel', 'sku' => 'EXIST-1', 'regular_price' => '10' ) );
$p2->save();

$attr = new WC_Product_Attribute();
$attr->set_name( 'Grösse' ); $attr->set_options( array( 'S', 'M' ) ); $attr->set_variation( true ); $attr->set_visible( true );
$var_parent = new WC_Product_Variable();
$var_parent->set_props( array( 'name' => 'T-Shirt', 'sku' => 'TS' ) );
$var_parent->set_attributes( array( $attr ) );
$var_parent->save();
$v = new WC_Product_Variation();
$v->set_props( array( 'parent_id' => $var_parent->get_id(), 'sku' => 'TS-M', 'regular_price' => '25', 'manage_stock' => true, 'stock_quantity' => 5 ) );
$v->set_attributes( array( 'grosse' => 'M', sanitize_title( 'Grösse' ) => 'M' ) );
$v->save();

// Hooks haben Jobs eingeplant?
t( 'Produktänderung plant Job ein', as_has_scheduled_action( 'bws_sync_product', array( $p1->get_id() ), BWS_AS_GROUP ) );
t( 'Variable Eltern werden nicht abgeglichen', null === BWS_Product_Sync::sync( wc_get_product( $var_parent->get_id() ) ) );

$GLOBALS['bws_requests'] = array();
$id1 = BWS_Product_Sync::sync( wc_get_product( $p1->get_id() ) );
$create = array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return '2.0/article' === $r[1]; } ) )[0][2];
t( 'Artikel angelegt', $id1 > 100 );
t( 'Bearer-Token gesendet', 'Bearer test-token' === $GLOBALS['bws_requests'][0][3]['Authorization'] );
t( 'intern_code = SKU', 'KAF-1000' === $create['intern_code'] );
t( 'Steuer 2.6 % gemappt', 12 === $create['tax_income_id'] );
t( 'Lagerbestand gesendet', 20 === $create['stock_nr'] && true === $create['is_stock'] && 1 === $create['stock_id'] && 2 === $create['stock_place_id'] );
t( 'Preis', '32.5' === $create['sale_price'] );
t( 'Gewicht in g (ganze Zahl)', 1000 === $create['weight'], var_export( $create['weight'] ?? null, true ) );
$pw = new WC_Product_Simple(); $pw->set_props( array( 'name' => 'Krumm', 'sku' => 'W-1', 'regular_price' => '1', 'weight' => '0.1545' ) ); $pw->save();
t( 'Gewicht gerundet (154.5 g -> 155)', 155 === BWS_Product_Sync::build_payload( wc_get_product( $pw->get_id() ) )['weight'] );
t( 'Artikel-ID gespeichert', (int) get_post_meta( $p1->get_id(), '_bws_article_id', true ) === $id1 );

$GLOBALS['bws_requests'] = array();
t( 'Bestehender Artikel per SKU gefunden', 55 === BWS_Product_Sync::sync( wc_get_product( $p2->get_id() ) ) );
t( '... und aktualisiert statt neu angelegt', '2.0/article/55' === end( $GLOBALS['bws_requests'] )[1] );

$vid = BWS_Product_Sync::sync( wc_get_product( $v->get_id() ) );
$last = end( $GLOBALS['bws_requests'] )[2];
t( 'Variante als Artikel', $vid > 100 && 'TS-M' === $last['intern_code'] && false !== strpos( $last['intern_name'], 'T-Shirt' ), $last['intern_name'] );
t( 'Steuer 8.1 % für Normalsatz', 11 === $last['tax_income_id'] );

// Lagerbestand ändern -> Hook -> Update mit neuem Bestand.
as_unschedule_all_actions( 'bws_sync_product' );
$rp = new ReflectionProperty( 'BWS_Product_Sync', 'queued' ); $rp->setAccessible( true ); $rp->setValue( null, array() ); // neuer Request
wc_update_product_stock( wc_get_product( $p1->get_id() ), 17 );
t( 'Bestandsänderung plant Job ein', as_has_scheduled_action( 'bws_sync_product', array( $p1->get_id() ), BWS_AS_GROUP ) );
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::run_job( $p1->get_id() );
$upd = end( $GLOBALS['bws_requests'] );
t( 'Bestand per Update übertragen', '2.0/article/' . $id1 === $upd[1] && 17 === $upd[2]['stock_nr'], wp_json_encode( $upd ) );

// --- Bestellung ---
$coupon = new WC_Coupon(); $coupon->set_code( 'rabatt10' ); $coupon->set_discount_type( 'percent' ); $coupon->set_amount( 10 ); $coupon->save();

$order = wc_create_order();
$order->add_product( wc_get_product( $p1->get_id() ), 2 );
$order->add_product( wc_get_product( $v->get_id() ), 1 );
$order->set_address( array( 'first_name' => 'Anna', 'last_name' => 'Beispiel', 'company' => '', 'address_1' => 'Bahnhofstrasse 12a', 'address_2' => '3. Stock', 'postcode' => '8001', 'city' => 'Zürich', 'country' => 'CH', 'email' => 'anna@example.ch', 'phone' => '044 123 45 67' ), 'billing' );
$order->set_address( array( 'first_name' => 'Anna', 'last_name' => 'Beispiel', 'address_1' => 'Seeweg 3', 'postcode' => '6003', 'city' => 'Luzern', 'country' => 'CH' ), 'shipping' );
$ship = new WC_Order_Item_Shipping(); $ship->set_method_title( 'A-Post' ); $ship->set_method_id( 'flat_rate' ); $ship->set_total( 7.40 ); $order->add_item( $ship );
$order->set_payment_method_title( 'TWINT' );
$order->set_customer_note( 'Bitte klingeln' );
$order->calculate_totals();
$order->apply_coupon( 'rabatt10' );
$order->save();

$GLOBALS['bws_requests'] = array();
$order->update_status( 'processing' );
t( 'Statuswechsel plant Bestell-Job ein', as_has_scheduled_action( 'bws_sync_order', array( $order->get_id() ), BWS_AS_GROUP ) );

BWS_Order_Sync::run_job( $order->get_id() );
$order = wc_get_order( $order->get_id() );
$contact = null; $kb = null;
foreach ( $GLOBALS['bws_requests'] as $r ) { if ( '2.0/contact' === $r[1] ) $contact = $r[2]; if ( '2.0/kb_order' === $r[1] ) $kb = $r[2]; }

t( 'Kontakt als Person', 2 === $contact['contact_type_id'] && 'Beispiel' === $contact['name_1'] && 'Anna' === $contact['name_2'] );
t( 'Adresse zerlegt', 'Bahnhofstrasse' === $contact['street_name'] && '12a' === $contact['house_number'] && '3. Stock' === $contact['address_addition'] );
t( 'Land gemappt', 1 === $contact['country_id'] );
t( 'Kontakt E-Mail / Owner', 'anna@example.ch' === $contact['mail'] && 7 === $contact['owner_id'] );

t( 'Auftrag erstellt', 900 === (int) $order->get_meta( '_bws_order_id' ) && 'AU-00001' === $order->get_meta( '_bws_order_nr' ) );
t( 'Auftrag Kontakt/Währung', 500 === $kb['contact_id'] && 1 === $kb['currency_id'] );
t( 'Brutto-Modus', 0 === $kb['mwst_type'] && false === $kb['mwst_is_net'] );
t( 'api_reference', 'woocommerce-' . $order->get_id() === $kb['api_reference'] );
t( 'Lieferadresse abweichend', 1 === $kb['delivery_address_type'] && false !== strpos( $kb['delivery_address_manual'], 'Seeweg 3' ) && ! isset( $kb['delivery_address'] ) );
$types = array_column( $kb['positions'], 'type' );
t( 'Positionstypen', array( 'KbPositionArticle', 'KbPositionArticle', 'KbPositionDiscount', 'KbPositionCustom' ) === $types, implode( ',', $types ) );
t( 'Artikelposition verknüpft', $id1 === $kb['positions'][0]['article_id'] && '2' === $kb['positions'][0]['amount'] && '32.5' === $kb['positions'][0]['unit_price'] && 12 === $kb['positions'][0]['tax_id'], wp_json_encode( $kb['positions'][0] ) );
t( 'Versand mit 8.1 %', 11 === $kb['positions'][3]['tax_id'] );
t( 'Header enthält Zahlungsart', false !== strpos( $kb['header'], 'TWINT' ) && false !== strpos( $kb['header'], 'Bitte klingeln' ) );

$sum = 0;
foreach ( $kb['positions'] as $p ) { $sum += 'KbPositionDiscount' === $p['type'] ? -(float) $p['value'] : (float) $p['amount'] * (float) $p['unit_price']; }
t( 'Summe Positionen = Bestelltotal', abs( $sum - (float) $order->get_total() ) < 0.011, "$sum vs " . $order->get_total() );
$notes = wc_get_order_notes( array( 'order_id' => $order->get_id() ) );
t( 'Bestellnotiz ohne Abweichung', false !== strpos( $notes[0]->content, 'AU-00001' ) && false === strpos( $notes[0]->content, 'Achtung' ), $notes[0]->content );

// Keine doppelte Übertragung.
$GLOBALS['bws_requests'] = array();
$order->update_status( 'completed' );
BWS_Order_Sync::sync( $order );
t( 'Keine Doppelübertragung', ! array_filter( $GLOBALS['bws_requests'], function ( $r ) { return '2.0/kb_order' === $r[1]; } ) );

// Fehlerfall: kein passender Steuersatz.
update_option( 'woocommerce_prices_include_tax', 'no' );
BWS_Settings::save( array( 'price_mode' => 'net' ) );
WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'CH', 'tax_rate' => '19', 'tax_rate_name' => 'X', 'tax_rate_priority' => 1, 'tax_rate_class' => 'zero-rate' ) );
$p3 = new WC_Product_Simple(); $p3->set_props( array( 'name' => 'X', 'sku' => 'X-1', 'regular_price' => '5', 'tax_class' => 'zero-rate' ) ); $p3->save();
try { BWS_Product_Sync::sync( wc_get_product( $p3->get_id() ) ); t( 'Fehler bei unbekanntem Steuersatz', false ); } catch ( BWS_Exception $e ) { t( 'Fehler bei unbekanntem Steuersatz', false !== strpos( $e->getMessage(), '19' ) ); }

// Netto-Auftrag + Firmenkunde.
$o2 = wc_create_order();
$o2->add_product( wc_get_product( $p1->get_id() ), 3 );
$o2->set_address( array( 'company' => 'Muster AG', 'first_name' => 'Peter', 'last_name' => 'Muster', 'address_1' => '12 Rue du Lac', 'postcode' => '1201', 'city' => 'Genève', 'country' => 'CH', 'email' => 'peter@muster.ch' ), 'billing' );
$o2->calculate_totals();
$o2->save();
$GLOBALS['bws_requests'] = array();
BWS_Order_Sync::sync( $o2 );
foreach ( $GLOBALS['bws_requests'] as $r ) { if ( '2.0/contact' === $r[1] ) $contact = $r[2]; if ( '2.0/kb_order' === $r[1] ) $kb = $r[2]; }
t( 'Firmenkontakt', 1 === $contact['contact_type_id'] && 'Muster AG' === $contact['name_1'] && 'Rue du Lac' === $contact['street_name'] && '12' === $contact['house_number'] );
t( 'Netto-Modus', true === $kb['mwst_is_net'] && 0 === $kb['delivery_address_type'] );
$net = 0; foreach ( $kb['positions'] as $p ) { $net += (float) $p['amount'] * (float) $p['unit_price']; }
t( 'Netto-Summe = Total exkl. MWST', abs( $net - ( (float) $o2->get_total() - (float) $o2->get_total_tax() ) ) < 0.011, "$net" );


// --- Bereits vorhandene Aufträge in bexio ---
$mk = function ( $email ) use ( $p1 ) {
	$o = wc_create_order();
	$o->add_product( wc_get_product( $p1->get_id() ), 1 );
	$o->set_address( array( 'first_name' => 'Alt', 'last_name' => 'Kunde', 'address_1' => 'Weg 1', 'postcode' => '8000', 'city' => 'Zürich', 'country' => 'CH', 'email' => $email ), 'billing' );
	$o->calculate_totals();
	$o->save();
	return $o;
};
$old = $mk( 'alt@example.ch' );
$other = $mk( 'neu@example.ch' );
$GLOBALS['bws_bexio_orders'] = array(
	array( 'id' => 4711, 'document_nr' => 'AU-00042', 'title' => $old->get_order_number() . ' Kaffeebohnen Alt Kunde', 'api_reference' => null ),
	array( 'id' => 4712, 'document_nr' => 'AU-00043', 'title' => $other->get_order_number() . '9 andere Bestellung', 'api_reference' => null ),
);
$GLOBALS['bws_requests'] = array();
$linked = BWS_Order_Sync::sync( wc_get_order( $old->get_id() ) );
$old = wc_get_order( $old->get_id() );
$writes = array_filter( $GLOBALS['bws_requests'], function ( $r ) { return in_array( $r[1], array( '2.0/kb_order', '2.0/contact' ), true ); } );
t( 'Bestehender Auftrag gefunden und verknüpft', 4711 === $linked && 4711 === (int) $old->get_meta( '_bws_order_id' ) && 'AU-00042' === $old->get_meta( '_bws_order_nr' ) );
t( 'Kein Auftrag und kein Kontakt angelegt', ! $writes, wp_json_encode( array_values( $writes ) ) );
$n = wc_get_order_notes( array( 'order_id' => $old->get_id() ) );
t( 'Notiz zur Verknüpfung', false !== strpos( $n[0]->content, 'AU-00042' ) && false !== strpos( $n[0]->content, 'kein neuer Auftrag' ), $n[0]->content );

$GLOBALS['bws_requests'] = array();
$new_id = BWS_Order_Sync::sync( wc_get_order( $other->get_id() ) );
t( 'Ähnliche Nummer (…9) zählt nicht als Duplikat -> neuer Auftrag', 900 === $new_id && array_filter( $GLOBALS['bws_requests'], function ( $r ) { return '2.0/kb_order' === $r[1]; } ) );

// Statuswechsel einer alten, bereits verknüpften Bestellung -> kein Job.
as_unschedule_all_actions( 'bws_sync_order' );
$old->update_status( 'completed' );
t( 'Statuswechsel verknüpfter Bestellung plant nichts ein', ! as_has_scheduled_action( 'bws_sync_order', array( $old->get_id() ), BWS_AS_GROUP ) );

// Titel ohne Präfix = nur Bestellnummer.
BWS_Settings::save( array( 'order_title_prefix' => '' ) );
t( 'Titel ohne Präfix', (string) $other->get_order_number() === BWS_Order_Sync::title( $other ) );
BWS_Settings::save( array( 'order_title_prefix' => 'WooCommerce Bestellung' ) );

// Suche schlägt fehl -> nichts anlegen.
$fail_search = function ( $pre, $args, $url ) { return false !== strpos( $url, 'kb_order/search' ) ? resp( array( 'message' => 'kaputt' ), 400 ) : $pre; };
add_filter( 'pre_http_request', $fail_search, 20, 3 );
$o4 = $mk( 'fehler@example.ch' );
$GLOBALS['bws_requests'] = array();
try { BWS_Order_Sync::sync( $o4 ); t( 'Fehler bei Duplikatsuche bricht ab', false ); } catch ( BWS_Exception $e ) { t( 'Fehler bei Duplikatsuche bricht ab', ! array_filter( $GLOBALS['bws_requests'], function ( $r ) { return '2.0/kb_order' === $r[1]; } ) ); }
remove_filter( 'pre_http_request', $fail_search, 20 );

// --- Bestellung mit bestehendem bexio-Artikel (Fall armatum.ch: Fehler 422 bei article_type_id) ---
remove_all_actions( 'woocommerce_update_product' ); // Hintergrund-Sync hier nicht relevant
$pb = new WC_Product_Simple(); $pb->set_props( array( 'name' => 'Schon in bexio', 'sku' => 'BEXIO-2575', 'regular_price' => '40' ) ); $pb->save();
$pk = new WC_Product_Simple(); $pk->set_props( array( 'name' => 'Kaputter Artikel', 'sku' => 'KAPUTT-1', 'regular_price' => '10' ) ); $pk->save();
$o5 = $mk( 'artikel@example.ch' );
foreach ( $o5->get_items() as $iid => $it ) { $o5->remove_item( $iid ); }
$o5->add_product( wc_get_product( $pb->get_id() ), 2 );
$o5->add_product( wc_get_product( $pk->get_id() ), 1 );
$o5->calculate_totals(); $o5->save();
$GLOBALS['bws_requests'] = array();
$r5 = BWS_Order_Sync::sync( wc_get_order( $o5->get_id() ) );
$kb5 = null; $art_writes = array();
foreach ( $GLOBALS['bws_requests'] as $r ) {
	if ( '2.0/kb_order' === $r[1] ) $kb5 = $r[2];
	if ( preg_match( '#^2\.0/article(/\d+)?$#', $r[1] ) ) $art_writes[] = $r[1];
}
t( 'Bestellung trotz Artikelproblem übertragen', 900 === $r5 && $kb5 );
t( 'Bestehender Artikel nur verknüpft (article_id 2575)', 'KbPositionArticle' === $kb5['positions'][0]['type'] && 2575 === $kb5['positions'][0]['article_id'], wp_json_encode( $kb5['positions'][0] ) );
t( 'Bestehender bexio-Artikel wird bei Bestellung nicht überschrieben', ! in_array( '2.0/article/2575', $art_writes, true ), implode( ',', $art_writes ) );
t( 'Verknüpfung am Produkt gespeichert', 2575 === (int) get_post_meta( $pb->get_id(), '_bws_article_id', true ) );
t( 'Kaputter Artikel als freie Position', 'KbPositionCustom' === $kb5['positions'][1]['type'] && ! isset( $kb5['positions'][1]['article_id'] ) );
$n5 = wc_get_order_notes( array( 'order_id' => $o5->get_id() ) );
t( 'Notiz nennt freie Position', false !== strpos( $n5[0]->content, 'Kaputter Artikel' ) && false !== strpos( $n5[0]->content, 'freie Position' ), $n5[0]->content );

// Produktaktualisierung eines verknüpften Artikels: ohne article_type_id.
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( wc_get_product( $pb->get_id() ) );
$upd = end( $GLOBALS['bws_requests'] );
t( 'Artikel-Update ohne article_type_id', '2.0/article/2575' === $upd[1] && ! isset( $upd[2]['article_type_id'] ), wp_json_encode( $upd ) );

// Nur Adresszeile 2 ausgefüllt -> wird zur Strasse (bexio verlangt street_name).
$o3 = wc_create_order();
$o3->set_address( array( 'first_name' => 'Eva', 'last_name' => 'Nur', 'address_1' => '', 'address_2' => 'Postfach 12', 'postcode' => '3000', 'city' => 'Bern', 'country' => 'CH', 'email' => 'eva@example.ch' ), 'billing' );
$c3 = BWS_Contact_Sync::build_payload( $o3 );
t( 'Adresszusatz ohne Strasse wird zur Strasse', 'Postfach 12' === $c3['street_name'] && ! isset( $c3['address_addition'] ) && ! isset( $c3['house_number'] ), wp_json_encode( $c3 ) );

// --- Artikelgruppen aus Hauptkategorien ---
$mkcat = function ( $name, $parent = 0 ) { $t = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) ); return (int) $t['term_id']; };
$c_mun = $mkcat( 'Munition' ); $c_308 = $mkcat( '.308 Winchester', $c_mun );
$c_wl = $mkcat( 'Wiederladen' ); $c_ges = $mkcat( 'Geschosse', $c_wl );
$c_her = $mkcat( 'Hersteller' ); $c_horn = $mkcat( 'Hornady', $c_her ); $c_sale = $mkcat( 'Sale %' );
BWS_Settings::save( array( 'category_groups' => array( $c_mun => 7, $c_wl => 9 ) ) );
$pc1 = new WC_Product_Simple(); $pc1->set_props( array( 'name' => 'Patrone', 'sku' => 'CAT-1', 'regular_price' => '1', 'category_ids' => array( $c_horn, $c_308, $c_sale ) ) ); $pc1->save();
$pc2 = new WC_Product_Simple(); $pc2->set_props( array( 'name' => 'Geschoss', 'sku' => 'CAT-2', 'regular_price' => '1', 'category_ids' => array( $c_ges ) ) ); $pc2->save();
$pc3 = new WC_Product_Simple(); $pc3->set_props( array( 'name' => 'Nur Marke', 'sku' => 'CAT-3', 'regular_price' => '1', 'category_ids' => array( $c_horn, $c_sale ) ) ); $pc3->save();
t( 'Unterkategorie erbt Gruppe der Hauptkategorie (Hersteller/Sale ignoriert)', 7 === BWS_Product_Sync::build_payload( wc_get_product( $pc1->get_id() ) )['article_group_id'] );
t( 'Wiederladen > Geschosse -> Gruppe 9', 9 === BWS_Product_Sync::build_payload( wc_get_product( $pc2->get_id() ) )['article_group_id'] );
t( 'Ohne zugeordnete Kategorie keine Gruppe', ! isset( BWS_Product_Sync::build_payload( wc_get_product( $pc3->get_id() ) )['article_group_id'] ) );
$vp = wc_get_product( $var_parent->get_id() ); $vp->set_category_ids( array( $c_308 ) ); $vp->save();
t( 'Variante übernimmt Kategorie des Elternprodukts', 7 === BWS_Product_Sync::article_group_id( wc_get_product( $v->get_id() ) ) );
BWS_Settings::save( array( 'category_groups' => array( $c_mun => 7, $c_308 => 8 ) ) );
t( 'Genauere Zuordnung gewinnt', 8 === BWS_Product_Sync::article_group_id( wc_get_product( $pc1->get_id() ) ) );
BWS_Settings::save( array( 'category_groups' => array() ) );
t( 'Ohne Zuordnungen kein Feld', ! isset( BWS_Product_Sync::build_payload( wc_get_product( $pc1->get_id() ) )['article_group_id'] ) );

// --- Neue Artikel: Lagerartikel, Aufwandkonto 4200, Vorsteuer VM81 ---
BWS_Lookup::flush();
$pn = new WC_Product_Simple(); $pn->set_props( array( 'name' => 'Streamlight ProTac', 'sku' => 'SL-88061', 'regular_price' => '79.90' ) ); $pn->save();
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( wc_get_product( $pn->get_id() ) );
$cr = null; foreach ( $GLOBALS['bws_requests'] as $q ) { if ( 'POST' === $q[0] && '2.0/article' === $q[1] ) $cr = $q[2]; }
t( 'Neuer Artikel: Ist ein Produkt mit Lager', true === $cr['is_stock'] && 0 === $cr['stock_nr'] && 0 === $cr['stock_min_nr'], wp_json_encode( $cr ) );
t( 'Neuer Artikel: Lagerort/Lagerplatz aus Einstellungen', 1 === $cr['stock_id'] && 2 === $cr['stock_place_id'] );
t( 'Neuer Artikel: Aufwandkonto 4200 automatisch', 42 === $cr['expense_account_id'] );
t( 'Neuer Artikel: Vorsteuer VM81 automatisch', 21 === $cr['tax_expense_id'] );
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( wc_get_product( $pn->get_id() ) );
$up = end( $GLOBALS['bws_requests'] );
t( 'Bestehender Artikel: keine Lager-/Konto-Felder beim Update', 0 === strpos( $up[1], '2.0/article/' ) && ! isset( $up[2]['is_stock'] ) && ! isset( $up[2]['expense_account_id'] ) && ! isset( $up[2]['tax_expense_id'] ), wp_json_encode( $up ) );
BWS_Settings::save( array( 'expense_account_id' => '43', 'tax_expense_id' => '22', 'new_article_stock' => 'no' ) );
$pv = new WC_Product_Simple(); $pv->set_props( array( 'name' => 'Ohne Lager', 'sku' => 'NL-1', 'regular_price' => '1' ) ); $pv->save();
$f = BWS_Product_Sync::create_only_fields( wc_get_product( $pv->get_id() ) );
t( 'Einstellungen übersteuern Automatik, Lager abschaltbar', 43 === $f['expense_account_id'] && 22 === $f['tax_expense_id'] && ! isset( $f['is_stock'] ) );
BWS_Settings::save( array( 'expense_account_id' => '', 'tax_expense_id' => '', 'new_article_stock' => 'yes' ) );
$pvv = new WC_Product_Simple(); $pvv->set_props( array( 'name' => 'Gutschein', 'sku' => 'GS-1', 'regular_price' => '50', 'virtual' => true ) ); $pvv->save();
t( 'Virtuelles Produkt (Dienstleistung) ohne Lager', ! isset( BWS_Product_Sync::create_only_fields( wc_get_product( $pvv->get_id() ) )['is_stock'] ) );

// --- Beschreibung als Stichpunkte ---
$pa = new WC_Product_Attribute(); $pa->set_name( 'Hersteller' ); $pa->set_options( array( 'Streamlight' ) ); $pa->set_visible( true );
$pd = new WC_Product_Simple(); $pd->set_props( array( 'name' => 'ProTac', 'sku' => 'DESC-1', 'regular_price' => '79.9', 'short_description' => '<p>350 Lumen, Reichweite bis 160 Meter. Ultrakompakt: nur 10.8 cm lang.</p>' ) ); $pd->set_attributes( array( $pa ) ); $pd->save();
$desc = BWS_Product_Sync::build_payload( wc_get_product( $pd->get_id() ) )['intern_description'];
t( 'bexio-Beschreibung als Stichpunkte', '<ul><li>Hersteller: Streamlight</li><li>350 Lumen, Reichweite bis 160 Meter</li><li>Ultrakompakt: nur 10.8 cm lang</li></ul>' === $desc, $desc );
BWS_Settings::save( array( 'description_bullets' => 'no' ) );
t( 'Stichpunkte abschaltbar (Fliesstext)', false === strpos( BWS_Product_Sync::build_payload( wc_get_product( $pd->get_id() ) )['intern_description'], '<li>' ) );
BWS_Settings::save( array( 'description_bullets' => 'yes' ) );

// --- Nachrüsten bestehender Artikel ---
BWS_Lookup::flush();
$pb1 = new WC_Product_Simple(); $pb1->set_props( array( 'name' => 'Alt ohne Lager', 'sku' => 'BF-1', 'regular_price' => '1' ) ); $pb1->save(); update_post_meta( $pb1->get_id(), '_bws_article_id', 5001 );
$pb2 = new WC_Product_Simple(); $pb2->set_props( array( 'name' => 'Alt mit Lager', 'sku' => 'BF-2', 'regular_price' => '1' ) ); $pb2->save(); update_post_meta( $pb2->get_id(), '_bws_article_id', 5002 );
$pb3 = new WC_Product_Simple(); $pb3->set_props( array( 'name' => 'Komplett', 'sku' => 'BF-3', 'regular_price' => '1' ) ); $pb3->save(); update_post_meta( $pb3->get_id(), '_bws_article_id', 5003 );
$GLOBALS['bws_bexio_articles'] = array(
	array( 'id' => 5001, 'intern_code' => 'BF-1', 'is_stock' => false, 'stock_nr' => 0, 'expense_account_id' => null, 'tax_expense_id' => null ),
	array( 'id' => 5002, 'intern_code' => 'BF-2', 'is_stock' => true, 'stock_nr' => 7, 'expense_account_id' => null, 'tax_expense_id' => 99 ),
	array( 'id' => 5003, 'intern_code' => 'BF-3', 'is_stock' => true, 'stock_nr' => 2, 'expense_account_id' => 42, 'tax_expense_id' => 21 ),
	array( 'id' => 5004, 'intern_code' => '096-77116', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1 ),
);
$GLOBALS['bws_requests'] = array();
// 1200 weitere, nicht verknüpfte Artikel: Lesen über mehrere Seiten à 500.
for ( $i = 0; $i < 1200; $i++ ) { $GLOBALS['bws_bexio_articles'][] = array( 'id' => 90000 + $i, 'intern_code' => 'X-' . $i, 'is_stock' => false ); }
delete_option( BWS_Backfill::OPT_STATUS );
$st = BWS_Backfill::scan();
$scans = 1;
while ( 'scanning' === $st['state'] && $scans < 10 ) { $st = BWS_Backfill::scan(); $scans++; }
$article_gets = count( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'GET' === $r[0] && '2.0/article' === $r[1]; } ) );
t( 'Nachrüsten liest seitenweise', 3 === $article_gets && 1204 === $st['articles'] && 3 === $st['linked'], $article_gets . ' ' . wp_json_encode( $st ) );
while ( 'running' === $st['state'] ) { $st = BWS_Backfill::chunk(); }
$GLOBALS['bws_bexio_articles'] = array_slice( $GLOBALS['bws_bexio_articles'], 0, 4 );
$posts = array(); foreach ( $GLOBALS['bws_requests'] as $q ) { if ( 'POST' === $q[0] ) $posts[ $q[1] ] = $q[2]; }
t( 'Nachrüsten: Artikel ohne Lager bekommt Lager, Konto, Vorsteuer', isset( $posts['2.0/article/5001'] ) && true === $posts['2.0/article/5001']['is_stock'] && 42 === $posts['2.0/article/5001']['expense_account_id'] && 21 === $posts['2.0/article/5001']['tax_expense_id'], wp_json_encode( $posts ) );
t( 'Nachrüsten: Lagerartikel – Bestand unangetastet, nur fehlendes Konto', isset( $posts['2.0/article/5002'] ) && ! isset( $posts['2.0/article/5002']['is_stock'] ) && ! isset( $posts['2.0/article/5002']['stock_nr'] ) && ! isset( $posts['2.0/article/5002']['tax_expense_id'] ) && 42 === $posts['2.0/article/5002']['expense_account_id'] );
t( 'Nachrüsten: vollständiger Artikel unverändert', ! isset( $posts['2.0/article/5003'] ) );
t( 'Nachrüsten: Seriennummer-Kopie (kein Shop-Produkt) unverändert', ! isset( $posts['2.0/article/5004'] ) );
t( 'Nachrüsten: Status', 'done' === $st['state'] && 2 === $st['done'] && 0 === $st['errors'] );

// --- Waffen mit Seriennummer-Kopien ---
$c_waf = (int) wp_insert_term( 'Waffen', 'product_cat', array( 'slug' => 'waffen' ) )['term_id'];
$c_pis = (int) wp_insert_term( 'Pistolen', 'product_cat', array( 'parent' => $c_waf ) )['term_id'];
$c_zub = (int) wp_insert_term( 'Zubehör X', 'product_cat' )['term_id'];
$c_wz  = (int) wp_insert_term( 'Waffenzubehör', 'product_cat', array( 'slug' => 'waffenzubehoer' ) )['term_id'];
$c_las = (int) wp_insert_term( 'Lampen / Laser', 'product_cat', array( 'parent' => $c_wz ) )['term_id'];
$laser = new WC_Product_Simple(); $laser->set_props( array( 'name' => 'Laser Klasse 4', 'sku' => 'LAS-1', 'regular_price' => '300', 'category_ids' => array( $c_las ) ) ); $laser->save();
$lo = wc_get_product( $laser->get_id() ); $lo->set_stock_status( 'onbackorder' ); $lo->save();
$gun = new WC_Product_Simple(); $gun->set_props( array( 'name' => 'Ruger RXM 17 Schuss', 'sku' => '19442', 'regular_price' => '700', 'category_ids' => array( $c_pis ) ) ); $gun->save();
$gun2 = new WC_Product_Simple(); $gun2->set_props( array( 'name' => 'Ruger ohne Kopie', 'sku' => '19443', 'regular_price' => '700', 'category_ids' => array( $c_pis ) ) ); $gun2->save();
$acc = new WC_Product_Simple(); $acc->set_props( array( 'name' => 'Zubehör mit Lieferantencode', 'sku' => 'ZB-1', 'regular_price' => '10', 'category_ids' => array( $c_zub ) ) ); $acc->save();
foreach ( array( $gun, $gun2, $acc ) as $pp ) { $o = wc_get_product( $pp->get_id() ); $o->set_stock_status( 'onbackorder' ); $o->save(); }
$GLOBALS['bws_bexio_articles'] = array(
	array( 'id' => 6001, 'intern_code' => '19442', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 6002, 'intern_code' => '096-77116', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1 ),
	array( 'id' => 6003, 'intern_code' => '096-77117', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1 ),
	array( 'id' => 6004, 'intern_code' => '096-80000', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 6005, 'intern_code' => '19443', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 6006, 'intern_code' => 'ZB-1', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 6007, 'intern_code' => 'LIEF-ABC', 'deliverer_code' => 'ZB-1', 'is_stock' => true, 'stock_nr' => 5, 'stock_available_nr' => 5 ),
	array( 'id' => 6008, 'intern_code' => 'LAS-1', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 6009, 'intern_code' => 'L-SN-001', 'deliverer_code' => 'LAS-1', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1 ),
);
BWS_Settings::save( array( 'stock_mode' => 'from_bexio' ) );
$GLOBALS['bws_requests'] = array();
$ss = BWS_Stock_Import::run();
t( 'Waffe: Hauptartikel an Lager über 2 Seriennummern', 'instock' === wc_get_product( $gun->get_id() )->get_stock_status(), wp_json_encode( $ss ) );
t( 'Waffe ohne Kopie bleibt Lieferrückstand', 'onbackorder' === wc_get_product( $gun2->get_id() )->get_stock_status() );
t( 'Nicht-Waffe: Lieferantencode zählt nicht', 'onbackorder' === wc_get_product( $acc->get_id() )->get_stock_status() );
t( 'Laser (Waffenzubehör > Lampen / Laser) über Seriennummer an Lager', 'instock' === wc_get_product( $laser->get_id() )->get_stock_status() );
t( 'Automatische Kategorien: Waffen, Waffenzubehör, Laser', ! array_diff( array( $c_waf, $c_wz, $c_las ), BWS_Stock_Import::serial_category_ids() ) && ! in_array( $c_zub, BWS_Stock_Import::serial_category_ids(), true ) );
t( 'Statistik Seriennummern', 2 === $ss['serial'], wp_json_encode( $ss ) );
t( 'Lagerimport schreibt nichts in bexio', ! array_filter( $GLOBALS['bws_requests'], function ( $q ) { return 'GET' !== $q[0]; } ) );
t( 'Seriennummern für Bestellungen gemerkt (älteste zuerst)', array( 6002 => '096-77116', 6003 => '096-77117' ) === ( get_option( BWS_Order_Sync::OPTION_SERIAL_COPIES )['19442'] ?? null ), wp_json_encode( get_option( BWS_Order_Sync::OPTION_SERIAL_COPIES ) ) );

// Bestellte Waffe an Lager -> Kopie mit Seriennummer im bexio-Auftrag.
BWS_Settings::save( array( 'sync_orders' => 'yes', 'sync_products' => 'yes' ) );
update_post_meta( $gun->get_id(), '_bws_article_id', 6001 );
$gunorder = function ( $qty ) use ( $gun ) {
	$o = wc_create_order(); $o->add_product( wc_get_product( $gun->get_id() ), $qty );
	$o->set_address( array( 'first_name' => 'Waffen', 'last_name' => 'Käufer', 'address_1' => 'Weg 2', 'postcode' => '4600', 'city' => 'Olten', 'country' => 'CH', 'email' => 'waffe' . wp_rand() . '@muster.ch' ), 'billing' );
	$o->calculate_totals(); $o->save(); return $o;
};
$posof = function () { $r = array_values( array_filter( $GLOBALS['bws_requests'], function ( $q ) { return 'POST' === $q[0] && '2.0/kb_order' === $q[1]; } ) ); $last = end( $r ); return array_values( array_filter( $last[2]['positions'], function ( $p ) { return 'KbPositionArticle' === $p['type']; } ) ); };
$GLOBALS['bws_requests'] = array();
$w1 = $gunorder( 1 ); BWS_Order_Sync::sync( $w1 );
$ps = $posof();
t( 'Waffe: Kopie mit Seriennummer statt Hauptartikel', 1 === count( $ps ) && 6002 === $ps[0]['article_id'] && false !== strpos( $ps[0]['text'], 'Seriennummer: 096-77116' ) && '1' === $ps[0]['amount'], wp_json_encode( $ps ) );
t( 'Waffe: Notiz mit Seriennummer', false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $w1->get_id() ) ), 'content' ) ), '096-77116' ) );
t( 'Waffe: live in bexio geprüft, nichts verändert', (bool) array_filter( $GLOBALS['bws_requests'], function ( $q ) { return 'GET' === $q[0] && '2.0/article/6002' === $q[1]; } ) && ! array_filter( $GLOBALS['bws_requests'], function ( $q ) { return 'POST' === $q[0] && 0 === strpos( $q[1], '2.0/article/600' ); } ) );
$GLOBALS['bws_requests'] = array();
$w2 = $gunorder( 1 ); BWS_Order_Sync::sync( $w2 );
t( 'Zweite Bestellung: nächste Kopie', 6003 === ( $posof()[0]['article_id'] ?? 0 ), wp_json_encode( $posof() ) );
$GLOBALS['bws_requests'] = array();
$w3 = $gunorder( 1 ); BWS_Order_Sync::sync( $w3 );
$ps = $posof();
t( 'Keine freie Kopie: Hauptartikel + Hinweis', 6001 === ( $ps[0]['article_id'] ?? 0 ) && false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $w3->get_id() ) ), 'content' ), JSON_UNESCAPED_UNICODE ), 'nur 0 von 1' ), wp_json_encode( $ps ) );
$w1->update_status( 'cancelled' );
$GLOBALS['bws_bexio_articles'][2]['stock_nr'] = 0; // 6003 inzwischen verkauft (Laden)
$GLOBALS['bws_requests'] = array();
$w4 = $gunorder( 2 ); BWS_Order_Sync::sync( $w4 );
$ps = $posof();
t( 'Storno gibt Kopie frei; Menge 2 = Kopie + Rest Hauptartikel', 2 === count( $ps ) && 6002 === $ps[0]['article_id'] && 6001 === $ps[1]['article_id'] && '1' === $ps[1]['amount'], wp_json_encode( $ps ) );
BWS_Settings::save( array( 'serial_to_order' => 'no' ) );
$GLOBALS['bws_requests'] = array();
$w5 = $gunorder( 1 ); BWS_Order_Sync::sync( $w5 );
t( 'Seriennummer-Zuordnung abschaltbar', 6001 === ( $posof()[0]['article_id'] ?? 0 ) );
BWS_Settings::save( array( 'serial_to_order' => 'yes' ) );
$GLOBALS['bws_bexio_articles'][2]['stock_nr'] = 1;

$GLOBALS['bws_bexio_articles'][1]['stock_nr'] = 0; $GLOBALS['bws_bexio_articles'][2]['stock_nr'] = 0;
BWS_Stock_Import::run();
t( 'Waffe verkauft (Kopien 0) -> Lieferrückstand', 'onbackorder' === wc_get_product( $gun->get_id() )->get_stock_status() );
BWS_Settings::save( array( 'stock_mode' => 'to_bexio' ) );

// --- Lagerimport bexio -> WooCommerce ---
BWS_Settings::save( array( 'stock_mode' => 'from_bexio', 'price_mode' => 'gross' ) );
update_option( 'woocommerce_prices_include_tax', 'yes' );

t( 'Artikel-Payload ohne Bestand, wenn bexio das Lager führt', ! isset( BWS_Product_Sync::build_payload( wc_get_product( $p1->get_id() ) )['stock_nr'] ) );

as_unschedule_all_actions( 'bws_sync_product' );
$rp->setValue( null, array() );
wc_update_product_stock( wc_get_product( $p1->get_id() ), 9 );
t( 'Keine Bestandsübertragung an bexio im Modus "bexio führt"', ! as_has_scheduled_action( 'bws_sync_product', array( $p1->get_id() ), BWS_AS_GROUP ) );

$p2o = wc_get_product( $p2->get_id() ); $p2o->set_stock_status( 'outofstock' ); $p2o->save();
$p4 = new WC_Product_Simple(); $p4->set_props( array( 'name' => 'Ohne Lagerverwaltung', 'sku' => 'UNM-1', 'regular_price' => '3' ) ); $p4->save();
$p5 = new WC_Product_Simple(); $p5->set_props( array( 'name' => 'Nur verknüpft', 'sku' => 'ALT-SKU', 'regular_price' => '3' ) ); $p5->save();
update_post_meta( $p5->get_id(), '_bws_article_id', 777 );
$p5o = wc_get_product( $p5->get_id() ); $p5o->set_stock_status( 'onbackorder' ); $p5o->save();

$GLOBALS['bws_bexio_articles'] = array(
	array( 'id' => $id1, 'intern_code' => 'KAF-1000', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 55, 'intern_code' => 'EXIST-1', 'is_stock' => true, 'stock_nr' => 5, 'stock_available_nr' => 5 ),
	array( 'id' => $vid, 'intern_code' => 'TS-M', 'is_stock' => true, 'stock_nr' => -2, 'stock_available_nr' => -2 ),
	array( 'id' => 300, 'intern_code' => 'UNM-1', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 777, 'intern_code' => 'NEUE-NR', 'is_stock' => true, 'stock_nr' => 4, 'stock_available_nr' => 4 ),
	array( 'id' => 301, 'intern_code' => 'NICHT-IM-SHOP', 'is_stock' => true, 'stock_nr' => 3, 'stock_available_nr' => 3 ),
	array( 'id' => 302, 'intern_code' => 'DIENSTLEISTUNG', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 303, 'intern_code' => 'TS', 'is_stock' => true, 'stock_nr' => 3, 'stock_available_nr' => 3 ),
);

as_unschedule_all_actions( 'bws_sync_product' );
$rp->setValue( null, array() );
$GLOBALS['bws_requests'] = array();
$stats = BWS_Stock_Import::run();
WC_Post_Data::do_deferred_product_sync(); // läuft sonst beim Shutdown des Requests

t( 'Import: keine Schreibzugriffe auf bexio', ! array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'GET' !== $r[0]; } ) );
t( 'Import: keine Rück-Übertragung eingeplant', ! as_has_scheduled_action( 'bws_sync_product', null, BWS_AS_GROUP ) );

$k = wc_get_product( $p1->get_id() );
t( 'Bestand 0, Lagerverwaltung -> Lieferrückstand', 'onbackorder' === $k->get_stock_status() && 0 === $k->get_stock_quantity() && 'no' !== $k->get_backorders(), $k->get_stock_status() );
t( 'Bestand 5, ohne Lagerverwaltung -> Vorrätig', 'instock' === wc_get_product( $p2->get_id() )->get_stock_status() );
$vv = wc_get_product( $v->get_id() );
t( 'Variante Bestand -2 -> Lieferrückstand', 'onbackorder' === $vv->get_stock_status() && -2 === $vv->get_stock_quantity(), $vv->get_stock_status() . ' ' . $vv->get_stock_quantity() );
t( 'Elternprodukt übernimmt Variantenstatus', 'onbackorder' === wc_get_product( $var_parent->get_id() )->get_stock_status(), wc_get_product( $var_parent->get_id() )->get_stock_status() );
t( 'Bestand 0, ohne Lagerverwaltung -> Lieferrückstand', 'onbackorder' === wc_get_product( $p4->get_id() )->get_stock_status() );
t( 'Zuordnung über verknüpfte Artikel-ID', 'instock' === wc_get_product( $p5->get_id() )->get_stock_status() );
t( 'Statistik', 1 === $stats['not_found'] && 2 === $stats['skipped'] && 2 === $stats['instock'] && 3 === $stats['backorder'] && 0 === $stats['errors'], wp_json_encode( $stats ) );

// Etappenweise (wie im Hintergrund): gleiches Ergebnis wie in einem Durchgang.
BWS_Stock_Import::start();
$steps = 0;
while ( BWS_Stock_Import::step( 0 ) && $steps < 1000 ) { $steps++; }
$staged = get_option( BWS_Stock_Import::OPTION_LAST );
t( 'Import in Etappen läuft durch', $steps > 3 && false === get_option( BWS_Stock_Import::OPTION_STATE ) && $staged['articles'] === $stats['articles'] && 5 === $staged['unchanged'] && 0 === $staged['errors'], $steps . ' ' . wp_json_encode( $staged ) );
// Hintergrund-Etappe mit Ersatz-Etappe und Zeitlimit ab Aufrufbeginn.
BWS_Stock_Import::start();
BWS_Stock_Import::run_step();
t( 'Etappe: fertig, keine Ersatz-Etappe übrig', false === get_option( BWS_Stock_Import::OPTION_STATE ) && false === as_next_scheduled_action( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP ) && false === get_transient( BWS_Stock_Import::LOCK ) );
$old_limit = ini_get( 'max_execution_time' ); $old_req = $_SERVER['REQUEST_TIME'] ?? null;
ini_set( 'max_execution_time', '30' ); $_SERVER['REQUEST_TIME'] = time() - 25;
t( 'Zeitlimit zählt ab Aufrufbeginn', BWS_Util::deadline( 15 ) <= time() - 7 );
BWS_Stock_Import::start();
BWS_Stock_Import::run_step();
t( 'Kaum Zeit übrig: Ersatz-Etappe eingeplant, Stand bleibt', is_array( get_option( BWS_Stock_Import::OPTION_STATE ) ) && is_int( as_next_scheduled_action( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP ) ) );
ini_set( 'max_execution_time', (string) $old_limit ); $_SERVER['REQUEST_TIME'] = $old_req ?? time();
BWS_Stock_Import::run_step();
t( 'Ersatz-Etappe macht weiter und schliesst ab', false === get_option( BWS_Stock_Import::OPTION_STATE ) && false === as_next_scheduled_action( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP ) );
$stats2 = BWS_Stock_Import::run();
t( 'Zweiter Lauf: alles unverändert', 5 === $stats2['unchanged'] && 0 === $stats2['instock'] + $stats2['backorder'], wp_json_encode( $stats2 ) );

// Bestand wieder > 0 -> Vorrätig.
$GLOBALS['bws_bexio_articles'][0]['stock_nr'] = 12;
BWS_Stock_Import::run();
$k = wc_get_product( $p1->get_id() );
t( 'Bestand 12 -> Vorrätig', 'instock' === $k->get_stock_status() && 12 === $k->get_stock_quantity() );

// Zeitplan.
BWS_Stock_Import::ensure_schedule();
$next = as_next_scheduled_action( BWS_Stock_Import::HOOK, array(), BWS_AS_GROUP );
t( 'Täglicher Import eingeplant', is_int( $next ) && $next > time() && $next <= time() + DAY_IN_SECONDS );
BWS_Settings::save( array( 'stock_mode' => 'to_bexio' ) );
BWS_Stock_Import::ensure_schedule();
t( 'Zeitplan entfernt, wenn WooCommerce führt', false === as_next_scheduled_action( BWS_Stock_Import::HOOK, array(), BWS_AS_GROUP ) );
t( 'Uhrzeit-Validierung', '07:05' === BWS_Stock_Import::normalize_time( '7:05' ) && '03:00' === BWS_Stock_Import::normalize_time( '25:00' ) );

// --- Varianten ohne eigene Artikelnummer ---
$vp = new WC_Product_Variable(); $vp->set_props( array( 'name' => 'Visier', 'sku' => 'VIS-P' ) ); $vp->save();
$mkv = function ( $sku ) use ( $vp ) { $v = new WC_Product_Variation(); $v->set_parent_id( $vp->get_id() ); $v->set_regular_price( '10' ); if ( $sku ) { $v->set_sku( $sku ); } $v->save(); return $v; };
$va = $mkv( '' ); $vb = $mkv( '' );
update_post_meta( $va->get_id(), '_bws_article_id', 4327 ); update_post_meta( $vb->get_id(), '_bws_article_id', 4327 ); // Altlast: geteilter Artikel.
BWS_Settings::save( array( 'sku_fallback' => 'no' ) );
t( 'Variante ohne Nummer erbt nicht, wenn es mehrere gibt', '' === BWS_Product_Sync::sku( wc_get_product( $va->get_id() ) ) );
$single_parent = new WC_Product_Variable(); $single_parent->set_props( array( 'name' => 'Einzel', 'sku' => 'EIN-P' ) ); $single_parent->save();
$vs = new WC_Product_Variation(); $vs->set_parent_id( $single_parent->get_id() ); $vs->set_regular_price( '5' ); $vs->save();
t( 'Einzige Variante übernimmt Nummer des Hauptprodukts', 'EIN-P' === BWS_Product_Sync::sku( wc_get_product( $vs->get_id() ) ) );
$vb = wc_get_product( $vb->get_id() ); $vb->set_sku( 'VIS-B' ); $vb->save();
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( wc_get_product( $vb->get_id() ) );
$created = array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && '2.0/article' === $r[1]; } ) );
t( 'Geteilte Verknüpfung gelöst, Variante bekommt eigenen Artikel', 1 === count( $created ) && 'VIS-B' === $created[0][2]['intern_code'] && 4327 !== (int) get_post_meta( $vb->get_id(), '_bws_article_id', true ), wp_json_encode( wp_list_pluck( $GLOBALS['bws_requests'], 1 ) ) );
t( 'Erste Variante behält den bestehenden Artikel', 4327 === BWS_Product_Sync::linked_article_id( wc_get_product( $va->get_id() ) ) );
$err_v = ''; try { BWS_Product_Sync::sync( wc_get_product( $va->get_id() ) ); } catch ( BWS_Exception $e ) { $err_v = $e->getMessage(); }
$va2 = wc_get_product( $va->get_id() ); $va2->set_sku( 'VIS-TAKEN' ); $va2->save();
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( wc_get_product( $va->get_id() ) );
t( 'Nummer in bexio vergeben -> mit diesem Artikel verknüpft', 6001 === (int) get_post_meta( $va->get_id(), '_bws_article_id', true ) && in_array( '2.0/article/6001', wp_list_pluck( $GLOBALS['bws_requests'], 1 ), true ), wp_json_encode( wp_list_pluck( $GLOBALS['bws_requests'], 1 ) ) );
$va2 = wc_get_product( $va->get_id() ); $va2->set_sku( '' ); $va2->save();
t( 'Variante ohne eigene Nummer meldet fehlende SKU', false !== strpos( $err_v, 'keine Artikelnummer' ), $err_v );

// --- Aktionspreis ---
$sp = new WC_Product_Simple(); $sp->set_props( array( 'name' => 'Aktion', 'sku' => 'AKT-1', 'regular_price' => '100', 'sale_price' => '79.90' ) ); $sp->save();
t( 'Aktionspreis wird übertragen', '79.9' === BWS_Product_Sync::build_payload( wc_get_product( $sp->get_id() ) )['sale_price'], BWS_Product_Sync::build_payload( wc_get_product( $sp->get_id() ) )['sale_price'] );
$sp = wc_get_product( $sp->get_id() ); $sp->set_date_on_sale_from( time() + 3 * DAY_IN_SECONDS ); $sp->save();
t( 'Geplante Aktion noch nicht aktiv -> regulärer Preis', '100' === BWS_Product_Sync::build_payload( wc_get_product( $sp->get_id() ) )['sale_price'], BWS_Product_Sync::build_payload( wc_get_product( $sp->get_id() ) )['sale_price'] );
$sp = wc_get_product( $sp->get_id() ); $sp->set_date_on_sale_from( time() - 2 * DAY_IN_SECONDS ); $sp->set_date_on_sale_to( time() - DAY_IN_SECONDS ); $sp->save();
t( 'Abgelaufene Aktion -> regulärer Preis', '100' === BWS_Product_Sync::build_payload( wc_get_product( $sp->get_id() ) )['sale_price'] );

// --- Platzhalter-Bestellungen (TWINT Express vor der Zahlung) ---
$ph = wc_create_order(); $ph->set_address( array( 'first_name' => 'First', 'last_name' => 'Last', 'address_1' => '123 Main St', 'city' => 'City', 'country' => 'CH', 'email' => 'email@example.com' ), 'billing' ); $ph->set_payment_method( 'twint_express' ); $ph->save();
$GLOBALS['bws_requests'] = array();
$phr = BWS_Order_Sync::sync( wc_get_order( $ph->get_id() ) );
t( 'Platzhalter-Bestellung nicht übertragen', 0 === $phr && ! array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0]; } ) && ! wc_get_order( $ph->get_id() )->get_meta( '_bws_order_id' ) );
t( 'Platzhalter: Notiz', false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $ph->get_id() ) ), 'content' ) ), 'Platzhalterdaten' ) );

// --- Keine Kontakt-Doubletten: bestehender Kontakt ohne E-Mail ---
$GLOBALS['bws_contacts'] = array(
	array( 'id' => 300, 'contact_type_id' => 2, 'name_1' => 'Pluess', 'name_2' => 'Flavio', 'postcode' => '4616', 'city' => 'Kappel', 'mail' => '', 'phone_fixed' => '', 'phone_mobile' => '', 'user_id' => 7, 'owner_id' => 7 ),
	array( 'id' => 301, 'contact_type_id' => 2, 'name_1' => 'Plüss', 'name_2' => 'Anna', 'postcode' => '4616', 'mail' => '' ),
	array( 'id' => 302, 'contact_type_id' => 2, 'name_1' => 'Plüss', 'name_2' => 'Flavio', 'postcode' => '8000', 'mail' => '' ),
);
$dup = wc_create_order(); $dup->set_address( array( 'first_name' => 'Flavio', 'last_name' => 'Plüss', 'address_1' => 'Kaltbachstrasse 1', 'postcode' => '4616', 'city' => 'Kappel', 'country' => 'CH', 'email' => 'flavio@example.ch', 'phone' => '079 123 45 67' ), 'billing' ); $dup->save();
$GLOBALS['bws_requests'] = array();
$cid = BWS_Contact_Sync::ensure_contact( $dup );
$posted = array(); foreach ( $GLOBALS['bws_requests'] as $q ) { if ( 'POST' === $q[0] && false === strpos( $q[1], 'search' ) ) { $posted[ $q[1] ] = $q[2]; } }
t( 'Bestehender Kontakt über PLZ + Name (Umlaut) gefunden', 300 === $cid && ! isset( $posted['2.0/contact'] ), $cid . ' ' . wp_json_encode( array_keys( $posted ) ) );
t( 'Fehlende E-Mail und Mobilnummer ergänzt, Name unverändert', isset( $posted['2.0/contact/300'] ) && 'flavio@example.ch' === $posted['2.0/contact/300']['mail'] && '079 123 45 67' === $posted['2.0/contact/300']['phone_mobile'] && 'Pluess' === $posted['2.0/contact/300']['name_1'] && ! isset( $posted['2.0/contact/300']['street_name'] ), wp_json_encode( $posted ) );
$other = wc_create_order(); $other->set_address( array( 'first_name' => 'Flavio', 'last_name' => 'Plüss', 'postcode' => '3000', 'city' => 'Bern', 'country' => 'CH', 'email' => 'f2@example.ch' ), 'billing' ); $other->save();
$GLOBALS['bws_requests'] = array();
t( 'Gleicher Name, andere PLZ -> neuer Kontakt', 500 === BWS_Contact_Sync::ensure_contact( $other ) );
$GLOBALS['bws_contacts'] = array();

// --- Bestellstatus aus bexio ---
BWS_Settings::save( array( 'status_from_bexio' => 'yes', 'sync_orders' => 'yes' ) );
foreach ( wc_get_orders( array( 'limit' => -1, 'status' => BWS_Status_Import::OPEN_STATUSES ) ) as $prev ) { $prev->delete_meta_data( BWS_Order_Sync::META_ORDER_ID ); $prev->save(); }
$ship_product = new WC_Product_Simple(); $ship_product->set_name( 'Versandartikel' ); $ship_product->set_regular_price( 120 ); $ship_product->save();
$mk = function ( $status, $bexio_id ) use ( $ship_product ) {
	$o = wc_create_order(); $o->add_product( $ship_product, 1 ); $o->set_payment_method( 'bacs' ); $o->set_total( 120 ); $o->set_status( $status );
	$o->update_meta_data( BWS_Order_Sync::META_ORDER_ID, $bexio_id ); $o->save();
	return $o;
};
$oa = $mk( 'on-hold', 801 );   // Rechnung bezahlt, Auftrag offen -> In Bearbeitung.
$ob = $mk( 'on-hold', 802 );   // Rechnung bezahlt, Auftrag erledigt -> Abgeschlossen.
$oc = $mk( 'on-hold', 803 );   // Rechnung offen -> unverändert.
$od = $mk( 'processing', 804 ); // Ohne passenden Titel, gleiches Total -> Abgeschlossen.
$oe = $mk( 'on-hold', 805 );   // Keine Rechnung -> unverändert.
$of = $mk( 'on-hold', 806 );   // Zwei Rechnungen, eine offen -> unverändert.
$og = $mk( 'cancelled', 807 ); // Storniert -> wird nicht angefasst.
$GLOBALS['bws_kb'] = array();
foreach ( array( 801 => array( $oa, 5, 61 ), 802 => array( $ob, 6, 62 ), 803 => array( $oc, 6, 63 ), 804 => array( $od, 6, 64 ), 805 => array( $oe, 6, 65 ), 806 => array( $of, 6, 66 ), 807 => array( $og, 6, 67 ) ) as $kid => $x ) {
	$GLOBALS['bws_kb'][ $kid ] = array( 'id' => $kid, 'document_nr' => 'AU-' . $kid, 'title' => 'WooCommerce Bestellung #' . $x[0]->get_order_number(), 'kb_item_status_id' => $x[1], 'contact_id' => $x[2], 'total' => '120.00', 'is_valid_from' => '2026-10-01' );
}
$GLOBALS['bws_invoices'] = array(
	array( 'id' => 1, 'document_nr' => 'RE-1', 'contact_id' => 61, 'title' => 'WooCommerce Bestellung #' . $oa->get_order_number(), 'kb_item_status_id' => 9, 'total' => '120.00', 'is_valid_from' => '2026-10-02' ),
	array( 'id' => 2, 'document_nr' => 'RE-2', 'contact_id' => 62, 'title' => 'WooCommerce Bestellung #' . $ob->get_order_number(), 'kb_item_status_id' => 9, 'total' => '120.00', 'is_valid_from' => '2026-10-02' ),
	array( 'id' => 9, 'document_nr' => 'RE-9', 'contact_id' => 62, 'title' => 'Andere Bestellung #1', 'kb_item_status_id' => 8, 'total' => '50.00', 'is_valid_from' => '2026-10-02' ),
	array( 'id' => 3, 'document_nr' => 'RE-3', 'contact_id' => 63, 'title' => 'WooCommerce Bestellung #' . $oc->get_order_number(), 'kb_item_status_id' => 8, 'total' => '120.00', 'is_valid_from' => '2026-10-02' ),
	array( 'id' => 4, 'document_nr' => 'RE-4', 'contact_id' => 64, 'title' => 'Rechnung', 'kb_item_status_id' => 9, 'total' => '120.00', 'is_valid_from' => '2026-10-03' ),
	array( 'id' => 5, 'document_nr' => 'RE-5', 'contact_id' => 64, 'title' => 'Alte Rechnung', 'kb_item_status_id' => 8, 'total' => '120.00', 'is_valid_from' => '2026-09-01' ),
	array( 'id' => 6, 'document_nr' => 'RE-6', 'contact_id' => 66, 'title' => 'WooCommerce Bestellung #' . $of->get_order_number() . ' Teil 1', 'kb_item_status_id' => 9, 'total' => '60.00', 'is_valid_from' => '2026-10-02' ),
	array( 'id' => 7, 'document_nr' => 'RE-7', 'contact_id' => 66, 'title' => 'WooCommerce Bestellung #' . $of->get_order_number() . ' Teil 2', 'kb_item_status_id' => 16, 'total' => '60.00', 'is_valid_from' => '2026-10-02' ),
	array( 'id' => 8, 'document_nr' => 'RE-8', 'contact_id' => 66, 'title' => 'WooCommerce Bestellung #' . $of->get_order_number(), 'kb_item_status_id' => 19, 'total' => '120.00', 'is_valid_from' => '2026-10-01' ),
	array( 'id' => 10, 'document_nr' => 'RE-10', 'contact_id' => 67, 'title' => 'WooCommerce Bestellung #' . $og->get_order_number(), 'kb_item_status_id' => 9, 'total' => '120.00', 'is_valid_from' => '2026-10-02' ),
);
$GLOBALS['bws_requests'] = array();
$ss = BWS_Status_Import::run();
$st = function ( $o ) { return wc_get_order( $o->get_id() )->get_status(); };
t( 'Rechnung bezahlt -> In Bearbeitung', 'processing' === $st( $oa ) && wc_get_order( $oa->get_id() )->get_date_paid(), $st( $oa ) );
t( 'Bezahlt + Auftrag erledigt -> Abgeschlossen', 'completed' === $st( $ob ), $st( $ob ) );
t( 'Rechnung offen -> unverändert', 'on-hold' === $st( $oc ), $st( $oc ) );
t( 'Zuordnung über Total (Rechnung nach Auftragsdatum)', 'completed' === $st( $od ), $st( $od ) );
t( 'Keine Rechnung -> unverändert', 'on-hold' === $st( $oe ), $st( $oe ) );
t( 'Teilrechnung offen, stornierte ignoriert -> unverändert', 'on-hold' === $st( $of ), $st( $of ) );
t( 'Stornierte Bestellung nicht angefasst', 'cancelled' === $st( $og ) );
$n = wc_get_order_notes( array( 'order_id' => $ob->get_id() ) );
t( 'Bestellnotiz nennt Rechnung und Auftrag', false !== strpos( wp_json_encode( wp_list_pluck( $n, 'content' ) ), 'RE-2' ) && false !== strpos( wp_json_encode( wp_list_pluck( $n, 'content' ) ), 'AU-802' ) );
t( 'Statistik Statusabgleich', 6 === $ss['checked'] && 2 === $ss['paid'] && 2 === $ss['completed'] && 0 === $ss['errors'], wp_json_encode( $ss ) );
t( 'In bexio nichts verändert', ! array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && 'search' !== substr( $r[1], -6 ); } ) );
// Zweiter Lauf: Auftrag 801 jetzt erledigt -> Abgeschlossen; Abgeschlossene werden nicht mehr abgefragt.
$GLOBALS['bws_kb'][801]['kb_item_status_id'] = 6;
$GLOBALS['bws_requests'] = array();
$ss = BWS_Status_Import::run();
t( 'Später erledigt -> Abgeschlossen', 'completed' === $st( $oa ) && 0 === $ss['paid'] && 1 === $ss['completed'], wp_json_encode( $ss ) );
t( 'Abgeschlossene nicht mehr geprüft', 4 === $ss['checked'], wp_json_encode( $ss ) );
BWS_Status_Import::ensure_schedule();
t( 'Stündlicher Abgleich eingeplant', is_int( as_next_scheduled_action( BWS_Status_Import::HOOK, array(), BWS_AS_GROUP ) ) );
BWS_Settings::save( array( 'status_from_bexio' => 'no' ) );
BWS_Status_Import::ensure_schedule();
t( 'Abgleich abschaltbar', false === as_next_scheduled_action( BWS_Status_Import::HOOK, array(), BWS_AS_GROUP ) );

// --- Sendungsnummer, Zahlungshinweis, Storno ---
$GLOBALS['bws_mails'] = array();
add_filter( 'pre_wp_mail', function ( $r, $atts ) { $GLOBALS['bws_mails'][] = $atts; return true; }, 10, 2 );
$comments = function () { return array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && '/comment' === substr( $r[1], -8 ); } ) ); };
BWS_Settings::save( array( 'notify_email' => 'shop@armatum.ch', 'payment_reminder_days' => 10 ) );
$ot = $mk( 'processing', 811 );
$GLOBALS['bws_requests'] = array();
do_action( 'apl_label_created', $ot, '99.60.123456.12345678', true );
t( 'Testlabel: kein Kommentar', ! $comments() && ! as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $ot->get_id(), 'tracking', '99.60.123456.12345678' ), BWS_AS_GROUP ) );
do_action( 'apl_label_created', $ot, '99.60.123456.12345678', false );
t( 'Label: Kommentar-Job eingeplant', as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $ot->get_id(), 'tracking', '99.60.123456.12345678' ), BWS_AS_GROUP ) );
BWS_Order_Events::run_comment_job( $ot->get_id(), 'tracking', '99.60.123456.12345678' );
$c = $comments();
t( 'Sendungsnummer als interner Kommentar im Auftrag', 1 === count( $c ) && '2.0/kb_order/811/comment' === $c[0][1] && false !== strpos( $c[0][2]['text'], '99.60.123456.12345678' ) && false !== strpos( $c[0][2]['text'], 'swisspost-tracking' ) && false === $c[0][2]['is_public'] && 'Max Muster' === $c[0][2]['user_name'], wp_json_encode( $c ) );
BWS_Order_Events::run_comment_job( $ot->get_id(), 'tracking', '99.60.123456.12345678' );
t( 'Gleiche Sendungsnummer nicht doppelt', 1 === count( $comments() ) );
$unlinked = wc_create_order(); $unlinked->save();
do_action( 'apl_label_created', $unlinked, '99.1', false );
t( 'Nicht übertragene Bestellung: nichts', ! as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $unlinked->get_id(), 'tracking', '99.1' ), BWS_AS_GROUP ) );

// Zahlungshinweis.
$old1 = $mk( 'on-hold', 812 ); $old1->set_date_created( time() - 12 * DAY_IN_SECONDS ); $old1->save();
$old2 = $mk( 'on-hold', 813 ); $old2->set_payment_method( 'twint_regular' ); $old2->set_date_created( time() - 12 * DAY_IN_SECONDS ); $old2->save();
$new1 = $mk( 'on-hold', 814 ); $new1->set_date_created( time() - 3 * DAY_IN_SECONDS ); $new1->save();
$cod1 = $mk( 'on-hold', 815 ); $cod1->set_payment_method( 'cod' ); $cod1->set_date_created( time() - 12 * DAY_IN_SECONDS ); $cod1->save();
$GLOBALS['bws_mails'] = array();
$cnt = BWS_Order_Events::run_reminder();
$ids = wp_list_pluck( BWS_Order_Events::overdue_orders(), 'id' );
$mail = $GLOBALS['bws_mails'][0] ?? array();
t( 'Hinweis-Mail an Shop mit überfälliger Vorkasse', 1 === count( $GLOBALS['bws_mails'] ) && 'shop@armatum.ch' === $mail['to'] && false !== strpos( $mail['message'], '#' . $old1->get_order_number() . ' ' ), wp_json_encode( $mail ) );
t( '1.16.16: Barzahlung bei Abholung nicht abgeholt -> in Shop-Sammelmail', false !== strpos( $mail['message'] ?? '', '#' . $cod1->get_order_number() . ' ' ) && false !== strpos( $mail['subject'] ?? '', 'Barzahlung' ), wp_json_encode( $mail ) );
t( '1.16.16: Barzahlung keine Kundenmail mit Bankdaten', ! in_array( $cod1->get_id(), wp_list_pluck( BWS_Order_Events::customer_overdue_orders(), 'id' ), true ) );
t( 'TWINT und neue Bestellung nicht gemeldet', false === strpos( $mail['message'] ?? '', '#' . $old2->get_order_number() . ' ' ) && false === strpos( $mail['message'] ?? '', '#' . $new1->get_order_number() . ' ' ) );
t( 'Notiz in gemeldeter Bestellung', false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $old1->get_id() ) ), 'content' ) ), 'unbezahlt' ) );
$GLOBALS['bws_mails'] = array();
t( 'Zweiter Lauf meldet nichts erneut', 0 === BWS_Order_Events::run_reminder() && ! $GLOBALS['bws_mails'] );
BWS_Order_Events::ensure_schedule();
t( 'Täglicher Hinweis eingeplant', is_int( as_next_scheduled_action( BWS_Order_Events::HOOK_REMINDER, array(), BWS_AS_GROUP ) ) );

// Zahlungserinnerung an den Kunden.
update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'Armatum GmbH', 'bank_name' => 'Testbank', 'iban' => 'CH93 0076 2011 6238 5295 7', 'bic' => 'TESTCHZZ', 'account_number' => '', 'sort_code' => '' ) ) );
BWS_Settings::save( array( 'customer_reminder_days' => 7 ) );
delete_option( BWS_Order_Events::OPTION_CUSTOMER_SINCE );
BWS_Order_Events::ensure_schedule();
$since = (int) get_option( BWS_Order_Events::OPTION_CUSTOMER_SINCE );
t( 'Kunden-Erinnerung: Startzeitpunkt gesetzt', $since > time() - 60 );
$GLOBALS['bws_mails'] = array();
t( 'Kunden-Erinnerung: Altbestellungen vor dem Einschalten nicht erinnert', 0 === BWS_Order_Events::run_customer_reminders() && ! $GLOBALS['bws_mails'] );
update_option( BWS_Order_Events::OPTION_CUSTOMER_SINCE, time() - 30 * DAY_IN_SECONDS, false );
$c1 = $mk( 'on-hold', 816 ); $c1->set_billing_email( 'kunde1@muster.ch' ); $c1->set_billing_first_name( 'Anna' ); $c1->set_billing_last_name( 'Beispiel' ); $c1->set_date_created( time() - 8 * DAY_IN_SECONDS ); $c1->save();
$c2 = $mk( 'on-hold', 817 ); $c2->set_billing_email( 'kunde2@muster.ch' ); $c2->set_date_created( time() - 2 * DAY_IN_SECONDS ); $c2->save();
$c3 = $mk( 'on-hold', 818 ); $c3->set_billing_email( 'kunde3@muster.ch' ); $c3->set_payment_method( 'twint_regular' ); $c3->set_date_created( time() - 8 * DAY_IN_SECONDS ); $c3->save();
$c4 = $mk( 'processing', 819 ); $c4->set_billing_email( 'kunde4@muster.ch' ); $c4->set_date_created( time() - 8 * DAY_IN_SECONDS ); $c4->save();
$GLOBALS['bws_mails'] = array();
$n = BWS_Order_Events::run_customer_reminders();
$cm = array_values( array_filter( $GLOBALS['bws_mails'], function ( $m ) { return false !== strpos( $m['subject'], 'Zahlungserinnerung' ); } ) );
$to = array_map( function ( $m ) { return is_array( $m['to'] ) ? implode( ',', $m['to'] ) : $m['to']; }, $cm );
t( 'Kunden-Erinnerung: nur überfällige Banküberweisung', 1 === $n && array( 'kunde1@muster.ch' ) === $to, wp_json_encode( $to ) );
$msg = $cm[0]['message'] ?? '';
t( 'Kunden-Erinnerung: Bankdaten, Betrag und Mitteilung', false !== strpos( $msg, 'CH93 0076 2011 6238 5295 7' ) && false !== strpos( $msg, 'Armatum GmbH' ) && false !== strpos( $msg, 'Bestellung ' . $c1->get_order_number() ) && false !== strpos( $msg, '120.00' ) && false !== strpos( $msg, 'Guten Tag Anna Beispiel' ), $msg );
t( 'Kunden-Erinnerung: HTML im Shop-Layout', false !== strpos( $msg, '<table' ) && false !== strpos( implode( ' ', (array) ( $cm[0]['headers'] ?? '' ) ), 'text/html' ), wp_json_encode( $cm[0]['headers'] ?? '' ) );
t( 'Kunden-Erinnerung: Notiz in der Bestellung', false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $c1->get_id() ) ), 'content' ) ), 'Zahlungserinnerung' ) );
$GLOBALS['bws_mails'] = array();
t( 'Kunden-Erinnerung: nur einmal', 0 === BWS_Order_Events::run_customer_reminders() && ! $GLOBALS['bws_mails'] );
$c1 = wc_get_order( $c1->get_id() ); $c1->set_date_created( time() - 11 * DAY_IN_SECONDS ); $c1->save();
$GLOBALS['bws_mails'] = array();
BWS_Order_Events::run_reminder();
$sm = array_values( array_filter( $GLOBALS['bws_mails'], function ( $m ) { return 'shop@armatum.ch' === $m['to']; } ) );
t( 'Shop-Hinweis nennt die Kunden-Erinnerung', 1 === count( $sm ) && false !== strpos( $sm[0]['message'], 'Kunde erinnert am' ), wp_json_encode( $sm ) );
delete_option( 'woocommerce_bacs_accounts' );
$c5 = $mk( 'on-hold', 820 ); $c5->set_billing_email( 'kunde5@muster.ch' ); $c5->set_date_created( time() - 8 * DAY_IN_SECONDS ); $c5->save();
$GLOBALS['bws_mails'] = array();
t( 'Kunden-Erinnerung: ohne Bankdaten nichts senden', 0 === BWS_Order_Events::run_customer_reminders() && ! $GLOBALS['bws_mails'] && ! wc_get_order( $c5->get_id() )->get_meta( BWS_Order_Events::META_CUSTOMER_REMINDED ) );
foreach ( array( $c2, $c3, $c4, $c5 ) as $o ) { $o->set_status( 'completed' ); $o->save(); }

BWS_Settings::save( array( 'payment_reminder_days' => 0 ) );
BWS_Order_Events::ensure_schedule();
t( 'Täglicher Job läuft weiter, solange die Kunden-Erinnerung aktiv ist', is_int( as_next_scheduled_action( BWS_Order_Events::HOOK_REMINDER, array(), BWS_AS_GROUP ) ) );
BWS_Settings::save( array( 'payment_reminder_days' => 0, 'customer_reminder_days' => 0 ) );
BWS_Order_Events::ensure_schedule();
t( 'Hinweis abschaltbar', false === as_next_scheduled_action( BWS_Order_Events::HOOK_REMINDER, array(), BWS_AS_GROUP ) );

// Storno.
$GLOBALS['bws_requests'] = array(); $GLOBALS['bws_mails'] = array();
$ox = $mk( 'processing', 815 );
$ox->update_status( 'cancelled' );
t( 'Storno: Job eingeplant', as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $ox->get_id(), 'cancelled', '' ), BWS_AS_GROUP ) );
BWS_Order_Events::run_comment_job( $ox->get_id(), 'cancelled', '' );
$c = $comments();
$bws_mails = function () { return array_values( array_filter( $GLOBALS['bws_mails'], function ( $m ) { return false !== strpos( $m['subject'], 'bexio-Auftrag' ); } ) ); };
t( 'Storno-Kommentar im bexio-Auftrag', 1 === count( $c ) && '2.0/kb_order/815/comment' === $c[0][1] && false !== strpos( $c[0][2]['text'], 'storniert' ), wp_json_encode( $c ) );
t( 'Storno-Mail an Shop', 1 === count( $bws_mails() ) && 'shop@armatum.ch' === $bws_mails()[0]['to'] && false !== strpos( $bws_mails()[0]['message'], 'Auftrag 815 ' ) && false !== strpos( $bws_mails()[0]['message'], 'CHF120.00' ), wp_json_encode( $GLOBALS['bws_mails'] ) );
t( 'Storno: sonst nichts in bexio geändert', 1 === count( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'GET' !== $r[0]; } ) ), wp_json_encode( wp_list_pluck( $GLOBALS['bws_requests'], 1 ) ) );
BWS_Order_Events::run_comment_job( $ox->get_id(), 'cancelled', '' );
t( 'Storno nur einmal gemeldet', 1 === count( $comments() ) && 1 === count( $bws_mails() ) );

// Wartung bei bexio: automatisch später erneut versuchen.
$om = $mk( 'processing', 0 ); $om->delete_meta_data( BWS_Order_Sync::META_ORDER_ID ); $om->set_billing_email( 'wartung@muster.ch' ); $om->save();
as_unschedule_all_actions( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP );
$GLOBALS['bws_maintenance'] = true;
$thrown = false;
try { BWS_Order_Sync::run_job( $om->get_id() ); } catch ( Exception $e ) { $thrown = true; }
$next = as_next_scheduled_action( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP );
$om = wc_get_order( $om->get_id() );
t( 'Wartung: kein Fehlschlag, sondern neuer Versuch eingeplant', ! $thrown && is_int( $next ) && $next > time() + 500 && $next < time() + 700, var_export( $next, true ) );
t( 'Wartung: Notiz mit Zeitpunkt, Hinweis „Wartung“ statt „Scope“', false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $om->get_id() ) ), 'content' ), JSON_UNESCAPED_UNICODE ), 'Neuer Versuch automatisch' ) && false !== strpos( $om->get_meta( BWS_Order_Sync::META_ERROR ), 'Wartung' ) && false === strpos( $om->get_meta( BWS_Order_Sync::META_ERROR ), 'Scope' ), $om->get_meta( BWS_Order_Sync::META_ERROR ) );
as_unschedule_all_actions( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP );
try { BWS_Order_Sync::run_job( $om->get_id() ); } catch ( Exception $e ) {}
$next2 = as_next_scheduled_action( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP );
t( 'Wartung: zweiter Versuch nach 30 Minuten', is_int( $next2 ) && $next2 > time() + 1700, var_export( $next2, true ) );
for ( $k = 2; $k < count( BWS_Retry::DELAYS ); $k++ ) { as_unschedule_all_actions( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP ); try { BWS_Order_Sync::run_job( $om->get_id() ); } catch ( Exception $e ) {} }
as_unschedule_all_actions( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP );
$thrown = false;
try { BWS_Order_Sync::run_job( $om->get_id() ); } catch ( Exception $e ) { $thrown = true; }
t( 'Wartung: nach allen Versuchen endgültig fehlgeschlagen', $thrown && false === as_next_scheduled_action( 'bws_sync_order', array( $om->get_id() ), BWS_AS_GROUP ) );
$GLOBALS['bws_maintenance'] = false;
BWS_Order_Sync::run_job( $om->get_id() );
t( 'Nach der Wartung: Bestellung übertragen', (bool) wc_get_order( $om->get_id() )->get_meta( BWS_Order_Sync::META_ORDER_ID ) );
t( 'Fehler mit falschen Daten werden nicht wiederholt', ! ( new BWS_Exception( 'Produkt hat keine Artikelnummer (SKU).' ) )->is_temporary() && ( new BWS_Exception( 'x', 503, null, true ) )->is_temporary() );

// Rückerstattung.
$GLOBALS['bws_requests'] = array(); $GLOBALS['bws_mails'] = array();
$or = $mk( 'processing', 821 ); $or->set_payment_method_title( 'TWINT' ); $or->save();
$r1 = wc_create_refund( array( 'order_id' => $or->get_id(), 'amount' => 20, 'reason' => 'Artikel defekt' ) );
t( 'Rückerstattung: Job eingeplant', as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $or->get_id(), 'refund', (string) $r1->get_id() ), BWS_AS_GROUP ) );
BWS_Order_Events::run_comment_job( $or->get_id(), 'refund', (string) $r1->get_id() );
$c = $comments();
$rm = function () { return array_values( array_filter( $GLOBALS['bws_mails'], function ( $m ) { return false !== strpos( $m['subject'], 'erstattung' ); } ) ); };
t( 'Teilerstattung: Kommentar mit Betrag, Grund und Gutschrift-Hinweis', 1 === count( $c ) && '2.0/kb_order/821/comment' === $c[0][1] && false !== strpos( $c[0][2]['text'], '20.00' ) && false !== strpos( $c[0][2]['text'], 'Artikel defekt' ) && false !== strpos( $c[0][2]['text'], 'Gutschrift' ) && false !== strpos( $c[0][2]['text'], 'manuell' ) && false === $c[0][2]['is_public'], wp_json_encode( $c ) );
t( 'Teilerstattung: Mail an Shop', 1 === count( $rm() ) && 'shop@armatum.ch' === $rm()[0]['to'] && false !== strpos( $rm()[0]['subject'], 'Teilerstattung' ) && false !== strpos( $rm()[0]['subject'], '821' ), wp_json_encode( $rm() ) );
BWS_Order_Events::run_comment_job( $or->get_id(), 'refund', (string) $r1->get_id() );
t( 'Rückerstattung nur einmal gemeldet', 1 === count( $comments() ) && 1 === count( $rm() ) );
$r2 = wc_create_refund( array( 'order_id' => $or->get_id(), 'amount' => 100, 'reason' => '' ) );
BWS_Order_Events::run_comment_job( $or->get_id(), 'refund', (string) $r2->get_id() );
$c = $comments();
t( 'Zweite Erstattung = vollständig: Storno-Hinweis', 2 === count( $c ) && false !== strpos( $c[1][2]['text'], 'vollständig erstattet' ) && false !== strpos( $c[1][2]['text'], '100.00' ) && 2 === count( $rm() ) && false !== strpos( $rm()[1]['subject'], 'Rückerstattung' ), wp_json_encode( $c ) );
t( 'Rückerstattung: sonst nichts in bexio geändert', 2 === count( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'GET' !== $r[0]; } ) ), wp_json_encode( wp_list_pluck( $GLOBALS['bws_requests'], 1 ) ) );
$nolink = wc_create_order(); $nolink->add_product( $ship_product, 1 ); $nolink->calculate_totals(); $nolink->save();
$r3 = wc_create_refund( array( 'order_id' => $nolink->get_id(), 'amount' => 1 ) );
t( 'Rückerstattung ohne bexio-Auftrag: nichts', ! as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $nolink->get_id(), 'refund', (string) $r3->get_id() ), BWS_AS_GROUP ) );
BWS_Settings::save( array( 'refund_to_bexio' => 'no' ) );
$or2 = $mk( 'processing', 822 );
$r4 = wc_create_refund( array( 'order_id' => $or2->get_id(), 'amount' => 5 ) );
t( 'Rückerstattung melden abschaltbar', ! as_has_scheduled_action( BWS_Order_Events::HOOK_COMMENT, array( $or2->get_id(), 'refund', (string) $r4->get_id() ), BWS_AS_GROUP ) );
BWS_Settings::save( array( 'refund_to_bexio' => 'yes' ) );

// --- Tägliche Warn-Mail ---
BWS_Settings::save( array( 'health_mail' => 'yes', 'stock_mode' => 'from_bexio', 'order_statuses' => array( 'processing', 'on-hold' ), 'notify_email' => 'shop@armatum.ch' ) );
foreach ( wc_get_orders( array( 'limit' => -1, 'status' => array( 'processing', 'on-hold', 'completed' ) ) ) as $o ) { if ( ! $o->get_meta( '_bws_order_id' ) ) { $o->update_meta_data( '_bws_order_id', 1 ); $o->save(); } }
// 1.16.8: freie Positionen der früheren Tests als Befund
$freef = BWS_Health::findings( time() - 60 );
t( 'Tagesprüfung meldet freie Positionen (Ivo A2)', (bool) preg_grep( '/freier Position/', $freef ), wp_json_encode( $freef ) );
global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_bws_last_error','_bws_free_items')" ); wp_cache_flush();
update_option( BWS_Stock_Import::OPTION_LAST, array( 'time' => time() - HOUR_IN_SECONDS, 'errors' => 0 ) );
update_option( BWS_Status_Import::OPTION_LAST, array( 'time' => time() - 600, 'checked' => 0, 'paid' => 0, 'completed' => 0, 'errors' => 0 ) );
$since = time() - 60;
t( 'Warn-Mail: ohne Befund nichts', array() === BWS_Health::findings( $since ), wp_json_encode( BWS_Health::findings( $since ) ) );
$st = get_option( BWS_Health::OPTION_PRODUCTS ); $st['since'] = time() - 60; update_option( BWS_Health::OPTION_PRODUCTS, $st, false );
BWS_Health::incomplete_products(); // Bestehende Testprodukte als gemeldet markieren.
$np = new WC_Product_Simple(); $np->set_props( array( 'name' => 'Neues Produkt ohne alles', 'regular_price' => '9', 'status' => 'publish' ) ); $np->save();
$nv = new WC_Product_Variable(); $nv->set_props( array( 'name' => 'Neue Variante', 'status' => 'publish', 'sku' => 'NV-1', 'category_ids' => array( $c_waf ) ) ); $nv->save();
$va = new WC_Product_Variation(); $va->set_props( array( 'parent_id' => $nv->get_id(), 'regular_price' => '5', 'sku' => 'NV-1-A' ) ); $va->save();
$inc = BWS_Health::incomplete_products( false );
$txt = implode( "\n", $inc );
t( 'Neue Produkte: fehlendes Gewicht, Artikelnummer, Kategorie', 2 === count( $inc ) && false !== strpos( $txt, 'Neues Produkt ohne alles – fehlt: Kategorie, Gewicht, Artikelnummer' ) && false !== strpos( $txt, 'Neue Variante – fehlt: Gewicht (1 Variante(n))' ), $txt );
$f = BWS_Health::findings( $since );
t( 'Neue Produkte: in der Warn-Mail', (bool) array_filter( $f, function ( $x ) { return false !== strpos( $x, 'unvollständig' ); } ), wp_json_encode( $f, JSON_UNESCAPED_UNICODE ) );
t( 'Neue Produkte: nur einmal gemeldet', array() === BWS_Health::incomplete_products() );
$pre = wc_get_product( $va->get_id() ); $pre->set_weight( '0.5' ); $pre->save();
$old_p = new WC_Product_Simple(); $old_p->set_props( array( 'name' => 'Altes Produkt', 'regular_price' => '1', 'status' => 'publish' ) ); $old_p->set_date_created( time() - 30 * DAY_IN_SECONDS ); $old_p->save();
t( 'Alte Produkte (vor Einführung) nicht gemeldet', array() === BWS_Health::incomplete_products( false ) );
$st = get_option( BWS_Health::OPTION_PRODUCTS ); $st['since'] = time() + DAY_IN_SECONDS; update_option( BWS_Health::OPTION_PRODUCTS, $st, false );
$fid = as_enqueue_async_action( 'bws_sync_product', array( 4711 ), BWS_AS_GROUP );
ActionScheduler::store()->mark_failure( $fid );
ActionScheduler::logger()->log( $fid, 'Produkt #4711 hat keine Artikelnummer (SKU).' );
update_option( BWS_Stock_Import::OPTION_LAST, array( 'time' => time() - 40 * HOUR_IN_SECONDS, 'errors' => 0 ) );
$miss = wc_create_order(); $miss->set_billing_first_name( 'Hans' ); $miss->set_billing_email( 'hans@muster.ch' ); $miss->set_status( 'processing' ); $miss->set_date_created( time() - 2 * HOUR_IN_SECONDS ); $miss->save();
$miss->delete_meta_data( '_bws_order_id' ); $miss->save();
$ep = new WC_Product_Simple(); $ep->set_props( array( 'name' => 'Fehlerprodukt', 'regular_price' => '1', 'status' => 'publish' ) ); $ep->save(); update_post_meta( $ep->get_id(), '_bws_last_error', 'Produkt hat keine Artikelnummer (SKU).' );
$GLOBALS['bws_mails'] = array();
$found = BWS_Health::run();
$hm = array_values( array_filter( $GLOBALS['bws_mails'], function ( $m ) { return false !== strpos( $m['subject'], 'bexio-Abgleich' ); } ) );
$txt = wp_json_encode( $found, JSON_UNESCAPED_UNICODE );
t( 'Warn-Mail: fehlgeschlagene Aufgabe mit Fehlertext', false !== strpos( $txt, 'Artikel nach bexio' ) && false !== strpos( $txt, 'keine Artikelnummer' ), $txt );
t( 'Warn-Mail: Lagerabgleich veraltet', false !== strpos( $txt, 'Lagerabgleich: letzter erfolgreicher Lauf' ) );
t( 'Warn-Mail: Bestellung ohne bexio-Auftrag', false !== strpos( $txt, '#' . $miss->get_order_number() ) );
t( 'Warn-Mail: Produkt mit Fehler', false !== strpos( $txt, 'Fehlerprodukt' ) );
t( 'Warn-Mail verschickt', 1 === count( $hm ) && 'shop@armatum.ch' === $hm[0]['to'] && 4 === count( $found ), count( $found ) . ' ' . wp_json_encode( $hm ) );
$GLOBALS['bws_mails'] = array();
update_option( BWS_Stock_Import::OPTION_LAST, array( 'time' => time(), 'errors' => 0 ) ); $miss->update_meta_data( '_bws_order_id', 2 ); $miss->save(); delete_post_meta( $ep->get_id(), '_bws_last_error' );
BWS_Health::run();
t( 'Warn-Mail: gleicher Fehler nicht erneut, ohne Befund keine Mail', ! array_filter( $GLOBALS['bws_mails'], function ( $m ) { return false !== strpos( $m['subject'], 'bexio-Abgleich' ); } ) );
BWS_Health::ensure_schedule();
t( 'Warn-Mail täglich eingeplant', is_int( as_next_scheduled_action( BWS_Health::HOOK, array(), BWS_AS_GROUP ) ) );
BWS_Settings::save( array( 'health_mail' => 'no' ) );
BWS_Health::ensure_schedule();
t( 'Prüfung läuft auch ohne Mail weiter', is_int( as_next_scheduled_action( BWS_Health::HOOK, array(), BWS_AS_GROUP ) ) );
$fid2 = as_enqueue_async_action( 'bws_sync_order', array( 4712 ), BWS_AS_GROUP ); ActionScheduler::store()->mark_failure( $fid2 ); ActionScheduler::logger()->log( $fid2, 'Testfehler Auftrag' );
$GLOBALS['bws_mails'] = array();
$found2 = BWS_Health::run();
$rh = BWS_Health::rest_health();
t( 'Ohne Mail: Befund gespeichert, keine Mail', $found2 && ! array_filter( $GLOBALS['bws_mails'], function ( $m ) { return false !== strpos( $m['subject'], 'bexio-Abgleich' ); } ), wp_json_encode( $found2, JSON_UNESCAPED_UNICODE ) );
t( 'REST bws/v1/health liefert den Befund', $rh['findings'] === $found2 && false === $rh['mail_sent'] && false === $rh['mail_enabled'] && null !== $rh['last_run'], wp_json_encode( $rh, JSON_UNESCAPED_UNICODE ) );
$rr = rest_do_request( new WP_REST_Request( 'GET', '/bws/v1/health' ) );
t( 'REST bws/v1/health nur für Shop-Manager', in_array( $rr->get_status(), array( 401, 403 ), true ), (string) $rr->get_status() );
BWS_Settings::save( array( 'health_mail' => 'yes' ) );
// --- Produkt ohne Artikelnummer: kein fehlgeschlagener Job ---
BWS_Settings::save( array( 'sku_fallback' => 'no' ) );
$nsku = new WC_Product_Simple(); $nsku->set_props( array( 'name' => 'Noch ohne SKU', 'regular_price' => '5', 'status' => 'publish' ) ); $nsku->save();
$GLOBALS['bws_requests'] = array(); $thrown = false;
try { BWS_Product_Sync::run_job( $nsku->get_id() ); } catch ( Exception $e ) { $thrown = true; }
t( 'Produkt ohne SKU: Job ohne Fehler übersprungen', ! $thrown && ! get_post_meta( $nsku->get_id(), '_bws_last_error', true ) && ! $GLOBALS['bws_requests'] );

// --- TWINT-Abrechnung ---
$tw = function ( $total, $paid ) { $o = wc_create_order(); $o->set_payment_method( 'twint_regular' ); $o->set_billing_first_name( 'Kunde' ); $o->set_billing_last_name( (string) $total ); $o->set_total( $total ); $o->set_date_paid( strtotime( $paid ) ); $o->set_status( 'processing' ); $o->update_meta_data( '_bws_order_nr', 'AU-' . $total ); $o->save(); return $o; };
$t1 = $tw( 299, '2026-11-03 10:20' ); $t2 = $tw( 169.5, '2026-11-06 18:30' ); $t3 = $tw( 87.5, '2026-11-06 11:03' ); $t4 = $tw( 100, '2026-11-07 17:58' ); $t5 = $tw( 55, '2026-11-08 09:00' );
wc_create_refund( array( 'order_id' => $t2->get_id(), 'amount' => 169.5, 'reason' => 'Test' ) );
$csv  = "\xEF\xBB\xBF\"Datum Überweisung\";\"09.11.2026\"\n\"Datum Abrechnung\";\"09.11.2026\"\n\"Währung\";\"CHF\"\n";
$csv .= '"Überweisung am";"Transaktionsgebühr";"Währung";"Gutgeschriebener Betrag";"Kennung Verkaufsstelle";"UUID Store";"Betrag Transaktion";"Währung";"Transaktionsdatum";"Transaktionszeit";"Typ";"Order ID";"Terminal ID";"Transaktions-ID";"Händlertransaktions-ID"' . "\n";
$line = function ( $payout, $fee, $cred, $amount, $date, $type, $uuid, $ref ) { return "\"$payout\";\"$fee\";\"CHF\";\"$cred\";\"Webshop\";\"store\";\"$amount\";\"CHF\";\"$date\";\"10:00\";\"$type\";\"$uuid\";\"term\";\"tx\";\"$ref\"\n"; };
$u2 = '06d2e0db-b771-4da2-9e0a-7448a2940d1f';
$csv .= $line( '04.11.2026', '4.04', '294.96', '299', '03.11.2026', 'Product', 'aaaaaaaa-0000-0000-0000-000000000001', $t1->get_id() . '-jZwq' );
$csv .= $line( '09.11.2026', '2.29', '167.21', '169.5', '06.11.2026', 'Product', $u2, $t2->get_id() . '-RiQj' );
$csv .= $line( '09.11.2026', '1.18', '86.32', '87.5', '06.11.2026', 'Product', 'aaaaaaaa-0000-0000-0000-000000000003', $t3->get_id() . '-NCIc' );
$csv .= $line( '09.11.2026', '0.51', '36.99', '37.5', '07.11.2026', 'Product', 'aaaaaaaa-0000-0000-0000-000000000004', $t4->get_id() . '-fQ7O' );
$csv .= $line( '09.11.2026', '-2.29', '-167.21', '-169.5', '08.11.2026', 'Cancellation', 'bbbbbbbb-0000-0000-0000-000000000009', 'R-' . $u2 . '-HwKv' );
$csv .= $line( '09.11.2026', '1.00', '99.00', '100', '08.11.2026', 'Product', 'aaaaaaaa-0000-0000-0000-000000000005', '999999-XXXX' );
$parsed = BWS_Twint::parse( $csv );
t( 'TWINT: CSV gelesen', 6 === count( $parsed['rows'] ) && '09.11.2026' === $parsed['meta']['Datum Überweisung'] && '2026-11-04' === $parsed['rows'][0]['payout_date'] && 4.04 === $parsed['rows'][0]['fee'] );
$rep = BWS_Twint::report( $parsed );
$p9 = $rep['payouts']['2026-11-09']; $p4 = $rep['payouts']['2026-11-04'];
t( 'TWINT: nach Überweisung gruppiert, Totale', 2 === count( $rep['payouts'] ) && 5 === count( $p9['lines'] ) && abs( $p9['credited'] - ( 167.21 + 86.32 + 36.99 - 167.21 + 99 ) ) < 0.001 && abs( $p9['fee'] - ( 2.29 + 1.18 + 0.51 - 2.29 + 1 ) ) < 0.001 && 294.96 === $p4['credited'], wp_json_encode( array( $p9['credited'], $p9['fee'] ) ) );
$byref = array(); foreach ( $p9['lines'] as $l ) { $byref[ $l['row']['merchant_ref'] ] = $l; }
t( 'TWINT: Zahlung -> Bestellung mit bexio-Auftrag', $t3->get_id() === $byref[ $t3->get_id() . '-NCIc' ]['order_id'] && 'AU-87.5' === $byref[ $t3->get_id() . '-NCIc' ]['bexio'] && ! $byref[ $t3->get_id() . '-NCIc' ]['issues'] );
t( 'TWINT: Rückerstattung über TWINT-Order-ID zugeordnet', $t2->get_id() === $byref[ 'R-' . $u2 . '-HwKv' ]['order_id'] && $byref[ 'R-' . $u2 . '-HwKv' ]['refund'] && ! $byref[ 'R-' . $u2 . '-HwKv' ]['issues'], wp_json_encode( $byref[ 'R-' . $u2 . '-HwKv' ]['issues'] ) );
t( 'TWINT: Betragsabweichung erkannt', false !== strpos( implode( ' ', $byref[ $t4->get_id() . '-fQ7O' ]['issues'] ), 'Betrag weicht ab' ) );
t( 'TWINT: unbekannte Bestellung erkannt', array( 'Bestellung nicht gefunden' ) === $byref['999999-XXXX']['issues'] );
t( 'TWINT: noch nicht abgerechnete Zahlung', in_array( $t5->get_id(), wp_list_pluck( $rep['open'], 'order_id' ), true ) && ! in_array( $t3->get_id(), wp_list_pluck( $rep['open'], 'order_id' ), true ), wp_json_encode( wp_list_pluck( $rep['open'], 'order_id' ) ) );
t( 'TWINT: Bestellungen vermerkt (einmal)', 4 === BWS_Twint::mark_orders( $rep ) && 0 === BWS_Twint::mark_orders( $rep ) && 0 === strpos( wc_get_order( $t3->get_id() )->get_meta( '_bws_twint_payout' ), '2026-11-09|87.50|1.18' ) );
$ex = BWS_Twint::export_csv( $rep );
t( 'TWINT: Export mit Totalzeile', 0 === strpos( $ex, "\xEF\xBB\xBF" ) && false !== strpos( $ex, 'TOTAL' ) && false !== strpos( $ex, 'Rückerstattung' ) );
$bad = ''; try { BWS_Twint::parse( "a;b\n1;2" ); } catch ( Exception $e ) { $bad = $e->getMessage(); }
t( 'TWINT: falsche Datei abgelehnt', false !== strpos( $bad, 'keine TWINT-Abrechnung' ) );

// --- TWINT-Gutschrift ohne Portal (Protokoll des TWINT-Plugins) ---
global $wpdb;
$lt = $wpdb->prefix . 'twint_transactions_log';
$wpdb->query( "CREATE TABLE IF NOT EXISTS {$lt} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, pairing_id TEXT, order_id INTEGER, soap_action TEXT, api_method TEXT, request TEXT, response TEXT, soap_request TEXT, soap_response TEXT, exception_text TEXT, created_at TEXT)" );
$wpdb->query( "DELETE FROM {$lt}" );
$addlog = function ( $method, $order, $pairing, $ref, $amount, $fee, $at ) use ( $wpdb, $lt ) {
	$wpdb->insert( $lt, array( 'pairing_id' => $pairing, 'order_id' => $order, 'api_method' => $method, 'response' => wp_json_encode( array( 'id' => $pairing, 'merchantTransactionReference' => $ref, 'status' => 'SUCCESS', 'amount' => array( 'currency' => 'CHF', 'amount' => $amount ) ) ), 'soap_response' => null === $fee ? '[]' : '["<ns2:Order><ns2:Fee><Amount>' . $fee . '</Amount><Currency>CHF</Currency></ns2:Fee></ns2:Order>"]', 'created_at' => $at ) );
};
// Echte Werte der Abrechnung vom 04./09.11.2026.
$addlog( 'confirmOrder', 32837, 'p-32837', '32837-RKeP', 379.9, '5.13', '2026-11-01 13:22:25' );
$addlog( 'confirmOrder', 32947, 'p-32947', '32947-jZwq', 299, '4.04', '2026-11-03 10:20:21' );
$addlog( 'confirmOrder', 33510, 'p-33510', '33510-NCIc', 87.5, '1.18', '2026-11-06 11:03:06' );
$addlog( 'confirmOrder', 33519, '06d2e0db', '33519-RiQj', 169.5, '2.29', '2026-11-06 18:30:16' );
$addlog( 'confirmOrder', 33529, 'p-33529', '33529-fQ7O', 37.5, '0.51', '2026-11-07 17:58:23' );
$addlog( 'confirmOrder', 33531, 'p-33531', '33531-B9ob', 199, '2.69', '2026-11-07 18:27:00' );
$addlog( 'reverseOrder', 33519, '06d2e0db', 'R-06d2e0db-HwKv', 169.5, null, '2026-11-08 06:29:40' );
$addlog( 'confirmOrder', 33534, 'p-33534', '33534-Jp6y', 799, '10.79', '2026-11-08 15:34:00' );
$addlog( 'confirmOrder', 33534, 'p-33534', '33534-Jp6y', 799, '10.79', '2026-11-08 15:34:01' ); // doppelt protokolliert
$addlog( 'confirmOrder', 33535, 'p-33535', '33535-evM5', 150.3, '2.03', '2026-11-08 16:12:04' );
$addlog( 'confirmOrder', 33537, 'p-33537', '33537-rM5F', 261.9, '3.54', '2026-11-08 17:45:24' );
$addlog( 'confirmOrder', 33538, 'p-33538', '33538-ng74', 439.9, '5.94', '2026-11-08 20:33:24' );
$ledger = BWS_Twint::ledger( '2026-11-01' );
$rev = array_values( array_filter( $ledger, function ( $t ) { return $t['refund']; } ) );
t( 'TWINT-Protokoll: 11 Transaktionen, Duplikat ignoriert', 11 === count( $ledger ), (string) count( $ledger ) );
t( 'TWINT-Protokoll: Rückerstattung mit zurückerstatteter Kommission', 1 === count( $rev ) && -169.5 === $rev[0]['amount'] && -2.29 === $rev[0]['fee'] && -167.21 === $rev[0]['net'] );
t( 'TWINT: Gutschrift am nächsten Werktag', '2026-11-02' === BWS_Twint::payout_date( '2026-11-01' ) && '2026-11-04' === BWS_Twint::payout_date( '2026-11-03' ) && '2026-11-09' === BWS_Twint::payout_date( '2026-11-06' ) && '2026-11-09' === BWS_Twint::payout_date( '2026-11-08' ) );
$exp = BWS_Twint::expected( max( 35, (int) ceil( ( time() - strtotime( '2026-11-01' ) ) / DAY_IN_SECONDS ) + 2 ) ); // Fixe Testdaten vom November: Fenster mitwachsen lassen.
t( 'TWINT: Gutschrift 09.11. = 1948.42 wie Abrechnung', isset( $exp['2026-11-09'] ) && 9 === count( $exp['2026-11-09']['lines'] ) && abs( $exp['2026-11-09']['net'] - 1948.42 ) < 0.005 && abs( $exp['2026-11-09']['fee'] - 26.68 ) < 0.005, isset( $exp['2026-11-09'] ) ? wp_json_encode( array( $exp['2026-11-09']['net'], $exp['2026-11-09']['fee'] ) ) : '' );
t( 'TWINT: Gutschrift 04.11. = 294.96', abs( $exp['2026-11-04']['net'] - 294.96 ) < 0.005 );
$tw_days = max( 60, (int) ceil( ( time() - strtotime( '2026-11-01' ) ) / DAY_IN_SECONDS ) + 2 ); // Testdaten vom November: Fenster mitwachsen lassen.
$m = BWS_Twint::match_credit( 1948.42, $tw_days );
t( 'TWINT: Bankbetrag 1948.42 zugeordnet', is_array( $m ) && 9 === count( $m ) );
$m2 = BWS_Twint::match_credit( 294.96 + 374.77, $tw_days );
t( 'TWINT: Gutschrift über 2 Tage (Feiertag) gefunden', is_array( $m2 ) && array( 32837, 32947 ) === wp_list_pluck( $m2, 'order_id' ), wp_json_encode( $m2 ) );
t( 'TWINT: falscher Betrag -> nichts', null === BWS_Twint::match_credit( 1234.56 ) );
BWS_Settings::save( array( 'twint_payout_mail' => 'yes', 'notify_email' => 'shop@armatum.ch' ) );
delete_option( BWS_Twint::OPT_MAILED );
$GLOBALS['bws_mails'] = array();
add_filter( 'pre_option_timezone_string', function () { return 'Europe/Zurich'; } );
$today_fn = function () { return wp_date( 'Y-m-d' ); };
// Gutschriftsmail für "heute": Transaktion von gestern (Werktag) bzw. letztem Werktag.
$prev = new DateTime( 'now', wp_timezone() ); do { $prev->modify( '-1 day' ); } while ( BWS_Twint::payout_date( $prev->format( 'Y-m-d' ) ) !== $today_fn() && $prev > new DateTime( '-5 days', wp_timezone() ) );
$addlog( 'confirmOrder', 33600, 'p-33600', '33600-AbCd', 50, '0.68', $prev->format( 'Y-m-d' ) . ' 12:00:00' );
$sent = BWS_Twint::send_payout_mail();
$weekend = (int) wp_date( 'N' ) >= 6;
$tm = array_values( array_filter( $GLOBALS['bws_mails'], function ( $x ) { return false !== strpos( $x['subject'], 'TWINT-Gutschrift' ); } ) );
t( 'TWINT: Gutschriftsmail am Werktag (nicht am Wochenende)', $weekend ? ( ! $sent && ! $tm ) : ( $sent && 1 === count( $tm ) && false !== strpos( $tm[0]['subject'], '49.32' ) && false !== strpos( $tm[0]['message'], '#33600' ) ), wp_json_encode( $tm ) );
t( 'TWINT: Gutschriftsmail nur einmal pro Tag', ! BWS_Twint::send_payout_mail() );
BWS_Twint::ensure_schedule();
t( 'TWINT: Mail täglich eingeplant', is_int( as_next_scheduled_action( BWS_Twint::HOOK_MAIL, array(), BWS_AS_GROUP ) ) );

// --- TWINT: Rechnung automatisch ---
BWS_Settings::save( array( 'twint_invoice' => 'yes' ) );
$GLOBALS['bws_invoices'] = array();
$mkinv = function ( $kb_id, $method = 'twint_regular', $status = 'processing' ) {
	$o = wc_create_order(); $o->set_payment_method( $method ); $o->set_billing_first_name( 'Rita' ); $o->set_billing_last_name( 'Rechnung' ); $o->set_total( 89.9 );
	$o->set_date_paid( time() ); $o->set_status( $status ); $o->update_meta_data( '_bws_order_id', $kb_id ); $o->update_meta_data( '_bws_order_nr', 'AU-' . $kb_id ); $o->save();
	$GLOBALS['bws_kb'][ $kb_id ] = array( 'id' => $kb_id, 'document_nr' => 'AU-' . $kb_id, 'contact_id' => 77, 'title' => (string) $o->get_order_number(), 'total' => '89.90', 'is_valid_from' => gmdate( 'Y-m-d' ), 'positions' => array( array( 'id' => 1, 'type' => 'KbPositionArticle', 'amount' => '2.000000' ), array( 'id' => 2, 'type' => 'KbPositionCustom', 'amount' => '1.000000' ), array( 'id' => 3, 'type' => 'KbPositionText' ) ) );
	return $o;
};
$invreq = function () { return array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && ( preg_match( '#/invoice$#', $r[1] ) || preg_match( '#/issue$#', $r[1] ) ); } ) ); };
$ti = $mkinv( 950 );
as_unschedule_all_actions( BWS_Invoice::HOOK );
do_action( 'bws_order_synced', $ti, 950, array() );
t( 'TWINT-Rechnung: nach Übertragung eingeplant', as_has_scheduled_action( BWS_Invoice::HOOK, array( $ti->get_id() ), BWS_AS_GROUP ) );
$GLOBALS['bws_requests'] = array();
BWS_Invoice::run_job( $ti->get_id() );
$ti = wc_get_order( $ti->get_id() ); $ir = $invreq();
t( 'TWINT-Rechnung: aus Auftrag mit allen Positionen erstellt und ausgestellt', 2 === count( $ir ) && '2.0/kb_order/950/invoice' === $ir[0][1] && 3 === count( $ir[0][2]['positions'] ) && 'KbPositionCustom' === $ir[0][2]['positions'][1]['type'] && '2.000000' === $ir[0][2]['positions'][0]['amount'] && '1.000000' === $ir[0][2]['positions'][1]['amount'] && ! isset( $ir[0][2]['positions'][2]['amount'] ) && '2.0/kb_invoice/7950/issue' === $ir[1][1], wp_json_encode( $ir ) );
$notes = wp_list_pluck( wc_get_order_notes( array( 'order_id' => $ti->get_id() ) ), 'content' );
t( 'TWINT-Rechnung: Nummer am Auftrag und in der Notiz', 7950 === (int) $ti->get_meta( '_bws_invoice_id' ) && 'RE-950' === $ti->get_meta( '_bws_invoice_nr' ) && false !== strpos( implode( ' ', $notes ), 'Rechnung RE-950 aus Auftrag AU-950 erstellt (TWINT) und ausgestellt' ), wp_json_encode( $notes ) );
$GLOBALS['bws_requests'] = array();
BWS_Invoice::run_job( $ti->get_id() );
as_unschedule_all_actions( BWS_Invoice::HOOK );
do_action( 'bws_order_synced', $ti, 950, array() );
t( 'TWINT-Rechnung: keine zweite Rechnung', ! $invreq() && ! as_has_scheduled_action( BWS_Invoice::HOOK, array( $ti->get_id() ), BWS_AS_GROUP ) );
$tb = $mkinv( 951, 'bacs' );
do_action( 'bws_order_synced', $tb, 951, array() );
t( 'TWINT-Rechnung: Banküberweisung nicht', ! as_has_scheduled_action( BWS_Invoice::HOOK, array( $tb->get_id() ), BWS_AS_GROUP ) && ! BWS_Invoice::eligible( $tb ) );
$tu = $mkinv( 952, 'twint_regular', 'pending' ); $tu->set_date_paid( null ); $tu->save();
t( 'TWINT-Rechnung: unbezahlt nicht', ! BWS_Invoice::eligible( $tu ) );
$tc = $mkinv( 953, 'twint_regular', 'cancelled' );
t( 'TWINT-Rechnung: storniert nicht', ! BWS_Invoice::eligible( $tc ) );
BWS_Settings::save( array( 'twint_invoice' => 'no' ) );
$toff = $mkinv( 954 );
t( 'TWINT-Rechnung: ausgeschaltet nicht', ! BWS_Invoice::eligible( $toff ) );
BWS_Settings::save( array( 'twint_invoice' => 'yes' ) );
$te = $mkinv( 955, 'twint_express' );
$GLOBALS['bws_invoices'] = array( array( 'id' => 8123, 'document_nr' => 'RE-HAND', 'contact_id' => 77, 'title' => (string) $te->get_order_number(), 'total' => '89.90', 'kb_item_status_id' => 8, 'is_valid_from' => gmdate( 'Y-m-d' ) ) );
$GLOBALS['bws_requests'] = array();
BWS_Invoice::run_job( $te->get_id() );
$te = wc_get_order( $te->get_id() );
t( 'TWINT-Rechnung: vorhandene Rechnung nur verknüpft', ! $invreq() && 8123 === (int) $te->get_meta( '_bws_invoice_id' ), wp_json_encode( $invreq() ) );
$GLOBALS['bws_invoices'] = array();
$tf = $mkinv( 956 );
$GLOBALS['bws_issue_fail'] = true; $GLOBALS['bws_requests'] = array();
BWS_Invoice::run_job( $tf->get_id() );
unset( $GLOBALS['bws_issue_fail'] );
$tf = wc_get_order( $tf->get_id() );
$notes = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $tf->get_id() ) ), 'content' ) );
t( 'TWINT-Rechnung: Ausstellen scheitert -> Entwurf vermerkt, ID gespeichert', 7956 === (int) $tf->get_meta( '_bws_invoice_id' ) && false !== strpos( $notes, 'Entwurf' ), $notes );
$GLOBALS['bws_requests'] = array();
BWS_Invoice::run_job( $tf->get_id() );
t( 'TWINT-Rechnung: danach keine zweite Rechnung', ! $invreq() );

// --- Verknüpfter bexio-Artikel gelöscht, Artikelnummer gehört anderem Artikel ---
$pdel = new WC_Product_Simple(); $pdel->set_name( 'Adapter gelöscht' ); $pdel->set_sku( 'DEL-1' ); $pdel->set_regular_price( '19.90' ); $pdel->save();
update_post_meta( $pdel->get_id(), '_bws_article_id', 9404 );
$GLOBALS['bws_requests'] = array();
$rid = BWS_Product_Sync::sync( wc_get_product( $pdel->get_id() ) );
$creates = array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && '2.0/article' === $r[1]; } );
t( 'Gelöschter bexio-Artikel: mit bestehendem Artikel gleicher Nummer verknüpft statt neu angelegt', 1980 === (int) $rid && 1980 === (int) get_post_meta( $pdel->get_id(), '_bws_article_id', true ) && ! $creates, wp_json_encode( $GLOBALS['bws_requests'] ) );
$pdel->delete( true );

// --- API-Token: ungültiger oder vom Browser ausgefüllter Token ersetzt den gespeicherten nicht ---
$bad_token = function ( $pre, $args, $url ) {
	if ( false !== strpos( $url, '3.0/users/me' ) && 'Bearer ' . str_repeat( 'x', 50 ) === $args['headers']['Authorization'] ) return resp( array( 'message' => 'Unauthorized' ), 401 );
	return $pre;
};
add_filter( 'pre_http_request', $bad_token, 30, 3 );
t( 'Token-Prüfung: kurzes Passwort abgelehnt', '' !== BWS_Admin::check_token( 'MeinWpPass!23' ) );
t( 'Token-Prüfung: von bexio abgelehnt (401)', false !== strpos( BWS_Admin::check_token( str_repeat( 'x', 50 ) ), '401' ) );
t( 'Token-Prüfung: gültiger Token übernommen', '' === BWS_Admin::check_token( str_repeat( 'y', 50 ) ) );
remove_filter( 'pre_http_request', $bad_token, 30 );

// --- Occasion (Einzelstück): Bestand 0 -> nicht vorrätig statt Lieferrückstand ---
$occ_cat = wp_insert_term( 'Gebrauchtwaffen / Occasionen', 'product_cat', array( 'slug' => 'gebrauchtwaffen-und-occasionen-kaufen-armatum' ) );
$pocc = new WC_Product_Simple(); $pocc->set_name( 'AK-47 gebraucht' ); $pocc->set_sku( 'A0101793' ); $pocc->set_regular_price( '900' ); $pocc->set_manage_stock( true ); $pocc->set_stock_quantity( 1 ); $pocc->set_category_ids( array( $occ_cat['term_id'] ) ); $pocc->save();
BWS_Stock_Import::apply( wc_get_product( $pocc->get_id() ), 0 );
$pocc = wc_get_product( $pocc->get_id() );
t( 'Lagerimport: Occasion bei Bestand 0 nicht vorrätig, keine Nachbestellung', 'outofstock' === $pocc->get_stock_status() && 'no' === $pocc->get_backorders(), $pocc->get_stock_status() . '/' . $pocc->get_backorders() );
$pset = new WC_Product_Simple(); $pset->set_name( 'Set gebraucht' ); $pset->set_sku( 'RCBS-09088-OCC' ); $pset->set_regular_price( '50' ); $pset->set_manage_stock( true ); $pset->set_stock_quantity( 0 ); $pset->set_backorders( 'notify' ); $pset->save();
BWS_Stock_Import::apply( wc_get_product( $pset->get_id() ), 0 );
$pset = wc_get_product( $pset->get_id() );
t( 'Lagerimport: SKU -OCC wird zurück auf nicht vorrätig gesetzt', 'outofstock' === $pset->get_stock_status() && 'no' === $pset->get_backorders(), $pset->get_stock_status() );
$pocc->delete( true ); $pset->delete( true );

// --- Hinweis Waffe auf Kundenbestellung (Textposition) ---
$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->prefix . 'woocommerce_attribute_taxonomies', array( 'attribute_name' => 'erwerb', 'attribute_label' => 'Erwerbsbedingungen', 'attribute_type' => 'select', 'attribute_orderby' => 'menu_order', 'attribute_public' => 0 ) );
delete_transient( 'wc_attribute_taxonomies' ); WC_Cache_Helper::invalidate_cache_group( 'woocommerce-attributes' );
register_taxonomy( 'pa_erwerb', 'product' );
$t_wes  = wp_insert_term( 'WES', 'pa_erwerb' );
$t_ammo = wp_insert_term( 'Munition', 'pa_erwerb' );
$t_id   = wp_insert_term( 'Ausweiskopie', 'pa_erwerb' );
$wf = function () use ( $t_wes ) { return array( (int) $t_wes['term_id'] ); };
$af = function () use ( $t_ammo ) { return array( (int) $t_ammo['term_id'] ); };
add_filter( 'bws_weapon_term_ids', $wf ); add_filter( 'bws_ammo_term_ids', $af );
$mkp = function ( $name, array $term_ids, $cats = array() ) {
	$p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_regular_price( '1000' ); $p->set_manage_stock( true ); $p->set_stock_quantity( 0 ); $p->set_backorders( 'notify' );
	$a = new WC_Product_Attribute(); $a->set_id( 1 ); $a->set_name( 'pa_erwerb' ); $a->set_options( $term_ids ); $a->set_visible( true );
	$p->set_attributes( array( $a ) ); $p->set_category_ids( $cats ); $p->save();
	return $p;
};
$mko = function ( WC_Product $p, $backordered ) {
	$o = wc_create_order(); $iid = $o->add_product( $p, 1 );
	if ( $backordered ) { wc_add_order_item_meta( $iid, 'Backordered', 1 ); }
	$o->calculate_totals(); return wc_get_order( $o->get_id() );
};
$has_note = function ( WC_Order $o ) { foreach ( BWS_Order_Sync::build_positions( $o ) as $pos ) { if ( 'KbPositionText' === $pos['type'] && false !== strpos( $pos['text'], 'extra für dich' ) ) return true; } return false; };
$gun_b = $mkp( 'Büchse auf Bestellung', array( (int) $t_wes['term_id'] ) );
t( 'Kundenbestellung: Waffe im Rückstand -> Hinweis', $has_note( $mko( $gun_b, true ) ) );
$gun_s = $mkp( 'Lagerbüchse', array( (int) $t_wes['term_id'] ) ); $gun_s->set_stock_quantity( 3 ); $gun_s->save();
t( 'Kundenbestellung: Lagerwaffe -> kein Hinweis', ! $has_note( $mko( wc_get_product( $gun_s->get_id() ), false ) ) );
$ammo_b = $mkp( 'Munition', array( (int) $t_ammo['term_id'], (int) $t_wes['term_id'] ) );
t( 'Kundenbestellung: Munition -> kein Hinweis', ! $has_note( $mko( $ammo_b, true ) ) );
$id_b = $mkp( 'Messer', array( (int) $t_id['term_id'] ) );
t( 'Kundenbestellung: nur Ausweiskopie -> kein Hinweis', ! $has_note( $mko( $id_b, true ) ) );
$occ_c = wp_insert_term( 'Occasionen Test', 'product_cat', array( 'slug' => 'occasionen-test' ) );
$occ_b = $mkp( 'Occasion', array( (int) $t_wes['term_id'] ), array( $occ_c['term_id'] ) );
t( 'Kundenbestellung: Occasion -> kein Hinweis', ! $has_note( $mko( $occ_b, true ) ) );
BWS_Settings::save( array( 'special_order_note' => '' ) );
t( 'Kundenbestellung: leerer Text -> kein Hinweis', ! $has_note( $mko( $gun_b, true ) ) );
remove_filter( 'bws_weapon_term_ids', $wf ); remove_filter( 'bws_ammo_term_ids', $af );

// --- Seriennummer-Kopie: Lieferantencode ohne führende 0 ---
$sums = BWS_Stock_Import::serial_stock( array(
	array( 'id' => 4377, 'intern_code' => '086099', 'deliverer_code' => '', 'is_stock' => true, 'stock_nr' => 0 ),
	array( 'id' => 4231, 'intern_code' => 'BL920071', 'deliverer_code' => '86099', 'is_stock' => true, 'stock_nr' => 1 ),
), 'stock_nr' );
t( 'Seriennummer: Lieferantencode 86099 zählt für Hauptartikel 086099', isset( $sums['086099'] ) && 1.0 === (float) $sums['086099']['stock'], wp_json_encode( $sums ) );
$copies = get_option( BWS_Order_Sync::OPTION_SERIAL_COPIES );
t( 'Seriennummer: Kopie unter 086099 für Bestellungen gemerkt', isset( $copies['086099'][4231] ) );
$pz = new WC_Product_Simple(); $pz->set_name( 'Nur im Shop' ); $pz->set_sku( '0012345' ); $pz->set_regular_price( '1' ); $pz->save();
$sums = BWS_Stock_Import::serial_stock( array( array( 'id' => 9, 'intern_code' => 'SN1', 'deliverer_code' => '12345', 'is_stock' => true, 'stock_nr' => 2 ) ), 'stock_nr' );
t( 'Seriennummer: Shop-SKU mit zwei führenden Nullen gefunden', isset( $sums['0012345'] ) );
$sums = BWS_Stock_Import::serial_stock( array( array( 'id' => 9, 'intern_code' => 'SN1', 'deliverer_code' => '99999', 'is_stock' => true, 'stock_nr' => 2 ) ), 'stock_nr' );
t( 'Seriennummer: unbekannter Code bleibt unzugeordnet', ! $sums );
$pz->delete( true );

// --- Verkaufsdaten und Lager-Tagesstand (1.14.0) ---
$GLOBALS['sales_articles'] = array(
	array( 'id' => 4377, 'intern_code' => '086099', 'intern_name' => 'Echelon', 'deliverer_code' => '', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0, 'purchase_price' => '800.00', 'sale_price' => '1290.00' ),
	array( 'id' => 4231, 'intern_code' => 'BL920071', 'intern_name' => 'Echelon SN', 'deliverer_code' => '86099', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 0, 'purchase_price' => '750.00', 'sale_price' => '1290.00' ),
	array( 'id' => 238, 'intern_code' => 'M3-1', 'intern_name' => '3M Gehörschutz', 'deliverer_code' => '7100101182', 'is_stock' => true, 'stock_nr' => 4, 'stock_available_nr' => 3, 'purchase_price' => '20.00', 'sale_price' => '39.00' ),
	array( 'id' => 9, 'intern_code' => 'DL-1', 'intern_name' => 'Montage', 'deliverer_code' => '', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0, 'purchase_price' => '', 'sale_price' => '50.00' ),
);
$GLOBALS['sales_docs'] = array(
	'kb_invoice' => array(
		1 => array( 'id' => 1, 'document_nr' => 'RE-00001', 'title' => 'Laden', 'contact_id' => 70, 'user_id' => 7, 'kb_item_status_id' => 9, 'api_reference' => null, 'is_valid_from' => '2026-12-01', 'mwst_type' => 0, 'mwst_is_net' => false, 'currency_id' => 1, 'updated_at' => '2026-12-01 10:00:00',
			'positions' => array(
				array( 'id' => 11, 'type' => 'KbPositionArticle', 'pos' => '1', 'article_id' => 4231, 'amount' => '1.000000', 'unit_name' => 'Stk', 'unit_price' => '1200.000000', 'discount_in_percent' => '0.000000', 'position_total' => '1200.000000', 'tax_value' => '8.10', 'text' => '<p>Echelon <b>SN</b></p>' ),
				array( 'id' => 12, 'type' => 'KbPositionText', 'text' => 'Danke' ),
				array( 'id' => 13, 'type' => 'KbPositionDiscount', 'text' => 'Rabatt', 'is_percentual' => true, 'value' => '10.000000', 'discount_total' => '120.000000' ),
			) ),
		2 => array( 'id' => 2, 'document_nr' => 'RE-00002', 'title' => 'WooCommerce Bestellung #55', 'contact_id' => 71, 'user_id' => 7, 'kb_item_status_id' => 19, 'api_reference' => 'woocommerce-55', 'is_valid_from' => '2026-12-02', 'mwst_type' => 0, 'mwst_is_net' => true, 'currency_id' => 1, 'updated_at' => '2026-12-02 10:00:00',
			'positions' => array( array( 'id' => 21, 'type' => 'KbPositionArticle', 'pos' => '1', 'article_id' => 238, 'amount' => '2.000000', 'unit_name' => 'Stk', 'unit_price' => '36.000000', 'discount_in_percent' => '0', 'position_total' => '72.000000', 'tax_value' => '8.10', 'text' => '3M' ) ) ),
		3 => array( 'id' => 3, 'document_nr' => 'RE-00003', 'title' => 'Alt', 'contact_id' => 70, 'kb_item_status_id' => 9, 'is_valid_from' => '2023-06-01', 'updated_at' => '2023-06-01 10:00:00', 'positions' => array() ),
	),
	'kb_order' => array(
		5 => array( 'id' => 5, 'document_nr' => 'AU-00005', 'title' => 'Laden Auftrag', 'contact_id' => 70, 'user_id' => 99, 'kb_item_status_id' => 5, 'is_valid_from' => '2026-12-03', 'mwst_type' => 0, 'mwst_is_net' => false, 'currency_id' => 1, 'updated_at' => '2026-12-03 10:00:00',
			'positions' => array( array( 'id' => 51, 'type' => 'KbPositionCustom', 'pos' => '1', 'amount' => '1', 'unit_price' => '50', 'position_total' => '50', 'tax_value' => '8.10', 'text' => 'Reparatur' ) ) ),
	),
);
$sales_mock = function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.bexio.com/' ) ) { return $pre; }
	$path = preg_replace( '#\?.*$#', '', substr( $url, strlen( 'https://api.bexio.com/' ) ) );
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $qa );
	$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
	if ( 'GET' === $args['method'] && '2.0/article' === $path ) return resp( array_slice( $GLOBALS['sales_articles'], (int) ( $qa['offset'] ?? 0 ), (int) ( $qa['limit'] ?? 500 ) ) );
	if ( 'GET' === $args['method'] && '2.0/contact' === $path ) return resp( (int) ( $qa['offset'] ?? 0 ) ? array() : array( array( 'id' => 70, 'nr' => 'K-70', 'contact_type_id' => 2 ), array( 'id' => 71, 'nr' => 'K-71', 'contact_type_id' => 1 ) ) );
	if ( 'GET' === $args['method'] && '3.0/users' === $path ) return resp( array( array( 'id' => 7, 'firstname' => 'Pascal', 'lastname' => 'Test' ) ) );
	if ( 'POST' === $args['method'] && preg_match( '#^2\.0/(kb_invoice|kb_order|kb_offer)/search$#', $path, $mm ) && 'is_valid_from' === ( $body[0]['field'] ?? '' ) ) {
		if ( 'kb_offer' === $mm[1] ) return resp( array( 'message' => 'Forbidden' ), 403 );
		$GLOBALS['sales_search_from'] = $body[0]['value'];
		$out = array();
		foreach ( $GLOBALS['sales_docs'][ $mm[1] ] as $d ) { if ( $d['is_valid_from'] >= $body[0]['value'] ) { $l = $d; unset( $l['positions'] ); $out[] = $l; } }
		return resp( array_slice( $out, (int) ( $qa['offset'] ?? 0 ), (int) ( $qa['limit'] ?? 500 ) ) );
	}
	if ( 'GET' === $args['method'] && preg_match( '#^2\.0/(kb_invoice|kb_order)/(\d+)$#', $path, $mm ) && isset( $GLOBALS['sales_docs'][ $mm[1] ][ (int) $mm[2] ] ) ) {
		$GLOBALS['sales_fetched'][] = $mm[1] . '/' . $mm[2];
		return resp( $GLOBALS['sales_docs'][ $mm[1] ][ (int) $mm[2] ] );
	}
	return $pre;
};
add_filter( 'pre_http_request', $sales_mock, 30, 3 );
BWS_Settings::save( array( 'sales_import' => 'yes', 'sales_since' => '2024-01-01', 'sales_offers' => 'yes', 'stock_mode' => 'off' ) );
$run_sales = function () { $GLOBALS['sales_fetched'] = array(); BWS_Sales::start(); $n = 0; while ( BWS_Sales::step( PHP_INT_MAX ) && $n++ < 50 ) {} };
$run_sales();
global $wpdb;
$st   = BWS_Sales::stock_table();
$sl   = BWS_Sales::sales_table();
$snap = $wpdb->get_results( "SELECT article_id, code FROM {$st}", OBJECT_K );
t( 'Tagesstand: nur Lagerartikel', 3 === count( $snap ) && ! isset( $snap['9'] ), wp_json_encode( array_keys( $snap ) ) );
$snap = $wpdb->get_results( "SELECT article_id, main_code, purchase_price, stock_available_nr FROM {$st}", OBJECT_K );
t( 'Tagesstand: Kopie zeigt auf Hauptartikel 086099', '086099' === $snap[4231]->main_code );
t( 'Tagesstand: echter Lieferantencode bleibt eigener Hauptartikel', 'M3-1' === $snap[238]->main_code && 3.0 === (float) $snap[238]->stock_available_nr && 20.0 === (float) $snap[238]->purchase_price );
t( 'Verkauf: erster Lauf ab Startdatum', '2024-01-01' === $GLOBALS['sales_search_from'] );
$rows = $wpdb->get_results( "SELECT * FROM {$sl} ORDER BY doc_id, id" );
t( 'Verkauf: 4 Positionen (ohne Text, ohne Beleg vor Startdatum)', 4 === count( $rows ), count( $rows ) );
$r = $rows[0];
t( 'Verkauf: Seriennummer-Position mit Hauptartikel und EK', 'BL920071' === $r->product_code && '086099' === $r->main_code && 750.0 === (float) $r->purchase_price, wp_json_encode( $r ) );
t( 'Verkauf: Brutto-Beleg -> Netto gerechnet', 1200.0 === (float) $r->total_gross && 1110.08 === (float) $r->total_net, $r->total_net );
t( 'Verkauf: Laden, Kontaktnr, Verkäufer, Text ohne HTML', 'Laden' === $r->channel && 'K-70' === $r->contact_nr && 'Person' === $r->contact_type && 'Pascal Test' === $r->seller && 'Echelon SN' === $r->description, wp_json_encode( $r ) );
t( 'Verkauf: Rabattposition mit Dokumentnummer, negativ', 'Rabatt' === $rows[1]->pos_type && 'RE-00001' === $rows[1]->doc_nr && -120.0 === (float) $rows[1]->total_gross && 10.0 === (float) $rows[1]->discount_pct, wp_json_encode( $rows[1] ) );
t( 'Verkauf: Shop-Rechnung storniert markiert', 'Shop' === $rows[2]->channel && 55 === (int) $rows[2]->wc_order_id && 1 === (int) $rows[2]->cancelled && 'Storniert' === $rows[2]->status && 'Firma' === $rows[2]->contact_type );
t( 'Verkauf: Netto-Beleg -> Brutto gerechnet', 72.0 === (float) $rows[2]->total_net && 77.83 === (float) $rows[2]->total_gross );
t( 'Verkauf: Auftrag mit freier Position', 'order' === $rows[3]->doc_type && 'Frei' === $rows[3]->pos_type && '' === $rows[3]->seller );
$last = get_option( BWS_Sales::OPTION_LAST );
t( 'Verkauf: fehlende Berechtigung Angebote gemeldet', array( 'kb_offer_show' ) === $last['missing_scopes'], wp_json_encode( $last ) );
t( 'Verkauf: Befund in täglicher Prüfung', false !== strpos( (string) BWS_Sales::finding(), 'kb_offer_show' ) );

// Zweiter Lauf: nur geänderte Belege holen, EK bleibt, gelöschte entfernt.
$GLOBALS['sales_articles'][1]['purchase_price'] = '999.00';
$GLOBALS['sales_docs']['kb_invoice'][1]['updated_at'] = '2026-12-05 09:00:00';
unset( $GLOBALS['sales_docs']['kb_order'][5] );
BWS_Settings::save( array( 'sales_offers' => 'no' ) );
$run_sales();
t( 'Verkauf: danach nur letzte 62 Tage geprüft', $GLOBALS['sales_search_from'] > '2024-01-01' );
t( 'Verkauf: nur geänderter Beleg neu geholt', array( 'kb_invoice/1' ) === $GLOBALS['sales_fetched'], wp_json_encode( $GLOBALS['sales_fetched'] ) );
t( 'Verkauf: EK zum Verkaufszeitpunkt bleibt', 750.0 === (float) $wpdb->get_var( "SELECT purchase_price FROM {$sl} WHERE pos_id = 11" ) );
t( 'Verkauf: in bexio gelöschter Auftrag entfernt', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sl} WHERE doc_type = 'order'" ) );
t( 'Verkauf: ohne fehlende Berechtigung kein Befund', null === BWS_Sales::finding() );

// REST: nur Administratoren, nicht cachebar.
wp_set_current_user( 0 );
t( 'REST sales: anonym verboten', 401 === rest_do_request( new WP_REST_Request( 'GET', '/bws/v1/sales' ) )->get_status() );
$admin_id = (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) )[0];
wp_set_current_user( $admin_id );
$req = new WP_REST_Request( 'GET', '/bws/v1/sales' ); $req->set_query_params( array( 'from' => '2026-12-01', 'channel' => 'Laden' ) );
$res = rest_do_request( $req ); $d = $res->get_data();
t( 'REST sales: Filter Laden', 200 === $res->get_status() && 2 === $d['total'] && '086099' === $d['rows'][0][ array_search( 'main_code', $d['columns'], true ) ], wp_json_encode( $d ) );
t( 'REST sales: no-store', false !== strpos( (string) ( $res->get_headers()['Cache-Control'] ?? '' ), 'no-store' ) );
$req = new WP_REST_Request( 'GET', '/bws/v1/stock' ); $req->set_query_params( array( 'main_code' => '086099' ) );
$d = rest_do_request( $req )->get_data();
t( 'REST stock: Tagesstand nach Hauptartikel', 2 === $d['total'] && wp_date( 'Y-m-d' ) === $d['date'], wp_json_encode( $d ) );
$d = rest_do_request( new WP_REST_Request( 'GET', '/bws/v1/sales/status' ) )->get_data();
t( 'REST status', true === $d['initial_done'] && 3 === $d['rows'], wp_json_encode( $d ) );
wp_set_current_user( 0 );
remove_filter( 'pre_http_request', $sales_mock, 30 );
BWS_Settings::save( array( 'sales_import' => 'no' ) );

// Rebuild holt auch unveränderte Belege neu.
add_filter( 'pre_http_request', $sales_mock, 30, 3 );
BWS_Settings::save( array( 'sales_import' => 'yes' ) );
$GLOBALS['sales_fetched'] = array(); BWS_Sales::start( true ); $n = 0; while ( BWS_Sales::step( PHP_INT_MAX ) && $n++ < 50 ) {}
t( 'Verkauf: Rebuild holt alle Belege neu', in_array( 'kb_invoice/2', $GLOBALS['sales_fetched'], true ), wp_json_encode( $GLOBALS['sales_fetched'] ) );
delete_option( BWS_Sales::OPTION_DATA );
$run_sales();
t( 'Verkauf: neue Datenversion -> alles neu geholt', in_array( 'kb_invoice/2', $GLOBALS['sales_fetched'], true ) );
$run_sales();
t( 'Verkauf: danach wieder nur Änderungen', ! in_array( 'kb_invoice/2', $GLOBALS['sales_fetched'], true ) );
remove_filter( 'pre_http_request', $sales_mock, 30 );
BWS_Settings::save( array( 'sales_import' => 'no' ) );

// --- 1.14.1: Lagerimport-Ausnahmen pro Produkt, Bündel aus Basisartikel ---
$GLOBALS['bws_bexio_articles'] = array(
	array( 'id' => 801, 'intern_code' => 'FR100', 'is_stock' => true, 'stock_nr' => 760, 'stock_available_nr' => 760 ),
	array( 'id' => 802, 'intern_code' => 'FR100-1000', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	array( 'id' => 803, 'intern_code' => 'SKIP-1', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
);
$mkb = function ( $sku, $qty ) { $p = new WC_Product_Simple(); $p->set_props( array( 'name' => $sku, 'sku' => $sku, 'regular_price' => '10', 'manage_stock' => true, 'stock_quantity' => $qty ) ); $p->save(); return $p; };
$base = $mkb( 'FR100', 1 );
$bund = $mkb( 'FR100-1000', 15 ); $bund->update_meta_data( '_bws_stock_from', 'FR100' ); $bund->update_meta_data( '_bws_stock_factor', '50' ); $bund->save();
$skip = $mkb( 'SKIP-1', 7 ); $skip->update_meta_data( '_bws_skip_stock_import', 'yes' ); $skip->save();
BWS_Settings::save( array( 'stock_field' => 'stock_nr' ) );
BWS_Stock_Import::run();
t( 'Lager: Basisartikel aus bexio', 760 === wc_get_product( $base->get_id() )->get_stock_quantity() );
t( 'Lager: Bündel = Basis / 50 (abgerundet)', 15 === wc_get_product( $bund->get_id() )->get_stock_quantity(), wc_get_product( $bund->get_id() )->get_stock_quantity() );
t( 'Lager: Ausnahme bleibt unverändert', 7 === wc_get_product( $skip->get_id() )->get_stock_quantity() );
$GLOBALS['bws_bexio_articles'][0]['stock_nr'] = 49;
BWS_Stock_Import::run();
t( 'Lager: Bündel bei Basis 49 -> 0', 0 === wc_get_product( $bund->get_id() )->get_stock_quantity() );
// 1.16.11: Konfigurator-Sets (Salome 30.12.): Bestand = knappstes Teil, Bestellung in Teile aufgelöst, kein eigener bexio-Artikel.
$GLOBALS['bws_bexio_articles'][] = array( 'id' => 811, 'intern_code' => 'SETT-A', 'intern_name' => 'Setteil Alpha', 'is_stock' => true, 'stock_nr' => 3, 'stock_available_nr' => 3 );
$GLOBALS['bws_bexio_articles'][] = array( 'id' => 812, 'intern_code' => 'SETT-B', 'intern_name' => 'Setteil Beta', 'is_stock' => true, 'stock_nr' => 5, 'stock_available_nr' => 5 );
$pa = $mkb( 'SETT-A', 0 ); $pa->set_name( 'Setteil Alpha' ); $pa->set_regular_price( '100' ); $pa->save(); update_post_meta( $pa->get_id(), '_bws_article_id', 811 );
$pb = $mkb( 'SETT-B', 0 ); $pb->set_name( 'Setteil Beta' ); $pb->set_regular_price( '50' ); $pb->save(); update_post_meta( $pb->get_id(), '_bws_article_id', 812 );
$setp = $mkb( 'SET-ALPHA', 9 ); $setp->set_name( 'Set Alpha Beta' ); $setp->set_regular_price( '180' ); $setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, SETT-B x2' ); $setp->save();
t( 'Set: Teile gelesen (Menge mit : und x)', array( 'SETT-A' => 1.0, 'SETT-B' => 2.0 ) === BWS_Util::set_parts( wc_get_product( $setp->get_id() ) ), wp_json_encode( BWS_Util::set_parts( wc_get_product( $setp->get_id() ) ) ) );
t( 'Set: kein eigener bexio-Artikel', ! BWS_Product_Sync::is_syncable( wc_get_product( $setp->get_id() ) ) && BWS_Product_Sync::is_syncable( wc_get_product( $pa->get_id() ) ) );
BWS_Stock_Import::run();
t( 'Set: Bestand = knappstes Teil (A 3, B 5/2 -> 2)', 2 === wc_get_product( $setp->get_id() )->get_stock_quantity(), wc_get_product( $setp->get_id() )->get_stock_quantity() );
$GLOBALS['bws_bexio_articles'][ count( $GLOBALS['bws_bexio_articles'] ) - 1 ]['stock_nr'] = 1;
BWS_Stock_Import::run();
t( 'Set: Teil fehlt -> Set 0 / Lieferrückstand', 0 === wc_get_product( $setp->get_id() )->get_stock_quantity() && 'instock' !== wc_get_product( $setp->get_id() )->get_stock_status() );
$so = wc_create_order(); $so->add_product( wc_get_product( $setp->get_id() ), 1 ); $so->calculate_totals(); $so->save();
$sps = BWS_Order_Sync::build_positions( $so );
$sart = array_values( array_filter( $sps, function ( $p ) { return 'KbPositionArticle' === $p['type']; } ) );
$ssum = array_sum( array_map( function ( $p ) { return (float) $p['amount'] * (float) $p['unit_price']; }, $sart ) );
$sline = (float) current( $so->get_items() )->get_subtotal() + ( BWS_Order_Sync::is_gross() ? (float) current( $so->get_items() )->get_subtotal_tax() : 0 );
t( 'Set: Bestellung in 2 Teilpositionen aufgelöst', 2 === count( $sart ) && 811 === (int) $sart[0]['article_id'] && 812 === (int) $sart[1]['article_id'] && '2' === $sart[1]['amount'], wp_json_encode( $sps ) );
t( 'Set: Summe der Teile = Setpreis', abs( $ssum - $sline ) < 0.02, $ssum . ' / ' . $sline );
t( 'Set: Text nennt Artikelnummer und Set', false !== strpos( $sart[0]['text'], 'SETT-A' ) && false !== strpos( $sart[0]['text'], 'aus Set: Set Alpha Beta' ) );
t( 'Set: keine freie Position', ! array_filter( $sps, function ( $p ) { return 'KbPositionCustom' === $p['type'] && false !== strpos( $p['text'], 'Set Alpha' ) && false === strpos( $p['text'], 'aus Set' ); } ) );
// 1.16.12 (Ivo M1–M3): Kleinschreibung, «X2», fehlendes Teil, Teil ohne Preis.
$setp->update_meta_data( '_bws_set_parts', 'sett-a:1; sett-b X2' ); $setp->save();
t( 'Set M3: «X2» gross und SKU klein gelesen', array( 'sett-a' => 1.0, 'sett-b' => 2.0 ) === BWS_Util::set_parts( wc_get_product( $setp->get_id() ) ), wp_json_encode( BWS_Util::set_parts( wc_get_product( $setp->get_id() ) ) ) );
$GLOBALS['bws_bexio_articles'][ count( $GLOBALS['bws_bexio_articles'] ) - 1 ]['stock_nr'] = 4;
$st1 = BWS_Stock_Import::run();
t( 'Set M1: Kleinschreibung egal (A 3, B 4/2 -> 2)', 2 === wc_get_product( $setp->get_id() )->get_stock_quantity(), wc_get_product( $setp->get_id() )->get_stock_quantity() );
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, FEHLT-99:1' ); $setp->save();
$st2 = BWS_Stock_Import::run();
t( 'Set M1: fehlendes Teil -> Bestand unverändert + Fehler gezählt', 2 === wc_get_product( $setp->get_id() )->get_stock_quantity() && $st2['errors'] > (int) $st1['errors'], wp_json_encode( array( $st1['errors'] ?? null, $st2['errors'] ?? null ) ) );
$pz = $mkb( 'SETT-Z', 0 ); $pz->set_regular_price( '' ); $pz->save(); update_post_meta( $pz->get_id(), '_bws_article_id', 811 );
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, SETT-B:1, SETT-Z:1' ); $setp->set_regular_price( '99.99' ); $setp->save();
$so2 = wc_create_order(); $so2->add_product( wc_get_product( $setp->get_id() ), 1 ); $so2->calculate_totals(); $so2->save();
$sp2 = array_values( array_filter( BWS_Order_Sync::build_positions( $so2 ), function ( $p ) { return isset( $p['unit_price'] ) && false !== strpos( $p['text'], 'aus Set' ); } ) );
$sl2 = (float) current( $so2->get_items() )->get_subtotal() + ( BWS_Order_Sync::is_gross() ? (float) current( $so2->get_items() )->get_subtotal_tax() : 0 );
t( 'Set M2: Teil ohne Preis -> keine negative Position, Summe exakt', 3 === count( $sp2 ) && min( array_map( function ( $p ) { return (float) $p['unit_price']; }, $sp2 ) ) >= 0 && abs( array_sum( array_map( function ( $p ) { return (float) $p['amount'] * (float) $p['unit_price']; }, $sp2 ) ) - $sl2 ) < 0.005, wp_json_encode( $sp2 ) . ' / ' . $sl2 );
wp_delete_post( $pz->get_id(), true );
// 1.16.13 (Ivo R1/R2): «X» + Zahl in der SKU ist keine Menge; Teil kein Lagerartikel -> Admin-Hinweis + Tagesprüfung.
$setp->update_meta_data( '_bws_set_parts', 'MX5, AB-X2:3, CD x 2, EF×4, GHX10' ); $setp->save();
t( 'Set R2: MX5/GHX10 bleiben SKU, Menge nur nach : / Leerzeichen+x / ×', array( 'MX5' => 1.0, 'AB-X2' => 3.0, 'CD' => 2.0, 'EF' => 4.0, 'GHX10' => 1.0 ) === BWS_Util::set_parts( wc_get_product( $setp->get_id() ) ), wp_json_encode( BWS_Util::set_parts( wc_get_product( $setp->get_id() ) ) ) );
$GLOBALS['bws_bexio_articles'][] = array( 'id' => 813, 'intern_code' => 'SETT-N', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0 );
delete_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, SETT-N:1' ); $setp->set_stock_quantity( 7 ); $setp->save();
BWS_Stock_Import::run();
$sprob = get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
t( 'Set R1: Teil kein Lagerartikel -> Bestand unverändert, Problem gemerkt', 7 === wc_get_product( $setp->get_id() )->get_stock_quantity() && false !== strpos( (string) ( $sprob[ $setp->get_id() ] ?? '' ), 'SETT-N (kein Lagerartikel)' ), wp_json_encode( $sprob ) );
wp_set_current_user( 1 ); ob_start(); BWS_Stock_Import::set_notice(); $snote = ob_get_clean();
t( 'Set R1: Admin-Hinweis zeigt das Set', false !== strpos( $snote, 'SET-ALPHA' ) && false !== strpos( $snote, 'notice-warning' ), $snote );
$sfind = BWS_Health::findings( time() - 3600 );
t( 'Set R1: Tagesprüfung meldet das Set', (bool) array_filter( $sfind, function ( $f ) { return false !== strpos( $f, 'Set(s) ohne Bestandsberechnung' ); } ), wp_json_encode( $sfind ) );
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1' ); $setp->save();
BWS_Stock_Import::run();
t( 'Set R1: behoben -> Hinweis verschwindet', ! get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS ) );
// 1.16.14 (Ivo N2): Hinweis verschwindet auch, wenn das Set aufgelöst, ausgeschlossen oder gelöscht wird.
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, SETT-N:1' ); $setp->save(); BWS_Stock_Import::run();
$n2a = (bool) get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
$setp->delete_meta_data( '_bws_set_parts' ); $setp->save(); BWS_Stock_Import::run();
$n2b = ! get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, SETT-N:1' ); $setp->save(); BWS_Stock_Import::run();
$setp->update_meta_data( '_bws_skip_stock_import', 'yes' ); $setp->save(); BWS_Health::findings( time() - 60 );
$n2c = ! get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
$setp->delete_meta_data( '_bws_skip_stock_import' ); $setp->save();
t( 'Set N2: Hinweis weg nach Auflösen und Ausschliessen', $n2a && $n2b && $n2c, wp_json_encode( array( $n2a, $n2b, $n2c ) ) );
// 1.16.14 (Ivo N1): Waffe (Seriennummer-Kategorie) als Teil, Hauptartikel kein Lagerartikel, alle Kopien verkauft -> Set 0.
$wcat = get_term_by( 'slug', 'waffen', 'product_cat' );
$pw = $mkb( 'SETT-W', 0 ); $pw->set_regular_price( '900' ); if ( $wcat ) { $pw->set_category_ids( array( $wcat->term_id ) ); } $pw->save();
$GLOBALS['bws_bexio_articles'][] = array( 'id' => 814, 'intern_code' => 'SETT-W', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0 );
delete_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
$setp->update_meta_data( '_bws_set_parts', 'SETT-A:1, SETT-W:1' ); $setp->set_stock_quantity( 5 ); $setp->save();
BWS_Stock_Import::run();
t( 'Set N1: Waffe ausverkauft -> Set 0, kein Hinweis', (bool) $wcat && 0 === wc_get_product( $setp->get_id() )->get_stock_quantity() && ! get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS ), wp_json_encode( array( (bool) $wcat, wc_get_product( $setp->get_id() )->get_stock_quantity(), get_option( BWS_Stock_Import::OPTION_SET_PROBLEMS ) ) ) );
wp_delete_post( $pw->get_id(), true );
delete_option( BWS_Stock_Import::OPTION_SET_PROBLEMS );
// 1.16.15: SKU mit HTML-Zeichen (Brunox «BRG0,100LUB&amp;COR») wird dekodiert übertragen.
$ent = new WC_Product_Simple(); $ent->set_props( array( 'name' => 'Brunox Test', 'regular_price' => '11.2' ) ); $ent->save();
update_post_meta( $ent->get_id(), '_sku', 'BRX0,100LUB&amp;COR' );
t( 'SKU: HTML-Zeichen dekodiert', 'BRX0,100LUB&COR' === BWS_Product_Sync::intern_code( wc_get_product( $ent->get_id() ) ), BWS_Product_Sync::intern_code( wc_get_product( $ent->get_id() ) ) );
$ent->set_name( 'B&amp;T Magazin Test' ); $ent->save();
$pl = BWS_Product_Sync::build_payload( wc_get_product( $ent->get_id() ) );
t( 'Name: HTML-Zeichen dekodiert («B&T»)', 'B&T Magazin Test' === $pl['intern_name'], $pl['intern_name'] );
wp_delete_post( $ent->get_id(), true );
wp_delete_post( $setp->get_id(), true ); // Folgetests mit erzwungen knappem Speicher erwarten genau 1 Bündel.
// 1.15.3: Speicher knapp nach der Artikelschleife -> Seriennummern/Bündel in frischer Etappe.
$GLOBALS['bws_bexio_articles'][0]['stock_nr'] = 500;
$tight = true; $tight_cb = function () use ( &$tight ) { return $tight; };
add_filter( 'bws_memory_tight', $tight_cb );
BWS_Stock_Import::start();
$guard = 0; while ( BWS_Stock_Import::step( 0 ) && $guard < 50 ) { $guard++; $st = get_option( BWS_Stock_Import::OPTION_STATE ); if ( ! empty( $st['tail'] ) ) { break; } }
$st = get_option( BWS_Stock_Import::OPTION_STATE );
t( 'Lager: Speicher knapp -> Bündel in eigene Etappe verschoben', is_array( $st ) && ! empty( $st['tail'] ) && 0 === wc_get_product( $bund->get_id() )->get_stock_quantity(), wp_json_encode( $st ? array_diff_key( $st, array( 'articles' => 1 ) ) : $st ) );
BWS_Stock_Import::step( 0 ); // Tail läuft auch bei knappem Speicher einmal durch (kein Endlos-Verschieben).
t( 'Lager: Folge-Etappe schliesst Bündel ab', false === get_option( BWS_Stock_Import::OPTION_STATE ) && 10 === wc_get_product( $bund->get_id() )->get_stock_quantity(), wc_get_product( $bund->get_id() )->get_stock_quantity() );
// 1.15.4 (Ivo B2): Speicher knapp -> nächste Etappe in 1 Minute statt sofort im selben Prozess.
BWS_Stock_Import::start(); as_unschedule_all_actions( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP );
$tight = false; $tight_at = 0;
$tight_cb2 = function () use ( &$tight_at ) { return ++$tight_at > 1; }; // erst nach dem ersten Artikel knapp
remove_filter( 'bws_memory_tight', $tight_cb ); add_filter( 'bws_memory_tight', $tight_cb2 );
BWS_Stock_Import::run_step();
$next = as_next_scheduled_action( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP );
t( 'Lager: Speicher knapp -> Folge-Etappe verzögert (neuer Prozess)', is_int( $next ) && $next >= time() + 50, var_export( $next, true ) );
remove_filter( 'bws_memory_tight', $tight_cb2 );
while ( BWS_Stock_Import::step( 0 ) ) {}
as_unschedule_all_actions( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP );
t( 'Verkauf: Text ohne HTML-Entities, Zeilen erhalten', "SA-35\nProduktcode: HP57054 gültig & gut" === BWS_Sales::plain( 'SA-35<br>Produktcode: HP57054 g&uuml;ltig &amp; gut' ), BWS_Sales::plain( 'SA-35<br>Produktcode: HP57054 g&uuml;ltig &amp; gut' ) );
foreach ( array( $base, $bund, $skip ) as $pp ) { $pp->delete( true ); }

// --- 1.14.3: SKU-Umstellung, Seriennummer-Kopien mit alter Nummer ---
$gl = new WC_Product_Simple(); $gl->set_props( array( 'name' => 'Glock 17', 'sku' => 'GL-39952', 'regular_price' => '1' ) ); $gl->save();
$gl = wc_get_product( $gl->get_id() ); $gl->set_sku( '39952' ); $gl->save();
t( 'SKU-Umstellung: alte Nummer gemerkt', 'GL-39952' === wc_get_product( $gl->get_id() )->get_meta( '_bws_sku_aliases' ) );
BWS_Util::sku_aliases( true );
$sums = BWS_Stock_Import::serial_stock( array(
	array( 'id' => 148, 'intern_code' => '39952', 'deliverer_code' => '', 'is_stock' => true, 'stock_nr' => 0 ),
	array( 'id' => 370, 'intern_code' => 'CECM477', 'deliverer_code' => 'GL-39952', 'is_stock' => true, 'stock_nr' => 1 ),
), 'stock_nr' );
t( 'SKU-Umstellung: Kopie mit alter Nummer zählt', isset( $sums['39952'] ) && 1.0 === (float) $sums['39952']['stock'], wp_json_encode( $sums ) );
t( 'SKU-Umstellung: Hauptartikel in Verkaufsdaten', '39952' === BWS_Sales::main_code( 'CECM477', 'GL-39952', array( '39952' => true ) ) );
$gl->delete( true );

// --- 1.15.0: EK in bexio korrigieren ---
$GLOBALS['ek_articles'] = array( 22762 => array( 'id' => 5001, 'intern_code' => '22762', 'intern_name' => 'Hornady .510 570 gr DGS', 'purchase_price' => '32.00', 'sale_price' => '89.00' ), 'DUP' => array( 'id' => 5002, 'intern_code' => 'DUP' ) );
$ek_mock = function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.bexio.com/' ) ) { return $pre; }
	$path = preg_replace( '#\?.*$#', '', substr( $url, strlen( 'https://api.bexio.com/' ) ) );
	$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
	if ( 'POST' === $args['method'] && '2.0/article/search' === $path ) {
		$v = (string) $body[0]['value'];
		if ( 'DUP' === $v ) return resp( array( array( 'id' => 5002, 'intern_code' => 'DUP' ), array( 'id' => 5003, 'intern_code' => 'DUP' ) ) );
		return resp( isset( $GLOBALS['ek_articles'][ $v ] ) ? array( $GLOBALS['ek_articles'][ $v ] ) : array() );
	}
	if ( 'GET' === $args['method'] && '2.0/article/5001' === $path ) return resp( $GLOBALS['ek_articles'][22762] );
	if ( 'POST' === $args['method'] && '2.0/article/5001' === $path ) { $GLOBALS['ek_posted'] = $body; $GLOBALS['ek_articles'][22762]['purchase_price'] = $body['purchase_price']; return resp( $GLOBALS['ek_articles'][22762] ); }
	return $pre;
};
add_filter( 'pre_http_request', $ek_mock, 30, 3 );
wp_set_current_user( 0 );
$req = new WP_REST_Request( 'POST', '/bws/v1/article-price' ); $req->set_body_params( array( 'items' => array( array( 'code' => '22762', 'purchase_price' => '41.5' ) ) ) );
t( 'EK: anonym verboten', 401 === rest_do_request( $req )->get_status() );
wp_set_current_user( $admin_id );
$req = new WP_REST_Request( 'POST', '/bws/v1/article-price' ); $req->set_body_params( array( 'dry_run' => true, 'items' => array( array( 'code' => '22762', 'purchase_price' => '41,50' ) ) ) );
$r = rest_do_request( $req )->get_data()['results'][0];
t( 'EK: Probelauf ändert nichts', 'would_change' === $r['status'] && 32.0 === $r['old'] && 41.5 === $r['new'] && empty( $GLOBALS['ek_posted'] ), wp_json_encode( $r ) );
$req = new WP_REST_Request( 'POST', '/bws/v1/article-price' ); $req->set_body_params( array( 'items' => array( array( 'code' => '22762', 'purchase_price' => 41.5, 'reason' => 'Preisliste' ), array( 'code' => 'DUP', 'purchase_price' => 5 ), array( 'code' => 'NIX', 'purchase_price' => 5 ), array( 'code' => '22762', 'purchase_price' => 0 ) ) ) );
$rs = rest_do_request( $req )->get_data()['results'];
t( 'EK: gesetzt', 'changed' === $rs[0]['status'] && '41.50' === $GLOBALS['ek_posted']['purchase_price'] && array( 'purchase_price' ) === array_keys( $GLOBALS['ek_posted'] ), wp_json_encode( $rs[0] ) );
t( 'EK: Doublette und Unbekannt nicht geändert, 0 abgelehnt', 'error' === $rs[1]['status'] && 'error' === $rs[2]['status'] && 'error' === $rs[3]['status'] );
$req = new WP_REST_Request( 'GET', '/bws/v1/article-price' ); $req->set_query_params( array( 'code' => '22762' ) );
$log = rest_do_request( $req )->get_data()['log'];
t( 'EK: Protokoll alt/neu/Grund', 1 === count( $log ) && 32.0 === $log[0]['old'] && 41.5 === $log[0]['new'] && 'Preisliste' === $log[0]['reason'], wp_json_encode( $log ) );
wp_set_current_user( 0 );
remove_filter( 'pre_http_request', $ek_mock, 30 );

// --- 1.14.4: Status «Beim Lieferanten bestellt» (wc-lief-bestellt) ---
register_post_status( 'wc-lief-bestellt', array( 'label' => 'Beim Lieferanten bestellt', 'public' => false, 'internal' => false ) );
add_filter( 'wc_order_statuses', function ( $s ) { $s['wc-lief-bestellt'] = 'Beim Lieferanten bestellt'; return $s; } );
add_filter( 'woocommerce_order_is_paid_statuses', function ( $s ) { $s[] = 'lief-bestellt'; return $s; } ); // wie das Status-Snippet im Shop (Ivo B1)
$lp = new WC_Product_Simple(); $lp->set_name( 'Lieferantenware' ); $lp->set_regular_price( 80 ); $lp->save();
$mkl = function ( $bexio_id ) use ( $lp ) { $o = wc_create_order(); $o->add_product( $lp, 1 ); $o->set_payment_method( 'bacs' ); $o->set_total( 80 ); $o->set_status( 'lief-bestellt' ); $o->update_meta_data( BWS_Order_Sync::META_ORDER_ID, $bexio_id ); $o->save(); return $o; };
$ol1 = $mkl( 811 ); $ol2 = $mkl( 812 );
$GLOBALS['bws_kb'][811] = array( 'id' => 811, 'document_nr' => 'AU-811', 'title' => 'WooCommerce Bestellung #' . $ol1->get_order_number(), 'kb_item_status_id' => 5, 'contact_id' => 71, 'total' => '80.00', 'is_valid_from' => '2026-12-01' );
$GLOBALS['bws_kb'][812] = array( 'id' => 812, 'document_nr' => 'AU-812', 'title' => 'WooCommerce Bestellung #' . $ol2->get_order_number(), 'kb_item_status_id' => 6, 'contact_id' => 72, 'total' => '80.00', 'is_valid_from' => '2026-12-01' );
$GLOBALS['bws_invoices'] = array(
	array( 'id' => 31, 'document_nr' => 'RE-31', 'contact_id' => 71, 'title' => 'WooCommerce Bestellung #' . $ol1->get_order_number(), 'kb_item_status_id' => 9, 'total' => '80.00', 'is_valid_from' => '2026-12-02' ),
	array( 'id' => 32, 'document_nr' => 'RE-32', 'contact_id' => 72, 'title' => 'WooCommerce Bestellung #' . $ol2->get_order_number(), 'kb_item_status_id' => 9, 'total' => '80.00', 'is_valid_from' => '2026-12-02' ),
);
BWS_Status_Import::run();
$l1 = wc_get_order( $ol1->get_id() ); $l2 = wc_get_order( $ol2->get_id() );
t( 'Beim Lieferanten bestellt: bezahlt, Status bleibt', 'lief-bestellt' === $l1->get_status() && $l1->get_date_paid(), $l1->get_status() );
t( 'Beim Lieferanten bestellt: bexio erledigt -> Abgeschlossen', 'completed' === $l2->get_status(), $l2->get_status() );
$GLOBALS['bws_requests'] = array();
$ol3 = wc_create_order(); $ol3->add_product( $lp, 1 ); $ol3->set_status( 'on-hold' ); $ol3->save();
as_unschedule_all_actions( 'bws_sync_order' );
$ol3->update_status( 'lief-bestellt' );
t( 'Beim Lieferanten bestellt: Bestellung wird nach bexio übertragen', (bool) as_next_scheduled_action( 'bws_sync_order', null, BWS_AS_GROUP ) );


// --- 1.15.5: Warengruppe = Produktkategorie beim Anlegen (Pascal 17.12.) ---
$grp_mock = function ( $pre, $args, $url ) {
	$path = preg_replace( '#\?.*$#', '', substr( $url, strlen( 'https://api.bexio.com/' ) ) );
	if ( 'GET' === $args['method'] && '2.0/article_groups' === $path ) {
		return resp( array( array( 'id' => 308, 'name' => '.308 Winchester', 'parent_id' => 303 ), array( 'id' => 309, 'name' => '9mm Para' ), array( 'id' => 301, 'name' => 'Ausrüstung' ), array( 'id' => 302, 'name' => 'Holster', 'parent_id' => 301 ), array( 'id' => 303, 'name' => 'Munition' ), array( 'id' => 304, 'name' => 'Zubehör', 'parent_id' => 301 ), array( 'id' => 305, 'name' => 'Zubehör', 'parent_id' => 306 ), array( 'id' => 306, 'name' => 'Waffen' ), array( 'id' => 307, 'name' => 'Fernglas/Monokular' ) ) );
	}
	return $pre;
};
add_filter( 'pre_http_request', $grp_mock, 30, 3 );
delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' );
$mkc = function ( $name, $parent = 0 ) { $r = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent, 'slug' => sanitize_title( $name . '-' . $parent . '-g' ) ) ); return is_wp_error( $r ) ? (int) $r->get_error_data() : (int) $r['term_id']; };
$c_aus = $mkc( 'Ausrüstung' ); $c_hol = $mkc( 'Holster', $c_aus ); $c_zub = $mkc( 'Zubehör', $c_aus );
$c_mun = $mkc( 'Munition' ); $c_9 = $mkc( '9mm Para', $c_mun );
$c_her = $mkc( 'Hersteller' ); $c_glo = $mkc( 'Glock', $c_her ); $c_fern = $mkc( 'Fernglas / Monokular', $c_aus );
$gp = function ( $sku, $cats ) { $p = new WC_Product_Simple(); $p->set_props( array( 'name' => $sku, 'sku' => $sku, 'regular_price' => '10', 'category_ids' => $cats ) ); $p->save(); return wc_get_product( $p->get_id() ); };
t( 'Warengruppen: Liste über zweiten Pfad gefunden', '2.0/article_groups' === BWS_Lookup::article_groups()['path'] && 9 === count( BWS_Lookup::article_groups()['groups'] ) );
t( 'Warengruppe: Unterkategorie gleichnamig', 302 === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-1', array( $c_hol, $c_glo ) ) ) );
t( 'Warengruppe: Munitionskaliber -> Munition', 303 === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-2', array( $c_9 ) ) ) );
$c_308 = $mkc( '.308 Winchester', $c_mun );
t( 'Warengruppe: Kaliber mit eigener bexio-Gruppe -> trotzdem Munition', 303 === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-8', array( $c_308 ) ) ) );
t( 'Warengruppe: doppelter Name über Pfad eindeutig', 304 === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-3', array( $c_zub ) ) ) );
t( 'Warengruppe: nur Hersteller -> keine', null === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-4', array( $c_glo ) ) ) );
t( 'Warengruppe: Schreibweise mit Leerzeichen um /', 307 === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-5', array( $c_fern ) ) ) );
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( $gp( 'GRP-6', array( $c_hol ) ) );
$created = array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && '2.0/article' === $r[1]; } ) );
t( 'Warengruppe: beim Anlegen gesendet', $created && 302 === ( $created[0][2]['article_group_id'] ?? null ), wp_json_encode( $created[0][2]['article_group_id'] ?? null ) );
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( wc_get_product( wc_get_product_id_by_sku( 'GRP-6' ) ) );
$upd = array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && preg_match( '#^2\.0/article/\d+$#', $r[1] ); } ) );
t( 'Warengruppe: beim Bearbeiten nicht überschrieben', $upd && ! isset( $upd[0][2]['article_group_id'] ) );
remove_filter( 'pre_http_request', $grp_mock, 30 );
delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' );
// Ivo N1/N2: 5xx ohne Wiederholung, nur kurz gemerkt; Objekt statt Liste zählt nicht.
$g500 = function ( $pre, $args, $url ) { $path = preg_replace( '#\?.*$#', '', substr( $url, strlen( 'https://api.bexio.com/' ) ) ); if ( '2.0/article_group' === $path ) { $GLOBALS['g500n'] = ( $GLOBALS['g500n'] ?? 0 ) + 1; return resp( array( 'message' => 'boom' ), 500 ); } if ( '2.0/article_groups' === $path ) { return resp( array( 'id' => 1, 'name' => 'x' ) ); } return $pre; };
add_filter( 'pre_http_request', $g500, 30, 3 );
delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' );
$t0 = time(); $ag = BWS_Lookup::article_groups();
t( 'Warengruppen: 5xx ohne Wiederholung, danach kein weiterer Pfad', null === $ag['path'] && 1 === $GLOBALS['g500n'] && time() - $t0 < 3 && 1 === count( $ag['tried'] ), wp_json_encode( $ag ) );
$to = (int) get_option( '_transient_timeout_' . BWS_Lookup::CACHE_PREFIX . 'article_groups' );
t( 'Warengruppen: vorübergehender Fehler nur 10 Min. gemerkt', $to > 0 && $to <= time() + 600, $to - time() );
remove_filter( 'pre_http_request', $g500, 30 );
delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' );
$gobj = function ( $pre, $args, $url ) { $path = preg_replace( '#\?.*$#', '', substr( $url, strlen( 'https://api.bexio.com/' ) ) ); if ( '2.0/article_groups' === $path ) { return resp( array( 'id' => 1, 'name' => 'x' ) ); } if ( '3.0/article_groups' === $path ) { return resp( array() ); } return $pre; };
add_filter( 'pre_http_request', $gobj, 30, 3 );
$ag = BWS_Lookup::article_groups();
t( 'Warengruppen: Objekt oder leere Liste zählt nicht', null === $ag['path'] && 'keine Liste' === ( $ag['tried']['2.0/article_groups'] ?? '' ) && 'keine Liste' === ( $ag['tried']['3.0/article_groups'] ?? '' ), wp_json_encode( $ag ) );
remove_filter( 'pre_http_request', $gobj, 30 );
delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' );
t( 'Warengruppen: ohne Endpunkt leer, kein Fehler', null === BWS_Lookup::article_groups()['path'] && null === BWS_Product_Sync::auto_article_group_id( $gp( 'GRP-7', array( $c_hol ) ) ) );

// --- 1.15.7: bexio liefert keine Gruppenliste -> aus bestehenden Zuordnungen lernen, oder von Hand hinterlegen ---
delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' ); BWS_Lookup::article_groups(); // alle Pfade 404
$lh1 = $gp( 'LRN-1', array( $c_aus, $c_hol ) ); $lh2 = $gp( 'LRN-2', array( $c_aus, $c_hol ) ); $lz = $gp( 'LRN-3', array( $c_aus, $c_zub ) ); $lm = $gp( 'LRN-4', array( $c_mun, $c_9 ) ); $lm2 = $gp( 'LRN-4B', array( $c_mun, $c_308 ) );
update_option( BWS_Product_Sync::OPTION_GROUP_CODES, array( 'LRN-1' => 52, 'LRN-2' => 52, 'LRN-3' => 53, 'LRN-4' => 54, 'LRN-4B' => 54 ), false );
delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
t( 'Warengruppe gelernt: Holster', 52 === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-5', array( $c_hol ) ) ), wp_json_encode( BWS_Product_Sync::learned_groups() ) );
t( 'Warengruppe gelernt: Munition über Kaliber', 54 === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-6', array( $c_308 ) ) ) );
t( 'Warengruppe gelernt: nicht gelernte Kategorie -> keine', null === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-7', array( $c_fern ) ) ) );
// Ivo B1: Kaliber-Gruppen dürfen «Munition» nicht übernehmen; Gleichstand = keine Gruppe.
$lk = array(); foreach ( array( 'K1', 'K2', 'K3' ) as $k ) { $lk[] = $gp( 'LRN-' . $k, array( $c_mun, $c_9 ) ); }
$lk[] = $gp( 'LRN-K4', array( $c_mun, $c_308 ) ); $lk[] = $gp( 'LRN-K5', array( $c_mun, $c_308 ) );
update_option( BWS_Product_Sync::OPTION_GROUP_CODES, array( 'LRN-K1' => 61, 'LRN-K2' => 61, 'LRN-K3' => 61, 'LRN-K4' => 62, 'LRN-K5' => 62 ), false );
delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
t( 'Warengruppe gelernt: Kaliber-Gruppen -> Munition ohne Gruppe', null === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-K6', array( $c_9 ) ) ), wp_json_encode( BWS_Product_Sync::learned_groups() ) );
update_option( BWS_Product_Sync::OPTION_GROUP_CODES, array( 'LRN-K1' => 54, 'LRN-K2' => 54, 'LRN-K3' => 54, 'LRN-K4' => 54, 'LRN-K5' => 62 ), false );
delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
t( 'Warengruppe gelernt: Sammelgruppe Munition beherrscht -> Munition', 54 === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-K7', array( $c_9 ) ) ) );
// Varianten zählen über die Kategorien des Elternprodukts (Ivo N1).
$vp = new WC_Product_Variable(); $vp->set_props( array( 'name' => 'LRN-V', 'category_ids' => array( $c_aus, $c_zub ) ) ); $vp->save();
$vv1 = new WC_Product_Variation(); $vv1->set_props( array( 'parent_id' => $vp->get_id(), 'sku' => 'LRN-V1', 'regular_price' => '5' ) ); $vv1->save();
$vv2 = new WC_Product_Variation(); $vv2->set_props( array( 'parent_id' => $vp->get_id(), 'sku' => 'LRN-V2', 'regular_price' => '5' ) ); $vv2->save();
update_option( BWS_Product_Sync::OPTION_GROUP_CODES, array( 'LRN-V1' => 71, 'LRN-V2' => 71 ), false );
delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
t( 'Warengruppe gelernt: Varianten über Elternkategorien', 71 === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-V3', array( $c_zub ) ) ), wp_json_encode( BWS_Product_Sync::learned_groups() ) );
delete_option( BWS_Product_Sync::OPTION_GROUP_CODES ); delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
wp_set_current_user( 1 );
$rq0 = new WP_REST_Request( 'POST', '/bws/v1/article-groups' ); $rq0->set_param( 'map', array( 'Munition > 9mm Para' => 9, 'Hersteller > Glock' => 8 ) );
$rs0 = BWS_Article_Price::rest_set_groups( $rq0 )->get_data();
t( 'Warengruppe von Hand: Kaliber/Hersteller abgelehnt', 0 === $rs0['set'] && 2 === count( $rs0['rejected'] ), wp_json_encode( $rs0 ) );
$rq = new WP_REST_Request( 'POST', '/bws/v1/article-groups' ); $rq->set_param( 'map', array( 'Ausrüstung > Fernglas / Monokular' => 77, 'Gibt > Es nicht' => 5 ) ); $rq->set_param( 'replace', false );
$rs = BWS_Article_Price::rest_set_groups( $rq )->get_data();
t( 'Warengruppe von Hand: Pfad gesetzt, unbekannter gemeldet', 1 === $rs['set'] && array( 'Gibt > Es nicht' ) === $rs['unknown'], wp_json_encode( $rs ) );
t( 'Warengruppe von Hand: wird beim Anlegen verwendet', 77 === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-8', array( $c_fern ) ) ) );
$rq2 = new WP_REST_Request( 'POST', '/bws/v1/article-groups' ); $rq2->set_param( 'map', array( 'Ausrüstung > Fernglas / Monokular' => 'abc' ) );
$rs2 = BWS_Article_Price::rest_set_groups( $rq2 )->get_data();
t( 'Warengruppe von Hand: ungültiger Wert löscht nichts', 0 === $rs2['set'] && 1 === count( $rs2['rejected'] ) && 77 === BWS_Product_Sync::auto_article_group_id( $gp( 'LRN-9', array( $c_fern ) ) ) );
delete_option( BWS_Product_Sync::OPTION_GROUP_MAP ); delete_option( BWS_Product_Sync::OPTION_GROUP_CODES ); delete_transient( BWS_Product_Sync::LEARNED_GROUPS );

// --- 1.15.5 (Ivo N2): Speicher schon beim Start knapp -> nach 5 Versuchen Abbruch mit Meldung ---
$GLOBALS['bws_bexio_articles'] = array( array( 'id' => 801, 'intern_code' => 'FR100', 'is_stock' => true, 'stock_nr' => 5, 'stock_available_nr' => 5 ) );
BWS_Stock_Import::start();
$tight_all = function () { return true; };
add_filter( 'bws_memory_tight', $tight_all );
for ( $k = 0; $k < 5; $k++ ) { BWS_Stock_Import::run_step(); }
remove_filter( 'bws_memory_tight', $tight_all );
$last = get_option( BWS_Stock_Import::OPTION_LAST );
t( 'Lager: Speicher beim Start knapp -> Abbruch mit Meldung', false === get_option( BWS_Stock_Import::OPTION_STATE ) && false !== strpos( (string) ( $last['error'] ?? '' ), 'Speicher' ) && false === as_next_scheduled_action( BWS_Stock_Import::HOOK_STEP, array(), BWS_AS_GROUP ), wp_json_encode( $last ) );


// --- 1.16.0: TWINT-Zahlung und Kommission in bexio verbuchen (Pascal 20.12.) ---
t( 'TWINT-Zahlung: Standard aus (Ivo H5)', 'no' === BWS_Settings::defaults()['twint_payment'] && 'no' === BWS_Settings::defaults()['twint_fees'] );
BWS_Settings::save( array( 'twint_invoice' => 'yes', 'twint_payment' => 'yes', 'twint_fees' => 'yes' ) );
BWS_Lookup::flush(); update_option( BWS_Twint_Booking::OPT_FEE_ACCT, 68 );
$payreq = function () { return array_values( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && ( preg_match( '#/payment$#', $r[1] ) || 'accounting' === substr( $r[1], 4, 10 ) ); } ) ); };
t( 'TWINT-Konto: eindeutiges Bankkonto «TWINT» gefunden', 5 === (int) ( BWS_Twint_Booking::bank_account()['id'] ?? 0 ) && 68 === (int) ( BWS_Twint_Booking::fee_account()['id'] ?? 0 ) );
$tp = $mkinv( 960 );
$GLOBALS['bws_inv_state'][7960] = array( 'id' => 7960, 'kb_item_status_id' => 8, 'total' => '89.90', 'total_remaining_payments' => '89.90' );
as_unschedule_all_actions( BWS_Twint_Booking::HOOK_PAYMENT );
BWS_Invoice::run_job( $tp->get_id() );
t( 'TWINT-Zahlung: nach Ausstellen eingeplant', as_has_scheduled_action( BWS_Twint_Booking::HOOK_PAYMENT, array( $tp->get_id() ), BWS_AS_GROUP ) );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_payment_job( $tp->get_id() );
$tp = wc_get_order( $tp->get_id() ); $pr = $payreq();
$paid_day = $tp->get_date_paid()->date_i18n( 'Y-m-d' );
t( 'TWINT-Zahlung: auf TWINT-Konto mit Zahldatum und Betrag', 1 === count( $pr ) && '2.0/kb_invoice/7960/payment' === $pr[0][1] && '89.90' === $pr[0][2]['value'] && 5 === $pr[0][2]['bank_account_id'] && $paid_day === $pr[0][2]['date'], wp_json_encode( $pr ) );
$notes = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $tp->get_id() ) ), 'content' ) );
t( 'TWINT-Zahlung: Notiz und ID an der Bestellung', (int) $tp->get_meta( '_bws_payment_id' ) > 0 && false !== strpos( $notes, 'TWINT-Zahlung CHF 89.90' ) && false !== strpos( $notes, 'Die Zahlung wird automatisch verbucht' ), $notes );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_payment_job( $tp->get_id() );
t( 'TWINT-Zahlung: kein zweites Mal', ! $payreq() );
// Restbetrag passt nicht (z. B. Versand nachträglich ergänzt) -> keine Buchung, Notiz, Befund.
$tx = $mkinv( 961 ); $tx->update_meta_data( '_bws_invoice_id', 7961 ); $tx->update_meta_data( '_bws_invoice_nr', 'RE-961' ); $tx->save();
$GLOBALS['bws_inv_state'][7961] = array( 'id' => 7961, 'kb_item_status_id' => 8, 'total' => '84.10', 'total_remaining_payments' => '84.10' );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_payment_job( $tx->get_id() );
$tx = wc_get_order( $tx->get_id() );
t( 'TWINT-Zahlung: Betrag weicht ab -> nichts gebucht, Fehler vermerkt', ! $payreq() && ! $tx->get_meta( '_bws_payment_id' ) && false !== strpos( (string) $tx->get_meta( '_bws_payment_error' ), 'passt nicht' ) );
t( 'TWINT-Zahlung: Befund in der täglichen Prüfung', false !== strpos( implode( ' ', BWS_Twint_Booking::findings() ), '#' . $tx->get_order_number() ) );
// Rechnung schon von Hand bezahlt -> nur vermerken.
$th = $mkinv( 962 ); $th->update_meta_data( '_bws_invoice_id', 7962 ); $th->save();
$GLOBALS['bws_inv_state'][7962] = array( 'id' => 7962, 'kb_item_status_id' => 9, 'total' => '89.90', 'total_remaining_payments' => '0.00' );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_payment_job( $th->get_id() );
t( 'TWINT-Zahlung: schon bezahlt -> nichts gebucht, vermerkt', ! $payreq() && 'manual' === wc_get_order( $th->get_id() )->get_meta( '_bws_payment_id' ) );
// Entwurf / storniert -> nicht buchen.
$td = $mkinv( 963 ); $td->update_meta_data( '_bws_invoice_id', 7963 ); $td->update_meta_data( '_bws_invoice_nr', 'RE-963' ); $td->save();
$GLOBALS['bws_inv_state'][7963] = array( 'id' => 7963, 'kb_item_status_id' => 7, 'total' => '89.90', 'total_remaining_payments' => '89.90' );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_payment_job( $td->get_id() );
t( 'TWINT-Zahlung: Rechnung als Entwurf -> nicht gebucht', ! $payreq() && false !== strpos( (string) wc_get_order( $td->get_id() )->get_meta( '_bws_payment_error' ), 'nicht offen' ) );
// Kein eindeutiges TWINT-Konto -> nicht buchen.
$GLOBALS['bws_banks'] = array( array( 'id' => 3, 'name' => 'Raiffeisen', 'account_id' => 101 ) ); BWS_Lookup::flush();
$tn = $mkinv( 964 ); $tn->update_meta_data( '_bws_invoice_id', 7964 ); $tn->save();
$GLOBALS['bws_inv_state'][7964] = array( 'id' => 7964, 'kb_item_status_id' => 8, 'total' => '89.90', 'total_remaining_payments' => '89.90' );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_payment_job( $tn->get_id() );
t( 'TWINT-Zahlung: kein TWINT-Konto -> nicht gebucht, Meldung', ! $payreq() && false !== strpos( (string) wc_get_order( $tn->get_id() )->get_meta( '_bws_payment_error' ), 'Bankkonto «TWINT»' ) );
update_option( BWS_Twint_Booking::OPT_BANK, 3 );
t( 'TWINT-Konto: von Hand gesetzt hat Vorrang', 3 === (int) BWS_Twint_Booking::bank_account()['id'] );
delete_option( BWS_Twint_Booking::OPT_BANK ); unset( $GLOBALS['bws_banks'] ); BWS_Lookup::flush();
// Bank-Überweisung: nie.
$tbk = $mkinv( 965, 'bacs' ); $tbk->update_meta_data( '_bws_invoice_id', 7965 ); $tbk->save();
t( 'TWINT-Zahlung: Banküberweisung nicht', ! BWS_Twint_Booking::eligible( $tbk ) );
// Ausgeschaltet.
BWS_Settings::save( array( 'twint_payment' => 'no' ) );
t( 'TWINT-Zahlung: ausgeschaltet nicht', ! BWS_Twint_Booking::eligible( $tn ) );
BWS_Settings::save( array( 'twint_payment' => 'yes' ) );
// Technischer Fehler -> neuer Versuch, nichts vermerkt.
$GLOBALS['bws_pay_fail'] = true; $GLOBALS['bws_requests'] = array();
as_unschedule_all_actions( BWS_Twint_Booking::HOOK_PAYMENT );
BWS_Twint_Booking::run_payment_job( $tn->get_id() );
unset( $GLOBALS['bws_pay_fail'] );
$attempts = count( array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && preg_match( '#/payment$#', $r[1] ); } ) );
t( 'TWINT-Zahlung: bei 5xx keine Wiederholung im Client (Ivo B1)', 1 === $attempts, (string) $attempts );
t( 'TWINT-Zahlung: Serverfehler -> später erneut', ! wc_get_order( $tn->get_id() )->get_meta( '_bws_payment_id' ) && false !== as_next_scheduled_action( BWS_Twint_Booking::HOOK_PAYMENT, array( $tn->get_id() ), BWS_AS_GROUP ) );
as_unschedule_all_actions( BWS_Twint_Booking::HOOK_PAYMENT );
// Nachbuchen per REST: Probelauf bucht nichts, echter Lauf bucht die offenen.
$tq = $mkinv( 966 ); $tq->update_meta_data( '_bws_invoice_id', 7966 ); $tq->update_meta_data( '_bws_invoice_nr', 'RE-966' ); $tq->save();
$GLOBALS['bws_inv_state'][7966] = array( 'id' => 7966, 'kb_item_status_id' => 8, 'total' => '89.90', 'total_remaining_payments' => '89.90' );
$rq = new WP_REST_Request( 'POST', '/bws/v1/twint-payments' ); $rq->set_header( 'content-type', 'application/json' ); $rq->set_body( wp_json_encode( array( 'since' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ) ) );
$GLOBALS['bws_requests'] = array();
$rs = BWS_Twint_Booking::rest_run( $rq )->get_data();
$byo = array(); foreach ( $rs['payments'] as $row ) { $byo[ $row['order'] ] = $row; }
t( 'TWINT nachbuchen: Probelauf ohne Buchung, zeigt Aktion', $rs['dry_run'] && ! $payreq() && 'book' === $byo[ $tq->get_order_number() ]['action'] && 'error' === $byo[ $tx->get_order_number() ]['action'], wp_json_encode( $rs ) );
$rq->set_body( wp_json_encode( array( 'since' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), 'dry_run' => false ) ) );
$rs = BWS_Twint_Booking::rest_run( $rq )->get_data();
$booked = array_values( array_filter( $rs['payments'], function ( $r ) { return 'booked' === $r['action']; } ) );
t( 'TWINT nachbuchen: echter Lauf bucht die passenden', ! $rs['dry_run'] && 2 === count( $booked ) && 2 === count( $payreq() ), wp_json_encode( $rs ) );
$st = BWS_Twint_Booking::rest_status( new WP_REST_Request( 'GET', '/bws/v1/twint-payments' ) )->get_data();
t( 'TWINT-Status: Konto und offene Bestellungen', 'TWINT Durchlauf' === $st['bank_account']['name'] && '6840' === $st['fee_account']['account_no'] && in_array( $tx->get_order_number(), wp_list_pluck( $st['open_orders'], 'order' ), true ) && ! in_array( $tq->get_order_number(), wp_list_pluck( $st['open_orders'], 'order' ), true ), wp_json_encode( $st ) );
// Kommission pro Gutschrift (Protokoll des TWINT-Plugins aus dem Test oben: 04.11. und 09.11.).
update_option( BWS_Twint_Booking::OPT_FEES_SINCE, '2026-11-05' );
delete_option( BWS_Twint_Booking::OPT_FEES );
$due = BWS_Twint_Booking::due_fees();
t( 'TWINT-Kommission: nur Gutschriften ab Startdatum', ! in_array( '2026-11-04', wp_list_pluck( $due, 'date' ), true ) && '2026-11-09' === $due[0]['date'] && abs( $due[0]['fee'] - 26.68 ) < 0.005, wp_json_encode( $due ) );
$GLOBALS['bws_requests'] = array();
$fr = BWS_Twint_Booking::run_fees( true );
t( 'TWINT-Kommission: Probelauf bucht nichts', ! $payreq() && count( $due ) === count( $fr['entries'] ) && 68 === $fr['entries'][0]['entry']['debit_account_id'] && 105 === $fr['entries'][0]['entry']['credit_account_id'] );
BWS_Twint_Booking::run_fees();
$pr = $payreq();
t( 'TWINT-Kommission: Buchung 6840 an TWINT-Konto', count( $due ) === count( $pr ) && '3.0/accounting/manual_entries' === $pr[0][1] && '2026-11-09' === $pr[0][2]['date'] && 26.68 === round( $pr[0][2]['entries'][0]['amount'], 2 ) && 68 === $pr[0][2]['entries'][0]['debit_account_id'] && 105 === $pr[0][2]['entries'][0]['credit_account_id'], wp_json_encode( $pr ) );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_fees();
t( 'TWINT-Kommission: nicht doppelt', ! $payreq() && isset( get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09'] ) );
// Ivo H8: Nachtrag zu gebuchtem Tag -> Befund.
$bk = get_option( BWS_Twint_Booking::OPT_FEES ); $bk['2026-11-09']['fee'] = 20.00; update_option( BWS_Twint_Booking::OPT_FEES, $bk );
t( 'TWINT-Kommission: Nachtrag zu gebuchtem Tag gemeldet (Ivo H8)', false !== strpos( implode( ' ', BWS_Twint_Booking::findings() ), 'gebucht 20.00, laut TWINT-Protokoll jetzt 26.68' ) );
// Ivo B2: unklarer Ausgang (5xx) -> Tag bleibt «pending», kein zweites Buchen, Befund.
delete_option( BWS_Twint_Booking::OPT_FEES ); delete_option( BWS_Twint_Booking::OPT_FEES_ERROR );
$GLOBALS['bws_fee_fail'] = 504; $GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_fees();
$n1 = count( $payreq() );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_fees();
t( 'TWINT-Kommission: 504 -> 1 Versuch, danach kein neues Buchen (Ivo B2)', 1 === $n1 && ! in_array( '2026-11-09', array_map( function ( $r ) { return $r[2]['date'] ?? ''; }, $payreq() ), true ) && ! empty( get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09']['pending'] ), (string) $n1 );
t( 'TWINT-Kommission: unklarer Ausgang als Befund', false !== strpos( implode( ' ', BWS_Twint_Booking::findings() ), 'Ausgang unklar' ) );
unset( $GLOBALS['bws_fee_fail'] );
$rq = new WP_REST_Request( 'POST', '/bws/v1/twint-payments' ); $rq->set_header( 'content-type', 'application/json' );
$rq->set_body( wp_json_encode( array( 'fee_resolved' => array( '2026-11-09' => 0 ), 'dry_run' => false ) ) );
BWS_Twint_Booking::rest_run( $rq );
$GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_fees();
t( 'TWINT-Kommission: nach Kontrolle freigegeben -> neu gebucht', 1 <= count( $payreq() ) && ! empty( get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09']['id'] ) );
// Klarer Fehler (403) gibt den Tag frei.
delete_option( BWS_Twint_Booking::OPT_FEES );
$GLOBALS['bws_fee_fail'] = 403;
BWS_Twint_Booking::run_fees();
unset( $GLOBALS['bws_fee_fail'] );
t( 'TWINT-Kommission: 403 -> Tag frei, Fehler gemeldet', ! isset( get_option( BWS_Twint_Booking::OPT_FEES, array() )['2026-11-09'] ) && false !== strpos( implode( ' ', BWS_Twint_Booking::findings() ), 'Kommission nicht gebucht' ) );
// Ivo H4: unbekannte Konto-ID abgelehnt.
$rq->set_body( wp_json_encode( array( 'bank_account_id' => 999, 'dry_run' => false ) ) );
$r4 = BWS_Twint_Booking::rest_run( $rq );
t( 'TWINT-REST: unbekanntes Bankkonto abgelehnt (Ivo H4)', is_wp_error( $r4 ) && ! get_option( BWS_Twint_Booking::OPT_BANK ) );
// Einschalten per REST.
BWS_Settings::save( array( 'twint_payment' => 'no' ) );
$rq->set_body( wp_json_encode( array( 'enable_payments' => true, 'dry_run' => false ) ) );
BWS_Twint_Booking::rest_run( $rq );
t( 'TWINT-REST: Zahlungsbuchung einschalten', BWS_Twint_Booking::payments_enabled() );
// Ivo H1: Sperre gegen parallele Buchung.
$tl = $mkinv( 967 ); $tl->update_meta_data( '_bws_invoice_id', 7967 ); $tl->save();
$GLOBALS['bws_inv_state'][7967] = array( 'id' => 7967, 'kb_item_status_id' => 8, 'total' => '89.90', 'total_remaining_payments' => '89.90' );
t( 'Sperre atomar: zweiter Versuch scheitert (Ivo H13)', BWS_Twint_Booking::lock( 'twint_pay_' . $tl->get_id(), 60 ) && ! BWS_Twint_Booking::lock( 'twint_pay_' . $tl->get_id(), 60 ) );
$GLOBALS['bws_requests'] = array();
$r1 = BWS_Twint_Booking::book( $tl );
t( 'TWINT-Zahlung: gesperrt -> keine zweite Buchung (Ivo H1)', 'locked' === $r1['action'] && ! $payreq() );
if ( function_exists( 'as_unschedule_all_actions' ) ) { as_unschedule_all_actions( BWS_Twint_Booking::HOOK_PAYMENT, array( $tl->get_id() ), BWS_AS_GROUP ); }
BWS_Twint_Booking::run_payment_job( $tl->get_id() );
t( 'TWINT-Zahlung: gesperrt -> neuer Versuch geplant (Ivo H13)', ! $payreq() && as_has_scheduled_action( BWS_Twint_Booking::HOOK_PAYMENT, array( $tl->get_id() ), BWS_AS_GROUP ) );
BWS_Twint_Booking::unlock( 'twint_pay_' . $tl->get_id() );
global $wpdb; $wpdb->replace( $wpdb->options, array( 'option_name' => 'bws_lock_twint_x', 'option_value' => (string) ( time() - 5 ), 'autoload' => 'no' ) );
t( 'Sperre: abgelaufene Sperre wird übernommen', BWS_Twint_Booking::lock( 'twint_x', 60 ) ); BWS_Twint_Booking::unlock( 'twint_x' );
// Ivo H11: Kommissionslauf gesperrt -> keine Buchung.
update_option( BWS_Twint_Booking::OPT_FEES_SINCE, '2026-11-05' ); delete_option( BWS_Twint_Booking::OPT_FEES );
BWS_Twint_Booking::lock( 'twint_fees', 60 ); $GLOBALS['bws_requests'] = array();
$fl = BWS_Twint_Booking::run_fees();
t( 'TWINT-Kommission: zweiter Lauf gleichzeitig bucht nicht (Ivo H11)', ! $payreq() && false !== strpos( $fl['error'], 'läuft bereits' ) && ! get_option( BWS_Twint_Booking::OPT_FEES ), wp_json_encode( $fl ) );
BWS_Twint_Booking::unlock( 'twint_fees' );
// Ivo H11: Stand wird pro Tag frisch gelesen: vom anderen Lauf schon vermerkter Tag wird übersprungen.
$GLOBALS['bws_requests'] = array();
update_option( BWS_Twint_Booking::OPT_FEES, array( '2026-11-09' => array( 'id' => 555, 'fee' => 26.68 ) ) );
BWS_Twint_Booking::run_fees();
t( 'TWINT-Kommission: gebuchter Tag nicht nochmals', ! in_array( '2026-11-09', array_map( function ( $r ) { return $r[2]['date'] ?? ''; }, $payreq() ), true ) && 555 === get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09']['id'] );
// Ivo H14: fee_resolved nur für unklare Tage, keine negativen IDs.
$rq->set_body( wp_json_encode( array( 'fee_resolved' => array( '2026-11-09' => 0 ), 'dry_run' => false ) ) );
$r14 = BWS_Twint_Booking::rest_run( $rq );
t( 'fee_resolved: gebuchter Tag abgelehnt (Ivo H14)', is_wp_error( $r14 ) && 555 === get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09']['id'] );
update_option( BWS_Twint_Booking::OPT_FEES, array( '2026-11-09' => array( 'id' => 0, 'fee' => 26.68, 'pending' => time() ) ) );
$rq->set_body( wp_json_encode( array( 'fee_resolved' => array( '2026-11-09' => -5 ), 'dry_run' => false ) ) );
t( 'fee_resolved: negative ID abgelehnt (Ivo H14)', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) && ! empty( get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09']['pending'] ) );
// Ivo H15: Nachtrag quittieren.
update_option( BWS_Twint_Booking::OPT_FEES, array( '2026-11-09' => array( 'id' => 555, 'fee' => 20.00 ) ) );
$had = false !== strpos( implode( ' ', BWS_Twint_Booking::findings() ), 'gebucht 20.00' );
$rq->set_body( wp_json_encode( array( 'fee_ack' => array( '2026-11-09' ), 'dry_run' => false ) ) );
BWS_Twint_Booking::rest_run( $rq );
t( 'Nachtrag quittiert -> kein Befund mehr (Ivo H15)', $had && false === strpos( implode( ' ', BWS_Twint_Booking::findings() ), 'gebucht 20.00' ) );
delete_option( BWS_Twint_Booking::OPT_FEES );
// Ivo H16: Bankkonto als Aufwandkonto abgelehnt.
$bank_acc = (int) BWS_Twint_Booking::bank_account()['account_id'];
$rq->set_body( wp_json_encode( array( 'fee_account_id' => $bank_acc, 'dry_run' => false ) ) );
$r16 = BWS_Twint_Booking::rest_run( $rq );
// Ivo H12: Antwort ohne ID -> «Ausgang unklar», nicht «nicht verbucht».
$tu = $mkinv( 972 ); $tu->update_meta_data( '_bws_invoice_id', 7972 ); $tu->save();
$GLOBALS['bws_inv_state'][7972] = array( 'id' => 7972, 'kb_item_status_id' => 8, 'total' => '89.90', 'total_remaining_payments' => '89.90' );
$GLOBALS['bws_pay_noid'] = true;
try { BWS_Twint_Booking::book( $tu ); $e12 = ''; } catch ( BWS_Exception $e ) { $e12 = $e->getMessage(); }
unset( $GLOBALS['bws_pay_noid'] );
t( 'Zahlung ohne ID: Ausgang unklar (Ivo H12)', 0 === strpos( $e12, 'Ausgang unklar' ) && ! wc_get_order( $tu->get_id() )->get_meta( '_bws_payment_id' ), $e12 );
// Ivo B3: laufende Aktion zählt nicht als eingeplant.
as_unschedule_all_actions( 'bws_test_b3' );
$aid = as_schedule_single_action( time() - 10, 'bws_test_b3', array( 1 ), BWS_AS_GROUP );
$b3a = BWS_Retry::pending( 'bws_test_b3', array( 1 ) );
ActionScheduler_Store::instance()->log_execution( $aid );
t( 'Retry: laufende Aktion blockiert neues Einplanen nicht (Ivo B3)', $b3a && ! BWS_Retry::pending( 'bws_test_b3', array( 1 ) ) && as_has_scheduled_action( 'bws_test_b3', array( 1 ), BWS_AS_GROUP ) );
ActionScheduler_Store::instance()->mark_complete( $aid );
// Ivo H17: fee_resolved bei laufendem Kommissionslauf -> 409.
update_option( BWS_Twint_Booking::OPT_FEES, array( '2026-11-09' => array( 'id' => 0, 'fee' => 26.68, 'pending' => time() ) ) );
BWS_Twint_Booking::lock( 'twint_fees', 60 );
$rq->set_body( wp_json_encode( array( 'fee_resolved' => array( '2026-11-09' => 0 ), 'dry_run' => false ) ) );
$r17 = BWS_Twint_Booking::rest_run( $rq );
BWS_Twint_Booking::unlock( 'twint_fees' );
t( 'fee_resolved während Kommissionslauf abgelehnt (Ivo H17)', is_wp_error( $r17 ) && 'bws_busy' === $r17->get_error_code() && ! empty( get_option( BWS_Twint_Booking::OPT_FEES )['2026-11-09']['pending'] ) );
// Ivo H18: fremde Sperre wird nicht freigegeben.
global $wpdb; $wpdb->replace( $wpdb->options, array( 'option_name' => 'bws_lock_twint_y', 'option_value' => ( time() + 60 ) . '|fremd', 'autoload' => 'no' ) );
BWS_Twint_Booking::unlock( 'twint_y' );
t( 'Fremde Sperre bleibt (Ivo H18)', ! BWS_Twint_Booking::lock( 'twint_y', 60 ) ); $wpdb->delete( $wpdb->options, array( 'option_name' => 'bws_lock_twint_y' ) );
// Ivo H21: fee_ack als Text abgelehnt.
$rq->set_body( wp_json_encode( array( 'fee_ack' => '2026-11-09', 'dry_run' => false ) ) );
t( 'fee_ack als Text abgelehnt (Ivo H21)', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) );
delete_option( BWS_Twint_Booking::OPT_FEES );
// Ivo H20: Bankkonto nicht gespeichert, wenn fee_account_id ungültig.
delete_option( BWS_Twint_Booking::OPT_BANK );
$rq->set_body( wp_json_encode( array( 'bank_account_id' => 5, 'fee_account_id' => 105, 'dry_run' => false ) ) );
t( 'Konten nur zusammen gespeichert (Ivo H20)', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) && ! get_option( BWS_Twint_Booking::OPT_BANK ) );
// Ivo B4: fehlendes Aufwandkonto -> Befund «nicht gebucht», nichts pending.
update_option( BWS_Twint_Booking::OPT_FEES_SINCE, '2026-11-05' ); delete_option( BWS_Twint_Booking::OPT_FEES ); delete_option( BWS_Twint_Booking::OPT_FEES_ERROR );
update_option( BWS_Twint_Booking::OPT_FEE_ACCT, 4242 ); $GLOBALS['bws_requests'] = array();
BWS_Twint_Booking::run_fees();
update_option( BWS_Twint_Booking::OPT_FEE_ACCT, 68 );
t( 'Kommission ohne Aufwandkonto: Befund bleibt (Ivo B4)', ! $payreq() && false !== strpos( implode( ' ', BWS_Twint_Booking::findings() ), 'Kommission nicht gebucht' ) && ! get_option( BWS_Twint_Booking::OPT_FEES ) );
// Ivo B4: unklarer Ausgang bei Buchung -> nur pending-Befund.
delete_option( BWS_Twint_Booking::OPT_FEES_ERROR ); $GLOBALS['bws_fee_fail'] = 504;
BWS_Twint_Booking::run_fees(); unset( $GLOBALS['bws_fee_fail'] );
$fb = implode( ' ', BWS_Twint_Booking::findings() );
t( 'Kommission unklar: ein Befund (Ivo H19)', false !== strpos( $fb, 'Ausgang unklar' ) && false === strpos( $fb, 'Kommission nicht gebucht' ), $fb );
delete_option( BWS_Twint_Booking::OPT_FEES ); delete_option( BWS_Twint_Booking::OPT_FEES_SINCE );
// Ivo H23: ungültiges fee_ack -> Konto und Schalter nicht gespeichert.
delete_option( BWS_Twint_Booking::OPT_BANK ); $fe_before = BWS_Settings::get( 'twint_fees' );
$rq->set_body( wp_json_encode( array( 'bank_account_id' => 5, 'enable_fees' => 'yes' !== $fe_before, 'fee_ack' => array( '2026-01-01' ), 'dry_run' => false ) ) );
t( 'Ungültige Korrektur: nichts gespeichert (Ivo H23)', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) && ! get_option( BWS_Twint_Booking::OPT_BANK ) && BWS_Settings::get( 'twint_fees' ) === $fe_before );
// 1.16.4: Kommission nur mit festem Aufwandkonto einschalten.
delete_option( BWS_Twint_Booking::OPT_FEE_ACCT ); $fe0 = BWS_Settings::get( 'twint_fees' ); BWS_Settings::save( array( 'twint_fees' => 'no' ) );
$rq->set_body( wp_json_encode( array( 'enable_fees' => true, 'dry_run' => false ) ) );
t( 'enable_fees ohne fee_account_id abgelehnt', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) && ! BWS_Settings::enabled( 'twint_fees' ) );
$rq->set_body( wp_json_encode( array( 'enable_fees' => true, 'fee_account_id' => 68, 'dry_run' => false ) ) );
$rf = BWS_Twint_Booking::rest_run( $rq );
t( 'enable_fees mit fee_account_id', ! is_wp_error( $rf ) && BWS_Settings::enabled( 'twint_fees' ) && 68 === (int) get_option( BWS_Twint_Booking::OPT_FEE_ACCT ) );
update_option( BWS_Twint_Booking::OPT_FEE_ACCT, 68 ); BWS_Settings::save( array( 'twint_fees' => $fe0 ) );
// Ivo H27: since bei ausgeschalteter Zahlung -> 409 vor dem Speichern.
BWS_Settings::save( array( 'twint_payment' => 'no' ) ); delete_option( BWS_Twint_Booking::OPT_BANK );
$rq->set_body( wp_json_encode( array( 'bank_account_id' => 5, 'since' => '2026-12-07', 'dry_run' => false ) ) );
$r27 = BWS_Twint_Booking::rest_run( $rq );
t( 'since bei ausgeschalteter Zahlung: nichts gespeichert (Ivo H27)', is_wp_error( $r27 ) && 409 === $r27->get_error_data()['status'] && ! get_option( BWS_Twint_Booking::OPT_BANK ) );
BWS_Settings::save( array( 'twint_payment' => 'yes' ) );
// Ivo B5: keine Ersatzsuche (6840 im Kontenplan wird ohne festes Konto nicht genommen).
delete_option( BWS_Twint_Booking::OPT_FEE_ACCT );
t( 'Aufwandkonto nur fest gesetzt (Ivo B5)', null === BWS_Twint_Booking::fee_account() );
$st5 = BWS_Twint_Booking::rest_status( new WP_REST_Request( 'GET', '/bws/v1/twint-payments' ) )->get_data();
t( 'GET ohne Konto: Hinweis (Ivo H31)', null === $st5['fee_account'] && false !== strpos( (string) $st5['fee_account_error'], 'Kein Aufwandkonto' ) );
$rq->set_body( wp_json_encode( array( 'enable_fees' => true ) ) );
t( 'Probelauf enable_fees ohne Konto: 400 (Ivo H30)', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) );
update_option( BWS_Twint_Booking::OPT_FEE_ACCT, 68 ); BWS_Settings::save( array( 'twint_fees' => 'yes' ) );
$rq->set_body( wp_json_encode( array( 'fee_account_id' => 0, 'dry_run' => false ) ) );
t( 'fee_account_id 0 bei eingeschalteter Kommission abgelehnt (Ivo B5)', is_wp_error( BWS_Twint_Booking::rest_run( $rq ) ) && 68 === (int) get_option( BWS_Twint_Booking::OPT_FEE_ACCT ) );
// Ivo H32: TWINT-Rechnung aus -> since 409 vor dem Speichern.
BWS_Settings::save( array( 'twint_invoice' => 'no' ) ); delete_option( BWS_Twint_Booking::OPT_BANK );
$rq->set_body( wp_json_encode( array( 'bank_account_id' => 5, 'enable_payments' => true, 'since' => '2026-12-07', 'dry_run' => false ) ) );
$r32 = BWS_Twint_Booking::rest_run( $rq );
t( 'TWINT-Rechnung aus: nichts gespeichert (Ivo H32)', is_wp_error( $r32 ) && ! get_option( BWS_Twint_Booking::OPT_BANK ) );
BWS_Settings::save( array( 'twint_invoice' => 'yes' ) );
// 1.16.6: gleiche Artikelnummer, fremder Artikel (GPO B240 vs. Hornady-Hülsen B240) -> nicht verknüpfen.
t( 'Namensvergleich', ! BWS_Product_Sync::names_match( 'GPO PASSION SD 8x42 schwarz – lichtstarkes Fernglas', 'Modifizierte Hülsen Hornady Lock-N-Load 240 Wby Mag' ) && BWS_Product_Sync::names_match( 'Hornady Lock-N-Load Hülsen 240 Wby', 'Modifizierte Hülsen Hornady Lock-N-Load 240 Wby Mag' ) );
$gp = new WC_Product_Simple(); $gp->set_props( array( 'name' => 'GPO PASSION SD 8x42 schwarz – lichtstarkes Fernglas', 'sku' => 'B240', 'regular_price' => '339' ) ); $gp->save();
$GLOBALS['bws_requests'] = array();
try { BWS_Product_Sync::sync( wc_get_product( $gp->get_id() ) ); $eg = ''; } catch ( BWS_Exception $e ) { $eg = $e->getMessage(); }
$wrote = array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'POST' === $r[0] && '2.0/article/1395' === $r[1]; } );
t( 'Fremder Artikel gleicher Nummer: nicht überschrieben', false !== strpos( $eg, 'passt nicht' ) && ! $wrote && ! get_post_meta( $gp->get_id(), '_bws_article_id', true ), $eg );
$gp = wc_get_product( $gp->get_id() ); $gp->update_meta_data( '_bws_link_confirmed', 'yes' ); $gp->save_meta_data();
try { BWS_Product_Sync::sync( wc_get_product( $gp->get_id() ) ); $eg = ''; } catch ( BWS_Exception $e ) { $eg = $e->getMessage(); }
t( 'Mit Freigabe verknüpft', '' === $eg && 1395 === (int) get_post_meta( $gp->get_id(), '_bws_article_id', true ), $eg );
// Ivo B3 (1.16.6): Zahlen, Kaliber, Farben, Artikelnummer zählen nicht; Umlaute gleich.
t( 'Namensvergleich: nur Zahlen/Farben/Code -> kein Treffer', ! BWS_Product_Sync::names_match( 'Magazin 9mm schwarz B240', 'Hülsen 9mm Schwarz B240', 'B240' ) );
t( 'Namensvergleich: Umlaute', BWS_Product_Sync::names_match( 'Gehörschutz Sordin', 'Gehoerschutz Supreme', 'X' ) );
// Ivo B1: Bestellung verknüpft nicht mit fremdem Artikel.
$gq = wc_get_product( $gp->get_id() ); $gq->delete_meta_data( '_bws_link_confirmed' ); $gq->delete_meta_data( '_bws_article_id' ); $gq->save_meta_data(); delete_post_meta( $gq->get_id(), '_bws_article_id' );
try { BWS_Product_Sync::ensure_article( wc_get_product( $gq->get_id() ), false ); $e1 = ''; } catch ( BWS_Exception $e ) { $e1 = $e->getMessage(); }
t( 'Bestellung: fremder Artikel nicht verknüpft (Ivo B1)', false !== strpos( $e1, 'passt nicht' ) && ! get_post_meta( $gq->get_id(), '_bws_article_id', true ), $e1 );
// 1.16.8: Name passt, Preis um Faktor > 5 daneben -> nicht verknüpft.
try { BWS_Product_Sync::guard_first_link( wc_get_product( $gq->get_id() ), 1395, array( 'intern_code' => 'B240', 'intern_name' => 'Hornady Lock-N-Load Hülsen', 'sale_price' => 339 ), array( 'intern_name' => 'Modifizierte Hülsen Hornady Lock-N-Load 240 Wby Mag', 'sale_price' => 24.9 ) ); $e2 = ''; } catch ( BWS_Exception $e ) { $e2 = $e->getMessage(); }
t( 'Erste Verknüpfung: Preisprüfung', false !== strpos( $e2, 'Preis in bexio' ), $e2 );
t( 'Stoppliste: Hülsen/Wby zählen nicht', ! BWS_Product_Sync::names_match( 'GPO Hülsen Wby', 'Hornady Hülsen Wby Win', 'X' ) );
// Ivo 1.16.7: 422- und 404-Weg hängen nicht auf fremden Artikel um.
foreach ( array( 4328 => '422', 9404 => '404' ) as $old_id => $way ) {
	$gw = wc_get_product( $gq->get_id() ); delete_post_meta( $gw->get_id(), '_bws_link_confirmed' );
	update_post_meta( $gw->get_id(), '_bws_article_id', $old_id ); wp_cache_flush();
	$GLOBALS['bws_requests'] = array(); $ew = '';
	try { BWS_Product_Sync::sync( wc_get_product( $gw->get_id() ) ); } catch ( BWS_Exception $e ) { $ew = $e->getMessage(); }
	t( "SKU-Wechsel {$way}: fremder Artikel nicht übernommen", false !== strpos( $ew, 'passt nicht' ) && $old_id === (int) get_post_meta( $gw->get_id(), '_bws_article_id', true ) && ! in_array( '2.0/article/1395', wp_list_pluck( $GLOBALS['bws_requests'], 1 ), true ), $ew . wp_json_encode( wp_list_pluck( $GLOBALS['bws_requests'], 1 ) ) );
}
t( 'fee_account_id = Bankkonto abgelehnt (Ivo H16)', is_wp_error( $r16 ) && 68 === (int) get_option( BWS_Twint_Booking::OPT_FEE_ACCT ), is_wp_error( $r16 ) ? $r16->get_error_message() : wp_json_encode( $r16 ) );
delete_option( BWS_Twint_Booking::OPT_FEES_SINCE );
t( 'TWINT-Kommission: ohne Startdatum nichts fällig', ! BWS_Twint_Booking::due_fees() );

// --- 1.16.0: Total nach Übertragung geändert -> Notiz + Befund ---
$tc2 = $mkinv( 970, 'bacs' ); $tc2->update_meta_data( '_bws_synced_total', '89.90' ); $tc2->save();
$tc2->set_total( 95.70 ); $tc2->save();
$tc2 = wc_get_order( $tc2->get_id() );
$notes = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $tc2->get_id() ) ), 'content' ) );
t( 'Total geändert: Notiz an der Bestellung', false !== strpos( $notes, 'nach der Übertragung geändert (89.90 → 95.70)' ) && '95.7' === $tc2->get_meta( '_bws_total_changed' ), $notes );
$tc2->save();
$cnt = substr_count( implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $tc2->get_id() ) ), 'content' ) ), 'nach der Übertragung geändert' );
t( 'Total geändert: Notiz nur einmal', 1 === $cnt );
t( 'Total geändert: Befund', in_array( '#' . $tc2->get_order_number() . ' (89.90 → 95.70)', BWS_Health::orders_changed_after_sync(), true ), wp_json_encode( BWS_Health::orders_changed_after_sync() ) );
$tc3 = $mkinv( 971, 'bacs' ); $tc3->update_meta_data( '_bws_synced_total', '89.90' ); $tc3->save();
t( 'Total unverändert: kein Befund', ! in_array( '#' . $tc3->get_order_number(), array_map( function ( $x ) { return strtok( $x, ' ' ); }, BWS_Health::orders_changed_after_sync() ), true ) );

// 1.16.9: Einkaufsbestellungen lesen (Pascal 27.12.).
update_option( 'bws_sales_articles', array( 77 => array( 'ADP-1', 'ADP-1', 'Adapter', 8.0 ) ), false );
$GLOBALS['bws_requests'] = array();
$preq = new WP_REST_Request( 'GET', '/bws/v1/purchase-orders' ); $preq->set_param( 'offset', 0 ); $preq->set_param( 'limit', 20 ); $preq->set_param( 'positions', true ); $preq->set_param( 'raw', false );
$po = BWS_Purchase_Orders::rest_list( $preq )->get_data();
t( 'Einkaufsbestellung mit Position und Lieferant', 1 === count( $po['positions'] ) && 'ADP-1' === $po['positions'][0]['article_code'] && 'Arxma AG' === $po['orders'][0]['supplier'] && '37.50' === $po['positions'][0]['position_total'], wp_json_encode( $po ) );
t( 'Einkaufsbestellungen: nur lesend', ! array_filter( $GLOBALS['bws_requests'], function ( $r ) { return 'GET' !== $r[0]; } ) );
t( 'Einkaufsbestellungen: letzte Seite', null === $po['next_offset'] );

// 1.16.9: Warengruppe in sales/stock (Felix 30.12.).
$tg1 = wp_insert_term( 'Munition GT', 'product_cat' ); $tg2 = wp_insert_term( '9mm GT', 'product_cat', array( 'parent' => $tg1['term_id'] ) );
set_transient( BWS_Product_Sync::LEARNED_GROUPS, array( $tg2['term_id'] => 13, $tg1['term_id'] => 13 ), HOUR_IN_SECONDS );
update_option( BWS_Product_Sync::OPTION_GROUP_CODES, array( 'GT-1' => 13 ), false );
$wg = BWS_Sales::with_groups( array( array( 'x', 'GT-1' ), array( 'y', 'GT-2' ) ), 1 );
t( 'Warengruppe: Name = oberste Kategorie', 13 === $wg[0][2] && 'Munition GT' === $wg[0][3] && null === $wg[1][2] && '' === $wg[1][3], wp_json_encode( $wg ) );

t( 'Namensvergleich: nur Stoppwörter -> kein Alarm (Ivo 1.16.8)', BWS_Product_Sync::names_match( 'Hülsen .308 Win', 'HUELSEN 308 WIN', 'X' ) );

// 1.16.10 (Ivo 1.16.9): Lieferant nach Fehler nicht leer gemerkt, keine Optionen geschrieben.
$opt_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" );
$GLOBALS['po_contact_fail'] = true;
$po2 = BWS_Purchase_Orders::rest_list( $preq )->get_data();
$GLOBALS['po_contact_fail'] = false;
$po3 = BWS_Purchase_Orders::rest_list( $preq )->get_data();
t( 'Einkauf: Lieferant nach 429 beim nächsten Mal da', 'Arxma AG' === $po3['orders'][0]['supplier'], wp_json_encode( array( $po2['orders'], $po3['orders'] ) ) );
t( 'Einkauf: keine neuen Optionen', $opt_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ) );

// 1.16.16: Bestellungen «In Wartestellung» sofort nach bexio (Pascal 02.01.2027).
t( 'Standard: In Wartestellung wird übertragen', in_array( 'on-hold', BWS_Settings::defaults()['order_statuses'] ?? array( 'on-hold' ), true ) );
BWS_Settings::save( array( 'sync_orders' => 'yes', 'order_statuses' => array( 'processing', 'completed' ) ) );
t( 'Update von 1.16.15: on-hold ergänzt', BWS_Order_Sync::upgrade_on_hold( '1.16.15' ) && in_array( 'on-hold', BWS_Settings::get( 'order_statuses' ), true ) && in_array( 'processing', BWS_Settings::get( 'order_statuses' ), true ) );
t( 'Update ab 1.16.16 / Neuinstallation: nichts', ! BWS_Order_Sync::upgrade_on_hold( '1.16.16' ) && ! BWS_Order_Sync::upgrade_on_hold( '' ) );
$oh = wc_create_order(); $oh->add_product( wc_get_product( $gun2->get_id() ), 1 ); $oh->set_payment_method( 'bacs' );
$oh->set_address( array( 'first_name' => 'Bank', 'last_name' => 'Kunde', 'address_1' => 'Weg 3', 'postcode' => '4600', 'city' => 'Olten', 'country' => 'CH', 'email' => 'bank' . wp_rand() . '@muster.ch' ), 'billing' );
$oh->calculate_totals(); $oh->save();
as_unschedule_all_actions( 'bws_sync_order', array( $oh->get_id() ), BWS_AS_GROUP );
$oh->update_status( 'on-hold' );
t( 'Banküberweisung «In Wartestellung» sofort eingeplant', (bool) as_has_scheduled_action( 'bws_sync_order', array( $oh->get_id() ), BWS_AS_GROUP ) );
as_unschedule_all_actions( 'bws_sync_order', array( $oh->get_id() ), BWS_AS_GROUP );
t( 'Nachholen wartender Bestellungen', BWS_Order_Sync::sync_waiting() >= 1 && as_has_scheduled_action( 'bws_sync_order', array( $oh->get_id() ), BWS_AS_GROUP ) );
as_unschedule_all_actions( 'bws_sync_order', array( $oh->get_id() ), BWS_AS_GROUP );
$GLOBALS['bws_requests'] = array();
BWS_Order_Sync::sync( wc_get_order( $oh->get_id() ) );
$ohp = array_values( array_filter( $GLOBALS['bws_requests'], function ( $q ) { return 'POST' === $q[0] && '2.0/kb_order' === $q[1]; } ) );
t( 'In Wartestellung: Auftrag angelegt, keine Rechnung/Zahlung', 1 === count( $ohp ) && ! array_filter( $GLOBALS['bws_requests'], function ( $q ) { return false !== strpos( $q[1], 'invoice' ) || false !== strpos( $q[1], 'payment' ); } ), wp_json_encode( array_column( $GLOBALS['bws_requests'], 1 ) ) );
t( 'In Wartestellung: im Shop nicht bezahlt', ! wc_get_order( $oh->get_id() )->is_paid() && ! wc_get_order( $oh->get_id() )->get_date_paid() );

// 1.16.16: Preise der Seriennummer-Kopien folgen dem Shop, nächtlicher Preisabgleich.
$kom = new WC_Product_Simple(); $kom->set_props( array( 'name' => 'Kommissionswaffe', 'sku' => 'KOM-1', 'regular_price' => '500', 'category_ids' => array( $c_pis ) ) ); $kom->save();
$gp = wc_get_product( $gun->get_id() ); $gp->set_regular_price( '700' ); $gp->set_sale_price( '' ); $gp->save();
update_post_meta( $gun->get_id(), '_bws_article_id', 6001 );
$GLOBALS['bws_bexio_articles'] = array(
	array( 'id' => 6001, 'intern_code' => '19442', 'intern_name' => 'Ruger RXM', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0, 'sale_price' => '700.000000' ),
	array( 'id' => 6002, 'intern_code' => '096-77116', 'intern_name' => 'Ruger RXM SN', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1, 'sale_price' => '650.000000' ),
	array( 'id' => 6003, 'intern_code' => '096-77117', 'intern_name' => 'Ruger RXM SN', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1, 'sale_price' => '700.000000' ),
	array( 'id' => 6010, 'intern_code' => 'KOM-1', 'intern_name' => 'Kommission', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1, 'sale_price' => '500.000000' ),
	array( 'id' => 6011, 'intern_code' => '096-1-OCC', 'intern_name' => 'Occasion', 'deliverer_code' => '19442', 'is_stock' => true, 'stock_nr' => 1, 'stock_available_nr' => 1, 'sale_price' => '450.000000' ),
);
as_unschedule_all_actions( BWS_Copy_Prices::HOOK );
BWS_Stock_Import::run();
$rep = get_option( BWS_Copy_Prices::OPTION_REPORT );
t( 'Preisabgleich: 1 Kopie abweichend, Kommission/Occasion ausgenommen', 1 === $rep['copies_n'] && 0 === $rep['main_n'] && false !== strpos( $rep['copies'][0], '096-77116 (19442): bexio 650.00, Shop 700.00' ), wp_json_encode( $rep ) );
t( 'Preisabgleich: Korrektur eingeplant', (bool) as_has_scheduled_action( BWS_Copy_Prices::HOOK, array( $gun->get_id() ), BWS_AS_GROUP ) );
$cposts = function () { $o = array(); foreach ( $GLOBALS['bws_requests'] as $q ) { if ( 'POST' === $q[0] && preg_match( '#^2\.0/article/(\d+)$#', $q[1], $mm ) ) { $o[ (int) $mm[1] ] = $q[2]; } } return $o; };
$GLOBALS['bws_requests'] = array();
BWS_Copy_Prices::run_job( $gun->get_id() );
$cp = $cposts();
t( 'Kopie auf Shop-Preis gesetzt, nur Code/Name/Preis', array( 6002 ) === array_keys( $cp ) && 700.0 === (float) $cp[6002]['sale_price'] && '096-77116' === $cp[6002]['intern_code'] && 3 === count( $cp[6002] ), wp_json_encode( $cp ) );
t( 'Befund in Tagesprüfung ohne IDs', false !== strpos( BWS_Copy_Prices::finding(), '096-77116' ) && false === strpos( BWS_Copy_Prices::finding(), '6002' ) );
// Aktion beginnt: Produkt speichern -> Hauptartikel und alle Kopien (ausser Kommission/Occasion) auf Aktionspreis.
foreach ( $GLOBALS['bws_bexio_articles'] as &$ba ) { if ( 6002 === $ba['id'] ) { $ba['sale_price'] = '700.000000'; } } unset( $ba );
$gp = wc_get_product( $gun->get_id() ); $gp->set_sale_price( '600' );
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( $gp );
$cp = $cposts();
t( 'Aktion: Haupt + 2 Kopien auf 600', isset( $cp[6001], $cp[6002], $cp[6003] ) && 600.0 === (float) $cp[6002]['sale_price'] && 600.0 === (float) $cp[6003]['sale_price'] && ! isset( $cp[6010] ) && ! isset( $cp[6011] ), wp_json_encode( $cp ) );
$GLOBALS['bws_requests'] = array();
BWS_Product_Sync::sync( $gp );
$cp = $cposts();
t( 'Erneut speichern ohne Preisänderung: Kopien nicht erneut geschrieben', array( 6001 ) === array_keys( $cp ), wp_json_encode( array_keys( $cp ) ) );
update_post_meta( $gun->get_id(), BWS_Copy_Prices::META_OWN, 'yes' );
t( 'Eigener Preis je Produkt: keine Kopien', array() === BWS_Copy_Prices::copies( wc_get_product( $gun->get_id() ) ) );
delete_post_meta( $gun->get_id(), BWS_Copy_Prices::META_OWN );
// Preis direkt in bexio geändert -> Shop gilt, Befund.
$gp->set_sale_price( '' ); $gp->save();
$GLOBALS['bws_bexio_articles'][0]['sale_price'] = '999.000000';
as_unschedule_all_actions( 'bws_sync_product' );
BWS_Stock_Import::run();
$rep = get_option( BWS_Copy_Prices::OPTION_REPORT );
t( 'Preis in bexio geändert: Befund und Abgleich eingeplant', 1 === $rep['main_n'] && false !== strpos( $rep['main'][0], '19442: bexio 999.00, Shop 700.00' ) && as_has_scheduled_action( 'bws_sync_product', array( $gun->get_id() ), BWS_AS_GROUP ), wp_json_encode( $rep ) );

// 1.16.16 Ivo Befund 1: Barzahlung (cod) nach Zahlung «In Bearbeitung», nicht «Abgeschlossen»; «Dokumente fehlen» nie abschliessen.
BWS_Settings::save( array( 'status_from_bexio' => 'yes', 'sync_orders' => 'yes' ) );
$st = function ( $o ) { return wc_get_order( $o->get_id() )->get_status(); };
$cod_like = function ( $status ) { return 'completed'; }; // wie WC_Gateway_COD::change_payment_complete_order_status
add_filter( 'woocommerce_payment_complete_order_status', $cod_like, 10 );
$oc1 = $mk( 'on-hold', 821 ); $oc1->set_payment_method( 'cod' ); $oc1->save();
$GLOBALS['bws_kb'][821] = array( 'id' => 821, 'document_nr' => 'AU-821', 'title' => 'WooCommerce Bestellung #' . $oc1->get_order_number(), 'kb_item_status_id' => 5, 'contact_id' => 71, 'total' => '120.00', 'is_valid_from' => '2026-10-01' );
$GLOBALS['bws_invoices'][] = array( 'id' => 21, 'document_nr' => 'RE-21', 'contact_id' => 71, 'title' => 'WooCommerce Bestellung #' . $oc1->get_order_number(), 'kb_item_status_id' => 9, 'total' => '120.00', 'is_valid_from' => '2026-10-02' );
BWS_Status_Import::check( wc_get_order( $oc1->get_id() ) );
t( 'Barzahlung bezahlt -> In Bearbeitung (nicht Abgeschlossen)', 'processing' === $st( $oc1 ) && wc_get_order( $oc1->get_id() )->get_date_paid(), $st( $oc1 ) );
remove_filter( 'woocommerce_payment_complete_order_status', $cod_like, 10 );
register_post_status( 'wc-dok-fehlen', array( 'label' => 'Dokumente fehlen', 'public' => false ) );
add_filter( 'wc_order_statuses', function ( $s ) { $s['wc-dok-fehlen'] = 'Dokumente fehlen'; return $s; } );
$oc2 = $mk( 'processing', 822 ); $oc2->set_date_paid( time() ); $oc2->save(); $oc2->update_status( 'dok-fehlen' );
$GLOBALS['bws_kb'][822] = array( 'id' => 822, 'document_nr' => 'AU-822', 'title' => 'WooCommerce Bestellung #' . $oc2->get_order_number(), 'kb_item_status_id' => 6, 'contact_id' => 72, 'total' => '120.00', 'is_valid_from' => '2026-10-01' );
$GLOBALS['bws_invoices'][] = array( 'id' => 22, 'document_nr' => 'RE-22', 'contact_id' => 72, 'title' => 'WooCommerce Bestellung #' . $oc2->get_order_number(), 'kb_item_status_id' => 9, 'total' => '120.00', 'is_valid_from' => '2026-10-02' );
$done = BWS_Status_Import::check( wc_get_order( $oc2->get_id() ) );
t( '«Dokumente fehlen» + Auftrag erledigt: bleibt, kein Abschluss gemeldet', 'dok-fehlen' === $st( $oc2 ) && ! in_array( 'completed', (array) $done, true ), $st( $oc2 ) . wp_json_encode( $done ) );

// 1.16.16 Ivo Befund 2: leeres bexio-Doppel mit «&amp;»-Code überschreibt den Bestand nicht; echter Artikel mit «&» zählt.
$bx = new WC_Product_Simple(); $bx->set_props( array( 'name' => 'Brunox Test', 'regular_price' => '11.2' ) ); $bx->save();
update_post_meta( $bx->get_id(), '_sku', 'BRT0,100LUB&amp;COR' ); wc_delete_product_transients( $bx->get_id() );
$bxo = wc_get_product( $bx->get_id() ); $bxo->set_stock_status( 'onbackorder' ); $bxo->save();
BWS_Settings::save( array( 'stock_mode' => 'from_bexio' ) );
foreach ( array( array( 7201, 7202 ), array( 7202, 7201 ) ) as $order_ids ) {
	update_post_meta( $bx->get_id(), '_bws_article_id', 7201 ); // verknüpft mit dem echten Artikel
	$arts = array(
		7201 => array( 'id' => 7201, 'intern_code' => 'BRT0,100LUB&COR', 'is_stock' => true, 'stock_nr' => 10, 'stock_available_nr' => 10 ),
		7202 => array( 'id' => 7202, 'intern_code' => 'BRT0,100LUB&amp;COR', 'is_stock' => true, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
	);
	$GLOBALS['bws_bexio_articles'] = array( $arts[ $order_ids[0] ], $arts[ $order_ids[1] ] );
	BWS_Stock_Import::run();
	t( 'Doppel mit &amp; zuletzt/zuerst: Bestand vom verknüpften Artikel (' . implode( ',', $order_ids ) . ')', 'instock' === wc_get_product( $bx->get_id() )->get_stock_status(), wc_get_product( $bx->get_id() )->get_stock_status() );
}
update_post_meta( $bx->get_id(), '_bws_article_id', 7202 ); // live-Fall: mit leerem Doppel verknüpft, Doppel kein Lagerartikel
$GLOBALS['bws_bexio_articles'] = array(
	array( 'id' => 7201, 'intern_code' => 'BRT0,100LUB&COR', 'is_stock' => true, 'stock_nr' => 10, 'stock_available_nr' => 10 ),
	array( 'id' => 7202, 'intern_code' => 'BRT0,100LUB&amp;COR', 'is_stock' => false, 'stock_nr' => 0, 'stock_available_nr' => 0 ),
);
$bxo = wc_get_product( $bx->get_id() ); $bxo->set_stock_status( 'onbackorder' ); $bxo->save();
BWS_Stock_Import::run();
t( 'Live-Fall Brunox: verknüpft mit leerem Doppel -> Bestand bleibt bis zur Neuverknüpfung unverändert', 'onbackorder' === wc_get_product( $bx->get_id() )->get_stock_status() );

echo $GLOBALS["fail"] ? "\n" . $GLOBALS["fail"] . " FEHLER\n" : "\nAlle Integrationstests bestanden.\n";
if ( $GLOBALS["fail"] ) { exit( 1 ); } // Ivo 1.16.16 Befund 3: Fehler = Exit 1.
