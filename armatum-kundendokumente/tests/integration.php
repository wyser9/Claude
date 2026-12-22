<?php
/**
 * Integrationstest mit simuliertem bexio (nur in einer Test-Installation!):
 *   wp eval-file wp-content/plugins/armatum-kundendokumente/tests/integration.php
 */
function akd_test() {
	$fail = 0;
	$t = function ( $l, $c, $x = '' ) use ( &$fail ) { if ( ! $c ) { $fail++; echo "FAIL $l $x\n"; } else { echo "ok   $l\n"; } };
	$r = function ( $code, $data ) { return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null ); };
	$today = gmdate( 'd.m.Y' );
	$files = array();
	// 150 Fremddateien (zweite Seite testen), dazu Kontakt 77 und 88.
	for ( $i = 1; $i <= 150; $i++ ) { $files[] = array( 'id' => $i, 'name' => 'Rechnung ' . $i, 'extension' => 'pdf', 'created_at' => '2026-01-01T10:00:00+00:00' ); }
	$files[] = array( 'id' => 201, 'name' => 'Ausweis bis 31.05.2031', 'extension' => 'pdf', 'created_at' => '2025-02-01T10:00:00+00:00' );
	$files[] = array( 'id' => 202, 'name' => 'WES ' . gmdate( 'd.m.Y', strtotime( '-1 year' ) ) . '.pdf', 'extension' => 'pdf', 'created_at' => '2025-02-01T10:00:00+00:00' );
	$files[] = array( 'id' => 203, 'name' => 'Scan_0001', 'extension' => 'jpg', 'created_at' => '2025-02-01T10:00:00+00:00' );
	$files[] = array( 'id' => 301, 'name' => 'Strafregisterauszug', 'extension' => 'pdf', 'created_at' => gmdate( 'c', strtotime( '-5 months' ) ) );
	$GLOBALS['akd_files'] = $files;
	$GLOBALS['akd_calls'] = array(); $GLOBALS['akd_comments'] = array(); $GLOBALS['akd_search'] = array();
	add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $r ) {
		if ( false === strpos( $url, 'api.bexio.com' ) ) return $pre;
		$GLOBALS['akd_calls'][] = $args['method'] . ' ' . $url;
		if ( 'POST' === $args['method'] && preg_match( '#kb_order/(\d+)/comment#', $url ) ) { $GLOBALS['akd_comments'][] = array( $url, json_decode( $args['body'], true ) ); return $r( 201, array( 'id' => 1 ) ); }
		if ( 'POST' === $args['method'] && false !== strpos( $url, 'contact/search' ) && false !== strpos( $args['body'], '"nr"' ) ) return $r( 200, false !== strpos( $args['body'], '000648' ) ? array( array( 'id' => 648, 'nr' => '000648' ) ) : array() );
		if ( 'POST' === $args['method'] && false !== strpos( $url, 'contact/search' ) ) {
			$GLOBALS['akd_search'][] = json_decode( $args['body'], true );
			$c = json_decode( $args['body'], true );
			$f = wp_list_pluck( $c, 'value', 'field' );
			if ( ( $f['name_1'] ?? '' ) === 'Muster' && ( ! isset( $f['name_2'] ) || 'Hans' === $f['name_2'] ) ) return $r( 200, array( array( 'id' => 77, 'name_1' => 'Muster', 'name_2' => 'Hans', 'postcode' => '4629', 'city' => 'Fulenbach' ) ) );
			return $r( 200, array() );
		}
		if ( preg_match( '#2\.0/contact/(\d+)$#', wp_parse_url( $url, PHP_URL_PATH ), $cm ) ) {
			if ( 'POST' === $args['method'] ) { $GLOBALS['akd_contact_posts'][] = array( (int) $cm[1], json_decode( $args['body'], true ) ); return $r( 200, array( 'id' => (int) $cm[1] ) ); }
			$bd = array( 55 => null, 30 => '1980-01-01' );
			return $r( 200, array( 'id' => (int) $cm[1], 'contact_type_id' => 2, 'name_1' => 'Hilfiker', 'name_2' => 'Roy', 'user_id' => 1, 'owner_id' => 1, 'birthday' => $bd[ (int) $cm[1] ] ?? null ) );
		}
		if ( false !== strpos( $url, '3.0/users/me' ) ) return $r( 200, array( 'id' => 1, 'firstname' => 'Pascal', 'lastname' => 'W' ) );
		if ( 'GET' !== $args['method'] ) return $r( 405, array() );
		if ( preg_match( '#3\.0/files/(\d+)/usage#', $url, $m ) ) {
			$id = (int) $m[1];
			if ( $id >= 201 && $id <= 203 ) return $r( 200, array( 'id' => 77, 'ref_class' => 'Contact', 'title' => 'Hans Muster' ) );
			if ( 301 === $id ) return $r( 200, array( array( 'id' => 88, 'ref_class' => 'Contact', 'title' => 'Eva' ) ) );
			return $r( 200, array( 'id' => 5000 + $id, 'ref_class' => 'KbInvoice', 'title' => 'RE' ) );
		}
		if ( false !== strpos( $url, '3.0/files' ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			if ( 'all' !== ( $q['archived_state'] ?? '' ) ) return $r( 200, array() );
			return $r( 200, array_slice( $GLOBALS['akd_files'], (int) $q['offset'], (int) $q['limit'] ) );
		}
		return $r( 404, array() );
	}, 10, 3 );
	$mails = array();
	add_filter( 'pre_wp_mail', function ( $null, $atts ) use ( &$mails ) { $mails[] = $atts; return true; }, 10, 2 );

	update_option( 'bws_settings', array( 'api_token' => 'TEST' ) );
	delete_option( AKD_Index::OPTION ); delete_option( AKD_Index::OPTION_RUN ); delete_option( AKD_Index::OPTION_RAW ); delete_transient( 'akd_index_lock' );

	// Produkte: Pistole mit Erwerbsbedingung, Holster ohne.
	if ( ! taxonomy_exists( 'pa_erwerbsbedingungen' ) ) register_taxonomy( 'pa_erwerbsbedingungen', 'product' );
	$term = wp_insert_term( 'Ausweiskopie', 'pa_erwerbsbedingungen' );
	$gun  = new WC_Product_Simple(); $gun->set_props( array( 'name' => 'Pistole', 'regular_price' => '900' ) ); $gun->save();
	wp_set_object_terms( $gun->get_id(), array( (int) $term['term_id'] ), 'pa_erwerbsbedingungen' );
	$hol  = new WC_Product_Simple(); $hol->set_props( array( 'name' => 'Holster', 'regular_price' => '50' ) ); $hol->save();

	$mk = function ( $products, $contact ) {
		$o = wc_create_order();
		foreach ( $products as $p ) $o->add_product( wc_get_product( $p ), 1 );
		$o->set_billing_first_name( 'Hans' ); $o->set_billing_email( 'hans@example.com' );
		if ( $contact ) { $o->update_meta_data( '_bws_contact_id', $contact ); $o->update_meta_data( '_bws_order_id', 900 + $contact ); $o->update_meta_data( '_bws_order_nr', 'AU2026' . $contact ); }
		$o->calculate_totals(); $o->save();
		return wc_get_order( $o->get_id() );
	};

	// Ohne Erwerbsbedingung: keine Prüfung.
	$o0 = $mk( array( $hol->get_id() ), 77 );
	$t( 'Holster: keine Prüfung', null === AKD_Check::run( $o0 ) && ! $GLOBALS['akd_calls'] );

	// Kunde 77: alles vorhanden.
	$o1  = $mk( array( $gun->get_id(), $hol->get_id() ), 77 );
	$res = AKD_Check::run( $o1 );
	$run = get_option( AKD_Index::OPTION_RUN );
	$t( 'Dateiliste in 2 Seiten gelesen', 154 === $run['files'] && 2 === count( preg_grep( '#3\.0/files\?#', $GLOBALS['akd_calls'] ) ), print_r( $run, true ) );
	$t( 'beim ersten Lauf max. 40 Zuordnungen', 40 === $run['usage'] && 114 === $run['open'] );
	$t( 'neueste Dateien zuerst -> Kontaktdateien schon drin', 3 === $res['files'], print_r( $res, true ) );
	$t( 'Kunde 77 vollständig', 'ok' === $res['status'] );
	$t( 'unbekannte Datei gemeldet', array( 'Scan_0001.jpg' ) === $res['unknown'] );
	$t( 'betroffener Artikel', array( 'Pistole' ) === $res['items'] );
	$o1 = wc_get_order( $o1->get_id() );
	$notes = wc_get_order_notes( array( 'order_id' => $o1->get_id() ) );
	$t( 'Notiz vollständig', $notes && 0 === strpos( $notes[1]->content, 'Kundendokumente vollständig' ) && ! $notes[1]->customer_note );
	$t( 'sonst nur gelesen', ! preg_grep( '#^(PUT|DELETE)#', $GLOBALS['akd_calls'] ) && 1 === count( preg_grep( '#^POST.*comment#', $GLOBALS['akd_calls'] ) ) );
	$c = $GLOBALS['akd_comments'][0] ?? null;
	$t( 'Kommentar im bexio-Auftrag 977', $c && false !== strpos( $c[0], 'kb_order/977/comment' ) && false === $c[1]['is_public'] && false !== strpos( $c[1]['text'], 'Kundendokumente vorhanden' ) && false !== strpos( $c[1]['text'], 'gültig bis 31.05.2031' ) && false !== strpos( $c[1]['text'], 'Waffenerwerbsschein vom' ), print_r( $c, true ) );
	$t( 'Notiz zum Kommentar', false !== strpos( wc_get_order_notes( array( 'order_id' => $o1->get_id() ) )[0]->content, 'AU202677' ) );
	$sample = get_option( AKD_Index::OPTION_RAW );
	$t( 'Beispielantwort ohne Namen', is_array( $sample ) && false === strpos( wp_json_encode( $sample ), 'Muster' ) && false === strpos( wp_json_encode( $sample ), 'RE' ) );

	// Erneut prüfen: keine doppelte Notiz.
	$notes = wc_get_order_notes( array( 'order_id' => $o1->get_id() ) );
	AKD_Check::run( wc_get_order( $o1->get_id() ) );
	$t( 'Kommentar nur einmal', 1 === count( $GLOBALS['akd_comments'] ) );
	$t( 'gleicher Status -> keine neue Notiz', count( wc_get_order_notes( array( 'order_id' => $o1->get_id() ) ) ) === count( $notes ) );

	// Verzeichnis vervollständigen.
	$full = AKD_Index::refresh();
	$t( 'Rest nachgeholt', 114 === $full['usage'] && 0 === $full['open'] && AKD_Index::complete() );
	$t( 'Rechnungen keinem Kontakt zugeordnet', ! AKD_Index::files_for( 5001 ) && 1 === count( AKD_Index::files_for( 88 ) ) );
	$n = count( $GLOBALS['akd_calls'] );
	AKD_Index::refresh();
	$t( 'zweiter Lauf: keine Zuordnungen mehr abfragen', 2 === count( $GLOBALS['akd_calls'] ) - $n );

	// Kunde 88: Strafregister 5 Monate (Upload), kein Ausweis -> fehlt.
	$o2  = $mk( array( $gun->get_id() ), 88 );
	$res = AKD_Check::run( $o2 );
	$t( 'fehlt: kein bexio-Kommentar', 1 === count( $GLOBALS['akd_comments'] ) );
	$t( 'Kunde 88 fehlt', 'fehlt' === $res['status'] && 2 === count( $res['missing'] ), print_r( $res, true ) );
	$t( 'Strafregister zu alt (Upload-Datum)', 'fehlt' === $res['docs']['strafregister']['status'] && false !== strpos( $res['docs']['strafregister']['note'], 'Upload-Datum' ) );
	$t( 'kein Hinweis mehr auf Aufbau', empty( $res['note'] ) );

	// Erinnerung.
	$text = AKD_Check::reminder_text( $o2, $res );
	$t( 'Mailtext mit Du und beiden Punkten', false !== strpos( $text, 'Hallo Hans' ) && false !== strpos( $text, 'Ausweises' ) && false !== strpos( $text, 'Strafregisterauszug (nicht älter als 3 Monate)' ) && false !== strpos( $text, 'deine Bestellung' ) );
	$t( 'kein ß', false === strpos( $text, 'ß' ) );
	$ok = AKD_Check::send_reminder( $o2, $text );
	$t( 'Mail an Kunden gesendet', $ok && 1 === count( $mails ) && 'hans@example.com' === $mails[0]['to'] && false !== strpos( $mails[0]['subject'], $o2->get_order_number() ) );
	$o2 = wc_get_order( $o2->get_id() );
	$t( 'Versand vermerkt', $o2->get_meta( AKD_Check::META_REMINDED ) > 0 );

	// Userscript: Kontakt 99 ohne API-Dateien.
	$o5  = $mk( array( $gun->get_id() ), 99 );
	$o5->set_status( 'processing' ); $o5->save();
	$res = AKD_Check::run( wc_get_order( $o5->get_id() ) );
	$t( 'nie übertragen -> prüfen mit Hinweis', 'pruefen' === $res['status'] && false !== strpos( $res['note'], 'noch nie aus bexio' ), print_r( $res, true ) );
	$h = AKD_Bexio::handle( array( 'key' => 'falsch', 'contact' => 99, 'files' => array() ) );
	$t( 'falscher Schlüssel 403', 403 === $h[0] );
	$GLOBALS['akd_comments'] = array();
	$h = AKD_Bexio::handle( array( 'key' => AKD_Bexio::key(), 'contact' => '99', 'nr' => '000099', 'files' => array( '04.06.2026 Sammler Roy.pdf', '12.12.2025 Waffenerwerbsschein.jpg', 'Identitätskarte bis 31.12.2030.pdf', '<b>x</b>.pdf' ) ) );
	$t( 'Userscript-Daten angenommen', 200 === $h[0] && 'ok' === $h[1]['status'] && 4 === $h[1]['files'] && false !== strpos( $h[1]['msg'], '1 offene Bestellung' ), print_r( $h, true ) );
	$t( 'Dateinamen bereinigt', ! in_array( '<b>x</b>.pdf', AKD_Index::contact_files( 99 )['f'], true ) );
	$o5 = wc_get_order( $o5->get_id() );
	$t( 'offene Bestellung neu geprüft: vollständig', 'ok' === $o5->get_meta( AKD_Check::META_RESULT )['status'] );
	$t( 'bexio-Kommentar mit Sammler-Datum', 1 === count( $GLOBALS['akd_comments'] ) && false !== strpos( $GLOBALS['akd_comments'][0][1]['text'], 'vom 04.06.2026' ) );
	$h = AKD_Bexio::handle( array( 'key' => AKD_Bexio::key(), 'contact' => 99, 'files' => array() ) );
	$t( 'leere Liste -> fehlt', 'fehlt' === $h[1]['status'] );
	$h = AKD_Bexio::handle( array( 'key' => AKD_Bexio::key(), 'nr' => '000123', 'files' => array() ) );
	$t( 'Kontakt über Nummer (nicht gefunden) -> 400', 400 === $h[0] );
	$h = AKD_Bexio::handle( array( 'key' => AKD_Bexio::key(), 'contact' => 7, 'nr' => '000648', 'files' => array( 'ab.pdf', '.pdf' ) ) );
	$t( 'Kontaktnummer aus Titel hat Vorrang vor Zahl in Adresse', 648 === $h[1]['contact'] && array( 'ab.pdf' ) === AKD_Index::contact_files( 648 )['f'] && ! AKD_Index::contact_files( 7 ) && false !== strpos( $h[1]['msg'], 'Kontakt 648' ), print_r( $h, true ) );
	$t( 'Übertragung protokolliert', 648 === get_option( 'akd_bexio_log' )[0]['c'] && 7 === get_option( 'akd_bexio_log' )[0]['u'] );

	// Cron zur Minute 20 (Viktor 14.12.).
	wp_clear_scheduled_hook( AKD_Index::HOOK ); wp_schedule_event( time() + 3000, 'hourly', AKD_Index::HOOK );
	if ( 20 !== (int) gmdate( 'i', wp_next_scheduled( AKD_Index::HOOK ) ) ) { AKD_Index::init(); }
	$t( 'Index-Lauf auf Minute 20 verschoben', 20 === (int) gmdate( 'i', wp_next_scheduled( AKD_Index::HOOK ) ) && wp_next_scheduled( AKD_Index::HOOK ) > time() );
	$t( 'next_slot', 1765699200 + 1200 === AKD_Index::next_slot( 1765699200 + 60 ) && 1765699200 + 3600 + 1200 === AKD_Index::next_slot( 1765699200 + 1150 ) );

	// Status «Beim Lieferanten bestellt» (Pascal 13.12.): gilt als offen.
	$t( 'lief-bestellt ist offener Status', in_array( 'wc-lief-bestellt', AKD_Check::open_statuses(), true ) && in_array( 'wc-on-hold', AKD_Check::open_statuses(), true ) );
	register_post_status( 'wc-lief-bestellt', array( 'label' => 'Beim Lieferanten bestellt', 'public' => false, 'internal' => false ) );
	add_filter( 'wc_order_statuses', function ( $st ) { $st['wc-lief-bestellt'] = 'Beim Lieferanten bestellt'; return $st; } );
	$ol = $mk( array( $gun->get_id() ), 4711 );
	$ol->set_status( 'lief-bestellt' ); $ol->save();
	$h = AKD_Bexio::handle( array( 'key' => AKD_Bexio::key(), 'contact' => 4711, 'files' => array( 'Pass bis 31.12.2031.pdf', '01.12.2026 Waffenerwerbsschein.pdf' ) ) );
	$t( 'Bestellung beim Lieferanten wird nach Übertragung neu geprüft', 'ok' === ( wc_get_order( $ol->get_id() )->get_meta( AKD_Check::META_RESULT )['status'] ?? '' ) && false !== strpos( $h[1]['msg'], '1 offene Bestellung' ), print_r( array( wc_get_order( $ol->get_id() )->get_status(), $h ), true ) );
	add_filter( 'akd_open_order_statuses', function ( $s ) { return array_diff( $s, array( 'lief-bestellt' ) ); } );
	$t( 'Filter akd_open_order_statuses wirkt', ! in_array( 'wc-lief-bestellt', AKD_Check::open_statuses(), true ) );
	remove_all_filters( 'akd_open_order_statuses' );

	// Upload durch Kunden (Kontakt 55, nichts vorhanden).
	if ( ! defined( 'AKD_TESTING' ) ) define( 'AKD_TESTING', true );
	$o6 = $mk( array( $gun->get_id() ), 55 );
	$o6->set_billing_last_name( 'Hilfiker' ); $o6->set_billing_first_name( 'Roy' ); $o6->save();
	$url = AKD_Upload::url( $o6 );
	$t( 'Upload-Link mit Token', false !== strpos( $url, 'akd_upload=' . $o6->get_id() ) && false !== strpos( $url, '&t=' ) );
	$tmp = wp_tempnam( 'x.jpg' ); file_put_contents( $tmp, base64_decode( '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=' ) );
	$f   = array( 'name' => 'IMG_1234.jpg', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize( $tmp ) );
	$mails = array();
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'wes', '01.01.2020', $f );
	$t( 'WES zu alt wird abgelehnt (1.9.8, Ivo H17)', ! $res[0] && false !== strpos( $res[1], '2 Jahre' ), $res[1] );
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'ausweis', '01.01.2020', $f, '07.07.1990' );
	$t( 'abgelaufener Ausweis abgelehnt', ! $res[0] && false !== strpos( $res[1], 'abgelaufen' ) );
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'ausweis', '', $f );
	$t( 'Datum fehlt abgelehnt', ! $res[0] );
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'auslaender', '30.06.2030', $f );
	$t( 'Ausweis ohne Geburtsdatum abgelehnt', ! $res[0] && false !== strpos( $res[1], 'Geburtsdatum' ) );
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'auslaender', '30.06.2030', $f, '31.12.2099' );
	$t( 'Geburtsdatum in der Zukunft abgelehnt', ! $res[0] );
	$GLOBALS['akd_contact_posts'] = array();
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'auslaender', '30.06.2030', $f, '07.07.1990' );
	$t( 'Ausländerausweis angenommen', $res[0], print_r( $res, true ) );
	$res = AKD_Upload::process( wc_get_order( $o6->get_id() ), 'ausnahme', gmdate( 'd.m.Y', strtotime( '-2 months' ) ), $f );
	$t( 'Ausnahmebewilligung angenommen', $res[0] );
	$cp = $GLOBALS['akd_contact_posts'];
	$t( 'Geburtsdatum in bexio-Kontakt 55 eingetragen', 1 === count( $cp ) && 55 === $cp[0][0] && '1990-07-07' === $cp[0][1]['birthday'] && 'Hilfiker' === $cp[0][1]['name_1'] && 2 === $cp[0][1]['contact_type_id'], print_r( $cp, true ) );
	$t( 'Notiz Geburtsdatum', (bool) array_filter( wc_get_order_notes( array( 'order_id' => $o6->get_id() ) ), function ( $n ) { return false !== strpos( $n->content, 'Geburtsdatum 07.07.1990 im bexio-Kontakt eingetragen' ); } ) );
	AKD_Check::run( wc_get_order( $o6->get_id() ) );
	$t( 'nicht doppelt eingetragen', 1 === count( $GLOBALS['akd_contact_posts'] ) );
	$t( 'bexio-Abweichung wird nicht überschrieben', 'different' === AKD_Upload::bexio_birthday( 30, '1990-07-07' ) && 1 === count( $GLOBALS['akd_contact_posts'] ) );
	$m = $mails[0] ?? array();
	$t( 'Mail an bexio ohne Geburtsdatum und E-Mail (1.9.1)', ! empty( $m['message'] ) && false === strpos( $m['message'], 'Geburtsdatum' ) && false === strpos( $m['message'] ?? '', '@' ) );
	$t( 'an bexio-Posteingang mit Anhang', 'upload.Armatum@bexiofiles.com' === ( $m['to'] ?? '' ) && 1 === count( $m['attachments'] ) && '30.06.2030 Ausländerausweis Roy Hilfiker.jpg' === basename( $m['attachments'][0] ) && false !== strpos( $m['subject'], 'Roy Hilfiker' ), print_r( $m, true ) );
	$t( 'Datei danach gelöscht', ! file_exists( $m['attachments'][0] ) );
	$o6 = wc_get_order( $o6->get_id() );
	$r6 = $o6->get_meta( AKD_Check::META_RESULT );
	$t( 'Prüfung nach Upload vollständig', 'ok' === $r6['status'], print_r( $r6, true ) );
	$t( 'Upload beim Kontakt gemerkt', 2 === count( AKD_Upload::names_for_contact( 55 ) ) );
	AKD_Index::set_contact_files( 55, array() );
	$t( 'Userscript-Liste löscht Uploads nicht', 'ok' === AKD_Check::run( wc_get_order( $o6->get_id() ) )['status'] );
	$bad = wp_tempnam( 'x.php' ); file_put_contents( $bad, '<?php echo 1;' );
	$res = AKD_Upload::process( $o6, 'wes', '01.01.2026', array( 'name' => 'x.php', 'tmp_name' => $bad, 'error' => 0, 'size' => 10 ) );
	$t( 'PHP-Datei abgelehnt', ! $res[0] );
	$form = ( new ReflectionMethod( 'AKD_Upload', 'form' ) );
	$form->setAccessible( true );
	$html = $form->invoke( null, $o6, array() );
	$t( 'Formular zeigt vollständig', false !== strpos( $html, 'alle nötigen Unterlagen' ) && false !== strpos( $html, 'Ausländerausweis' ) );
	$txt = AKD_Check::reminder_text( $o6, array( 'missing' => array( 'x' ) ) );
	$t( 'Erinnerung enthält Upload-Link', false !== strpos( $txt, 'akd_upload=' . $o6->get_id() ) );

	// Munition (Pascal 30.11.): eigene Standard-Mail.
	$tm   = wp_insert_term( 'WES, Jagdschein, Strafregisterauszug oder Polizeiausweis (eines davon, ab 18)', 'pa_erwerbsbedingungen' );
	$ammo = new WC_Product_Simple(); $ammo->set_props( array( 'name' => 'Munition 9 mm', 'regular_price' => '30' ) ); $ammo->save();
	wp_set_object_terms( $ammo->get_id(), array( (int) $tm['term_id'] ), 'pa_erwerbsbedingungen' );
	$oa = $mk( array( $ammo->get_id(), $hol->get_id() ), 0 );
	$t( 'Munitionsbestellung erkannt', AKD_Check::is_ammo( $oa ) );
	$t( 'Waffe + Munition keine Munitionsbestellung', ! AKD_Check::is_ammo( $mk( array( $ammo->get_id(), $gun->get_id() ), 0 ) ) && ! AKD_Check::is_ammo( $o2 ) );
	$ta = AKD_Check::reminder_text( $oa, array( 'status' => 'fehlt', 'docs' => array(), 'missing' => array( 'a', 'b' ) ) );
	$t( 'Munitions-Mail: alle Nachweise und Link', false !== strpos( $ta, 'Munition dürfen wir' ) && false !== strpos( $ta, 'Jagdschein' ) && false !== strpos( $ta, 'Polizei' ) && false !== strpos( $ta, 'strafregister.admin.ch' ) && false !== strpos( $ta, 'akd_upload=' . $oa->get_id() ) && false === strpos( $ta, 'ß' ), $ta );
	$ta2 = AKD_Check::reminder_text( $oa, array( 'status' => 'fehlt', 'docs' => array( 'ausweis' => array( 'status' => 'ok' ) ), 'missing' => array( 'b' ) ) );
	$t( 'Munitions-Mail: Ausweis vorhanden -> nur Nachweis', false === strpos( $ta2, 'Ausweises' ) && false !== strpos( $ta2, 'eines der folgenden' ) );
	$ta3 = AKD_Check::reminder_text( $oa, array( 'status' => 'fehlt', 'docs' => array( 'jagdschein' => array( 'status' => 'pruefen' ) ), 'missing' => array( 'a' ) ) );
	$t( 'Munitions-Mail: Jagdschein vorhanden -> nur Ausweis', false !== strpos( $ta3, 'Ausweises' ) && false === strpos( $ta3, 'eines der folgenden' ) );
	$mails = array();
	AKD_Check::send_reminder( $oa, $ta );
	$t( 'Munitions-Betreff', isset( $mails[0] ) && false !== strpos( $mails[0]['subject'], 'Munitionskauf' ) && false === strpos( $mails[0]['subject'], 'Waffen' ) );
	$ta4 = AKD_Check::reminder_text( $oa, array( 'status' => 'fehlt', 'docs' => array( 'ausweis' => array( 'status' => 'ok' ) ), 'missing' => array( 'b' ) ) );
	$t( 'Munitions-Mail nennt Dienstausweis und Feuerwaffenpass', false !== strpos( $ta4, 'Dienstausweis' ) && false !== strpos( $ta4, 'Feuerwaffenpass' ) );
	$t( 'Upload-Arten Dienstausweis und Feuerwaffenpass', isset( AKD_Upload::types()['dienst'], AKD_Upload::types()['efp'] ) );

	// Kundenkonto «Meine Dokumente» (Pascal 29.11.).
	$uid2 = wp_create_user( 'roy', 'pw', 'roy@example.com' );
	update_user_meta( $uid2, 'billing_first_name', 'Roy' ); update_user_meta( $uid2, 'billing_last_name', 'Hilfiker' );
	$t( 'Menüpunkt Meine Dokumente vor Abmelden', array( 'dashboard', 'meine-dokumente', 'customer-logout' ) === array_keys( AKD_Account::menu( array( 'dashboard' => 'D', 'customer-logout' => 'L' ) ) ) );
	$st = AKD_Account::status( $uid2 );
	$t( 'neues Konto: fehlt', 'fehlt' === $st['status'] );
	$o7 = $mk( array( $gun->get_id() ), 0 ); $o7->set_customer_id( $uid2 ); $o7->set_status( 'processing' ); $o7->save();
	$t( 'Danke-Seite/Mail-Link zeigt aufs Konto', AKD_Account::url() === AKD_Account::order_link( wc_get_order( $o7->get_id() ) ) );
	$mails = array();
	$res = AKD_Upload::process_user( $uid2, 'ausweis', '31.05.2031', $f, '07.07.' . ( (int) gmdate( 'Y' ) - 17 ) );
	$t( 'Konto-Upload Ausweis', $res[0] && '31.05.2031 Ausweis Roy Hilfiker.jpg' === basename( $mails[0]['attachments'][0] ) && false !== strpos( $mails[0]['subject'], 'Kundenkonto ' . $uid2 ), print_r( array( $res, $mails ), true ) );
	$res = AKD_Upload::process_user( $uid2, 'wes', gmdate( 'd.m.Y', strtotime( '-3 months' ) ), $f );
	$st  = AKD_Account::status( $uid2 );
	$r7 = wc_get_order( $o7->get_id() )->get_meta( AKD_Check::META_RESULT );
	$t( 'unter 18: Bestellung fehlt mit Hinweis', is_array( $r7 ) && 'fehlt' === $r7['status'] && 17 === $r7['age'] && in_array( 'Erwerb erst ab 18 Jahren möglich', $r7['missing'], true ), print_r( $r7, true ) );
	update_user_meta( $uid2, AKD_Check::META_BIRTH, '1990-07-07' );
	AKD_Check::run( wc_get_order( $o7->get_id() ) );
	$r7 = wc_get_order( $o7->get_id() )->get_meta( AKD_Check::META_RESULT );
	$t( 'Konto vollständig', $res[0] && 'ok' === $st['status'] && 2 === count( $st['names'] ) );
	$t( 'offene Bestellung ohne bexio-Kontakt sofort vollständig', is_array( $r7 ) && 'ok' === $r7['status'], print_r( $r7, true ) );
	$t( 'kein Link mehr, wenn vollständig', '' === AKD_Account::order_link( wc_get_order( $o7->get_id() ) ) );
	$o8 = $mk( array( $gun->get_id() ), 0 );
	$t( 'Gastbestellung: Token-Link', false !== strpos( AKD_Account::order_link( wc_get_order( $o8->get_id() ) ), 'akd_upload=' ) );
	$t( 'Holster: kein Link', '' === AKD_Account::order_link( $o0 ) );
	$em = new stdClass(); $em->id = 'customer_processing_order';
	ob_start(); AKD_Account::email( wc_get_order( $o8->get_id() ), false, true, $em ); $out = ob_get_clean();
	$t( 'Bestell-Mail enthält Upload-Link', false !== strpos( $out, 'akd_upload=' ) );
	ob_start(); AKD_Account::email( wc_get_order( $o8->get_id() ), true, true, $em ); $out = ob_get_clean();
	$t( 'Admin-Mail ohne Link', '' === $out );
	wp_set_current_user( $uid2 );
	ob_start(); AKD_Account::render(); $html = ob_get_clean();
	$t( 'Kontoseite zeigt Status und Formular', false !== strpos( $html, 'gültig bis 31.05.2031' ) && false !== strpos( $html, 'reichen für den Kauf von Munition' ) && false !== strpos( $html, 'name="akd_file[]"' ) && false === strpos( $html, 'bexio' ) );
	wp_set_current_user( 1 );

	// Ohne Kontakt -> warten, keine Notiz.
	$o3 = $mk( array( $gun->get_id() ), 0 );
	$before = count( wc_get_order_notes( array( 'order_id' => $o3->get_id() ) ) );
	$res = AKD_Check::run( $o3 );
	$t( 'ohne Kontakt: warten ohne Notiz', 'warten' === $res['status'] && count( wc_get_order_notes( array( 'order_id' => $o3->get_id() ) ) ) === $before );

	// Kontakt über Kundenkonto.
	$uid = wp_create_user( 'eva', 'pw', 'eva@example.com' );
	update_user_meta( $uid, '_bws_contact_id', 88 );
	$o4 = $mk( array( $gun->get_id() ), 0 ); $o4->set_customer_id( $uid ); $o4->save();
	$t( 'Ausländerausweis im Mailtext', false !== strpos( $text, 'Ausländerausweis' ) );
	$t( 'Kontakt aus Kundenkonto', 88 === AKD_Check::contact_id( wc_get_order( $o4->get_id() ) ) );

	// Hook nach bexio-Übertragung plant Prüfung ein.
	do_action( 'bws_order_synced', $o3, 123, array() );
	$t( 'Prüfung nach bexio-Übertragung eingeplant', (bool) wp_next_scheduled( AKD_Check::HOOK, array( $o3->get_id() ) ) );

	// Kasten in der Bestellung.
	wp_set_current_user( 1 );
	ob_start(); AKD_Admin::render_box( $o2 ); $html = ob_get_clean();
	$t( 'Kasten zeigt Status und Senden-Knopf', false !== strpos( $html, '✘ fehlt' ) && false !== strpos( $html, 'Erinnerung senden' ) && false !== strpos( $html, 'form="akd-remind-form"' ) );
	ob_start(); AKD_Admin::render_box( $o1 ); $html = ob_get_clean();
	$t( 'vollständig: kein Senden-Knopf', false !== strpos( $html, 'vollständig' ) && false === strpos( $html, 'Erinnerung senden' ) );
	ob_start(); AKD_Admin::render_box( $o0 ); $html = ob_get_clean();
	$t( 'Holster: keine Prüfung nötig', false !== strpos( $html, 'keine Prüfung nötig' ) );
	$_GET['q'] = 'Hans Muster';
	ob_start(); AKD_Admin::page(); $html = ob_get_clean();
	$t( 'Namenssuche findet Hans Muster mit 3 Dateien', false !== strpos( $html, 'Hans Muster' ) && false !== strpos( $html, '4629 Fulenbach' ) && false !== strpos( $html, '<td>3</td>' ) && false !== strpos( $html, 'contact=77' ) );
	$t( 'Suche Vorname+Nachname', array( 'name_2' => 'Hans', 'name_1' => 'Muster' ) === wp_list_pluck( $GLOBALS['akd_search'][0], 'value', 'field' ) );
	$t( 'ein Wort: Nachname', 1 === count( AKD_Index::search_contacts( 'Muster' ) ) );
	$_GET['q'] = 'Niemand';
	ob_start(); AKD_Admin::page(); $html = ob_get_clean();
	$t( 'nichts gefunden', false !== strpos( $html, 'Kein bexio-Kontakt gefunden' ) );
	unset( $_GET['q'] ); $_GET['fq'] = 'Ausweis'; $_GET['dcontact'] = 77;
	ob_start(); AKD_Admin::page(); $html = ob_get_clean();
	$t( 'Fehlersuche zeigt Datei und Zuordnung', false !== strpos( $html, 'Ausweis bis 31.05.2031.pdf' ) && false !== strpos( $html, 'Contact 77' ) && false !== strpos( $html, 'GET 2.0/contact/77/files' ) );
	unset( $_GET['fq'], $_GET['dcontact'] );
	$_GET['contact'] = 77;
	ob_start(); AKD_Admin::page(); $html = ob_get_clean();
	$t( 'Einstellungsseite listet Kontaktdateien', false !== strpos( $html, 'Ausweis bis 31.05.2031.pdf' ) && false !== strpos( $html, '154 Dateien' ) );

	echo $fail ? "\n$fail FEHLER\n" : "\nAlle Tests ok\n";
	if ( $fail ) {
		exit( 1 ); // 1.9.6 (Ivo H1): Fehler auch im Exit-Code.
	}
}
akd_test();
