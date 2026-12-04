<?php
defined( 'ABSPATH' ) || exit;

/**
 * Empfang der Dateinamen aus dem bexio-Kontakt (Userscript «bexio Kundendokumente»).
 *
 * bexio gibt die Dateien im Reiter «Dateien» beim Kontakt über die API nicht heraus (geprüft 28.11.2026).
 * Das Userscript liest die Liste beim Öffnen des Kontakts im Browser und schickt sie mit dem Schlüssel hierher.
 */
class AKD_Bexio {

	const OPT_KEY = 'akd_bexio_key';

	public static function init() {
		add_action( 'admin_post_akd_bexio_files', array( __CLASS__, 'receive' ) );
		add_action( 'admin_post_nopriv_akd_bexio_files', array( __CLASS__, 'receive' ) );
		add_action( 'admin_post_akd_new_key', array( __CLASS__, 'new_key' ) );
	}

	public static function key() {
		$key = get_option( self::OPT_KEY );
		if ( ! $key ) {
			$key = wp_generate_password( 32, false );
			update_option( self::OPT_KEY, $key, false );
		}
		return $key;
	}

	public static function new_key() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'akd_new_key' );
		update_option( self::OPT_KEY, wp_generate_password( 32, false ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AKD_Admin::PAGE . '#akd-script' ) );
		exit;
	}

	/**
	 * Kontakt-ID aus der bexio-Kontaktnummer (z.B. 000030), wenn die Adresse keine ID enthielt.
	 *
	 * @param string $nr Kontaktnummer.
	 * @return int
	 */
	/** id_from_nr mit Zwischenspeicher (1 Tag), damit nicht jedes Öffnen eine Abfrage kostet. */
	public static function id_from_nr_cached( $nr ) {
		$t  = 'akd_nr_' . ltrim( $nr, '0' );
		$id = (int) get_transient( $t );
		if ( ! $id ) {
			$id = self::id_from_nr( $nr );
			if ( $id ) {
				set_transient( $t, $id, DAY_IN_SECONDS );
			}
		}
		return $id;
	}

	/** Letzte Übertragungen für die Fehlersuche (Seite Kundendokumente). */
	public static function remember( $contact, $nr, $url_id, $count ) {
		$log = get_option( 'akd_bexio_log', array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array( 't' => time(), 'c' => (int) $contact, 'nr' => (string) $nr, 'u' => (int) $url_id, 'n' => (int) $count ) );
		update_option( 'akd_bexio_log', array_slice( $log, 0, 20 ), false );
	}

	public static function id_from_nr( $nr ) {
		if ( '' === $nr || ! class_exists( 'BWS_Client' ) ) {
			return 0;
		}
		try {
			foreach ( BWS_Client::instance()->search( '2.0/contact/search', 'nr', $nr ) as $hit ) {
				if ( isset( $hit['nr'] ) && ltrim( (string) $hit['nr'], '0' ) === ltrim( $nr, '0' ) ) {
					return (int) $hit['id'];
				}
			}
		} catch ( Exception $e ) {
			akd_log( 'warning', 'Kontaktnummer ' . $nr . ' nicht gefunden: ' . $e->getMessage() );
		}
		return 0;
	}

	/** Antwort als JSON. */
	private static function out( $code, array $data ) {
		status_header( $code );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $data );
		exit;
	}

	/**
	 * Erwartet POST (JSON oder Formular): key, contact (ID, optional), nr (Kontaktnummer, optional), files (Liste der Dateinamen).
	 */
	public static function receive() {
		$raw  = file_get_contents( 'php://input' );
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) {
			$data = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		list( $code, $out ) = self::handle( $data );
		self::out( $code, $out );
	}

	/**
	 * @param array $data Daten vom Userscript.
	 * @return array [HTTP-Code, Antwort]
	 */
	public static function handle( array $data ) {
		$key = (string) ( $data['key'] ?? '' );
		if ( '' === $key || ! hash_equals( self::key(), $key ) ) {
			return array( 403, array( 'ok' => false, 'msg' => 'Schlüssel falsch. Umschalt+Klick auf die Meldung, um ihn neu einzugeben.' ) );
		}
		$url_id  = absint( $data['contact'] ?? 0 );
		$nr      = preg_replace( '/\D/', '', (string) ( $data['nr'] ?? '' ) );
		// Die Kontaktnummer im Titel («000648 - Name») ist eindeutig; die Zahl aus der Adresse nur Ersatz.
		$contact = $nr ? self::id_from_nr_cached( $nr ) : 0;
		if ( ! $contact ) {
			$contact = $url_id;
		}
		if ( ! $contact ) {
			return array( 400, array( 'ok' => false, 'msg' => 'Kontakt nicht erkannt.' ) );
		}
		$files = isset( $data['files'] ) && is_array( $data['files'] ) ? $data['files'] : array();
		AKD_Index::set_contact_files( $contact, $files );
		self::remember( $contact, $nr, $url_id, count( $files ) );

		$r     = AKD_Docs::evaluate( AKD_Index::files_for( $contact ), time() );
		$redo  = self::recheck_orders( $contact );
		$label = array( 'ok' => 'vollständig', 'pruefen' => 'bitte prüfen', 'fehlt' => 'unvollständig' );
		akd_log( 'info', sprintf( 'bexio-Kontakt %d: %d Datei(en) übertragen, %s.', $contact, count( $files ), $r['status'] ) );
		return array(
			200,
			array(
				'ok'      => true,
				'contact' => $contact,
				'files'   => count( $files ),
				'status'  => $r['status'],
				'msg'     => sprintf( 'Shop, Kontakt %d: %d Datei(en) übernommen – Dokumente %s.', $contact, count( $files ), $label[ $r['status'] ] ?? $r['status'] ) . ( $redo ? ' ' . $redo . ' offene Bestellung(en) neu geprüft.' : '' ),
				'docs'    => array_map( function ( $d ) { return $d['note']; }, $r['docs'] ),
			),
		);
	}

	/**
	 * Offene Bestellungen dieses Kontakts (90 Tage) neu prüfen.
	 *
	 * @param int $contact Kontakt-ID.
	 * @return int Anzahl.
	 */
	public static function recheck_orders( $contact ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 10,
				'status'       => array( 'wc-pending', 'wc-processing', 'wc-on-hold' ),
				'date_created' => '>' . ( time() - 90 * DAY_IN_SECONDS ),
				'meta_key'     => '_bws_contact_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'   => (int) $contact,    // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$n = 0;
		foreach ( $orders as $o ) {
			if ( AKD_Check::run( $o ) ) {
				$n++;
			}
		}
		return $n;
	}
}
