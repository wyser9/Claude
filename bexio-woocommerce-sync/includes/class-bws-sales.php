<?php
defined( 'ABSPATH' ) || exit;

/**
 * Verkaufsdaten und Lager-Tagesstand aus bexio (für die Auswertung im Controlling).
 *
 * Läuft jede Nacht in Etappen (Action Scheduler):
 *  1. articles  – alle bexio-Artikel holen und als Tagesstand speichern (Tabelle bws_stock_daily, nur Lagerartikel):
 *                 Bestand, verfügbarer Bestand, Einkaufspreis und Hauptartikel (Seriennummer-Kopien -> Hauptartikel).
 *  2. lookups   – Kontaktnummern, Benutzer (Verkäufer), Währungen.
 *  3. list      – Rechnungen und Aufträge (optional Angebote) ab Startdatum (erster Lauf) bzw. der letzten 62 Tage suchen.
 *  4. docs      – je neues oder geändertes Dokument die Positionen holen und in bws_sales schreiben.
 *
 * In bexio wird nichts verändert. Adressen und Namen von Kunden werden nicht gespeichert (nur Kontaktnummer).
 * Abruf: REST GET /bws/v1/sales, /bws/v1/stock, /bws/v1/sales/status (nur Administratoren).
 */
class BWS_Sales {

	const HOOK         = 'bws_sales_import';
	const HOOK_STEP    = 'bws_sales_import_step';
	const OPTION_STATE = 'bws_sales_state';
	const OPTION_LAST  = 'bws_sales_last';
	const OPTION_DONE  = 'bws_sales_initial_done'; // Startdatum des abgeschlossenen ersten Laufs.
	const OPTION_DB    = 'bws_sales_db';
	const DB_VERSION   = '1';
	/** Erhöhen, wenn sich die Aufbereitung der Positionen ändert: der nächste Lauf holt dann alle Belege neu. */
	const DATA_VERSION = '3';
	const OPTION_DATA  = 'bws_sales_data_version';
	const LOCK         = 'bws_sales_lock';
	const STEP_SECONDS = 50;
	const PAGE         = 500;
	const WINDOW_DAYS  = 62; // Nächtlich erneut geprüfter Zeitraum (Status bezahlt/storniert, Korrekturen).
	const KEEP_DAILY   = 90; // Lager-Tagesstand: so viele Tage vollständig, älter nur Montage und Monatsende.

	/** Dokumentarten: Kürzel => bexio-Pfad. */
	const TYPES = array(
		'invoice' => 'kb_invoice',
		'order'   => 'kb_order',
		'offer'   => 'kb_offer',
	);

	/** bexio kb_item_status_id => Bezeichnung. */
	const STATUS = array(
		1  => 'Entwurf',
		2  => 'Pendent',
		3  => 'Bestätigt',
		4  => 'Abgelehnt',
		5  => 'Pendent',
		6  => 'Erledigt',
		7  => 'Entwurf',
		8  => 'Offen',
		9  => 'Bezahlt',
		15 => 'Teilweise',
		16 => 'Teilbezahlt',
		19 => 'Storniert',
		21 => 'Storniert',
		31 => 'Teilweise',
	);
	const CANCELLED = array( 4, 19, 21 );

