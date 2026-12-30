<?php
defined( 'ABSPATH' ) || exit;

/**
 * Reine Hilfsfunktionen ohne WordPress-Abhängigkeiten (unit-testbar).
 */
class BWS_Util {

	/**
	 * Zerlegt eine Adresszeile in Strasse und Hausnummer.
	 * "Bahnhofstrasse 12a" => ["Bahnhofstrasse", "12a"], "12 Rue du Lac" => ["Rue du Lac", "12"].
	 *
	 * @param string $line Adresszeile.
	 * @return array{0:string,1:string}
	 */
	public static function split_street( $line ) {
		$line = trim( preg_replace( '/\s+/', ' ', (string) $line ) );
		if ( '' === $line ) {
			return array( '', '' );
		}
		// Hausnummer am Ende (CH/DE/AT-Format).
		if ( preg_match( '/^(.+?)\s+(\d+\s?[a-zA-Z]?(?:\s?[-\/]\s?\d+\s?[a-zA-Z]?)?)$/u', $line, $m ) ) {
			return array( trim( $m[1], ' ,' ), str_replace( ' ', '', $m[2] ) );
		}
		// Hausnummer am Anfang (FR/IT-Format).
		if ( preg_match( '/^(\d+\s?[a-zA-Z]?)[\s,]+(.+)$/u', $line, $m ) ) {
			return array( trim( $m[2] ), str_replace( ' ', '', $m[1] ) );
		}
		return array( $line, '' );
	}

	/**
	 * Steuersatz in Prozent aus Betrag und Steuer berechnen (gerundet auf 2 Stellen).
	 *
	 * @param float $net Nettobetrag.
	 * @param float $tax Steuerbetrag.
	 * @return float
	 */
	public static function tax_rate( $net, $tax ) {
		$net = (float) $net;
		if ( abs( $net ) < 0.00001 ) {
			return 0.0;
		}
		return round( (float) $tax / $net * 100, 2 );
	}

	/**
	 * Sucht in einer Liste von bexio-Steuern die mit dem passenden Satz.
	 *
	 * @param float $rate      Satz in Prozent (z.B. 8.1).
	 * @param array $taxes     Liste aus /3.0/taxes, jeweils mit "id" und "value".
	 * @param float $tolerance Erlaubte Abweichung in Prozentpunkten (Rundung von Woo-Beträgen).
	 * @return int|null bexio Steuer-ID oder null.
	 */
	public static function match_tax_id( $rate, array $taxes, $tolerance = 0.1 ) {
		$best      = null;
		$best_diff = PHP_FLOAT_MAX;
		foreach ( $taxes as $tax ) {
			if ( ! isset( $tax['id'], $tax['value'] ) ) {
				continue;
			}
			$diff = abs( (float) $tax['value'] - (float) $rate );
			if ( $diff <= $tolerance && $diff < $best_diff ) {
				$best      = (int) $tax['id'];
				$best_diff = $diff;
			}
		}
		return $best;
	}

	/**
	 * Betrag als String im von bexio erwarteten Format.
	 *
	 * @param float $amount   Betrag.
	 * @param int   $decimals Nachkommastellen.
	 * @return string
	 */
	public static function amount( $amount, $decimals = 6 ) {
		$formatted = number_format( (float) $amount, $decimals, '.', '' );
		$formatted = rtrim( rtrim( $formatted, '0' ), '.' );
		return ( '' === $formatted || '-0' === $formatted ) ? '0' : $formatted;
	}

	/**
	 * Ob ein Auftragstitel die Bestellnummer als eigenständige Zahl enthält.
	 * "12345", "12345 Max Muster", "WooCommerce Bestellung #12345" => ja; "123456" oder "A-112345" => nein.
	 *
	 * @param string $title        Auftragstitel aus bexio.
	 * @param string $order_number WooCommerce-Bestellnummer.
	 * @return bool
	 */
	public static function title_matches_order_number( $title, $order_number ) {
		$order_number = trim( (string) $order_number );
		if ( '' === $order_number ) {
			return false;
		}
		$pattern = '/(?<![0-9A-Za-z])' . preg_quote( $order_number, '/' ) . '(?![0-9A-Za-z])/u';
		return 1 === preg_match( $pattern, (string) $title );
	}

