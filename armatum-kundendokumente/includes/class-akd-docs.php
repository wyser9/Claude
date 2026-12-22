<?php
defined( 'ABSPATH' ) || exit;

/**
 * Reine Logik ohne WordPress-Abhängigkeit: Dokumentart aus dem Dateinamen erkennen,
 * Datum im Dateinamen lesen und die Unterlagen eines Kunden bewerten.
 */
class AKD_Docs {

	const AUSWEIS = 'ausweis';
	const WES     = 'wes';
	const AUSNAHME = 'ausnahme';
	const STRAF   = 'strafregister';
	const JAGD    = 'jagdschein';
	const DIENST  = 'dienstausweis';
	const EFP     = 'feuerwaffenpass';

	const OK     = 'ok';
	const PRUEFEN = 'pruefen';
	const FEHLT  = 'fehlt';

	/** Gültigkeit in Monaten. */
	const WES_MONATE   = 24;
	const STRAF_MONATE = 3;

	/** @return array Anzeigenamen. */
	public static function labels() {
		return array(
			self::AUSWEIS => 'Ausweiskopie',
			self::WES     => 'Waffenerwerbsschein',
			self::AUSNAHME => 'Ausnahmebewilligung',
			self::STRAF   => 'Strafregisterauszug',
			self::JAGD    => 'Jagdschein',
			self::DIENST  => 'Dienstausweis',
			self::EFP     => 'Europäischer Feuerwaffenpass',
		);
	}

	/**
	 * Suchbegriffe je Dokumentart (klein geschrieben, Umlaute vereinfacht). Reihenfolge = Vorrang.
	 *
	 * @return array
	 */
	public static function keywords() {
		return array(
			self::STRAF   => array( 'strafregister', 'registerauszug', 'casier', 'straf' ),
			// 1.9.6 (Julia 22.12.): Ausnahmebewilligung getrennt vom WES, ein WES reicht nie für verbotene Waffen (Art. 5 WG).
			self::AUSNAHME => array( 'sammler', 'ausnahmebewilligung', 'ausnahmegenehmigung', 'ausnahme', 'sportschuetze', 'sportschutze', 'autorisation exceptionnelle' ),
			self::WES     => array( 'waffenerwerb', 'erwerbsschein', 'erwerbsbewilligung', 'wes', 'wbs', 'permis d acquisition', 'pada' ),
			self::JAGD    => array( 'jagd', 'jagdschein', 'jagdpass', 'chasse' ),
			self::EFP     => array( 'feuerwaffenpass', 'waffenpass', 'efp', 'carte europeenne', 'firearms pass' ),
			self::DIENST  => array( 'dienstausweis', 'polizeiausweis', 'polizei', 'police', 'legitimation', 'dienstkarte' ),
			self::AUSWEIS => array( 'ausweis', 'identitaetskarte', 'identitatskarte', 'identitat', 'identitaet', 'identity', 'id karte', 'idkarte', 'id', 'idk', 'pass', 'reisepass', 'passport', 'carte d identite', 'auslaenderausweis', 'aufenthaltsbewilligung', 'niederlassungsbewilligung', 'aufenthaltstitel', 'permis de sejour', 'titre de sejour', 'permis b', 'permis c' ),
		);
	}