	/** Spalten der REST-Ausgabe (Reihenfolge). */
	const SALES_COLUMNS = array( 'doc_type', 'doc_nr', 'doc_id', 'doc_date', 'year', 'title', 'status', 'cancelled', 'channel', 'wc_order_id', 'contact_nr', 'contact_type', 'seller', 'pos_nr', 'pos_type', 'article_id', 'product_code', 'main_code', 'product_name', 'description', 'quantity', 'unit', 'unit_price', 'discount_pct', 'total_net', 'total_gross', 'tax_rate', 'currency', 'purchase_price', 'updated_at' );
	const STOCK_COLUMNS = array( 'snap_date', 'article_id', 'code', 'main_code', 'name', 'stock_nr', 'stock_available_nr', 'purchase_price', 'sale_price' );

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'start' ) );
		add_action( self::HOOK_STEP, array( __CLASS__, 'run_step' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_schedule' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function active() {
		return BWS_Settings::enabled( 'sales_import' ) && BWS_Settings::get( 'api_token' );
	}

	public static function sales_table() {
		global $wpdb;
		return $wpdb->prefix . 'bws_sales';
	}

	public static function stock_table() {
		global $wpdb;
		return $wpdb->prefix . 'bws_stock_daily';
	}

	/**
	 * Legt die Tabellen an bzw. passt sie an (dbDelta).
	 */
	public static function install() {
		global $wpdb;
		if ( self::DB_VERSION === get_option( self::OPTION_DB ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$sales   = self::sales_table();
		$stock   = self::stock_table();
		dbDelta(
			"CREATE TABLE {$sales} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  doc_type varchar(10) NOT NULL,
  doc_id bigint(20) unsigned NOT NULL,
  doc_nr varchar(40) NOT NULL DEFAULT '',
  doc_date date DEFAULT NULL,
  year smallint(5) unsigned NOT NULL DEFAULT 0,
  title varchar(255) NOT NULL DEFAULT '',
  status_id int(11) NOT NULL DEFAULT 0,
  status varchar(30) NOT NULL DEFAULT '',
  cancelled tinyint(1) NOT NULL DEFAULT 0,
  channel varchar(10) NOT NULL DEFAULT '',
  wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
  contact_nr varchar(40) NOT NULL DEFAULT '',
  contact_type varchar(10) NOT NULL DEFAULT '',
  seller varchar(100) NOT NULL DEFAULT '',
  pos_id bigint(20) unsigned NOT NULL DEFAULT 0,
  pos_nr varchar(20) NOT NULL DEFAULT '',
  pos_type varchar(20) NOT NULL DEFAULT '',
  article_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_code varchar(100) NOT NULL DEFAULT '',
  main_code varchar(100) NOT NULL DEFAULT '',
  product_name varchar(255) NOT NULL DEFAULT '',
  description text,
  quantity decimal(14,4) NOT NULL DEFAULT 0,
  unit varchar(30) NOT NULL DEFAULT '',
  unit_price decimal(14,4) NOT NULL DEFAULT 0,
  discount_pct decimal(8,4) NOT NULL DEFAULT 0,
  total_net decimal(14,2) NOT NULL DEFAULT 0,
  total_gross decimal(14,2) NOT NULL DEFAULT 0,
  tax_rate decimal(6,3) NOT NULL DEFAULT 0,
  currency varchar(5) NOT NULL DEFAULT '',
  purchase_price decimal(14,4) DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY doc (doc_type,doc_id),
  KEY doc_date (doc_date),
  KEY main_code (main_code)
) {$charset};
CREATE TABLE {$stock} (
  snap_date date NOT NULL,
  article_id bigint(20) unsigned NOT NULL,
  code varchar(100) NOT NULL DEFAULT '',
  main_code varchar(100) NOT NULL DEFAULT '',
  deliverer_code varchar(100) NOT NULL DEFAULT '',
  name varchar(255) NOT NULL DEFAULT '',
  is_stock tinyint(1) NOT NULL DEFAULT 0,
  stock_nr decimal(14,4) NOT NULL DEFAULT 0,
  stock_available_nr decimal(14,4) NOT NULL DEFAULT 0,
  purchase_price decimal(14,4) DEFAULT NULL,
  sale_price decimal(14,4) DEFAULT NULL,
  PRIMARY KEY  (snap_date,article_id),
  KEY main_code (snap_date,main_code)
) {$charset};"
		);
		update_option( self::OPTION_DB, self::DB_VERSION, false );
		add_option( 'bws_sales_installed', time(), '', false );
	}

	/**
	 * Plant den nächtlichen Lauf ein bzw. entfernt ihn.
	 */
	public static function ensure_schedule() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$scheduled = as_next_scheduled_action( self::HOOK, array(), BWS_AS_GROUP );
		if ( self::active() && ! $scheduled ) {
			$next = new DateTime( 'now', wp_timezone() );
			$next->setTime( 2, 30, 0 );
			if ( $next->getTimestamp() <= time() ) {
				$next->modify( '+1 day' );
			}
			as_schedule_recurring_action( $next->getTimestamp(), DAY_IN_SECONDS, self::HOOK, array(), BWS_AS_GROUP );
		} elseif ( ! self::active() && $scheduled ) {
			as_unschedule_all_actions( self::HOOK, array(), BWS_AS_GROUP );
			as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
		}
	}

	/**
	 * Startet einen Lauf (nächtlich oder per Knopf).
	 *
	 * @param bool $rebuild Alles ab Startdatum neu holen (Einkaufspreise bestehender Positionen bleiben erhalten).
	 */
	public static function start( $rebuild = false ) {
		if ( ! self::active() ) {
			return;
		}
		self::install();
		if ( true === $rebuild ) {
			delete_option( self::OPTION_DONE );
		}
		update_option(
			self::OPTION_STATE,
			array(
				'phase'    => 'articles',
				'offset'   => 0,
				'today'    => wp_date( 'Y-m-d' ),
				'types'    => self::types(),
				'type_idx' => 0,
				'queue'    => array(),
				'seen'     => array(),
				'cursor'   => 0,
				'lookups'  => array(),
				'stats'    => array(
					'started'  => time(),
					'articles' => 0,
					'docs'     => 0,
					'updated'  => 0,
					'removed'  => 0,
					'rows'     => 0,
					'errors'   => 0,
				),
				'missing_scopes' => array(),
				'force'          => true === $rebuild || self::DATA_VERSION !== get_option( self::OPTION_DATA ),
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
	 * Eine Etappe (Action Scheduler); plant die nächste ein, solange Arbeit übrig ist.
	 *
	 * @throws BWS_Exception Damit der Action Scheduler die Etappe als fehlgeschlagen markiert.
	 */
	public static function run_step() {
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
		as_schedule_single_action( time() + 2 * MINUTE_IN_SECONDS, self::HOOK_STEP, array(), BWS_AS_GROUP );
		if ( BWS_Util::deadline( self::STEP_SECONDS ) - time() < 5 ) {
			return;
		}
		set_transient( self::LOCK, 1, 90 );
		try {
			$more = self::step( self::STEP_SECONDS );
		} catch ( BWS_Exception $e ) {
			delete_transient( self::LOCK );
			as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
			$state = get_option( self::OPTION_STATE );
			bws_log( 'error', 'Verkaufsdaten aus bexio fehlgeschlagen: ' . $e->getMessage() );
			update_option(
				self::OPTION_LAST,
				array(
					'time'           => time(),
					'error'          => $e->getMessage(),
					'missing_scopes' => is_array( $state ) ? $state['missing_scopes'] : array(),
				),
				false
			);
			delete_option( self::OPTION_STATE );
			throw $e;
		}
		delete_transient( self::LOCK );
		as_unschedule_all_actions( self::HOOK_STEP, array(), BWS_AS_GROUP );
		if ( $more ) {
			as_enqueue_async_action( self::HOOK_STEP, array(), BWS_AS_GROUP );
		}
	}

	/**
	 * Arbeitet höchstens $budget Sekunden weiter.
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
		$more  = true;

		while ( $more && time() < $until ) {
			switch ( $state['phase'] ) {
				case 'articles':
					self::step_articles( $state, $until );
					break;
				case 'lookups':
					self::step_lookups( $state );
					break;
				case 'list':
					self::step_list( $state, $until );
					break;
				case 'docs':
					self::step_docs( $state, $until );
					break;
				default:
					$more = false;
			}
		}

		if ( 'finished' === $state['phase'] ) {
			delete_option( self::OPTION_STATE );
			self::finish( $state );
			return false;
		}
		update_option( self::OPTION_STATE, $state, false );
		return true;
	}

	/**
	 * Phase 1: Artikel -> Tagesstand.
	 */
	private static function step_articles( array &$state, $until ) {
		global $wpdb;
		$table = self::stock_table();
		if ( 0 === $state['offset'] ) {
			$wpdb->delete( $table, array( 'snap_date' => $state['today'] ) );
		}
		do {
			$page = self::scoped( $state, 'article_show', function () use ( $state ) {
				return BWS_Client::instance()->get( '2.0/article', array( 'limit' => self::PAGE, 'offset' => $state['offset'] ) );
			} );
			$page = is_array( $page ) ? $page : array();
			foreach ( $page as $a ) {
				if ( ! empty( $a['article_group_id'] ) && '' !== trim( (string) ( $a['intern_code'] ?? '' ) ) ) {
					$state['groups'][ trim( (string) $a['intern_code'] ) ] = (int) $a['article_group_id'];
				}
				$wpdb->replace(
					$table,
					array(
						'snap_date'          => $state['today'],
						'article_id'         => (int) ( $a['id'] ?? 0 ),
						'code'               => BWS_Util::truncate( trim( (string) ( $a['intern_code'] ?? '' ) ), 100 ),
						'main_code'          => '',
						'deliverer_code'     => BWS_Util::truncate( trim( (string) ( $a['deliverer_code'] ?? '' ) ), 100 ),
						'name'               => BWS_Util::truncate( (string) ( $a['intern_name'] ?? '' ), 255 ),
						'is_stock'           => empty( $a['is_stock'] ) ? 0 : 1,
						'stock_nr'           => (float) ( $a['stock_nr'] ?? 0 ),
						'stock_available_nr' => (float) ( $a['stock_available_nr'] ?? 0 ),
						'purchase_price'     => isset( $a['purchase_price'] ) && '' !== $a['purchase_price'] ? (float) $a['purchase_price'] : null,
						'sale_price'         => isset( $a['sale_price'] ) && '' !== $a['sale_price'] ? (float) $a['sale_price'] : null,
					)
				);
			}
			$state['offset']             += self::PAGE;
			$state['stats']['articles'] += count( $page );
		} while ( count( $page ) === self::PAGE && $state['offset'] < 50000 && time() < $until );

		if ( count( $page ) === self::PAGE && $state['offset'] < 50000 ) {
			return; // Weiter in der nächsten Etappe.
		}
		// Warengruppe je Artikelnummer: daraus lernt der Sync die Zuordnung Kategorie -> Warengruppe (bexio hat keine Gruppenliste).
		update_option( BWS_Product_Sync::OPTION_GROUP_CODES, (array) ( $state['groups'] ?? array() ), false );
		unset( $state['groups'] );
		delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
		self::resolve_main_codes( $state['today'] );
		self::prune_snapshots( $state['today'] );
		$state['phase'] = 'lookups';
	}

	/**
	 * Hauptartikel je Artikel: Seriennummer-Kopien (Produktcode Lieferant = Artikelnummer eines Hauptartikels,
	 * auch ohne führende Nullen) zeigen auf den Hauptartikel, alle anderen auf sich selbst.
	 *
	 * @param string $date Tagesstand.
	 */
	public static function resolve_main_codes( $date ) {
		global $wpdb;
		$table = self::stock_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT article_id, code, deliverer_code FROM {$table} WHERE snap_date = %s", $date ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$codes = array();
		foreach ( $rows as $r ) {
			$codes[ $r['code'] ] = true;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET main_code = code WHERE snap_date = %s", $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( $rows as $r ) {
			$main = self::main_code( $r['code'], $r['deliverer_code'], $codes );
			if ( $main !== $r['code'] ) {
				$wpdb->update( $table, array( 'main_code' => $main ), array( 'snap_date' => $date, 'article_id' => $r['article_id'] ) );
			}
		}
		// Nur Lagerartikel behalten (Dienstleistungen u. Ä. haben keinen Bestand); Hauptartikel-Zuordnung bleibt für Verkäufe erhalten.
		update_option( 'bws_sales_articles', self::article_map( $date ), false );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE snap_date = %s AND is_stock = 0", $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Artikel-ID => [Code, Hauptartikel, Name, EK] für die Verkaufspositionen.
	 */
	private static function article_map( $date ) {
		global $wpdb;
		$table = self::stock_table();
		$full  = $wpdb->get_results( $wpdb->prepare( "SELECT article_id, code, main_code, name, purchase_price FROM {$table} WHERE snap_date = %s", $date ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL
		$map   = array();
		foreach ( $full as $id => $r ) {
			$map[ (int) $id ] = array( $r->code, $r->main_code, $r->name, null === $r->purchase_price ? null : (float) $r->purchase_price );
		}
		return $map;
	}

	/**
	 * Hauptartikel-Nummer.
	 *
	 * @param string $code     Artikelnummer.
	 * @param string $parent   Produktcode Lieferant.
	 * @param array  $codes    Alle bexio-Artikelnummern (als Schlüssel).
	 * @return string
	 */
	public static function main_code( $code, $parent, array $codes ) {
		$parent = trim( (string) $parent );
		if ( '' === $parent || $parent === $code ) {
			return $code;
		}
		$aliases = BWS_Util::sku_aliases();
		if ( ! isset( $codes[ $parent ] ) && isset( $aliases[ $parent ] ) ) {
			return $aliases[ $parent ];
		}
		if ( isset( $codes[ $parent ] ) || wc_get_product_id_by_sku( $parent ) ) {
			return $parent;
		}
		if ( ctype_digit( $parent ) ) {
			$bare = ltrim( $parent, '0' );
			for ( $zeros = 1; $zeros <= 3; $zeros++ ) {
				$candidate = str_repeat( '0', $zeros ) . $bare;
				if ( isset( $codes[ $candidate ] ) || wc_get_product_id_by_sku( $candidate ) ) {
					return $candidate;
				}
			}
		}
		return $code; // Echter Lieferantencode (z. B. 3M 7100101182), keine Kopie.
	}

	/**
	 * Lager-Tagesstand ausdünnen: die letzten 90 Tage vollständig, älter nur Montage und Monatsletzte.
	 */
	private static function prune_snapshots( $today ) {
		global $wpdb;
		$table  = self::stock_table();
		$cutoff = wp_date( 'Y-m-d', strtotime( $today . ' -' . self::KEEP_DAILY . ' days' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE snap_date < %s AND DAYOFWEEK(snap_date) <> 2 AND snap_date <> LAST_DAY(snap_date)", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Phase 2: Kontaktnummern, Verkäufer, Währungen.
	 */
	private static function step_lookups( array &$state ) {
		$client   = BWS_Client::instance();
		$contacts = array();
		$list     = self::scoped( $state, 'contact_show', function () use ( $client ) {
			return $client->get_all( '2.0/contact', array( 'show_archived' => 'true' ) );
		} );
		foreach ( (array) $list as $c ) {
			$contacts[ (int) ( $c['id'] ?? 0 ) ] = array( (string) ( $c['nr'] ?? '' ), 1 === (int) ( $c['contact_type_id'] ?? 0 ) ? 'Firma' : 'Person' );
		}
		$users = array();
		try {
			foreach ( (array) $client->get( '3.0/users' ) as $u ) {
				$users[ (int) ( $u['id'] ?? 0 ) ] = trim( ( $u['firstname'] ?? '' ) . ' ' . ( $u['lastname'] ?? '' ) );
			}
		} catch ( BWS_Exception $e ) {
			bws_log( 'notice', 'Verkaufsdaten: Benutzer (Verkäufer) nicht lesbar: ' . $e->getMessage() );
		}
		$currencies = array( 1 => 'CHF' );
		try {
			foreach ( (array) $client->get( '3.0/currencies' ) as $cur ) {
				$currencies[ (int) ( $cur['id'] ?? 0 ) ] = (string) ( $cur['name'] ?? '' );
			}
		} catch ( BWS_Exception $e ) {
			unset( $e ); // CHF genügt.
		}
		update_option( 'bws_sales_contacts', $contacts, false );
		$state['lookups'] = array( 'users' => $users, 'currencies' => $currencies );
		$state['phase']   = 'list';
		$state['offset']  = 0;
	}

	/**
	 * Phase 3: Dokumente suchen und neue/geänderte in die Warteschlange stellen.
	 */
	private static function step_list( array &$state, $until ) {
		global $wpdb;
		if ( $state['type_idx'] >= count( $state['types'] ) ) {
			$state['phase']  = 'docs';
			$state['cursor'] = 0;
			return;
		}
		$type  = $state['types'][ $state['type_idx'] ];
		$path  = self::TYPES[ $type ];
		$from  = self::list_from();
		$known = $wpdb->get_results( $wpdb->prepare( 'SELECT doc_id, MAX(updated_at) AS u FROM ' . self::sales_table() . ' WHERE doc_type = %s AND doc_date >= %s GROUP BY doc_id', $type, $from ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL

		do {
			$page = self::scoped( $state, $path . '_show', function () use ( $path, $from, $state ) {
				return BWS_Client::instance()->post(
					'2.0/' . $path . '/search',
					array(
						array(
							'field'    => 'is_valid_from',
							'value'    => $from,
							'criteria' => '>=',
						),
					),
					array( 'limit' => self::PAGE, 'offset' => $state['offset'] )
				);
			} );
			$page = is_array( $page ) ? $page : array();
			foreach ( $page as $doc ) {
				$id = (int) ( $doc['id'] ?? 0 );
				if ( ! $id ) {
					continue;
				}
				$state['seen'][ $type ][] = $id;
				$updated                  = self::datetime( $doc['updated_at'] ?? '' );
				if ( empty( $state['force'] ) && isset( $known[ $id ] ) && $updated && $known[ $id ]->u === $updated ) {
					continue; // Unverändert.
				}
				$state['queue'][] = array( $type, $id );
			}
			$state['offset'] += self::PAGE;
		} while ( count( $page ) === self::PAGE && time() < $until );

		if ( count( $page ) === self::PAGE ) {
			return;
		}
		// In bexio gelöschte Dokumente im geprüften Zeitraum entfernen.
		$seen = array_flip( $state['seen'][ $type ] ?? array() );
		foreach ( array_keys( $known ) as $id ) {
			if ( ! isset( $seen[ (int) $id ] ) && null === self::last_error_for( $state, $path . '_show' ) ) {
				$wpdb->delete( self::sales_table(), array( 'doc_type' => $type, 'doc_id' => (int) $id ) );
				$state['stats']['removed']++;
			}
		}
		unset( $state['seen'][ $type ] );
		$state['type_idx']++;
		$state['offset'] = 0;
	}

	/**
	 * Phase 4: Positionen der Dokumente in der Warteschlange holen.
	 */
	private static function step_docs( array &$state, $until ) {
		$total = count( $state['queue'] );
		while ( $state['cursor'] < $total && time() < $until ) {
			list( $type, $id ) = $state['queue'][ $state['cursor'] ];
			try {
				$doc = BWS_Client::instance()->get( '2.0/' . self::TYPES[ $type ] . '/' . $id );
				if ( is_array( $doc ) && ! empty( $doc['id'] ) ) {
					$state['stats']['rows'] += self::store_document( $type, $doc, $state['lookups'] );
					$state['stats']['updated']++;
				}
			} catch ( BWS_Exception $e ) {
				if ( $e->is_temporary() || 401 === $e->getCode() ) {
					throw $e; // Lauf abbrechen, nächste Nacht erneut.
				}
				$state['stats']['errors']++;
				bws_log( 'warning', sprintf( 'Verkaufsdaten: %s %d nicht lesbar: %s', $type, $id, $e->getMessage() ) );
			}
			$state['cursor']++;
		}
		if ( $state['cursor'] >= $total ) {
			$state['stats']['docs'] = $total;
			$state['phase']         = 'finished';
		}
	}

	/**
	 * Schreibt die Positionen eines Dokuments (ersetzt bisherige). Bereits gespeicherte Einkaufspreise bleiben.
	 *
	 * @param string $type    invoice|order|offer.
	 * @param array  $doc     bexio-Dokument inkl. positions.
	 * @param array  $lookups users, currencies.
	 * @return int Gespeicherte Positionen.
	 */
	public static function store_document( $type, array $doc, array $lookups = array() ) {
		global $wpdb;
		$table    = self::sales_table();
		$doc_id   = (int) $doc['id'];
		$old_ek   = $wpdb->get_results( $wpdb->prepare( "SELECT pos_id, purchase_price FROM {$table} WHERE doc_type = %s AND doc_id = %d", $type, $doc_id ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL
		$articles = get_option( 'bws_sales_articles', array() );
		$contacts = get_option( 'bws_sales_contacts', array() );
		$status   = (int) ( $doc['kb_item_status_id'] ?? 0 );
		$date     = substr( (string) ( $doc['is_valid_from'] ?? '' ), 0, 10 );
		$is_net   = ! empty( $doc['mwst_is_net'] );
		$no_tax   = 2 === (int) ( $doc['mwst_type'] ?? 0 );
		$contact  = self::contact( (int) ( $doc['contact_id'] ?? 0 ), $contacts );
		$base     = array(
			'doc_type'     => $type,
			'doc_id'       => $doc_id,
			'doc_nr'       => (string) ( $doc['document_nr'] ?? '' ),
			'doc_date'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : null,
			'year'         => (int) substr( $date, 0, 4 ),
			'title'        => BWS_Util::truncate( (string) ( $doc['title'] ?? '' ), 255 ),
			'status_id'    => $status,
			'status'       => self::STATUS[ $status ] ?? (string) $status,
			'cancelled'    => in_array( $status, self::CANCELLED, true ) ? 1 : 0,
			'channel'      => self::channel( $doc ),
			'wc_order_id'  => self::wc_order_id( $doc ),
			'contact_id'   => (int) ( $doc['contact_id'] ?? 0 ),
			'contact_nr'   => '' !== $contact[0] ? $contact[0] : (string) ( $doc['contact_id'] ?? '' ),
			'contact_type' => $contact[1],
			'seller'       => (string) ( $lookups['users'][ (int) ( $doc['user_id'] ?? 0 ) ] ?? '' ),
			'currency'     => (string) ( $lookups['currencies'][ (int) ( $doc['currency_id'] ?? 1 ) ] ?? 'CHF' ),
			'updated_at'   => self::datetime( $doc['updated_at'] ?? '' ),
		);

		$wpdb->delete( $table, array( 'doc_type' => $type, 'doc_id' => $doc_id ) );
		$count = 0;
		foreach ( (array) ( $doc['positions'] ?? array() ) as $pos ) {
			$kind = (string) ( $pos['type'] ?? '' );
			if ( ! in_array( $kind, array( 'KbPositionArticle', 'KbPositionCustom', 'KbPositionDiscount' ), true ) || ! empty( $pos['is_optional'] ) ) {
				continue; // Text, Zwischentotal, Seitenumbruch, Optionen.
			}
			$pos_id = (int) ( $pos['id'] ?? 0 );
			$row    = $base + array(
				'pos_id'       => $pos_id,
				'pos_nr'       => (string) ( $pos['pos'] ?? ( $pos['internal_pos'] ?? '' ) ),
				'pos_type'     => array( 'KbPositionArticle' => 'Artikel', 'KbPositionCustom' => 'Frei', 'KbPositionDiscount' => 'Rabatt' )[ $kind ],
				'description'  => BWS_Util::truncate( self::plain( $pos['text'] ?? '' ), 500 ),
			);
			if ( 'KbPositionDiscount' === $kind ) {
				$amount = -abs( (float) ( $pos['discount_total'] ?? $pos['value'] ?? 0 ) );
				$rate   = 0.0;
				$row   += array(
					'quantity'     => 1,
					'unit_price'   => $amount,
					'discount_pct' => ! empty( $pos['is_percentual'] ) ? (float) ( $pos['value'] ?? 0 ) : 0,
				);
			} else {
				$amount = (float) ( $pos['position_total'] ?? 0 );
				$rate   = $no_tax ? 0.0 : (float) ( $pos['tax_value'] ?? 0 );
				$art    = $articles[ (int) ( $pos['article_id'] ?? 0 ) ] ?? null;
				$row   += array(
					'quantity'     => (float) ( $pos['amount'] ?? 0 ),
					'unit'         => BWS_Util::truncate( (string) ( $pos['unit_name'] ?? '' ), 30 ),
					'unit_price'   => (float) ( $pos['unit_price'] ?? 0 ),
					'discount_pct' => (float) ( $pos['discount_in_percent'] ?? 0 ),
					'tax_rate'     => $rate,
					'article_id'   => (int) ( $pos['article_id'] ?? 0 ),
					'product_code' => $art ? (string) $art[0] : '',
					'main_code'    => $art ? (string) ( '' !== $art[1] ? $art[1] : $art[0] ) : '',
					'product_name' => $art ? BWS_Util::truncate( self::plain( $art[2] ), 255 ) : '',
				);
				$ek = isset( $old_ek[ $pos_id ] ) && null !== $old_ek[ $pos_id ]->purchase_price ? (float) $old_ek[ $pos_id ]->purchase_price : ( $art ? $art[3] : null );
				if ( null !== $ek ) {
					$row['purchase_price'] = $ek;
				}
			}
			if ( $is_net || 0.0 === $rate ) {
				$row['total_net']   = round( $amount, 2 );
				$row['total_gross'] = round( $amount * ( 1 + $rate / 100 ), 2 );
			} else {
				$row['total_gross'] = round( $amount, 2 );
				$row['total_net']   = round( $amount / ( 1 + $rate / 100 ), 2 );
			}
			$wpdb->insert( $table, $row );
			$count++;
		}
		return $count;
	}

	/**
	 * Text ohne HTML und Entities, Zeilenumbrüche aus <br>/<p> bleiben erhalten.
	 */
	public static function plain( $text ) {
		$text = preg_replace( '#<br\s*/?>|</p>|</li>|</div>#i', "\n", (string) $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( "/[ \t]*\n[\s]*/", "\n", $text ) );
	}

	/**
	 * Kontaktnummer und -art; fehlt der Kontakt in der Nachtliste, wird er einzeln geholt und gemerkt.
	 *
	 * @param int   $id       bexio-Kontakt.
	 * @param array $contacts Liste aus der Nachtphase.
	 * @return array{0:string,1:string}
	 */
	private static function contact( $id, array $contacts ) {
		static $extra = array();
		if ( isset( $contacts[ $id ] ) && '' !== $contacts[ $id ][0] ) {
			return $contacts[ $id ];
		}
		if ( ! $id ) {
			return array( '', '' );
		}
		if ( ! isset( $extra[ $id ] ) ) {
			$extra[ $id ] = array( '', '' );
			try {
				$c = BWS_Client::instance()->get( '2.0/contact/' . $id );
				if ( is_array( $c ) && ! empty( $c['id'] ) ) {
					$extra[ $id ] = array( (string) ( $c['nr'] ?? '' ), 1 === (int) ( $c['contact_type_id'] ?? 0 ) ? 'Firma' : 'Person' );
					$all          = get_option( 'bws_sales_contacts', array() );
					$all[ $id ]   = $extra[ $id ];
					update_option( 'bws_sales_contacts', $all, false );
				}
			} catch ( BWS_Exception $e ) {
				unset( $e );
			}
		}
		return $extra[ $id ];
	}

	/**
	 * Shop oder Laden: Aufträge/Rechnungen aus dem Shop tragen die api_reference "woocommerce-…" bzw. den Shop-Titel.
	 */
	public static function channel( array $doc ) {
		return self::wc_order_id( $doc ) || 0 === strpos( (string) ( $doc['title'] ?? '' ), (string) BWS_Settings::get( 'order_title_prefix' ) ) ? 'Shop' : 'Laden';
	}

	private static function wc_order_id( array $doc ) {
		return preg_match( '/^woocommerce-(\d+)$/', (string) ( $doc['api_reference'] ?? '' ), $m ) ? (int) $m[1] : 0;
	}

	private static function datetime( $value ) {
		$value = (string) $value;
		$time  = '' !== $value ? strtotime( $value ) : false;
		return false === $time ? null : gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * Ab welchem Belegdatum gesucht wird: beim ersten Lauf ab Startdatum, danach die letzten 62 Tage.
	 */
	public static function list_from() {
		$since = self::since();
		if ( get_option( self::OPTION_DONE ) !== $since ) {
			return $since;
		}
		return max( $since, wp_date( 'Y-m-d', time() - self::WINDOW_DAYS * DAY_IN_SECONDS ) );
	}

	public static function since() {
		$since = (string) BWS_Settings::get( 'sales_since' );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ? $since : '2024-01-01';
	}

	private static function types() {
		$types = array( 'invoice', 'order' );
		if ( BWS_Settings::enabled( 'sales_offers' ) ) {
			$types[] = 'offer';
		}
		return $types;
	}

	/**
	 * Führt einen API-Aufruf aus; bei 403 (fehlende Berechtigung) wird der Scope vermerkt und null geliefert.
	 */
	private static function scoped( array &$state, $scope, callable $call ) {
		try {
			return $call();
		} catch ( BWS_Exception $e ) {
			if ( 403 === $e->getCode() && ! $e->is_temporary() ) {
				$state['missing_scopes'][ $scope ] = true;
				bws_log( 'warning', sprintf( 'Verkaufsdaten: bexio-Token ohne Berechtigung %s – übersprungen.', $scope ) );
				return null;
			}
			throw $e;
		}
	}

	private static function last_error_for( array $state, $scope ) {
		return empty( $state['missing_scopes'][ $scope ] ) ? null : $scope;
	}

	private static function finish( array $state ) {
		$stats                   = $state['stats'];
		$stats['time']           = time();
		$stats['missing_scopes'] = array_keys( $state['missing_scopes'] );
		if ( empty( $state['missing_scopes']['kb_invoice_show'] ) && empty( $state['missing_scopes']['kb_order_show'] ) ) {
			update_option( self::OPTION_DONE, self::since(), false );
			update_option( self::OPTION_DATA, self::DATA_VERSION, false );
		}
		update_option( self::OPTION_LAST, $stats, false );
		bws_log(
			'info',
			sprintf(
				'Verkaufsdaten aus bexio: %d Artikel (Tagesstand), %d Dokumente aktualisiert (%d Positionen), %d entfernt, %d Fehler%s.',
				$stats['articles'],
				$stats['updated'],
				$stats['rows'],
				$stats['removed'],
				$stats['errors'],
				$stats['missing_scopes'] ? ', fehlende Berechtigung: ' . implode( ', ', $stats['missing_scopes'] ) : ''
			)
		);
	}

	/**
	 * Befund für die tägliche Prüfung.
	 *
	 * @return string|null
	 */
	public static function finding() {
		if ( ! self::active() ) {
			return null;
		}
		$last = get_option( self::OPTION_LAST );
		if ( ! is_array( $last ) || empty( $last['time'] ) ) {
			$installed = (int) get_option( 'bws_sales_installed', 0 );
			return get_option( self::OPTION_STATE ) || time() - $installed < 36 * HOUR_IN_SECONDS ? null : 'Verkaufsdaten: noch nie vollständig gelaufen.';
		}
		if ( ! empty( $last['error'] ) ) {
			return sprintf( 'Verkaufsdaten vom %s mit Fehler beendet: %s', wp_date( 'd.m.Y H:i', $last['time'] ), $last['error'] );
		}
		if ( ! empty( $last['missing_scopes'] ) ) {
			return sprintf( 'Verkaufsdaten: dem bexio-Token fehlt die Berechtigung %s (bexio > Einstellungen > API-Token).', implode( ', ', $last['missing_scopes'] ) );
		}
		if ( time() - (int) $last['time'] > 36 * HOUR_IN_SECONDS && ! get_option( self::OPTION_STATE ) ) {
			return sprintf( 'Verkaufsdaten: letzter Lauf am %s – seither nicht mehr abgeschlossen.', wp_date( 'd.m.Y H:i', $last['time'] ) );
		}
		return null;
	}

	// ------------------------------------------------------------------ REST

	public static function register_rest() {
		$admin = function () {
			return current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' );
		};
		register_rest_route(
			'bws/v1',
			'/sales',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin,
				'callback'            => array( __CLASS__, 'rest_sales' ),
				'args'                => array(
					'from'     => array( 'type' => 'string' ),
					'to'       => array( 'type' => 'string' ),
					'type'     => array( 'type' => 'string', 'enum' => array( 'invoice', 'order', 'offer' ) ),
					'channel'  => array( 'type' => 'string', 'enum' => array( 'Shop', 'Laden' ) ),
					'main_code' => array( 'type' => 'string' ),
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'default' => 200, 'minimum' => 1, 'maximum' => 2000 ),
				),
			)
		);
		register_rest_route(
			'bws/v1',
			'/sales/status',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $admin,
					'callback'            => array( __CLASS__, 'rest_status' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $admin,
					'callback'            => array( __CLASS__, 'rest_run' ),
					'args'                => array(
						'rebuild' => array( 'type' => 'boolean', 'default' => false ),
					),
				),
			)
		);
		register_rest_route(
			'bws/v1',
			'/stock',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin,
				'callback'            => array( __CLASS__, 'rest_stock' ),
				'args'                => array(
					'date'      => array( 'type' => 'string' ),
					'main_code' => array( 'type' => 'string' ),
					'in_stock'  => array( 'type' => 'boolean', 'default' => false ),
					'page'      => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
					'per_page'  => array( 'type' => 'integer', 'default' => 500, 'minimum' => 1, 'maximum' => 3000 ),
				),
			)
		);
	}

	private static function no_cache( $data ) {
		$response = rest_ensure_response( $data );
		$response->header( 'Cache-Control', 'no-store, no-cache, private, max-age=0' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	private static function date_arg( $value ) {
		return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : null;
	}

	/**
	 * GET /bws/v1/sales: Positionen als kompakte Tabelle (columns + rows), nach Datum, Dokument, Position.
	 */
	public static function rest_sales( WP_REST_Request $request ) {
		global $wpdb;
		self::install();
		$where = array( '1=1' );
		$args  = array();
		if ( $from = self::date_arg( $request['from'] ) ) {
			$where[] = 'doc_date >= %s';
			$args[]  = $from;
		}
		if ( $to = self::date_arg( $request['to'] ) ) {
			$where[] = 'doc_date <= %s';
			$args[]  = $to;
		}
		foreach ( array( 'type' => 'doc_type', 'channel' => 'channel', 'main_code' => 'main_code' ) as $param => $column ) {
			if ( ! empty( $request[ $param ] ) ) {
				$where[] = "{$column} = %s";
				$args[]  = (string) $request[ $param ];
			}
		}
		$per   = (int) $request['per_page'];
		$page  = (int) $request['page'];
		$table = self::sales_table();
		$sql   = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql}", $args ) : "SELECT COUNT(*) FROM {$table} WHERE {$sql}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$cols  = implode( ', ', self::SALES_COLUMNS );
		$query = "SELECT {$cols} FROM {$table} WHERE {$sql} ORDER BY doc_date, doc_type, doc_id, id LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $query, array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = self::with_groups( $rows, array_search( 'product_code', self::SALES_COLUMNS, true ) );
		return self::no_cache(
			array(
				'columns'     => array_merge( self::SALES_COLUMNS, self::GROUP_COLUMNS ),
				'rows'        => $rows,
				'total'       => $total,
				'page'        => $page,
				'total_pages' => (int) ceil( $total / $per ),
				'last_run'    => self::last_run(),
			)
		);
	}

	/**
	 * GET /bws/v1/stock: Lager-Tagesstand (Datum = letzter Stand an oder vor ?date=).
	 */
	public static function rest_stock( WP_REST_Request $request ) {
		global $wpdb;
		self::install();
		$table = self::stock_table();
		$want  = self::date_arg( $request['date'] ) ?? wp_date( 'Y-m-d' );
		$date  = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(snap_date) FROM {$table} WHERE snap_date <= %s", $want ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $date ) {
			return self::no_cache( array( 'date' => null, 'columns' => array_merge( self::STOCK_COLUMNS, self::GROUP_COLUMNS ), 'rows' => array(), 'total' => 0, 'dates' => self::stock_dates() ) );
		}
		$where = $wpdb->prepare( 'snap_date = %s', $date );
		if ( ! empty( $request['main_code'] ) ) {
			$where .= $wpdb->prepare( ' AND main_code = %s', (string) $request['main_code'] );
		}
		if ( $request['in_stock'] ) {
			$where .= ' AND (stock_nr <> 0 OR stock_available_nr <> 0)';
		}
		$per   = (int) $request['per_page'];
		$page  = (int) $request['page'];
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$cols  = implode( ', ', self::STOCK_COLUMNS );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE {$where} ORDER BY main_code, code LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ), ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = self::with_groups( $rows, array_search( 'code', self::STOCK_COLUMNS, true ) );
		return self::no_cache(
			array(
				'date'        => $date,
				'columns'     => array_merge( self::STOCK_COLUMNS, self::GROUP_COLUMNS ),
				'rows'        => $rows,
				'total'       => $total,
				'page'        => $page,
				'total_pages' => (int) ceil( $total / $per ),
			)
		);
	}

	/** Zusatzspalten (Felix 30.12.): Warengruppe aus dem letzten Artikelabzug, Name = Shop-Kategorie der Gruppe. */
	const GROUP_COLUMNS = array( 'article_group_id', 'article_group' );

	/**
	 * Hängt Warengruppen-ID und -Name an jede Zeile (über die Artikelnummer in Spalte $code_idx).
	 * bexio liefert keine Gruppennamen; der Name ist die oberste Shop-Kategorie, die der Sync dieser Gruppe zuordnet.
	 *
	 * @param array $rows     Zeilen (ARRAY_N).
	 * @param int   $code_idx Index der Artikelnummer.
	 * @return array
	 */
	public static function with_groups( array $rows, $code_idx ) {
		$codes = (array) get_option( BWS_Product_Sync::OPTION_GROUP_CODES, array() );
		$names = $rows ? self::group_names() : array();
		foreach ( $rows as $i => $row ) {
			$gid        = (int) ( $codes[ (string) ( $row[ $code_idx ] ?? '' ) ] ?? 0 );
			$rows[ $i ][] = $gid ? $gid : null;
			$rows[ $i ][] = $gid ? ( $names[ $gid ] ?? '' ) : '';
		}
		return $rows;
	}

	/**
	 * Warengruppen-ID => Name (Kategoriepfad mit den wenigsten Stufen, bei Gleichstand der kürzeste).
	 *
	 * @return array<int,string>
	 */
	public static function group_names() {
		$names = array();
		$best  = array();
		foreach ( BWS_Product_Sync::learned_groups() as $term_id => $gid ) {
			$term = get_term( (int) $term_id, 'product_cat' );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}
			$chain = array_reverse( get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) );
			$path  = array();
			foreach ( $chain as $a ) {
				$t      = get_term( $a, 'product_cat' );
				$path[] = $t && ! is_wp_error( $t ) ? $t->name : '';
			}
			$path[] = $term->name;
			$name   = html_entity_decode( implode( ' > ', array_filter( $path ) ), ENT_QUOTES, 'UTF-8' );
			$rank   = array( count( $path ), strlen( $name ) );
			if ( ! isset( $best[ $gid ] ) || $rank < $best[ $gid ] ) {
				$best[ $gid ]  = $rank;
				$names[ $gid ] = $name;
			}
		}
		return $names;
	}

	private static function stock_dates() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT snap_date FROM ' . self::stock_table() . ' ORDER BY snap_date DESC LIMIT 400' ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	private static function last_run() {
		$last = get_option( self::OPTION_LAST );
		return is_array( $last ) && ! empty( $last['time'] ) ? wp_date( 'c', (int) $last['time'] ) : null;
	}

	/**
	 * GET /bws/v1/sales/status.
	 */
	public static function rest_status() {
		global $wpdb;
		self::install();
		$last  = get_option( self::OPTION_LAST );
		$state = get_option( self::OPTION_STATE );
		$next  = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( self::HOOK, array(), BWS_AS_GROUP ) : false;
		$sales = self::sales_table();
		return self::no_cache(
			array(
				'active'        => (bool) self::active(),
				'since'         => self::since(),
				'initial_done'  => get_option( self::OPTION_DONE ) === self::since(),
				'running'       => is_array( $state ) ? array( 'phase' => $state['phase'], 'queue' => count( $state['queue'] ), 'cursor' => $state['cursor'] ) : null,
				'last'          => is_array( $last ) ? array_merge( $last, array( 'time' => empty( $last['time'] ) ? null : wp_date( 'c', (int) $last['time'] ) ) ) : null,
				'next_run'      => is_int( $next ) ? wp_date( 'c', $next ) : null,
				'rows'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sales}" ), // phpcs:ignore WordPress.DB.PreparedSQL
				'range'         => $wpdb->get_row( "SELECT MIN(doc_date) AS first, MAX(doc_date) AS last FROM {$sales}", ARRAY_A ), // phpcs:ignore WordPress.DB.PreparedSQL
				'stock_dates'   => array_slice( self::stock_dates(), 0, 10 ),
				'version'       => BWS_VERSION,
			)
		);
	}

	/**
	 * POST /bws/v1/sales/status: Lauf jetzt starten (rebuild=true: alles ab Startdatum neu).
	 */
	public static function rest_run( WP_REST_Request $request ) {
		if ( ! self::active() ) {
			return new WP_Error( 'bws_inactive', 'Verkaufsdaten sind ausgeschaltet oder kein Token hinterlegt.', array( 'status' => 400 ) );
		}
		if ( get_option( self::OPTION_STATE ) && ! $request['rebuild'] ) {
			return self::no_cache( array( 'started' => false, 'message' => 'Ein Lauf ist bereits unterwegs.' ) );
		}
		self::start( (bool) $request['rebuild'] );
		return self::no_cache( array( 'started' => true ) );
	}
}
