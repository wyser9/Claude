<?php
/**
 * Ab 1.0.25: «Paket als Anfrage senden» (Viktor 21.12.).
 *
 * Zweiter, dezenter Knopf unter «Paket in den Warenkorb». Der Kunde schickt seine Zusammenstellung als Anfrage:
 * Name, E-Mail, Telefon (freiwillig), Nachricht (freiwillig). Kein Häkchen: unter dem Knopf ein Datenschutz-Hinweis
 * mit Link (Julia 21.12., T7: keine Einwilligung nötig, Art. 6 Abs. 2/3 DSG; Entscheid Karl nach Julias Empfehlung).
 *
 * - Die Mail geht NUR an info@armatum.ch (fest, kein Filter, keine Kopie). Der Kunde bekommt KEINE Mail,
 *   er sieht auf der Seite «Danke, wir melden uns innert 1 Arbeitstag.»
 * - Reply-To = Kunden-Adresse, Absender wie die Shop-Mails (FluentSMTP erzwingt shop@).
 * - Spamschutz: Honeypot (website), wp_nonce (frisch geholt, weil die Seite im Cache liegen kann),
 *   höchstens 1 Anfrage pro Minute je IP (IP nur gesalzen gehasht im Transient, wp_hash(), 60 s).
 * - Gespeichert wird nichts ausser der Sperre (gesalzener Hash der IP, 60 s). Kein FluentCRM.
 * Vorlage: class-ak-mail.php («Zusammenstellung per Mail», abgenommen von Julia und Carla), aber ohne Kundenmail.
 * Texte zur Prüfung bei Julia: /mnt/project-files/konfigurator/texte-1.0.25-fuer-julia.md (Stellen T4–T9).
 *
 * @package Armatum_Konfigurator
 */

defined( 'ABSPATH' ) || exit;

class AK_Anfrage {

	/** Einziger Empfänger. Bewusst fest im Code (kein Filter, keine Einstellung). */
	const TO = 'info@armatum.ch';

	const NONCE   = 'ak_anfrage';
	const SPERRE  = 60; // Sekunden: 1 Anfrage pro Minute je IP.
	const MAX_MSG = 2000;

	/** T5: Bestätigung auf der Seite (keine Mail an den Kunden). */
	const DANKE = 'Danke, wir melden uns innert 1 Arbeitstag.';

	/**
	 * 1.0.28 (Runde 01.01., P4, Pascal): Waffe mit Ausnahmebewilligung (Sportschütze/Sammler oder kantonal): «Paket als
	 * Anfrage senden» als gleichwertiger Knopf neben dem Warenkorb, darunter dieser Satz. **Text prüft Julia noch.**
	 */
	const AUSNAHME_KNOPF = 'Paket als Anfrage senden';
	const AUSNAHME_LEISTE = 'Als Anfrage senden'; // kürzer für die Leiste
	const AUSNAHME_SATZ  = 'Unverbindlich: Wir prüfen deine Anfrage und melden uns.';

	public static function init() {
		add_action( 'wc_ajax_ak_anfrage', array( __CLASS__, 'ajax' ) );
		add_action( 'wc_ajax_ak_anfrage_nonce', array( __CLASS__, 'ajax_nonce' ) );
	}

	/* ---------- Formular (T4, T6, T7) ---------- */

