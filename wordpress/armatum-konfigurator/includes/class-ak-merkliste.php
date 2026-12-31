<?php
/**
 * Ab 1.0.15: Teile aus dem Konfigurator auf die Merkliste (Blocksy-Wunschliste) legen.
 *
 * Blocksy speichert die Merkliste bei angemeldeten Kunden in der Benutzer-Meta «blc_products_wish_list»
 * ({"v":2,"items":[{"id":123}, …]}), bei Gästen im gleichnamigen Cookie. Die Seite steht im Theme-Mod
 * «woocommerce_wish_list_page». Ohne diese Seite zeigt der Konfigurator keine Merkliste-Knöpfe.
 *
 * Kein Nonce: Seiten für Gäste liegen im Seitencache (Nonce wäre nach 24 h ungültig), und mehr als
 * «Produkt auf eigene Merkliste» kann der Aufruf nicht auslösen.
 *
 * @package Armatum_Konfigurator
 */

defined( 'ABSPATH' ) || exit;

class AK_Merkliste {

	const KEY = 'blc_products_wish_list';
	const MAX = 30;

	public static function init() {
		add_action( 'wc_ajax_ak_merkliste', array( __CLASS__, 'ajax' ) );
	}

	/** Link zur Merkliste-Seite oder '' (dann keine Knöpfe). */
	public static function page_url() {
		$id = (int) get_theme_mod( 'woocommerce_wish_list_page', 0 );
		if ( $id && 'publish' === get_post_status( $id ) ) {
			return (string) get_permalink( $id );
		}
		return '';
	}

	/** Gespeicherte Liste in die Form [ ['id'=>…], … ] bringen (auch alte Form: nur IDs). */
	public static function normalize( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		if ( is_array( $raw ) && isset( $raw['items'] ) && is_array( $raw['items'] ) ) {
			$raw = $raw['items'];
		}
		$out = array();
		foreach ( (array) $raw as $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'] ) && (int) $entry['id'] > 0 ) {
				$out[] = $entry;
			} elseif ( is_numeric( $entry ) && (int) $entry > 0 ) {
				$out[] = array( 'id' => (int) $entry );
			}
		}
		return $out;
	}

	/** Neue IDs vorne anfügen (wie Blocksy: neueste zuerst), vorhandene nicht doppelt. Gibt Liste und Anzahl neu zurück. */
	public static function merge( $items, $ids ) {
		$have = array();
		foreach ( $items as $entry ) {
			$have[ (int) $entry['id'] ] = true;
		}
		$new = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $have[ $id ] ) ) {
				$have[ $id ] = true;
				$new[]       = array( 'id' => $id );
			}
		}
		return array( array_merge( $new, $items ), count( $new ) );
	}

	public static function ajax() {
		if ( ! AK_Data::visible_for_current_user() ) {
			wp_send_json_error( array( 'message' => 'Der Konfigurator ist noch nicht freigeschaltet.' ), 403 );
		}
		AK_Herkunft::pruefen( 'ak_merkliste' ); // 1.0.28 (Ivo 31.12.): nur von Seiten des Shops (Origin/Referer), kein Nonce aus dem Seiten-Cache
		$url = self::page_url();
		if ( '' === $url ) {
			wp_send_json_error( array( 'message' => 'Die Merkliste ist nicht verfügbar.' ), 404 );
		}
		$raw = isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$ids  = array();
		$seen = array(); // Angefragte IDs (auch Varianten), damit das Herz in der Zeile gefüllt wird (LH1 Ivo 09.12.).
		foreach ( array_slice( array_map( 'absint', explode( ',', is_array( $raw ) ? implode( ',', $raw ) : (string) $raw ) ), 0, self::MAX ) as $id ) {
			$asked   = $id;
			$product = $id ? wc_get_product( $id ) : null;
			// Variationen gehören über das Elternprodukt auf die Merkliste.
			if ( $product && $product->is_type( 'variation' ) ) {
				$id      = $product->get_parent_id();
				$product = wc_get_product( $id );
			}
			if ( $product && 'publish' === $product->get_status() && $product->is_visible() ) {
				$ids[]  = $id;
				$seen[] = $asked;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => 'Keine Artikel zum Merken gefunden.' ), 400 );
		}

		$user = get_current_user_id();
		if ( $user ) {
			$stored = get_user_meta( $user, self::KEY, true );
		} else {
			$stored = isset( $_COOKIE[ self::KEY ] ) ? wp_unslash( $_COOKIE[ self::KEY ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		list( $items, $added ) = self::merge( self::normalize( $stored ), $ids );
		$value = array(
			'v'     => 2,
			'items' => $items,
		);
		if ( $user ) {
			update_user_meta( $user, self::KEY, $value );
		} elseif ( ! headers_sent() ) {
			setcookie(
				self::KEY,
				wp_json_encode( $value ),
				array(
					'expires'  => time() + YEAR_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => false, // Blocksy liest die Liste auch im Browser.
					'samesite' => 'Lax',
				)
			);
		}

		$total = count( $ids );
		if ( $added && $added < $total ) {
			$message = $total . ' Artikel auf der Merkliste (' . $added . ' neu).';
		} elseif ( $added ) {
			$message = 1 === $added ? '1 Artikel auf der Merkliste.' : $added . ' Artikel auf der Merkliste.';
		} else {
			$message = 'Schon auf der Merkliste.';
		}
		wp_send_json_success(
			array(
				'message' => $message,
				'added'   => $added,
				'count'   => count( $items ),
				'url'     => $url,
				'ids'     => array_values( array_unique( $seen ) ),
			)
		);
	}
}
