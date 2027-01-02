<?php
defined( 'ABSPATH' ) || exit;

/**
 * Überträgt WooCommerce-Bestellungen als Aufträge (kb_order) nach bexio.
 *
 * Auslöser: Statuswechsel auf einen der konfigurierten Status (Standard: "In Bearbeitung" und
 * "Abgeschlossen"). Jede Bestellung wird genau einmal übertragen (Meta "_bws_order_id").
 */
class BWS_Order_Sync {

	/** Waffen-Kopien mit Seriennummer an Lager (vom Lagerimport): Hauptartikel-Nr. => [bexio-ID => Seriennummer]. */
	const OPTION_SERIAL_COPIES = 'bws_serial_copies';
	/** Bereits Bestellungen zugeordnete Kopien: bexio-ID => Bestell-ID. */
	const OPTION_SERIAL_ASSIGNED = 'bws_serial_assigned';

	/** @var array Während build_positions gewählte Kopien: bexio-ID => Seriennummer. */
	private static $serial_picks = array();
	/** @var string[] Positionen, die als freie Position übertragen wurden (kein Lagerabgang in bexio). */
	private static $free_items = array();
	const META_FREE = '_bws_free_items';


	const META_ORDER_ID  = '_bws_order_id';
	const META_ORDER_NR  = '_bws_order_nr';
	const META_ERROR     = '_bws_last_error';
	const META_CONTACT   = '_bws_contact_id';
	const META_TOTAL     = '_bws_synced_total';
	const META_CHANGED   = '_bws_total_changed';

