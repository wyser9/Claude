<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pflicht-Upload im Checkout und Bestellstatus «Dokumente fehlen» / «Dokumente geprüft» (1.9.0).
 *
 * Regeln (Viktor 14.12.2026, Julia 14.12. und 18.12., Salome 14.12.):
 * - Nur bei Artikeln mit Erwerbsbedingung. Ist die Prüfung eines angemeldeten Kunden grün: nur Hinweis
 *   «Deine Dokumente liegen vor», kein Upload, kein Status «Dokumente fehlen».
 * - Sonst: Dokumente im Checkout hochladen (PDF, JPG, PNG, max. 10 MB) oder «innert 30 Tagen nachreichen» (AGB 8.3)
 *   oder (nur bei Abholung) «bei Abholung zeigen». In allen drei Fällen erhält die bezahlte Bestellung den Status
 *   «Dokumente fehlen», bis jemand «Dokumente geprüft» setzt; dann geht sie in den alten Status zurück.
 * - Dateien liegen bis zur Bestellung höchstens 6 Stunden in einem geschützten Ordner, gehen mit der Bestellung
 *   per Mail an den bexio-Posteingang und werden sofort gelöscht. Keine Kopie an Menschen.
 */
class AKD_Checkout {

	const SESSION       = 'akd_checkout';
	const META_CHOICE   = '_akd_choice';
	const META_NEED     = '_akd_need_check';
	const META_CHECKED  = '_akd_checked';
	const META_PREV     = '_akd_prev_status';
	const ST_MISSING    = 'dok-fehlen';
	const ST_CHECKED    = 'dok-geprueft';
	const MAX_BYTES     = 10485760; // 10 MB (Julia 14.12.)
	const TMP_HOURS     = 6;
	const CLEANUP_HOOK  = 'akd_checkout_cleanup';

