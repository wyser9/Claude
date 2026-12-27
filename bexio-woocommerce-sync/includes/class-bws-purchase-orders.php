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
					'limit'     => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 50 ),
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
		try {
			$client = BWS_Client::instance();
			$list   = $client->get( self::PATH, array( 'limit' => (int) $request['limit'], 'offset' => (int) $request['offset'], 'order_by' => 'id' ) );
			$list   = is_array( $list ) ? array_values( $list ) : array();
			if ( $request['raw'] ) {
				$one = $list ? $client->get( self::PATH . '/' . (int) $list[0]['id'] ) : null;
				return rest_ensure_response( array( 'list_item' => $list[0] ?? null, 'show' => $one ) );
			}
			$articles = get_option( 'bws_sales_articles', array() );
			$orders   = array();
			$rows     = array();
			foreach ( $list as $item ) {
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
					'next_offset' => count( $list ) === (int) $request['limit'] ? (int) $request['offset'] + count( $list ) : null,
					'orders'      => $orders,
					'positions'   => $rows,
				)
			);
		} catch ( BWS_Exception $e ) {
			return new WP_Error( 'bws_purchase_orders', $e->getMessage(), array( 'status' => 403 === $e->getCode() || 401 === $e->getCode() ? 403 : 502 ) );
		}
	}

	/**
	 * Lieferantenname (bexio-Kontakt), 7 Tage gecacht.
	 */
	private static function contact_name( $id ) {
		$key  = 'bws_po_contact_' . $id;
		$name = get_transient( $key );
		if ( false === $name ) {
			try {
				$c    = BWS_Client::instance()->get( '2.0/contact/' . $id );
				$name = trim( ( $c['name_1'] ?? '' ) . ' ' . ( $c['name_2'] ?? '' ) );
			} catch ( BWS_Exception $e ) {
				$name = '';
			}
			set_transient( $key, $name, 7 * DAY_IN_SECONDS );
		}
		return $name;
	}
}
