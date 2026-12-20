<?php
defined( 'ABSPATH' ) || exit;

/**
 * TWINT-Zahlungen in bexio verbuchen (Pascal 20.12.2026, ersetzt den Entscheid vom 23.11.).
 *
 * 1. Zahlung: Sobald die TWINT-Rechnung ausgestellt ist, bucht das Plugin den Bestellbetrag als Zahlung
 *    auf das bexio-Bankkonto «TWINT» (Durchlaufkonto). Die Rechnung steht damit auf «Bezahlt».
 * 2. Kommission: Pro TWINT-Sammelgutschrift (Gutschriftstag) eine Buchung Kommissionsaufwand an TWINT-Konto,
 *    Betrag aus dem Protokoll des TWINT-Plugins (BWS_Twint::expected()).
 * Die Gutschrift selbst (TWINT-Konto an Bank, Netto) kommt über den Bankimport in bexio und wird dort dem
 * TWINT-Konto zugewiesen. Danach steht das TWINT-Konto auf 0.
 *
 * Sicherheit: Es wird nur gebucht, wenn die Rechnung in bexio offen ist und ihr Restbetrag dem Bestelltotal
 * entspricht (±0.05). Sonst Notiz an der Bestellung und Befund in der täglichen Prüfung, keine Buchung.
 */
class BWS_Twint_Booking {

	const HOOK_PAYMENT   = 'bws_twint_payment';
	const HOOK_FEES      = 'bws_twint_fees';
	const FEES_TIME      = '10:30';
	const META_PAYMENT   = '_bws_payment_id';
	const META_ERROR     = '_bws_payment_error';
	const OPT_BANK       = 'bws_twint_bank_account_id';
	const OPT_FEE_ACCT   = 'bws_twint_fee_account_id';
	const OPT_FEES_SINCE = 'bws_twint_fees_since';
	const OPT_FEES       = 'bws_twint_fees_booked';
	const OPT_FEES_ERROR = 'bws_twint_fees_error';
	const STATUS_OPEN    = array( 8, 31 ); // bexio kb_item_status: 8 = offen, 31 = unbezahlt/fällig.
	const STATUS_PAID    = 9;
	const UNCLEAR        = 'Ausgang unklar'; // Ivo H12: bexio kann trotz Fehler gebucht haben.

