<?php
/**
 * Verkaufspreis der Seriennummer-Kopien folgt dem Shop (Pascal 02.01.2027: Shop und bexio immer gleich).
 *
 * Der Produkt-Abgleich schreibt den Preis nur auf den Hauptartikel. Kopien (bexio-Artikel, deren
 * «Produktcode Lieferant» die Shop-SKU trägt, z. B. Waffen je Seriennummer) behielten bisher ihren alten
 * Preis, auch bei Beginn und Ende einer Aktion. Ab 1.16.16:
 *  - nach jedem Produkt-Abgleich erhalten alle Kopien den aktuellen Shop-Preis (Aktionspreis, solange
 *    die Aktion läuft – WooCommerce speichert das Produkt bei Beginn/Ende, das löst den Abgleich aus);
 *  - der nächtliche Lagerimport vergleicht Hauptartikel und Kopien mit dem Shop, korrigiert
 *    Abweichungen (Shop gilt) und meldet sie in der Tagesprüfung.
 *
 * Kopien mit bewusst eigenem Preis bleiben unverändert:
 *  - die Kopie hat ein eigenes Shop-Produkt (Kommission, Occasion mit eigener SKU),
 *  - Artikelnummer endet auf -OCC,
 *  - Hauptprodukt mit Meta _bws_copy_price_own = yes,
 *  - Artikelnummer in der Option bws_copy_price_keep (Liste) oder per Filter bws_copy_price_keep.
 *
 * @package BexioWooSync
 */

defined( 'ABSPATH' ) || exit;

class BWS_Copy_Prices {

