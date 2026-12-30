<?php
/**
 * Ab 1.0.28 (Viktor 30.12., Vorschlag 1 aus /mnt/project-files/konfigurator/vorschlaege-kaeufe-2026-12-30.md):
 * Schalter «Ich habe die Waffe schon» beim Warenkorb-Knopf.
 *
 * Ist er aktiv, gehen nur die gewählten Teile (Basis, Montage, Optik, Magnifier mit Halterung, Zubehör mit
 * Adapterplatte) in den Warenkorb, die Waffe nicht. Die Gratis-Montage bleibt (Vermerk an jeder Position wie im Paket,
 * siehe AK_Cart), die Positionen tragen die Kundenwaffe, und die Werkstatt-Notiz lautet
 * «Kundenwaffe: <Waffenname> (bringt Kunde zur Montage)».
 *
 * - Erwerb: AK_Erwerb::for_selection( …, true ): ohne Bedingung der Waffe, Kombinationsregeln gelten weiter.
 *   Die Erwerbssperre sperrt auch hier (AK_Data::validate_selection rechnet wie bisher mit der Waffe).
 * - Mindestens 1 Teil nötig.
 * - GA4: «teile_in_warenkorb» statt «paket_in_warenkorb», add_to_cart ohne Waffe.
 *
 * Nur reine Hilfsfunktionen (ohne WordPress testbar: wordpress/tests/ak-eigene-waffe-test.php).
 *
 * @package Armatum_Konfigurator
 */

defined( 'ABSPATH' ) || exit;

class AK_Eigene_Waffe {

	/** POST-Feld des Schalters (Warenkorb, Zurücklegen, Erwerb). */
	const FELD = 'own_weapon';

	/** Beschriftung des Schalters. */
	const SCHALTER = 'Ich habe die Waffe schon';

	/**
	 * Text unter dem Schalter, Pascals Regel vom 07.12. (Viktor-Bedingung 30.12.).
	 * PRÜFUNG JULIA offen: Text nur hier ändern (Seite und JavaScript lesen ihn von hier).
	 */
	const TEXT = 'Bring deine Waffe zur Montage in den Laden. Jede Optik, die du bei uns kaufst, montieren wir gratis, auch ohne Waffenkauf.';

	/** Beschriftung des Warenkorb-Knopfs bei aktivem Schalter. */
	const KNOPF = 'Teile in den Warenkorb';

	/** Grund unter dem Knopf, wenn kein Teil gewählt ist. */
	const OHNE_TEIL = 'Wähle mindestens ein Teil, zum Beispiel eine Optik oder Zubehör.';

	/** Meldung nach dem Hinzufügen. */
	const IM_KORB = 'Teile liegen im Warenkorb.';

	/** Name des Eintrags an Warenkorb- und Bestellpositionen. */
	const META_KEY = 'Kundenwaffe';

	/** GA4-Ereignis bei aktivem Schalter (statt paket_in_warenkorb). */
	const GA_EVENT = 'teile_in_warenkorb';

	/** Ist der Schalter in den Formulardaten gesetzt? */
	public static function aktiv( $post ) {
		$v = is_array( $post ) && isset( $post[ self::FELD ] ) ? (string) $post[ self::FELD ] : '';
		return in_array( strtolower( trim( $v ) ), array( '1', 'true', 'ja', 'on', 'yes' ), true );
	}

	/**
	 * Warenkorb-Positionen (Rolle => Produkt-ID) in der Reihenfolge wie im Paket. Mit $eigene ohne die Waffe.
	 *
	 * @param int   $weapon_id Waffe.
	 * @param array $sel       optic, mount, basis, mag, mag_mount (IDs oder 0), parts (Gruppe => ID), adapters (Gruppe => ID).
	 * @param bool  $eigene    Schalter «Ich habe die Waffe schon».
	 */
	public static function lines( $weapon_id, $sel, $eigene ) {
		$id    = function ( $k ) use ( $sel ) {
			return isset( $sel[ $k ] ) ? (int) $sel[ $k ] : 0;
		};
		$lines = $eigene ? array() : array( 'waffe' => (int) $weapon_id );
		if ( $id( 'basis' ) ) {
			$lines['basis'] = $id( 'basis' ); // 1.0.23: Basis (Schiene) unter der Optik
		}
		if ( $id( 'mount' ) ) {
			$lines['montage'] = $id( 'mount' );
		}
		if ( $id( 'optic' ) ) {
			$lines['optik'] = $id( 'optic' );
		}
		if ( $id( 'mag_mount' ) ) {
			$lines['magnifier_montage'] = $id( 'mag_mount' );
		}
		if ( $id( 'mag' ) ) {
			$lines['magnifier'] = $id( 'mag' );
		}
		$adapters = isset( $sel['adapters'] ) ? (array) $sel['adapters'] : array();
		foreach ( isset( $sel['parts'] ) ? (array) $sel['parts'] : array() as $group => $pid ) {
			if ( ! (int) $pid ) {
				continue;
			}
			$lines[ $group ] = (int) $pid;
			if ( ! empty( $adapters[ $group ] ) ) {
				$lines[ 'adapter_' . $group ] = (int) $adapters[ $group ];
			}
		}
		return $lines;
	}