	public static function form_html() {
		$ds = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		ob_start();
		?>
		<details class="ak-anfrage">
			<?php // Texte für Julia: T4 Knopf und Einleitung, T6 Felder, T7 Datenschutz-Hinweis unter dem Knopf (ohne Häkchen, Julia 21.12.). ?>
			<summary class="ak-anfrage-open">Paket als Anfrage senden</summary>
			<div class="ak-anfrage-form">
				<p class="ak-anfrage-intro">Du hast Fragen zur Zusammenstellung oder möchtest lieber persönlich bestellen? Schick uns das Paket als Anfrage, wir melden uns bei dir.</p>
				<label for="ak-anf-name">Name</label>
				<input type="text" id="ak-anf-name" class="ak-anf-name" autocomplete="name" maxlength="100" required>
				<label for="ak-anf-email">E-Mail</label>
				<input type="email" id="ak-anf-email" class="ak-anf-email" autocomplete="email" inputmode="email" maxlength="200" required>
				<label for="ak-anf-tel">Telefon (freiwillig)</label>
				<input type="tel" id="ak-anf-tel" class="ak-anf-tel" autocomplete="tel" inputmode="tel" maxlength="30">
				<label for="ak-anf-text">Nachricht (freiwillig)</label>
				<textarea id="ak-anf-text" class="ak-anf-text" rows="3" maxlength="<?php echo (int) self::MAX_MSG; ?>"></textarea>
				<input type="text" class="ak-anf-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
				<button type="button" class="button ak-anf-send">Anfrage senden</button>
				<p class="ak-anf-ds">Mit dem Senden verwenden wir deine Angaben und die Zusammenstellung nur, um deine Anfrage zu beantworten. Mehr in der <?php echo $ds ? '<a href="' . esc_url( $ds ) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung'; // phpcs:ignore WordPress.Security.EscapeOutput ?>.</p>
				<p class="ak-anf-msg" role="status"></p>
			</div>
		</details>
		<?php
		return ob_get_clean();
	}

	/* ---------- Reine Hilfsfunktionen (ohne WordPress testbar) ---------- */

