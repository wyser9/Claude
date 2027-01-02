<?php
/**
 * Ab 1.0.27 (Pascal 28.12., Julia 28.12.): «Zurücklegen, im Laden bezahlen» (Variante A aus
 * /mnt/project-files/konfigurator/vorschlag-1.0.28-reservieren.md, Abschnitt «Julias Prüfung (28.12.) – gilt»).
 *
 * Dritter, dezenter Knopf neben «Paket als Anfrage senden» (baut auf AK_Anfrage auf). Der Kunde gibt Name, E-Mail,
 * Telefon (Pflicht, der Laden muss anrufen können), einen Wunschtag für die Abholung (Pflicht) und eine freiwillige
 * Nachricht an. Daraus wird eine Mail an info@, Kevin bestätigt von Hand und legt das Paket im Laden zurück.
 *
 * - Julia 28.12.: Wort «zurücklegen», NIE «Reservation» (die AGB kennen eine Reservation mit 50 % Anzahlung).
 *   Der Kauf kommt erst bei Bezahlung im Laden zustande (R5 und Kevins Bestätigung).
 * - Julia 28.12.: keine Umtriebskosten, darum nur, wenn ALLE Positionen (Waffe und Teile, nicht die Gratis-Montage)
 *   an Lager sind (stock_status «instock»; «onbackorder» zählt nicht). Im Browser ein-/ausgeblendet
 *   (assets/konfigurator.js, Feld «lager» aus AK_Data::item_payload), hier nochmals geprüft.
 * - Wunschtag (Viktor 28.12.): Auswahlliste der Ladentage im Fenster [heute + 2, heute + 30] Kalendertage, Europe/Zurich.
 *   Ladentage = Wochentage aus der Einstellung ak_zur_wochentage (Standard Donnerstag, Laden Do 16–19 Uhr) plus einzelne Daten
 *   aus ak_zur_daten (leer = Öffnungs-Samstage aus Snippet 109, armatum_samstage_liste()). Beides unter
 *   WooCommerce → Konfigurator änderbar, ohne neue Version. Feiertage nicht berücksichtigt (Kevins Bestätigung).
 * - Die Mail geht NUR an info@armatum.ch (fest), Reply-To = Kunde, der Kunde bekommt KEINE Mail.
 * - Spamschutz wie die Anfrage: Honeypot (website), frische Nonce, 1 Mal pro Minute je IP (eigene Sperre,
 *   IP nur gesalzen gehasht, wp_hash(), 60 s). Gespeichert wird sonst nichts.
 *
 * @package Armatum_Konfigurator
 */

defined( 'ABSPATH' ) || exit;

class AK_Zuruecklegen {

	/** Einziger Empfänger, gleich wie die Anfrage (AK_Anfrage::send() schickt nur an AK_Anfrage::TO). */
	const TO = AK_Anfrage::TO;

	const NONCE  = 'ak_zuruecklegen';
	const SPERRE = 60; // Sekunden: 1 Mal pro Minute je IP.
	const TZ     = 'Europe/Zurich';

	/** Wunschtag: frühestens so viele Kalendertage nach heute. */
	const MIN_TAGE = 2;

	/** Viktor 28.12.: Standard der Einstellung ak_zur_wochentage (ISO, 4 = Donnerstag, ab 2027 16–19 Uhr). Samstage nur einzeln. */
	const WOCHENTAGE_STANDARD = array( 4 );
	/** Julia 28.12.: Satz, wenn der Tag kein Ladentag ist. */
	const KEIN_LADENTAG = 'Bitte wähle einen Donnerstag oder einen unserer offenen Samstage. Die aktuellen Öffnungszeiten findest du auf armatum.ch.';
	/** Viktor 28.12.: Text der Auswahlliste, wenn im Fenster kein Ladentag liegt (Senden gesperrt). */
	const KEIN_TAG = 'Zurzeit kein Abholtag wählbar, bitte schick uns eine Anfrage.';
	/**
	 * 1.0.28 (Runde 01.01., P5, Pascal): Schliesstage (Einstellung ak_zur_geschlossen, Liste von Daten) fallen als Abholtag
	 * weg, auch wenn der Wochentag oder ein einzelnes Datum sie sonst erlauben würde. Vorbelegt, solange nie gespeichert.
	 */
	const GESCHLOSSEN_STANDARD = array( '2027-05-27' );
	/** Meldung, wenn der gewählte Tag ein Schliesstag ist (Browser wie Server). */
	const GESCHLOSSEN_TEXT = 'An diesem Tag ist unser Laden geschlossen. Bitte wähle einen anderen Abholtag.';
	/** Wunschtag: höchstens so viele Kalendertage ab heute. */
	const MAX_TAGE = 30;
	/** Haltefrist ab Kevins Bestätigung (Pascal/Julia 28.12., R5). */
	const HALTEN = 10;

