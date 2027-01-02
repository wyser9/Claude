<?php
defined( 'ABSPATH' ) || exit;

/**
 * Täglicher Lagerabgleich bexio -> WooCommerce (bexio führt das Lager).
 *
 * Für jeden bexio-Lagerartikel wird das WooCommerce-Produkt mit gleicher SKU (bzw. bereits verknüpfter
 * Artikel-ID) gesucht:
 *  - Produkt nicht vorhanden      -> nichts tun
 *  - Bestand > 0                  -> "Vorrätig" (instock)
 *  - Bestand <= 0                 -> "Lieferrückstand" (onbackorder), Occasionen "Nicht vorrätig" (outofstock)
 *
 * Bei Produkten mit aktivierter Lagerverwaltung in WooCommerce wird zusätzlich die Menge übernommen
 * und Lieferrückstand erlaubt, da WooCommerce den Status dort aus der Menge berechnet.
 */
class BWS_Stock_Import {

	const HOOK         = 'bws_import_stock';
	const OPTION_LAST  = 'bws_stock_import_last';
	const OPTION_SCHED = 'bws_stock_import_scheduled';
	const OPTION_STATE = 'bws_stock_import_state';
	/** Sets mit Teil, das in bexio fehlt oder kein Lagerartikel ist: Set-SKU => Meldung (Admin-Hinweis + Tagesprüfung). */
	const OPTION_SET_PROBLEMS = 'bws_set_problems';
	const HOOK_STEP    = 'bws_import_stock_step';
	const PAGE         = 500;
	const OPTION_TIGHT = 'bws_stock_import_tight';
	const MAX_TIGHT    = 5;
	const STEP_SECONDS = 15; // Server bricht nach 30 s ab (gezählt ab Beginn des Aufrufs).
	const LOCK         = 'bws_stock_import_lock';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_job' ) );
		add_action( self::HOOK_STEP, array( __CLASS__, 'run_step' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_schedule' ) );
		add_action( 'admin_notices', array( __CLASS__, 'set_notice' ) );
	}

	/**
	 * Admin-Hinweis für Sets, deren Bestand nicht berechnet werden kann (Ivo R1).
	 */
	public static function set_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$problems = get_option( self::OPTION_SET_PROBLEMS, array() );
		if ( ! $problems || ! is_array( $problems ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>bexio Sync – Sets ohne Bestandsberechnung:</strong></p><ul>';
		foreach ( array_slice( $problems, 0, 20 ) as $msg ) {
			echo '<li>' . esc_html( $msg ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Set-Problem merken bzw. löschen.
	 *
	 * @param int         $sku Produkt-ID des Sets (Ivo N2: nicht die SKU).
	 * @param string|null $msg Meldung oder null = in Ordnung.
	 */
	private static function set_problem( $sku, $msg ) {
		$sku = (int) $sku;
		$problems = get_option( self::OPTION_SET_PROBLEMS, array() );
		$problems = is_array( $problems ) ? $problems : array();
		if ( null === $msg ) {
			if ( ! isset( $problems[ $sku ] ) ) {
				return;
			}
			unset( $problems[ $sku ] );
		} else {
			$problems[ $sku ] = $msg;
		}
		update_option( self::OPTION_SET_PROBLEMS, $problems, false );
	}

	/**
	 * Plant den täglichen Import ein bzw. entfernt ihn, passend zu den Einstellungen.
	 */
	public static function ensure_schedule() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$wanted = ( 'from_bexio' === BWS_Settings::stock_mode() && BWS_Settings::get( 'api_token' ) )
			? self::normalize_time( BWS_Settings::get( 'stock_import_time' ) )
			: '';

		$scheduled = as_next_scheduled_action( self::HOOK, array(), BWS_AS_GROUP );
		if ( $scheduled && get_option( self::OPTION_SCHED ) === $wanted ) {
			return;
		}

		as_unschedule_all_actions( self::HOOK, array(), BWS_AS_GROUP );
		update_option( self::OPTION_SCHED, $wanted, false );

		if ( '' !== $wanted ) {
			as_schedule_recurring_action( self::next_run( $wanted ), DAY_IN_SECONDS, self::HOOK, array(), BWS_AS_GROUP );
		}
	}

	/**
	 * Uhrzeit "HH:MM" bereinigen.
	 *
	 * @param string $time Eingabe.
	 * @return string
	 */
	public static function normalize_time( $time ) {
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $time ), $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
			return sprintf( '%02d:%02d', $m[1], $m[2] );
		}
		return '03:00';
	}

	/**
	 * Nächster Ausführungszeitpunkt (Zeitzone der Website).
	 *
	 * @param string $time "HH:MM".
	 * @return int Unix-Timestamp.
	 */
	private static function next_run( $time ) {
		list( $h, $m ) = array_map( 'intval', explode( ':', $time ) );
		$next = new DateTime( 'now', wp_timezone() );
		$next->setTime( $h, $m, 0 );
		if ( $next->getTimestamp() <= time() ) {
			$next->modify( '+1 day' );
		}
		return $next->getTimestamp();
	}

	/**
	 * Hintergrund-Job (täglich bzw. Knopf): startet den Import in Etappen.
	 */
	public static function run_job() {
		if ( 'from_bexio' !== BWS_Settings::stock_mode() ) {
			return;
		}
		self::start();
	}

	/**
	 * Startet einen Import in Etappen (jede Etappe bleibt deutlich unter dem PHP-Zeitlimit des Servers).
	 */
	public static function start() {
		delete_option( self::OPTION_TIGHT );
		update_option(
			self::OPTION_STATE,
			array(
				'phase'    => 'fetch',
				'offset'   => 0,
				'cursor'   => 0,
				'articles' => array(),
				'handled'  => array(),
				'stats'    => self::empty_stats(),
			),
			false
		);
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			delete_transient( self::LOCK );
			as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
			as_enqueue_async_action( self::HOOK_STEP, array(), BWS_AS_GROUP );
		} else {
			while ( self::step( PHP_INT_MAX ) ) {
				continue;
			}
		}
	}

	/**
	 * Eine Etappe; plant die nächste ein, solange noch Arbeit übrig ist.
	 *
	 * @throws BWS_Exception Damit der Action Scheduler die Etappe als fehlgeschlagen markiert.
	 */
	public static function run_step() {
		if ( get_transient( self::LOCK ) ) {
			return; // Eine Etappe läuft bereits; die Ersatz-Etappe ist eingeplant.
		}
		// Ersatz-Etappe, falls dieser Aufruf vom Server abgebrochen wird: macht beim gespeicherten Stand weiter.
		as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
		as_schedule_single_action( time() + 2 * MINUTE_IN_SECONDS, self::HOOK_STEP, array(), BWS_AS_GROUP );

		if ( BWS_Util::deadline( self::STEP_SECONDS ) - time() < 5 ) {
			return; // Kaum Zeit übrig in diesem Aufruf – die Ersatz-Etappe übernimmt.
		}
		if ( BWS_Util::memory_tight() ) {
			// Ivo N2: Speicher schon beim Start knapp. Ersatz-Etappe versuchen, nach 5 Versuchen abbrechen und melden.
			$tries = (int) get_option( self::OPTION_TIGHT, 0 ) + 1;
			if ( $tries >= self::MAX_TIGHT ) {
				delete_option( self::OPTION_TIGHT );
				delete_option( self::OPTION_STATE );
				as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
				$msg = sprintf( 'Lagerimport abgebrochen: Speicher schon beim Start der Etappe über 75 %% (%d MB von %s), %d Versuche.', (int) ( memory_get_usage( true ) / 1048576 ), ini_get( 'memory_limit' ), $tries );
				bws_log( 'error', $msg );
				update_option( self::OPTION_LAST, array( 'time' => time(), 'error' => $msg ), false );
				return;
			}
			update_option( self::OPTION_TIGHT, $tries, false );
			bws_log( 'warning', sprintf( 'Lagerimport: Speicher beim Start der Etappe knapp (%d MB von %s), Versuch %d von %d in 2 Minuten.', (int) ( memory_get_usage( true ) / 1048576 ), ini_get( 'memory_limit' ), $tries, self::MAX_TIGHT ) );
			return;
		}
		delete_option( self::OPTION_TIGHT );
		set_transient( self::LOCK, 1, 90 );
		try {
			$more = self::step( self::STEP_SECONDS );
		} catch ( BWS_Exception $e ) {
			delete_transient( self::LOCK );
			as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
			bws_log( 'error', 'Lagerimport aus bexio fehlgeschlagen: ' . $e->getMessage() );
			update_option( self::OPTION_LAST, array( 'time' => time(), 'error' => $e->getMessage() ), false );
			delete_option( self::OPTION_STATE );
			throw $e;
		}
		delete_transient( self::LOCK );
		as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
		if ( $more && BWS_Util::memory_tight() ) {
			// Ivo B2: im selben PHP-Prozess schaffte jede weitere Etappe nur noch 1 Artikel. In 1 Minute, also in neuem Prozess, weiter.
			as_schedule_single_action( time() + MINUTE_IN_SECONDS, self::HOOK_STEP, array(), BWS_AS_GROUP );
		} elseif ( $more ) {
			as_enqueue_async_action( self::HOOK_STEP, array(), BWS_AS_GROUP );
		}
	}

	/**
	 * Arbeitet höchstens $budget Sekunden am gespeicherten Import weiter.
	 *
	 * @param int $budget Sekunden.
	 * @return bool Ob noch Arbeit übrig ist.
	 */
	public static function step( $budget ) {
		$state = get_option( self::OPTION_STATE );
		if ( ! is_array( $state ) ) {
			return false;
		}
		$until = BWS_Util::deadline( $budget );

		if ( 'fetch' === $state['phase'] ) {
			do {
				$page = BWS_Client::instance()->get( '2.0/article', array( 'limit' => self::PAGE, 'offset' => $state['offset'] ) );
				$page = is_array( $page ) ? $page : array();
				foreach ( $page as $article ) {
					$state['articles'][] = self::compact( $article );
				}
				$state['offset'] += self::PAGE;
			} while ( count( $page ) === self::PAGE && $state['offset'] < 20000 && time() < $until );

			if ( count( $page ) === self::PAGE && $state['offset'] < 20000 ) {
				update_option( self::OPTION_STATE, $state, false );
				return true;
			}
			$state['phase']             = 'process';
			$state['stats']['articles'] = count( $state['articles'] );
		}

		$field = self::field();
		$ctx   = array(
			'field'      => $field,
			'by_id'      => BWS_Product_Sync::products_by_article_id(),
			'ids'        => array_flip( array_map( 'intval', array_column( $state['articles'], 'id' ) ) ),
			'serials'    => self::serial_stock( $state['articles'], $field ),
			'serial_cat' => self::serial_category_ids(),
		);

		BWS_Product_Sync::$suspended = true;
		try {
			$total = count( $state['articles'] );
			while ( $state['cursor'] < $total ) {
				self::process_article( $state['articles'][ $state['cursor'] ], $ctx, $state['stats'], $state['handled'] );
				$state['cursor']++;
				if ( 0 === $state['cursor'] % 100 ) {
					BWS_Util::free_memory();
				}
				if ( ( time() >= $until || BWS_Util::memory_tight() ) && $state['cursor'] < $total ) {
					update_option( self::OPTION_STATE, $state, false );
					return true;
				}
			}
			// Restliche Seriennummer-Waffen und Bündel laden nochmals viele Produkte: bei knappem Speicher in frischer Etappe.
			if ( empty( $state['tail'] ) && BWS_Util::memory_tight() ) {
				$state['tail'] = true;
				update_option( self::OPTION_STATE, $state, false );
				return true;
			}
			$state['tail'] = true;
			BWS_Util::free_memory();
			// Zeit- und Speicherbudget auch im Schlussteil (Ivo B3: 47–51 s bei 30 s Servergrenze); weiter bei tail_pos.
			$pos = (int) ( $state['tail_pos'] ?? 0 );
			$fin = self::process_leftover_serials( $ctx, $state['stats'], $state['handled'], $pos, $until );
			$state['tail_pos'] = $pos;
			if ( ! $fin ) {
				update_option( self::OPTION_STATE, $state, false );
				return true;
			}
			BWS_Util::free_memory();
			// Bündel ebenfalls mit Budget (Ivo N1: 401 Bündel = 47–54 s).
			$bpos = (int) ( $state['bundle_pos'] ?? 0 );
			$fin  = self::process_bundles( $state['articles'], $ctx, $state['stats'], $bpos, $until );
			$state['bundle_pos'] = $bpos;
			if ( ! $fin ) {
				update_option( self::OPTION_STATE, $state, false );
				return true;
			}
		} finally {
			BWS_Product_Sync::$suspended = false;
		}

		delete_option( self::OPTION_STATE );
		self::finish( $state['stats'] );
		return false;
	}

	/**
	 * Holt alle Artikel aus bexio und setzt den Lagerstatus in WooCommerce (in einem Durchgang, z.B. WP-CLI).
	 *
	 * @return array Zusammenfassung.
	 */
	public static function run() {
		$articles = array_map( array( __CLASS__, 'compact' ), BWS_Client::instance()->get_all( '2.0/article' ) );
		$field    = self::field();
		$ctx      = array(
			'field'      => $field,
			'by_id'      => BWS_Product_Sync::products_by_article_id(),
			'ids'        => array_flip( array_map( 'intval', array_column( $articles, 'id' ) ) ),
			'serials'    => self::serial_stock( $articles, $field ),
			'serial_cat' => self::serial_category_ids(),
		);
		$handled           = array();
		$stats             = self::empty_stats();
		$stats['articles'] = count( $articles );

		BWS_Product_Sync::$suspended = true;
		try {
			foreach ( $articles as $article ) {
				self::process_article( $article, $ctx, $stats, $handled );
			}
			$pos = 0;
			self::process_leftover_serials( $ctx, $stats, $handled, $pos, 0 );
			self::process_bundles( $articles, $ctx, $stats );
		} finally {
			BWS_Product_Sync::$suspended = false;
		}

		self::finish( $stats );
		return $stats;
	}

	private static function field() {
		return 'stock_available_nr' === BWS_Settings::get( 'stock_field' ) ? 'stock_available_nr' : 'stock_nr';
	}

	private static function empty_stats() {
		return array(
			'time'      => time(),
			'articles'  => 0,
			'serial'    => 0,
			'instock'   => 0,
			'backorder' => 0,
			'unchanged' => 0,
			'not_found' => 0,
			'skipped'   => 0,
			'errors'    => 0,
		);
	}

	/**
	 * Nur die für den Import nötigen Felder (hält den gespeicherten Zwischenstand klein).
	 *
	 * @param array $article bexio-Artikel.
	 * @return array
	 */
	public static function compact( $article ) {
		$keep = array( 'id', 'intern_code', 'is_stock', 'stock_nr', 'stock_available_nr', 'deliverer_code', 'sale_price' ); // sale_price: Preisabgleich (1.16.16).
		return array_intersect_key( (array) $article, array_flip( $keep ) );
	}

	/**
	 * Verarbeitet einen bexio-Artikel.
	 *
	 * @param array $article bexio-Artikel.
	 * @param array $ctx     field, by_id, serials, serial_cat.
	 * @param array $stats   Zusammenfassung (wird ergänzt).
	 * @param array $handled Bereits behandelte Hauptartikel-Nummern (wird ergänzt).
	 */
	private static function process_article( array $article, array $ctx, array &$stats, array &$handled ) {
		$field      = $ctx['field'];
		$serials    = $ctx['serials'];
		$serial_cat = $ctx['serial_cat'];
		$code       = trim( (string) ( $article['intern_code'] ?? '' ) );
		$serial     = $serials[ $code ]['stock'] ?? 0;

		$is_stock = ! empty( $article['is_stock'] ) && isset( $article[ $field ] );
		$product  = self::find_product( $article, $ctx['by_id'], $ctx['ids'] ?? array() );
		BWS_Copy_Prices::check( $article, $product, $serials, $stats );

		// Nur Lagerartikel – bei anderen Artikeln ist der Bestand in bexio immer 0.
		// Ausnahme: Hauptartikel der Seriennummer-Kategorie (Waffen), deren Bestand aus den Kopien kommt.
		if ( ! $is_stock && ! ( $product && BWS_Product_Sync::in_category_tree( $product, $serial_cat ) ) ) {
			$stats['skipped']++;
			return;
		}
		if ( ! $product ) {
			$stats['not_found']++;
			return;
		}
		// Ausnahmen pro Produkt: Lagerimport aus (z. B. Bündel) oder Bestand aus einem Basisartikel (process_bundles).
		if ( self::excluded( $product ) || '' !== self::bundle_base( $product ) ) {
			$stats['skipped']++;
			return;
		}
		$own = empty( $article['is_stock'] ) ? 0.0 : (float) ( $article[ $field ] ?? 0 );
		if ( $serial && ! BWS_Product_Sync::in_category_tree( $product, $serial_cat ) ) {
			bws_log( 'notice', sprintf( 'Lagerimport: Artikel %s hat Kopien mit Produktcode Lieferant (%s), ist aber nicht in der Seriennummer-Kategorie – ignoriert.', $code, implode( ', ', $serials[ $code ]['codes'] ) ) );
			$serial = 0;
			if ( empty( $article['is_stock'] ) ) {
				$stats['skipped']++;
				return;
			}
		}
		$handled[ $code ] = true;
		if ( $product->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
			bws_log( 'notice', sprintf( 'Lagerimport: Artikel %s gehört zu einem %s-Produkt (#%d) – Status wird dort aus den Varianten berechnet, übersprungen.', $code, $product->get_type(), $product->get_id() ) );
			$stats['skipped']++;
			return;
		}

		try {
			$result = self::apply( $product, $own + $serial );
			$stats[ $result ]++;
			if ( $serial ) {
				$stats['serial']++;
				bws_log( 'info', sprintf( 'Lagerimport: %s (Produkt #%d) – %s Stück über Seriennummern %s.', $code, $product->get_id(), $serial, implode( ', ', $serials[ $code ]['codes'] ) ) );
			}
		} catch ( Exception $e ) {
			$stats['errors']++;
			bws_log( 'error', sprintf( 'Lagerimport: Produkt #%d (%s): %s', $product->get_id(), $code, $e->getMessage() ) );
		}
	}

	/**
	 * Hauptartikel, die in bexio nicht (mehr) existieren, aber Seriennummer-Kopien haben.
	 *
	 * @param array $ctx     Kontext.
	 * @param array $stats   Zusammenfassung.
	 * @param array $handled Bereits behandelte Hauptartikel-Nummern.
	 * @param int   $pos     Position (wird fortgeschrieben), ab der weitergearbeitet wird.
	 * @param int   $until   Zeitgrenze (0 = keine, auch keine Speichergrenze).
	 * @return bool Fertig?
	 */
	private static function process_leftover_serials( array $ctx, array &$stats, array $handled, &$pos, $until ) {
		$codes = array_keys( $ctx['serials'] );
		$total = count( $codes );
		$start = $pos;
		while ( $pos < $total ) {
			// Mindestens einen Code je Etappe, sonst bei Zeit-/Speichergrenze in der nächsten weiter.
			if ( $until && $pos > $start && ( time() >= $until || BWS_Util::memory_tight() ) ) {
				return false;
			}
			$code = $codes[ $pos ];
			$info = $ctx['serials'][ $code ];
			$pos++;
			if ( isset( $handled[ $code ] ) ) {
				continue;
			}
			$product_id = wc_get_product_id_by_sku( $code );
			$product    = $product_id ? wc_get_product( $product_id ) : null;
			if ( ! $product || $product->is_type( array( 'variable', 'grouped', 'external' ) ) || ! BWS_Product_Sync::in_category_tree( $product, $ctx['serial_cat'] ) ) {
				continue;
			}
			$result = self::apply( $product, $info['stock'] );
			$stats[ $result ]++;
			$stats['serial']++;
			if ( 0 === $stats['serial'] % 50 ) {
				BWS_Util::free_memory();
			}
		}
		return true;
	}

	/** Produkt-Meta: «yes» = Bestand nie aus bexio übernehmen. */
	const META_SKIP = '_bws_skip_stock_import';
	/** Produkt-Meta: Artikelnummer des Basisartikels; Bestand = Basisbestand / Faktor (abgerundet). */
	const META_FROM   = '_bws_stock_from';
	const META_FACTOR = '_bws_stock_factor';

	public static function excluded( WC_Product $product ) {
		return 'yes' === $product->get_meta( self::META_SKIP );
	}

	public static function bundle_base( WC_Product $product ) {
		return trim( (string) $product->get_meta( self::META_FROM ) );
	}

	/**
	 * Bündel: Bestand aus dem Basisartikel ableiten (z. B. 1000er = 50 × 20er: Basisbestand / 50).
	 *
	 * @param array $articles bexio-Artikel (kompakt).
	 * @param array $ctx      Kontext.
	 * @param array $stats    Zusammenfassung.
	 * @param int   $pos      Position (wird fortgeschrieben).
	 * @param int   $until    Zeitgrenze (0 = keine).
	 * @return bool Fertig?
	 */
	public static function process_bundles( array $articles, array $ctx, array &$stats, &$pos = 0, $until = 0 ) {
		$ids = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array( 'key' => self::META_FROM, 'value' => '', 'compare' => '!=' ),
					array( 'key' => BWS_Util::META_SET_PARTS, 'value' => '', 'compare' => '!=' ),
				),
			)
		);
		if ( ! $ids ) {
			return true;
		}
		$field = $ctx['field'];
		$stock    = array();
		$nonstock = array();
		foreach ( $articles as $article ) {
			$code = trim( (string) ( $article['intern_code'] ?? '' ) );
			if ( '' !== $code && empty( $article['is_stock'] ) && ! isset( $ctx['serials'][ $code ] ) ) {
				$nonstock[ strtoupper( $code ) ] = true;
			}
			if ( '' !== $code ) {
				$stock[ $code ] = ( empty( $article['is_stock'] ) ? 0.0 : (float) ( $article[ $field ] ?? 0 ) ) + (float) ( $ctx['serials'][ $code ]['stock'] ?? 0 );
			}
		}
		$start    = $pos;
		$stock_ci = null;
		$total = count( $ids );
		while ( $pos < $total ) {
			if ( $until && $pos > $start && ( time() >= $until || BWS_Util::memory_tight() ) ) {
				return false;
			}
			$id = $ids[ $pos ];
			$pos++;
			if ( 0 === $pos % 50 ) {
				BWS_Util::free_memory();
			}
			$product = wc_get_product( $id );
			if ( ! $product || self::excluded( $product ) ) {
				continue;
			}
			$set = BWS_Util::set_parts( $product );
			if ( $set ) {
				// Set: so viele, wie das knappste Teil hergibt (Salome 30.12.).
				// Gross-/Kleinschreibung egal (Ivo M1).
				if ( null === $stock_ci ) {
					$stock_ci = array_change_key_case( $stock, CASE_UPPER );
				}
				$can     = null;
				$missing = array();
				foreach ( $set as $sku => $per_set ) {
					$key = strtoupper( $sku );
					// Kein Lagerartikel zählt nur, wenn das Teil keine Waffe mit Seriennummer-Kopien ist (Ivo N1:
					// alle Kopien verkauft = Bestand 0, nicht «unbekannt»).
					if ( isset( $nonstock[ $key ] ) ) {
						$part_id = wc_get_product_id_by_sku( $sku );
						$part_id = $part_id ? $part_id : wc_get_product_id_by_sku( $key );
						$part    = $part_id ? wc_get_product( $part_id ) : null;
						if ( $part && BWS_Product_Sync::in_category_tree( $part, $ctx['serial_cat'] ) ) {
							unset( $nonstock[ $key ] );
						}
					}
					if ( ! isset( $stock_ci[ $key ] ) || isset( $nonstock[ $key ] ) ) {
						$missing[] = $sku . ( isset( $stock_ci[ $key ] ) ? ' (kein Lagerartikel)' : ' (nicht in bexio)' );
						continue;
					}
					$can = min( null === $can ? PHP_INT_MAX : $can, floor( $stock_ci[ $key ] / $per_set ) );
				}
				if ( $missing ) {
					// Wie beim Bündel: Bestand unverändert lassen, Warnung + Fehlerzählung (Ivo M1).
					$msg = sprintf( 'Set %s „%s“: Teil %s – Bestand unverändert. In bexio als Lagerartikel führen oder Feld _bws_set_parts korrigieren.', $product->get_sku(), wp_strip_all_tags( $product->get_name() ), implode( ', ', $missing ) );
					bws_log( 'warning', 'Lagerimport: ' . $msg );
					self::set_problem( $product->get_id(), $msg );
					$stats['errors']++;
					continue;
				}
				self::set_problem( $product->get_id(), null );
				try {
					$stats[ self::apply( $product, max( 0, (int) $can ) ) ]++;
				} catch ( Exception $e ) {
					$stats['errors']++;
					bws_log( 'error', sprintf( 'Lagerimport: Set %s: %s', $product->get_sku(), $e->getMessage() ) );
				}
				continue;
			}
			$base   = self::bundle_base( $product );
			$factor = max( 1.0, (float) str_replace( ',', '.', (string) $product->get_meta( self::META_FACTOR ) ) );
			if ( ! isset( $stock[ $base ] ) ) {
				bws_log( 'warning', sprintf( 'Lagerimport: Bündel %s – Basisartikel %s nicht in bexio gefunden, Bestand unverändert.', $product->get_sku(), $base ) );
				$stats['errors']++;
				continue;
			}
			try {
				$result = self::apply( $product, floor( $stock[ $base ] / $factor ) );
				$stats[ $result ]++;
			} catch ( Exception $e ) {
				$stats['errors']++;
				bws_log( 'error', sprintf( 'Lagerimport: Bündel %s: %s', $product->get_sku(), $e->getMessage() ) );
			}
		}
		return true;
	}

	/**
	 * Set-Hinweise aufräumen: gelöschte, ausgeschlossene oder aufgelöste Sets entfernen (Ivo N2).
	 */
	public static function prune_set_problems() {
		$problems = get_option( self::OPTION_SET_PROBLEMS, array() );
		if ( ! $problems || ! is_array( $problems ) ) {
			return;
		}
		$keep = array();
		foreach ( $problems as $id => $msg ) {
			$product = wc_get_product( (int) $id );
			if ( $product && 'trash' !== $product->get_status() && ! self::excluded( $product ) && BWS_Util::set_parts( $product ) ) {
				$keep[ (int) $id ] = $msg;
			}
		}
		if ( $keep !== $problems ) {
			update_option( self::OPTION_SET_PROBLEMS, $keep, false );
		}
	}

	private static function finish( array $stats ) {
		self::prune_set_problems();
		BWS_Copy_Prices::save_report( $stats );
		unset( $stats['prices'] );
		update_option( self::OPTION_LAST, $stats, false );
		bws_log(
			'info',
			sprintf(
				'Lagerimport aus bexio: %d Artikel, %d auf Vorrätig, %d auf Lieferrückstand, %d unverändert, %d nicht im Shop, %d übersprungen, %d Fehler.',
				$stats['articles'],
				$stats['instock'],
				$stats['backorder'],
				$stats['unchanged'],
				$stats['not_found'],
				$stats['skipped'],
				$stats['errors']
			)
		);
	}

	/**
	 * Bestand der Seriennummer-Kopien je Hauptartikel-Nummer.
	 *
	 * Eine Kopie ist ein bexio-Lagerartikel, dessen "Produktcode Lieferant" (deliverer_code) die
	 * Artikelnummer eines anderen Artikels trägt, z. B. Kopie "096-77116" mit Produktcode Lieferant
	 * "19442". Der bexio-Bestand wird nur gelesen, nie verändert.
	 *
	 * @param array  $articles bexio-Artikel.
	 * @param string $field    stock_nr | stock_available_nr.
	 * @return array<string,array{stock:float,codes:string[]}>
	 */
	public static function serial_stock( array $articles, $field ) {
		$main_codes = array();
		$by_digits  = array(); // Ohne führende Nullen => echte Artikelnummer (Excel schneidet "086099" zu "86099").
		foreach ( $articles as $article ) {
			$main = trim( (string) ( $article['intern_code'] ?? '' ) );
			$main_codes[ $main ] = true;
			if ( ctype_digit( $main ) && '0' === substr( $main, 0, 1 ) ) {
				$by_digits[ ltrim( $main, '0' ) ] = $main;
			}
		}
		$sums = array();
		foreach ( $articles as $article ) {
			$parent = trim( (string) ( $article['deliverer_code'] ?? '' ) );
			$code   = trim( (string) ( $article['intern_code'] ?? '' ) );
			$stock  = (float) ( $article[ $field ] ?? 0 );
			if ( '' === $parent || $parent === $code || empty( $article['is_stock'] ) || $stock <= 0 ) {
				continue;
			}
			// Nur zählen, wenn der Hauptartikel in bexio existiert oder es ein Shop-Produkt mit dieser SKU gibt.
			$aliases = BWS_Util::sku_aliases();
			if ( ! isset( $main_codes[ $parent ] ) && isset( $aliases[ $parent ] ) ) {
				$parent = $aliases[ $parent ]; // Frühere Artikelnummer (SKU-Umstellung).
			}
			if ( ! isset( $main_codes[ $parent ] ) && ! wc_get_product_id_by_sku( $parent ) ) {
				$fixed = self::leading_zero_match( $parent, $by_digits );
				if ( null === $fixed ) {
					continue;
				}
				$parent = $fixed;
			}
			if ( ! isset( $sums[ $parent ] ) ) {
				$sums[ $parent ] = array( 'stock' => 0.0, 'codes' => array() );
			}
			$sums[ $parent ]['stock']  += $stock;
			$sums[ $parent ]['codes'][] = $code;
			if ( ! empty( $article['id'] ) ) {
				$sums[ $parent ]['copies'][ (int) $article['id'] ] = $code;
				if ( array_key_exists( 'sale_price', $article ) ) {
					$sums[ $parent ]['prices'][ (int) $article['id'] ] = (float) $article['sale_price'];
				}
			}
		}
		// Für die Zuordnung bei Bestellungen merken: Hauptartikel-Nr. => [bexio-ID => Seriennummer], älteste zuerst.
		$copies = array();
		foreach ( $sums as $parent => $info ) {
			if ( ! empty( $info['copies'] ) ) {
				ksort( $info['copies'] );
				$copies[ $parent ] = $info['copies'];
			}
		}
		update_option( BWS_Order_Sync::OPTION_SERIAL_COPIES, $copies, false );
		return $sums;
	}

	/**
	 * Lieferantencode ohne führende Null(en) dem Hauptartikel zuordnen: zuerst bexio-Artikelnummer, dann Shop-SKU.
	 *
	 * @param string $parent    Lieferantencode der Kopie.
	 * @param array  $by_digits Artikelnummer ohne führende Nullen => Artikelnummer.
	 * @return string|null Echte Artikelnummer oder null.
	 */
	private static function leading_zero_match( $parent, array $by_digits ) {
		if ( ! ctype_digit( $parent ) ) {
			return null;
		}
		$bare = ltrim( $parent, '0' );
		if ( isset( $by_digits[ $bare ] ) ) {
			return $by_digits[ $bare ];
		}
		for ( $zeros = 1; $zeros <= 3; $zeros++ ) {
			$candidate = str_repeat( '0', $zeros ) . $bare;
			if ( wc_get_product_id_by_sku( $candidate ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Kategorien der Artikel mit Seriennummer-Kopien (inkl. Unterkategorien).
	 * Einstellung, sonst automatisch "Waffen", "Waffenzubehör" und Kategorien mit "Laser" im Namen.
	 *
	 * @return int[]
	 */
	public static function serial_category_ids() {
		$configured = array_filter( array_map( 'intval', (array) BWS_Settings::get( 'serial_categories' ) ) );
		if ( $configured ) {
			return array_values( $configured );
		}
		$ids   = array();
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $term->name ) : strtolower( $term->name );
			if ( ( 0 === (int) $term->parent && in_array( $name, array( 'waffen', 'waffenzubehör' ), true ) )
				|| in_array( $term->slug, array( 'waffen', 'waffenzubehoer' ), true )
				|| false !== strpos( $name, 'laser' ) ) {
				$ids[] = (int) $term->term_id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Setzt den Lagerstatus eines Produkts nach der bexio-Regel.
	 *
	 * @param WC_Product $product Produkt oder Variante.
	 * @param float      $stock   Bestand in bexio.
	 * @return string "instock", "backorder" oder "unchanged".
	 */
	public static function apply( WC_Product $product, $stock ) {
		// Occasionen sind Einzelstücke: verkauft oder reserviert = nicht vorrätig, nie nachbestellbar.
		$single = self::is_single_piece( $product );
		$status = $stock > 0 ? 'instock' : ( $single ? 'outofstock' : 'onbackorder' );

		if ( $product->managing_stock() ) {
			// WooCommerce leitet den Status aus Menge + Lieferrückstand-Einstellung ab.
			$qty     = (int) floor( $stock );
			$changed = (int) $product->get_stock_quantity() !== $qty;
			if ( 'onbackorder' === $status && 'no' === $product->get_backorders() ) {
				$product->set_backorders( 'notify' );
				$changed = true;
			}
			if ( $single && 'no' !== $product->get_backorders() ) {
				$product->set_backorders( 'no' );
				$changed = true;
			}
			if ( ! $changed && $product->get_stock_status() === $status ) {
				return 'unchanged';
			}
			$product->set_stock_quantity( $qty );
		} else {
			if ( $product->get_stock_status() === $status ) {
				return 'unchanged';
			}
			$product->set_stock_status( $status );
		}

		$product->save();

		if ( $product->get_stock_status() !== $status ) {
			bws_log( 'warning', sprintf( 'Lagerimport: Produkt #%d hat Status "%s" statt "%s" (Schwelle "Nicht vorrätig" in WooCommerce prüfen).', $product->get_id(), $product->get_stock_status(), $status ) );
		}

		return 'instock' === $status ? 'instock' : 'backorder';
	}

	/**
	 * Einzelstück (Occasion/Gebrauchtware)? Kategorie-Slug mit «occasion» oder «gebraucht», oder SKU auf -OCC.
	 *
	 * @param WC_Product $product Produkt oder Variante.
	 * @return bool
	 */
	public static function is_single_piece( WC_Product $product ) {
		if ( preg_match( '/-OCC$/i', (string) $product->get_sku() ) ) {
			return true;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		foreach ( wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'slugs' ) ) as $slug ) {
			if ( false !== strpos( $slug, 'occasion' ) || false !== strpos( $slug, 'gebraucht' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * WooCommerce-Produkt zu einem bexio-Artikel: zuerst per SKU, dann per gespeicherter Artikel-ID.
	 *
	 * @param array $article bexio-Artikel.
	 * @param array $by_id   bexio Artikel-ID => Produkt-ID.
	 * @return WC_Product|null
	 */
	private static function find_product( array $article, array $by_id, array $ids = array() ) {
		$product_id = 0;
		$code       = (string) ( $article['intern_code'] ?? '' );
		if ( '' !== $code ) {
			$product_id = wc_get_product_id_by_sku( $code );
			// Shop-SKU mit HTML-Zeichen gespeichert («&amp;», Brunox 31.12.), bexio-Code echt «&» (Ivo 1.16.16, Befund 2).
			if ( ! $product_id && false !== strpos( $code, '&' ) ) {
				$product_id = wc_get_product_id_by_sku( str_replace( '&', '&amp;', $code ) );
			}
		}
		// Gleiche Artikelnummer, aber das Produkt ist mit einem ANDEREN vorhandenen bexio-Artikel verknüpft
		// (leeres Doppel, alte Doubletten): nur der verknüpfte Artikel bestimmt den Bestand.
		if ( $product_id && $ids && isset( $article['id'] ) ) {
			$linked = (int) get_post_meta( $product_id, BWS_Product_Sync::META_ARTICLE_ID, true );
			if ( $linked && $linked !== (int) $article['id'] && isset( $ids[ $linked ] ) ) {
				$product_id = 0;
			}
		}
		if ( ! $product_id && isset( $article['id'], $by_id[ (int) $article['id'] ] ) ) {
			$product_id = $by_id[ (int) $article['id'] ];
		}
		$product = $product_id ? wc_get_product( $product_id ) : null;
		return $product ? $product : null;
	}
}