	/**
	 * Fasst Produktinfos zu den wichtigsten Fakten als Stichpunkte zusammen.
	 *
	 * Reihenfolge: Merkmale ("Name: Wert"), dann Aufzählungspunkte aus der Kurz- bzw. Langbeschreibung;
	 * gibt es dort keine Liste, die ersten Sätze der Kurzbeschreibung. Doppelte Punkte werden entfernt.
	 *
	 * @param array  $facts      Merkmal => Wert.
	 * @param string $short_html Kurzbeschreibung (HTML).
	 * @param string $long_html  Beschreibung (HTML).
	 * @param int    $max        Maximale Anzahl Punkte.
	 * @return string[]
	 */
	public static function description_bullets( array $facts, $short_html, $long_html, $max = 10 ) {
		$items = array();
		foreach ( $facts as $label => $value ) {
			$value = self::clean_text( $value );
			if ( '' !== $value ) {
				$items[] = self::clean_text( $label ) . ': ' . $value;
			}
		}
		$list = self::list_items( $short_html );
		if ( ! $list ) {
			$list = self::list_items( $long_html );
		}
		if ( ! $list ) {
			$list = array_slice( self::sentences( $short_html ), 0, 3 );
		}
		$items = array_merge( $items, $list );

		$seen = array();
		$out  = array();
		foreach ( $items as $item ) {
			$item = self::truncate( rtrim( $item, ' .;' ), 200 );
			$key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item ) : strtolower( $item );
			if ( '' === $item || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $item;
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Stichpunkte als HTML-Liste.
	 *
	 * @param string[] $bullets Punkte.
	 * @return string
	 */
	public static function bullets_html( array $bullets ) {
		if ( ! $bullets ) {
			return '';
		}
		$li = array_map(
			function ( $b ) {
				return '<li>' . htmlspecialchars( $b, ENT_QUOTES, 'UTF-8' ) . '</li>';
			},
			$bullets
		);
		return '<ul>' . implode( '', $li ) . '</ul>';
	}

	/**
	 * Texte aller <li>-Elemente.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function list_items( $html ) {
		if ( ! preg_match_all( '#<li[^>]*>(.*?)</li>#is', (string) $html, $m ) ) {
			return array();
		}
		return array_values( array_filter( array_map( array( __CLASS__, 'clean_text' ), $m[1] ), 'strlen' ) );
	}

	/**
	 * Sätze bzw. Zeilen eines Textes.
	 *
	 * @param string $html HTML oder Text.
	 * @return string[]
	 */
	public static function sentences( $html ) {
		$text  = preg_replace( '#<(br|/p|/div|/h\d)[^>]*>#i', "\n", (string) $html );
		$text  = html_entity_decode( strip_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$parts = preg_split( '/(?<=[.!?])\s+(?=[A-ZÄÖÜ0-9])|\n+/u', $text );
		return array_values( array_filter( array_map( array( __CLASS__, 'clean_text' ), (array) $parts ), 'strlen' ) );
	}

	/**
	 * HTML entfernen, Entities dekodieren, Leerraum vereinheitlichen.
	 *
	 * @param string $value Wert.
	 * @return string
	 */
	public static function clean_text( $value ) {
		$value = html_entity_decode( strip_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $value ) );
	}

	/**
	 * Kürzt einen String auf die maximale Feldlänge von bexio.
	 *
	 * @param string $value Text.
	 * @param int    $max   Maximale Länge.
	 * @return string
	 */
	public static function truncate( $value, $max ) {
		$value = trim( (string) $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max );
		}
		return substr( $value, 0, $max );
	}

	/**
	 * Ob eine Bestellung nur Platzhalterdaten enthält (z.B. TWINT Express vor der Zahlung:
	 * "First Last", "123 Main St", "email@example.com").
	 *
	 * @param string $first   Vorname.
	 * @param string $last    Nachname.
	 * @param string $email   E-Mail.
	 * @param string $address Strasse.
	 * @return bool
	 */
	public static function is_placeholder_customer( $first, $last, $email, $address ) {
		$email = strtolower( trim( (string) $email ) );
		if ( '' !== $email && preg_match( '/@example\.(com|org|net)$/', $email ) ) {
			return true;
		}
		$name = strtolower( trim( $first ) . ' ' . trim( $last ) );
		return 'first last' === $name && ( '' === trim( (string) $address ) || '123 main st' === strtolower( trim( $address ) ) );
	}

	/**
	 * Zeitpunkt, bis zu dem eine Etappe arbeiten darf. Der Server zählt sein Zeitlimit (max_execution_time)
	 * ab Beginn des Aufrufs – im selben Aufruf können vorher schon andere Hintergrundaufgaben gelaufen sein.
	 *
	 * @param int $budget Gewünschte Sekunden.
	 * @return int Unix-Timestamp.
	 */
	public static function deadline( $budget ) {
		$until = time() + (int) $budget;
		$limit = (int) ini_get( 'max_execution_time' );
		if ( $limit > 0 ) {
			$start = isset( $_SERVER['REQUEST_TIME'] ) ? (int) $_SERVER['REQUEST_TIME'] : time();
			$until = min( $until, $start + (int) floor( $limit * 0.6 ) );
		}
		return $until;
	}

	/**
	 * Name für Vergleiche: klein, Umlaute ausgeschrieben, Akzente und Satzzeichen entfernt.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function normalize_name( $name ) {
		$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $name ), 'UTF-8' ) : strtolower( trim( (string) $name ) );
		$name = strtr( $name, array( 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss' ) );
		$name = function_exists( 'remove_accents' ) ? remove_accents( $name ) : strtr( $name, array( 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ô' => 'o', 'ù' => 'u', 'û' => 'u' ) );
		$name = preg_replace( '/[^a-z0-9]+/', ' ', $name );
		return trim( preg_replace( '/\s+/', ' ', $name ) );
	}

	/**
	 * Telefonnummer für Vergleiche: nur Ziffern, Schweizer Format ohne Vorwahl +41/0041/0.
	 *
	 * @param string $phone Nummer.
	 * @return string
	 */
	public static function normalize_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		$digits = preg_replace( '/^(0041|41|0)/', '', $digits );
		return strlen( $digits ) >= 8 ? $digits : '';
	}

