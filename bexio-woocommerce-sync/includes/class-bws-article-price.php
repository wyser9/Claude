<?php
defined( 'ABSPATH' ) || exit;

/**
 * Einkaufspreis (EK) von bexio-Artikeln korrigieren, nur für Administratoren, mit Protokoll.
 *
 *  POST /bws/v1/article-price  { "items": [ { "code": "22762", "purchase_price": 41.5, "reason": "Preisliste 2026" } ], "dry_run": false }
 *  GET  /bws/v1/article-price  Protokoll (neueste zuerst).
 *
 * Gesucht wird der bexio-Artikel über die Artikelnummer (Produktcode). Gibt es keinen oder mehrere,
 * wird nichts geändert. Der Artikel-Sync überträgt den EK nie, eine Korrektur bleibt also bestehen.
 */
class BWS_Article_Price {

	const OPTION_LOG = 'bws_price_log';
	const MAX_ITEMS  = 100;
	const KEEP_LOG   = 1000;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function register_rest() {
		$admin = function () {
			return current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' );
		};
		register_rest_route(
			'bws/v1',
			'/article-groups',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $admin,
					'callback'            => array( __CLASS__, 'rest_groups' ),
					'args'                => array( 'refresh' => array( 'type' => 'boolean', 'default' => false ) ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $admin,
					'callback'            => array( __CLASS__, 'rest_set_groups' ),
					'args'                => array(
						'map'     => array( 'type' => 'object', 'required' => true ),
						'replace' => array( 'type' => 'boolean', 'default' => false ),
					),
				),
			)
		);
		register_rest_route(
			'bws/v1',
			'/article-price',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $admin,
					'callback'            => array( __CLASS__, 'rest_log' ),
					'args'                => array(
						'code' => array( 'type' => 'string' ),
					),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $admin,
					'callback'            => array( __CLASS__, 'rest_set' ),
					'args'                => array(
						'items'   => array( 'type' => 'array', 'required' => true ),
						'dry_run' => array( 'type' => 'boolean', 'default' => false ),
					),
				),
			)
		);
	}

	/**
	 * GET bws/v1/article-groups: Warengruppen aus bexio und Zuordnung der Produktkategorien (refresh=1 lädt neu).
	 */
	public static function rest_groups( WP_REST_Request $request ) {
		if ( $request['refresh'] ) {
			delete_transient( BWS_Lookup::CACHE_PREFIX . 'article_groups' );
			delete_transient( BWS_Product_Sync::LEARNED_GROUPS );
		}
		$data  = BWS_Lookup::article_groups();
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		$map   = array();
		$miss  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$path = implode( ' > ', array_map( function ( $id ) { $t = get_term( $id, 'product_cat' ); return $t ? $t->name : ''; }, array_reverse( array_merge( array( $term->term_id ), get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) ) ) );
			$group = BWS_Product_Sync::group_for_category( $term->term_id );
			if ( $group ) {
				$map[ html_entity_decode( $path, ENT_QUOTES, 'UTF-8' ) ] = $group;
			} else {
				$miss[] = html_entity_decode( $path, ENT_QUOTES, 'UTF-8' );
			}
		}
		ksort( $map );
		sort( $miss );
		$response = rest_ensure_response(
			array(
				'path'         => $data['path'] ?? null,
				'tried'        => $data['tried'] ?? array(),
				'groups'       => count( $data['groups'] ?? array() ),
				'learned'      => count( BWS_Product_Sync::learned_groups() ),
				'articles_with_group' => count( (array) get_option( BWS_Product_Sync::OPTION_GROUP_CODES, array() ) ),
				'manual'       => count( (array) get_option( BWS_Product_Sync::OPTION_GROUP_MAP, array() ) ),
				'sample'       => array_slice( $data['groups'] ?? array(), 0, 5 ),
				'mapped'       => $map,
				'without_group' => $miss,
			)
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * POST bws/v1/article-groups: {map: {"Ausrüstung > Holster": 12, ...}, replace}. Pfad wie in der Kategorie-Liste.
	 */
	public static function rest_set_groups( WP_REST_Request $request ) {
		$paths = array();
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$chain = array_reverse( array_merge( array( $term->term_id ), get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) );
			$key   = implode( ' > ', array_map( function ( $id ) { $t = get_term( $id, 'product_cat' ); return BWS_Product_Sync::group_key( $t ? $t->name : '' ); }, $chain ) );
			$paths[ $key ] = (int) $term->term_id;
		}
		$map     = $request['replace'] ? array() : (array) get_option( BWS_Product_Sync::OPTION_GROUP_MAP, array() );
		$unknown  = array();
		$rejected = array();
		$set      = 0;
		foreach ( (array) $request['map'] as $path => $group ) {
			$key = implode( ' > ', array_map( array( 'BWS_Product_Sync', 'group_key' ), explode( '>', (string) $path ) ) );
			if ( ! isset( $paths[ $key ] ) ) {
				$unknown[] = $path;
				continue;
			}
			$term = $paths[ $key ];
			// Kaliber unter Munition und Hersteller/Aktionen bekommen nie eine eigene Warengruppe (Ivo N2).
			if ( BWS_Product_Sync::group_term( $term ) !== $term ) {
				$rejected[ $path ] = 'Kaliber, Hersteller oder Aktion: keine eigene Warengruppe';
				continue;
			}
			if ( ! is_numeric( $group ) || (int) $group < 0 || (string) (int) $group !== trim( (string) $group ) ) {
				$rejected[ $path ] = 'ungültige Warengruppen-ID (Zahl, 0 = Zuordnung entfernen)'; // Ivo N3: nichts löschen.
				continue;
			}
			if ( (int) $group > 0 ) {
				$map[ $term ] = (int) $group;
			} else {
				unset( $map[ $term ] );
			}
			$set++;
		}
		update_option( BWS_Product_Sync::OPTION_GROUP_MAP, $map, false );
		$response = rest_ensure_response( array( 'set' => $set, 'total' => count( $map ), 'unknown' => $unknown, 'rejected' => $rejected ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	public static function rest_log( WP_REST_Request $request ) {
		$log  = array_reverse( (array) get_option( self::OPTION_LOG, array() ) );
		$code = (string) $request['code'];
		if ( '' !== $code ) {
			$log = array_values( array_filter( $log, function ( $e ) use ( $code ) { return $e['code'] === $code; } ) );
		}
		$response = rest_ensure_response( array( 'log' => array_slice( $log, 0, 500 ) ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	public static function rest_set( WP_REST_Request $request ) {
		$items = (array) $request['items'];
		if ( ! $items || count( $items ) > self::MAX_ITEMS ) {
			return new WP_Error( 'bws_items', sprintf( '1 bis %d Einträge erwartet.', self::MAX_ITEMS ), array( 'status' => 400 ) );
		}
		$user    = wp_get_current_user();
		$results = array();
		foreach ( $items as $item ) {
			$results[] = self::set_one( (array) $item, (bool) $request['dry_run'], $user && $user->exists() ? $user->user_login : '?' );
		}
		$response = rest_ensure_response( array( 'dry_run' => (bool) $request['dry_run'], 'results' => $results ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Setzt den EK eines Artikels.
	 *
	 * @param array  $item    code, purchase_price, reason.
	 * @param bool   $dry_run Nur prüfen.
	 * @param string $user    Benutzer fürs Protokoll.
	 * @return array Ergebnis.
	 */
	public static function set_one( array $item, $dry_run, $user ) {
		$code  = trim( (string) ( $item['code'] ?? '' ) );
		$raw   = str_replace( array( ',', "'" ), array( '.', '' ), (string) ( $item['purchase_price'] ?? '' ) );
		$price = is_numeric( $raw ) ? round( (float) $raw, 2 ) : null;
		$out   = array( 'code' => $code, 'status' => 'error' );
		if ( '' === $code || null === $price || $price <= 0 || $price > 100000 ) {
			$out['message'] = 'Artikelnummer und EK (grösser 0) nötig.';
			return $out;
		}
		try {
			$client = BWS_Client::instance();
			$hits   = array_values(
				array_filter(
					$client->search( '2.0/article/search', 'intern_code', $code ),
					function ( $a ) use ( $code ) { return trim( (string) ( $a['intern_code'] ?? '' ) ) === $code; }
				)
			);
			if ( 1 !== count( $hits ) ) {
				$out['message'] = $hits ? 'Artikelnummer in bexio mehrfach vorhanden – nichts geändert.' : 'Artikelnummer in bexio nicht gefunden.';
				return $out;
			}
			$article = $client->get( '2.0/article/' . (int) $hits[0]['id'] );
			$old     = isset( $article['purchase_price'] ) && '' !== $article['purchase_price'] ? round( (float) $article['purchase_price'], 2 ) : null;
			$sale    = isset( $article['sale_price'] ) && '' !== $article['sale_price'] ? (float) $article['sale_price'] : null;
			$out    += array(
				'name'      => (string) ( $article['intern_name'] ?? '' ),
				'old'       => $old,
				'new'       => $price,
				'sale_price' => $sale,
			);
			if ( null !== $sale && $sale > 0 && $price >= $sale ) {
				$out['warning'] = 'EK ist gleich hoch oder höher als der Verkaufspreis.';
			}
			if ( $old === $price ) {
				$out['status'] = 'unchanged';
				return $out;
			}
			if ( $dry_run ) {
				$out['status'] = 'would_change';
				return $out;
			}
			$client->post( '2.0/article/' . (int) $hits[0]['id'], array( 'purchase_price' => number_format( $price, 2, '.', '' ) ) );
			$out['status'] = 'changed';
			self::log( $code, $out['name'], $old, $price, $user, (string) ( $item['reason'] ?? '' ) );
		} catch ( BWS_Exception $e ) {
			$out['message'] = $e->getMessage();
		}
		return $out;
	}

	private static function log( $code, $name, $old, $new, $user, $reason ) {
		$log   = (array) get_option( self::OPTION_LOG, array() );
		$log[] = array(
			'time'   => wp_date( 'c' ),
			'code'   => $code,
			'name'   => $name,
			'old'    => $old,
			'new'    => $new,
			'user'   => $user,
			'reason' => BWS_Util::truncate( sanitize_text_field( $reason ), 200 ),
		);
		update_option( self::OPTION_LOG, array_slice( $log, -self::KEEP_LOG ), false );
		bws_log( 'info', sprintf( 'EK in bexio korrigiert: %s %s von %s auf %s (%s)%s', $code, $name, null === $old ? '–' : $old, $new, $user, '' !== $reason ? ', ' . $reason : '' ) );
	}
}