	const HOOK          = 'bws_copy_prices';
	const OPTION_SENT   = 'bws_copy_prices_sent';
	const OPTION_KEEP   = 'bws_copy_price_keep';
	const OPTION_REPORT = 'bws_price_check';
	const META_OWN      = '_bws_copy_price_own';
	const MAX_LIST      = 50;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_job' ), 10, 1 );
	}

	/**
	 * Behält die Kopie ihren eigenen Preis?
	 *
	 * @param string     $code    Artikelnummer der Kopie.
	 * @param WC_Product $product Hauptprodukt.
	 * @return bool
	 */
	public static function keep( $code, WC_Product $product ) {
		$code = (string) $code;
		$keep = 'yes' === $product->get_meta( self::META_OWN )
			|| preg_match( '/-OCC$/i', $code )
			|| in_array( strtoupper( $code ), array_map( 'strtoupper', (array) get_option( self::OPTION_KEEP, array() ) ), true );
		if ( ! $keep ) {
			$own = wc_get_product_id_by_sku( $code );
			$keep = $own && (int) $own !== (int) $product->get_id();
		}
		return (bool) apply_filters( 'bws_copy_price_keep', $keep, $code, $product );
	}

	/**
	 * Kopien eines Produkts (bexio-ID => Artikelnummer), ohne solche mit eigenem Preis.
	 *
	 * @param WC_Product $product Produkt.
	 * @return array<int,string>
	 */
	public static function copies( WC_Product $product ) {
		$sku = BWS_Product_Sync::sku( $product );
		if ( '' === $sku ) {
			return array();
		}
		$all    = (array) get_option( BWS_Order_Sync::OPTION_SERIAL_COPIES, array() );
		$copies = (array) ( $all[ $sku ] ?? array() );
		if ( ! $copies ) {
			foreach ( $all as $main => $list ) {
				if ( 0 === strcasecmp( (string) $main, $sku ) ) {
					$copies = (array) $list;
					break;
				}
			}
		}
		$out = array();
		foreach ( $copies as $id => $code ) {
			if ( (int) $id && ! self::keep( $code, $product ) ) {
				$out[ (int) $id ] = (string) $code;
			}
		}
		return $out;
	}

	/**
	 * Nach dem Produkt-Abgleich: Preis auf die Kopien schreiben (nur wenn er sich seit dem letzten Mal geändert hat).
	 *
	 * @param WC_Product $product Produkt.
	 * @param bool       $force   Auch schreiben, wenn der letzte gesendete Preis gleich ist (nächtlicher Abgleich).
	 * @return int Anzahl geänderter Kopien.
	 */
	public static function after_sync( WC_Product $product, $force = false ) {
		if ( ! BWS_Settings::enabled( 'sync_products' ) || ! BWS_Settings::get( 'api_token' ) ) {
			return 0;
		}
		$copies = self::copies( $product );
		if ( ! $copies ) {
			return 0;
		}
		$price   = round( BWS_Product_Sync::current_price( $product ), 2 );
		$sent    = (array) get_option( self::OPTION_SENT, array() );
		$changed = 0;
		$client  = BWS_Client::instance();
		foreach ( $copies as $id => $code ) {
			if ( ! $force && isset( $sent[ $id ] ) && abs( (float) $sent[ $id ] - $price ) < 0.005 ) {
				continue;
			}
			try {
				$article = $client->get( '2.0/article/' . $id );
				$old     = round( (float) ( $article['sale_price'] ?? 0 ), 2 );
				if ( abs( $old - $price ) >= 0.005 ) {
					$client->post(
						'2.0/article/' . $id,
						array(
							'intern_code' => (string) ( $article['intern_code'] ?? $code ),
							'intern_name' => (string) ( $article['intern_name'] ?? '' ),
							'sale_price'  => BWS_Util::amount( $price, 2 ),
						)
					);
					$changed++;
					bws_log( 'info', sprintf( 'Seriennummer %s (%s): Verkaufspreis in bexio %s -> %s (Shop).', $code, BWS_Product_Sync::sku( $product ), number_format( $old, 2, '.', '' ), number_format( $price, 2, '.', '' ) ) );
				}
				$sent[ $id ] = $price;
			} catch ( BWS_Exception $e ) {
				unset( $sent[ $id ] );
				bws_log( 'warning', sprintf( 'Seriennummer %s (%s): Preis nicht nach bexio übertragen – %s', $code, BWS_Product_Sync::sku( $product ), $e->getMessage() ) );
			}
		}
		update_option( self::OPTION_SENT, $sent, false );
		return $changed;
	}

	/**
	 * Hintergrund-Job aus dem nächtlichen Abgleich.
	 *
	 * @param int $product_id Produkt-ID.
	 */
	public static function run_job( $product_id ) {
		$product = wc_get_product( (int) $product_id );
		if ( $product ) {
			self::after_sync( $product, true );
		}
	}

	public static function enqueue( $product_id ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			self::run_job( $product_id );
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, array( (int) $product_id ), BWS_AS_GROUP ) ) {
			as_enqueue_async_action( self::HOOK, array( (int) $product_id ), BWS_AS_GROUP );
		}
	}

	/**
	 * Nächtlicher Vergleich für einen bexio-Artikel (aus dem Lagerimport).
	 *
	 * @param array           $article bexio-Artikel (kompakt, mit sale_price).
	 * @param WC_Product|null $product Gefundenes Shop-Produkt.
	 * @param array           $serials Kopien je Hauptartikel-Nummer (mit prices).
	 * @param array           $stats   Zusammenfassung (wird ergänzt: prices.main, prices.copies).
	 */
	public static function check( array $article, $product, array $serials, array &$stats ) {
		if ( ! $product instanceof WC_Product || ! array_key_exists( 'sale_price', $article ) || ! BWS_Settings::enabled( 'sync_products' ) ) {
			return;
		}
		if ( (int) $product->get_meta( BWS_Product_Sync::META_ARTICLE_ID ) !== (int) ( $article['id'] ?? 0 ) || ! BWS_Product_Sync::is_syncable( $product ) ) {
			return; // Nur der verknüpfte Hauptartikel.
		}
		if ( ! isset( $stats['prices'] ) ) {
			$stats['prices'] = array( 'main' => array(), 'copies' => array(), 'main_n' => 0, 'copies_n' => 0 );
		}
		$shop = round( BWS_Product_Sync::current_price( $product ), 2 );
		$sku  = BWS_Product_Sync::sku( $product );
		$bx   = round( (float) $article['sale_price'], 2 );
		if ( abs( $bx - $shop ) >= 0.005 ) {
			$stats['prices']['main_n']++;
			if ( count( $stats['prices']['main'] ) < self::MAX_LIST ) {
				$stats['prices']['main'][] = sprintf( '%s: bexio %s, Shop %s', $sku, number_format( $bx, 2, '.', '' ), number_format( $shop, 2, '.', '' ) );
			}
			BWS_Product_Sync::enqueue( $product->get_id() ); // Shop gilt: Abgleich schreibt den Shop-Preis (und danach die Kopien).
			return;
		}
		$code   = trim( (string) ( $article['intern_code'] ?? '' ) );
		$prices = (array) ( $serials[ $code ]['prices'] ?? array() );
		$codes  = (array) ( $serials[ $code ]['copies'] ?? array() );
		$wrong  = false;
		foreach ( $prices as $id => $price ) {
			$copy = (string) ( $codes[ $id ] ?? '' );
			if ( '' === $copy || self::keep( $copy, $product ) ) {
				continue;
			}
			$price = round( (float) $price, 2 );
			if ( abs( $price - $shop ) >= 0.005 ) {
				$wrong = true;
				$stats['prices']['copies_n']++;
				if ( count( $stats['prices']['copies'] ) < self::MAX_LIST ) {
					$stats['prices']['copies'][] = sprintf( '%s (%s): bexio %s, Shop %s', $copy, $sku, number_format( $price, 2, '.', '' ), number_format( $shop, 2, '.', '' ) );
				}
			}
		}
		if ( $wrong ) {
			self::enqueue( $product->get_id() );
		}
	}

	/**
	 * Ergebnis des nächtlichen Abgleichs speichern.
	 *
	 * @param array $stats Zusammenfassung des Lagerimports.
	 */
	public static function save_report( array $stats ) {
		if ( ! isset( $stats['prices'] ) ) {
			return;
		}
		update_option( self::OPTION_REPORT, array( 'time' => time() ) + $stats['prices'], false );
	}

	/**
	 * Befund für die Tagesprüfung (nur wenn der letzte Abgleich höchstens 2 Tage alt ist).
	 *
	 * @return string
	 */
	public static function finding() {
		$r = get_option( self::OPTION_REPORT );
		if ( ! is_array( $r ) || empty( $r['time'] ) || $r['time'] < time() - 2 * DAY_IN_SECONDS ) {
			return '';
		}
		$lines = array_merge( (array) ( $r['main'] ?? array() ), (array) ( $r['copies'] ?? array() ) );
		if ( ! $lines ) {
			return '';
		}
		return sprintf(
			"Preisabgleich Shop–bexio: %d Hauptartikel und %d Seriennummer-Kopien wichen ab und wurden auf den Shop-Preis gesetzt (Preis in bexio geändert? Dann im Shop nachführen):\n  %s",
			(int) ( $r['main_n'] ?? 0 ),
			(int) ( $r['copies_n'] ?? 0 ),
			implode( "\n  ", array_slice( $lines, 0, 25 ) ) . ( count( $lines ) > 25 ? "\n  …" : '' )
		);
	}
}