	/** R4 (Julia 28.12.): Bestätigung auf der Seite (keine Mail an den Kunden). */
	const DANKE = 'Danke. Wir prüfen die Verfügbarkeit und bestätigen dir innert 1 Arbeitstag, dass wir das Paket zurückgelegt haben.';

	/** R2 Einleitung (Julia 28.12.). */
	const INTRO = 'Du möchtest das Paket ansehen und erst bei der Abholung bezahlen? Wir legen es dir zurück. Für die Waffe bringst du die nötigen Erwerbsdokumente im Original und einen Ausweis mit.';

	/** 1.0.28 (Julia 30.12.): Einleitung bei «Ich habe die Waffe schon». */
	const INTRO_KUNDE = 'Du möchtest die Teile ansehen und erst bei der Abholung bezahlen? Wir legen sie dir zurück. Deine Waffe kannst du zur Montage mitbringen.';

	/** 1.0.28 (Julia 30.12.): Zusatz zu INTRO_KUNDE, nur wenn mindestens ein Teil bewilligungspflichtig ist (mit Leerzeichen davor). */
	const INTRO_KUNDE_PFLICHT = ' Für bewilligungspflichtige Teile bringst du die nötigen Erwerbsdokumente im Original mit.';

	/** 1.0.28: Einleitung je nach Schalter und Teilen (gleich wie zurIntro() im JavaScript). */
	public static function intro( $kunde = false, $pflicht = false ) {
		return $kunde ? self::INTRO_KUNDE . ( $pflicht ? self::INTRO_KUNDE_PFLICHT : '' ) : self::INTRO;
	}

	/** Satz für Kevins Bestätigung (Julia 28.12.). */
	const KAUF_SATZ = 'Der Kauf kommt erst bei Bezahlung im Laden zustande.';

