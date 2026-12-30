<?php
/**
 * Einkaufsbestellungen (bexio 3.0/purchase_orders) nur lesen, mit Positionen.
 *
 * Pascal 27.12.2026: Auswertung der Einkaufsbestellungen pro Marke und Lieferant. Der bexio-Listenexport enthält
 * nur Titel, deshalb liefert diese Route die Positionen. Schreibt nichts nach bexio.
 *
 * @package Bexio_WooCommerce_Sync
 */

defined( 'ABSPATH' ) || exit;

class BWS_Purchase_Orders {

	const PATH = '3.0/purchase_orders';

	/** Sekunden je Anfrage, danach Teilergebnis mit next_offset (Cloudflare bricht nach 100 s ab). */
	const BUDGET = 20;

	/** Kopf-Felder, die übernommen werden, falls vorhanden (bexio benennt sie je nach Version leicht anders). */
	const HEAD_KEYS = array( 'id', 'document_nr', 'title', 'status', 'status_id', 'kb_item_status_id', 'is_valid_from', 'delivery_date', 'contact_id', 'supplier_id', 'contact_sub_id', 'currency_id', 'currency', 'total_net', 'total_gross', 'total', 'mwst_type', 'mwst_is_net', 'created_at', 'updated_at' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function register_rest() {
		register_rest_route(
			'bws/v1',
			'/purchase-orders',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' );
				},
				'callback'            => array( __CLASS__, 'rest_list' ),
				'args'                => array(
					'offset'    => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
					'limit'     => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 25 ),
					'positions' => array( 'type' => 'boolean', 'default' => true ),
					'raw'       => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);
	}

	/**
	 * GET bws/v1/purchase-orders?offset=0&limit=20: eine Seite Bestellungen (nach ID), je Bestellung Kopf + Positionen.
	 * raw=1 gibt die erste Bestellung unverändert zurück (Feldnamen prüfen).
	 */
	public static function rest_list( WP_REST_Request $request ) {
		$orders = array();
		$rows   = array();
		try {
			$client = BWS_Client::instance();
			$client->max_retries = 1; // Ivo 1.16.9: keine langen Wartezeiten in einer Web-Anfrage.
			$client->timeout     = 15;
			$until  = time() + self::BUDGET;
			$list   = $client->get( self::PATH, array( 'limit' => (int) $request['limit'], 'offset' => (int) $request['offset'], 'order_by' => 'id' ) );
			$list   = is_array( $list ) ? array_values( $list ) : array();
			if ( $request['raw'] ) {
				if ( ! $list || empty( $list[0]['id'] ) ) {
					return new WP_Error( 'bws_purchase_orders', 'Keine Einkaufsbestellung an dieser Stelle.', array( 'status' => 404 ) );
				}
				$one = $client->get( self::PATH . '/' . (int) $list[0]['id'] );
				return rest_ensure_response( array( 'list_item' => $list[0] ?? null, 'show' => $one ) );
			}
			$articles = get_option( 'bws_sales_articles', array() );
			$orders   = array();
			$rows     = array();
			$done     = 0;
			foreach ( $list as $item ) {
				if ( ! is_array( $item ) ) {
					$done++;
					continue;
				}
				if ( $done > 0 && time() >= $until ) {
					break; // Zeitbudget: Rest kommt mit next_offset.
				}
				$done++;
				$po = $item;
				if ( $request['positions'] && empty( $item['positions'] ) && ! empty( $item['id'] ) ) {
					$po = $client->get( self::PATH . '/' . (int) $item['id'] );
				}
				$head = array();
				foreach ( self::HEAD_KEYS as $k ) {
					if ( array_key_exists( $k, (array) $po ) ) {
						$head[ $k ] = is_scalar( $po[ $k ] ) || null === $po[ $k ] ? $po[ $k ] : wp_json_encode( $po[ $k ] );
					}
				}
				$contact = (int) ( $po['contact_id'] ?? $po['supplier_id'] ?? 0 );
				$head['supplier'] = $contact ? self::contact_name( $contact ) : '';
				$orders[] = $head;
				foreach ( (array) ( $po['positions'] ?? array() ) as $pos ) {
					$row = array( 'order_id' => $head['id'] ?? null, 'document_nr' => $head['document_nr'] ?? '' );
					foreach ( (array) $pos as $k => $v ) {
						$row[ $k ] = is_scalar( $v ) || null === $v ? $v : wp_json_encode( $v );
					}
					$aid = (int) ( $pos['article_id'] ?? 0 );
					if ( $aid && isset( $articles[ $aid ] ) ) {
						$row['article_code'] = $articles[ $aid ][0];
						$row['main_code']    = $articles[ $aid ][1];
					}
					$rows[] = $row;
				}
			}
			return rest_ensure_response(
				array(
					'offset'      => (int) $request['offset'],
					'count'       => count( $list ),
					'next_offset' => $done < count( $list ) || count( $list ) === (int) $request['limit'] ? (int) $request['offset'] + $done : null,
					'complete'    => $done === count( $list ),
					'orders'      => $orders,
					'positions'   => $rows,
				)
			);
		} catch ( BWS_Exception $e ) {
			if ( ! empty( $orders ) ) {
				// Teilergebnis zurückgeben, nächste Seite ab der fehlgeschlagenen Bestellung.
				return rest_ensure_response( array( 'offset' => (int) $request['offset'], 'count' => count( $orders ), 'next_offset' => (int) $request['offset'] + count( $orders ), 'complete' => false, 'error' => $e->getMessage(), 'orders' => $orders, 'positions' => $rows ) );
			}
			return new WP_Error( 'bws_purchase_orders', $e->getMessage(), array( 'status' => 403 === $e->getCode() || 401 === $e->getCode() ? 403 : 502 ) );
		}
	}

	/**
	 * Lieferantenname (bexio-Kontakt), nur innerhalb der Anfrage gemerkt (Ivo 1.16.9: keine DB-Schreibvorgänge,
	 * kein Leer-Cache nach Fehler).
	 */
	private static function contact_name( $id ) {
		static $names = array();
		if ( ! isset( $names[ $id ] ) ) {
			try {
				$c            = BWS_Client::instance()->get( '2.0/contact/' . $id );
				$names[ $id ] = trim( ( $c['name_1'] ?? '' ) . ' ' . ( $c['name_2'] ?? '' ) );
			} catch ( BWS_Exception $e ) {
				return ''; // Nicht merken: beim nächsten Aufruf neu versuchen.
			}
		}
		return $names[ $id ];
	}
}