	const META_FILES    = '_akd_pending_files';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_statuses' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'order_statuses' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( __CLASS__, 'paid_statuses' ) );
		add_filter( 'bws_open_order_statuses', array( __CLASS__, 'add_open' ) );
		add_filter( 'akd_open_order_statuses', array( __CLASS__, 'add_open' ) );
		// 1.9.1 (Ivo B1/B2): Zahlung läuft normal über «In Bearbeitung» (Mails, bexio, Prüfung), erst danach «Dokumente fehlen».
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 5, 4 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'after_status_changed' ), 999, 4 );
		add_action( 'woocommerce_order_status_' . self::ST_CHECKED, array( __CLASS__, 'on_checked' ), 10, 2 );
		add_action( 'woocommerce_before_order_object_save', array( __CLASS__, 'guard_save' ), 6 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		// Aufräumen immer (Ivo N2), auch wenn der Pflicht-Upload aus ist.
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'schedule_cleanup' ), 20 );

		if ( ! self::enabled() ) {
			return; // Pflicht-Upload erst nach Freigabe (Einstellung), Status gelten immer.
		}
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'render_block' ), 10, 2 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'render_classic' ), 4 );
		add_action( 'wc_ajax_akd_co_upload', array( __CLASS__, 'ajax_upload' ) );
		add_action( 'wc_ajax_akd_co_choice', array( __CLASS__, 'ajax_choice' ) );
		add_action( 'wc_ajax_akd_co_remove', array( __CLASS__, 'ajax_remove' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_store_api' ), 20, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_processed' ), 5 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_processed_classic' ), 5, 3 );
	}

	public static function enabled() {
		return (bool) apply_filters( 'akd_checkout_upload_enabled', 'yes' === get_option( 'akd_checkout_upload', 'no' ) );
	}

	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP_HOOK );
		}
	}

	/** Beim Deaktivieren: Zwischendateien löschen, Termin entfernen (Ivo H4). */
	public static function deactivate() {
		self::cleanup( 0 );
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
	}

	/* ---------------------------------------------------------------- Status */

	public static function register_statuses() {
		register_post_status( 'wc-' . self::ST_MISSING, array(
			'label'                     => 'Dokumente fehlen',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: Anzahl */
			'label_count'               => _n_noop( 'Dokumente fehlen <span class="count">(%s)</span>', 'Dokumente fehlen <span class="count">(%s)</span>' ),
		) );
		register_post_status( 'wc-' . self::ST_CHECKED, array(
			'label'                     => 'Dokumente geprüft',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => false,
			/* translators: %s: Anzahl */
			'label_count'               => _n_noop( 'Dokumente geprüft <span class="count">(%s)</span>', 'Dokumente geprüft <span class="count">(%s)</span>' ),
		) );
	}

	public static function order_statuses( $list ) {
		$out = array();
		foreach ( $list as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'wc-processing' === $k ) {
				$out[ 'wc-' . self::ST_MISSING ] = 'Dokumente fehlen';
				$out[ 'wc-' . self::ST_CHECKED ] = 'Dokumente geprüft';
			}
		}
		if ( ! isset( $out[ 'wc-' . self::ST_MISSING ] ) ) {
			$out[ 'wc-' . self::ST_MISSING ] = 'Dokumente fehlen';
			$out[ 'wc-' . self::ST_CHECKED ] = 'Dokumente geprüft';
		}
		return $out;
	}

	/** «Dokumente fehlen» gilt als bezahlt: sonst setzt der bexio-Abgleich die Bestellung stündlich wieder auf «In Bearbeitung». */
	public static function paid_statuses( $list ) {
		$list[] = self::ST_MISSING;
		return array_values( array_unique( $list ) );
	}

	/** «Dokumente fehlen» bleibt für den bexio-Abgleich und die Dokumentprüfung offen (Salome 14.12.). */
	public static function add_open( $list ) {
		$list   = (array) $list;
		$list[] = self::ST_MISSING;
		return array_values( array_unique( $list ) );
	}

	/** Muss die Bestellung auf «Dokumente fehlen»? */
	public static function needs_hold( WC_Order $order ) {
		return 'yes' === $order->get_meta( self::META_NEED ) && ! $order->get_meta( self::META_CHECKED );
	}

	/** Status, die «Dokumente fehlen» nicht ohne Prüfung verlassen darf (von Hand). */
	public static function guarded_targets() {
		return (array) apply_filters( 'akd_guarded_statuses', array( 'processing', 'completed', 'lief-bestellt' ) );
	}

	/**
	 * Früh bei jedem Statuswechsel (Priorität 5): Dateien nach Zahlung/Bestätigung an bexio senden (Ivo H7),
	 * Bestellungen ohne Kasten (z.B. TWINT Express, Ivo N4) markieren.
	 */
	public static function on_status_changed( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( in_array( $to, array( 'processing', 'on-hold', 'completed', self::ST_MISSING ), true ) ) {
			self::send_pending( $order );
		}
		if ( in_array( $to, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			self::drop_pending( $order, 'Bestellung ' . $to . ': hochgeladene Dateien gelöscht, nicht an bexio gesendet.' );
		}
		if ( 'processing' === $to && self::enabled() && ! $order->get_meta( self::META_CHOICE ) && ! $order->get_meta( self::META_CHECKED )
			&& in_array( $order->get_created_via(), array( 'checkout', 'store-api' ), true ) && AKD_Check::relevant_items( $order ) ) {
			$r = $order->get_meta( AKD_Check::META_RESULT );
			if ( ! is_array( $r ) || 'ok' !== ( $r['status'] ?? '' ) ) {
				$order->update_meta_data( self::META_CHOICE, 'ohne' );
				$order->update_meta_data( self::META_NEED, 'yes' );
				$req = self::order_requirements( $order );
				$order->add_order_note( 'Bestellung mit Erwerbsbedingung ohne Dokumente-Kasten abgeschlossen (z.B. TWINT Express): Dokumente fehlen, Kunde erhält den Upload-Link in der Bestellbestätigung.'
					. ( ! empty( $req['wes_post'] ) ? ' Waffenerwerbsschein kommt im Original per Post oder im Laden.' : '' ) . self::covered_note( $req ) );
				$order->save();
			}
		}
	}

	/**
	 * Spät bei jedem Statuswechsel (Priorität 999, nach Mails und bexio-Übertragung):
	 * «In Bearbeitung» → «Dokumente fehlen», solange nicht geprüft; von Hand Abschliessen ohne Prüfung zurücknehmen (Ivo N3).
	 */
	public static function after_status_changed( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || ! self::needs_hold( $order ) ) {
			return;
		}
		if ( 'processing' === $to ) {
			self::hold( $order, 'processing' );
			return;
		}
		if ( self::ST_MISSING === $from && in_array( $to, self::guarded_targets(), true ) ) {
			// Von Hand wird schon vor dem Speichern gesperrt (guard_save). Hier landen nur automatische Wechsel.
			$order->add_order_note( sprintf( 'Achtung: Status «%s» ohne Dokumentprüfung gesetzt (automatisch, z.B. bexio-Auftrag erledigt). Bitte Dokumente in bexio kontrollieren.', wc_get_order_status_name( $to ) ) );
		}
	}

	/** Wechsel von Hand im Backend (Editor, Liste, REST, AJAX)? */
	private static function by_hand() {
		return get_current_user_id() && ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );
	}

	/**
	 * 1.9.2 (Ivo N6/N7): «Dokumente fehlen» von Hand auf «Abgeschlossen», «In Bearbeitung» oder «Beim Lieferanten bestellt»
	 * schon vor dem Speichern zurücknehmen, ohne Statuswechsel-Aktionen (keine Abschlussmail), wie Snippet 234.
	 */
	public static function guard_save( $order ) {
		if ( ! $order instanceof WC_Order || ! $order->get_id() ) {
			return;
		}
		$changes = $order->get_changes();
		if ( ! isset( $changes['status'] ) || ! in_array( $changes['status'], self::guarded_targets(), true ) ) {
			return;
		}
		$data = $order->get_data();
		if ( self::ST_MISSING !== ( $data['status'] ?? '' ) || ! self::needs_hold( $order ) || ! self::by_hand() ) {
			return;
		}
		$to = $changes['status'];
		$order->set_status( self::ST_MISSING );
		\Closure::bind( function () {
			$this->status_transition = false;
		}, $order, WC_Order::class )();
		$order->add_order_note( sprintf( 'Status «%s» nicht gesetzt: Dokumente noch nicht geprüft. Zuerst in bexio prüfen und «Dokumente geprüft» wählen.', wc_get_order_status_name( $to ) ) );
		set_transient( 'akd_guard_' . get_current_user_id(), $order->get_order_number(), 60 );
	}

	/** Bestellung auf «Dokumente fehlen» setzen und Prüfung einplanen. */
	public static function hold( WC_Order $order, $prev ) {
		$order->update_meta_data( self::META_PREV, $prev );
		$r = $order->get_meta( AKD_Check::META_RESULT );
		if ( ! is_array( $r ) || empty( $r['status'] ) ) {
			// Snippet 234 sperrt «Beim Lieferanten bestellt», solange die Prüfung nicht grün ist (Ivo B2).
			$order->update_meta_data( AKD_Check::META_RESULT, array( 'time' => time(), 'contact' => 0, 'status' => 'warten', 'note' => 'Prüfung eingeplant.', 'docs' => array(), 'missing' => array() ) );
		}
		$order->save();
		$order->update_status( self::ST_MISSING, 'Kundendokumente noch nicht geprüft: Versand und Übergabe gesperrt, bis «Dokumente geprüft» gesetzt ist.' );
		AKD_Check::queue( $order->get_id() );
	}

	public static function admin_notice() {
		$n = get_transient( 'akd_guard_' . get_current_user_id() );
		if ( $n ) {
			delete_transient( 'akd_guard_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( 'Bestellung %s: Status nicht geändert, die Dokumente sind noch nicht geprüft. Zuerst in bexio prüfen und «Dokumente geprüft» setzen.', $n ) ) . '</p></div>';
		}
	}

	/** «Dokumente geprüft»: merken, wer und wann, Prüfung auf grün, alten Status wiederherstellen. */
	public static function on_checked( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$user = wp_get_current_user();
		$who  = $user && $user->exists() ? $user->display_name : 'System';
		$order->update_meta_data( self::META_CHECKED, array( 'user' => $who, 'user_id' => get_current_user_id(), 'time' => time() ) );
		$r = $order->get_meta( AKD_Check::META_RESULT );
		$r = is_array( $r ) ? $r : array();
		$r['status']  = AKD_Docs::OK;
		$r['checked'] = array( 'user' => $who, 'time' => time() );
		$r['note']    = trim( 'Dokumente von Hand geprüft durch ' . $who . ' am ' . wp_date( 'd.m.Y H:i' ) . '.' );
		$order->update_meta_data( AKD_Check::META_RESULT, $r );
		$prev = (string) $order->get_meta( self::META_PREV );
		$prev = ( $prev && ! in_array( $prev, array( self::ST_MISSING, self::ST_CHECKED ), true ) ) ? $prev : 'processing';
		$order->delete_meta_data( self::META_PREV );
		$order->save();
		$order->update_status( $prev, 'Dokumente geprüft durch ' . $who . '. Bestellung zurück im Status vorher.' );
	}

	/* ---------------------------------------------------------------- Regeln */

	/**
	 * Regel je Erwerbsbedingung (Begriff im Shop): Term-ID => Art. Julia 14.12.2026.
	 * Arten: ausweis, wes (WES oder Ausnahmebewilligung), ausnahme (nur Ausnahmebewilligung), straf, munition, hinweis, keine.
	 */
	public static function term_rules() {
		return (array) apply_filters( 'akd_term_rules', array(
			272   => 'ausweis',
			617   => 'wes',
			649   => 'ausnahme',
			10794 => 'ausnahme',
			658   => 'ausnahme',
			271   => 'straf',
			11629 => 'munition',
			11242 => 'hinweis',
			12234 => 'keine',
		) );
	}

	/** Art eines Begriffs (ID, sonst nach Name, damit es auch in Testumgebungen mit anderen IDs geht). */
	public static function term_kind( WP_Term $t ) {
		$rules = self::term_rules();
		if ( isset( $rules[ $t->term_id ] ) ) {
			return $rules[ $t->term_id ];
		}
		$n = strtolower( remove_accents( $t->name ) );
		if ( false !== strpos( $n, 'behorde' ) ) {
			return 'keine';
		}
		if ( preg_match( '/jagdschein|polizei|feuerwaffenpass|eines davon/', $n ) ) {
			return 'munition';
		}
		if ( false !== strpos( $n, 'vertrag' ) ) {
			return 'hinweis';
		}
		if ( preg_match( '/ausn|ausnahme/', $n ) ) {
			return 'ausnahme';
		}
		if ( false !== strpos( $n, 'strafregister' ) ) {
			return 'straf';
		}
		if ( preg_match( '/\bwes\b|waffenerwerb/', $n ) ) {
			return 'wes';
		}
		if ( preg_match( '/ausweis/', $n ) ) {
			return 'ausweis';
		}
		return 'hinweis';
	}

	/** Produkt-IDs im Warenkorb. */
	public static function cart_product_ids() {
		$ids = array();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$ids[] = array_values( array_filter( array( (int) ( $item['product_id'] ?? 0 ), (int) ( $item['variation_id'] ?? 0 ) ) ) );
			}
		}
		return $ids;
	}

	/**
	 * Was der Warenkorb verlangt.
	 *
	 * @param array $groups Liste je Position: Produkt-IDs.
	 * @return array relevant, hint (schriftlicher Vertrag), groups: ausweis => types, nachweis => [types, label]
	 */
	public static function requirements( array $groups ) {
		$tax   = apply_filters( 'akd_taxonomy', AKD_Check::TAXONOMY );
		$kinds = array();
		foreach ( $groups as $pids ) {
			foreach ( $pids as $pid ) {
				$terms = get_the_terms( $pid, $tax );
				if ( $terms && ! is_wp_error( $terms ) ) {
					foreach ( $terms as $t ) {
						$kinds[ self::term_kind( $t ) ] = true;
					}
					break;
				}
			}
		}
		// 1.9.5 (Pascal 22.12.): Den Waffenerwerbsschein für eine Waffe lädt niemand hoch, er kommt im Original per Post
		// oder wird im Laden abgegeben. Die Ausnahmebewilligung bleibt eine Kopie (Pascal 06.12.).
		$out = array( 'relevant' => false, 'hint' => isset( $kinds['hinweis'] ), 'groups' => array(), 'ammo' => false, 'wes_post' => isset( $kinds['wes'] ), 'ausnahme' => isset( $kinds['ausnahme'] ), 'straf' => isset( $kinds['straf'] ) && ! isset( $kinds['ausnahme'] ) && ! isset( $kinds['wes'] ), 'straf_too' => isset( $kinds['straf'] ) && isset( $kinds['ausnahme'] ) && ! isset( $kinds['wes'] ), 'straf_by_wes' => isset( $kinds['straf'] ) && isset( $kinds['wes'] ), 'ammo_covered' => isset( $kinds['munition'] ) && ( isset( $kinds['wes'] ) || isset( $kinds['ausnahme'] ) ) );
		$proof = null;
		if ( isset( $kinds['ausnahme'] ) ) {
			$proof = array( array( 'ausnahme' ), 'Ausnahmebewilligung (nicht älter als 2 Jahre)' );
		} elseif ( isset( $kinds['wes'] ) ) {
			$proof = null; // Original per Post, deckt auch Munition im gleichen Warenkorb (Vorschlag an Julia 22.12.).
		} elseif ( isset( $kinds['straf'] ) ) {
			// 1.9.7 (Julia 22.12.): automatisch zählt nur ein Strafregisterauszug von höchstens 3 Monaten.
			$proof = array( array( 'strafregister' ), 'Strafregisterauszug (nicht älter als 3 Monate)' );
		} elseif ( isset( $kinds['munition'] ) ) {
			$proof = array( array( 'wes', 'ausnahme', 'strafregister', 'jagd', 'dienst', 'efp' ), 'eines davon: Waffenerwerbsschein, Ausnahmebewilligung, Strafregisterauszug (max. 3 Monate), Jagdschein, Dienstausweis Polizei/BAZG oder Europäischer Feuerwaffenpass' );
			$out['ammo'] = true;
		}
		if ( $proof || isset( $kinds['ausweis'] ) || $out['wes_post'] ) {
			$out['relevant']           = true;
			$out['groups']['ausweis']  = array( array( 'ausweis', 'auslaender' ), 'Pass, Identitätskarte oder Ausländerausweis (gültig, Vorder- und Rückseite)' );
		}
		if ( $proof ) {
			$out['groups']['nachweis'] = $proof;
		}
		// 1.9.8 (Julia 22.12., Ivo H19): Strafregister-Artikel mit Sammler-/Sportschützenwaffe: Auszug zusätzlich,
		// entfällt, wenn die Ausnahmebewilligung höchstens 3 Monate alt ist.
		if ( $out['straf_too'] ) {
			$out['groups']['straf'] = array( array( 'strafregister' ), 'Strafregisterauszug (nicht älter als 3 Monate). Entfällt, wenn deine Ausnahmebewilligung nicht älter als 3 Monate ist.' );
		}
		return $out;
	}

	/**
	 * Stand für den aktuellen Kunden: welche Gruppen fehlen noch.
	 *
	 * @return array req, ok (grün), open (fehlende Gruppen), pending (Uploads in der Sitzung)
	 */
	public static function state() {
		$req     = self::requirements( self::cart_product_ids() );
		$pending = self::pending();
		$have    = array();
		$ok      = false;
		if ( $req['relevant'] && is_user_logged_in() ) {
			$st = AKD_Account::status( get_current_user_id(), $req['ammo'], self::need( $req ) );
			// 1.9.5: Bei Waffen mit WES-Pflicht nie vorab grün, das Original zu dieser Bestellung muss erst geprüft sein (Julia 22.12.).
			$ok = AKD_Docs::OK === $st['status'] && empty( $req['wes_post'] );
			if ( AKD_Docs::FEHLT !== $st['docs'][ AKD_Docs::AUSWEIS ]['status'] ) {
				$have['ausweis'] = true;
			}
			// 1.9.6 (Julia 22.12.): Bei einer Waffe mit Ausnahmebewilligung zählt nur die Bewilligung, nie WES oder Strafregister.
			$kinds = ! empty( $req['ausnahme'] ) ? array( AKD_Docs::AUSNAHME ) : ( ! empty( $req['straf'] ) ? array( AKD_Docs::STRAF ) : array( AKD_Docs::WES, AKD_Docs::AUSNAHME, AKD_Docs::STRAF ) );
			foreach ( $kinds as $k ) {
				if ( AKD_Docs::FEHLT !== $st['docs'][ $k ]['status'] ) {
					$have['nachweis'] = true;
				}
			}
			if ( $req['ammo'] ) {
				foreach ( array( AKD_Docs::JAGD, AKD_Docs::DIENST, AKD_Docs::EFP ) as $k ) {
					if ( isset( $st['docs'][ $k ] ) && AKD_Docs::FEHLT !== $st['docs'][ $k ]['status'] ) {
						$have['nachweis'] = true;
					}
				}
			}
		}
		if ( isset( $req['groups']['straf'] ) ) {
			$recent = AKD_Docs::add_months( time(), -AKD_Docs::STRAF_MONATE );
			if ( is_user_logged_in() && isset( $st['docs'] ) ) {
				if ( AKD_Docs::FEHLT !== $st['docs'][ AKD_Docs::STRAF ]['status'] ) {
					$have['straf'] = true;
				} elseif ( ! empty( $st['docs'][ AKD_Docs::AUSNAHME ]['date'] ) && $st['docs'][ AKD_Docs::AUSNAHME ]['date'] >= $recent ) {
					$have['straf'] = 'bewilligung';
				}
			}
			foreach ( $pending as $p ) {
				if ( 'ausnahme' === $p['type'] && ! empty( $p['ts'] ) && $p['ts'] >= $recent && empty( $have['straf'] ) ) {
					$have['straf'] = 'bewilligung';
				}
			}
		}
		$open = array();
		foreach ( $req['groups'] as $g => $def ) {
			if ( isset( $have[ $g ] ) ) {
				continue;
			}
			$done = false;
			foreach ( $pending as $p ) {
				if ( $p['group'] === $g ) {
					$done = true;
				}
			}
			if ( ! $done ) {
				$open[] = $g;
			}
		}
		return array( 'req' => $req, 'ok' => $ok, 'open' => $open, 'have' => $have, 'pending' => $pending, 'choice' => self::choice() );
	}

	/* ---------------------------------------------------------------- Sitzung */

	private static function session() {
		$s = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session->get( self::SESSION ) : null;
		return is_array( $s ) ? $s + array( 'files' => array(), 'choice' => 'upload' ) : array( 'files' => array(), 'choice' => 'upload' );
	}

	private static function save_session( array $s ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			if ( ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			WC()->session->set( self::SESSION, $s );
		}
	}

	/** Hochgeladene, noch nicht gesendete Dateien (nur solche, die noch da sind). */
	public static function pending() {
		return array_values( array_filter( self::session()['files'], function ( $f ) { return ! empty( $f['path'] ) && is_file( $f['path'] ); } ) );
	}

	public static function choice() {
		$c = self::session()['choice'];
		return in_array( $c, array( 'upload', 'later', 'pickup' ), true ) ? $c : 'upload';
	}

	/** Geschützter Zwischenordner (kein Zugriff von aussen, Dateien ohne Endung). */
	public static function tmp_dir() {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'akd-tmp';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		return $dir;
	}

	/** Zwischendateien älter als 6 Stunden löschen (stündlich). */
	public static function cleanup( $max_age = null ) {
		$max_age = null === $max_age ? self::TMP_HOURS * HOUR_IN_SECONDS : (int) $max_age;
		$n       = 0;
		foreach ( (array) glob( self::tmp_dir() . '/akd-*' ) as $f ) {
			if ( is_file( $f ) && filemtime( $f ) < time() - $max_age ) {
				@unlink( $f ); // phpcs:ignore
				$n++;
			}
		}
		return $n;
	}

	/* ---------------------------------------------------------------- AJAX */

	private static function json( $ok, $msg, $extra = array() ) {
		wp_send_json( array( 'ok' => $ok, 'msg' => $msg, 'html' => self::panel_inner( self::state() ) ) + $extra );
	}

	private static function check_nonce() {
		$n = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! wp_verify_nonce( $n, 'akd_co' ) ) {
			self::json( false, 'Die Seite ist abgelaufen. Bitte neu laden.' );
		}
	}

	public static function ajax_upload() {
		self::check_nonce();
		$st    = self::state();
		$group = sanitize_key( wp_unslash( $_POST['group'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $st['req']['groups'][ $group ] ) ) {
			self::json( false, 'Für diesen Warenkorb ist dieses Dokument nicht nötig.' );
		}
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore
		$v    = AKD_Upload::validate_doc(
			sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ),         // phpcs:ignore WordPress.Security.NonceVerification
			sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ),  // phpcs:ignore WordPress.Security.NonceVerification
			$file,
			sanitize_text_field( wp_unslash( $_POST['birth'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification
			array(
				'max'   => self::MAX_BYTES,
				'mimes' => array( 'pdf' => 'application/pdf', 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png' ),
				'types' => $st['req']['groups'][ $group ][0],
			)
		);
		if ( ! $v[0] ) {
			self::json( false, $v[1] );
		}
		$path = self::tmp_dir() . '/akd-' . wp_generate_password( 32, false );
		if ( ! @copy( $file['tmp_name'], $path ) ) { // phpcs:ignore
			self::json( false, 'Die Datei konnte nicht angenommen werden. Bitte nochmals versuchen.' );
		}
		$s = self::session();
		// Pro Gruppe nur die letzte Datei behalten.
		foreach ( $s['files'] as $i => $f ) {
			if ( $f['group'] === $group ) {
				@unlink( $f['path'] ); // phpcs:ignore
				unset( $s['files'][ $i ] );
			}
		}
		$types        = AKD_Upload::types();
		$s['files'][] = $v[2] + array(
			'group' => $group,
			'path'  => $path,
			'label' => $types[ $v[2]['type'] ][1] . ' (' . ( $v[2]['ts'] ? ( AKD_Upload::Q_OPTIONAL === $types[ $v[2]['type'] ][2] ? 'gültig bis' : $types[ $v[2]['type'] ][2] ) . ' ' . gmdate( 'd.m.Y', $v[2]['ts'] ) : 'ohne Datum' ) . ')',
			'time'  => time(),
		);
		$s['files']  = array_values( $s['files'] );
		$s['choice'] = 'upload';
		self::save_session( $s );
		self::json( true, $types[ $v[2]['type'] ][1] . ' bereit. Die Datei wird mit der Bestellung übermittelt.' );
	}

	public static function ajax_remove() {
		self::check_nonce();
		$group = sanitize_key( wp_unslash( $_POST['group'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$s     = self::session();
		foreach ( $s['files'] as $i => $f ) {
			if ( $f['group'] === $group ) {
				@unlink( $f['path'] ); // phpcs:ignore
				unset( $s['files'][ $i ] );
			}
		}
		$s['files'] = array_values( $s['files'] );
		self::save_session( $s );
		self::json( true, 'Datei entfernt.' );
	}

	public static function ajax_choice() {
		self::check_nonce();
		$c = sanitize_key( wp_unslash( $_POST['choice'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $c, array( 'upload', 'later', 'pickup' ), true ) ) {
			$c = 'upload';
		}
		$s           = self::session();
		$s['choice'] = $c;
		self::save_session( $s );
		self::json( true, '' );
	}

	/* ---------------------------------------------------------------- Prüfung beim Bestellen */

	/** Abholung gewählt? */
	public static function is_pickup( $methods ) {
		foreach ( (array) $methods as $m ) {
			$id = is_object( $m ) && is_callable( array( $m, 'get_method_id' ) ) ? $m->get_method_id() : (string) $m;
			if ( preg_match( '/^(local_pickup|pickup_location)/', $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fehlermeldung, wenn die Bestellung so nicht abgeschickt werden darf.
	 *
	 * @param bool $pickup Abholung gewählt.
	 * @return string Leer = in Ordnung.
	 */
	public static function error( $pickup ) {
		$st = self::state();
		if ( ! $st['req']['relevant'] || $st['ok'] ) {
			return '';
		}
		if ( 'later' === $st['choice'] ) {
			return '';
		}
		if ( 'pickup' === $st['choice'] ) {
			return $pickup ? '' : 'Die Option «Dokumente bei der Abholung zeigen» gilt nur bei Abholung im Laden. Bitte Dokumente hochladen oder «innert 30 Tagen nachreichen» wählen.';
		}
		if ( ! $st['open'] ) {
			return '';
		}
		$need = array();
		foreach ( $st['open'] as $g ) {
			$need[] = 'ausweis' === $g ? 'Ausweiskopie' : $st['req']['groups'][ $g ][1];
		}
		return 'Für diese Bestellung brauchen wir noch: ' . implode( '; ', $need ) . '. Bitte oben unter «Deine Dokumente» hochladen oder «innert 30 Tagen nachreichen» wählen.';
	}

	public static function validate_store_api( $order, $request = null ) {
		$err = self::error( self::is_pickup( $order->get_shipping_methods() ) );
		if ( $err ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'akd_documents_missing', $err, 400 ); // phpcs:ignore
		}
	}

	public static function validate_classic( $data, $errors ) {
		$err = self::error( self::is_pickup( $data['shipping_method'] ?? array() ) );
		if ( $err ) {
			$errors->add( 'akd_documents', $err );
		}
	}

	public static function order_processed_classic( $order_id, $posted = array(), $order = null ) {
		self::order_processed( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	/**
	 * Bestellung angelegt: Wahl und Prüfpflicht merken. Die Dateien bleiben im Zwischenordner und gehen erst an bexio,
	 * wenn die Bestellung bezahlt oder bestätigt ist (Ivo H7: keine Ausweiskopien von abgebrochenen Zahlungen in bexio).
	 */
	public static function order_processed( $order ) {
		if ( ! $order instanceof WC_Order || $order->get_meta( self::META_CHOICE ) ) {
			return;
		}
		$st = self::state();
		if ( ! $st['req']['relevant'] ) {
			return;
		}
		if ( $st['ok'] ) {
			$order->update_meta_data( self::META_CHOICE, 'ok' );
			$order->add_order_note( 'Checkout: Dokumente des Kunden lagen bei der Bestellung vollständig vor (Prüfung grün).' );
			$order->save();
			return;
		}
		$choice = $st['choice'];
		$files  = array();
		if ( 'upload' === $choice ) {
			foreach ( $st['pending'] as $p ) {
				$files[] = array_intersect_key( $p, array_flip( array( 'type', 'ts', 'bts', 'ext', 'path', 'label' ) ) );
			}
		} else {
			foreach ( $st['pending'] as $p ) {
				@unlink( $p['path'] ); // phpcs:ignore
			}
		}
		$labels = array( 'upload' => 'im Checkout hochgeladen', 'later' => 'reicht innert 30 Tagen nach (AGB 8.3)', 'pickup' => 'zeigt die Dokumente bei der Abholung' );
		$order->update_meta_data( self::META_CHOICE, $choice );
		$order->update_meta_data( self::META_NEED, 'yes' );
		if ( $files ) {
			$order->update_meta_data( self::META_FILES, $files );
		}
		$order->save();
		$order->add_order_note( 'Checkout Kundendokumente: Kunde ' . $labels[ $choice ] . '.'
			. ( $files ? ' ' . count( $files ) . ' Datei(en) gehen an den bexio-Posteingang, sobald die Bestellung bezahlt oder bestätigt ist.' : '' )
			. ( ! empty( $st['req']['wes_post'] ) ? ' Waffenerwerbsschein kommt im Original per Post oder im Laden.' : '' )
			. self::covered_note( $st['req'] )
			. ' Nach Zahlung Status «Dokumente fehlen», bis «Dokumente geprüft» gesetzt ist.' );
		self::save_session( array( 'files' => array(), 'choice' => 'upload' ) );
		if ( in_array( $order->get_status(), array( 'processing', 'on-hold' ), true ) ) {
			self::send_pending( $order );
		}
	}

	/** Wartende Dateien einer Bestellung an bexio senden und löschen. */
	public static function send_pending( WC_Order $order ) {
		$files = $order->get_meta( self::META_FILES );
		if ( ! is_array( $files ) || ! $files ) {
			return;
		}
		$order->delete_meta_data( self::META_FILES );
		$order->save();
		$who  = array(
			'name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'email'   => $order->get_billing_email(),
			'ref'     => 'Bestellung ' . $order->get_order_number(),
			'contact' => AKD_Check::contact_id( $order ),
		);
		$sent = array();
		$fail = array();
		foreach ( $files as $p ) {
			if ( empty( $p['path'] ) || ! is_file( $p['path'] ) ) {
				$fail[] = $p['label'] ?? 'Datei';
				continue;
			}
			$r = AKD_Upload::mail_doc( $p, $p['path'], $who );
			if ( ! $r[0] ) {
				$fail[] = $p['label'];
				continue;
			}
			$sent[] = $r[2];
			AKD_Upload::remember( $order, $r[2] );
			if ( $order->get_customer_id() ) {
				AKD_Upload::remember_for_user( $order->get_customer_id(), $r[2] );
			}
			if ( ! empty( $r[3] ) ) {
				$order->update_meta_data( AKD_Check::META_BIRTH, $r[3] );
				if ( $order->get_customer_id() ) {
					update_user_meta( $order->get_customer_id(), AKD_Check::META_BIRTH, $r[3] );
				}
			}
		}
		$note = '';
		if ( $sent ) {
			$note .= 'An den bexio-Posteingang (' . AKD_Upload::inbox() . ') gesendet: «' . implode( '», «', $sent ) . '». Bitte in bexio dem Kontakt zuordnen.';
		}
		if ( $fail ) {
			$order->update_meta_data( self::META_CHOICE, 'later' );
			$note .= ' NICHT übermittelt (Datei gelöscht, Kunde muss über den Upload-Link neu hochladen): ' . implode( ', ', $fail ) . '.';
		}
		$order->save();
		if ( $note ) {
			$order->add_order_note( trim( $note ) );
		}
	}

	/** Wartende Dateien löschen (Bestellung storniert/fehlgeschlagen). */
	public static function drop_pending( WC_Order $order, $note ) {
		$files = $order->get_meta( self::META_FILES );
		if ( ! is_array( $files ) || ! $files ) {
			return;
		}
		foreach ( $files as $p ) {
			if ( ! empty( $p['path'] ) ) {
				@unlink( $p['path'] ); // phpcs:ignore
			}
		}
		$order->delete_meta_data( self::META_FILES );
		$order->save();
		$order->add_order_note( $note );
	}

	/* ---------------------------------------------------------------- Anzeige */

	public static function render_block( $content, $block = array() ) {
		$panel = self::panel();
		return $panel ? $panel . $content : $content;
	}

	public static function render_classic() {
		echo self::panel(); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** Kasten über dem Checkout. */
	public static function panel() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return '';
		}
		$st = self::state();
		if ( ! $st['req']['relevant'] ) {
			return '';
		}
		$url = WC_AJAX::get_endpoint( '%%endpoint%%' );
		return '<div id="akd-co" class="akd-co" data-url="' . esc_attr( $url ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'akd_co' ) ) . '">'
			. self::panel_inner( $st ) . '</div>' . self::assets();
	}

	/** Inhalt des Kastens (auch Antwort der AJAX-Aufrufe). */
	/** Überschrift einer Gruppe im Kasten. */
	public static function group_title( $g ) {
		$t = array( 'ausweis' => 'Ausweiskopie', 'straf' => 'Strafregisterauszug' );
		return $t[ $g ] ?? 'Nachweis';
	}

	/** Bedarf für AKD_Docs::evaluate aus requirements(). */
	public static function need( array $req ) {
		return array( 'wes_post' => ! empty( $req['wes_post'] ), 'ausnahme' => ! empty( $req['ausnahme'] ), 'straf' => ! empty( $req['straf'] ), 'straf_too' => ! empty( $req['straf_too'] ) );
	}

	/** Anforderungen einer Bestellung (wie requirements() für den Warenkorb). */
	public static function order_requirements( WC_Order $order ) {
		$groups = array();
		foreach ( $order->get_items() as $item ) {
			if ( is_callable( array( $item, 'get_product_id' ) ) ) {
				$groups[] = array_values( array_filter( array( (int) $item->get_product_id(), (int) $item->get_variation_id() ) ) );
			}
		}
		return self::requirements( $groups );
	}

	/** Julias Bedingungen (22.12.) für Munition, die durch WES/Ausnahmebewilligung der Waffe gedeckt ist. */
	public static function covered_note( array $req ) {
		$extra = '';
		if ( ! empty( $req['straf_by_wes'] ) ) {
			$extra .= ' Strafregister-Artikel im Warenkorb ist durch den neuen WES gedeckt (Julia 22.12.): bei der Prüfung bestätigen, dass der WES höchstens 6 Monate alt ist und auf die Käuferin oder den Käufer lautet.';
		}
		if ( ! empty( $req['straf_too'] ) ) {
			$extra .= ' Strafregister-Artikel im Warenkorb: Strafregisterauszug (max. 3 Monate) nötig, ausser die Ausnahmebewilligung ist höchstens 3 Monate alt (Julia 22.12.).';
		}
		if ( empty( $req['ammo_covered'] ) ) {
			return $extra;
		}
		return $extra . ' Munition im Warenkorb ist durch ' . ( ! empty( $req['wes_post'] ) ? 'den WES' : 'die Ausnahmebewilligung' ) . ' der Waffe gedeckt (Julia 22.12.): erst nach der Prüfung versenden, auch bei Teilversand; fällt die Waffe weg, braucht die Munition einen eigenen Nachweis. Bei der Prüfung vermerken, z.B. «Munition gedeckt durch ' . ( ! empty( $req['wes_post'] ) ? 'WES' : 'Ausnahmebewilligung' ) . ' der Waffe».';
	}

	/** Hinweis: Waffenerwerbsschein im Original (Adresse aus den WooCommerce-Einstellungen). */
	public static function wes_post_text() {
		$addr = trim( implode( ', ', array_filter( array(
			'Armatum GmbH',
			get_option( 'woocommerce_store_address', '' ),
			trim( get_option( 'woocommerce_store_postcode', '' ) . ' ' . get_option( 'woocommerce_store_city', '' ) ),
		) ) ) );
		return (string) apply_filters( 'akd_wes_post_text', 'Bitte schick uns den Waffenerwerbsschein im Original per Post (' . $addr . ') oder gib ihn im Laden ab. Hochladen musst du ihn nicht.' );
	}

	/** Verlangt eine Bestellung einen Waffenerwerbsschein im Original? */
	public static function order_wes_post( WC_Order $order ) {
		return ! empty( self::order_requirements( $order )['wes_post'] );
	}

	public static function panel_inner( array $st ) {
		if ( ! $st['req']['relevant'] ) {
			return '';
		}
		$h = '<h3>Deine Dokumente</h3>';
		if ( $st['ok'] ) {
			$h .= '<p class="akd-ok">Deine Dokumente liegen vor. Du musst nichts hochladen.</p>';
			if ( $st['req']['hint'] ) {
				$h .= '<p class="akd-small">Den schriftlichen Vertrag senden wir dir zu.</p>';
			}
			return $h;
		}
		$todo = array_diff( array_keys( $st['req']['groups'] ), array_keys( $st['have'] ) );
		$h   .= $todo
			? '<p>Für einige Artikel in deinem Warenkorb verlangt das Waffengesetz Dokumente. Lade sie hier hoch, dann können wir schneller liefern.</p>'
			: '<p>Für einige Artikel in deinem Warenkorb verlangt das Waffengesetz Dokumente.</p>';
		if ( $st['req']['hint'] ) {
			$h .= '<p class="akd-small">Den schriftlichen Vertrag senden wir dir zu.</p>';
		}
		if ( ! empty( $st['req']['wes_post'] ) ) {
			$h .= '<div class="akd-row akd-post"><strong>Waffenerwerbsschein:</strong> ' . esc_html( self::wes_post_text() ) . '</div>';
		}
		if ( ! $todo ) {
			foreach ( $st['req']['groups'] as $g => $def ) {
				$h .= '<div class="akd-row akd-done"><strong>' . self::group_title( $g ) . ':</strong> ' . ( 'bewilligung' === ( $st['have'][ $g ] ?? '' ) ? 'nicht nötig, deine Ausnahmebewilligung ist nicht älter als 3 Monate.' : 'liegt uns bereits vor.' ) . '</div>';
			}
			return $h;
		}
		$c   = $st['choice'];
		$h  .= '<div class="akd-choice">'
			. '<label><input type="radio" name="akd_choice" value="upload"' . checked( 'upload', $c, false ) . '> Dokumente jetzt hochladen</label>'
			. '<label><input type="radio" name="akd_choice" value="later"' . checked( 'later', $c, false ) . '> Ich reiche die Dokumente innert 30 Tagen nach (AGB 8.3)</label>'
			. '<label><input type="radio" name="akd_choice" value="pickup"' . checked( 'pickup', $c, false ) . '> Ich zeige die Dokumente bei der Abholung im Laden (nur bei Abholung)</label>'
			. '</div>';
		if ( 'upload' === $c ) {
			$types = AKD_Upload::types();
			foreach ( $st['req']['groups'] as $g => $def ) {
				$title = self::group_title( $g );
				if ( isset( $st['have'][ $g ] ) ) {
					$h .= '<div class="akd-row akd-done"><strong>' . esc_html( $title ) . ':</strong> ' . ( 'bewilligung' === $st['have'][ $g ] ? 'nicht nötig, deine Ausnahmebewilligung ist nicht älter als 3 Monate.' : 'liegt uns bereits vor.' ) . '</div>';
					continue;
				}
				$p = null;
				foreach ( $st['pending'] as $x ) {
					if ( $x['group'] === $g ) {
						$p = $x;
					}
				}
				if ( $p ) {
					$h .= '<div class="akd-row akd-done"><strong>' . esc_html( $title ) . ':</strong> ✓ ' . esc_html( $p['label'] ) . ' <button type="button" class="akd-remove" data-group="' . esc_attr( $g ) . '">ändern</button></div>';
					continue;
				}
				$opts = count( $def[0] ) > 1 ? '<option value="">Art wählen</option>' : '';
				foreach ( $def[0] as $t ) {
					$opts .= '<option value="' . esc_attr( $t ) . '" data-q="' . esc_attr( $types[ $t ][2] ) . '">' . esc_html( $types[ $t ][1] ) . '</option>';
				}
				$h .= '<fieldset class="akd-row" data-group="' . esc_attr( $g ) . '"><legend>' . esc_html( $title ) . '</legend>'
					. '<p class="akd-small">' . esc_html( $def[1] ) . '</p>'
					. '<label>Art<select class="akd-type">' . $opts . '</select></label>'
					. '<label class="akd-birth" style="display:none">Geburtsdatum (TT.MM.JJJJ)<input type="text" class="akd-b" inputmode="decimal" autocomplete="off" placeholder="07.07.1975"></label>'
					. '<label><span class="akd-q">Datum</span> (TT.MM.JJJJ)<input type="text" class="akd-d" inputmode="decimal" autocomplete="off" placeholder="31.05.2031"></label>'
					. '<label>Datei (PDF, JPG oder PNG, max. 10 MB)<input type="file" class="akd-f" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></label>'
					. '<button type="button" class="akd-send">Hochladen</button><p class="akd-msg" role="status"></p></fieldset>';
			}
		} elseif ( 'later' === $c ) {
			$h .= '<p class="akd-small">Nach der Bestellung erhältst du einen Link zum Hochladen. Wir versenden die Ware, sobald wir die Dokumente geprüft haben.</p>';
		} else {
			$h .= '<p class="akd-small">Bitte bring die Originale zur Abholung mit. Wir scannen sie bei der Übergabe.</p>';
		}
		$h .= '<p class="akd-small">Die Dateien gehen direkt an unsere Buchhaltung (bexio) und werden auf der Webseite nicht gespeichert.</p>';
		return $h;
	}

	private static function assets() {
		$css = '.akd-co{border:2px solid #556b2f;border-radius:6px;padding:16px 18px;margin:0 0 24px;background:#fafaf7;font-family:Arial,sans-serif}'
			. '.akd-co h3{margin:0 0 8px;font-size:18px}.akd-co label{display:block;margin:6px 0;font-size:14px}'
			. '.akd-co select,.akd-co input[type=text],.akd-co input[type=file]{display:block;width:100%;max-width:420px;box-sizing:border-box;margin-top:3px;padding:8px;font-size:16px}'
			. '.akd-row{border:1px solid #ddd;border-radius:6px;padding:8px 12px;margin:10px 0;background:#fff}.akd-done{background:#eef5e6}.akd-post{background:#fdf8e6}'
			. '.akd-co button{background:#556b2f;color:#fff;border:0;border-radius:4px;padding:8px 16px;cursor:pointer;margin-top:6px}.akd-co .akd-remove{background:none;color:#556b2f;text-decoration:underline;padding:0 4px}'
			. '.akd-small{font-size:13px;color:#555;margin:4px 0}.akd-ok{color:#2f5d0a;font-weight:bold}.akd-msg.err{color:#a00}.akd-msg.ok{color:#2f5d0a}.akd-choice label{font-weight:normal}';
		$js = <<<'JS'
(function(){var box=document.getElementById('akd-co');if(!box)return;
function ep(n){return box.dataset.url.replace('%%endpoint%%',n);}
function init(){box.querySelectorAll('.akd-type').forEach(function(s){var f=function(){var o=s.options[s.selectedIndex],q=(o&&o.dataset.q)||'Datum',r=s.closest('fieldset');r.querySelector('.akd-q').textContent=q.charAt(0).toUpperCase()+q.slice(1);r.querySelector('.akd-birth').style.display=(q==='gültig bis')?'block':'none';};s.onchange=f;f();});}
function post(n,fd,msg){fd.append('nonce',box.dataset.nonce);if(msg){msg.className='akd-msg';msg.textContent='Wird übertragen …';}
return fetch(ep(n),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){if(!j.ok&&msg){msg.className='akd-msg err';msg.textContent=j.msg;return;}box.innerHTML=j.html;init();if(j.msg){var m=box.querySelector('h3');var p=document.createElement('p');p.className='akd-msg ok';p.textContent=j.msg;m.after(p);}}).catch(function(){if(msg){msg.className='akd-msg err';msg.textContent='Verbindung unterbrochen. Bitte nochmals versuchen.';}});}
box.addEventListener('change',function(e){if(e.target.name==='akd_choice'){var fd=new FormData();fd.append('choice',e.target.value);post('akd_co_choice',fd);}});
box.addEventListener('click',function(e){var b=e.target;if(b.classList.contains('akd-send')){var r=b.closest('fieldset'),f=r.querySelector('.akd-f'),msg=r.querySelector('.akd-msg');if(!f.files.length){msg.className='akd-msg err';msg.textContent='Bitte eine Datei wählen.';return;}
var fd=new FormData();fd.append('group',r.dataset.group);fd.append('type',r.querySelector('.akd-type').value);fd.append('date',r.querySelector('.akd-d').value);fd.append('birth',r.querySelector('.akd-b').value);fd.append('file',f.files[0]);post('akd_co_upload',fd,msg);}
if(b.classList.contains('akd-remove')){var fd2=new FormData();fd2.append('group',b.dataset.group);post('akd_co_remove',fd2);}});
init();})();
JS;
		return '<style>' . $css . '</style><script>' . $js . '</script>';
	}
}