	/** Anzahl Teile (Positionen ausser Waffe und alter Montage-Position «service»). */
	public static function teile( $lines ) {
		return count( array_diff( array_keys( (array) $lines ), array( 'waffe', 'service' ) ) );
	}

	/** Wert des Eintrags «Kundenwaffe» und Satz der Werkstatt-Notiz: «<Name> (bringt Kunde zur Montage)». */
	public static function wert( $name ) {
		return trim( (string) $name ) . ' (bringt Kunde zur Montage)';
	}

	/** Werkstatt-Notiz: «Kundenwaffe: <Waffenname> (bringt Kunde zur Montage)». */
	public static function notiz( $name ) {
		return self::META_KEY . ': ' . self::wert( $name );
	}

	/**
	 * Ganze Werkstatt-Notiz eines Pakets mit Kundenwaffe (AK_Cart::workshop_notes).
	 * $sku = Art.-Nr. der Waffe (zur Identifikation in der Werkstatt), $teile = «Name (SKU)».
	 * $ab = Kombination macht die Kundenwaffe bewilligungspflichtig (Julia 30.12.): Zusatz AK_Erwerb::KUNDENWAFFE_NOTIZ.
	 */
	public static function werkstatt_notiz( $name, $sku, $teile, $group, $ab = false ) {
		return 'Konfigurator-Teile: Montage gratis. ' . self::notiz( $name ) . '.' . ( '' !== (string) $sku ? ' Art.-Nr. der Waffe: ' . $sku . '.' : '' ) .
			' Montieren: ' . implode( ', ', (array) $teile ) . '.' . ( $ab ? ' ' . AK_Erwerb::KUNDENWAFFE_NOTIZ : '' ) . ' (Paket ' . $group . ')';
	}

	/**
	 * GA4-Ereignis nach dem Hinzufügen bei aktivem Schalter (das JavaScript sendet es so, wie es hier steht).
	 *
	 * @param array $weapon array( id, name, sku ) der Kundenwaffe.
	 * @param array $out    Positionen wie in der Antwort (id, sku, name, price, role), ohne Waffe.
	 * @param float $value  Summe der Positionen.
	 * @param string $package Paket-ID.
	 */
	public static function ga( $weapon, $out, $value, $package ) {
		$teile = array_values(
			array_filter(
				(array) $out,
				function ( $l ) {
					return ! in_array( (string) ( $l['role'] ?? '' ), array( 'waffe', 'service' ), true );
				}
			)
		);
		return array(
			'event'  => self::GA_EVENT,
			'params' => array(
				'waffe_id'      => (int) ( $weapon['id'] ?? 0 ),
				'waffe_name'    => (string) ( $weapon['name'] ?? '' ),
				'artikelnummer' => (string) ( $weapon['sku'] ?? '' ),
				'value'         => round( (float) $value, 2 ),
				'currency'      => 'CHF',
				'anzahl_teile'  => count( $teile ),
				'paket_id'      => (string) $package,
			),
			'items'  => array_map(
				function ( $l ) {
					return array(
						'item_id'        => (string) $l['id'],
						'item_name'      => (string) $l['name'],
						'price'          => (float) $l['price'],
						'quantity'       => 1,
						'item_category'  => (string) $l['role'],
						'item_list_id'   => 'konfigurator',
						'item_list_name' => 'Konfigurator',
					);
				},
				$teile
			),
		);
	}
}
