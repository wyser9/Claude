<?php
/**
 * Ab 1.0.28 (Nachauftrag 4, 30.12.): technische Hinweise zur Zusammenstellung (kein Erwerb, keine Passung).
 *
 * Rückstossverstärker: Ein schwerer starrer Schalldämpfer ohne Rückstossverstärker (Booster, «Nielsen device»), z. B.
 * B&T SD-988100 an 3-Lug-Adapter BT-122506 (365 g), lädt an einer Pistole mit kippendem Lauf (Browning-Verschluss:
 * Walther PDP, Glock, SIG P320 …) in der Regel nicht zuverlässig nach. Der Dämpfer bleibt wählbar, es erscheint nur
 * ein sichtbarer Hinweis (Text RUECKSTOSS, Prüfung Julia offen).
 *
 * Felder:
 *  - Schalldämpfer _ak_booster: «ja» = mit Rückstossverstärker (kein Hinweis), «nein» oder leer = ohne (Hinweis).
 *  - Waffe _ak_kipplauf: «ja»/«nein» von Hand, leer = automatisch: Faustfeuerwaffe (Waffenart «pistole») und
 *    Halbautomat (AK_Erwerb::function_type), ausser Plattform ar15/ar10/ak (AR-/AK-Pistolen mit Gasdrucklader).
 *    Ausnahmen wie Beretta 92 (Schwenkriegel), Masse- oder Gasverschluss: Feld «nein».
 *
 * Reine Regeln ohne WordPress testbar (wordpress/tests/ak-eigene-waffe-test.php).
 *
 * @package Armatum_Konfigurator
 */

defined( 'ABSPATH' ) || exit;

class AK_Technik {

	/** Hinweis bei Schalldämpfer ohne Rückstossverstärker an einer Pistole mit kippendem Lauf (Julia prüft). */
	const RUECKSTOSS = 'Dieser Schalldämpfer hat keinen Rückstossverstärker. An einer Pistole mit kippendem Lauf lädt sie damit nicht zuverlässig nach. Frag uns nach einer passenden Lösung.';

	/** Werte der Felder booster und kipplauf. */
	const JA_NEIN = array(
		'ja'   => 'ja',
		'nein' => 'nein',
	);

	/** Plattformen, die als Pistole trotzdem keinen kippenden Lauf haben (Gasdrucklader). */
	const OHNE_KIPPLAUF = array( 'ar15', 'ar10', 'ak' );

	/**
	 * Pistole mit kippendem Lauf? $feld = _ak_kipplauf (ja/nein/leer), sonst Annahme Faustfeuerwaffe + Halbautomat.
	 *
	 * @param string $feld      Feld der Waffe.
	 * @param string $art       AK_Data::weapon_type ('pistole' / 'langwaffe').
	 * @param string $funktion  AK_Erwerb::function_type ('halbautomat', 'repetierer', 'andere', '').
	 * @param array  $platforms AK_Data::platforms.
	 */
	public static function kipplauf( $feld, $art, $funktion, $platforms = array() ) {
		$feld = strtolower( trim( (string) $feld ) );
		if ( isset( self::JA_NEIN[ $feld ] ) ) {
			return 'ja' === $feld;
		}
		return 'pistole' === (string) $art && 'halbautomat' === (string) $funktion && ! array_intersect( (array) $platforms, self::OHNE_KIPPLAUF );
	}

	/** Hat der Schalldämpfer einen Rückstossverstärker? Nur «ja» zählt. */
	public static function booster( $feld ) {
		return 'ja' === strtolower( trim( (string) $feld ) );
	}

	/**
	 * Hinweise zur Auswahl (reine Regel).
	 *
	 * @param bool  $kipplauf Waffe ist eine Pistole mit kippendem Lauf.
	 * @param array $daempfer Felder _ak_booster der gewählten Schalldämpfer (direkt oder über HUB/Adapter).
	 * @return string[] Texte.
	 */
	public static function hinweise( $kipplauf, $daempfer ) {
		if ( ! $kipplauf ) {
			return array();
		}
		foreach ( (array) $daempfer as $b ) {
			if ( ! self::booster( $b ) ) {
				return array( self::RUECKSTOSS );
			}
		}
		return array();
	}

	/** HTML des Hinweises im Konfigurator ('' = keiner). */
	public static function html( $texte ) {
		$h = '';
		foreach ( (array) $texte as $t ) {
			$h .= '<p class="ak-technik-hinweis">' . esc_html( $t ) . '</p>';
		}
		return $h;
	}

	/** Hinweise zur Auswahl aus den Feldern (WordPress). $ids = gewählte Teile. */
	public static function for_selection( $weapon_id, $ids ) {
		$kipp = self::kipplauf(
			AK_Data::meta( $weapon_id, 'kipplauf' ),
			AK_Data::weapon_type( $weapon_id ),
			AK_Erwerb::function_type( $weapon_id ),
			AK_Data::platforms( $weapon_id )
		);
		if ( ! $kipp ) {
			return array();
		}
		$daempfer = array();
		foreach ( (array) $ids as $id ) {
			if ( 'schalldaempfer' === AK_Data::group( (int) $id ) ) {
				$daempfer[] = (string) AK_Data::meta( (int) $id, 'booster' );
			}
		}
		return self::hinweise( true, $daempfer );
	}
}