	const WOCHENTAGE = array( 1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag' );

	public static function init() {
		add_action( 'wc_ajax_ak_zuruecklegen', array( __CLASS__, 'ajax' ) );
		add_action( 'wc_ajax_ak_zuruecklegen_nonce', array( __CLASS__, 'ajax_nonce' ) );
	}

	/* ---------- Formular (R1–R5, Julia 28.12.) ---------- */

	/**
	 * Ausgeblendet (hidden), das JavaScript zeigt es nur, wenn alle Positionen an Lager sind und das Paket in den
	 * Warenkorb dürfte. Ohne JavaScript bleibt es weg. Die Tage der Auswahlliste setzt das JavaScript (Seite im Cache).
	 */
	public static function form_html() {
		$ds = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		ob_start();
		?>
		<details class="ak-zur" hidden>
			<?php // R1 Knopf, R2 Einleitung, R3 Felder, R5 Hinweis unter dem Knopf + Datenschutz-Satz wie die Anfrage (Julia 28.12.). ?>
			<summary class="ak-zur-open">Zurücklegen, im Laden bezahlen</summary>
			<div class="ak-zur-form">
				<?php // 1.0.28 (Julia 30.12.): Einleitung bei Kundenwaffe, das JavaScript schaltet um (zurIntro). ?>
				<p class="ak-zur-intro" data-kunde="<?php echo esc_attr( self::INTRO_KUNDE ); ?>" data-pflicht="<?php echo esc_attr( self::INTRO_KUNDE_PFLICHT ); ?>" data-paket="<?php echo esc_attr( self::INTRO ); ?>"><?php echo esc_html( self::INTRO ); ?></p>
				<label for="ak-zur-name">Name</label>
				<input type="text" id="ak-zur-name" class="ak-zur-name" autocomplete="name" maxlength="100" required>
				<label for="ak-zur-email">E-Mail</label>
				<input type="email" id="ak-zur-email" class="ak-zur-email" autocomplete="email" inputmode="email" maxlength="200" required>
				<label for="ak-zur-tel">Telefon</label>
				<input type="tel" id="ak-zur-tel" class="ak-zur-tel" autocomplete="tel" inputmode="tel" maxlength="30" required>
				<label for="ak-zur-tag">Wunschtag für die Abholung</label>
				<?php // Viktor 28.12.: Auswahlliste statt Datumsfeld, das JavaScript füllt sie beim Öffnen (Seite im Cache). ?>
				<select id="ak-zur-tag" class="ak-zur-tag" required><option value="">Bitte Tag wählen</option></select>
				<label for="ak-zur-text">Nachricht (freiwillig)</label>
				<textarea id="ak-zur-text" class="ak-zur-text" rows="3" maxlength="<?php echo (int) AK_Anfrage::MAX_MSG; ?>"></textarea>
				<input type="text" class="ak-zur-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
				<button type="button" class="button ak-zur-send">Zurücklegen lassen</button>
				<p class="ak-zur-hinweis">Das Zurücklegen ist kostenlos und unverbindlich. Wir halten das Paket <?php echo (int) self::HALTEN; ?> Tage ab unserer Bestätigung bereit. Der Kauf kommt erst bei Bezahlung im Laden zustande.</p>
				<p class="ak-anf-ds">Mit dem Senden verwenden wir deine Angaben und die Zusammenstellung nur, um deine Anfrage zu beantworten. Mehr in der <?php echo $ds ? '<a href="' . esc_url( $ds ) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung'; // phpcs:ignore WordPress.Security.EscapeOutput ?>.</p>
				<p class="ak-zur-msg" role="status"></p>
			</div>
		</details>
		<?php
		return ob_get_clean();
	}

	/* ---------- Reine Hilfsfunktionen (ohne WordPress testbar) ---------- */

	/** Heute in Europe/Zurich (Y-m-d). $now = Unix-Zeit (Test). */
	public static function today( $now = null ) {
		$d = new DateTimeImmutable( '@' . (int) ( null === $now ? time() : $now ) );
		return $d->setTimezone( new DateTimeZone( self::TZ ) )->format( 'Y-m-d' );
	}

	/**
	 * Viktor 28.12.: Einstellung «Wochentage» lesen. Nur ISO-Wochentage 1–7, alles andere fällt weg, sortiert, eindeutig.
	 * $raw: Liste (Häkchen) oder Text («4», «4, 6»).
	 */
	public static function parse_wochentage( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw ) as $v ) {
			$v = trim( (string) $v );
			if ( preg_match( '/^[1-7]$/', $v ) ) {
				$out[] = (int) $v;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/** Viktor 28.12.: Einstellung «einzelne Daten» lesen. Nur echte Daten Y-m-d (eine pro Zeile oder kommagetrennt), sortiert, eindeutig. */
	public static function parse_daten( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw ) as $v ) {
			$v = trim( (string) $v );
			$d = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $v ) : false;
			if ( $d && $d->format( 'Y-m-d' ) === $v ) {
				$out[] = $v;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/** Wählbare Wochentage aus der Einstellung (nie gespeichert: Standard Donnerstag). */
	public static function wochentage() {
		$v = get_option( 'ak_zur_wochentage', false );
		return false === $v ? self::WOCHENTAGE_STANDARD : self::parse_wochentage( $v );
	}

	/** Einzelne Daten aus der Einstellung; leer = Öffnungs-Samstage aus Snippet 109 (armatum_samstage_liste), sonst keine. */
	public static function daten() {
		$v = self::parse_daten( get_option( 'ak_zur_daten', array() ) );
		if ( ! $v && function_exists( 'armatum_samstage_liste' ) ) {
			$v = self::parse_daten( (array) armatum_samstage_liste() );
		}
		return $v;
	}

	/** 1.0.28 (P5): Schliesstage aus der Einstellung (nie gespeichert: Vorbelegung). */
	public static function geschlossen() {
		$v = get_option( 'ak_zur_geschlossen', false );
		return false === $v ? self::GESCHLOSSEN_STANDARD : self::parse_daten( $v );
	}

	/** Ladentag? Wochentag in $wt oder Datum in $daten, und kein Schliesstag ($zu, 1.0.28). */
	public static function ladentag( DateTimeImmutable $d, $wt, $daten, $zu = array() ) {
		if ( in_array( $d->format( 'Y-m-d' ), (array) $zu, true ) ) {
			return false;
		}
		return in_array( (int) $d->format( 'N' ), $wt, true ) || in_array( $d->format( 'Y-m-d' ), $daten, true );
	}

	/** Fenster: [heute + MIN_TAGE, heute + MAX_TAGE] als Y-m-d. */
	public static function fenster( $today ) {
		$d = new DateTimeImmutable( $today, new DateTimeZone( self::TZ ) );
		return array( $d->modify( '+' . self::MIN_TAGE . ' days' )->format( 'Y-m-d' ), $d->modify( '+' . self::MAX_TAGE . ' days' )->format( 'Y-m-d' ) );
	}

	/** Alle wählbaren Tage im Fenster (Y-m-d, aufsteigend), gleich wie zurTage() im JavaScript. */
	public static function tage( $today, $wt, $daten, $zu = array() ) {
		list( $min, $max ) = self::fenster( $today );
		$d   = new DateTimeImmutable( $min, new DateTimeZone( self::TZ ) );
		$out = array();
		while ( $d->format( 'Y-m-d' ) <= $max ) {
			if ( self::ladentag( $d, $wt, $daten, $zu ) ) {
				$out[] = $d->format( 'Y-m-d' );
			}
			$d = $d->modify( '+1 day' );
		}
		return $out;
	}

	/** Daten für das JavaScript (cfg.zurTage): Wochentage und die einzelnen Daten ab heute (vergangene fallen weg). */
	public static function cfg( $today = null ) {
		$today = null === $today ? self::today() : $today;
		return array(
			'wt'    => self::wochentage(),
			'daten' => array_values( array_filter( self::daten(), function ( $x ) use ( $today ) { return $x >= $today; } ) ),
			'zu'    => array_values( array_filter( self::geschlossen(), function ( $x ) use ( $today ) { return $x >= $today; } ) ), // 1.0.28 (P5)
		);
	}

	/** «Dienstag, 30.12.2026» aus Y-m-d. */
	public static function datum( $ymd ) {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $ymd, new DateTimeZone( self::TZ ) );
		return $d ? self::WOCHENTAGE[ (int) $d->format( 'N' ) ] . ', ' . $d->format( 'd.m.Y' ) : '';
	}

	/**
	 * Wunschtag prüfen: '' = gültig, sonst Meldung für den Kunden (gleich im Browser, konfigurator.js zuruecklegen()).
	 * $wt/$daten: wählbare Wochentage und Daten (null = aus den Einstellungen).
	 */
	public static function tag_fehler( $ymd, $today, $wt = null, $daten = null, $zu = null ) {
		$wt    = null === $wt ? self::wochentage() : $wt;
		$daten = null === $daten ? self::daten() : $daten;
		$zu    = null === $zu ? self::geschlossen() : $zu; // 1.0.28 (P5)
		$ymd   = (string) $ymd;
		$d     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, new DateTimeZone( self::TZ ) ) : false;
		if ( ! $d || $d->format( 'Y-m-d' ) !== $ymd ) {
			return 'Bitte wähle einen Wunschtag für die Abholung.';
		}
		if ( in_array( $ymd, (array) $zu, true ) ) {
			return self::GESCHLOSSEN_TEXT;
		}
		if ( ! self::ladentag( $d, $wt, $daten ) ) {
			return self::KEIN_LADENTAG;
		}
		list( $min, $max ) = self::fenster( $today );
		if ( $ymd >= $min && $ymd <= $max ) {
			return '';
		}
		$tage = self::tage( $today, $wt, $daten, $zu );
		if ( ! $tage ) {
			return self::KEIN_TAG;
		}
		if ( $ymd < $min ) {
			return 'Bitte wähle einen Tag ab ' . self::datum( $tage[0] ) . '. So haben wir Zeit, das Paket bereitzustellen.';
		}
		return 'Bitte wähle einen Tag bis spätestens ' . self::datum( end( $tage ) ) . '.';
	}