	public static function init() {
		add_action( self::HOOK_PAYMENT, array( __CLASS__, 'run_payment_job' ), 10, 1 );
		add_action( self::HOOK_FEES, array( __CLASS__, 'run_fees' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_schedule' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/**
	 * POST an bexio ohne automatische Wiederholung im Client (Ivo B1): Bei 5xx/Timeout kann bexio die Buchung
	 * trotzdem ausgeführt haben. Eine Wiederholung läuft nur über den nächsten Job, der vorher den Stand liest.
	 *
	 * @param string $path Pfad.
	 * @param array  $body Daten.
	 * @return mixed
	 * @throws BWS_Exception Bei Fehlern.
	 */
	private static function post_once( $path, array $body ) {
		$client = BWS_Client::instance();
		$before = $client->max_retries;
		$client->max_retries = 0;
		try {
			return $client->post( $path, $body );
		} finally {
			$client->max_retries = $before;
		}
	}

	/**
	 * Unklarer Ausgang: Netzwerk/Timeout (Code 0) oder Serverfehler (5xx) – bexio kann gebucht haben.
	 *
	 * @param BWS_Exception $e Fehler.
	 * @return bool
	 */
	public static function is_ambiguous( BWS_Exception $e ) {
		return 0 === (int) $e->getCode() || (int) $e->getCode() >= 500;
	}

	/** Betrag in Rappen (Ivo H2: Vergleich ohne Float-Rundung). */
	private static function rp( $amount ) {
		return (int) round( (float) $amount * 100 );
	}

	/**
	 * Atomare Sperre über eine eigene Zeile in wp_options (Ivo H13): INSERT IGNORE gelingt nur einem Prozess.
	 * Abgelaufene Sperren (Prozess abgestürzt) werden vorher entfernt.
	 *
	 * @param string $name Name.
	 * @param int    $ttl  Gültigkeit in Sekunden.
	 * @return bool Sperre erhalten.
	 */
	public static function lock( $name, $ttl ) {
		global $wpdb;
		$key   = 'bws_lock_' . $name;
		$until = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		if ( null !== $until && (int) $until < time() ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $key, 'option_value' => $until ) );
		}
		// Wert «Ablaufzeit|Token»: (int) liefert die Ablaufzeit, das Token belegt den Besitz (Ivo H18).
		$value = ( time() + (int) $ttl ) . '|' . wp_generate_password( 12, false );
		$ok    = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $value ) );
		if ( 1 !== (int) $ok ) {
			return false;
		}
		self::$locks[ $name ] = $value;
		return true;
	}

	/** @var string[] Eigene Sperren dieses Prozesses (Name => Wert). */
	private static $locks = array();

	/**
	 * Gibt nur die eigene Sperre frei (Ivo H18). Ist sie abgelaufen und von einem anderen Prozess übernommen, bleibt dessen Sperre.
	 *
	 * @param string $name Name.
	 */
	public static function unlock( $name ) {
		global $wpdb;
		if ( isset( self::$locks[ $name ] ) ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => 'bws_lock_' . $name, 'option_value' => self::$locks[ $name ] ) );
			unset( self::$locks[ $name ] );
		}
	}

	/** Gebuchte Kommissionen frisch aus der Datenbank (nicht aus dem Objekt-Cache eines anderen Prozesses). */
	private static function fees_booked() {
		wp_cache_delete( self::OPT_FEES, 'options' );
		return (array) get_option( self::OPT_FEES, array() );
	}

	public static function payments_enabled() {
		return BWS_Settings::enabled( 'twint_payment' ) && BWS_Settings::enabled( 'twint_invoice' );
	}

	public static function fees_enabled() {
		return self::payments_enabled() && BWS_Settings::enabled( 'twint_fees' );
	}

	public static function ensure_schedule() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$active    = self::fees_enabled() && BWS_Twint::has_log() && BWS_Settings::get( 'api_token' );
		$scheduled = as_next_scheduled_action( self::HOOK_FEES, array(), BWS_AS_GROUP );
		if ( $active && ! $scheduled ) {
			list( $h, $m ) = array_map( 'intval', explode( ':', self::FEES_TIME ) );
			$next          = new DateTime( 'now', wp_timezone() );
			$next->setTime( $h, $m, 0 );
			if ( $next->getTimestamp() <= time() ) {
				$next->modify( '+1 day' );
			}
			as_schedule_recurring_action( $next->getTimestamp(), DAY_IN_SECONDS, self::HOOK_FEES, array(), BWS_AS_GROUP );
		} elseif ( ! $active && $scheduled ) {
			as_unschedule_all_actions( self::HOOK_FEES, array(), BWS_AS_GROUP );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Konten                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * bexio-Bankkonten (für die Auswahl des TWINT-Kontos).
	 *
	 * @return array
	 */
	public static function bank_accounts() {
		$cached = get_transient( BWS_Lookup::CACHE_PREFIX . 'bank_accounts' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data = BWS_Client::instance()->get( '3.0/banking/accounts' );
		$data = is_array( $data ) ? array_values( array_filter( $data, 'is_array' ) ) : array();
		set_transient( BWS_Lookup::CACHE_PREFIX . 'bank_accounts', $data, BWS_Lookup::CACHE_TTL );
		return $data;
	}

	/**
	 * Das bexio-Bankkonto für TWINT: gesetzt per REST, sonst das einzige Bankkonto mit «TWINT» im Namen.
	 *
	 * @return array|null Bankkonto (id, name, account_id …).
	 */
	public static function bank_account() {
		$configured = (int) get_option( self::OPT_BANK, 0 );
		$found      = array();
		foreach ( self::bank_accounts() as $acc ) {
			if ( empty( $acc['id'] ) ) {
				continue;
			}
			if ( $configured ) {
				if ( (int) $acc['id'] === $configured ) {
					return $acc;
				}
				continue;
			}
			if ( false !== stripos( (string) ( $acc['name'] ?? '' ), 'twint' ) ) {
				$found[] = $acc;
			}
		}
		return 1 === count( $found ) ? $found[0] : null;
	}

	/**
	 * Aufwandkonto für die TWINT-Kommission: nur das per REST fest gesetzte Konto (Ivo B5). Keine Ersatzsuche:
	 * der Kontenplan Armatum hat kein 6840, und 6800 ist dort «Abschreibungen» (20.12.2026).
	 *
	 * @return array|null Konto (id, account_no, name).
	 */
	public static function fee_account() {
		$configured = (int) get_option( self::OPT_FEE_ACCT, 0 );
		if ( ! $configured ) {
			return null;
		}
		foreach ( BWS_Lookup::accounts() as $acc ) {
			if ( isset( $acc['id'] ) && (int) $acc['id'] === $configured ) {
				return $acc;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Zahlung pro Rechnung                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Kommt die Bestellung für die automatische Zahlungsbuchung in Frage?
	 *
	 * @param WC_Order $order Bestellung.
	 * @return bool
	 */
	public static function eligible( WC_Order $order ) {
		return self::payments_enabled()
			&& BWS_Invoice::is_twint( $order )
			&& $order->get_date_paid()
			&& ! in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true )
			&& (int) $order->get_meta( BWS_Invoice::META_ID )
			&& ! $order->get_meta( self::META_PAYMENT );
	}

	public static function enqueue( $order_id ) {
		$args = array( (int) $order_id );
		if ( function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( self::HOOK_PAYMENT, $args, BWS_AS_GROUP ) ) {
			as_enqueue_async_action( self::HOOK_PAYMENT, $args, BWS_AS_GROUP );
		}
	}

	/**
	 * Hintergrund-Job: Zahlung buchen.
	 *
	 * @param int $order_id Bestell-ID.
	 * @throws BWS_Exception Damit der Action Scheduler den Job als fehlgeschlagen markiert.
	 */
	public static function run_payment_job( $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order || ! self::eligible( $order ) ) {
			return;
		}
		$args = array( (int) $order_id );
		try {
			$result = self::book( $order, false );
			if ( 'error' === $result['action'] ) {
				return; // Fachlicher Grund (Betrag, Status): steht an der Bestellung, kein erneuter Versuch.
			}
			if ( 'locked' === $result['action'] ) {
				// Ivo H13: Ein anderer Prozess bucht gerade. Später nachsehen (liest dann zuerst den Stand in bexio).
				if ( function_exists( 'as_schedule_single_action' ) && ! BWS_Retry::pending( self::HOOK_PAYMENT, $args ) ) {
					as_schedule_single_action( time() + 6 * MINUTE_IN_SECONDS, self::HOOK_PAYMENT, $args, BWS_AS_GROUP );
				}
				return;
			}
			BWS_Retry::reset( self::HOOK_PAYMENT, $args );
		} catch ( BWS_Exception $e ) {
			$next = BWS_Retry::later( self::HOOK_PAYMENT, $args, $e );
			if ( $next ) {
				if ( 0 === strpos( $e->getMessage(), self::UNCLEAR ) && 1 === BWS_Retry::attempts( self::HOOK_PAYMENT, $args ) ) {
					// Ivo H22/H24: unklarer Ausgang beim ersten Mal an der Bestellung sichtbar, nur einmal.
					$order->add_order_note( 'bexio: TWINT-Zahlung ' . $e->getMessage() . ' Neuer Versuch um ' . wp_date( 'H:i', $next ) . ', er liest zuerst den Stand der Rechnung.' );
				}
				bws_log( 'warning', sprintf( 'TWINT-Zahlung Bestellung #%s: %s – neuer Versuch um %s.', $order->get_order_number(), $e->getMessage(), wp_date( 'H:i', $next ) ) );
				return;
			}
			self::fail( $order, $e->getMessage() );
			throw $e;
		}
	}

	private static function fail( WC_Order $order, $message ) {
		$order->update_meta_data( self::META_ERROR, $message );
		$order->add_order_note( 0 === strpos( $message, self::UNCLEAR ) ? 'bexio: TWINT-Zahlung ' . $message : 'bexio: TWINT-Zahlung nicht verbucht: ' . $message );
		$order->save();
		bws_log( 'error', sprintf( 'TWINT-Zahlung Bestellung #%s: %s', $order->get_order_number(), $message ) );
	}

	/**
	 * Bucht die TWINT-Zahlung auf die bexio-Rechnung der Bestellung.
	 *
	 * @param WC_Order $order   Bestellung.
	 * @param bool     $dry_run Nur prüfen.
	 * @return array{order:string,invoice:string,amount:float,date:string,action:string,reason:string}
	 * @throws BWS_Exception Bei technischen Fehlern (Verbindung, bexio).
	 */
	public static function book( WC_Order $order, $dry_run = false ) {
		$inv_id = (int) $order->get_meta( BWS_Invoice::META_ID );
		$amount = round( (float) $order->get_total() - (float) $order->get_total_refunded(), 2 );
		$paid   = $order->get_date_paid();
		$date   = $paid ? $paid->date_i18n( 'Y-m-d' ) : wp_date( 'Y-m-d' );
		$out    = array(
			'order'   => (string) $order->get_order_number(),
			'invoice' => (string) $order->get_meta( BWS_Invoice::META_NR ),
			'amount'  => $amount,
			'date'    => $date,
			'action'  => '',
			'reason'  => '',
		);
		$skip = function ( $action, $reason ) use ( &$out, $order, $dry_run ) {
			$out['action'] = $action;
			$out['reason'] = $reason;
			if ( ! $dry_run && 'error' === $action && $order->get_meta( self::META_ERROR ) !== $reason ) {
				self::fail( $order, $reason );
			}
			return $out;
		};

		if ( $order->get_meta( self::META_PAYMENT ) ) {
			return $skip( 'skip', 'schon verbucht' );
		}
		if ( ! $inv_id ) {
			return $skip( 'skip', 'keine bexio-Rechnung' );
		}
		$bank = self::bank_account();
		if ( ! $bank ) {
			return $skip( 'error', 'In bexio ist kein eindeutiges Bankkonto «TWINT» vorhanden.' );
		}
		if ( $amount <= 0 ) {
			return $skip( 'error', 'Bestellung vollständig rückerstattet.' );
		}

		$lock = 'twint_pay_' . $order->get_id();
		if ( ! $dry_run && ! self::lock( $lock, 5 * MINUTE_IN_SECONDS ) ) {
			return $skip( 'locked', 'Buchung läuft bereits' );
		}
		try {
			return self::book_locked( $order, $dry_run, $inv_id, $amount, $date, $bank, $out, $skip );
		} finally {
			if ( ! $dry_run ) {
				self::unlock( $lock );
			}
		}
	}

	private static function book_locked( WC_Order $order, $dry_run, $inv_id, $amount, $date, array $bank, array $out, callable $skip ) {
		$invoice = BWS_Client::instance()->get( '2.0/kb_invoice/' . $inv_id );
		if ( ! is_array( $invoice ) || empty( $invoice['id'] ) ) {
			throw new BWS_Exception( 'bexio-Rechnung ' . $inv_id . ' nicht gefunden.' );
		}
		$status    = (int) ( $invoice['kb_item_status_id'] ?? 0 );
		$remaining = isset( $invoice['total_remaining_payments'] ) ? round( (float) $invoice['total_remaining_payments'], 2 ) : round( (float) ( $invoice['total'] ?? 0 ), 2 );

		if ( self::STATUS_PAID === $status || ( in_array( $status, self::STATUS_OPEN, true ) && self::rp( $remaining ) <= 0 ) ) {
			if ( ! $dry_run ) {
				$order->update_meta_data( self::META_PAYMENT, 'manual' );
				$order->delete_meta_data( self::META_ERROR );
				$order->save();
			}
			return $skip( 'skip', 'Rechnung in bexio schon bezahlt' );
		}
		if ( ! in_array( $status, self::STATUS_OPEN, true ) ) {
			return $skip( 'error', sprintf( 'Rechnung %s ist in bexio nicht offen (Status %d).', $out['invoice'], $status ) );
		}
		if ( abs( self::rp( $remaining ) - self::rp( $amount ) ) > 5 ) {
			return $skip( 'error', sprintf( 'Restbetrag der Rechnung %s (%s) passt nicht zum Bestellbetrag (%s). Bitte in bexio prüfen und von Hand verbuchen.', $out['invoice'], number_format( $remaining, 2, '.', '' ), number_format( $amount, 2, '.', '' ) ) );
		}
		if ( $dry_run ) {
			$out['action'] = 'book';
			$out['reason'] = 'auf ' . ( $bank['name'] ?? 'TWINT' );
			return $out;
		}

		try {
			$payment = self::post_once(
				'2.0/kb_invoice/' . $inv_id . '/payment',
				array(
					'date'            => $date,
					'value'           => number_format( $remaining, 2, '.', '' ),
					'bank_account_id' => (int) $bank['id'],
				)
			);
		} catch ( BWS_Exception $e ) {
			if ( self::is_ambiguous( $e ) ) {
				throw new BWS_Exception( self::UNCLEAR . ', bitte in bexio prüfen, ob die Zahlung auf Rechnung ' . $out['invoice'] . ' verbucht ist (' . $e->getMessage() . ').', $e->getCode(), $e->response_body, $e->is_temporary() );
			}
			throw $e;
		}
		if ( ! is_array( $payment ) || empty( $payment['id'] ) ) {
			// Ivo H12: bexio kann gebucht haben. Ein neuer Versuch liest zuerst die Rechnung (bezahlt = nicht nochmals).
			throw new BWS_Exception( self::UNCLEAR . ', bexio-Antwort ohne Zahlungs-ID: bitte in bexio prüfen, ob die Zahlung auf Rechnung ' . $out['invoice'] . ' verbucht ist.', 0, $payment, true );
		}
		$order->update_meta_data( self::META_PAYMENT, (int) $payment['id'] );
		$order->delete_meta_data( self::META_ERROR );
		$order->add_order_note( sprintf( 'bexio: TWINT-Zahlung CHF %s vom %s auf Rechnung %s verbucht (Konto %s).', number_format( $remaining, 2, '.', '\'' ), wp_date( 'd.m.Y', strtotime( $date . ' 12:00:00' ) ), $out['invoice'], $bank['name'] ?? 'TWINT' ) );
		$order->save();
		bws_log( 'info', sprintf( 'Bestellung #%s: TWINT-Zahlung %s auf Rechnung %s verbucht.', $order->get_order_number(), $remaining, $out['invoice'] ) );
		$out['action'] = 'booked';
		return $out;
	}

	/**
	 * TWINT-Bestellungen mit bexio-Rechnung, aber ohne verbuchte Zahlung, bezahlt ab $since.
	 *
	 * @param string $since Y-m-d.
	 * @return WC_Order[]
	 */
	public static function open_orders( $since ) {
		$orders = wc_get_orders(
			array(
				'limit'     => 1000,
				'date_paid' => '>=' . strtotime( $since . ' 00:00:00' ),
				'orderby'   => 'date',
				'order'     => 'ASC',
			)
		);
		return array_values(
			array_filter(
				$orders,
				function ( $o ) {
					return $o instanceof WC_Order && BWS_Invoice::is_twint( $o ) && (int) $o->get_meta( BWS_Invoice::META_ID ) && ! $o->get_meta( self::META_PAYMENT );
				}
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Kommission pro Gutschrift                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Gutschriften mit Kommission, die gebucht werden sollen (Gutschriftstag vorbei, ab Startdatum, noch nicht gebucht).
	 *
	 * @return array[] date, fee, count.
	 */
	public static function due_fees() {
		$since  = (string) get_option( self::OPT_FEES_SINCE, '' );
		$booked = (array) get_option( self::OPT_FEES, array() );
		if ( '' === $since ) {
			return array();
		}
		$today = wp_date( 'Y-m-d' );
		$out   = array();
		foreach ( BWS_Twint::expected( 60 ) as $date => $p ) {
			if ( $date < $since || $date >= $today || isset( $booked[ $date ] ) ) {
				continue;
			}
			$fee = round( (float) $p['fee'], 2 );
			if ( abs( $fee ) < 0.005 ) {
				continue;
			}
			$out[] = array(
				'date'  => $date,
				'fee'   => $fee,
				'count' => count( $p['lines'] ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);
		return $out;
	}

	/**
	 * Bucht die Kommission der fälligen Gutschriften.
	 *
	 * @param bool $dry_run Nur anzeigen.
	 * @return array{entries:array,error:string}
	 */
	public static function run_fees( $dry_run = false ) {
		$result = array(
			'entries' => array(),
			'error'   => '',
		);
		if ( ! self::fees_enabled() ) {
			$result['error'] = 'Kommissionsbuchung ist ausgeschaltet.';
			return $result;
		}
		// Ivo H11: Tageslauf und REST nie gleichzeitig. Fällige Tage und Stand erst innerhalb der Sperre lesen.
		if ( ! $dry_run && ! self::lock( 'twint_fees', 15 * MINUTE_IN_SECONDS ) ) {
			$result['error'] = 'Kommissionsbuchung läuft bereits, bitte später erneut versuchen.';
			return $result;
		}
		try {
			return self::run_fees_locked( $dry_run, $result );
		} finally {
			if ( ! $dry_run ) {
				self::unlock( 'twint_fees' );
			}
		}
	}

	private static function run_fees_locked( $dry_run, array $result ) {
		wp_cache_delete( self::OPT_FEES, 'options' );
		$due = self::due_fees();
		if ( ! $due ) {
			if ( ! $dry_run ) {
				delete_option( self::OPT_FEES_ERROR );
			}
			return $result;
		}
		$pending_date = '';
		try {
			$bank = self::bank_account();
			$fee  = self::fee_account();
			if ( ! $bank || empty( $bank['account_id'] ) ) {
				throw new BWS_Exception( 'In bexio ist kein eindeutiges Bankkonto «TWINT» mit Buchhaltungskonto vorhanden.' );
			}
			if ( ! $fee ) {
				throw new BWS_Exception( 'Kein Aufwandkonto für die TWINT-Kommission gesetzt (REST fee_account_id) oder Konto in bexio nicht gefunden.' );
			}
			foreach ( $due as $d ) {
				$amount = abs( $d['fee'] );
				$entry  = array(
					'debit_account_id'  => $d['fee'] > 0 ? (int) $fee['id'] : (int) $bank['account_id'],
					'credit_account_id' => $d['fee'] > 0 ? (int) $bank['account_id'] : (int) $fee['id'],
					'description'       => sprintf( 'TWINT-Kommission Gutschrift %s (%d Transaktionen)', wp_date( 'd.m.Y', strtotime( $d['date'] . ' 12:00:00' ) ), $d['count'] ),
					'amount'            => $amount,
				);
				$d['entry'] = $entry;
				if ( ! $dry_run ) {
					// Ivo B2: Tag VOR dem Buchen als «pending» vermerken. Bleibt der Ausgang unklar (Timeout, 5xx,
					// Antwort ohne ID), bleibt der Tag so stehen und wird nie automatisch erneut gebucht, sondern
					// als Befund «in bexio prüfen» gemeldet. Nur ein klarer Fehler (4xx) gibt den Tag wieder frei.
					$booked                 = self::fees_booked();
					if ( isset( $booked[ $d['date'] ] ) ) {
						continue; // Inzwischen von einem anderen Lauf gebucht oder vermerkt.
					}
					$booked[ $d['date'] ] = array(
						'id'      => 0,
						'fee'     => $d['fee'],
						'pending' => time(),
					);
					update_option( self::OPT_FEES, $booked, false );
					$pending_date = $d['date'];
					try {
						$res = self::post_once(
							'3.0/accounting/manual_entries',
							array(
								'type'         => 'manual_single_entry',
								'date'         => $d['date'],
								'reference_nr' => 'TWINT ' . $d['date'],
								'entries'      => array( $entry ),
							)
						);
					} catch ( BWS_Exception $e ) {
						if ( ! self::is_ambiguous( $e ) ) {
							$booked = self::fees_booked();
							unset( $booked[ $d['date'] ] );
							update_option( self::OPT_FEES, $booked, false );
							$pending_date = '';
						}
						throw $e;
					}
					if ( ! is_array( $res ) || empty( $res['id'] ) ) {
						throw new BWS_Exception( 'Unerwartete Antwort von bexio beim Buchen der TWINT-Kommission (Gutschrift ' . $d['date'] . '), bitte in bexio prüfen.' );
					}
					$booked               = self::fees_booked();
					$booked[ $d['date'] ] = array(
						'id'  => (int) $res['id'],
						'fee' => $d['fee'],
					);
					update_option( self::OPT_FEES, $booked, false );
					$pending_date = '';
					bws_log( 'info', sprintf( 'TWINT-Kommission %s für Gutschrift %s gebucht.', $d['fee'], $d['date'] ) );
				}
				$result['entries'][] = $d;
			}
			if ( ! $dry_run ) {
				delete_option( self::OPT_FEES_ERROR );
			}
		} catch ( BWS_Exception $e ) {
			$result['error'] = $e->getMessage();
			$pending_now = $pending_date && ! empty( self::fees_booked()[ $pending_date ]['pending'] );
			if ( ! $dry_run && $pending_now ) {
				// Ivo H19/B4: nur wenn der Tag wirklich «pending» steht, erscheint er dort als Befund, nicht doppelt.
				// Fehlende Konten oder Lesefehler bleiben ein eigener Befund.
				delete_option( self::OPT_FEES_ERROR );
				bws_log( 'error', 'TWINT-Kommission: ' . $e->getMessage() );
			} elseif ( ! $dry_run ) {
				update_option(
					self::OPT_FEES_ERROR,
					array(
						'time'    => time(),
						'message' => $e->getMessage(),
					),
					false
				);
				bws_log( 'error', 'TWINT-Kommission: ' . $e->getMessage() );
			}
		}
		return $result;
	}

	/* ------------------------------------------------------------------ */
	/* Prüfung                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Befunde für die tägliche Prüfung.
	 *
	 * @return string[]
	 */
	public static function findings() {
		if ( ! self::payments_enabled() ) {
			return array();
		}
		$out    = array();
		$orders = wc_get_orders(
			array(
				'limit'        => 300,
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
			)
		);
		$errors = array();
		foreach ( $orders as $o ) {
			if ( $o instanceof WC_Order && BWS_Invoice::is_twint( $o ) && $o->get_meta( self::META_ERROR ) && ! $o->get_meta( self::META_PAYMENT ) ) {
				$errors[] = '#' . $o->get_order_number() . ': ' . $o->get_meta( self::META_ERROR );
			}
		}
		if ( $errors ) {
			$out[] = sprintf( "%d TWINT-Zahlung(en) nicht oder nicht sicher in bexio verbucht:\n  %s", count( $errors ), implode( "\n  ", array_slice( $errors, 0, 10 ) ) );
		}
		$expected = self::fees_enabled() ? BWS_Twint::expected( 60 ) : array();
		foreach ( (array) get_option( self::OPT_FEES, array() ) as $date => $b ) {
			if ( ! empty( $b['pending'] ) ) {
				$out[] = sprintf( 'TWINT-Kommission Gutschrift %s (%s): Ausgang unklar, bitte in bexio prüfen, ob sie gebucht ist (wird nicht automatisch wiederholt).', $date, number_format( (float) $b['fee'], 2, '.', '' ) );
			} elseif ( isset( $expected[ $date ] ) && self::rp( $expected[ $date ]['fee'] ) !== self::rp( $b['fee_ack'] ?? $b['fee'] ) ) {
				$out[] = sprintf( 'TWINT-Kommission Gutschrift %s: gebucht %s, laut TWINT-Protokoll jetzt %s (Nachtrag, z. B. Rückerstattung) – Differenz von Hand buchen, danach per REST fee_ack quittieren.', $date, number_format( (float) $b['fee'], 2, '.', '' ), number_format( (float) $expected[ $date ]['fee'], 2, '.', '' ) );
			}
		}
		$fee_error = get_option( self::OPT_FEES_ERROR );
		if ( is_array( $fee_error ) && ! empty( $fee_error['message'] ) ) {
			$out[] = 'TWINT-Kommission nicht gebucht: ' . $fee_error['message'];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* REST                                                                 */
	/* ------------------------------------------------------------------ */

	public static function register_rest() {
		$admin = function () {
			return current_user_can( 'manage_woocommerce' );
		};
		register_rest_route(
			'bws/v1',
			'/twint-payments',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_status' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_run' ),
					'permission_callback' => $admin,
				),
			)
		);
	}

	/**
	 * GET: Konten, offene Zahlungen, fällige und gebuchte Kommissionen.
	 */
	public static function rest_status( WP_REST_Request $request ) {
		try {
			$bank_accounts = array_map(
				function ( $a ) {
					return array(
						'id'         => (int) ( $a['id'] ?? 0 ),
						'name'       => (string) ( $a['name'] ?? '' ),
						'account_id' => (int) ( $a['account_id'] ?? 0 ),
					);
				},
				self::bank_accounts()
			);
			$bank = self::bank_account();
		} catch ( BWS_Exception $e ) {
			return new WP_Error( 'bws_bexio', $e->getMessage(), array( 'status' => 502 ) );
		}
		$fee       = null;
		$fee_error = '';
		try {
			$fee = self::fee_account();
			if ( ! $fee ) {
				$fee_error = (int) get_option( self::OPT_FEE_ACCT, 0 ) ? 'Gesetztes Aufwandkonto gibt es in bexio nicht.' : 'Kein Aufwandkonto gesetzt (POST fee_account_id).'; // Ivo H31.
			}
		} catch ( BWS_Exception $e ) {
			$fee_error = $e->getMessage(); // z. B. Scope «accounting» fehlt: Zahlungen gehen trotzdem.
		}
		$since = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $request['since'] ) ? (string) $request['since'] : wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		return rest_ensure_response(
			array(
				'payments_enabled' => self::payments_enabled(),
				'fees_enabled'     => self::fees_enabled(),
				'bank_account'     => $bank ? array( 'id' => (int) $bank['id'], 'name' => (string) ( $bank['name'] ?? '' ), 'account_id' => (int) ( $bank['account_id'] ?? 0 ) ) : null,
				'bank_accounts'    => $bank_accounts,
				'fee_account_error' => $fee_error ?: null,
				'fee_account'      => $fee ? array( 'id' => (int) $fee['id'], 'account_no' => (string) ( $fee['account_no'] ?? '' ), 'name' => (string) ( $fee['name'] ?? '' ) ) : null,
				'open_orders'      => array_map(
					function ( $o ) {
						return array(
							'order'   => $o->get_order_number(),
							'invoice' => (string) $o->get_meta( BWS_Invoice::META_NR ),
							'amount'  => (float) $o->get_total(),
							'error'   => (string) $o->get_meta( self::META_ERROR ),
						);
					},
					self::open_orders( $since )
				),
				'fees_since'       => (string) get_option( self::OPT_FEES_SINCE, '' ),
				'fees_due'         => self::due_fees(),
				'fees_booked'      => (array) get_option( self::OPT_FEES, array() ),
				'fees_error'       => get_option( self::OPT_FEES_ERROR ) ?: null,
			)
		);
	}

	/**
	 * POST: Konten setzen und/oder offene Zahlungen nachbuchen bzw. Kommissionen buchen.
	 *
	 * Body: bank_account_id, fee_account_id (0 = automatisch), fees_since (Y-m-d), since (Y-m-d, Zahlungen
	 * nachbuchen ab), fees (true = fällige Kommissionen buchen), dry_run (Standard true).
	 */
	public static function rest_run( WP_REST_Request $request ) {
		$p       = (array) $request->get_json_params();
		$dry_run = ! isset( $p['dry_run'] ) || false !== filter_var( $p['dry_run'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		$out     = array( 'dry_run' => $dry_run );

		$save    = array();
		foreach ( array( 'bank_account_id' => self::OPT_BANK, 'fee_account_id' => self::OPT_FEE_ACCT ) as $key => $option ) {
			if ( isset( $p[ $key ] ) ) {
				if ( ! is_numeric( $p[ $key ] ) || (int) $p[ $key ] < 0 ) {
					return new WP_Error( 'bws_invalid', $key . ' ungültig.', array( 'status' => 400 ) );
				}
				// Ivo H4: nur IDs, die es in bexio gibt.
				if ( (int) $p[ $key ] ) {
					try {
						$list = 'bank_account_id' === $key ? self::bank_accounts() : BWS_Lookup::accounts();
					} catch ( BWS_Exception $e ) {
						return new WP_Error( 'bws_bexio', $e->getMessage(), array( 'status' => 502 ) );
					}
					if ( ! in_array( (int) $p[ $key ], array_map( 'intval', wp_list_pluck( $list, 'id' ) ), true ) ) {
						return new WP_Error( 'bws_invalid', $key . ' ' . (int) $p[ $key ] . ' gibt es in bexio nicht.', array( 'status' => 400 ) );
					}
					// Ivo H16: Aufwandkonto darf kein Bankkonto (z. B. das TWINT-Konto) sein.
					if ( 'fee_account_id' === $key ) {
						try {
							$bank_ids = array_map( 'intval', wp_list_pluck( self::bank_accounts(), 'account_id' ) );
						} catch ( BWS_Exception $e ) {
							return new WP_Error( 'bws_bexio', $e->getMessage(), array( 'status' => 502 ) );
						}
						if ( in_array( (int) $p[ $key ], $bank_ids, true ) ) {
							return new WP_Error( 'bws_invalid', 'fee_account_id ist ein Bankkonto, nicht ein Aufwandkonto.', array( 'status' => 400 ) );
						}
					}
				}
				$save[ $option ] = (int) $p[ $key ];
				$out[ $key ]     = (int) $p[ $key ];
			}
		}
		// Ivo H21: falsches Format nicht still ignorieren.
		if ( isset( $p['fee_ack'] ) && ! is_array( $p['fee_ack'] ) ) {
			return new WP_Error( 'bws_invalid', 'fee_ack muss eine Liste von Tagen sein, z. B. ["2026-12-08"].', array( 'status' => 400 ) );
		}
		if ( isset( $p['fee_resolved'] ) && ! is_array( $p['fee_resolved'] ) ) {
			return new WP_Error( 'bws_invalid', 'fee_resolved muss ein Objekt {"JJJJ-MM-TT": ID} sein.', array( 'status' => 400 ) );
		}
		if ( ! $dry_run ) {
			// Ivo H27/H32: Nachbuchen bei ausgeschalteter Zahlungsbuchung (inkl. TWINT-Rechnung) vor dem Speichern ablehnen.
			$pay_on = ( isset( $p['enable_payments'] ) ? filter_var( $p['enable_payments'], FILTER_VALIDATE_BOOLEAN ) : BWS_Settings::enabled( 'twint_payment' ) ) && BWS_Settings::enabled( 'twint_invoice' );
			if ( isset( $p['since'] ) && ! $pay_on ) {
				return new WP_Error( 'bws_disabled', 'TWINT-Zahlungsbuchung ist ausgeschaltet (enable_payments bzw. TWINT-Rechnung).', array( 'status' => 409 ) );
			}
		}
		// Kommission nur mit fest eingestelltem Aufwandkonto (Ivo B5, H30: auch im Probelauf).
		$fees_on   = isset( $p['enable_fees'] ) ? filter_var( $p['enable_fees'], FILTER_VALIDATE_BOOLEAN ) : BWS_Settings::enabled( 'twint_fees' );
		$fee_after = array_key_exists( self::OPT_FEE_ACCT, $save ) ? $save[ self::OPT_FEE_ACCT ] : (int) get_option( self::OPT_FEE_ACCT, 0 );
		if ( $fees_on && ! $fee_after ) {
			return new WP_Error( 'bws_invalid', 'Kommission ist ohne festes Aufwandkonto nicht möglich: zuerst fee_account_id setzen (bzw. nicht auf 0 setzen, solange die Kommission eingeschaltet ist).', array( 'status' => 400 ) );
		}
		// Ivo H17: fee_resolved/fee_ack ändern den Stand nur unter der Sperre des Kommissionslaufs.
		$fee_lock = false;
		if ( ! $dry_run && ( isset( $p['fee_resolved'] ) || isset( $p['fee_ack'] ) ) ) {
			if ( ! self::lock( 'twint_fees', 15 * MINUTE_IN_SECONDS ) ) {
				return new WP_Error( 'bws_busy', 'Kommissionsbuchung läuft gerade, bitte in einigen Minuten erneut senden.', array( 'status' => 409 ) );
			}
			$fee_lock = true;
		}
		// Ivo H23: alles prüfen, bevor etwas gespeichert wird.
		foreach ( array( 'fees_since', 'since' ) as $k ) {
			if ( isset( $p[ $k ] ) && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $p[ $k ] ) ) {
				if ( $fee_lock ) {
					self::unlock( 'twint_fees' );
				}
				return new WP_Error( 'bws_invalid', $k . ' ungültig (JJJJ-MM-TT).', array( 'status' => 400 ) );
			}
		}
		$check = array();
		$err   = self::apply_fee_corrections( $p, true, $check );
		if ( is_wp_error( $err ) ) {
			if ( $fee_lock ) {
				self::unlock( 'twint_fees' );
			}
			return $err;
		}
		try {
			// Ivo H20: erst speichern, wenn beide Konten gültig sind. Ivo H28: innerhalb try/finally, damit die Sperre frei wird.
			if ( ! $dry_run ) {
				foreach ( $save as $option => $id ) {
					$id ? update_option( $option, $id, false ) : delete_option( $option );
				}
			}
			// Einschalten per REST (Ivo H5: Standard aus, erst nach Kontrolle der Konten einschalten).
			foreach ( array( 'enable_payments' => 'twint_payment', 'enable_fees' => 'twint_fees' ) as $key => $setting ) {
				if ( isset( $p[ $key ] ) ) {
					$on = filter_var( $p[ $key ], FILTER_VALIDATE_BOOLEAN );
					if ( ! $dry_run ) {
						BWS_Settings::save( array( $setting => $on ? 'yes' : 'no' ) );
						self::ensure_schedule();
					}
					$out[ $key ] = $on;
				}
			}
			$err = self::apply_fee_corrections( $p, $dry_run, $out );
		} finally {
			if ( $fee_lock ) {
				self::unlock( 'twint_fees' );
			}
		}
		if ( is_wp_error( $err ) ) {
			return $err;
		}
		if ( isset( $p['fees_since'] ) ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $p['fees_since'] ) ) {
				return new WP_Error( 'bws_invalid', 'fees_since ungültig (JJJJ-MM-TT).', array( 'status' => 400 ) );
			}
			if ( ! $dry_run ) {
				update_option( self::OPT_FEES_SINCE, (string) $p['fees_since'], false );
			}
			$out['fees_since'] = (string) $p['fees_since'];
		}

		try {
			if ( isset( $p['since'] ) ) {
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $p['since'] ) ) {
					return new WP_Error( 'bws_invalid', 'since ungültig (JJJJ-MM-TT).', array( 'status' => 400 ) );
				}
				if ( ! $dry_run && ! self::payments_enabled() ) {
					return new WP_Error( 'bws_disabled', 'TWINT-Zahlungsbuchung ist ausgeschaltet (enable_payments).', array( 'status' => 409 ) );
				}
				$out['payments'] = array();
				foreach ( self::open_orders( (string) $p['since'] ) as $order ) {
					if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
						$out['payments'][] = array( 'order' => $order->get_order_number(), 'action' => 'skip', 'reason' => 'Status ' . $order->get_status() );
						continue;
					}
					try {
						$out['payments'][] = self::book( $order, $dry_run );
					} catch ( BWS_Exception $e ) {
						$out['payments'][] = array( 'order' => $order->get_order_number(), 'invoice' => (string) $order->get_meta( BWS_Invoice::META_NR ), 'action' => 'error', 'reason' => $e->getMessage() );
					}
				}
			}
			if ( ! empty( $p['fees'] ) ) {
				$out['fees'] = self::run_fees( $dry_run );
			}
		} catch ( BWS_Exception $e ) {
			$out['error'] = $e->getMessage();
		}
		return rest_ensure_response( $out );
	}

	/**
	 * fee_resolved und fee_ack anwenden (unter der Sperre twint_fees aufgerufen).
	 *
	 * @return true|WP_Error
	 */
	private static function apply_fee_corrections( array $p, $dry_run, array &$out ) {
		// Unklare Kommissionsbuchung nach Kontrolle in bexio auflösen: {"fee_resolved":{"2026-12-08":1234}} = gebucht
		// (ID), 0 = nicht gebucht (wird beim nächsten Lauf neu gebucht).
		if ( isset( $p['fee_resolved'] ) && is_array( $p['fee_resolved'] ) ) {
			$booked = self::fees_booked();
			foreach ( $p['fee_resolved'] as $date => $id ) {
				// Ivo H14: nur unklare (pending) Tage, ID ganzzahlig und nicht negativ.
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) || ! isset( $booked[ $date ] ) || empty( $booked[ $date ]['pending'] ) || ! is_numeric( $id ) || (int) $id < 0 || (string) (int) $id !== (string) $id ) {
					return new WP_Error( 'bws_invalid', 'fee_resolved: ' . $date . ' ist nicht unklar (pending) oder die ID ist ungültig.', array( 'status' => 400 ) );
				}
				if ( (int) $id ) {
					$booked[ $date ] = array( 'id' => (int) $id, 'fee' => $booked[ $date ]['fee'] );
				} else {
					unset( $booked[ $date ] );
				}
			}
			if ( ! $dry_run ) {
				update_option( self::OPT_FEES, $booked, false );
			}
			$out['fee_resolved'] = $p['fee_resolved'];
		}
		// Ivo H15: Nachtrag zu gebuchtem Tag quittieren, nachdem die Differenz von Hand gebucht ist: {"fee_ack":["2026-12-08"]}.
		if ( isset( $p['fee_ack'] ) && is_array( $p['fee_ack'] ) ) {
			$booked   = self::fees_booked();
			$expected = BWS_Twint::expected( 60 );
			foreach ( $p['fee_ack'] as $date ) {
				if ( ! is_string( $date ) || ! isset( $booked[ $date ], $expected[ $date ] ) || ! empty( $booked[ $date ]['pending'] ) ) {
					return new WP_Error( 'bws_invalid', 'fee_ack: ' . ( is_string( $date ) ? $date : '?' ) . ' ist kein gebuchter Tag.', array( 'status' => 400 ) );
				}
				$booked[ $date ]['fee_ack'] = round( (float) $expected[ $date ]['fee'], 2 );
			}
			if ( ! $dry_run ) {
				update_option( self::OPT_FEES, $booked, false );
			}
			$out['fee_ack'] = array_values( $p['fee_ack'] );
		}
		return true;
	}
}