	/** Dateiname vereinfachen: klein, Umlaute ersetzt, Trennzeichen zu Leerzeichen. */
	public static function normalize( $name ) {
		$name = (string) $name;
		$name = preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $name );
		$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
		$name = strtr(
			$name,
			array(
				'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'ß' => 'ss', 'ï' => 'i', 'ô' => 'o',
			)
		);
		$name = preg_replace( '/[^a-z0-9]+/', ' ', $name );
		return ' ' . trim( $name ) . ' ';
	}

	/**
	 * Dokumentart eines Dateinamens.
	 *
	 * @param string $name Dateiname.
	 * @return string|null
	 */
	public static function classify( $name ) {
		$n = self::normalize( $name );
		// Führerausweis ist kein Ausweis für den Waffenkauf.
		if ( false !== strpos( $n, 'fuehrer' ) && false === strpos( $n, 'pass' ) && false === strpos( $n, 'identit' ) ) {
			$n = str_replace( 'ausweis', '', $n );
		}
		foreach ( self::keywords() as $type => $words ) {
			foreach ( $words as $w ) {
				// Kurze Wörter (id, wes, pass ...) nur als ganzes Wort, lange auch als Wortteil.
				if ( strlen( $w ) <= 4 ) {
					if ( false !== strpos( $n, ' ' . $w . ' ' ) ) {
						return $type;
					}
				} elseif ( false !== strpos( $n, $w ) ) {
					return $type;
				}
			}
		}
		return null;
	}

	/**
	 * Alle Daten im Dateinamen als Zeitstempel (00:00 UTC). Monat/Jahr ohne Tag = letzter Tag des Monats.
	 *
	 * @param string $name Dateiname.
	 * @return int[]
	 */
	public static function dates( $name ) {
		$s     = preg_replace( '/\.[a-z0-9]{2,5}$/i', '', (string) $name );
		$found = array();
		$used  = array();
		$add   = function ( $y, $m, $d, $start, $len ) use ( &$found, &$used ) {
			$y = (int) $y;
			if ( $y < 100 ) {
				$y += 2000;
			}
			$m = (int) $m;
			$d = (int) $d;
			if ( $y < 1990 || $y > 2100 || $m < 1 || $m > 12 ) {
				return;
			}
			if ( 0 === $d ) {
				$d = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) );
			}
			if ( ! checkdate( $m, $d, $y ) ) {
				return;
			}
			for ( $i = $start; $i < $start + $len; $i++ ) {
				$used[ $i ] = true;
			}
			$found[] = gmmktime( 0, 0, 0, $m, $d, $y );
		};
		$free = function ( $start, $len ) use ( &$used ) {
			for ( $i = $start; $i < $start + $len; $i++ ) {
				if ( isset( $used[ $i ] ) ) {
					return false;
				}
			}
			return true;
		};
		// 2026-11-28, 2026.11.28, 2026_11_28
		if ( preg_match_all( '/(?<!\d)(\d{4})[.\-_ ](\d{1,2})[.\-_ ](\d{1,2})(?!\d)/', $s, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$add( $x[1][0], $x[2][0], $x[3][0], $x[0][1], strlen( $x[0][0] ) );
			}
		}
		// 28.11.2026, 28-11-26
		if ( preg_match_all( '/(?<!\d)(\d{1,2})[.\-_ \/](\d{1,2})[.\-_ \/](\d{4}|\d{2})(?!\d)/', $s, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				if ( $free( $x[0][1], strlen( $x[0][0] ) ) ) {
					$add( $x[3][0], $x[2][0], $x[1][0], $x[0][1], strlen( $x[0][0] ) );
				}
			}
		}
		// 20261128
		if ( preg_match_all( '/(?<!\d)((?:19|20)\d{2})(\d{2})(\d{2})(?!\d)/', $s, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				if ( $free( $x[0][1], strlen( $x[0][0] ) ) ) {
					$add( $x[1][0], $x[2][0], $x[3][0], $x[0][1], strlen( $x[0][0] ) );
				}
			}
		}
		// 11.2026, 11-2026 (Monat/Jahr)
		if ( preg_match_all( '/(?<!\d)(\d{1,2})[.\-_ \/]((?:19|20)\d{2})(?!\d)/', $s, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				if ( $free( $x[0][1], strlen( $x[0][0] ) ) ) {
					$add( $x[2][0], $x[1][0], 0, $x[0][1], strlen( $x[0][0] ) );
				}
			}
		}
		sort( $found );
		return $found;
	}

	/** Zeitstempel plus Monate. */
	public static function add_months( $ts, $months ) {
		return gmmktime( 0, 0, 0, (int) gmdate( 'n', $ts ) + $months, (int) gmdate( 'j', $ts ), (int) gmdate( 'Y', $ts ) );
	}

	/**
	 * Bewertet die Dateien eines Kunden.
	 *
	 * @param array $files Liste mit name (string), created (Zeitstempel oder 0).
	 * @param int   $now   Jetzt.
	 * @param bool  $ammo  Nur Munition (Jagdschein, Dienstausweis, EFP zählen auch).
	 * @param array $need  1.9.6: wes_post (Waffe mit WES-Pflicht: WES nur im Original, gespeicherter zählt nie),
	 *                     ausnahme (Waffe mit Ausnahmebewilligung: nur die Bewilligung zählt, immer von Hand prüfen).
	 * @return array status (ok|pruefen|fehlt), docs (je Art: status, name, date, date_source, until, note), missing (Texte für die Kundenmail), unknown (Dateinamen ohne erkannte Art)
	 */
	public static function evaluate( array $files, $now, $ammo = false, array $need = array() ) {
		$today = gmmktime( 0, 0, 0, (int) gmdate( 'n', $now ), (int) gmdate( 'j', $now ), (int) gmdate( 'Y', $now ) );
		$by    = array();
		$unknown = array();
		foreach ( $files as $f ) {
			$type = self::classify( $f['name'] );
			if ( ! $type ) {
				$unknown[] = $f['name'];
				continue;
			}
			$dates = self::dates( $f['name'] );
			// 1.9.9 (Ivo H25): Bei Ausstelldaten zählt kein Datum in der Zukunft (z.B. «gültig bis 10.01.2027»).
			if ( in_array( $type, array( self::WES, self::AUSNAHME, self::STRAF, self::JAGD ), true ) ) {
				$dates = array_values( array_filter( $dates, function ( $x ) use ( $now ) { return $x <= $now + 86400; } ) );
			}
			$by[ $type ][] = array(
				'name'    => $f['name'],
				'date'    => $dates ? max( $dates ) : 0,
				'created' => (int) ( $f['created'] ?? 0 ),
			);
		}

		$docs = array();

		// Ausweis: Datum im Namen = gültig bis. Bestes = spätestes Ablaufdatum.
		$docs[ self::AUSWEIS ] = array( 'status' => self::FEHLT, 'note' => 'keine Ausweiskopie beim bexio-Kontakt' );
		if ( ! empty( $by[ self::AUSWEIS ] ) ) {
			$list = $by[ self::AUSWEIS ];
			usort( $list, function ( $a, $b ) { return $b['date'] <=> $a['date'] ?: $b['created'] <=> $a['created']; } );
			$best = $list[0];
			if ( $best['date'] ) {
				$valid = $best['date'] >= $today;
				$docs[ self::AUSWEIS ] = array(
					'status' => $valid ? self::OK : self::FEHLT,
					'name'   => $best['name'],
					'until'  => $best['date'],
					'note'   => ( $valid ? 'gültig bis ' : 'abgelaufen am ' ) . gmdate( 'd.m.Y', $best['date'] ),
				);
			} else {
				$docs[ self::AUSWEIS ] = array(
					'status' => self::PRUEFEN,
					'name'   => $best['name'],
					'note'   => 'vorhanden, Ablaufdatum nicht im Dateinamen: bitte Gültigkeit von Hand prüfen',
				);
			}
		}

		// WES / Strafregister / Jagdschein: Datum im Namen = Ausstelldatum, sonst Upload-Datum.
		foreach ( array( self::WES => self::WES_MONATE, self::AUSNAHME => self::WES_MONATE, self::STRAF => self::STRAF_MONATE, self::JAGD => 0 ) as $type => $months ) {
			$docs[ $type ] = array( 'status' => self::FEHLT, 'note' => 'nicht vorhanden' );
			if ( empty( $by[ $type ] ) ) {
				continue;
			}
			$best = null;
			foreach ( $by[ $type ] as $d ) {
				$d['use']    = $d['date'] ?: $d['created'];
				$d['source'] = $d['date'] ? 'Datum im Dateinamen' : 'Upload-Datum';
				if ( ! $best || $d['use'] > $best['use'] ) {
					$best = $d;
				}
			}
			if ( ! $best['use'] ) {
				$docs[ $type ] = array( 'status' => self::PRUEFEN, 'name' => $best['name'], 'note' => 'vorhanden, Datum unbekannt: bitte von Hand prüfen' );
				continue;
			}
			if ( self::JAGD === $type ) {
				$docs[ $type ] = array( 'status' => self::PRUEFEN, 'name' => $best['name'], 'date' => $best['use'], 'note' => 'vorhanden (' . $best['source'] . ' ' . gmdate( 'd.m.Y', $best['use'] ) . '), Gültigkeit von Hand prüfen' );
				continue;
			}
			$until = self::add_months( $best['use'], $months );
			$valid = $until >= $today;
			// 1.9.9 (Ivo H24): Ein Strafregisterauszug ohne Datum im Namen ist höchstens «prüfen» (Upload-Datum sagt nichts über das Ausstelldatum).
			$st    = $valid ? ( ( self::STRAF === $type && ! $best['date'] ) ? self::PRUEFEN : self::OK ) : self::FEHLT;
			$docs[ $type ] = array(
				'status'      => $st,
				'name'        => $best['name'],
				'date'        => $best['use'],
				'date_source' => $best['source'],
				'until'       => $until,
				'note'        => sprintf( '%s %s, %s %s', $best['source'], gmdate( 'd.m.Y', $best['use'] ), $valid ? 'gültig bis' : 'zu alt seit', gmdate( 'd.m.Y', $until ) ),
			);
		}

		// Dienstausweis / Europäischer Feuerwaffenpass (Pascal 18.12., nur Munition): immer von Hand prüfen.
		foreach ( array( self::DIENST, self::EFP ) as $type ) {
			$docs[ $type ] = array( 'status' => self::FEHLT, 'note' => 'nicht vorhanden' );
			if ( empty( $by[ $type ] ) ) {
				continue;
			}
			$list = $by[ $type ];
			usort( $list, function ( $a, $b ) { return $b['date'] <=> $a['date'] ?: $b['created'] <=> $a['created']; } );
			$best = $list[0];
			if ( self::EFP === $type ) {
				// EFP: Datum im Namen = gültig bis. Julia 18.12.: nur Kaliber der eingetragenen Waffen.
				if ( $best['date'] && $best['date'] < $today ) {
					$docs[ $type ] = array( 'status' => self::FEHLT, 'name' => $best['name'], 'until' => $best['date'], 'note' => 'abgelaufen am ' . gmdate( 'd.m.Y', $best['date'] ) );
					continue;
				}
				$docs[ $type ] = array( 'status' => self::PRUEFEN, 'name' => $best['name'], 'note' => ( $best['date'] ? 'gültig bis ' . gmdate( 'd.m.Y', $best['date'] ) : 'Ablaufdatum nicht im Dateinamen' ) . '. Nur Munition, von Hand prüfen: gültig, Kaliber der eingetragenen Waffen' );
				continue;
			}
			// Dienstausweis (Julia 21.12., ersetzt 18.12.): nur Polizei (fedpol, Kanton, Gemeinde) und bewaffnetes BAZG-Personal.
			// Datum im Namen = Ablaufdatum (abgelaufen = fehlt). Ohne Datum genügt er mit sichtbarer Dienstausweisnummer.
			// 1.9.4 (Julia 21.12.): Ausweise der Militärpolizei/Armee zählen nicht.
			$mil  = function ( $x ) { return (bool) preg_match( '/milit(ä|ae|a)r|armee|\bmp\b|feldpolizei/iu', $x['name'] ); };
			$civ  = array_values( array_filter( $list, function ( $x ) use ( $mil ) { return ! $mil( $x ); } ) );
			if ( ! $civ ) {
				$docs[ $type ] = array( 'status' => self::FEHLT, 'name' => $best['name'], 'note' => 'Ausweis der Militärpolizei/Armee zählt nicht: anderen Nachweis verlangen (WES, Jagdschein, Strafregisterauszug, EFP)' );
				continue;
			}
			$list = $civ;
			$best = $list[0];
			// 1.9.4 (Ivo H3): ein gültiger (datiert oder ohne Datum) geht einem abgelaufenen vor.
			$valid = array_values( array_filter( $list, function ( $x ) use ( $today ) { return ! $x['date'] || $x['date'] >= $today; } ) );
			if ( $valid ) {
				$best = $valid[0]; // datiert mit spätestem Ablauf zuerst, sonst ohne Datum (neuestes).
			}
			$hint = 'Nur Munition, von Hand prüfen: nur Polizei (Bund, Kanton, Gemeinde) oder bewaffnetes BAZG-Personal, nicht Armee/Militärpolizei, Name und Foto wie Ausweiskopie, kein Vermerk «ungültig»';
			if ( $best['date'] && $best['date'] < $today ) {
				$docs[ $type ] = array( 'status' => self::FEHLT, 'name' => $best['name'], 'until' => $best['date'], 'note' => 'abgelaufen am ' . gmdate( 'd.m.Y', $best['date'] ) );
				continue;
			}
			$docs[ $type ] = array( 'status' => self::PRUEFEN, 'name' => $best['name'], 'note' => ( $best['date'] ? 'gültig bis ' . gmdate( 'd.m.Y', $best['date'] ) : 'ohne Datum: Dienstausweisnummer muss sichtbar sein' ) . '. ' . $hint );
			if ( $best['date'] ) {
				$docs[ $type ]['until'] = $best['date'];
			}
		}

		// Gesamt: Ausweis UND (WES oder Strafregister).
		$a     = $docs[ self::AUSWEIS ]['status'];
		$rank  = array( self::OK => 2, self::PRUEFEN => 1, self::FEHLT => 0 );
		$w     = $rank[ $docs[ self::WES ]['status'] ] >= $rank[ $docs[ self::AUSNAHME ]['status'] ] ? $docs[ self::WES ]['status'] : $docs[ self::AUSNAHME ]['status'];
		$s     = $docs[ self::STRAF ]['status'];
		$proof = ( self::OK === $w || self::OK === $s ) ? self::OK : ( ( self::PRUEFEN === $w || self::PRUEFEN === $s ) ? self::PRUEFEN : self::FEHLT );
		// Munition: Jagdschein, Dienstausweis oder Feuerwaffenpass genügen ebenfalls (von Hand prüfen).
		if ( $ammo && self::FEHLT === $proof ) {
			foreach ( array( self::JAGD, self::DIENST, self::EFP ) as $alt ) {
				if ( self::PRUEFEN === $docs[ $alt ]['status'] ) {
					$proof = self::PRUEFEN;
				}
			}
		}

		// 1.9.6 (Julia 22.12.): Bei einer Waffe zählt ein gespeicherter WES nie (gilt nur für den Erwerb, für den er
		// ausgestellt ist, kommt im Original). Eine gespeicherte Ausnahmebewilligung gilt nur für die darin genannten
		// Waffen: höchstens «prüfen». Ein WES ersetzt nie eine Ausnahmebewilligung.
		$weapon = array();
		if ( ! empty( $need['ausnahme'] ) ) {
			$x = $docs[ self::AUSNAHME ]['status'];
			$weapon[] = self::FEHLT === $x ? self::FEHLT : self::PRUEFEN;
		}
		if ( ! empty( $need['wes_post'] ) ) {
			$weapon[] = self::FEHLT;
		}
		// 1.9.7 (Julia 22.12.): Strafregister-Artikel (WES-freie Waffen, Art. 10 WG): automatisch zählt nur der Auszug
		// (max. 3 Monate). Liegt nur ein WES oder eine Bewilligung vor, höchstens «prüfen» (neuer WES im Original für
		// genau diesen Kauf ist bei der Handprüfung ok).
		// 1.9.8 (Julia 22.12.): Strafregister-Artikel zusammen mit Sammler-/Sportschützenwaffe: Auszug ok oder Bewilligung
		// höchstens 3 Monate alt, sonst fehlt.
		$recent_aus = ! empty( $docs[ self::AUSNAHME ]['date'] ) && $docs[ self::AUSNAHME ]['date'] >= self::add_months( $today, -self::STRAF_MONATE );
		if ( ! empty( $need['straf_too'] ) ) {
			$weapon[] = ( self::OK === $s || $recent_aus ) ? self::PRUEFEN : ( self::PRUEFEN === $s ? self::PRUEFEN : self::FEHLT );
		}
		if ( ! empty( $need['straf'] ) && ! $weapon ) {
			if ( self::OK === $s ) {
				$weapon[] = self::OK;
			} elseif ( self::PRUEFEN === $s || self::FEHLT !== $docs[ self::WES ]['status'] || self::FEHLT !== $docs[ self::AUSNAHME ]['status'] ) {
				$weapon[] = self::PRUEFEN;
			} else {
				$weapon[] = self::FEHLT;
			}
		}
		if ( $weapon ) {
			$proof = in_array( self::FEHLT, $weapon, true ) ? self::FEHLT : ( in_array( self::PRUEFEN, $weapon, true ) ? self::PRUEFEN : self::OK );
		}

		$missing = array();
		if ( self::OK !== $a ) {
			$missing[] = isset( $docs[ self::AUSWEIS ]['until'] ) ? 'eine Kopie deines gültigen Ausweises (die vorhandene Kopie ist abgelaufen)' : ( self::PRUEFEN === $a ? 'eine Kopie deines gültigen Ausweises (Pass, Identitätskarte oder Ausländerausweis, Vorder- und Rückseite)' : 'eine Kopie deines Ausweises (Pass, Identitätskarte oder Ausländerausweis, Vorder- und Rückseite)' );
		}
		// 1.9.4 (Ivo H5): Liegt bei Munition ein Jagdschein, Dienstausweis oder Feuerwaffenpass zur Handprüfung vor, nichts weiteres verlangen.
		$alt_ok = $ammo && self::FEHLT === $w && self::FEHLT === $s && self::PRUEFEN === $proof;
		if ( $weapon ) {
			if ( ! empty( $need['ausnahme'] ) && self::FEHLT === $docs[ self::AUSNAHME ]['status'] ) {
				$missing[] = 'eine Kopie deiner Ausnahmebewilligung für diese Waffe (nicht älter als 2 Jahre)';
			}
			if ( ! empty( $need['wes_post'] ) ) {
				$missing[] = 'den Waffenerwerbsschein im Original (per Post oder im Laden abgeben)';
			}
			if ( ( ! empty( $need['straf'] ) || ( ! empty( $need['straf_too'] ) && ! $recent_aus ) ) && self::OK !== $s ) {
				$missing[] = isset( $docs[ self::STRAF ]['until'] ) ? 'einen aktuellen Strafregisterauszug (nicht älter als 3 Monate, der vorhandene ist zu alt)' : 'einen Strafregisterauszug (nicht älter als 3 Monate, online bestellen unter www.strafregister.admin.ch)';
			}
		} elseif ( self::OK !== $proof && ! $alt_ok ) {
			$missing[] = 'einen Waffenerwerbsschein oder eine Ausnahmebewilligung (nicht älter als 2 Jahre, der Waffenerwerbsschein darf noch leer sein) oder einen Strafregisterauszug (nicht älter als 3 Monate)';
		}

		if ( self::FEHLT === $a || self::FEHLT === $proof ) {
			$status = self::FEHLT;
		} elseif ( self::PRUEFEN === $a || self::PRUEFEN === $proof ) {
			$status = self::PRUEFEN;
		} else {
			$status = self::OK;
		}

		return array(
			'status'  => $status,
			'docs'    => $docs,
			'missing' => $missing,
			'unknown' => $unknown,
		);
	}
}
