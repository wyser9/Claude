<?php
/**
 * Erwerbs-Zusammenfassung (ab 1.0.9): Was braucht der Kunde mindestens für die ganze Zusammenstellung?
 *
 * Grundlage:
 *  - Attribut «Erwerbsbedingungen» (pa_erwerbsbedingungen, Attribut 12) je Produkt.
 *  - Kombinationsregeln nach Julia (Recht, Entscheide 27.11.2026, Ziffern 1, 2, 4, 8) und Walters Rechtscheck:
 *      R1 Schalldämpfer und Laser (auch Nachtsicht-/Wärmebildzielgerät) = kantonale Ausnahmebewilligung je Stück,
 *         auch wenn das Attribut fehlt (Art. 4 Abs. 2, Art. 5 Abs. 2 Bst. d WG).
 *      R2 Schulterstütze/Brace an Faustfeuerwaffe = Handfeuerwaffe (Art. 4a Abs. 1 WV), Magazingrenze 10 statt 20.
 *      R3 Magazin (auch mit Verlängerung) über 20 (Faust) bzw. 10 (Hand) Schuss an halbautomatischer
 *         Zentralfeuerwaffe = Ausnahmebewilligung, Sportschützen klein (Art. 4 Abs. 2bis, Art. 5 Abs. 1 Bst. c WG).
 *      R4 Klapp-/Teleskopschaft an Halbautomat (Handfeuerwaffe): Gesamtlänge eingeklappt unter 60 cm und dabei
 *         schussfähig = kantonale Ausnahmebewilligung, keine Sportschützen-Ausnahme (Art. 5 Abs. 1 Bst. d,
 *         Art. 28d Abs. 1 WG).
 *         - Originalschaft: Waffenfeld «laenge_eingeklappt» = Gesamtlänge mit eingeklapptem/eingeschobenem
 *           Originalschaft laut Waffenhersteller (Karl/Walter 27.11.).
 *         - Fremdschaft: nur rechnen, wenn beim Schaft ein belegter Wert «laenge_eingeklappt» steht (Zusatzlänge ab
 *           Puffer-/Gehäuseende, z.B. Strike FSA Dual Folder +26 mm), Gesamtlänge = Waffenlänge ohne Schaft + dieser Wert.
 *         Fehlt ein Wert (oder ist die Waffenlänge nur aus dem Bild geschätzt und nicht klar unter 60 cm):
 *         «Abklärung durch Armatum». Nie stillschweigend erlauben.
 *         Ab 1.0.13: Ist «laenge_ohne_schaft» erfasst (nicht geschätzt) und ≥ 60 cm, ist auch die eingeklappte Länge
 *         ≥ 60 cm: keine Abklärung wegen fehlender Schaftlänge oder unbekannter Schaft-Bauart (Fremd- und Originalschaft).
 *      R5 Langwaffe ohne Schulterstütze (Art. 33 Abs. 3 WV): gesperrt.
 *      R6 Repetierer mit Klapp-/Teleskopschaft oder Brace (Fremd- oder Originalschaft, Waffenfeld «schaft_art»):
 *         WES + Ausweiskopie (Pascal 17.11., Julia C5: ohne WES nur Handrepetierer nach Art. 10 Abs. 1 Bst. b WG,
 *         Art. 19 Abs. 1 WV). Bauart unbekannt: «Abklärung durch Armatum».
 *      R4/R6 gelten auch für die Waffe selbst, wenn ihr Feld «schaft_art» klapp/teleskop sagt (z.B. AXSR).
 *  IR-Strahler, Laserrail-Montagen und Fernschalter sind kein Laser (Julia C1).
 *  - Alle übrigen Teile: ihre eigene Bedingung aus dem Attribut.
 *
 * Die Zusammenfassung zeigt nie weniger als die strengste Bedingung eines Teils (UWG Art. 3 Abs. 1 Bst. b).
 * evaluate() arbeitet nur mit «Fakten» (Arrays) und ist ohne WordPress testbar (wordpress/tests/ak-erwerb-test.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AK_Erwerb {

	const TAX = 'pa_erwerbsbedingungen';

	/** Stufen: je höher, desto strenger. */
	const KEINE   = 0;
	const AUSWEIS = 1;
	const VERTRAG = 2;
	const STRAF   = 3;
	const WES     = 4;
	const AB      = 5;
	const KANTON  = 6;

	/** Term-IDs im Shop (Attribut 12, Stand 27.11.2026) => Stufe. */
	const TERM_STUFE = array(
		272   => self::AUSWEIS, // gültige Ausweiskopie (Pass/ID)
		11242 => self::VERTRAG, // schriftlicher Vertrag, ab 18 Jahren
		271   => self::STRAF,   // Auszug aus dem zentralen Strafregister
		11629 => self::STRAF,   // Munition: WES, Jagdschein, Strafregisterauszug oder Polizeiausweis
		617   => self::WES,     // WES (Waffenerwerbsschein; Begriff im Shop noch ohne Fugen-s, siehe schreibweise())
		649   => self::AB,      // Kleine Ausn.-Bewilligung Sportschütze
		10794 => self::AB,      // Ausnahmebewilligung klein (Sammler)
		658   => self::KANTON,  // kantonale Ausnahmebewilligung
	);

	/** Sportschützen- und Sammler-Bewilligung (Attribut 12). 649 nie ohne 10794 (Julia 21.12.). */
	const TERM_SPORT   = 649;
	const TERM_SAMMLER = 10794;
	/** Wortlaut der Sammler-Alternative neben 649 (Julia 21.12.: «oder Ausnahmebewilligung Sammler»). */
	const TEXT_SAMMLER = 'Ausnahmebewilligung Sammler';

	const TEXT_AUSWEIS = 'gültige Ausweiskopie (Pass/ID)';
	const TEXT_AB      = 'Ausnahmebewilligung für Sportschützen oder Sammler (Kleine Ausn.-Bewilligung Sportschütze oder Ausnahmebewilligung Sammler)'; // Julia 22.12.
	const TEXT_KANTON  = 'kantonale Ausnahmebewilligung';
	const TEXT_WES     = 'WES (Waffenerwerbsschein)';
	const ABKLAERUNG   = 'Abklärung durch Armatum';
	/**
	 * 1.0.28 (Julia 31.12.): Kundentext, solange eine Abklärung offen ist (z.B. Funktionsweise der Waffe nicht erfasst).
	 * Der interne Grund steht nur in der Werkstatt-Notiz (Bestellung), nie beim Kunden.
	 */
	const ABKLAERUNG_KUNDE = 'Wir klären die Erwerbsbedingung für diese Waffe ab und melden uns vor der Bestellung.';
	/** 1.0.28: Vorsatz des internen Grunds in der Werkstatt-Notiz. */
	const ABKLAERUNG_NOTIZ = 'Abklärung Erwerb (intern, vor der Bestellung beim Lieferanten klären)';

	/** Art. 5 Abs. 1 Bst. d WG: 60 cm. */
	const MIN_LAENGE = 600;
	/** Art. 4 Abs. 2bis WG: Ladevorrichtung hoher Kapazität über 20 (Faust) bzw. 10 (Hand) Schuss. */
	const GRENZE_FAUST = 20;
	const GRENZE_HAND  = 10;
	/** Geschätzte Waffenlänge (aus Bildpunkten, ±60 mm): nur entscheiden, wenn sie so weit von 60 cm weg ist. */
	const SCHAETZ_MARGE = 100;

	/** Bauart der Schulterstütze (Feld «schaft_art»). */
	const SCHAFT_ARTEN = array(
		'fest'     => 'fest',
		'teleskop' => 'Teleskop (verstellbar)',
		'klapp'    => 'Klappschaft',
		'ohne'     => 'kein Schaft (Abdeckung)',
	);

	/** Funktionsweise der Waffe (Feld «funktion»). */
	const FUNKTIONEN = array(
		'halbautomat' => 'Halbautomat',
		'repetierer'  => 'Repetierer / Unterhebel / Vorderschaft',
		'andere'      => 'andere (Revolver, Kipplauf, Einzellader …)',
	);

	/** Lampen mit Laser am Namen erkennen (Feld «laser» geht vor). */
	const LASER_RE = '/laser(?!\s*-?\s*(rail|schiene))|\bX400|\bTLR[- ]?(2|4|6|8)(?!\d)|\bDBAL|\bPEQ|\bNGAL|\bMAWL|\bLA-5|\bPERST/i';
	/** Nachtsicht-/Wärmebildzielgeräte (Optik): gleich wie Laser (Julia Ziffer 1). */
	const NACHTSICHT_RE = '/nachtsicht|w(ä|ae)rmebild|thermal|night\s*vision/i';

	// ------------------------------------------------------------------------------------------
	// Fakten aus den Produktdaten
	// ------------------------------------------------------------------------------------------

	/** Terms des Attributs 12 eines Produkts: id => Name (Varianten: vom Hauptprodukt). */
	public static function terms( $product_id ) {
		$pid   = AK_Data::parent_of( $product_id ) ? AK_Data::parent_of( $product_id ) : $product_id;
		$terms = get_the_terms( $pid, self::TAX );
		$out   = array();
		foreach ( ( $terms && ! is_wp_error( $terms ) ) ? $terms : array() as $t ) {
			$out[ (int) $t->term_id ] = self::schreibweise( trim( wp_specialchars_decode( (string) $t->name ) ) );
		}
		return $out;
	}

	/**
	 * Ab 1.0.20 (Julia 14.12.): Schreibweise «Waffenerwerbsschein» (mit s) überall, auch wenn der Begriff im Shop
	 * (Attribut 12, Term 617) noch ohne Fugen-s geschrieben ist. Gilt für Konfigurator, Warenkorb, Mail, Merkliste.
	 */
	public static function schreibweise( $text ) {
		return preg_replace( '/([Ww])affenerwerbs?schein/u', '$1affenerwerbsschein', (string) $text );
	}

	/** Stufe eines Terms: bekannte ID, sonst aus dem Namen. */
	public static function term_stufe( $id, $name ) {
		if ( isset( self::TERM_STUFE[ $id ] ) ) {
			return self::TERM_STUFE[ $id ];
		}
		$checks = array(
			'/kantonal/i'                 => self::KANTON,
			'/ausnahme|ausn\./i'          => self::AB,
			'/\bWES\b|waffenerwerb/i'     => self::WES,
			'/strafregister/i'            => self::STRAF,
			'/vertrag/i'                  => self::VERTRAG,
			'/ausweis/i'                  => self::AUSWEIS,
		);
		foreach ( $checks as $re => $stufe ) {
			if ( preg_match( $re, $name ) ) {
				return $stufe;
			}
		}
		return self::AUSWEIS; // Unbekannte Bedingung: mindestens irgendein Dokument.
	}

	/** Höchste Stufe einer Term-Liste. */
	public static function stufe( $terms ) {
		$max = self::KEINE;
		foreach ( (array) $terms as $id => $name ) {
			$max = max( $max, self::term_stufe( $id, $name ) );
		}
		return $max;
	}

	/**
	 * Text einer Term-Liste ohne Ausweiskopie (die kommt immer dazu).
	 * Ausnahmebewilligungen (Sportschütze, Sammler) sind Alternativen («oder»), der Rest gilt zusammen («+»).
	 */
	public static function terms_text( $terms ) {
		$alt = array();
		$and = array();
		foreach ( (array) $terms as $id => $name ) {
			$s = self::term_stufe( $id, $name );
			if ( self::AUSWEIS === $s ) {
				continue;
			}
			if ( self::AB === $s ) {
				$alt[ $id ] = $name;
			} else {
				$and[ $name ] = $s;
			}
		}
		// Ab 1.0.25 (Julia 21.12., T1 Frage 2): Die Sportschützen-Bewilligung (649) steht nie ohne die Sammler-Alternative,
		// immer «… Sportschütze oder Ausnahmebewilligung Sammler», auch wenn am Produkt nur 649 hinterlegt ist.
		if ( isset( $alt[ self::TERM_SPORT ] ) ) {
			$sport = $alt[ self::TERM_SPORT ];
			unset( $alt[ self::TERM_SPORT ], $alt[ self::TERM_SAMMLER ] );
			$alt = array( self::TERM_SPORT => $sport, self::TERM_SAMMLER => self::TEXT_SAMMLER ) + $alt;
		}
		$alt = array_values( array_unique( $alt ) );
		arsort( $and );
		$parts = array_keys( $and );
		if ( $alt ) {
			$parts[] = implode( ' oder ', $alt );
			usort(
				$parts,
				function ( $a, $b ) use ( $and ) {
					$sa = isset( $and[ $a ] ) ? $and[ $a ] : self::AB;
					$sb = isset( $and[ $b ] ) ? $and[ $b ] : self::AB;
					return $sb - $sa;
				}
			);
		}
		return implode( ' + ', $parts );
	}

	/** Zahl in mm aus einem Feld (Komma erlaubt), 0 = leer. */
	private static function mm( $product_id, $key ) {
		$v = str_replace( ',', '.', (string) AK_Data::meta( $product_id, $key ) );
		return preg_match( '/\d+(\.\d+)?/', $v, $m ) ? (float) $m[0] : 0.0;
	}

	/** Magazinkapazität: Feld «magazin», sonst Attribut «Magazinkapazität» (grösste Zahl, ohne Klammern), 0 = unbekannt. */
	public static function magazine( $product_id ) {
		$own = self::mm( $product_id, 'magazin' );
		if ( $own > 0 ) {
			return (int) $own;
		}
		$p   = wc_get_product( $product_id );
		$raw = $p ? preg_replace( '/\(.*?\)/', '', wp_specialchars_decode( (string) $p->get_attribute( 'pa_magazinkapazitaet' ) ) ) : '';
		preg_match_all( '/\d+/', (string) $raw, $m );
		return $m[0] ? (int) max( array_map( 'intval', $m[0] ) ) : 0;
	}

	/**
	 * Setup-Check einer Waffe (Runde 3, 01.01.2027): Angaben, ohne die die Erwerbsprüfung womöglich falsch rechnet.
	 * Schlüssel => Text fürs Admin (Produkt-Box, Prüfliste, REST).
	 *  magazin:   weder Feld «Magazin» noch Attribut «Magazinkapazität» (Magazingrenze nicht prüfbar).
	 *  waffenart: Feld «Waffenart» leer (Julia 01.01.): «Waffenart nicht erfasst (Vermutung: …)» bzw. «(Abklärung: …)».
	 *  funktion:  Funktionsweise weder im Feld noch aus Kategorie, Name oder Plattform erkennbar.
	 *
	 * @return array<string,string>
	 */
	public static function setup_warnungen( $weapon_id ) {
		if ( 'waffe' !== AK_Data::role( $weapon_id ) ) {
			return array();
		}
		$out = array();
		if ( self::magazine( $weapon_id ) <= 0 ) {
			$out['magazin'] = 'Magazinkapazität fehlt (Feld «Magazin [Schuss]» leer, kein Attribut «Magazinkapazität»): Die Erwerbsprüfung kann die Magazingrenze nicht prüfen.';
		}
		$i = AK_Data::weapon_type_info( $weapon_id );
		if ( 'kategorie' === $i['quelle'] ) {
			$out['waffenart'] = 'Waffenart nicht erfasst (Vermutung: ' . AK_Data::WEAPON_TYPES[ $i['art'] ] . ', aus ' . $i['grund'] . '). Bitte im Feld «Waffenart» setzen.';
		} elseif ( 'abklaerung' === $i['quelle'] ) {
			$out['waffenart'] = 'Waffenart nicht erfasst (Abklärung: ' . $i['grund'] . '). Kunden sehen «' . self::ABKLAERUNG_KUNDE . '» Bitte im Feld «Waffenart» setzen.';
		}
		if ( '' === self::function_type( $weapon_id ) ) {
			$out['funktion'] = 'Funktionsweise unbekannt: bitte im Feld «Funktionsweise» setzen (sonst «Abklärung durch Armatum»).';
		}
		return $out;
	}

	/** Funktionsweise: Feld, sonst Kategorie, sonst Plattform/Waffenart, sonst '' (unbekannt). */
	public static function function_type( $weapon_id ) {
		$f = (string) AK_Data::meta( $weapon_id, 'funktion' );
		if ( isset( self::FUNKTIONEN[ $f ] ) ) {
			return $f;
		}
		$pid  = AK_Data::parent_of( $weapon_id ) ? AK_Data::parent_of( $weapon_id ) : $weapon_id;
		$cats = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
		$text = implode( ' ', is_wp_error( $cats ) ? array() : (array) $cats ) . ' ' . get_the_title( $pid );
		if ( preg_match( '/revolver|kipplauf|einzellader|drilling|bockdoppel|doppelflinte/i', $text ) ) {
			return 'andere';
		}
		if ( preg_match( '/halbautomat|selbstlade|semi.?auto/i', $text ) ) {
			return 'halbautomat';
		}
		if ( preg_match( '/repetier|bolt.?action|geradezug|unterhebel|vorderschaft|pump/i', $text ) ) {
			return 'repetierer';
		}
		$plat = AK_Data::platforms( $weapon_id );
		if ( array_intersect( $plat, array( 'ar15', 'ar10', 'ak' ) ) ) {
			return 'halbautomat';
		}
		if ( in_array( 'repetierer', $plat, true ) ) {
			return 'repetierer';
		}
		if ( 'pistole' === AK_Data::weapon_type( $weapon_id ) ) {
			return 'halbautomat'; // Pistolen sind Halbautomaten, Revolver oben ausgenommen.
		}
		return '';
	}

	/**
	 * Länge der Waffe ohne Schulterstütze in mm (Mündung bis Schaftaufnahme).
	 * Feld «laenge_ohne_schaft», sonst geschätzt aus Messpunkten und Punkt der Schaftaufnahme.
	 *
	 * @return array( Länge, geschätzt? )
	 */
	public static function length_without_stock( $weapon_id ) {
		$own = self::mm( $weapon_id, 'laenge_ohne_schaft' );
		if ( $own > 0 ) {
			return array( $own, false );
		}
		$s  = AK_Data::point( $weapon_id, 'slot_schaft_anchor' );
		$p1 = AK_Data::point( $weapon_id, 'p1' );
		$p2 = AK_Data::point( $weapon_id, 'p2' );
		$k  = AK_Data::scale( $weapon_id );
		if ( ! $s || ! $p1 || ! $p2 || $k <= 0 ) {
			return array( 0.0, false );
		}
		return array( max( abs( $p1[0] - $s[0] ), abs( $p2[0] - $s[0] ) ) * $k, true );
	}

	/** Bauart einer Schulterstütze: Feld, sonst aus dem Namen, sonst '' (unbekannt). */
	public static function stock_type( $part_id ) {
		$t = (string) AK_Data::meta( $part_id, 'schaft_art' );
		if ( isset( self::SCHAFT_ARTEN[ $t ] ) ) {
			return $t;
		}
		$pid  = AK_Data::parent_of( $part_id ) ? AK_Data::parent_of( $part_id ) : $part_id;
		$name = wp_specialchars_decode( (string) get_the_title( $pid ) );
		if ( preg_match( '/klapp|fold|zhukov/i', $name ) ) {
			return 'klapp';
		}
		if ( preg_match( '/\bfixed\b|\bfest\b|\bA[12]\b|\bPRS\b|rifle\s+stock|präzision|precision/i', $name ) ) {
			return 'fest';
		}
		if ( preg_match( '/teleskop|collapsible|carbine|verstellbar|adjustable|\bCTR\b|\bMOE\b|SL-?K|\bSTR\b|\bACS\b|SOPMOD|\bUBR\b|crane|e-?stock|\bBCM\b|gunfighter|\bSL\b/i', $name ) ) {
			return 'teleskop';
		}
		return '';
	}

	/** Brace (Pistolen-Stabilisator): Feld «brace», sonst Name. */
	public static function is_brace( $part_id ) {
		$v = (string) AK_Data::meta( $part_id, 'brace' );
		if ( 'yes' === $v || 'no' === $v ) {
			return 'yes' === $v;
		}
		$pid = AK_Data::parent_of( $part_id ) ? AK_Data::parent_of( $part_id ) : $part_id;
		return AK_Data::name_has_brace( get_the_title( $pid ) ) || (bool) preg_match( '/brace/i', (string) get_the_title( $pid ) );
	}

	/** Laserzielgerät: Gruppe Laser, Feld «laser», sonst Name (bei Lampen). Nachtsicht-/Wärmebild bei Optik. */
	public static function is_laser( $part_id ) {
		$v = (string) AK_Data::meta( $part_id, 'laser' );
		if ( 'yes' === $v || 'no' === $v ) {
			return 'yes' === $v;
		}
		if ( 'laser' === AK_Data::group( $part_id ) ) {
			return true;
		}
		$pid  = AK_Data::parent_of( $part_id ) ? AK_Data::parent_of( $part_id ) : $part_id;
		$name = (string) get_the_title( $pid );
		if ( 'lampe' === AK_Data::group( $part_id ) ) {
			return (bool) preg_match( self::LASER_RE, $name );
		}
		return false;
	}

	public static function is_night_vision( $part_id ) {
		$pid = AK_Data::parent_of( $part_id ) ? AK_Data::parent_of( $part_id ) : $part_id;
		return in_array( AK_Data::role( $part_id ), array( 'optik', 'magnifier' ), true ) && (bool) preg_match( self::NACHTSICHT_RE, (string) get_the_title( $pid ) );
	}

	/** Fakten einer Waffe für evaluate(). */
	public static function weapon_facts( $weapon_id ) {
		list( $len, $est ) = self::length_without_stock( $weapon_id );
		$classes           = AK_Data::caliber_classes( $weapon_id );
		return array(
			'id'                 => (int) $weapon_id,
			'name'               => get_the_title( $weapon_id ),
			'terms'              => self::terms( $weapon_id ),
			// Julia 01.01.2027: '' = Waffenart nicht erfasst und nicht eindeutig (Abklärung, evaluate() rechnet beide Arten).
			'art'                => AK_Data::weapon_type_info( $weapon_id )['art'],
			'art_grund'          => AK_Data::weapon_type_info( $weapon_id )['grund'],
			'funktion'           => self::function_type( $weapon_id ),
			'randfeuer'          => $classes && ! array_diff( $classes, array( 'kk' ) ),
			'magazin'            => self::magazine( $weapon_id ),
			'laenge_ohne_schaft' => $len,
			'laenge_geschaetzt'  => $est,
			'laenge_eingeklappt' => self::mm( $weapon_id, 'laenge_eingeklappt' ),
			// Originalschaft der Waffe: nur das Feld (kein Raten aus dem Namen der Waffe).
			'schaft_art'         => isset( self::SCHAFT_ARTEN[ (string) AK_Data::meta( $weapon_id, 'schaft_art' ) ] ) ? (string) AK_Data::meta( $weapon_id, 'schaft_art' ) : '',
		);
	}

	/** Fakten eines Teils für evaluate(). */
	public static function part_facts( $part_id ) {
		$g    = AK_Data::group( $part_id );
		$role = AK_Data::role( $part_id );
		$fn   = (string) AK_Data::meta( $part_id, 'eingeklappt_funktion' );
		return array(
			'id'                   => (int) $part_id,
			'name'                 => get_the_title( AK_Data::parent_of( $part_id ) ? AK_Data::parent_of( $part_id ) : $part_id ),
			'gruppe'               => $g ? $g : $role,
			'terms'                => self::terms( $part_id ),
			'schalldaempfer'       => 'schalldaempfer' === $g,
			'laser'                => self::is_laser( $part_id ),
			'nachtsicht'           => self::is_night_vision( $part_id ),
			'schaft_art'           => 'schaft' === $g ? self::stock_type( $part_id ) : '',
			'brace'                => 'schaft' === $g && self::is_brace( $part_id ),
			'laenge_eingeklappt'   => 'schaft' === $g ? self::mm( $part_id, 'laenge_eingeklappt' ) : 0.0,
			'eingeklappt_funktion' => 'nein' !== $fn,
			'magazin'              => (int) self::mm( $part_id, 'magazin' ),
			'magazin_plus'         => (int) self::mm( $part_id, 'magazin_plus' ),
		);
	}

	/**
	 * Zusammenfassung für eine Auswahl (Waffe + beliebige Produkt-IDs: Optik, Montage, Zubehör, Adapter).
	 * Ab 1.0.28 (Viktor 30.12.): $eigene = «Ich habe die Waffe schon». Die Waffe wird nicht gekauft, ihre eigene
	 * Erwerbsbedingung fällt weg; die Kombinationsregeln (R2–R6) gelten weiter, weil sie die Kundenwaffe betreffen.
	 */
	public static function for_selection( $weapon_id, $part_ids, $eigene = false ) {
		$parts = array();
		foreach ( array_unique( array_filter( array_map( 'intval', (array) $part_ids ) ) ) as $pid ) {
			if ( $pid !== (int) $weapon_id ) {
				$parts[] = self::part_facts( $pid );
			}
		}
		$w = self::weapon_facts( $weapon_id );
		if ( $eigene ) {
			$w['eigene'] = true;
		}
		return self::evaluate( $w, $parts );
	}

	/** Ab 1.0.28: Bezeichnung der Waffe in der Zusammenfassung, wenn der Kunde sie schon hat. */
	const FUER_KUNDENWAFFE = 'Kundenwaffe';

	/**
	 * Ab 1.0.28 (Julia 30.12.): Zeile «Kundenwaffe», wenn erst die Kombination die Kundenwaffe bewilligungspflichtig
	 * macht (R2 Brace/Schulterstütze an Faustfeuerwaffe mit R3, R3 Magazin über 20/10, R4 Klappschaft unter 60 cm).
	 */
	const KUNDENWAFFE_AB = 'Mit diesem Umbau braucht deine Waffe eine Ausnahmebewilligung. Bring sie zur Montage mit.';

	/** Ab 1.0.28 (Julia 30.12.): Zusatz der Werkstatt-Notiz im gleichen Fall. */
	const KUNDENWAFFE_NOTIZ = 'Montage nur mit Kopie der Ausnahmebewilligung für genau diese Waffe (Art. 9e WV).';

	/** Bedingung eines einzelnen Teils für die Karte im Konfigurator («Erwerb: …»), '' = frei. */
	public static function product_text( $product_id ) {
		$terms = self::terms( $product_id );
		$text  = self::terms_text( $terms );
		if ( 'waffe' !== AK_Data::role( $product_id ) && self::stufe( $terms ) < self::KANTON ) {
			if ( 'schalldaempfer' === AK_Data::group( $product_id ) || self::is_laser( $product_id ) || self::is_night_vision( $product_id ) ) {
				$text = self::TEXT_KANTON;
			}
		}
		if ( '' === $text ) {
			return $terms ? self::TEXT_AUSWEIS : '';
		}
		return $text . ' + Ausweiskopie';
	}

	// ------------------------------------------------------------------------------------------
	// Regeln
	// ------------------------------------------------------------------------------------------

	/**
	 * Mindestanforderung der Zusammenstellung.
	 *
	 * @param array $w     Fakten der Waffe (weapon_facts).
	 * @param array $parts Fakten der Teile (part_facts).
	 * @return array {
	 *   stufe: höchste Stufe, zeilen: [ {fuer, name, text, stufe, grund} ], abklaerung: [Text], sperre: [Text],
	 *   satz: «Für diese Zusammenstellung brauchst du mindestens: …»
	 * }
	 */
	public static function evaluate( $w, $parts ) {
		// Julia 01.01.2027: Waffenart nicht erfasst und nicht eindeutig: nicht raten. Beide Arten rechnen, die strengere
		// Bedingung gilt, dazu «Abklärung durch Armatum» (Kundentext ABKLAERUNG_KUNDE, Dokumente-Zusatz bleibt).
		// Eine Sperre gilt nur, wenn beide Arten sperren; sonst geht ihr Grund in die Abklärung.
		if ( array_key_exists( 'art', $w ) && '' === (string) $w['art'] ) {
			$p = self::evaluate( array_merge( $w, array( 'art' => 'pistole' ) ), $parts );
			$l = self::evaluate( array_merge( $w, array( 'art' => 'langwaffe' ) ), $parts );
			$r = self::strenger( $p, $l ) ? $p : $l;
			$o = $r === $p ? $l : $p;
			$abkl = array( 'Waffenart nicht erfasst (' . ( isset( $w['art_grund'] ) ? $w['art_grund'] : 'keine Kategorie mit Waffenart' ) . '): gerechnet mit der strengeren Bedingung.' );
			$abkl = array_merge( $abkl, $r['abklaerung'], $o['abklaerung'] );
			if ( ! ( $p['sperre'] && $l['sperre'] ) ) {
				$abkl      = array_merge( $abkl, $p['sperre'], $l['sperre'] );
				$r['sperre'] = array();
			}
			$r['abklaerung']     = array_values( array_unique( $abkl ) );
			$r['teile_pflicht']  = true;
			$r['kundenwaffe_ab'] = $p['kundenwaffe_ab'] || $l['kundenwaffe_ab'];
			$r['waffe_ausnahme'] = $p['waffe_ausnahme'] || $l['waffe_ausnahme'];
			$r['satz']           = self::sentence( $r );
			$r['kurz']           = self::short_sentence( $r );
			return $r;
		}
		$abkl   = array();
		$sperre = array();
		$zeilen = array();

		// Waffe: eigene Bedingung aus dem Attribut.
		// Ab 1.0.28 (Viktor 30.12.): Kundenwaffe ($w['eigene']): nicht gekauft, ohne eigene Bedingung, nur die
		// Kombinationsregeln unten heben die Stufe an (z. B. Brace an Pistole, Klappschaft-Länge, Magazin über 20).
		$eigene  = ! empty( $w['eigene'] );
		$w_terms = ! $eigene && isset( $w['terms'] ) ? (array) $w['terms'] : array();
		$waffe   = array(
			'fuer'  => $eigene ? self::FUER_KUNDENWAFFE : 'Waffe',
			'name'  => $w['name'],
			'text'  => self::terms_text( $w_terms ),
			'stufe' => self::stufe( $w_terms ),
			'grund' => '',
		);
		if ( ! $w_terms && ! $eigene ) {
			$abkl[] = 'Für die Waffe ist keine Erwerbsbedingung hinterlegt.';
		}
		$raise = function ( $stufe, $text, $grund ) use ( &$waffe ) {
			if ( $stufe > $waffe['stufe'] ) {
				$waffe['stufe'] = $stufe;
				$waffe['text']  = $text;
				$waffe['grund'] = $grund;
			} elseif ( $stufe === $waffe['stufe'] && '' === $waffe['grund'] ) {
				$waffe['grund'] = $grund;
			}
		};

		$stocks = array_values( array_filter( $parts, function ( $p ) { return 'schaft' === $p['gruppe']; } ) );
		$stock  = $stocks ? $stocks[0] : null;
		$pistol = 'pistole' === $w['art'];
		$semi   = 'halbautomat' === $w['funktion'];

		// R5: Langwaffe ohne Schulterstütze.
		if ( $stock && ! $pistol && 'ohne' === $stock['schaft_art'] ) {
			$sperre[] = 'Eine Langwaffe ohne Schulterstütze bieten wir nicht an (Art. 33 Abs. 3 WV).';
		}

		// R2: Schulterstütze oder Brace an Faustfeuerwaffe = Handfeuerwaffe.
		$hand = ! $pistol;
		if ( $pistol && $stock && 'ohne' !== $stock['schaft_art'] ) {
			$hand = true;
		}
		$brace_note = $pistol && $hand ? 'Mit ' . ( $stock['brace'] ? 'Brace' : 'Schulterstütze' ) . ' gilt die Pistole als Handfeuerwaffe (Art. 4a Abs. 1 WV). ' : '';

		// R3: Magazinkapazität (Waffe, Magazin als Teil, Verlängerung).
		$cap  = (int) $w['magazin'];
		$plus = 0;
		foreach ( $parts as $p ) {
			if ( $p['magazin'] > 0 ) {
				$cap = max( $cap, $p['magazin'] );
			}
			$plus += max( 0, $p['magazin_plus'] );
		}
		$cap_total = $cap > 0 ? $cap + $plus : 0;
		$grenze    = $hand ? self::GRENZE_HAND : self::GRENZE_FAUST;
		if ( empty( $w['randfeuer'] ) ) {
			if ( $cap_total > $grenze ) {
				if ( $semi ) {
					$what = $plus ? 'Das Magazin mit Verlängerung fasst ' . $cap_total . ' Schuss' : 'Das Magazin fasst ' . $cap_total . ' Schuss';
					$raise( self::AB, self::TEXT_AB, $brace_note . $what . ', mehr als ' . $grenze . ' Schuss (Art. 5 Abs. 1 Bst. c WG).' );
				} elseif ( '' === $w['funktion'] ) {
					$abkl[] = 'Magazin über ' . $grenze . ' Schuss: Funktionsweise der Waffe nicht erfasst.';
				}
			} elseif ( ! $cap && ( $plus || ( $pistol && $hand ) ) ) {
				$abkl[] = 'Magazinkapazität der Waffe ist nicht erfasst (Grenze ' . $grenze . ' Schuss).';
			}
		}

		// R6: Repetierer mit Klapp-/Teleskopschaft oder Brace = WES (fremder oder eigener Schaft).
		$folding = in_array( $stock ? $stock['schaft_art'] : '', array( 'klapp', 'teleskop' ), true ) || ( $stock && $stock['brace'] );
		$wes_why = 'Repetierer mit Klapp- oder Teleskopschaft: ohne WES gibt es nur Handrepetierer mit festem Schaft (Art. 10 Abs. 1 Bst. b WG, Art. 19 Abs. 1 WV).';
		if ( 'repetierer' === $w['funktion'] ) {
			if ( $stock && 'ohne' !== $stock['schaft_art'] ) {
				if ( $folding ) {
					$raise( self::WES, self::TEXT_WES, $wes_why );
				} elseif ( '' === $stock['schaft_art'] ) {
					$abkl[] = 'Bauart der Schulterstütze (fest, Teleskop, Klapp) ist nicht erfasst.';
				}
			} elseif ( ! $stock && in_array( $w['schaft_art'], array( 'klapp', 'teleskop' ), true ) ) {
				$raise( self::WES, self::TEXT_WES, $wes_why );
			}
		}

		// R4: Klapp- oder Teleskopschaft (Fremdschaft, auch Brace an Faustfeuerwaffe über R2) an Halbautomat.
		// Ab 1.0.28 (Julia 30.12., Nachauftrag 3), mit und ohne Schalter «Ich habe die Waffe schon» gleich:
		// Art. 5 Abs. 1 Bst. d WG gilt, ausser es ist belegt, dass die Waffe eingeklappt nicht unter 60 cm kommt
		// oder eingeklappt nicht schussfähig ist. Belegt heisst:
		//  - Länge ohne Schulterstütze erfasst (nicht geschätzt) und mindestens 60 cm (ab 1.0.13, Julia C / Karl 28.11.), oder
		//  - beide Längen erfasst (Waffe ohne Schaft nicht geschätzt, Schaft eingeklappt) und zusammen mindestens 60 cm, oder
		//  - Feld «eingeklappt schussfähig» ausdrücklich «nein» (leer = schussfähig).
		// Klappbar, Bauart unbekannt (Feld _ak_schaft_art, sonst Name, sonst leer) oder Länge unbekannt/geschätzt: kantonale
		// Ausnahmebewilligung statt wie bis 1.0.27 «Abklärung durch Armatum». Pistole mit unbekannter Funktionsweise
		// rechnet wie ein Halbautomat (Nachauftrag 2), Langwaffe mit unbekannter Funktionsweise wie bisher: Abklärung.
		$long_enough = $w['laenge_ohne_schaft'] >= self::MIN_LAENGE && empty( $w['laenge_geschaetzt'] );
		$est         = ! empty( $w['laenge_geschaetzt'] );
		if ( $stock && $hand && in_array( $stock['schaft_art'], array( 'klapp', 'teleskop', '' ), true ) && 'repetierer' !== $w['funktion'] ) {
			if ( $semi || ( $pistol && '' === $w['funktion'] ) ) {
				$was = $stock['brace'] ? 'Brace' : 'Schulterstütze';
				if ( $long_enough || ! $stock['eingeklappt_funktion'] ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
					// Belegt: Waffe ohne Schaft ≥ 60 cm, oder eingeklappt nicht schussfähig (z.B. AR15 Direktgas mit umgeklapptem Buffer Tube).
				} elseif ( $stock['laenge_eingeklappt'] > 0 && $w['laenge_ohne_schaft'] > 0 && ! $est ) {
					$total = $w['laenge_ohne_schaft'] + $stock['laenge_eingeklappt'];
					if ( $total < self::MIN_LAENGE ) {
						$raise(
							self::KANTON,
							self::TEXT_KANTON,
							$brace_note . 'Mit eingeklappter bzw. eingeschobener ' . $was . ' ist die Waffe ' . round( $total / 10 ) . ' cm lang, kürzer als 60 cm (Art. 5 Abs. 1 Bst. d WG). Die Ausnahme für Sportschützen gilt dafür nicht.'
						);
					}
				} else {
					if ( '' === $stock['schaft_art'] ) {
						$warum = 'Die Bauart der ' . $was . ' ist nicht erfasst, wir rechnen mit klappbar';
					} elseif ( $est && $stock['laenge_eingeklappt'] > 0 ) {
						$warum = 'Eingeklappt etwa ' . round( ( $w['laenge_ohne_schaft'] + $stock['laenge_eingeklappt'] ) / 10 ) . ' cm, die Länge der Waffe ist nur geschätzt';
					} else {
						$warum = 'Die Länge im eingeklappten bzw. eingeschobenen Zustand ist nicht belegt';
					}
					$raise(
						self::KANTON,
						self::TEXT_KANTON,
						$brace_note . 'Mit klappbarer bzw. einschiebbarer ' . $was . ' ist die Waffe unter 60 cm kürzbar (Art. 5 Abs. 1 Bst. d WG). ' . $warum . '. Die Ausnahme für Sportschützen gilt dafür nicht.'
					);
				}
			} elseif ( '' === $w['funktion'] && '' !== $stock['schaft_art'] ) {
				$abkl[] = 'Klapp- oder Teleskopschaft: Funktionsweise der Waffe ist nicht erfasst.';
			}
		}
		// R4 Originalschaft: Waffe mit eigenem Klapp-/Teleskopschaft, eingeklappt laut Hersteller unter 60 cm.
		// Ab 1.0.28 (Julia 30.12.): Länge nicht erfasst = Bst. d (vorher Abklärung).
		if ( ! $stock && $hand && $semi && $w['laenge_eingeklappt'] > 0 && $w['laenge_eingeklappt'] < self::MIN_LAENGE ) {
			$raise( self::KANTON, self::TEXT_KANTON, 'Mit eingeklapptem bzw. eingeschobenem Originalschaft ist die Waffe ' . round( $w['laenge_eingeklappt'] / 10 ) . ' cm lang, kürzer als 60 cm (Art. 5 Abs. 1 Bst. d WG). Die Ausnahme für Sportschützen gilt dafür nicht.' );
		} elseif ( ! $stock && $hand && $semi && $w['laenge_eingeklappt'] <= 0 && ! $long_enough && in_array( $w['schaft_art'], array( 'klapp', 'teleskop' ), true ) ) {
			$raise( self::KANTON, self::TEXT_KANTON, 'Mit klappbarem bzw. einschiebbarem Originalschaft ist die Waffe unter 60 cm kürzbar (Art. 5 Abs. 1 Bst. d WG). Die Länge im eingeklappten bzw. eingeschobenen Zustand ist nicht belegt. Die Ausnahme für Sportschützen gilt dafür nicht.' );
		}
		if ( $brace_note && '' === $waffe['grund'] ) {
			$waffe['grund'] = trim( $brace_note );
		}
		// 1.0.28 (Julia 30.12.): Kundenwaffe ohne eigene Bedingung, nur R3/R4 heben sie auf eine Ausnahmebewilligung
		// (R2 wirkt über die tiefere Magazingrenze). Die Zeile zeigt dann Julias Satz statt des Dokuments.
		$kunde_ab = $eigene && in_array( $waffe['stufe'], array( self::AB, self::KANTON ), true );
		if ( $kunde_ab ) {
			$waffe['hinweis'] = self::KUNDENWAFFE_AB;
		}
		// Julia 30.12. (Nachauftrag 3): Zusatz beim Zurücklegen, sobald für ein Teil irgendeine Bedingung angezeigt wird:
		// Erwerbsattribut (auch Vertrag, Strafregister, Ausweis), R1 (Laser, Schalldämpfer, Nachtsicht) oder Magazin bzw.
		// Verlängerung, wenn das Magazin über der Grenze liegt (R3).
		$mag_ueber     = $cap_total > $grenze && empty( $w['randfeuer'] );
		$teile_pflicht = (bool) array_filter(
			$parts,
			function ( $p ) use ( $mag_ueber ) {
				return ! empty( $p['terms'] ) || $p['schalldaempfer'] || $p['laser'] || $p['nachtsicht'] || ( $mag_ueber && ( $p['magazin'] > 0 || $p['magazin_plus'] > 0 ) );
			}
		);
		if ( $waffe['stufe'] >= self::VERTRAG || $waffe['grund'] ) {
			$zeilen[] = $waffe;
		}

		// R1 und übrige Teile.
		foreach ( $parts as $p ) {
			$stufe = self::stufe( $p['terms'] );
			$text  = self::terms_text( $p['terms'] );
			$grund = '';
			if ( $p['schalldaempfer'] || $p['laser'] || $p['nachtsicht'] ) {
				$what = $p['schalldaempfer'] ? 'Schalldämpfer' : ( $p['laser'] ? 'Laserzielgerät' : 'Nachtsicht- oder Wärmebildzielgerät' );
				$grund = $what . ', je Stück eine Bewilligung (Art. 5 Abs. 2 Bst. d WG).';
				if ( $stufe < self::KANTON ) {
					$stufe = self::KANTON;
					$text  = self::TEXT_KANTON;
				}
			}
			if ( $stufe >= self::VERTRAG ) {
				$zeilen[] = array(
					'fuer'  => self::label( $p ),
					'name'  => $p['name'],
					'text'  => $text,
					'stufe' => $stufe,
					'grund' => $grund,
				);
			}
		}

		$max = $waffe['stufe'];
		foreach ( $parts as $p ) {
			$max = max( $max, self::stufe( $p['terms'] ) );
		}
		foreach ( $zeilen as $z ) {
			$max = max( $max, $z['stufe'] );
		}
		usort(
			$zeilen,
			function ( $a, $b ) {
				return $b['stufe'] - $a['stufe'];
			}
		);
		$out = array(
			'stufe'      => $max,
			'zeilen'     => $zeilen,
			'abklaerung' => array_values( array_unique( $abkl ) ),
			'sperre'     => $sperre,
			// 1.0.28 (Julia 30.12.): Kombination macht die Kundenwaffe bewilligungspflichtig (Ausnahmebewilligung).
			'kundenwaffe_ab' => $kunde_ab,
			// 1.0.28 (Julia 30.12.): mindestens ein Teil ist selbst bewilligungspflichtig (Zurücklegen-Einleitung).
			// 1.0.28 (Julia 31.12.): offene Abklärung = Dokumente-Zusatz beim Zurücklegen bleibt aktiv.
			'teile_pflicht'  => $teile_pflicht || (bool) $abkl,
			// 1.0.28 (Runde 01.01., P4): gekaufte Waffe braucht eine Ausnahmebewilligung (Sportschütze/Sammler oder kantonal),
			// auch wenn erst die Kombination sie dazu macht. Kundenwaffe zählt nicht (wird nicht gekauft).
			'waffe_ausnahme' => ! $eigene && in_array( (int) $waffe['stufe'], array( self::AB, self::KANTON ), true ),
		);
		$out['satz'] = self::sentence( $out );
		$out['kurz'] = self::short_sentence( $out );
		return $out;
	}

	/** Julia 01.01.2027: Ist Ergebnis $a strenger als $b? Höhere Stufe, dann Sperre, dann mehr Zeilen mit Bedingung. */
	private static function strenger( $a, $b ) {
		if ( (int) $a['stufe'] !== (int) $b['stufe'] ) {
			return (int) $a['stufe'] > (int) $b['stufe'];
		}
		if ( (bool) $a['sperre'] !== (bool) $b['sperre'] ) {
			return (bool) $a['sperre'];
		}
		return count( $a['zeilen'] ) >= count( $b['zeilen'] );
	}

	/** 1.0.28 (Julia 31.12.): Text für Warenkorb und Bestellung (Kunde): Satz, bei Abklärung mit Kundentext, ohne internen Grund. */
	public static function kunden_text( $r ) {
		$satz = (string) $r['satz'];
		return $r['abklaerung'] && self::ABKLAERUNG_KUNDE !== $satz ? $satz . ' ' . self::ABKLAERUNG_KUNDE : $satz;
	}

	/** 1.0.28: interner Grund der Abklärung für die Werkstatt-Notiz, '' = keine Abklärung. */
	public static function abklaerung_intern( $r ) {
		return empty( $r['abklaerung'] ) ? '' : implode( ' ', $r['abklaerung'] );
	}

	/** Bezeichnung eines Teils in der Zusammenfassung. */
	public static function label( $p ) {
		if ( ! empty( $p['brace'] ) ) {
			return 'Brace';
		}
		if ( ! empty( $p['laser'] ) ) {
			return 'Laser';
		}
		if ( ! empty( $p['nachtsicht'] ) ) {
			return 'Nachtsichtgerät';
		}
		$labels = array(
			'optik'     => 'Optik',
			'montage'   => 'Montage',
			'magnifier' => 'Magnifier',
		);
		if ( isset( $labels[ $p['gruppe'] ] ) ) {
			return $labels[ $p['gruppe'] ];
		}
		return isset( AK_Data::GROUPS[ $p['gruppe'] ] ) ? preg_replace( '/\s*\(.*\)$/', '', AK_Data::GROUPS[ $p['gruppe'] ][1] ) : 'Teil';
	}

	/** Satz «Für diese Zusammenstellung brauchst du mindestens: …». */
	public static function sentence( $r ) {
		if ( $r['sperre'] ) {
			return 'Diese Zusammenstellung können wir so nicht anbieten.';
		}
		if ( self::vertrag_fall( $r ) ) {
			return self::SATZ_VERTRAG;
		}
		$by_text = array();
		foreach ( $r['zeilen'] as $z ) {
			if ( '' === $z['text'] ) {
				continue;
			}
			if ( ! isset( $by_text[ $z['text'] ] ) ) {
				$by_text[ $z['text'] ] = array();
			}
			if ( ! in_array( $z['fuer'], $by_text[ $z['text'] ], true ) ) {
				$by_text[ $z['text'] ][] = $z['fuer'];
			}
		}
		$parts = array();
		foreach ( $by_text as $text => $fuer ) {
			$parts[] = count( $by_text ) > 1 || 'Waffe' !== $fuer[0] || count( $fuer ) > 1 ? $text . ' (' . implode( ', ', $fuer ) . ')' : $text;
		}
		if ( $r['stufe'] >= self::AUSWEIS ) {
			$parts[] = self::TEXT_AUSWEIS;
		}
		if ( ! $parts ) {
			return $r['abklaerung'] ? self::ABKLAERUNG_KUNDE : 'Für diese Zusammenstellung sind keine Erwerbsdokumente nötig.'; // 1.0.28 (Julia 31.12.)
		}
		return 'Für diese Zusammenstellung brauchst du mindestens: ' . implode( ' + ', $parts ) . '.';
	}

	/**
	 * Ab 1.0.20 (Julia 14.12., verbindlich): Fall Vertrag/Strafregister. Vertrag, Strafregisterauszug und Ausweiskopie
	 * sind immer zusammen nötig, deshalb gilt hier nicht «strengstes Dokument»: genau dieser Satz, voll und kurz.
	 */
	const SATZ_VERTRAG   = 'Für diese Zusammenstellung brauchst du einen schriftlichen Vertrag, einen Strafregisterauszug (höchstens 3 Monate alt) und eine Ausweiskopie, ab 18 Jahren.';
	const LEISTE_VERTRAG = 'Erwerb: Vertrag + Strafregisterauszug + Ausweiskopie';

	/** Strengste Stufe ist schriftlicher Vertrag oder Strafregisterauszug (und nichts gesperrt). */
	public static function vertrag_fall( $r ) {
		return empty( $r['sperre'] ) && in_array( (int) $r['stufe'], array( self::VERTRAG, self::STRAF ), true );
	}

	/** Ab 1.0.20: strengstes Dokument in Kurzform (Kurzfassung unter dem Paket-Knopf). Vertrag/Strafregister: SATZ_VERTRAG. */
	const KURZ = array(
		self::KANTON  => 'eine kantonale Ausnahmebewilligung',
		self::AB      => 'eine Ausnahmebewilligung',
		self::WES     => 'einen Waffenerwerbsschein (WES)',
	);

	/**
	 * Ab 1.0.20 (Funnel 14.12.): Kurzfassung des Satzes für Zusammenfassung und Leiste. Nennt immer das strengste
	 * Dokument (nie weniger als der volle Satz, UWG Art. 3 Abs. 1 Bst. b) und ob weitere dazukommen.
	 * Der volle Satz bleibt unter «Details». Gesperrt, nichts nötig oder nur Abklärung: wie der volle Satz.
	 */
	public static function short_sentence( $r ) {
		if ( $r['sperre'] || $r['stufe'] < self::AUSWEIS || self::vertrag_fall( $r ) ) {
			return self::sentence( $r );
		}
		if ( ! isset( self::KURZ[ $r['stufe'] ] ) ) {
			return 'Für diese Zusammenstellung brauchst du eine gültige Ausweiskopie (Pass/ID).';
		}
		// Weitere Dokumente ausser der Ausweiskopie? (mehrere Bedingungen oder eine Bedingung mit «+»)
		$texts = array();
		foreach ( $r['zeilen'] as $z ) {
			if ( '' !== $z['text'] ) {
				$texts[ $z['text'] ] = true;
			}
		}
		$more = count( $texts ) > 1 || ( $texts && false !== strpos( (string) key( $texts ), ' + ' ) );
		return 'Für diese Zusammenstellung brauchst du ' . self::KURZ[ $r['stufe'] ] . ( $more ? ' und weitere Dokumente.' : ' und eine Ausweiskopie.' );
	}

	/** Ab 1.0.20: noch kürzer für die Handy-Leiste (eine Zeile), gleiche Aussage wie short_sentence(). */
	const LEISTE = array(
		self::KANTON  => 'kantonale Ausnahmebewilligung',
		self::AB      => 'Ausnahmebewilligung',
		self::WES     => 'WES',
	);

	public static function bar_sentence( $r ) {
		$kurz = self::short_sentence( $r );
		if ( $r['sperre'] || $r['stufe'] < self::AUSWEIS ) {
			return $kurz;
		}
		if ( self::vertrag_fall( $r ) ) {
			return self::LEISTE_VERTRAG;
		}
		if ( ! isset( self::LEISTE[ $r['stufe'] ] ) ) {
			return 'Erwerb: Ausweiskopie';
		}
		return 'Erwerb: ' . self::LEISTE[ $r['stufe'] ] . ( false !== strpos( $kurz, 'weitere Dokumente' ) ? ' + weitere' : ' + Ausweiskopie' );
	}

	/** HTML für Konfigurator und Warenkorb-Schritt. */
	public static function html( $r ) {
		// 1.0.20: Kurzfassung sichtbar, voller Satz und Angaben je Teil unter «Details» (aufklappbar).
		$kurz = isset( $r['kurz'] ) ? $r['kurz'] : self::short_sentence( $r );
		$h    = '<p class="ak-erwerb-kurz" data-leiste="' . esc_html( self::bar_sentence( $r ) ) . '">' . esc_html( $kurz ) . '</p>';
		if ( ! empty( $r['kundenwaffe_ab'] ) && ! $r['sperre'] ) {
			// 1.0.28 (Julia 30.12.): sichtbar, nicht nur unter «Details».
			$h .= '<p class="ak-erwerb-kunde"><strong>' . esc_html( self::FUER_KUNDENWAFFE ) . ':</strong> ' . esc_html( self::KUNDENWAFFE_AB ) . '</p>';
		}
		if ( $r['sperre'] ) {
			$h .= '<p class="ak-erwerb-sperre">' . esc_html( implode( ' ', $r['sperre'] ) ) . '</p>';
		}
		if ( $r['abklaerung'] && self::ABKLAERUNG_KUNDE !== $kurz ) {
			// 1.0.28 (Julia 31.12.): nur der Kundentext, der interne Grund geht in die Werkstatt-Notiz.
			$h .= '<p class="ak-erwerb-abkl">' . esc_html( self::ABKLAERUNG_KUNDE ) . '</p>';
		}
		$items = '';
		foreach ( $r['zeilen'] as $z ) {
			// 1.0.28 (Julia 30.12.): Kundenwaffe mit Ausnahmebewilligung durch den Umbau: Julias Satz statt des Dokuments.
			$z_text = ! empty( $z['hinweis'] ) ? $z['hinweis'] : ( '' !== $z['text'] ? $z['text'] : self::TEXT_AUSWEIS );
			$items .= '<li><strong>' . esc_html( $z['fuer'] ) . '</strong> ' . esc_html( $z['name'] ) . ': ' . esc_html( $z_text ) .
				( $z['grund'] ? '<br><small>' . esc_html( $z['grund'] ) . '</small>' : '' ) . '</li>';
		}
		if ( $kurz !== $r['satz'] || $items ) {
			$h .= '<details class="ak-erwerb-details"><summary>Details</summary>' .
				( $kurz !== $r['satz'] ? '<p class="ak-erwerb-satz">' . esc_html( $r['satz'] ) . '</p>' : '' ) .
				( $items ? '<ul>' . $items . '</ul>' : '' ) . '</details>';
		}
		return $h;
	}

	// ------------------------------------------------------------------------------------------
	// 1.0.25: Kauf-Hinweis direkt beim Paket-Knopf (Viktor 21.12., Texte zur Prüfung bei Julia:
	// /mnt/project-files/konfigurator/texte-1.0.25-fuer-julia.md, Stellen T1–T3)
	// ------------------------------------------------------------------------------------------

	/** Seite mit dem Ablauf des Waffenkaufs (live Seite 19031). */
	const KAUF_INFO_PFAD = '/waffenerwerb/';

	/**
	 * T1/T1b, zweiter Satz (Julia 21.12., Abschnitt A): gilt für Waffe, Schalldämpfer, Laser, Magazine usw. gleich.
	 * Vorher «Die Waffe liefern wir nach Prüfung deiner Dokumente.» (falsch, wenn nur Zubehör bewilligungspflichtig ist).
	 */
	const KAUF_LIEFERUNG = 'Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente.';

	/**
	 * Liste der nötigen Dokumente für den Kauf, z. B. «WES (Waffenerwerbsschein) + gültige Ausweiskopie (Pass/ID)».
	 * Gleiche Aussage wie der volle Satz (sentence(), nie weniger, UWG Art. 3 Abs. 1 Bst. b), nur als Liste.
	 * '' = kein Kauf-Hinweis (gesperrt, nur Abklärung oder nichts nötig: dann gilt der bisherige Satz).
	 */
	public static function kauf_liste( $r ) {
		if ( ! empty( $r['sperre'] ) ) {
			return '';
		}
		if ( self::vertrag_fall( $r ) ) {
			return 'schriftlicher Vertrag + Strafregisterauszug (höchstens 3 Monate alt) + Ausweiskopie, ab 18 Jahren'; // T1b
		}
		$satz   = isset( $r['satz'] ) ? (string) $r['satz'] : self::sentence( $r );
		$prefix = 'Für diese Zusammenstellung brauchst du mindestens: ';
		if ( 0 !== strpos( $satz, $prefix ) ) {
			return '';
		}
		return rtrim( substr( $satz, strlen( $prefix ) ), '.' );
	}

	/** T1: Satz beim Knopf (Seite): «Für den Kauf brauchst du: … Bewilligungspflichtige Artikel liefern wir erst nach Prüfung deiner Dokumente.» */
	public static function kauf_satz( $r ) {
		$liste = self::kauf_liste( $r );
		return '' === $liste ? '' : 'Für den Kauf brauchst du: ' . $liste . '. ' . self::KAUF_LIEFERUNG;
	}

	/** HTML des Kauf-Hinweises (T1) mit Link «So läuft der Kauf ab» auf den Ablauf (T2), '' = keiner. */
	public static function kauf_html( $r ) {
		$liste = self::kauf_liste( $r );
		if ( '' === $liste ) {
			return '';
		}
		$url = function_exists( 'home_url' ) ? home_url( self::KAUF_INFO_PFAD ) : self::KAUF_INFO_PFAD;
		return '<p class="ak-kauf">Für den Kauf brauchst du: <strong>' . esc_html( $liste ) . '</strong>. ' . self::KAUF_LIEFERUNG . ' ' .
			'<a class="ak-kauf-link" href="' . esc_url( $url ) . '">So läuft der Kauf ab</a></p>';
	}
}
