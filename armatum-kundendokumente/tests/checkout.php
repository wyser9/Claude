<?php
/**
 * Test Pflicht-Upload im Checkout und Status «Dokumente fehlen» / «Dokumente geprüft» (1.9.0).
 * Nur in einer Test-Installation: php boot.php tests/checkout.php
 */
defined( 'AKD_TESTING' ) || define( 'AKD_TESTING', true );
function akd_co_test() {
	$fail = 0;
	$t    = function ( $l, $c, $x = '' ) use ( &$fail ) { if ( ! $c ) { $fail++; echo "FAIL $l $x\n"; } else { echo "ok   $l\n"; } };
	$mails = array();
	add_filter( 'pre_wp_mail', function ( $null, $atts ) use ( &$mails ) {
		$mails[] = $atts + array( 'exists' => array_map( 'is_file', (array) $atts['attachments'] ) );
		return empty( $GLOBALS['akd_mail_fail'] );
	}, 10, 2 );
	add_filter( 'pre_http_request', function ( $pre, $args, $url ) { return false !== strpos( $url, 'bexio' ) ? new WP_Error( 'x', 'offline' ) : $pre; }, 10, 3 );
	update_option( 'akd_checkout_upload', 'yes' );
	add_filter( 'wc_order_statuses', function ( $l ) { $l['wc-lief-bestellt'] = 'Beim Lieferanten bestellt'; return $l; } );

	if ( ! taxonomy_exists( 'pa_erwerbsbedingungen' ) ) register_taxonomy( 'pa_erwerbsbedingungen', 'product' );
	$term = function ( $name ) { $x = term_exists( $name, 'pa_erwerbsbedingungen' ); return $x ? (int) $x['term_id'] : (int) wp_insert_term( $name, 'pa_erwerbsbedingungen' )['term_id']; };
	$mk   = function ( $name, $terms ) use ( $term ) {
		$p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_regular_price( '100' ); $p->set_status( 'publish' ); $p->save();
		if ( $terms ) wp_set_object_terms( $p->get_id(), array_map( $term, $terms ), 'pa_erwerbsbedingungen' );
		return $p->get_id();
	};
	$pistole = $mk( 'Testpistole', array( 'gültige Ausweiskopie (Pass/ID)', 'WES (Waffenerwerbschein)' ) );
	$muni    = $mk( 'Testmunition', array( 'gültige Ausweiskopie (Pass/ID)', 'WES, Jagdschein, Strafregisterauszug, Polizei- oder BAZG-Dienstausweis oder Europäischer Feuerwaffenpass (eines davon, ab 18)' ) );
	$sammler = $mk( 'Testsammler', array( 'gültige Ausweiskopie (Pass/ID)', 'Ausnahmebewilligung klein (Sammler)' ) );
	$repet   = $mk( 'Testrepetierer', array( 'gültige Ausweiskopie (Pass/ID)', 'Strafregisterauszug (max. 3 Monate)' ) );
	$messer  = $mk( 'Testmesser', array( 'schriftlicher Vertrag, ab 18 Jahren' ) );
	$holster = $mk( 'Testholster', array() );

	// Regeln.
	$r = AKD_Checkout::requirements( array( array( $holster ) ) );
	$t( 'Holster: nichts', ! $r['relevant'] );
	$r = AKD_Checkout::requirements( array( array( $messer ) ) );
	$t( 'Vertrag: nur Hinweis', ! $r['relevant'] && $r['hint'] );
	$r = AKD_Checkout::requirements( array( array( $pistole ), array( $holster ) ) );
	$t( 'Pistole: Ausweis hochladen, WES im Original (1.9.5)', $r['relevant'] && ! isset( $r['groups']['nachweis'] ) && isset( $r['groups']['ausweis'] ) && $r['wes_post'] );
	$r = AKD_Checkout::requirements( array( array( $sammler ) ) );
	$t( 'Sammler: nur Ausnahmebewilligung als Kopie', array( 'ausnahme' ) === $r['groups']['nachweis'][0] && ! $r['wes_post'] );
	$r = AKD_Checkout::requirements( array( array( $pistole ), array( $muni ) ) );
	$t( 'Pistole + Munition: WES deckt Munition (Julia 22.12.)', ! isset( $r['groups']['nachweis'] ) && $r['wes_post'] && $r['ammo_covered'] && ! $r['ammo'] );
	$r = AKD_Checkout::requirements( array( array( $muni ) ) );
	$t( 'Munition: alle sechs Nachweise', $r['ammo'] && 6 === count( $r['groups']['nachweis'][0] ) && in_array( 'efp', $r['groups']['nachweis'][0], true ) );
	$r = AKD_Checkout::requirements( array( array( $muni ), array( $sammler ) ) );
	$t( 'Sammler + Munition: Ausnahmebewilligung gilt', ! $r['ammo'] && 'ausnahme' === $r['groups']['nachweis'][0][0] );
	$t( 'Term-ID 11629 = Munition', 'munition' === AKD_Checkout::term_kind( new WP_Term( (object) array( 'term_id' => 11629, 'name' => 'x' ) ) ) );

	// Gast mit Pistole im Warenkorb.
	wp_set_current_user( 0 );
	WC()->frontend_includes();
	WC()->session = new WC_Session_Handler(); WC()->session->init();
	WC()->customer = new WC_Customer( 0, true );
	WC()->cart = new WC_Cart();
	WC()->cart->add_to_cart( $sammler );
	$st = AKD_Checkout::state();
	$t( 'Gast: zwei Dokumente offen', array( 'ausweis', 'nachweis' ) === $st['open'] && ! $st['ok'] );
	$e = AKD_Checkout::error( false );
	$t( 'ohne Upload: Bestellung gesperrt', false !== strpos( $e, 'Ausweiskopie; Ausnahmebewilligung' ), $e );
	$html = AKD_Checkout::panel();
	$t( 'Kasten mit drei Wahlmöglichkeiten', false !== strpos( $html, 'innert 30 Tagen' ) && false !== strpos( $html, 'bei der Abholung' ) && 2 === substr_count( $html, 'class="akd-send"' ) );
	$t( 'Block-Checkout: Kasten vor dem Block', 0 === strpos( AKD_Checkout::render_block( '<div class="wp-block-woocommerce-checkout"></div>' ), '<div id="akd-co"' ) );

	// Upload über wc-ajax simulieren.
	$pdf = tempnam( sys_get_temp_dir(), 'akd' ); file_put_contents( $pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF" );
	$png = tempnam( sys_get_temp_dir(), 'akd' ); file_put_contents( $png, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
	$ajax = function ( $fn, $post, $file = null ) {
		$_POST = $post + array( 'nonce' => wp_create_nonce( 'akd_co' ) );
		$_FILES = $file ? array( 'file' => $file ) : array();
		add_filter( 'wp_die_ajax_handler', function () { return function ( $m ) { throw new Exception( 'die' ); }; } );
		add_filter( 'wp_doing_ajax', '__return_true' );
		ob_start();
		try { call_user_func( array( 'AKD_Checkout', $fn ) ); } catch ( Exception $e ) { }
		$out = ob_get_clean();
		remove_all_filters( 'wp_doing_ajax' );
		return json_decode( $out, true );
	};
	$j = $ajax( 'ajax_upload', array( 'group' => 'ausweis', 'type' => 'ausweis', 'date' => '31.05.2031', 'birth' => '' ), array( 'name' => 'id.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Ausweis ohne Geburtsdatum abgelehnt', is_array( $j ) && ! $j['ok'] && false !== strpos( $j['msg'], 'Geburtsdatum' ), wp_json_encode( $j ) );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'jagd', 'date' => '01.01.2026' ), array( 'name' => 'j.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => 100 ) );
	$t( 'Jagdschein bei Sammlerwaffe nicht erlaubt', ! $j['ok'] && false !== strpos( $j['msg'], 'Art' ) );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'ausnahme', 'date' => '01.01.2026' ), array( 'name' => 'w.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => 11 * 1048576 ) );
	$t( 'über 10 MB abgelehnt', ! $j['ok'] && false !== strpos( $j['msg'], '10 MB' ), $j['msg'] );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'ausnahme', 'date' => '01.01.2026' ), array( 'name' => 'w.heic', 'tmp_name' => $pdf, 'error' => 0, 'size' => 100 ) );
	$t( 'HEIC im Checkout abgelehnt', ! $j['ok'] && false !== strpos( $j['msg'], 'JPG oder PNG' ), $j['msg'] );
	$j = $ajax( 'ajax_upload', array( 'group' => 'ausweis', 'type' => 'ausweis', 'date' => '31.05.2031', 'birth' => '7.7.1975' ), array( 'name' => 'id.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Ausweis angenommen', $j['ok'] && false !== strpos( $j['html'], '✓' ), wp_json_encode( $j ) );
	$p = AKD_Checkout::pending();
	$t( 'Datei im geschützten Ordner, ohne Endung', 1 === count( $p ) && false !== strpos( $p[0]['path'], '/akd-tmp/akd-' ) && false === strpos( basename( $p[0]['path'] ), '.' ) && is_file( dirname( $p[0]['path'] ) . '/.htaccess' ) );
	$t( 'noch Nachweis offen', array( 'nachweis' ) === AKD_Checkout::state()['open'] );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'ausnahme', 'date' => '01.03.2026' ), array( 'name' => 'w.png', 'tmp_name' => $png, 'error' => 0, 'size' => filesize( $png ) ) );
	$t( 'WES (PNG) angenommen', $j['ok'] );
	$t( 'jetzt darf bestellt werden', '' === AKD_Checkout::error( false ) );

	// Wahl «bei Abholung zeigen» ohne Abholung.
	$ajax( 'ajax_choice', array( 'choice' => 'pickup' ) );
	$t( 'Abholung-Option ohne Abholung gesperrt', false !== strpos( AKD_Checkout::error( false ), 'nur bei Abholung' ) );
	$t( 'Abholung-Option mit Abholung ok', '' === AKD_Checkout::error( true ) );
	$t( 'Abholung erkannt', AKD_Checkout::is_pickup( array( 'pickup_location:0' ) ) && ! AKD_Checkout::is_pickup( array( 'flat_rate:1' ) ) );
	$ajax( 'ajax_choice', array( 'choice' => 'upload' ) );

	// Store-API-Prüfung wirft RouteException.
	$draft = wc_create_order(); $draft->add_product( wc_get_product( $sammler ) ); $draft->save();
	$ajax( 'ajax_remove', array( 'group' => 'nachweis' ) );
	$threw = false;
	try { AKD_Checkout::validate_store_api( $draft ); } catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e ) { $threw = 'akd_documents_missing' === $e->getErrorCode(); }
	$t( 'Store API: Fehler bei fehlendem Nachweis', $threw );
	$t( 'entfernte Datei gelöscht', 1 === count( AKD_Checkout::pending() ) );
	$ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'ausnahme', 'date' => '01.03.2026' ), array( 'name' => 'w.png', 'tmp_name' => $png, 'error' => 0, 'size' => filesize( $png ) ) );
	$errs = new WP_Error();
	AKD_Checkout::validate_classic( array( 'shipping_method' => array( 'flat_rate:1' ) ), $errs );
	$t( 'klassischer Checkout ok mit beiden Dateien', ! $errs->has_errors() );

	// Bestellung angelegt (noch nicht bezahlt, z.B. TWINT): Dateien warten.
	$paths = wp_list_pluck( AKD_Checkout::pending(), 'path' );
	$order = wc_create_order( array( 'created_via' => 'store-api' ) ); $order->add_product( wc_get_product( $sammler ) );
	$order->set_billing_first_name( 'Eva' ); $order->set_billing_last_name( 'Test' ); $order->set_billing_email( 'eva@example.com' ); $order->save();
	$mails = array();
	AKD_Checkout::order_processed( $order );
	$order = wc_get_order( $order->get_id() );
	$t( 'vor der Zahlung nichts an bexio', ! $mails && 2 === count( (array) $order->get_meta( '_akd_pending_files' ) ) && array_filter( array_map( 'is_file', $paths ) ) );
	$t( 'Sitzung geleert', ! AKD_Checkout::pending() && 'upload' === AKD_Checkout::choice() );
	$t( 'Wahl und Prüfpflicht gemerkt', 'upload' === $order->get_meta( '_akd_choice' ) && 'yes' === $order->get_meta( '_akd_need_check' ) );

	// Zahlung (TWINT/Karte): zuerst «In Bearbeitung» mit Mails und bexio, dann «Dokumente fehlen» (Ivo B1/B2).
	$seen = array();
	$spy  = function ( $id, $from, $to ) use ( &$seen ) { $seen[] = $from . '>' . $to; };
	add_action( 'woocommerce_order_status_changed', $spy, 20, 3 );
	wp_clear_scheduled_hook( AKD_Check::HOOK, array( $order->get_id() ) );
	$order->payment_complete( 'TX1' );
	remove_action( 'woocommerce_order_status_changed', $spy, 20 );
	$order = wc_get_order( $order->get_id() );
	$bex   = array_values( array_filter( $mails, function ( $m ) { return 'upload.Armatum@bexiofiles.com' === $m['to']; } ) );
	$other = array_values( array_filter( $mails, function ( $m ) { return 'upload.Armatum@bexiofiles.com' !== $m['to']; } ) );
	$t( 'Zahlung läuft über «In Bearbeitung» (bexio-Übertragung)', in_array( 'pending>processing', $seen, true ) && in_array( 'processing>dok-fehlen', $seen, true ), implode( ',', $seen ) );
	$t( 'Bestellmails gehen raus', count( $other ) >= 1, wp_json_encode( wp_list_pluck( $mails, 'subject' ) ) );
	$t( 'nach Zahlung zwei Mails an bexio-Posteingang', 2 === count( $bex ) && $bex[0]['exists'] === array( true ) );
	$t( 'keine Kopie an Menschen', ! array_filter( $bex, function ( $m ) { return ! empty( $m['headers'] ); } ) );
	$t( 'bexio-Mail ohne E-Mail-Adresse und Geburtsdatum', false === strpos( $bex[0]['message'], '@' ) && false === strpos( $bex[0]['message'], 'Geburtsdatum' ) );
	$t( 'Dateinamen nach Schema', in_array( '31.05.2031 Ausweis Eva Test.pdf', (array) $order->get_meta( '_akd_uploads' ), true ) && in_array( '01.03.2026 Ausnahmebewilligung Eva Test.png', (array) $order->get_meta( '_akd_uploads' ), true ) );
	$t( 'Zwischendateien gelöscht', ! array_filter( array_map( 'is_file', $paths ) ) && ! $order->get_meta( '_akd_pending_files' ) );
	$t( 'Geburtsdatum gemerkt', '1975-07-07' === $order->get_meta( AKD_Check::META_BIRTH ) );
	$t( 'nach Zahlung «Dokumente fehlen»', 'dok-fehlen' === $order->get_status(), $order->get_status() );
	$t( 'Prüfung eingeplant, Ergebnis gesetzt (Snippet 234 sperrt)', (bool) wp_next_scheduled( AKD_Check::HOOK, array( $order->get_id() ) ) && 'warten' === ( $order->get_meta( '_akd_result' )['status'] ?? '' ) );
	$t( 'gilt als bezahlt (kein bexio-Hin-und-her)', $order->is_paid() );
	$t( 'bleibt offen für bexio-Abgleich', in_array( 'dok-fehlen', apply_filters( 'bws_open_order_statuses', array( 'processing' ) ), true ) && in_array( 'wc-dok-fehlen', AKD_Check::open_statuses(), true ) );
	$t( 'Status in der Liste', isset( wc_get_order_statuses()['wc-dok-fehlen'], wc_get_order_statuses()['wc-dok-geprueft'] ) );
	// Von Hand abschliessen ohne Prüfung (Ivo N3).
	wp_set_current_user( 1 ); add_filter( 'wp_doing_ajax', '__return_true' );
	$mails = array();
	$order->update_status( 'completed' );
	$t( 'Abschliessen ohne Prüfung von Hand gesperrt', 'dok-fehlen' === wc_get_order( $order->get_id() )->get_status() );
	$t( 'keine Abschlussmail bei Sperre (Ivo N6)', ! $mails, wp_json_encode( wp_list_pluck( $mails, 'subject' ) ) );
	$t( 'Hinweis im Backend', (bool) get_transient( 'akd_guard_1' ) );
	$order = wc_get_order( $order->get_id() ); $order->update_status( 'lief-bestellt' );
	$t( '«Beim Lieferanten bestellt» ohne Prüfung gesperrt', 'dok-fehlen' === wc_get_order( $order->get_id() )->get_status() );
	remove_all_filters( 'wp_doing_ajax' ); wp_set_current_user( 0 );
	$order = wc_get_order( $order->get_id() );
	$order->update_status( 'processing' );
	$order = wc_get_order( $order->get_id() );
	$t( 'zurück auf «In Bearbeitung» geht nicht ohne Prüfung', 'dok-fehlen' === $order->get_status(), $order->get_status() );

	// Snippet 234: lief-bestellt nur bei grüner Prüfung.
	$t( 'Prüfung nicht grün (Snippet 234 sperrt)', 'ok' !== ( $order->get_meta( '_akd_result' )['status'] ?? '' ) );

	// Geprüft.
	wp_set_current_user( 1 );
	$order->update_status( 'dok-geprueft' );
	$order = wc_get_order( $order->get_id() );
	$t( 'nach «Dokumente geprüft» wieder «In Bearbeitung», nicht «Abgeschlossen» (Ivo N7)', 'processing' === $order->get_status(), $order->get_status() );
	ob_start(); AKD_Admin::render_box( $o_warn = wc_get_order( $order->get_id() ) ); ob_end_clean();
	$t( 'Prüfung grün mit Name', 'ok' === $order->get_meta( '_akd_result' )['status'] && 'admin' === $order->get_meta( '_akd_checked' )['user'] );
	AKD_Check::run( $order, true );
	$order = wc_get_order( $order->get_id() );
	$t( 'neue Prüfung bleibt grün (auch ohne bexio-Kontakt, Ivo N1)', 'ok' === $order->get_meta( '_akd_result' )['status'] );
	$order->update_status( 'on-hold' ); $order->update_status( 'processing' );
	$t( 'kein erneutes Sperren', 'processing' === wc_get_order( $order->get_id() )->get_status() );
	ob_start(); AKD_Admin::render_box( $order ); $html = ob_get_clean();
	$t( 'Kasten zeigt Checkout und Prüfer', false !== strpos( $html, 'im Checkout hochgeladen' ) && false !== strpos( $html, 'Von Hand geprüft' ) );

	// Nachreichen: keine Datei, kein Mail.
	wp_set_current_user( 0 );
	$ajax( 'ajax_choice', array( 'choice' => 'later' ) );
	$t( 'Nachreichen erlaubt', '' === AKD_Checkout::error( false ) );
	$o2 = wc_create_order(); $o2->add_product( wc_get_product( $sammler ) ); $o2->save();
	$mails = array();
	AKD_Checkout::order_processed( $o2 );
	$o2 = wc_get_order( $o2->get_id() );
	$t( 'Nachreichen: Meta, kein Mail', 'later' === $o2->get_meta( '_akd_choice' ) && ! $mails );
	$o2->set_status( 'on-hold' ); $o2->save();
	$t( 'Vorauskasse (wartend) bleibt wartend', 'on-hold' === wc_get_order( $o2->get_id() )->get_status() );

	// Mailfehler: Datei trotzdem gelöscht, Notiz.
	$ajax( 'ajax_choice', array( 'choice' => 'upload' ) );
	$ajax( 'ajax_upload', array( 'group' => 'ausweis', 'type' => 'ausweis', 'date' => '31.05.2031', 'birth' => '07.07.1975' ), array( 'name' => 'id.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$paths = wp_list_pluck( AKD_Checkout::pending(), 'path' );
	$GLOBALS['akd_mail_fail'] = true;
	$o3 = wc_create_order(); $o3->add_product( wc_get_product( $sammler ) ); $o3->save();
	AKD_Checkout::order_processed( $o3 );
	wc_get_order( $o3->get_id() )->update_status( 'on-hold' ); // Vorauskasse: Bestellung bestätigt, Dateien gehen an bexio.
	unset( $GLOBALS['akd_mail_fail'] );
	$o3   = wc_get_order( $o3->get_id() );
	$note = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $o3->get_id() ) ), 'content' ) );
	$t( 'Mailfehler: Datei gelöscht, Kunde muss neu hochladen', ! array_filter( array_map( 'is_file', $paths ) ) && false !== strpos( $note, 'NICHT übermittelt' ) && 'later' === $o3->get_meta( '_akd_choice' ) );

	// Angemeldeter Kunde mit grüner Prüfung.
	$uid = username_exists( 'gruen' ) ?: wp_create_user( 'gruen', 'pw', 'gruen@example.com' );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-2 months' ) ) . ' Waffenerwerbsschein Gruen.pdf' ) );
	wp_set_current_user( $uid );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $muni ); // 1.9.6: gespeicherter WES zählt nur noch für Munition (Julia 22.12.).
	$html = AKD_Checkout::panel();
	$t( 'grün: nur Hinweis «Deine Dokumente liegen vor»', false !== strpos( $html, 'Deine Dokumente liegen vor' ) && false === strpos( $html, 'class="akd-send"' ), substr( strip_tags( $html ), 0, 200 ) );
	$t( 'grün: keine Sperre', '' === AKD_Checkout::error( false ) );
	$o4 = wc_create_order( array( 'customer_id' => $uid ) ); $o4->add_product( wc_get_product( $muni ) ); $o4->save();
	AKD_Checkout::order_processed( $o4 );
	$o4->payment_complete();
	$t( 'grün: nach Zahlung «In Bearbeitung»', 'processing' === wc_get_order( $o4->get_id() )->get_status() );

	// Angemeldet, nur Ausweis vorhanden (Munition): nur Nachweis offen.
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf' ) );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $muni );
	$st = AKD_Checkout::state();
	$t( 'Ausweis vorhanden: nur Nachweis offen', array( 'nachweis' ) === $st['open'] && isset( $st['have']['ausweis'] ) );

	// Bestellung ohne Kasten (z.B. TWINT Express, Ivo N4): nach Zahlung trotzdem «Dokumente fehlen».
	wp_set_current_user( 0 );
	$o5 = wc_create_order( array( 'created_via' => 'checkout' ) ); $o5->add_product( wc_get_product( $pistole ) ); $o5->save();
	$o5->payment_complete( 'TWX' );
	$o5 = wc_get_order( $o5->get_id() );
	$t( 'Express ohne Kasten: «Dokumente fehlen»', 'dok-fehlen' === $o5->get_status() && 'ohne' === $o5->get_meta( '_akd_choice' ), $o5->get_status() );
	$o6 = wc_create_order( array( 'created_via' => 'admin' ) ); $o6->add_product( wc_get_product( $sammler ) ); $o6->save();
	$o6->payment_complete();
	$t( 'von Hand erfasste Bestellung unverändert', 'processing' === wc_get_order( $o6->get_id() )->get_status() );
	// Storno vor Zahlung: Dateien gelöscht, nichts an bexio.
	$ajax( 'ajax_upload', array( 'group' => 'ausweis', 'type' => 'ausweis', 'date' => '31.05.2031', 'birth' => '07.07.1975' ), array( 'name' => 'id.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'ausnahme', 'date' => '01.03.2026' ), array( 'name' => 'w.png', 'tmp_name' => $png, 'error' => 0, 'size' => filesize( $png ) ) );
	$paths = wp_list_pluck( AKD_Checkout::pending(), 'path' );
	$o7 = wc_create_order( array( 'created_via' => 'store-api' ) ); $o7->add_product( wc_get_product( $pistole ) ); $o7->save();
	AKD_Checkout::order_processed( $o7 );
	$mails = array();
	wc_get_order( $o7->get_id() )->update_status( 'cancelled' );
	$t( 'Storno vor Zahlung: Dateien gelöscht, nichts an bexio', 2 === count( $paths ) && ! array_filter( array_map( 'is_file', $paths ) ) && ! array_filter( $mails, function ( $m ) { return 'upload.Armatum@bexiofiles.com' === $m['to']; } ) );

	// Dienstausweis ohne Datum (Julia/Pascal 21.12.): Upload ohne Datum und ohne Geburtsdatum möglich.
	$v = AKD_Upload::validate_doc( 'dienst', '', array( 'name' => 'd.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Dienstausweis ohne Datum angenommen', $v[0] && 0 === $v[2]['ts'] && ! $v[2]['bts'], $v[1] );
	$t( 'Dateiname ohne Datum', 'Dienstausweis Hans Test.pdf' === AKD_Upload::file_name( 'dienst', 0, 'Hans Test', 'pdf' ) );
	$v = AKD_Upload::validate_doc( 'dienst', '01.01.2020', array( 'name' => 'd.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Dienstausweis abgelaufen abgelehnt', ! $v[0] && false !== strpos( $v[1], 'abgelaufen' ) );
	$v = AKD_Upload::validate_doc( 'dienst', '31.12.2030', array( 'name' => 'd.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Dienstausweis mit Ablaufdatum angenommen', $v[0] && $v[2]['ts'] > time() );
	$v = AKD_Upload::validate_doc( 'wes', '', array( 'name' => 'd.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'WES ohne Datum weiterhin abgelehnt', ! $v[0] );
	$dl = implode( ' ', array_filter( explode( "\n", AKD_Check::ammo_text( wc_get_order( $o2->get_id() ), array( 'missing' => array( 'x' ), 'docs' => array() ) ) ), function ( $l ) { return false !== strpos( $l, 'Dienstausweis' ); } ) );
	$t( 'Munitionsmail: Dienstausweis ohne «2 Jahre»', '' !== $dl && false === strpos( $dl, '2 Jahre' ) && false !== strpos( $dl, 'Dienstausweisnummer' ), $dl );

	// 1.9.4: Kasten-Text ohne 01.01.1970 (Ivo H1), «Meine Dokumente» zeigt gültigen Dienstausweis nicht rot (Ivo H2).
	wp_set_current_user( 0 );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $muni );
	$ajax( 'ajax_choice', array( 'choice' => 'upload' ) );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'dienst', 'date' => '' ), array( 'name' => 'd.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Kasten: Dienstausweis «ohne Datum», kein 1970', $j['ok'] && false !== strpos( $j['html'], '(ohne Datum)' ) && false === strpos( $j['html'], '1970' ), wp_strip_all_tags( $j['html'] ) );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'dienst', 'date' => '31.12.2030' ), array( 'name' => 'd.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Kasten: Dienstausweis «gültig bis 31.12.2030»', false !== strpos( $j['html'], '(gültig bis 31.12.2030)' ) );
	$ajax( 'ajax_remove', array( 'group' => 'nachweis' ) );
	$line = new ReflectionMethod( 'AKD_Account', 'line' ); $line->setAccessible( true );
	$r = AKD_Docs::evaluate( array( array( 'name' => '31.12.2030 Dienstausweis Hans.pdf', 'created' => 0 ) ), time(), true );
	$l = $line->invoke( null, $r['docs']['dienstausweis'], 'dienstausweis' );
	$t( 'Meine Dokumente: gültiger Dienstausweis nicht rot', 'wait' === $l[0] && false !== strpos( $l[1], 'gültig bis 31.12.2030' ), wp_json_encode( $l ) );
	$r = AKD_Docs::evaluate( array( array( 'name' => '31.12.2020 Dienstausweis Hans.pdf', 'created' => 0 ) ), time(), true );
	$l = $line->invoke( null, $r['docs']['dienstausweis'], 'dienstausweis' );
	$t( 'Meine Dokumente: abgelaufener Dienstausweis «abgelaufen am»', 'err' === $l[0] && false !== strpos( $l[1], 'abgelaufen am 31.12.2020' ) );
	$r = AKD_Docs::evaluate( array( array( 'name' => 'WES 01.01.2020.pdf', 'created' => 0 ) ), time() );
	$t( 'Meine Dokumente: alter WES weiter «zu alt seit»', 'err' === $line->invoke( null, $r['docs']['wes'], 'wes' )[0] && false !== strpos( $line->invoke( null, $r['docs']['wes'], 'wes' )[1], 'zu alt seit' ) );
	$note = AKD_Check::note_text( AKD_Docs::evaluate( array( array( 'name' => 'Ausweis 12.2030.pdf', 'created' => 0 ), array( 'name' => 'Dienstausweis Hans.pdf', 'created' => 0 ) ), time(), true ) + array( 'note' => '' ) );
	$t( 'Bestellnotiz nennt Dienstausweis (Ivo H5)', false !== strpos( $note, 'Dienstausweis: ohne Datum' ) && false === strpos( $note, 'Jagdschein:' ), $note );

	// 1.9.5: Pistole, WES im Original per Post (Pascal 22.12.).
	wp_set_current_user( 0 );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $pistole );
	$ajax( 'ajax_choice', array( 'choice' => 'upload' ) );
	$st   = AKD_Checkout::state();
	$html = AKD_Checkout::panel();
	$t( 'Pistole Gast: nur Ausweis offen', array( 'ausweis' ) === $st['open'] );
	$t( 'Pistole Gast: ein Upload-Feld, Hinweis aufs Original mit Adresse', 1 === substr_count( $html, 'class="akd-send"' ) && false !== strpos( $html, 'im Original per Post' ) && false !== strpos( $html, 'Armatum GmbH' ), wp_strip_all_tags( $html ) );
	$t( 'Pistole Gast: kein WES-Upload wählbar', false === strpos( $html, 'value="wes"' ) );
	$e = AKD_Checkout::error( false );
	$t( 'Pistole Gast: Fehler nennt nur Ausweiskopie', false !== strpos( $e, 'Ausweiskopie.' ) && false === strpos( $e, 'Waffenerwerbsschein' ), $e );
	$j = $ajax( 'ajax_upload', array( 'group' => 'nachweis', 'type' => 'wes', 'date' => '01.03.2026' ), array( 'name' => 'w.png', 'tmp_name' => $png, 'error' => 0, 'size' => filesize( $png ) ) );
	$t( 'Pistole: WES-Upload abgelehnt', ! $j['ok'] );
	$ajax( 'ajax_upload', array( 'group' => 'ausweis', 'type' => 'ausweis', 'date' => '31.05.2031', 'birth' => '07.07.1975' ), array( 'name' => 'id.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'Pistole: mit Ausweis darf bestellt werden', '' === AKD_Checkout::error( false ) );
	WC()->cart->add_to_cart( $muni );
	$o8 = wc_create_order( array( 'created_via' => 'store-api' ) ); $o8->add_product( wc_get_product( $pistole ) ); $o8->add_product( wc_get_product( $muni ) ); $o8->set_billing_first_name( 'Pia' ); $o8->save();
	AKD_Checkout::order_processed( $o8 );
	$o8->payment_complete( 'TX8' );
	$o8   = wc_get_order( $o8->get_id() );
	$note = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $o8->get_id() ) ), 'content' ) );
	$t( 'Pistole + Munition: nach Zahlung «Dokumente fehlen»', 'dok-fehlen' === $o8->get_status(), $o8->get_status() );
	$t( 'Notiz: WES im Original, Munition gedeckt', false !== strpos( $note, 'im Original per Post' ) && false !== strpos( $note, 'Munition gedeckt durch WES der Waffe' ), $note );
	$rem = AKD_Check::reminder_text( $o8, array( 'missing' => array( 'einen Waffenerwerbsschein oder eine Ausnahmebewilligung (x)' ) ) );
	$t( 'Erinnerung: WES im Original, kein Upload-Link', false !== strpos( $rem, 'Waffenerwerbsschein im Original' ) && false === strpos( $rem, 'hier hoch' ) && false === strpos( $rem, 'oder eine Ausnahmebewilligung' ), $rem );
	$rem = AKD_Check::reminder_text( $o8, array( 'missing' => array( 'eine Kopie deines Ausweises', 'einen Waffenerwerbsschein (x)' ) ) );
	$t( 'Erinnerung: Ausweis hochladen, WES per Post', false !== strpos( $rem, 'Kopie deines Ausweises' ) && false !== strpos( $rem, 'Kopien hier hoch' ) && false !== strpos( $rem, 'Armatum GmbH' ) );
	// Angemeldet mit WES in bexio: trotzdem nicht vorab grün, Original zu dieser Waffe abwarten (Julia 22.12.).
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-2 months' ) ) . ' Waffenerwerbsschein Gruen.pdf' ) );
	wp_set_current_user( $uid );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $pistole );
	$st   = AKD_Checkout::state();
	$html = AKD_Checkout::panel();
	$t( 'Pistole mit alten Dokumenten: nicht grün, aber nichts hochzuladen', ! $st['ok'] && ! $st['open'] && '' === AKD_Checkout::error( false ) );
	$t( 'Pistole mit alten Dokumenten: keine Wahl, Hinweis Original', false === strpos( $html, 'name="akd_choice"' ) && false !== strpos( $html, 'im Original per Post' ) && false !== strpos( $html, 'liegt uns bereits vor' ), wp_strip_all_tags( $html ) );
	$o9 = wc_create_order( array( 'customer_id' => $uid, 'created_via' => 'store-api' ) ); $o9->add_product( wc_get_product( $pistole ) ); $o9->save();
	AKD_Checkout::order_processed( $o9 );
	$o9->payment_complete();
	$t( 'Pistole mit alten Dokumenten: «Dokumente fehlen» bis Original geprüft', 'dok-fehlen' === wc_get_order( $o9->get_id() )->get_status() );
	wp_set_current_user( 0 );

	// 1.9.6 (Ivo B1-B3, H3, H6; Julia 22.12.).
	$res9 = AKD_Check::run( wc_get_order( $o9->get_id() ), true );
	$t( 'B1: Waffe mit WES in bexio nicht grün', 'fehlt' === $res9['status'] && preg_grep( '/im Original/', $res9['missing'] ), wp_json_encode( $res9['missing'] ) );
	ob_start(); AKD_Account::thankyou( $o9->get_id() ); $ty = ob_get_clean();
	$t( 'B2: Danke-Seite beim angemeldeten Kunden mit WES nennt Original', false !== strpos( $ty, 'im Original per Post' ), $ty );
	$form = new ReflectionMethod( 'AKD_Upload', 'form' ); $form->setAccessible( true );
	$fh   = $form->invoke( null, wc_get_order( $o9->get_id() ), array() );
	$t( 'B3: Upload-Seite bei Waffe ohne WES-Auswahl, mit Hinweis', false === strpos( $fh, 'value="wes"' ) && false !== strpos( $fh, 'value="ausweis"' ) && false !== strpos( $fh, 'im Original per Post' ) );
	$pr = AKD_Upload::process( wc_get_order( $o9->get_id() ), 'wes', '01.03.2026', array( 'name' => 'w.png', 'tmp_name' => $png, 'error' => 0, 'size' => filesize( $png ) ) );
	$t( 'B3: WES-Upload für Waffenbestellung abgelehnt', ! $pr[0] && false !== strpos( $pr[1], 'Original' ) );
	wp_set_current_user( $uid );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-2 months' ) ) . ' Waffenerwerbsschein Gruen.pdf' ) );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $sammler );
	$st = AKD_Checkout::state();
	$t( 'H3/Julia 1: Sammlerwaffe, Kunde hat nur WES: Nachweis offen', ! $st['ok'] && array( 'nachweis' ) === $st['open'], wp_json_encode( $st['open'] ) );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-2 months' ) ) . ' Ausnahmebewilligung Gruen.pdf' ) );
	$st = AKD_Checkout::state();
	$t( 'Julia 3: Sammlerwaffe mit gespeicherter Bewilligung: nichts hochladen, aber nicht grün', ! $st['ok'] && ! $st['open'], wp_json_encode( array( $st['open'], $st['have'], AKD_Upload::names_for_user( $uid ) ) ) );
	$o10 = wc_create_order( array( 'customer_id' => $uid, 'created_via' => 'store-api' ) ); $o10->add_product( wc_get_product( $sammler ) ); $o10->add_product( wc_get_product( $muni ) ); $o10->save();
	WC()->cart->add_to_cart( $muni );
	AKD_Checkout::order_processed( $o10 );
	$o10->payment_complete();
	$n10 = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $o10->get_id() ) ), 'content' ) );
	$t( 'H6: grüner Kunde mit Bewilligung + Munition: «Dokumente fehlen» und Julias Notiz', 'dok-fehlen' === wc_get_order( $o10->get_id() )->get_status() && false !== strpos( $n10, 'Ausnahmebewilligung der Waffe gedeckt' ) );
	wp_set_current_user( 0 );
	$o11 = wc_create_order( array( 'created_via' => 'checkout' ) ); $o11->add_product( wc_get_product( $pistole ) ); $o11->add_product( wc_get_product( $muni ) ); $o11->save();
	$o11->payment_complete( 'TW11' );
	$n11 = implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $o11->get_id() ) ), 'content' ) );
	$t( 'H6: Express Pistole + Munition: Notiz mit Original und Julias Bedingungen', 'dok-fehlen' === wc_get_order( $o11->get_id() )->get_status() && false !== strpos( $n11, 'im Original' ) && false !== strpos( $n11, 'Munition gedeckt' ), $n11 );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $muni );
	ob_start(); AKD_Account::checkout_notice(); $cn = ob_get_clean();
	$t( 'H2: Hinweis bei reiner Munition ohne WES-Original', '' !== $cn && false === strpos( $cn, 'Original' ), $cn );

	// 1.9.7 (Ivo H11, H12, H14, H15; Julia 22.12.).
	$r = AKD_Checkout::requirements( array( array( $repet ) ) );
	$t( 'H12: Strafregister-Artikel nimmt nur den Auszug', array( 'strafregister' ) === $r['groups']['nachweis'][0] && $r['straf'] );
	$rem = AKD_Check::reminder_text( wc_get_order( $o10->get_id() ), AKD_Check::run( wc_get_order( $o10->get_id() ), true ) );
	$t( 'H11: Erinnerung Sammlerwaffe mit Bewilligung ohne WES/Strafregister', false === strpos( $rem, 'Waffenerwerbsschein' ) && false === strpos( $rem, 'Strafregister' ) && false !== strpos( $rem, 'für genau diese Waffe' ), $rem );
	$o12 = wc_create_order(); $o12->add_product( wc_get_product( $repet ) ); $o12->save();
	$rem = AKD_Check::reminder_text( $o12, array( 'status' => 'warten', 'docs' => array(), 'missing' => array() ) );
	$t( 'H11: Erinnerung ohne Ergebnis nennt, was die Bestellung verlangt', false !== strpos( $rem, 'Strafregisterauszug' ) && false === strpos( $rem, 'Waffenerwerbsschein' ), $rem );
	$o13 = wc_create_order(); $o13->add_product( wc_get_product( $sammler ) ); $o13->save();
	$fh  = $form->invoke( null, $o13, array() );
	$t( 'H14: Upload-Seite Sammlerwaffe ohne WES', false === strpos( $fh, 'value="wes"' ) && false !== strpos( $fh, 'value="ausnahme"' ) );
	$pr = AKD_Upload::process( $o13, 'wes', '01.03.2026', array( 'name' => 'w.png', 'tmp_name' => $png, 'error' => 0, 'size' => filesize( $png ) ) );
	$t( 'H14: WES-Upload für Sammlerwaffe abgelehnt', ! $pr[0] );
	$fh = $form->invoke( null, $o12, array() );
	$t( 'H14: Upload-Seite Repetierer nur Ausweis und Strafregister', false === strpos( $fh, 'value="wes"' ) && false === strpos( $fh, 'value="ausnahme"' ) && false !== strpos( $fh, 'value="strafregister"' ) );
	$ct = AKD_Check::comment_text( array( 'checked' => array( 'user' => 'Kevin', 'time' => time() ), 'docs' => array() ) );
	$t( 'H15: bexio-Kommentar nach Handprüfung', 0 === strpos( $ct, 'Kundendokumente von Hand geprüft durch Kevin' ) && false === strpos( $ct, 'automatisch' ) );

	// 1.9.8 (Ivo H17, H18, H19; Julia 22.12.).
	$v = AKD_Upload::validate_doc( 'strafregister', gmdate( 'd.m.Y', strtotime( '-4 months' ) ), array( 'name' => 's.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'H17: Strafregisterauszug älter als 3 Monate abgelehnt', ! $v[0] && false !== strpos( $v[1], '3 Monate' ), $v[1] );
	$v = AKD_Upload::validate_doc( 'strafregister', gmdate( 'd.m.Y', strtotime( '-1 month' ) ), array( 'name' => 's.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'H17: aktueller Auszug angenommen', $v[0] );
	$v = AKD_Upload::validate_doc( 'wes', gmdate( 'd.m.Y', strtotime( '-3 years' ) ), array( 'name' => 's.pdf', 'tmp_name' => $pdf, 'error' => 0, 'size' => filesize( $pdf ) ) );
	$t( 'H17: WES älter als 2 Jahre abgelehnt', ! $v[0] );
	wp_set_current_user( $uid );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-2 months' ) ) . ' Waffenerwerbsschein Gruen.pdf' ) );
	ob_start(); AKD_Account::render(); $md = ob_get_clean();
	$t( 'H18: Meine Dokumente sagt nicht pauschal «vollständig»', false === strpos( $md, 'Deine Unterlagen sind vollständig' ) && false !== strpos( $md, 'reichen für den Kauf von Munition' ) );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $repet );
	$st = AKD_Checkout::state();
	$t( 'H18: Repetierer mit nur WES nicht grün, Auszug offen', ! $st['ok'] && array( 'nachweis' ) === $st['open'] );
	$r = AKD_Checkout::requirements( array( array( $repet ), array( $pistole ) ) );
	$t( 'H19: Repetierer + Pistole: kein Auszug, Notiz 6 Monate', ! isset( $r['groups']['nachweis'] ) && ! isset( $r['groups']['straf'] ) && false !== strpos( AKD_Checkout::covered_note( $r ), '6 Monate' ) );
	$r = AKD_Checkout::requirements( array( array( $repet ), array( $sammler ) ) );
	$t( 'H19: Repetierer + Sammler: Bewilligung und Auszug-Gruppe', array( 'ausnahme' ) === $r['groups']['nachweis'][0] && array( 'strafregister' ) === $r['groups']['straf'][0] && false !== strpos( $r['groups']['straf'][1], 'Entfällt' ) );
	WC()->cart->add_to_cart( $sammler );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-1 month' ) ) . ' Ausnahmebewilligung Gruen.pdf' ) );
	$st = AKD_Checkout::state();
	$t( 'H19: neue Bewilligung: Auszug entfällt', ! $st['open'] && ! $st['ok'], wp_json_encode( $st['open'] ) );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-1 year' ) ) . ' Ausnahmebewilligung Gruen.pdf' ) );
	$st = AKD_Checkout::state();
	$t( 'H19: alte Bewilligung: Auszug offen', array( 'straf' ) === $st['open'], wp_json_encode( $st['open'] ) );
	$html = AKD_Checkout::panel();
	$t( 'H19: Kasten zeigt Feld «Strafregisterauszug»', false !== strpos( $html, '<legend>Strafregisterauszug</legend>' ) );
	wp_set_current_user( 0 );

	// 1.9.9 (Ivo B4, H26).
	$o14 = wc_create_order(); $o14->add_product( wc_get_product( $repet ) ); $o14->add_product( wc_get_product( $sammler ) ); $o14->save();
	$fh  = $form->invoke( null, $o14, array() );
	$t( 'B4: Upload-Seite Repetierer + Sammler bietet Strafregisterauszug und Bewilligung', false !== strpos( $fh, 'value="strafregister"' ) && false !== strpos( $fh, 'value="ausnahme"' ) && false === strpos( $fh, 'value="wes"' ) );
	$t( 'B4: Strafregisterauszug dort erlaubt', in_array( 'strafregister', AKD_Upload::allowed_types( $o14 ), true ) );
	wp_set_current_user( $uid );
	update_user_meta( $uid, '_akd_uploads', array( '31.05.2031 Ausweis Gruen.pdf', gmdate( 'd.m.Y', strtotime( '-1 month' ) ) . ' Ausnahmebewilligung Gruen.pdf' ) );
	WC()->cart->empty_cart(); WC()->cart->add_to_cart( $repet ); WC()->cart->add_to_cart( $sammler );
	$ajax( 'ajax_choice', array( 'choice' => 'upload' ) );
	$html = AKD_Checkout::panel();
	$t( 'H26: Kasten sagt «nicht nötig» statt «liegt vor»', false !== strpos( $html, 'nicht nötig, deine Ausnahmebewilligung' ), wp_strip_all_tags( $html ) );
	wp_set_current_user( 0 );

	// Aufräumen.
	$old = AKD_Checkout::tmp_dir() . '/akd-alt'; file_put_contents( $old, 'x' ); touch( $old, time() - 7 * HOUR_IN_SECONDS );
	$new = AKD_Checkout::tmp_dir() . '/akd-neu'; file_put_contents( $new, 'x' );
	AKD_Checkout::cleanup();
	$t( 'Aufräumen: alt weg, neu bleibt', ! is_file( $old ) && is_file( $new ) );
	@unlink( $new );
	$t( 'Aufräum-Cron geplant', (bool) wp_next_scheduled( AKD_Checkout::CLEANUP_HOOK ) );

	// Ausgeschaltet: kein Kasten.
	update_option( 'akd_checkout_upload', 'no' );
	echo $fail ? "\n$fail FEHLER\n" : "\nAlle Tests ok\n";
	if ( $fail ) {
		exit( 1 ); // 1.9.6 (Ivo H1): Fehler auch im Exit-Code.
	}
}
akd_co_test();
