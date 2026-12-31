<?php
/**
 * Warenkorb: Paket hinzufügen (jede Komponente als eigene Position).
 * Gratis-Montage ab 1.0.12 nicht mehr als eigene Position, sondern als Vermerk
 * «Montage im Paket: gratis» an jeder Paket-Position und als interne Bestellnotiz für die Werkstatt.
 * Alte Positionen des Produkts AK-MONTAGE (bis 1.0.11) werden beim Laden des Warenkorbs entfernt.
 * Ab 1.0.28 (Viktor 30.12.): Schalter «Ich habe die Waffe schon» (AK_Eigene_Waffe): nur Teile, ohne Waffenposition,
 * Montage gratis bleibt, die Positionen tragen die Kundenwaffe (Meta ak_own, ak_own_name, ak_own_sku).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AK_Cart {

	const OPTION_MONTAGE = 'ak_montage_product_id';
	const MONTAGE_SKU    = 'AK-MONTAGE';
	const MONTAGE_KEY    = 'Montage im Paket';
	const MONTAGE_VAL    = 'gratis';
	const NOTE_META      = '_ak_werkstatt_notiz';

	/** true, solange das Plugin selbst Positionen hinzufügt. */
	private static $adding = false;

	public static function init() {
		add_action( 'wc_ajax_ak_add_package', array( __CLASS__, 'ajax_add_package' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'block_manual_montage' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'cleanup' ) );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item_meta' ), 10, 3 );
		// Interne Werkstatt-Notiz: klassischer Checkout und Block-Checkout (Store API), Doppelschutz über Order-Meta.
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'workshop_note' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'workshop_note' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'ga_purchase' ), 20 );
	}

	/**
	 * ID des alten Montage-Produkts (bis 1.0.11 als eigene Position, SKU AK-MONTAGE). 0, wenn es keins gibt.
	 * Das Plugin legt das Produkt nicht mehr an und löscht es nicht; es dient nur noch zum Aufräumen alter Warenkörbe.
	 */
	public static function montage_id() {
		static $id = null;
		if ( null === $id ) {
			$id = (int) get_option( self::OPTION_MONTAGE );
			if ( ! $id && function_exists( 'wc_get_product_id_by_sku' ) ) {
				$id = (int) wc_get_product_id_by_sku( self::MONTAGE_SKU );
			}
		}
		return $id;
	}

	/** Ist die Warenkorb-/Bestellposition die alte Montage-Position? */
	private static function is_legacy_montage( $product_id, $role ) {
		$mid = self::montage_id();
		return 'service' === (string) $role || ( $mid && (int) $product_id === $mid );
	}

	/** Das alte Montage-Produkt kann man nicht einzeln in den Warenkorb legen. */
	public static function block_manual_montage( $passed, $product_id ) {
		$mid = self::montage_id();
		if ( ! self::$adding && $mid && (int) $product_id === $mid ) {
			wc_add_notice( 'Die Montage gibt es nur zusammen mit einem Paket aus dem Konfigurator.', 'error' );
			return false;
		}
		return $passed;
	}

	public static function ajax_add_package() {
		if ( ! AK_Data::visible_for_current_user() ) {
			wp_send_json_error( array( 'message' => 'Der Konfigurator ist noch nicht freigeschaltet.' ), 403 );
		}
		AK_Herkunft::pruefen( 'ak_add_package' ); // 1.0.28 (Ivo 31.12.): nur von Seiten des Shops (Origin/Referer), kein Nonce aus dem Seiten-Cache
		$weapon_id = isset( $_POST['weapon'] ) ? absint( $_POST['weapon'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$optic_id  = isset( $_POST['optic'] ) ? absint( $_POST['optic'] ) : 0;   // phpcs:ignore WordPress.Security.NonceVerification
		$mount_id  = isset( $_POST['mount'] ) ? absint( $_POST['mount'] ) : 0;   // phpcs:ignore WordPress.Security.NonceVerification
		$mag_id    = isset( $_POST['mag'] ) ? absint( $_POST['mag'] ) : 0;       // phpcs:ignore WordPress.Security.NonceVerification
		$mag_mount = isset( $_POST['mag_mount'] ) ? absint( $_POST['mag_mount'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$base_id   = isset( $_POST['basis'] ) ? absint( $_POST['basis'] ) : 0;   // phpcs:ignore WordPress.Security.NonceVerification -- 1.0.23
		$parts     = array();
		$raw_parts = isset( $_POST['parts'] ) && is_array( $_POST['parts'] ) ? wp_unslash( $_POST['parts'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( $raw_parts as $group => $pid ) {
			$group = sanitize_key( $group );
			$pid   = absint( $pid );
			if ( $pid ) {
				$parts[ $group ] = $pid;
			}
		}

		$adapters     = array();
		$raw_adapters = isset( $_POST['adapters'] ) && is_array( $_POST['adapters'] ) ? wp_unslash( $_POST['adapters'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( $raw_adapters as $group => $pid ) {
			$pid = absint( $pid );
			if ( $pid ) {
				$adapters[ sanitize_key( $group ) ] = $pid;
			}
		}

		// 1.0.28 (Viktor 30.12.): «Ich habe die Waffe schon». Geprüft wird wie bisher mit der Waffe (Passung,
		// Lieferbarkeit, Erwerbssperre), in den Warenkorb kommen aber nur die Teile.
		$own   = AK_Eigene_Waffe::aktiv( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$valid = AK_Data::validate_selection( $weapon_id, $optic_id, $mount_id, $parts, $adapters, $mag_id, $mag_mount, $base_id );
		if ( is_wp_error( $valid ) ) {
			wp_send_json_error( array( 'message' => $valid->get_error_message() ), 400 );
		}

		$package    = substr( md5( uniqid( '', true ) ), 0, 10 );
		// Erwerbs-Zusammenfassung des Pakets (ab 1.0.9): steht im Warenkorb und in der Bestellung bei der Waffe.
		// 1.0.28: mit Kundenwaffe ohne deren eigene Bedingung, Kombinationsregeln gelten weiter.
		$erwerb     = AK_Erwerb::for_selection( $weapon_id, array_merge( array( $optic_id, $mount_id, $mag_id, $mag_mount, $base_id ), array_values( $parts ), array_values( $adapters ) ), $own );
		// 1.0.28 (Julia 31.12.): beim Kunden nur der Kundentext der Abklärung, der interne Grund geht in die Werkstatt-Notiz.
		$erwerb_txt = AK_Erwerb::kunden_text( $erwerb );
		$abkl_txt   = AK_Erwerb::abklaerung_intern( $erwerb );
		$own_ab     = $own && ! empty( $erwerb['kundenwaffe_ab'] ); // 1.0.28 (Julia 30.12.)
		if ( $own_ab ) {
			$erwerb_txt .= ' ' . AK_Erwerb::FUER_KUNDENWAFFE . ': ' . AK_Erwerb::KUNDENWAFFE_AB;
		}
		// 1.0.28: Positionen aus AK_Eigene_Waffe::lines() (gleiche Reihenfolge wie bisher, mit Schalter ohne Waffe).
		$lines = AK_Eigene_Waffe::lines(
			$weapon_id,
			array(
				'optic'     => $optic_id,
				'mount'     => $mount_id,
				'basis'     => $base_id,
				'mag'       => $mag_id,
				'mag_mount' => $mag_mount,
				'parts'     => $parts,
				'adapters'  => $adapters,
			),
			$own
		);
		if ( $own && ! AK_Eigene_Waffe::teile( $lines ) ) {
			wp_send_json_error( array( 'message' => AK_Eigene_Waffe::OHNE_TEIL ), 400 );
		}
		$own_info = array();
		if ( $own ) {
			$wp       = wc_get_product( $weapon_id );
			$own_info = array(
				'id'   => $weapon_id,
				'name' => AK_Data::plain_name( $weapon_id ),
				'sku'  => $wp ? (string) $wp->get_sku() : '',
			);
		}
		$erwerb_role = $own ? (string) key( $lines ) : 'waffe'; // Erwerb steht bei der Waffe, ohne Waffe bei der ersten Position.

		self::$adding = true;
		$added        = array();
		$failed       = false;
		foreach ( $lines as $role => $pid ) {
			$parent = AK_Data::parent_of( $pid );
			$attrs  = array();
			if ( $parent ) {
				$variation = wc_get_product( $pid );
				$attrs     = $variation ? $variation->get_variation_attributes() : array();
			}
			$data = array(
				'ak_group'  => $package,
				'ak_role'   => $role,
				'ak_weapon' => $weapon_id,
			);
			if ( $erwerb_role === (string) $role ) {
				$data['ak_erwerb'] = $erwerb_txt;
				if ( '' !== $abkl_txt ) {
					$data['ak_abkl'] = $abkl_txt; // 1.0.28: intern, nur Werkstatt-Notiz
				}
			}
			if ( $own ) {
				$data['ak_own']      = 1;
				$data['ak_own_name'] = $own_info['name'];
				$data['ak_own_sku']  = $own_info['sku'];
				if ( $own_ab ) {
					$data['ak_own_ab'] = 1; // Werkstatt: nur mit Kopie der Ausnahmebewilligung (Art. 9e WV)
				}
			}
			$key = WC()->cart->add_to_cart( $parent ? $parent : $pid, 1, $parent ? $pid : 0, $attrs, $data );
			if ( ! $key ) {
				$failed = true;
				break;
			}
			$added[] = $key;
		}
		self::$adding = false;

		if ( $failed ) {
			foreach ( $added as $key ) {
				WC()->cart->remove_cart_item( $key );
			}
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$msg = $notices ? self::notice_text( $notices[0]['notice'] ) : 'Das Paket konnte nicht in den Warenkorb gelegt werden.';
			wp_send_json_error( array( 'message' => $msg ), 409 );
		}

		wc_clear_notices();
		// Für GA4 (add_to_cart, paket_in_warenkorb): Positionen mit Preis, wie sie im Warenkorb liegen. Ohne Personenbezug.
		$out   = array();
		$value = 0.0;
		foreach ( $lines as $role => $pid ) {
			$p = wc_get_product( $pid );
			if ( ! $p ) {
				continue;
			}
			$price  = (float) wc_get_price_to_display( $p );
			$value += $price;
			$out[]  = array(
				'id'    => (int) $pid,
				'sku'   => (string) $p->get_sku(),
				'name'  => wp_specialchars_decode( $p->get_name(), ENT_QUOTES ), // 1.0.20: GA item_name ohne «&amp;».
				'price' => $price,
				'role'  => $role,
			);
		}
		self::count_package( $value );
		$res = array(
			'message' => $own ? AK_Eigene_Waffe::IM_KORB : 'Paket liegt im Warenkorb.',
			'count'   => WC()->cart->get_cart_contents_count(),
			'package' => $package,
			'value'   => round( $value, 2 ),
			'lines'   => $out,
			'erwerb'  => $erwerb['satz'],
		);
		if ( $own ) {
			$res['own'] = true;
			$res['ga']  = AK_Eigene_Waffe::ga( $own_info, $out, $value, $package ); // 1.0.28: teile_in_warenkorb
		}
		wp_send_json_success( $res );
	}

	/**
	 * Ab 1.0.20 (Ivo F2): Meldung von WooCommerce (HTML mit &quot; usw.) als reiner Text. Das JavaScript setzt sie mit
	 * .text(), Entities würden sonst sichtbar («&amp;quot;»).
	 */
	public static function notice_text( $html ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Ab 1.0.20: einfacher Zähler auf dem Server als Kontrolle zu GA4 (zählt auch ohne Einwilligung, ohne Personenbezug).
	 * Option ak_stats_<JJJJ-MM> (nicht autoload): Tag (Ortszeit des Shops) => array( pakete, chf ). Lesen: GET /ak/v1/stats.
	 */
	public static function count_package( $value ) {
		if ( ! function_exists( 'current_time' ) ) {
			return;
		}
		$day   = current_time( 'Y-m-d' );
		$key   = 'ak_stats_' . substr( $day, 0, 7 );
		$got   = self::stats_lock( true ); // 1.0.20 (Ivo H4)
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $key, 'options' ); // Frisch aus der Datenbank (ein anderer Prozess hat evtl. gerade gezählt).
		}
		$stats = get_option( $key, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$row   = isset( $stats[ $day ] ) && is_array( $stats[ $day ] ) ? $stats[ $day ] : array( 'pakete' => 0, 'chf' => 0 );
		$row['pakete'] = (int) $row['pakete'] + 1;
		$row['chf']    = round( (float) $row['chf'] + (float) $value, 2 );
		$stats[ $day ] = $row;
		if ( false === get_option( $key, false ) ) {
			add_option( $key, $stats, '', 'no' );
		} else {
			update_option( $key, $stats, false );
		}
		if ( $got ) {
			self::stats_lock( false );
		}
	}

	/**
	 * Ab 1.0.20 (Ivo H4): einfache Sperre für den Zähler, damit zwei gleichzeitige Pakete sich nicht überschreiben.
	 * INSERT IGNORE ist atomar (eindeutiger Schlüssel option_name), anders als add_option (ON DUPLICATE KEY UPDATE).
	 * Höchstens rund 2 s warten, eine Sperre älter als 10 s gilt als verwaist. Ohne Sperre wird trotzdem gezählt.
	 *
	 * @param bool $take true = Sperre holen, false = freigeben.
	 * @return bool Sperre erhalten.
	 */
	private static function stats_lock( $take ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return false;
		}
		$name = 'ak_stats_lock';
		if ( ! $take ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return true;
		}
		for ( $i = 0; $i < 40; $i++ ) {
			$ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $ok ) {
				return true;
			}
			$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $since && time() - $since > 10 ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			usleep( 50000 );
		}
		return false;
	}

	public static function item_data( $data, $item ) {
		if ( ! empty( $item['ak_group'] ) && ! empty( $item['ak_weapon'] ) ) {
			if ( ! empty( $item['ak_own'] ) ) {
				// 1.0.28: Kundenwaffe statt Paket mit Waffe.
				$data[] = array(
					'key'   => AK_Eigene_Waffe::META_KEY,
					'value' => esc_html( AK_Eigene_Waffe::wert( ! empty( $item['ak_own_name'] ) ? $item['ak_own_name'] : get_the_title( (int) $item['ak_weapon'] ) ) ),
				);
			} else {
				$data[] = array(
					'key'   => 'Paket',
					'value' => esc_html( get_the_title( (int) $item['ak_weapon'] ) ),
				);
			}
			if ( self::package_complete( (string) $item['ak_group'] ) ) {
				$data[] = array(
					'key'   => self::MONTAGE_KEY,
					'value' => self::MONTAGE_VAL,
				);
			}
			if ( ! empty( $item['ak_erwerb'] ) ) {
				$data[] = array(
					'key'   => 'Erwerb (Paket)',
					'value' => esc_html( $item['ak_erwerb'] ),
				);
			}
			$hinweis = (string) get_post_meta( (int) $item['product_id'], '_ak_hinweis', true );
			if ( '' !== $hinweis ) {
				$data[] = array(
					'key'   => 'Hinweis',
					'value' => esc_html( $hinweis ),
				);
			}
		}
		return $data;
	}

	/**
	 * Gratis-Montage gilt, solange vom Paket die Waffe und mindestens ein Teil im Warenkorb liegen.
	 * Ab 1.0.28: bei «Ich habe die Waffe schon» (ak_own) ersetzt die Kundenwaffe die Waffenposition.
	 * Ohne Warenkorb (z.B. Bestellung im Backend) gilt sie.
	 */
	public static function package_complete( $group ) {
		$cart = function_exists( 'WC' ) && WC() ? WC()->cart : null;
		if ( ! $cart || '' === $group ) {
			return true;
		}
		$waffe = false;
		$teile = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['ak_group'] ) || (string) $item['ak_group'] !== $group ) {
				continue;
			}
			$role = isset( $item['ak_role'] ) ? (string) $item['ak_role'] : '';
			if ( self::is_legacy_montage( $item['product_id'] ?? 0, $role ) ) {
				continue;
			}
			if ( 'waffe' === $role ) {
				$waffe = true;
			} else {
				$teile++;
				if ( ! empty( $item['ak_own'] ) ) {
					$waffe = true; // 1.0.28: Kundenwaffe bringt der Kunde zur Montage.
				}
			}
		}
		return $waffe && $teile > 0;
	}

	/** Entfernt alte Montage-Positionen (bis 1.0.11) aus Warenkörben, die noch in der Sitzung liegen. */
	public static function cleanup() {
		static $running = false;
		$cart = function_exists( 'WC' ) && WC() ? WC()->cart : null;
		if ( ! $cart || $running ) {
			return;
		}
		$running = true;
		foreach ( $cart->get_cart() as $key => $item ) {
			$role = isset( $item['ak_role'] ) ? (string) $item['ak_role'] : '';
			if ( self::is_legacy_montage( $item['product_id'] ?? 0, $role ) ) {
				$cart->remove_cart_item( $key );
			}
		}
		$running = false;
	}

	public static function order_item_meta( $order_item, $key, $values ) {
		if ( ! empty( $values['ak_group'] ) ) {
			$order_item->add_meta_data( 'Paket', get_the_title( (int) $values['ak_weapon'] ) . ' (' . $values['ak_group'] . ')', true );
			// Maschinenlesbar (verborgen, Unterstrich): für konfigurator_kauf und Auswertungen.
			$order_item->add_meta_data( '_ak_group', (string) $values['ak_group'], true );
			$order_item->add_meta_data( '_ak_role', isset( $values['ak_role'] ) ? (string) $values['ak_role'] : '', true );
			if ( ! empty( $values['ak_own'] ) ) {
				// 1.0.28: Kundenwaffe (sichtbar) und maschinenlesbar für Werkstatt-Notiz und konfigurator_kauf.
				$own_name = ! empty( $values['ak_own_name'] ) ? (string) $values['ak_own_name'] : get_the_title( (int) $values['ak_weapon'] );
				$order_item->add_meta_data( AK_Eigene_Waffe::META_KEY, AK_Eigene_Waffe::wert( $own_name ), true );
				$order_item->add_meta_data( '_ak_own', '1', true );
				$order_item->add_meta_data( '_ak_own_name', $own_name, true );
				$order_item->add_meta_data( '_ak_own_sku', isset( $values['ak_own_sku'] ) ? (string) $values['ak_own_sku'] : '', true );
				if ( ! empty( $values['ak_own_ab'] ) ) {
					$order_item->add_meta_data( '_ak_own_ab', '1', true ); // 1.0.28 (Julia 30.12.)
				}
			}
			if ( self::package_complete( (string) $values['ak_group'] ) ) {
				$order_item->add_meta_data( self::MONTAGE_KEY, self::MONTAGE_VAL, true );
			}
			if ( ! empty( $values['ak_abkl'] ) ) {
				$order_item->add_meta_data( '_ak_abkl', (string) $values['ak_abkl'], true ); // 1.0.28: verborgen (Unterstrich)
			}
			if ( ! empty( $values['ak_erwerb'] ) ) {
				$order_item->add_meta_data( 'Erwerb (Paket)', (string) $values['ak_erwerb'], true );
			}
		}
	}

	/**
	 * Interne Bestellnotiz für die Werkstatt (nicht an den Kunden), eine je Paket:
	 * «Konfigurator-Paket: Montage gratis. Waffe: <Name> (Art.-Nr. <SKU>). Montieren: <Teil (SKU)>, …»
	 * Läuft im klassischen und im Block-Checkout. Gleicher Inhalt wird nur einmal notiert
	 * (Block-Checkout kann bei erneutem Zahlversuch nochmals auslösen).
	 */
	public static function workshop_note( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'add_order_note' ) ) {
			return;
		}
		$notes = self::workshop_notes( $order );
		if ( ! $notes ) {
			return;
		}
		$hash = md5( implode( "\n", $notes ) );
		if ( (string) $order->get_meta( self::NOTE_META ) === $hash ) {
			return;
		}
		foreach ( $notes as $text ) {
			$order->add_order_note( $text, 0, false );
		}
		$order->update_meta_data( self::NOTE_META, $hash );
		$order->save();
	}

	/** 1.0.28 (Julia 31.12.): interner Grund einer offenen Erwerbs-Abklärung, angehängt an die Werkstatt-Notiz. */
	public static function abkl_notiz( $abkl ) {
		return '' === (string) $abkl ? '' : ' ' . AK_Erwerb::ABKLAERUNG_NOTIZ . ': ' . $abkl;
	}

	/** Notiztexte je Paket aus den Bestellpositionen (Meta _ak_group, _ak_role). */
	public static function workshop_notes( $order ) {
		$packages = array();
		foreach ( $order->get_items() as $item ) {
			$group = (string) $item->get_meta( '_ak_group' );
			if ( '' === $group ) {
				continue;
			}
			$role = (string) $item->get_meta( '_ak_role' );
			$pid  = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
			if ( self::is_legacy_montage( $pid, $role ) ) {
				continue;
			}
			$product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
			$sku     = $product ? (string) $product->get_sku() : '';
			$qty     = (int) $item->get_quantity();
			$label   = wp_strip_all_tags( $item->get_name() );
			$label   = ( $qty > 1 ? $qty . '× ' : '' ) . $label;
			if ( ! isset( $packages[ $group ] ) ) {
				$packages[ $group ] = array( 'waffe' => '', 'teile' => array(), 'own' => null, 'abkl' => '' );
			}
			if ( '' === $packages[ $group ]['abkl'] && '' !== (string) $item->get_meta( '_ak_abkl' ) ) {
				$packages[ $group ]['abkl'] = (string) $item->get_meta( '_ak_abkl' ); // 1.0.28 (Julia 31.12.)
			}
			if ( '1' === (string) $item->get_meta( '_ak_own' ) && null === $packages[ $group ]['own'] ) {
				// 1.0.28: Kundenwaffe aus der Meta der Teile (ak_weapon beim Hinzufügen).
				$packages[ $group ]['own'] = array( (string) $item->get_meta( '_ak_own_name' ), (string) $item->get_meta( '_ak_own_sku' ), '1' === (string) $item->get_meta( '_ak_own_ab' ) );
			}
			if ( 'waffe' === $role && '' === $packages[ $group ]['waffe'] ) {
				$packages[ $group ]['waffe'] = $label . ' (Art.-Nr. ' . ( '' !== $sku ? $sku : '–' ) . ')';
			} else {
				$packages[ $group ]['teile'][] = $label . ( '' !== $sku ? ' (' . $sku . ')' : '' );
			}
		}
		$out = array();
		foreach ( $packages as $group => $p ) {
			if ( '' === $p['waffe'] && $p['own'] && $p['teile'] ) {
				// 1.0.28: «Ich habe die Waffe schon»: Montage gratis an der Kundenwaffe.
				$out[] = AK_Eigene_Waffe::werkstatt_notiz( $p['own'][0], $p['own'][1], $p['teile'], $group, $p['own'][2] ) . self::abkl_notiz( $p['abkl'] );
				continue;
			}
			if ( '' === $p['waffe'] || ! $p['teile'] ) {
				continue; // Ohne Waffe (bzw. Kundenwaffe) oder ohne Teile keine Paket-Montage.
			}
			$out[] = 'Konfigurator-Paket: Montage gratis. Waffe: ' . $p['waffe'] . '. Montieren: ' . implode( ', ', $p['teile'] ) . '. (Paket ' . $group . ')' . self::abkl_notiz( $p['abkl'] );
		}
		return $out;
	}

	/**
	 * GA4 «konfigurator_kauf» auf der Bestätigungsseite (ab 1.0.9), einmal je Bestellung.
	 * Nur Bestellnummer, Summe der Paket-Positionen, Anzahl Pakete und Teile, kein Personenbezug.
	 * Feuert nur, wenn gtag auf der Seite vorhanden ist (GA-Plugin, Einwilligung nach Snippet 52).
	 */
	public static function ga_purchase( $order_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || $order->get_meta( '_ak_ga_gesendet' ) ) {
			return;
		}
		$packages = array();
		$parts    = 0;
		$value    = 0.0;
		$weapon   = array();
		$own      = array();
		foreach ( $order->get_items() as $item ) {
			$group = (string) $item->get_meta( '_ak_group' );
			if ( '' === $group ) {
				continue;
			}
			$packages[ $group ] = true;
			$value             += (float) $item->get_total() + (float) $item->get_total_tax();
			if ( 'service' !== (string) $item->get_meta( '_ak_role' ) ) {
				$parts++;
			}
			// 1.0.27 (Mark 28.12.): Waffe des Pakets mitsenden, damit GA4 zeigt, welche Waffen gekauft werden.
			if ( '1' === (string) $item->get_meta( '_ak_own' ) && empty( $own ) ) {
				// 1.0.28: Kundenwaffe (nicht gekauft) für waffe_name/artikelnummer, wenn das Paket keine Waffe hat.
				$own = array(
					'name' => (string) $item->get_meta( '_ak_own_name' ),
					'sku'  => (string) $item->get_meta( '_ak_own_sku' ),
				);
			}
			if ( 'waffe' === (string) $item->get_meta( '_ak_role' ) && empty( $weapon ) ) {
				$prod   = $item->get_product();
				$weapon = array(
					'name' => wp_strip_all_tags( $item->get_name() ),
					'sku'  => $prod ? (string) $prod->get_sku() : '',
				);
			}
		}
		if ( ! $packages ) {
			return;
		}
		$kundenwaffe = ! $weapon && $own;
		if ( $kundenwaffe ) {
			$weapon = $own;
		}
		$order->update_meta_data( '_ak_ga_gesendet', gmdate( 'c' ) );
		$order->save();
		$params = array(
			'transaction_id' => (string) $order->get_order_number(),
			'value'          => round( $value, 2 ),
			'currency'       => $order->get_currency(),
			'pakete'         => count( $packages ),
			'anzahl_teile'   => $parts,
			'waffe_name'     => $weapon ? $weapon['name'] : '',
			'artikelnummer'  => $weapon ? $weapon['sku'] : '',
			'kundenwaffe'    => $kundenwaffe ? 1 : 0, // 1.0.28: nur Teile gekauft, Waffe bringt der Kunde.
		);
		echo '<script>if(typeof window.gtag==="function"){window.gtag("event","konfigurator_kauf",' . wp_json_encode( $params ) . ');}</script>';
	}
}
