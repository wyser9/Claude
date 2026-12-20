<?php
defined( 'ABSPATH' ) || exit;

/**
 * Stammdaten aus bexio (Steuern, Länder, Währungen, Einheiten, Lager ...), zwischengespeichert als Transient.
 */
class BWS_Lookup {

	const CACHE_PREFIX = 'bws_lookup_';
	const CACHE_TTL    = 12 * HOUR_IN_SECONDS;

	/**
	 * Holt eine Liste aus bexio und cached sie.
	 *
	 * @param string   $key     Cache-Schlüssel.
	 * @param callable $fetcher Liefert die Daten.
	 * @return array
	 */
	private static function cached( $key, callable $fetcher ) {
		$cached = get_transient( self::CACHE_PREFIX . $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data = $fetcher();
		$data = is_array( $data ) ? $data : array();
		set_transient( self::CACHE_PREFIX . $key, $data, self::CACHE_TTL );
		return $data;
	}

	/**
	 * Löscht alle zwischengespeicherten Stammdaten.
	 */
	public static function flush() {
		foreach ( array( 'me', 'taxes', 'pre_taxes', 'countries', 'currencies', 'units', 'stocks', 'stock_places', 'accounts', 'contact_groups', 'languages', 'article_groups', 'bank_accounts' ) as $key ) {
			delete_transient( self::CACHE_PREFIX . $key );
		}
	}

	/**
	 * bexio-Benutzer-ID für user_id/owner_id (Einstellung oder Token-Inhaber).
	 *
	 * @return int
	 */
	public static function user_id() {
		$configured = BWS_Settings::id( 'user_id' );
		if ( $configured ) {
			return $configured;
		}
		$me = self::cached(
			'me',
			function () {
				return BWS_Client::instance()->get( '3.0/users/me' );
			}
		);
		if ( empty( $me['id'] ) ) {
			throw new BWS_Exception( 'bexio-Benutzer konnte nicht ermittelt werden. Bitte Benutzer-ID in den Einstellungen setzen.' );
		}
		return (int) $me['id'];
	}

	/**
	 * Name des bexio-Benutzers (für Kommentare).
	 *
	 * @return string
	 */
	public static function user_name() {
		$me   = self::cached(
			'me',
			function () {
				return BWS_Client::instance()->get( '3.0/users/me' );
			}
		);
		$name = trim( ( $me['firstname'] ?? '' ) . ' ' . ( $me['lastname'] ?? '' ) );
		return '' !== $name ? $name : 'WooCommerce';
	}

	/**
	 * Aktive Umsatzsteuern.
	 *
	 * @return array
	 */
	public static function taxes() {
		return self::cached(
			'taxes',
			function () {
				return BWS_Client::instance()->get(
					'3.0/taxes',
					array(
						'scope' => 'active',
						'types' => 'sales_tax',
					)
				);
			}
		);
	}

	/**
	 * bexio Steuer-ID zu einem Steuersatz.
	 *
	 * @param float $rate Satz in Prozent.
	 * @return int
	 * @throws BWS_Exception Wenn keine passende Steuer existiert.
	 */
	public static function tax_id_for_rate( $rate ) {
		$id = BWS_Util::match_tax_id( $rate, self::taxes() );
		if ( null === $id ) {
			$id = BWS_Settings::id( 'default_tax_id' );
		}
		if ( ! $id ) {
			throw new BWS_Exception( sprintf( 'Keine aktive bexio-Umsatzsteuer mit %s %% gefunden und keine Standard-Steuer konfiguriert.', $rate ) );
		}
		return $id;
	}

	/**
	 * bexio Länder-ID zu ISO-Code (CH, DE, ...).
	 *
	 * @param string $iso ISO 3166 alpha-2.
	 * @return int|null
	 */
	public static function country_id( $iso ) {
		$iso = strtoupper( (string) $iso );
		if ( '' === $iso ) {
			return null;
		}
		$countries = self::cached(
			'countries',
			function () {
				return BWS_Client::instance()->get_all( '2.0/country' );
			}
		);
		foreach ( $countries as $country ) {
			$code = strtoupper( (string) ( $country['iso3166_alpha2'] ?? $country['name_short'] ?? '' ) );
			if ( $code === $iso ) {
				return (int) $country['id'];
			}
		}
		return null;
	}

	/**
	 * bexio Währungs-ID zu ISO-Code (CHF, EUR ...).
	 *
	 * @param string $code Währung.
	 * @return int|null
	 */
	public static function currency_id( $code ) {
		foreach ( self::currencies() as $currency ) {
			if ( strtoupper( (string) $currency['name'] ) === strtoupper( (string) $code ) ) {
				return (int) $currency['id'];
			}
		}
		return null;
	}

	public static function currencies() {
		return self::cached(
			'currencies',
			function () {
				return BWS_Client::instance()->get( '3.0/currencies' );
			}
		);
	}

	public static function units() {
		return self::cached(
			'units',
			function () {
				return BWS_Client::instance()->get_all( '2.0/unit' );
			}
		);
	}

	public static function stocks() {
		return self::cached(
			'stocks',
			function () {
				return BWS_Client::instance()->get_all( '2.0/stock' );
			}
		);
	}

	public static function stock_places() {
		return self::cached(
			'stock_places',
			function () {
				try {
					return BWS_Client::instance()->get_all( '2.0/stock_place' );
				} catch ( BWS_Exception $e ) {
					if ( 404 !== $e->getCode() ) {
						throw $e;
					}
					return BWS_Client::instance()->get_all( '2.0/stock_places' );
				}
			}
		);
	}

	/**
	 * Aktive Vorsteuern (für tax_expense_id).
	 *
	 * @return array
	 */
	public static function pre_taxes() {
		return self::cached(
			'pre_taxes',
			function () {
				return BWS_Client::instance()->get(
					'3.0/taxes',
					array(
						'scope' => 'active',
						'types' => 'pre_tax',
					)
				);
			}
		);
	}

	/**
	 * Aufwandkonto für neue Artikel: Einstellung, sonst Konto 4200 (Einkauf Handelsware).
	 *
	 * @return int|null
	 */
	public static function expense_account_id() {
		$configured = BWS_Settings::id( 'expense_account_id' );
		if ( $configured ) {
			return $configured;
		}
		foreach ( self::accounts() as $account ) {
			if ( isset( $account['account_no'], $account['id'] ) && '4200' === (string) $account['account_no'] ) {
				return (int) $account['id'];
			}
		}
		return null;
	}

	/**
	 * Vorsteuer für neue Artikel: Einstellung, sonst Steuer mit Code VM81.
	 *
	 * @return int|null
	 */
	public static function tax_expense_id() {
		$configured = BWS_Settings::id( 'tax_expense_id' );
		if ( $configured ) {
			return $configured;
		}
		foreach ( self::pre_taxes() as $tax ) {
			foreach ( array( 'code', 'name' ) as $field ) {
				if ( isset( $tax[ $field ], $tax['id'] ) && 'VM81' === strtoupper( trim( (string) $tax[ $field ] ) ) ) {
					return (int) $tax['id'];
				}
			}
		}
		return null;
	}

	public static function accounts() {
		return self::cached(
			'accounts',
			function () {
				return BWS_Client::instance()->get( '3.0/accounts', array( 'limit' => 2000 ) );
			}
		);
	}

	public static function contact_groups() {
		return self::cached(
			'contact_groups',
			function () {
				return BWS_Client::instance()->get_all( '2.0/contact_group' );
			}
		);
	}

	public static function languages() {
		return self::cached(
			'languages',
			function () {
				return BWS_Client::instance()->get_all( '2.0/language' );
			}
		);
	}

	/** Mögliche Pfade der Warengruppen-Liste (nicht öffentlich dokumentiert, darum mehrere). */
	const ARTICLE_GROUP_PATHS = array( '2.0/article_group', '2.0/article_groups', '3.0/article_groups', '3.0/article-groups', '2.0/article/group', '3.0/item_groups', '2.0/product_group', '3.0/product_groups' );

	/**
	 * Warengruppen (Artikelgruppen) aus bexio: [ 'path' => gefundener Pfad|null, 'groups' => [...] ].
	 * Antwortet kein Pfad, bleibt die Liste leer (1 Tag zwischengespeichert, dann neuer Versuch).
	 *
	 * @return array
	 */
	public static function article_groups() {
		$cached = get_transient( self::CACHE_PREFIX . 'article_groups' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$client = BWS_Client::instance();
		$tried  = array();
		$temp   = false; // Vorübergehender Fehler (5xx, 429, Netz): nur kurz merken.
		$found  = null;
		$client->max_retries = 0; // Optionale Abfrage: keine Wartezeiten im Produkt-Job (Ivo N1).
		$client->timeout     = 8;
		try {
			foreach ( apply_filters( 'bws_article_group_paths', self::ARTICLE_GROUP_PATHS ) as $path ) {
				try {
					$list = $client->get( $path );
				} catch ( BWS_Exception $e ) {
					$code           = (int) $e->getCode();
					$tried[ $path ] = $code;
					if ( $e->is_temporary() || 0 === $code || 429 === $code || $code >= 500 ) {
						$temp = true;
						break; // Ivo: Wartung/Netzfehler -> nicht alle Pfade abwarten.
					}
					continue;
				}
				if ( is_array( $list ) && isset( $list['data'] ) && is_array( $list['data'] ) ) {
					$list = $list['data'];
				}
				// Nur eine Liste von Gruppen zählt (Ivo N2), ein einzelnes Objekt nicht.
				if ( is_array( $list ) && $list && array_values( $list ) === $list && isset( $list[0]['id'] ) ) {
					$found = array( 'path' => $path, 'groups' => array_values( array_filter( $list, 'is_array' ) ), 'tried' => $tried );
					break;
				}
				$tried[ $path ] = 'keine Liste';
			}
		} finally {
			$client->max_retries = null;
			$client->timeout     = null;
		}
		if ( $found ) {
			set_transient( self::CACHE_PREFIX . 'article_groups', $found, self::CACHE_TTL );
			return $found;
		}
		$result = array( 'path' => null, 'groups' => array(), 'tried' => $tried );
		if ( $temp ) {
			bws_log( 'warning', 'Warengruppen aus bexio vorübergehend nicht abrufbar (' . wp_json_encode( $tried ) . '), neuer Versuch in 10 Minuten.' );
		}
		set_transient( self::CACHE_PREFIX . 'article_groups', $result, $temp ? 10 * MINUTE_IN_SECONDS : self::CACHE_TTL );
		return $result;
	}
}