	/** Positionen, die nicht an Lager sind (nur «instock» zählt). $lines mit 'lager'. Rückgabe: Namen. */
	public static function nicht_an_lager( $lines ) {
		$out = array();
		foreach ( $lines as $l ) {
			if ( 'instock' !== (string) ( $l['lager'] ?? '' ) ) {
				$out[] = (string) $l['name'];
			}
		}
		return $out;
	}

	/** Lagerstand für die Mail: «An Lager (3 Stk.)», ohne Bestandsführung «An Lager». */
	public static function lager_text( $l ) {
		$t = 'instock' === ( $l['lager'] ?? '' ) ? 'An Lager' : ( 'onbackorder' === ( $l['lager'] ?? '' ) ? 'Auf Bestellung' : 'Nicht lieferbar' );
		return null !== ( $l['menge'] ?? null ) ? $t . ' (' . (int) $l['menge'] . ' Stk.)' : $t;
	}

	/**
	 * Betreff der Mail an info@: «Zurücklegen: <Waffe> – <Name> – Abholung <Datum>», einzeilig.
	 * Ab 1.0.28: $kundenwaffe (Name) = «Ich habe die Waffe schon»: «Zurücklegen: Teile für Kundenwaffe <Waffe> – …».
	 */
	public static function subject( $lines, $name, $ymd, $kundenwaffe = '' ) {
		$d    = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $ymd );
		$what = '' !== (string) $kundenwaffe ? 'Teile für ' . AK_Eigene_Waffe::META_KEY . ' ' . $kundenwaffe : $lines[0]['name'];
		return AK_Anfrage::line( 'Zurücklegen: ' . $what . ' – ' . $name . ' – Abholung ' . ( $d ? self::WOCHENTAGE[ (int) $d->format( 'N' ) ] . ' ' . $d->format( 'd.m.Y' ) : '' ), 200 );
	}

	/**
	 * Ab 1.0.28 (Ivo H5, Julia 02.01.2027): Dokumente je Stufe für die Bestätigung, gleiche Zuordnung und Wortlaute wie
	 * AK_Erwerb (TERM_STUFE, TEXT_*). Vertrag und Strafregister immer zusammen (wie SATZ_VERTRAG).
	 */
	const BRING = array(
		AK_Erwerb::KANTON  => AK_Erwerb::TEXT_KANTON,
		AK_Erwerb::AB      => 'kantonale Ausnahmebewilligung für Sportschützen oder Sammler', // Julia 02.01.2027 (nur dieser Satz)
		AK_Erwerb::WES     => AK_Erwerb::TEXT_WES,
		AK_Erwerb::STRAF   => 'unterschriebenen Vertrag, Strafregisterauszug (höchstens 3 Monate alt)',
		AK_Erwerb::VERTRAG => 'unterschriebenen Vertrag, Strafregisterauszug (höchstens 3 Monate alt)',
	);
	const BRING_AUSWEIS = 'deinen gültigen Ausweis (Pass/ID)';

	/**
	 * Ab 1.0.28 (Ivo H5, Julia 02.01.2027): Dokumentensatz der Bestätigung aus der Erwerbsbedingung (Ergebnis von
	 * AK_Erwerb::evaluate/for_selection), immer «Für <wen> bringst du bitte mit: <Dokumente> im Original und deinen
	 * gültigen Ausweis (Pass/ID).». Unbekannt, in Abklärung oder gesperrt: AK_Erwerb::ABKLAERUNG_KUNDE.
	 * Keine Dokumente nötig: '' (kein Satz).
	 *
	 * @param array|mixed $r    Ergebnis der Erwerbsprüfung.
	 * @param string      $fuer «die Waffe» bzw. «die Teile».
	 */
	public static function dokumente_satz( $r, $fuer = 'die Waffe' ) {
		if ( ! is_array( $r ) || ! isset( $r['stufe'] ) || ! empty( $r['abklaerung'] ) || ! empty( $r['sperre'] ) ) {
			return AK_Erwerb::ABKLAERUNG_KUNDE;
		}
		$s = (int) $r['stufe'];
		if ( $s <= AK_Erwerb::KEINE ) {
			return '';
		}
		$t = 'Für ' . $fuer . ' bringst du bitte mit: ';
		if ( isset( self::BRING[ $s ] ) ) {
			return $t . self::BRING[ $s ] . ' im Original und ' . self::BRING_AUSWEIS . '.';
		}
		return $t . self::BRING_AUSWEIS . '.'; // nur Ausweis
	}

	/**
	 * Vorformulierte Bestätigung für Kevin (Text, wird in der Mail escaped). $docs = Ergebnis der Erwerbsprüfung der
	 * Waffe allein (ab 1.0.28, Satz über dokumente_satz()).
	 * Ab 1.0.28: $kundenwaffe (Name) = nur Teile, die Waffe bringt der Kunde; $docs = Erwerbsprüfung mit Kundenwaffe.
	 */
	public static function bestaetigung( $lines, $name, $ymd, $docs, $kundenwaffe = '' ) {
		$t = 'Hallo ' . $name . "\n\n";
		if ( '' !== (string) $kundenwaffe ) {
			$t .= 'Danke für deine Nachricht. Wir haben die Teile für deine ' . $kundenwaffe . ' für dich zurückgelegt. Du kannst sie wie gewünscht am ' . self::datum( $ymd ) . ' im Laden abholen. Wir halten sie ' . self::HALTEN . " Tage ab heute für dich bereit.\n\n";
			$t .= self::KAUF_SATZ . ' Bezahlen kannst du bei der Abholung im Laden.' . "\n\n";
			$t .= 'Bring deine Waffe mit, dann montieren wir die Teile gratis.';
			$satz = self::dokumente_satz( $docs, 'die Teile' );
			if ( '' !== $satz ) {
				$t .= ' ' . $satz;
			}
			return $t . "\n\nFreundliche Grüsse\nArmatum";
		}
		$t .= 'Danke für deine Nachricht. Wir haben dein Paket mit ' . $lines[0]['name'] . ' für dich zurückgelegt. Du kannst es wie gewünscht am ' . self::datum( $ymd ) . ' im Laden abholen. Wir halten es ' . self::HALTEN . " Tage ab heute für dich bereit.\n\n";
		$t .= self::KAUF_SATZ . ' Bezahlen kannst du bei der Abholung im Laden.' . "\n\n";
		$satz = self::dokumente_satz( $docs, 'die Waffe' );
		$t   .= $satz;
		$t   .= ( '' !== $satz ? "\n\n" : '' ) . "Freundliche Grüsse\nArmatum";
		return $t;
	}

	/**
	 * Inhalt der Mail an info@: Hinweis, Kontakt, Wunschtag, Nachricht, Paket mit Art.-Nr., Preis und Lagerstand,
	 * Total, Erwerb, Link, Vorlage für Kevins Bestätigung. $price = Formatierer (wc_price oder Test).
	 * Ab 1.0.28: $kundenwaffe (Name) = «Ich habe die Waffe schon»: alle Positionen sind Teile, dazu die Zeile «Kundenwaffe».
	 */
	public static function body( $lines, $url, $c, $erwerb, $docs, $price, $kundenwaffe = '' ) {
		$own   = '' !== (string) $kundenwaffe;
		$total = 0.0;
		$rows  = '';
		$td    = 'padding:6px 0 6px 12px;border-bottom:1px solid #dcdcd6;white-space:nowrap';
		if ( $own ) {
			$rows .= '<tr><td style="padding:6px 8px 6px 0;border-bottom:1px solid #dcdcd6;color:#777">' . esc_html( AK_Eigene_Waffe::META_KEY ) . '</td>' .
				'<td style="padding:6px 0;border-bottom:1px solid #dcdcd6" colspan="4">' . esc_html( AK_Eigene_Waffe::wert( $kundenwaffe ) ) . '</td></tr>';
		}
		foreach ( $lines as $i => $l ) {
			$total += (float) $l['price'];
			$rows  .= '<tr><td style="padding:6px 8px 6px 0;border-bottom:1px solid #dcdcd6;color:#777">' . ( 0 === $i && ! $own ? 'Waffe' : 'Teil' ) . '</td>' .
				'<td style="padding:6px 0;border-bottom:1px solid #dcdcd6">' . esc_html( $l['name'] ) . '</td>' .
				'<td style="' . $td . '">' . esc_html( '' !== (string) $l['sku'] ? $l['sku'] : '–' ) . '</td>' .
				'<td style="' . $td . '">' . esc_html( self::lager_text( $l ) ) . '</td>' .
				'<td style="' . $td . ';text-align:right">' . $price( $l['price'] ) . '</td></tr>';
		}
		$rows .= '<tr><td></td><td style="padding:8px 0"><strong>Total</strong> (Montage im Paket gratis, bei Abholung im Laden zu bezahlen)</td><td></td><td></td><td style="padding:8px 0 8px 12px;text-align:right;white-space:nowrap"><strong>' . $price( $total ) . '</strong></td></tr>';

		$h  = $own ? '<p><strong>Teile zurücklegen (Kundenwaffe), Bezahlung im Laden.</strong> Die Waffe kauft der Kunde nicht, er bringt sie zur Montage (gratis).</p>' : '';
		$h .= '<p><strong>Paket zurücklegen, Bezahlung im Laden.</strong> Der Kunde hat keine Bestätigungsmail erhalten. Bitte innert 1 Arbeitstag Verfügbarkeit prüfen, das Paket zurücklegen und dem Kunden bestätigen (Antworten geht direkt an den Kunden). Es gibt keine Bestellung im Shop und keine Lagerbuchung.</p>';
		$h .= '<table style="border-collapse:collapse;margin:8px 0 16px">';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">Name</td><td>' . esc_html( $c['name'] ) . '</td></tr>';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">E-Mail</td><td><a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a></td></tr>';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">Telefon</td><td>' . esc_html( $c['phone'] ) . '</td></tr>';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">Wunschtag Abholung</td><td><strong>' . esc_html( self::datum( $c['tag'] ) ) . '</strong></td></tr>';
		$h .= '</table>';
		if ( '' !== $c['message'] ) {
			$h .= '<p style="margin:0 0 4px;color:#777">Nachricht</p><p style="margin:0 0 16px">' . nl2br( esc_html( $c['message'] ) ) . '</p>';
		}
		$h .= '<table style="width:100%;border-collapse:collapse;margin:0 0 12px"><tr><th style="text-align:left;padding:4px 8px 4px 0"></th><th style="text-align:left">Artikel</th><th style="text-align:left;padding-left:12px">Art.-Nr.</th><th style="text-align:left;padding-left:12px">Lager</th><th style="text-align:right;padding-left:12px">Preis</th></tr>' . $rows . '</table>';
		if ( '' !== $erwerb ) {
			$h .= '<p><span style="color:#777">Erwerb laut Konfigurator:</span> ' . esc_html( $erwerb ) . '</p>';
		}
		$h .= '<p><a href="' . esc_url( $url ) . '">Zusammenstellung im Konfigurator öffnen</a><br><small style="color:#777">' . esc_html( $url ) . '</small></p>';
		$h .= '<p style="margin:16px 0 4px;color:#777">Vorschlag für die Bestätigung an den Kunden (bitte prüfen und anpassen):</p>';
		$h .= '<div style="padding:8px 12px;border-left:3px solid #b9bfae">' . nl2br( esc_html( self::bestaetigung( $lines, $c['name'], $c['tag'], $docs, $kundenwaffe ) ) ) . '</div>';
		return $h;
	}

	/** Name des Transients für die Sperre: IP nur gesalzen gehasht (eigene Sperre, unabhängig von der Anfrage). */
	public static function sperre_key( $ip ) {
		return 'ak_zur_ip_' . wp_hash( 'ak_zuruecklegen|' . (string) $ip );
	}

	/* ---------- WordPress ---------- */

	/** Artikel wie AK_Mail::lines, dazu Lagerstatus und Bestand (nur bei Bestandsführung). */
	public static function lines( $ids ) {
		$out = array();
		foreach ( AK_Mail::lines( $ids ) as $l ) {
			$p          = wc_get_product( $l['id'] );
			$l['lager'] = $p ? (string) $p->get_stock_status() : '';
			$l['menge'] = $p && $p->managing_stock() ? (int) $p->get_stock_quantity() : null;
			$out[]      = $l;
		}
		return $out;
	}

	/** Frische Nonce (GET). Nie aus dem Cache. */
	public static function ajax_nonce() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
	}

	public static function ajax() {
		nocache_headers();
		if ( ! AK_Data::visible_for_current_user() ) {
			wp_send_json_error( array( 'message' => 'Der Konfigurator ist noch nicht freigeschaltet.' ), 403 );
		}
		AK_Herkunft::pruefen( 'ak_zuruecklegen' ); // 1.0.28 (Ivo 31.12.): nur von Seiten des Shops (Origin/Referer), kein Nonce aus dem Seiten-Cache
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- Prüfung gleich unten.
		if ( ! wp_verify_nonce( (string) ( $p['nonce'] ?? '' ), self::NONCE ) ) {
			wp_send_json_error( array( 'message' => 'Die Seite war zu lange offen. Bitte nochmals auf «Zurücklegen lassen» tippen.', 'nonce' => true ), 403 );
		}
		if ( ! empty( $p['website'] ) ) { // Honeypot: wie Erfolg antworten, nichts senden.
			wp_send_json_success( array( 'message' => self::DANKE ) );
		}
		$name  = AK_Anfrage::line( $p['name'] ?? '', 100 );
		$raw   = trim( (string) ( $p['email'] ?? '' ) );
		$email = sanitize_email( $raw );
		$phone = AK_Anfrage::phone( $p['phone'] ?? '' );
		$msg   = AK_Anfrage::message( $p['message'] ?? '' );
		$tag   = trim( (string) ( $p['tag'] ?? '' ) );
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => 'Bitte gib deinen Namen an.' ), 400 );
		}
		if ( ! $email || $email !== $raw || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => 'Bitte eine gültige E-Mail-Adresse eingeben.' ), 400 );
		}
		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => 'Bitte gib deine Telefonnummer an (nur Ziffern), damit wir dich erreichen können.' ), 400 );
		}
		$fehler = self::tag_fehler( $tag, self::today() );
		if ( '' !== $fehler ) {
			wp_send_json_error( array( 'message' => $fehler ), 400 );
		}
		$weapon = absint( $p['weapon'] ?? 0 );
		$own    = AK_Eigene_Waffe::aktiv( $p ); // 1.0.28: «Ich habe die Waffe schon»: nur Teile prüfen und senden.
		$url    = AK_Mail::clean_url( (string) ( $p['url'] ?? '' ), home_url( '/' ) );
		if ( $own ) {
			$lines = self::lines( array_values( array_diff( AK_Mail::ids( (string) ( $p['ids'] ?? '' ) ), array( $weapon ) ) ) );
			$ok    = count( $lines ) >= 1 && 'waffe' === AK_Data::role( $weapon ) && $url;
		} else {
			$lines = self::lines( AK_Mail::ids( $weapon . ',' . (string) ( $p['ids'] ?? '' ) ) );
			$ok    = count( $lines ) >= 2 && (int) $lines[0]['id'] === $weapon && 'waffe' === AK_Data::role( $weapon ) && AK_Data::sellable( $weapon ) && $url;
		}
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => 'Die Zusammenstellung konnte nicht gelesen werden.' ), 400 );
		}
		// Julia 28.12.: nur, wenn alles an Lager ist (keine Umtriebskosten für Bestellware).
		$fehlt = self::nicht_an_lager( $lines );
		if ( $fehlt ) {
			wp_send_json_error( array( 'message' => 'Zurücklegen geht nur, wenn alles an Lager ist. Nicht an Lager: ' . implode( ', ', $fehlt ) . '. Du kannst das Paket in den Warenkorb legen oder als Anfrage senden.', 'lager' => true ), 409 );
		}
		$ids    = wp_list_pluck( $lines, 'id' );
		$erwerb = AK_Erwerb::for_selection( $weapon, $own ? $ids : array_slice( $ids, 1 ), $own );
		if ( ! empty( $erwerb['sperre'] ) ) {
			wp_send_json_error( array( 'message' => 'Diese Zusammenstellung können wir so nicht anbieten. Grund siehe Erwerbshinweis.' ), 400 );
		}
		// 1 Mal pro Minute je IP (gleiche IP-Erkennung wie die Anfrage, eigene Sperre).
		$ip  = AK_Mail::client_ip(
			isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : ''
		);
		$key = self::sperre_key( $ip );
		if ( get_transient( $key ) ) {
			wp_send_json_error( array( 'message' => 'Du hast gerade ein Paket zurücklegen lassen. Bitte warte eine Minute, bevor du das nächste schickst.' ), 429 );
		}
		set_transient( $key, 1, self::SPERRE );

		// Erwerbsdokumente der Waffe allein (für Kevins Bestätigung), sonst der Satz der ganzen Zusammenstellung.
		// 1.0.28: mit Kundenwaffe die Dokumente für die Teile (Kombinationsregeln mit der Kundenwaffe eingerechnet).
		$docs  = $own ? $erwerb : AK_Erwerb::for_selection( $weapon, array() ); // 1.0.28 (H5): Ergebnis, Satz in dokumente_satz()
		$kunde = $own ? AK_Data::plain_name( $weapon ) : '';
		$c     = array( 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $msg, 'tag' => $tag );
		$html = self::body(
			$lines,
			$url,
			$c,
			(string) $erwerb['satz'],
			$docs,
			function ( $n ) {
				return wp_kses_post( wc_price( $n ) );
			},
			$kunde
		);
		if ( ! AK_Anfrage::send( $email, $name, self::subject( $lines, $name, $tag, $kunde ), $html ) ) {
			delete_transient( $key );
			wp_send_json_error( array( 'message' => 'Das hat gerade nicht geklappt. Bitte versuch es nochmals oder schreib uns an ' . self::TO . '.' ), 500 );
		}
		wp_send_json_success( array( 'message' => self::DANKE ) );
	}
}
