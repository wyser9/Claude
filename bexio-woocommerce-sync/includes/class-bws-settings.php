<?php
defined( 'ABSPATH' ) || exit;

/**
 * Zugriff auf die Plugin-Einstellungen (Option "bws_settings").
 */
class BWS_Settings {

	const OPTION = 'bws_settings';

	/**
	 * Standardwerte.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_token'          => '',
			'sync_products'      => 'yes',
			'stock_mode'         => 'from_bexio', // from_bexio | to_bexio | off.
			'stock_import_time'  => '03:00',
			'stock_field'        => 'stock_nr', // stock_nr | stock_available_nr.
			'sync_orders'        => 'yes',
			'status_from_bexio'  => 'yes', // Bezahlt/Erledigt aus bexio in die Bestellung übernehmen.
			'tracking_to_bexio'  => 'yes', // Post-Sendungsnummer als Kommentar in den bexio-Auftrag.
			'cancel_to_bexio'    => 'yes', // Storno im Shop: Kommentar in bexio + Hinweis an den Shop.
			'payment_reminder_days' => 10, // Hinweis bei unbezahlter Vorkasse nach X Tagen (0 = aus).
			'customer_reminder_days' => 7, // Zahlungserinnerung mit Bankdaten an den Kunden nach X Tagen (0 = aus).
			'refund_to_bexio'    => 'yes', // Rückerstattung im Shop: Kommentar in bexio + Hinweis an den Shop.
			'notify_email'       => '', // Empfänger der Hinweise (leer = Admin-E-Mail).
			'health_mail'        => 'yes', // Tägliche Warn-Mail, wenn ein Abgleich nicht läuft.
			'twint_invoice'      => 'yes', // TWINT-Bestellungen: Rechnung in bexio aus dem Auftrag erstellen und ausstellen.
			'twint_payment'      => 'no',  // TWINT: Zahlung auf das bexio-Konto «TWINT» verbuchen (Pascal 20.12.2026). Einschalten nach Kontrolle der Konten (REST enable_payments).
			'twint_fees'         => 'no',  // TWINT: Kommission pro Gutschrift als Buchung (Aufwand an TWINT-Konto).
			'twint_payout_mail'  => 'yes', // Mail am Gutschriftstag: welche Bestellungen die TWINT-Sammelgutschrift enthält.
			'order_statuses'     => array( 'on-hold', 'processing', 'completed' ), // Pascal 02.01.2027: immer übertragen.
			'price_mode'         => function_exists( 'wc_prices_include_tax' ) && wc_prices_include_tax() ? 'gross' : 'net',
			'sku_fallback'       => 'yes',
			'user_id'            => '',
			'unit_id'            => '',
			'stock_id'           => '',
			'stock_place_id'     => '',
			'account_id'         => '',
			'expense_account_id' => '', // Leer = Konto 4200 automatisch.
			'tax_expense_id'     => '', // Leer = Vorsteuer VM81 automatisch.
			'new_article_stock'  => 'yes', // Neue Artikel als Lagerartikel anlegen.
			'description_bullets' => 'yes', // bexio-Beschreibung als Stichpunkte.
			'serial_to_order'    => 'yes', // Bestellte Waffe an Lager: Kopie mit Seriennummer in den bexio-Auftrag.
			'serial_categories'  => array(), // Kategorien der Seriennummer-Artikel (leer = Waffen, Waffenzubehör, Laser).
			'category_groups'    => array(), // Produktkategorie-ID => bexio Artikelgruppen-ID.
			'auto_article_group' => 'yes', // Neue bexio-Artikel: Warengruppe = gleichnamige Produktkategorie.
			'default_tax_id'     => '',
			'contact_group_id'   => '',
			'language_id'        => '',
			'order_title_prefix' => 'WooCommerce Bestellung',
			'special_order_note' => 'Diese Waffe bestellen wir extra für dich. Trittst du vom Kauf zurück oder wird die Bewilligung abgelehnt, behalten wir 10 % des Kaufpreises, höchstens CHF 300 für unsere Umtriebe und zahlen dir den Rest der Anzahlung zurück (AGB, «Reservation bei Bewilligungspflicht»).',
			'update_contacts'    => 'no',
			'sales_import'       => 'yes', // Verkaufsdaten + Lager-Tagesstand jede Nacht aus bexio (REST bws/v1/sales, bws/v1/stock).
			'sales_since'        => '2024-01-01', // Belege ab diesem Datum.
			'sales_offers'       => 'no', // Angebote mitnehmen.
		);
	}

	/**
	 * Alle Einstellungen.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Einzelne Einstellung.
	 *
	 * @param string $key     Schlüssel.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		// Token kann alternativ per wp-config.php gesetzt werden (empfohlen).
		if ( 'api_token' === $key && defined( 'BEXIO_API_TOKEN' ) && BEXIO_API_TOKEN ) {
			return BEXIO_API_TOKEN;
		}
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Ja/Nein-Einstellung.
	 *
	 * @param string $key Schlüssel.
	 * @return bool
	 */
	public static function enabled( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Richtung des Lagerabgleichs: "from_bexio" (bexio führt), "to_bexio" (WooCommerce führt) oder "off".
	 *
	 * @return string
	 */
	public static function stock_mode() {
		$mode = self::get( 'stock_mode' );
		return in_array( $mode, array( 'from_bexio', 'to_bexio', 'off' ), true ) ? $mode : 'from_bexio';
	}

	/**
	 * Ganzzahlige ID-Einstellung oder null.
	 *
	 * @param string $key Schlüssel.
	 * @return int|null
	 */
	public static function id( $key ) {
		$value = self::get( $key );
		return ( '' === $value || null === $value ) ? null : (int) $value;
	}

	/**
	 * Speichert Einstellungen.
	 *
	 * @param array $values Werte.
	 */
	public static function save( array $values ) {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}
}