	/** Eine Zeile Text: ohne Tags und Zeilenumbrüche (keine Header-Injection), gekürzt. */
	public static function line( $v, $max ) {
		$v = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', strip_tags( (string) $v ) );
		$v = trim( preg_replace( '/\s+/u', ' ', $v ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/** Telefon: nur Ziffern, Leerzeichen und + ( ) - / . ; sonst ''. */
	public static function phone( $v ) {
		$v = trim( (string) $v );
		return preg_match( '#^[0-9 +()\-/.]{3,30}$#', $v ) ? $v : '';
	}

	/** Nachricht: ohne Tags, Steuerzeichen ausser Zeilenumbruch, höchstens MAX_MSG Zeichen. */
	public static function message( $v ) {
		$v = str_replace( "\r", '', strip_tags( (string) $v ) );
		$v = trim( preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $v ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, self::MAX_MSG ) : substr( $v, 0, self::MAX_MSG );
	}

	/** Name für Reply-To: Zeichen, die die Adressangabe sprengen könnten, entfernen. */
	public static function header_name( $name ) {
		return trim( str_replace( array( '"', '<', '>', ',', ';', ':', '\\', "\r", "\n" ), '', (string) $name ) );
	}

	/** Name des Transients für die Sperre: IP nur gesalzen gehasht (wp_hash(), HMAC mit den Salts der Website). */
	public static function sperre_key( $ip ) {
		return 'ak_anf_ip_' . wp_hash( 'ak_anfrage|' . (string) $ip );
	}

	/** Mail an info@: Betreff (T9). */
	public static function subject( $lines, $name ) {
		return self::line( 'Konfigurator-Anfrage: ' . $lines[0]['name'] . ' (' . $name . ')', 200 );
	}

	/**
	 * Inhalt der Mail an info@ (T9): Kontakt, Nachricht, Waffe und Teile mit Art.-Nr. und Preis, Total,
	 * Link zur Zusammenstellung, Erwerb. $price = Formatierer (wc_price oder Test).
	 */
	public static function body( $lines, $url, $c, $erwerb, $price ) {
		$total = 0.0;
		$rows  = '';
		foreach ( $lines as $i => $l ) {
			$total += (float) $l['price'];
			$rows  .= '<tr><td style="padding:6px 8px 6px 0;border-bottom:1px solid #dcdcd6;color:#777">' . ( 0 === $i ? 'Waffe' : 'Teil' ) . '</td>' .
				'<td style="padding:6px 0;border-bottom:1px solid #dcdcd6">' . esc_html( $l['name'] ) . '</td>' .
				'<td style="padding:6px 0 6px 12px;border-bottom:1px solid #dcdcd6;white-space:nowrap">' . esc_html( '' !== (string) $l['sku'] ? $l['sku'] : '–' ) . '</td>' .
				'<td style="padding:6px 0 6px 12px;border-bottom:1px solid #dcdcd6;text-align:right;white-space:nowrap">' . $price( $l['price'] ) . '</td></tr>';
		}
		$rows .= '<tr><td></td><td style="padding:8px 0"><strong>Total</strong> (Montage im Paket gratis)</td><td></td><td style="padding:8px 0 8px 12px;text-align:right;white-space:nowrap"><strong>' . $price( $total ) . '</strong></td></tr>';

		$h  = '<p><strong>Neue Anfrage aus dem Konfigurator.</strong> Der Kunde hat keine Bestätigungsmail erhalten. Bitte innert 1 Arbeitstag antworten (Antworten geht direkt an den Kunden).</p>';
		$h .= '<table style="border-collapse:collapse;margin:8px 0 16px">';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">Name</td><td>' . esc_html( $c['name'] ) . '</td></tr>';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">E-Mail</td><td><a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a></td></tr>';
		$h .= '<tr><td style="padding:2px 12px 2px 0;color:#777">Telefon</td><td>' . ( '' !== $c['phone'] ? esc_html( $c['phone'] ) : '–' ) . '</td></tr>';
		$h .= '</table>';
		if ( '' !== $c['message'] ) {
			$h .= '<p style="margin:0 0 4px;color:#777">Nachricht</p><p style="margin:0 0 16px;white-space:pre-wrap">' . nl2br( esc_html( $c['message'] ) ) . '</p>';
		}
		$h .= '<table style="width:100%;border-collapse:collapse;margin:0 0 12px"><tr><th style="text-align:left;padding:4px 8px 4px 0"></th><th style="text-align:left">Artikel</th><th style="text-align:left;padding-left:12px">Art.-Nr.</th><th style="text-align:right;padding-left:12px">Preis</th></tr>' . $rows . '</table>';
		if ( '' !== $erwerb ) {
			$h .= '<p><span style="color:#777">Erwerb laut Konfigurator:</span> ' . esc_html( $erwerb ) . '</p>';
		}
		$h .= '<p><a href="' . esc_url( $url ) . '">Zusammenstellung im Konfigurator öffnen</a><br><small style="color:#777">' . esc_html( $url ) . '</small></p>';
		return $h;
	}

	/* ---------- WordPress ---------- */

	/** Frische Nonce (GET). Nie aus dem Cache: sonst wäre sie nach spätestens 24 h ungültig. */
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
		AK_Herkunft::pruefen( 'ak_anfrage' ); // 1.0.28 (Ivo 31.12.): nur von Seiten des Shops (Origin/Referer), kein Nonce aus dem Seiten-Cache
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- Prüfung gleich unten.
		// T8: Fehlermeldungen (gleich im Browser, assets/konfigurator.js anfrage()).
		if ( ! wp_verify_nonce( (string) ( $p['nonce'] ?? '' ), self::NONCE ) ) {
			wp_send_json_error( array( 'message' => 'Die Seite war zu lange offen. Bitte nochmals auf «Anfrage senden» tippen.', 'nonce' => true ), 403 );
		}
		if ( ! empty( $p['website'] ) ) { // Honeypot: wie Erfolg antworten, nichts senden.
			wp_send_json_success( array( 'message' => self::DANKE ) );
		}
		$name  = self::line( $p['name'] ?? '', 100 );
		$raw   = trim( (string) ( $p['email'] ?? '' ) );
		$email = sanitize_email( $raw );
		$phone = self::phone( $p['phone'] ?? '' );
		$msg   = self::message( $p['message'] ?? '' );
		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => 'Bitte gib deinen Namen an.' ), 400 );
		}
		if ( ! $email || $email !== $raw || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => 'Bitte eine gültige E-Mail-Adresse eingeben.' ), 400 );
		}
		if ( '' !== trim( (string) ( $p['phone'] ?? '' ) ) && '' === $phone ) {
			wp_send_json_error( array( 'message' => 'Bitte die Telefonnummer nur mit Ziffern angeben (oder leer lassen).' ), 400 );
		}
		$weapon = absint( $p['weapon'] ?? 0 );
		$lines  = AK_Mail::lines( AK_Mail::ids( $weapon . ',' . (string) ( $p['ids'] ?? '' ) ) );
		$url    = AK_Mail::clean_url( (string) ( $p['url'] ?? '' ), home_url( '/' ) );
		if ( ! $lines || (int) $lines[0]['id'] !== $weapon || 'waffe' !== AK_Data::role( $weapon ) || ! $url ) {
			wp_send_json_error( array( 'message' => 'Die Zusammenstellung konnte nicht gelesen werden.' ), 400 );
		}
		// 1 Anfrage pro Minute je IP (gleiche IP-Erkennung wie «per Mail», Cloudflare nur aus deren Netzen).
		$ip  = AK_Mail::client_ip(
			isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : ''
		);
		// Julia 21.12.: nicht md5 der IP (rückrechenbar), sondern gesalzen (wp_hash() mit den Salts aus wp-config).
		$key = self::sperre_key( $ip );
		if ( get_transient( $key ) ) {
			wp_send_json_error( array( 'message' => 'Du hast gerade eine Anfrage gesendet. Bitte warte eine Minute, bevor du die nächste schickst.' ), 429 );
		}
		set_transient( $key, 1, self::SPERRE );

		$ids    = wp_list_pluck( $lines, 'id' );
		$erwerb = AK_Erwerb::for_selection( $weapon, array_slice( $ids, 1 ) );
		$c      = array( 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $msg );
		$html   = self::body(
			$lines,
			$url,
			$c,
			(string) $erwerb['satz'],
			function ( $n ) {
				return wp_kses_post( wc_price( $n ) );
			}
		);
		if ( ! self::send( $email, $name, self::subject( $lines, $name ), $html ) ) {
			delete_transient( $key );
			wp_send_json_error( array( 'message' => 'Die Anfrage konnte gerade nicht gesendet werden. Bitte versuch es nochmals oder schreib uns an ' . self::TO . '.' ), 500 );
		}
		wp_send_json_success( array( 'message' => self::DANKE ) );
	}

	/**
	 * Genau eine Mail, nur an info@. Reply-To = Kunde, Absender wie die Shop-Mails.
	 * 1.0.27 (Pascal 28.12., Julia 28.12.): öffentlich, auch für «Zurücklegen, im Laden bezahlen» (AK_Zuruecklegen).
	 */
	public static function send( $reply_email, $reply_name, $subject, $html ) {
		$from    = sanitize_email( (string) get_option( 'woocommerce_email_from_address' ) );
		$fname   = str_replace( array( "\r", "\n" ), '', wp_specialchars_decode( (string) get_option( 'woocommerce_email_from_name' ), ENT_QUOTES ) );
		$rn      = self::header_name( $reply_name );
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'Reply-To: ' . ( '' !== $rn ? $rn . ' <' . $reply_email . '>' : $reply_email ),
		);
		$f_from = function ( $v ) use ( $from ) {
			return $from ? $from : $v;
		};
		$f_name = function ( $v ) use ( $fname ) {
			return '' !== trim( $fname ) ? $fname : $v;
		};
		add_filter( 'wp_mail_from', $f_from );
		add_filter( 'wp_mail_from_name', $f_name );
		$ok = wp_mail( self::TO, $subject, '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#202020">' . $html . '</div>', $headers );
		remove_filter( 'wp_mail_from', $f_from );
		remove_filter( 'wp_mail_from_name', $f_name );
		return $ok;
	}
}