	/**
	 * Schweizer Mobilnummer (07x)?
	 *
	 * @param string $phone Nummer.
	 * @return bool
	 */
	public static function is_mobile_phone( $phone ) {
		return (bool) preg_match( '/^7[5-9]/', self::normalize_phone( $phone ) );
	}

	/** Produkt-Meta mit früheren Artikelnummern (kommagetrennt), z. B. «GL-39952». */
	const META_SKU_ALIASES = '_bws_sku_aliases';

	/** Produkt-Meta Set (Salome 30.12.): «SKU:Menge, SKU:Menge» – das Set wird in bexio in seine Teile aufgelöst. */
	const META_SET_PARTS = '_bws_set_parts';

	/**
	 * Teile eines Sets: SKU => Menge (leer = kein Set).
	 *
	 * @param WC_Product $product Produkt.
	 * @return array<string,float>
	 */
	public static function set_parts( WC_Product $product ) {
		$raw   = trim( (string) $product->get_meta( self::META_SET_PARTS ) );
		$parts = array();
		foreach ( preg_split( '/[,;\n]+/', $raw ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}
			$qty = 1.0;
			if ( preg_match( '/^(.+?)(?:\s*[:=×]\s*|\s+x\s*)(\d+(?:[.,]\d+)?)$/iu', $chunk, $m ) ) {
				$chunk = trim( $m[1] );
				$qty   = (float) str_replace( ',', '.', $m[2] );
			}
			if ( '' !== $chunk && $qty > 0 ) {
				$parts[ $chunk ] = ( $parts[ $chunk ] ?? 0 ) + $qty;
			}
		}
		return $parts;
	}

	/**
	 * Frühere Artikelnummer => aktuelle SKU (Seriennummer-Kopien in bexio tragen oft noch die alte Nummer
	 * als Produktcode Lieferant).
	 *
	 * @param bool $refresh Neu laden.
	 * @return array<string,string>
	 */
	public static function sku_aliases( $refresh = false ) {
		static $map = null;
		if ( null !== $map && ! $refresh ) {
			return $map;
		}
		global $wpdb;
		$map  = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS aliases, s.meta_value AS sku FROM {$wpdb->postmeta} m JOIN {$wpdb->postmeta} s ON s.post_id = m.post_id AND s.meta_key = '_sku' WHERE m.meta_key = %s AND m.meta_value <> ''", self::META_SKU_ALIASES ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $row ) {
			foreach ( array_filter( array_map( 'trim', explode( ',', (string) $row->aliases ) ) ) as $alias ) {
				if ( '' !== (string) $row->sku && $alias !== $row->sku ) {
					$map[ $alias ] = (string) $row->sku;
				}
			}
		}
		return $map;
	}

	/**
	 * Merkt beim Ändern der SKU die bisherige Nummer als Alias.
	 *
	 * @param WC_Product $product Produkt vor dem Speichern.
	 */
	public static function remember_old_sku( $product ) {
		$changes = $product->get_changes();
		if ( ! array_key_exists( 'sku', $changes ) || ! $product->get_id() ) {
			return;
		}
		$data = $product->get_data();
		$old  = trim( (string) ( $data['sku'] ?? '' ) );
		$new  = trim( (string) $changes['sku'] );
		if ( '' === $old || $old === $new ) {
			return;
		}
		$aliases   = array_filter( array_map( 'trim', explode( ',', (string) $product->get_meta( self::META_SKU_ALIASES ) ) ) );
		$aliases[] = $old;
		$aliases   = array_values( array_unique( array_diff( $aliases, array( $new ) ) ) );
		$product->update_meta_data( self::META_SKU_ALIASES, implode( ',', $aliases ) );
	}

	/**
	 * Laufzeit-Cache leeren (lange Schleifen über tausende Produkte füllen den Objekt-Cache bis zum Speicherlimit).
	 */
	public static function free_memory() {
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
	}

	/**
	 * Mehr als 75 % des PHP-Speicherlimits belegt? Dann Etappe beenden und in der nächsten weitermachen.
	 *
	 * @return bool
	 */
	public static function memory_tight() {
		$limit = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) : 0;
		return (bool) apply_filters( 'bws_memory_tight', $limit > 0 && memory_get_usage( true ) > 0.75 * $limit );
	}
}