	/** @var string[] Hinweise beim Aufbau der Positionen (z.B. Artikel nicht verknüpfbar). */
	private static $warnings = array();

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 20, 3 );
		add_action( 'bws_sync_order', array( __CLASS__, 'run_job' ), 10, 1 );
		add_action( 'woocommerce_after_order_object_save', array( __CLASS__, 'on_order_saved' ), 20, 1 );
		add_action( 'bws_sync_waiting_orders', array( __CLASS__, 'sync_waiting' ), 10, 0 );
	}

	/**
	 * Einmalig nach dem Update auf 1.16.16: wartende Bestellungen («In Wartestellung», letzte 60 Tage)
	 * ohne bexio-Auftrag nachholen. Läuft im Hintergrund, nicht im Seitenaufruf des Updates.
	 */
	public static function upgrade_on_hold( $installed ) {
		if ( '' === (string) $installed || ! version_compare( (string) $installed, '1.16.16', '<' ) ) {
			return false;
		}
		$st = (array) BWS_Settings::get( 'order_statuses' );
		if ( ! in_array( 'on-hold', $st, true ) ) {
			$st[] = 'on-hold';
			BWS_Settings::save( array( 'order_statuses' => $st ) );
		}
		self::enqueue_waiting();
		return true;
	}

	/**
	 * Plant das Nachholen wartender Bestellungen ein (siehe sync_waiting).
	 */
	public static function enqueue_waiting() {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( ! as_has_scheduled_action( 'bws_sync_waiting_orders', array(), BWS_AS_GROUP ) ) {
				as_schedule_single_action( time() + 5 * MINUTE_IN_SECONDS, 'bws_sync_waiting_orders', array(), BWS_AS_GROUP );
			}
			return;
		}
		self::sync_waiting();
	}

	/**
	 * Wartende Bestellungen der eingestellten Status ohne bexio-Auftrag einplanen.
	 *
	 * @return int Anzahl eingeplanter Bestellungen.
	 */
	public static function sync_waiting() {
		if ( ! BWS_Settings::enabled( 'sync_orders' ) || ! in_array( 'on-hold', (array) BWS_Settings::get( 'order_statuses' ), true ) ) {
			return 0;
		}
		$orders = wc_get_orders(
			array(
				'status'       => array( 'on-hold' ),
				'date_created' => '>' . ( time() - 60 * DAY_IN_SECONDS ),
				'limit'        => 200,
			)
		);
		$n = 0;
		foreach ( $orders as $order ) {
			if ( $order->get_meta( self::META_ORDER_ID ) || self::is_placeholder( $order ) ) {
				continue;
			}
			self::enqueue( $order->get_id() );
			$n++;
		}
		bws_log( 'info', sprintf( 'Update 1.16.16: %d wartende Bestellung(en) «In Wartestellung» für bexio eingeplant.', $n ) );
		return $n;
	}

	/**
	 * Ändert sich das Total einer schon übertragenen Bestellung (z. B. Versand von Hand ergänzt), passt der Sync
	 * Auftrag und Rechnung in bexio nicht an. Darum: Notiz an der Bestellung und Befund in der täglichen Prüfung.
	 * Rückerstattungen zählen nicht (das Total bleibt, sie laufen über «Rückerstattung melden»).
	 *
	 * @param WC_Order $order Bestellung.
	 */
	public static function on_order_saved( $order ) {
		if ( ! $order instanceof WC_Order || ! (int) $order->get_meta( self::META_ORDER_ID ) ) {
			return;
		}
		$synced = $order->get_meta( self::META_TOTAL );
		if ( '' === (string) $synced ) {
			return;
		}
		$total = round( (float) $order->get_total(), 2 );
		if ( abs( $total - (float) $synced ) < 0.01 || (string) $total === (string) $order->get_meta( self::META_CHANGED ) ) {
			return;
		}
		$order->update_meta_data( self::META_CHANGED, (string) $total );
		$order->save_meta_data();
		$order->add_order_note(
			sprintf(
				'bexio: Das Bestelltotal wurde nach der Übertragung geändert (%s → %s). Auftrag %s%s in bexio werden nicht automatisch angepasst – bitte dort prüfen.',
				number_format( (float) $synced, 2, '.', '\'' ),
				number_format( $total, 2, '.', '\'' ),
				$order->get_meta( self::META_ORDER_NR ),
				$order->get_meta( BWS_Invoice::META_NR ) ? ' und Rechnung ' . $order->get_meta( BWS_Invoice::META_NR ) : ''
			)
		);
		bws_log( 'warning', sprintf( 'Bestellung #%s: Total nach Übertragung geändert (%s -> %s).', $order->get_order_number(), $synced, $total ) );
	}

	public static function on_status_changed( $order_id, $old_status, $new_status ) {
		if ( ! BWS_Settings::enabled( 'sync_orders' ) || ! BWS_Settings::get( 'api_token' ) ) {
			return;
		}
		if ( ! in_array( $new_status, (array) BWS_Settings::get( 'order_statuses' ), true ) && BWS_Status_Import::SUPPLIER_STATUS !== $new_status ) {
			return;
		}
		self::enqueue( (int) $order_id );
	}

	/**
	 * Plant die Übertragung im Hintergrund ein.
	 *
	 * @param int $order_id Bestell-ID.
	 */
	public static function enqueue( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_ORDER_ID ) ) {
			return;
		}
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			self::run_job( $order_id );
			return;
		}
		if ( ! as_has_scheduled_action( 'bws_sync_order', array( $order_id ), BWS_AS_GROUP ) ) {
			as_enqueue_async_action( 'bws_sync_order', array( $order_id ), BWS_AS_GROUP );
		}
	}

	/**
	 * Hintergrund-Job.
	 *
	 * @param int $order_id Bestell-ID.
	 * @throws BWS_Exception Damit der Action Scheduler den Job als fehlgeschlagen markiert.
	 */
	public static function run_job( $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order ) {
			return;
		}
		try {
			self::sync( $order );
			BWS_Retry::reset( 'bws_sync_order', array( (int) $order_id ) );
		} catch ( BWS_Exception $e ) {
			$order->update_meta_data( self::META_ERROR, $e->getMessage() );
			$next = BWS_Retry::later( 'bws_sync_order', array( (int) $order_id ), $e );
			if ( $next ) {
				bws_log( 'warning', sprintf( 'Bestellung #%s: %s – neuer Versuch um %s.', $order->get_order_number(), $e->getMessage(), wp_date( 'H:i', $next ) ) );
				$order->add_order_note( sprintf( 'bexio vorübergehend nicht verfügbar (%s). Neuer Versuch automatisch um %s Uhr.', $e->getMessage(), wp_date( 'H:i', $next ) ) );
				$order->save();
				return;
			}
			bws_log( 'error', sprintf( 'Bestellung #%s: %s', $order->get_order_number(), $e->getMessage() ) );
			$order->add_order_note( 'bexio-Übertragung fehlgeschlagen: ' . $e->getMessage() );
			$order->save();
			throw $e;
		}
	}

	/**
	 * Überträgt eine Bestellung nach bexio.
	 *
	 * @param WC_Order $order Bestellung.
	 * @param bool     $force Auch übertragen, wenn bereits ein bexio-Auftrag verknüpft ist.
	 * @return int bexio Auftrags-ID.
	 * @throws BWS_Exception Bei Fehlern.
	 */
	public static function sync( WC_Order $order, $force = false ) {
		$existing = (int) $order->get_meta( self::META_ORDER_ID );
		if ( $existing && ! $force ) {
			return $existing;
		}
		if ( self::is_placeholder( $order ) ) {
			if ( ! $order->get_meta( '_bws_placeholder_skipped' ) ) {
				$order->update_meta_data( '_bws_placeholder_skipped', time() );
				$order->add_order_note( 'Nicht an bexio übertragen: Die Bestellung enthält nur Platzhalterdaten (z.B. TWINT Express vor der Zahlung). Sobald echte Kundendaten vorliegen, wird sie beim nächsten Statuswechsel übertragen.' );
				$order->save();
			}
			return 0;
		}

		// Schutz gegen parallele Übertragung derselben Bestellung.
		$lock = 'bws_order_lock_' . $order->get_id();
		if ( get_transient( $lock ) ) {
			throw new BWS_Exception( 'Übertragung läuft bereits.' );
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

		try {
			// Bereits vorhandenen Auftrag (z.B. früher manuell erfasst) verknüpfen statt neu anlegen.
			$duplicate = $force ? null : self::find_existing_order( $order );
			if ( $duplicate ) {
				return self::link_existing( $order, $duplicate );
			}

			$contact_id = BWS_Contact_Sync::ensure_contact( $order );
			$payload    = self::build_payload( $order, $contact_id );
			$result     = BWS_Client::instance()->post( '2.0/kb_order', $payload );
		} finally {
			delete_transient( $lock );
		}

		if ( empty( $result['id'] ) ) {
			throw new BWS_Exception( 'Unerwartete Antwort von bexio beim Anlegen des Auftrags.' );
		}

		$bexio_id = (int) $result['id'];
		$nr       = isset( $result['document_nr'] ) ? (string) $result['document_nr'] : (string) $bexio_id;

		$order->update_meta_data( self::META_ORDER_ID, $bexio_id );
		$order->update_meta_data( self::META_ORDER_NR, $nr );
		$order->update_meta_data( self::META_CONTACT, $contact_id );
		$order->update_meta_data( self::META_TOTAL, (string) round( (float) $order->get_total(), 2 ) );
		$order->delete_meta_data( self::META_ERROR );

		$note = sprintf( 'An bexio übertragen: Auftrag %s (Kontakt-ID %d).', $nr, $contact_id );
		if ( self::$serial_picks ) {
			$assigned = self::serial_assignments();
			foreach ( array_keys( self::$serial_picks ) as $copy_id ) {
				$assigned[ (int) $copy_id ] = $order->get_id();
			}
			update_option( self::OPTION_SERIAL_ASSIGNED, $assigned, false );
			$order->update_meta_data( '_bws_serials', array_values( self::$serial_picks ) );
			$note .= ' Waffe aus dem Lager zugeordnet: Seriennummer ' . implode( ', ', self::$serial_picks ) . '.';
		}
		if ( self::$free_items ) {
			$order->update_meta_data( self::META_FREE, self::$free_items );
		}
		if ( self::$warnings ) {
			$note .= ' Hinweis: ' . implode( '; ', self::$warnings ) . '.';
		}
		if ( isset( $result['total'] ) && abs( (float) $result['total'] - (float) $order->get_total() ) > 0.05 ) {
			$note .= sprintf( ' Achtung: Total in bexio %s weicht vom Bestelltotal %s ab – bitte Steuereinstellungen prüfen.', $result['total'], $order->get_total() );
			bws_log( 'warning', sprintf( 'Bestellung #%s: Total-Abweichung bexio %s / Woo %s', $order->get_order_number(), $result['total'], $order->get_total() ) );
		}
		$order->add_order_note( $note );
		$order->save();

		bws_log( 'info', sprintf( 'Bestellung #%s -> bexio Auftrag %s (ID %d)', $order->get_order_number(), $nr, $bexio_id ) );

		do_action( 'bws_order_synced', $order, $bexio_id, $result );

		return $bexio_id;
	}

	/**
	 * Platzhalter-Bestellung ohne echte Kundendaten.
	 *
	 * @param WC_Order $order Bestellung.
	 * @return bool
	 */
	public static function is_placeholder( WC_Order $order ) {
		return BWS_Util::is_placeholder_customer( $order->get_billing_first_name(), $order->get_billing_last_name(), $order->get_billing_email(), $order->get_billing_address_1() );
	}

	/**
	 * Sucht in bexio einen Auftrag, dessen Titel die Bestellnummer enthält
	 * (z.B. "12345" oder "12345 Max Muster") oder der von diesem Plugin stammt.
	 *
	 * @param WC_Order $order Bestellung.
	 * @return array|null bexio-Auftrag.
	 * @throws BWS_Exception Wenn die Suche fehlschlägt – dann wird sicherheitshalber nichts angelegt.
	 */
	public static function find_existing_order( WC_Order $order ) {
		$number = (string) $order->get_order_number();
		$client = BWS_Client::instance();

		$hits = $client->post(
			'2.0/kb_order/search',
			array(
				array(
					'field'    => 'title',
					'value'    => $number,
					'criteria' => 'like',
				),
			),
			array( 'limit' => 100 )
		);

		foreach ( is_array( $hits ) ? $hits : array() as $hit ) {
			$reference = isset( $hit['api_reference'] ) ? (string) $hit['api_reference'] : '';
			if ( 'woocommerce-' . $order->get_id() === $reference ) {
				return $hit;
			}
			if ( isset( $hit['title'] ) && BWS_Util::title_matches_order_number( $hit['title'], $number ) ) {
				return $hit;
			}
		}
		return null;
	}

	/**
	 * Verknüpft die Bestellung mit einem bereits vorhandenen bexio-Auftrag.
	 *
	 * @param WC_Order $order Bestellung.
	 * @param array    $hit   bexio-Auftrag.
	 * @return int bexio Auftrags-ID.
	 */
	private static function link_existing( WC_Order $order, array $hit ) {
		$bexio_id = (int) $hit['id'];
		$nr       = isset( $hit['document_nr'] ) ? (string) $hit['document_nr'] : (string) $bexio_id;

		$order->update_meta_data( self::META_ORDER_ID, $bexio_id );
		$order->update_meta_data( self::META_ORDER_NR, $nr );
		$order->delete_meta_data( self::META_ERROR );
		$order->add_order_note( sprintf( 'In bexio existiert bereits Auftrag %s („%s“) – kein neuer Auftrag angelegt, Bestellung verknüpft.', $nr, $hit['title'] ?? '' ) );
		$order->save();

		bws_log( 'info', sprintf( 'Bestellung #%s: bestehender bexio-Auftrag %s (ID %d) verknüpft, nichts angelegt.', $order->get_order_number(), $nr, $bexio_id ) );

		return $bexio_id;
	}

	/**
	 * Ob Positionspreise brutto (inkl. MWST) übertragen werden.
	 *
	 * @return bool
	 */
	public static function is_gross() {
		return 'gross' === BWS_Settings::get( 'price_mode' );
	}

	/**
	 * Baut die Auftragsdaten für POST /2.0/kb_order.
	 *
	 * @param WC_Order $order      Bestellung.
	 * @param int      $contact_id bexio Kontakt-ID.
	 * @return array
	 */
	public static function build_payload( WC_Order $order, $contact_id ) {
		$gross   = self::is_gross();
		$created = $order->get_date_created();

		$payload = array(
			'title'               => BWS_Util::truncate( self::title( $order ), 255 ),
			'contact_id'          => (int) $contact_id,
			'user_id'             => BWS_Lookup::user_id(),
			'api_reference'       => 'woocommerce-' . $order->get_id(),
			'mwst_type'           => 0, // 0 = MWST-pflichtig.
			'mwst_is_net'         => ! $gross, // true = Nettopreise (MWST wird addiert), false = Bruttopreise (inkl. MWST).
			'show_position_taxes' => false,
			'positions'           => self::build_positions( $order ),
		);

		if ( $created ) {
			$payload['is_valid_from'] = $created->date( 'Y-m-d' );
		}

		$currency_id = BWS_Lookup::currency_id( $order->get_currency() );
		if ( $currency_id ) {
			$payload['currency_id'] = $currency_id;
		}
		if ( BWS_Settings::id( 'language_id' ) ) {
			$payload['language_id'] = BWS_Settings::id( 'language_id' );
		}

		$header = array();
		if ( $order->get_payment_method_title() ) {
			$header[] = 'Zahlungsart: ' . $order->get_payment_method_title();
		}
		if ( $order->get_transaction_id() ) {
			$header[] = 'Transaktions-ID: ' . $order->get_transaction_id();
		}
		if ( $order->get_customer_note() ) {
			$header[] = 'Bemerkung des Kunden: ' . $order->get_customer_note();
		}
		if ( $header ) {
			$payload['header'] = nl2br( esc_html( implode( "\n", $header ) ) );
		}

		$delivery = self::delivery_address( $order );
		if ( $delivery ) {
			$payload['delivery_address_type']   = 1; // Abweichende Lieferadresse.
			$payload['delivery_address_manual'] = $delivery; // "delivery_address" ist in bexio nur lesbar.
		} else {
			$payload['delivery_address_type'] = 0;
		}

		/**
		 * Auftragsdaten vor dem Senden an bexio anpassen.
		 *
		 * @param array    $payload Daten für POST /2.0/kb_order.
		 * @param WC_Order $order   Bestellung.
		 */
		return apply_filters( 'bws_order_payload', $payload, $order );
	}

	/**
	 * Auftragstitel: "<Präfix> #<Nr>" bzw. nur "<Nr>", wenn kein Präfix gesetzt ist.
	 *
	 * @param WC_Order $order Bestellung.
	 * @return string
	 */
	public static function title( WC_Order $order ) {
		$prefix = trim( (string) BWS_Settings::get( 'order_title_prefix' ) );
		return '' === $prefix ? (string) $order->get_order_number() : $prefix . ' #' . $order->get_order_number();
	}

	/**
	 * Zuordnungen Kopie => Bestellung, ohne stornierte/erstattete/gelöschte Bestellungen.
	 *
	 * @return array<int,int>
	 */
	public static function serial_assignments() {
		$out = array();
		foreach ( (array) get_option( self::OPTION_SERIAL_ASSIGNED, array() ) as $copy_id => $order_id ) {
			$o = wc_get_order( (int) $order_id );
			if ( $o && ! in_array( $o->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) ) {
				$out[ (int) $copy_id ] = (int) $order_id;
			}
		}
		return $out;
	}

	/**
	 * Wählt für eine Waffe so viele Kopien mit Seriennummer wie bestellt (älteste zuerst), die laut bexio an Lager
	 * und noch keiner anderen Bestellung zugeordnet sind. Der Bestand wird live in bexio geprüft, aber nie verändert.
	 *
	 * @param WC_Product $product Produkt.
	 * @param int        $qty     Menge.
	 * @param WC_Order   $order   Bestellung.
	 * @return array<int,string> bexio-ID => Seriennummer.
	 * @throws BWS_Exception Bei vorübergehenden bexio-Fehlern (dann später neuer Versuch).
	 */
	public static function pick_serials( WC_Product $product, $qty, WC_Order $order ) {
		if ( $qty < 1 || ! BWS_Settings::enabled( 'serial_to_order' ) || ! BWS_Product_Sync::in_category_tree( $product, BWS_Stock_Import::serial_category_ids() ) ) {
			return array();
		}
		$sku    = trim( (string) $product->get_sku() );
		$copies = (array) ( get_option( self::OPTION_SERIAL_COPIES, array() )[ $sku ] ?? array() );
		if ( '' === $sku || ! $copies ) {
			return array();
		}
		$assigned = self::serial_assignments();
		$field    = 'stock_available_nr' === BWS_Settings::get( 'stock_field' ) ? 'stock_available_nr' : 'stock_nr';
		$picks    = array();
		// Bei erneuter Übertragung derselben Bestellung die bisherigen Kopien zuerst.
		uksort(
			$copies,
			function ( $a, $b ) use ( $assigned, $order ) {
				$ma = ( $assigned[ $a ] ?? 0 ) === $order->get_id() ? 0 : 1;
				$mb = ( $assigned[ $b ] ?? 0 ) === $order->get_id() ? 0 : 1;
				return $ma <=> $mb ?: $a <=> $b;
			}
		);
		foreach ( $copies as $copy_id => $serial ) {
			if ( count( $picks ) >= $qty ) {
				break;
			}
			if ( isset( self::$serial_picks[ $copy_id ] ) || ( isset( $assigned[ $copy_id ] ) && $assigned[ $copy_id ] !== $order->get_id() ) ) {
				continue;
			}
			try {
				$article = BWS_Client::instance()->get( '2.0/article/' . (int) $copy_id );
			} catch ( BWS_Exception $e ) {
				if ( $e->is_temporary() ) {
					throw $e;
				}
				continue;
			}
			if ( empty( $article['is_stock'] ) || (float) ( $article[ $field ] ?? 0 ) < 1 ) {
				continue;
			}
			$picks[ (int) $copy_id ]              = (string) $serial;
			self::$serial_picks[ (int) $copy_id ] = (string) $serial;
		}
		if ( count( $picks ) < $qty ) {
			self::$warnings[] = sprintf( '„%s“: nur %d von %d Stück mit Seriennummer an Lager – Rest auf den Hauptartikel', $product->get_name(), count( $picks ), $qty );
		}
		return $picks;
	}

	/**
	 * Auftragspositionen: Artikel, Rabatte, Versand, Gebühren.
	 *
	 * @param WC_Order $order Bestellung.
	 * @return array
	 */
	/**
	 * Set-Position in ihre Teile auflösen (Salome 30.12.): jedes Teil als Artikelposition, Waffen mit Seriennummer.
	 * Der Setpreis wird im Verhältnis der aktuellen Einzelpreise auf die Teile verteilt; die Summe bleibt exakt der Setpreis.
	 *
	 * @param array<string,float>   $set      SKU => Menge je Set.
	 * @param float                 $qty      Anzahl Sets.
	 * @param float                 $line     Betrag der Set-Zeile (netto oder brutto wie die übrigen Positionen).
	 * @param array                 $template Vorlage (Steuer, Einheit, Konto).
	 * @param WC_Order_Item_Product $item     Set-Zeile.
	 * @param WC_Order              $order    Bestellung.
	 * @return array Positionen.
	 */
	private static function set_positions( array $set, $qty, $line, array $template, $item, WC_Order $order ) {
		$parts = array();
		$sum   = 0.0;
		foreach ( $set as $sku => $per_set ) {
			$pid     = wc_get_product_id_by_sku( $sku );
			$pid     = $pid ? $pid : wc_get_product_id_by_sku( strtoupper( $sku ) );
			$product = $pid ? wc_get_product( $pid ) : null;
			$price   = $product ? (float) wc_get_price_including_tax( $product ) : 0.0;
			$parts[] = array( 'sku' => $sku, 'product' => $product, 'qty' => $per_set * $qty, 'weight' => max( 0.01, $price * $per_set ) );
			$sum    += max( 0.01, $price * $per_set );
		}
		$set_name = $item->get_name();
		$out      = array();
		// Verteilung in Rappen nach grösstem Rest: nie negativ, Summe exakt (Ivo M2).
		$cents  = max( 0, (int) round( $line * 100 ) );
		$shares = array();
		$fracs  = array();
		foreach ( $parts as $i => $part ) {
			$raw          = $cents * $part['weight'] / $sum;
			$shares[ $i ] = (int) floor( $raw );
			$fracs[ $i ]  = $raw - $shares[ $i ];
		}
		$rest = $cents - array_sum( $shares );
		arsort( $fracs );
		foreach ( array_keys( $fracs ) as $i ) {
			if ( $rest <= 0 ) {
				break;
			}
			$shares[ $i ]++;
			$rest--;
		}
		foreach ( $parts as $i => $part ) {
			$share = $shares[ $i ] / 100;
			$name  = $part['product'] ? wp_strip_all_tags( $part['product']->get_name() ) : $part['sku'];
			$text  = $name . "\nArtikelnummer: " . $part['sku'] . "\naus Set: " . $set_name;
			$p     = array_merge( $template, array( 'amount' => BWS_Util::amount( $part['qty'] ), 'text' => $text, 'unit_price' => BWS_Util::amount( $share / $part['qty'] ) ) );
			$product = $part['product'];
			if ( ! $product || ! BWS_Product_Sync::is_syncable( $product ) ) {
				self::$free_items[] = $name . ' (Set ' . $set_name . ')';
				self::$warnings[]   = sprintf( 'Set „%s“: Teil %s nicht im Shop gefunden, als freie Position übertragen', $set_name, $part['sku'] );
				$out[]              = $p;
				continue;
			}
			try {
				$article_id = BWS_Product_Sync::ensure_article( $product, BWS_Settings::enabled( 'sync_products' ) );
				if ( $article_id ) {
					$p['type']       = 'KbPositionArticle';
					$p['article_id'] = $article_id;
					$picks           = self::pick_serials( $product, (int) $part['qty'], $order );
					foreach ( $picks as $copy_id => $serial ) {
						$out[] = array_merge( $p, array( 'amount' => '1', 'article_id' => (int) $copy_id, 'text' => $text . "\nSeriennummer: " . $serial ) );
					}
					$rest = $part['qty'] - count( $picks );
					if ( $picks && $rest < 0.001 ) {
						continue;
					}
					if ( $picks ) {
						$p['amount'] = BWS_Util::amount( $rest );
					}
				}
			} catch ( BWS_Exception $e ) {
				self::$free_items[] = $name . ' (Set ' . $set_name . ')';
				self::$warnings[]   = sprintf( 'Set „%s“: „%s“ als freie Position übertragen (%s)', $set_name, $name, $e->getMessage() );
			}
			$out[] = $p;
		}
		return $out;
	}

	public static function build_positions( WC_Order $order ) {
		self::$warnings     = array();
		self::$serial_picks = array();
		self::$free_items   = array();
		$gross     = self::is_gross();
		$unit_id   = BWS_Settings::id( 'unit_id' );
		$account   = BWS_Settings::id( 'account_id' );
		$positions = array();

		$base = function ( array $position ) use ( $unit_id, $account ) {
			if ( $unit_id ) {
				$position['unit_id'] = $unit_id;
			}
			if ( $account ) {
				$position['account_id'] = $account;
			}
			return $position;
		};

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			/** @var WC_Order_Item_Product $item */
			$qty = (float) $item->get_quantity();
			if ( $qty <= 0 ) {
				continue;
			}
			$net      = (float) $item->get_subtotal();
			$tax      = (float) $item->get_subtotal_tax();
			// Brutto: auf Rappen runden, sonst entstehen durch die Woo-Steuerrundung Preise wie 32.501414.
			$line     = $gross ? round( $net + $tax, wc_get_price_decimals() ) : $net;
			$text     = self::item_text( $item );
			$position = $base(
				array(
					'type'                => 'KbPositionCustom',
					'amount'              => BWS_Util::amount( $qty ),
					'tax_id'              => BWS_Lookup::tax_id_for_rate( BWS_Util::tax_rate( $net, $tax ) ),
					'text'                => $text,
					'unit_price'          => BWS_Util::amount( $line / $qty ),
					'discount_in_percent' => '0',
				)
			);

			$product = $item->get_product();
			$set     = $product ? BWS_Util::set_parts( $product ) : array();
			if ( $set ) {
				foreach ( self::set_positions( $set, $qty, $line, $position, $item, $order ) as $p ) {
					$positions[] = $p;
				}
				continue;
			}
			if ( $product && BWS_Product_Sync::is_syncable( $product ) ) {
				try {
					$article_id = BWS_Product_Sync::ensure_article( $product, BWS_Settings::enabled( 'sync_products' ) );
					if ( $article_id ) {
						$position['type']       = 'KbPositionArticle';
						$position['article_id'] = $article_id;
						// Waffe an Lager: konkrete Kopie mit Seriennummer statt Hauptartikel.
						$picks = self::pick_serials( $product, (int) $qty, $order );
						foreach ( $picks as $copy_id => $serial ) {
							$positions[] = apply_filters(
								'bws_order_item_position',
								array_merge(
									$position,
									array(
										'amount'     => '1',
										'article_id' => (int) $copy_id,
										'text'       => $text . "\nSeriennummer: " . $serial,
									)
								),
								$item,
								$order
							);
						}
						if ( $picks ) {
							$rest = $qty - count( $picks );
							if ( $rest < 0.001 ) {
								continue;
							}
							$position['amount'] = BWS_Util::amount( $rest );
						}
					}
				} catch ( BWS_Exception $e ) {
					// Ein Artikelproblem darf die Bestellung nicht blockieren -> freie Position.
					self::$free_items[] = $item->get_name();
					self::$warnings[] = sprintf( '„%s“ als freie Position übertragen (Artikel nicht verknüpfbar: %s)', $item->get_name(), $e->getMessage() );
					bws_log( 'warning', sprintf( 'Bestellung #%s: %s', $order->get_order_number(), end( self::$warnings ) ) );
				}
			}

			$positions[] = apply_filters( 'bws_order_item_position', $position, $item, $order );
		}

		// Gutscheine/Rabatte als Rabattposition (Woo-Positionen werden zum Preis vor Rabatt übertragen).
		$discount = (float) $order->get_discount_total() + ( $gross ? (float) $order->get_discount_tax() : 0 );
		if ( $discount > 0.001 ) {
			$codes       = $order->get_coupon_codes();
			$positions[] = array(
				'type'          => 'KbPositionDiscount',
				'text'          => $codes ? 'Rabatt (Gutschein: ' . implode( ', ', $codes ) . ')' : 'Rabatt',
				'is_percentual' => false,
				'value'         => BWS_Util::amount( $discount, 2 ),
			);
		}

		foreach ( $order->get_items( 'shipping' ) as $item ) {
			/** @var WC_Order_Item_Shipping $item */
			$net = (float) $item->get_total();
			$tax = (float) $item->get_total_tax();
			if ( abs( $net ) < 0.001 && abs( $tax ) < 0.001 ) {
				continue;
			}
			$positions[] = $base(
				array(
					'type'                => 'KbPositionCustom',
					'amount'              => '1',
					'tax_id'              => BWS_Lookup::tax_id_for_rate( BWS_Util::tax_rate( $net, $tax ) ),
					'text'                => 'Versand: ' . $item->get_name(),
					'unit_price'          => BWS_Util::amount( $gross ? round( $net + $tax, wc_get_price_decimals() ) : $net ),
					'discount_in_percent' => '0',
				)
			);
		}

		foreach ( $order->get_items( 'fee' ) as $item ) {
			/** @var WC_Order_Item_Fee $item */
			$net = (float) $item->get_total();
			$tax = (float) $item->get_total_tax();
			$positions[] = $base(
				array(
					'type'                => 'KbPositionCustom',
					'amount'              => '1',
					'tax_id'              => BWS_Lookup::tax_id_for_rate( BWS_Util::tax_rate( $net, $tax ) ),
					'text'                => $item->get_name(),
					'unit_price'          => BWS_Util::amount( $gross ? round( $net + $tax, wc_get_price_decimals() ) : $net ),
					'discount_in_percent' => '0',
				)
			);
		}

		// Waffe auf Kundenbestellung: Hinweis zu den Umtriebskosten unter die Positionen (AGB, Reservation bei Bewilligungspflicht).
		$note = trim( (string) BWS_Settings::get( 'special_order_note' ) );
		if ( '' !== $note && self::has_special_order_weapon( $order ) ) {
			$positions[] = array(
				'type'        => 'KbPositionText',
				'text'        => nl2br( esc_html( $note ) ),
				'show_pos_nr' => false,
			);
		}

		return $positions;
	}

	/** Erwerbsbedingungen, die eine Waffe kennzeichnen: WES, Ausnahmebewilligungen, Vertrag/Strafregister. */
	const WEAPON_TERMS = array( 617, 649, 10794, 658, 11242, 271 );

	/** Erwerbsbedingung Munition: nie Hinweis. */
	const AMMO_TERMS = array( 11629 );

	/**
	 * Enthält die Bestellung eine Waffe, die beim Bestellen nicht an Lager war (Lieferrückstand)?
	 * Nicht bei Lagerwaffen, Munition und Occasionen.
	 *
	 * @param WC_Order $order Bestellung.
	 * @return bool
	 */
	public static function has_special_order_weapon( WC_Order $order ) {
		$weapon = apply_filters( 'bws_weapon_term_ids', self::WEAPON_TERMS );
		$ammo   = apply_filters( 'bws_ammo_term_ids', self::AMMO_TERMS );
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			/** @var WC_Order_Item_Product $item */
			$product = $item->get_product();
			if ( ! $product || ! self::item_backordered( $item, $product ) || BWS_Stock_Import::is_single_piece( $product ) ) {
				continue;
			}
			$terms = self::attribute_term_ids( $product );
			if ( array_intersect( $terms, $ammo ) ) {
				continue;
			}
			if ( array_intersect( $terms, $weapon ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * War die Position beim Bestellen nicht an Lager? WooCommerce vermerkt die Rückstandsmenge an der Position.
	 *
	 * @param WC_Order_Item_Product $item    Position.
	 * @param WC_Product            $product Produkt.
	 * @return bool
	 */
	private static function item_backordered( WC_Order_Item_Product $item, WC_Product $product ) {
		$keys = array_unique( array( apply_filters( 'woocommerce_backordered_item_meta_name', __( 'Backordered', 'woocommerce' ), $item ), 'Backordered', 'Lieferrückstand' ) );
		foreach ( $keys as $key ) {
			if ( (float) $item->get_meta( $key, true ) > 0 ) {
				return true;
			}
		}
		// Ohne Bestandsführung gibt es keinen Vermerk: dann zählt der Lagerstatus.
		return ! $product->managing_stock() && 'onbackorder' === $product->get_stock_status();
	}

	/**
	 * Term-IDs aller Taxonomie-Attribute eines Produkts (bei Varianten inkl. Hauptprodukt).
	 *
	 * @param WC_Product $product Produkt.
	 * @return int[]
	 */
	private static function attribute_term_ids( WC_Product $product ) {
		$ids    = array();
		$source = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
		foreach ( array( $product, $source ) as $p ) {
			if ( ! $p ) {
				continue;
			}
			foreach ( $p->get_attributes() as $taxonomy => $attr ) {
				if ( $attr instanceof WC_Product_Attribute && $attr->is_taxonomy() ) {
					$ids = array_merge( $ids, array_map( 'intval', $attr->get_options() ) );
				} elseif ( is_string( $attr ) && taxonomy_exists( $taxonomy ) ) {
					$term = get_term_by( 'slug', $attr, $taxonomy );
					if ( $term ) {
						$ids[] = (int) $term->term_id;
					}
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Positionstext inkl. Variantenmerkmalen und SKU.
	 *
	 * @param WC_Order_Item_Product $item Position.
	 * @return string
	 */
	private static function item_text( WC_Order_Item_Product $item ) {
		$lines   = array( $item->get_name() );
		$product = $item->get_product();
		if ( $product && $product->get_sku() ) {
			$lines[] = 'Art.-Nr.: ' . $product->get_sku();
		}
		foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
			$value = wp_strip_all_tags( $meta->display_value );
			if ( false === strpos( $item->get_name(), $value ) ) {
				$lines[] = wp_strip_all_tags( $meta->display_key ) . ': ' . trim( $value );
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Lieferadresse als Text, falls sie von der Rechnungsadresse abweicht.
	 *
	 * @param WC_Order $order Bestellung.
	 * @return string|null
	 */
	private static function delivery_address( WC_Order $order ) {
		if ( ! $order->has_shipping_address() ) {
			return null;
		}
		$fields   = array( 'company', 'first_name', 'last_name', 'address_1', 'address_2', 'postcode', 'city', 'country' );
		$differs  = false;
		foreach ( $fields as $field ) {
			if ( trim( (string) $order->{"get_billing_$field"}() ) !== trim( (string) $order->{"get_shipping_$field"}() ) ) {
				$differs = true;
				break;
			}
		}
		if ( ! $differs ) {
			return null;
		}

		$countries = WC()->countries->get_countries();
		$country   = $order->get_shipping_country();
		$lines     = array_filter(
			array(
				$order->get_shipping_company(),
				trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),
				$order->get_shipping_address_1(),
				$order->get_shipping_address_2(),
				trim( $order->get_shipping_postcode() . ' ' . $order->get_shipping_city() ),
				$country && $country !== WC()->countries->get_base_country() ? ( $countries[ $country ] ?? $country ) : '',
			)
		);
		return implode( "\n", $lines );
	}
}
