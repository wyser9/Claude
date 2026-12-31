<?php
/**
 * Ab 1.0.16: «Zusammenstellung per Mail» (Pascal 06.12.).
 *
 * Kunde gibt seine E-Mail an und willigt ein. Er erhält sofort eine Mail mit der Zusammenstellung
 * (Artikel, Preise, Link zurück in den Konfigurator) und genau eine Erinnerung nach 3 Tagen.
 * Die Erinnerung entfällt, wenn er abbestellt oder in der Zwischenzeit mit dieser Adresse bestellt hat.
 * Nach der Erinnerung (oder Abbestellen) werden Adresse und Auswahl gelöscht. Kein Eintrag in FluentCRM.
 *
 * @package Armatum_Konfigurator
 */

defined( 'ABSPATH' ) || exit;

class AK_Mail {

	const OPTION   = 'ak_mail_queue';
	const HOOK     = 'ak_mail_reminder';
	const DELAY    = 259200; // 3 Tage.
	const MAX_IDS  = 30;
	const MAX_OPEN = 500;    // Schutz gegen Fluten der Warteschlange.
	const KEEP     = 604800; // Julia 06.12.: spätestens nach 7 Tagen alles löschen, auch wenn der Cron ausfällt.

	public static function init() {
		add_action( 'wc_ajax_ak_mail', array( __CLASS__, 'ajax' ) );
		add_action( self::HOOK, array( __CLASS__, 'reminder' ) );
		add_action( 'template_redirect', array( __CLASS__, 'stop' ) );
		add_action( 'ak_mail_cleanup', array( __CLASS__, 'cleanup' ) );
		if ( ! wp_next_scheduled( 'ak_mail_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ak_mail_cleanup' );
		}
	}

	/** Einträge älter als 7 Tage entfernen (rein, ohne WordPress testbar). */
	public static function prune( $queue, $now ) {
		foreach ( $queue as $token => $e ) {
			if ( ! is_array( $e ) || empty( $e['time'] ) || (int) $e['time'] < $now - self::KEEP ) {
				unset( $queue[ $token ] );
			}
		}
		return $queue;
	}

	public static function cleanup() {
		$q = self::queue();
		$p = self::prune( $q, time() );
		if ( count( $p ) !== count( $q ) ) {
			update_option( self::OPTION, $p, false );
		}
	}

	/* ---------- Reine Hilfsfunktionen (ohne WordPress testbar) ---------- */

	/** Nur Links auf diesen Shop zulassen, Parameter auf waffe/teile beschränken. */
	public static function clean_url( $url, $home ) {
		$u = wp_parse_url( (string) $url );
		$h = wp_parse_url( (string) $home );
		if ( empty( $u['host'] ) || empty( $h['host'] ) || strtolower( $u['host'] ) !== strtolower( $h['host'] ) ) {
			return '';
		}
		$q = array();
		if ( ! empty( $u['query'] ) ) {
			parse_str( $u['query'], $all );
			foreach ( array( 'waffe', 'teile' ) as $k ) {
				if ( isset( $all[ $k ] ) && preg_match( '/^[0-9,]{1,400}$/', (string) $all[ $k ] ) ) {
					$q[ $k ] = $all[ $k ];
				}
			}
		}
		$path = isset( $u['path'] ) ? $u['path'] : '/';
		return 'https://' . $h['host'] . $path . ( $q ? '?' . http_build_query( $q ) : '' );
	}

	/** Liste «1,2,3» in eindeutige positive IDs (höchstens MAX_IDS). */
	public static function ids( $raw ) {
		$out = array();
		foreach ( explode( ',', (string) $raw ) as $v ) {
			$v = (int) $v;
			if ( $v > 0 && ! in_array( $v, $out, true ) ) {
				$out[] = $v;
			}
		}
		return array_slice( $out, 0, self::MAX_IDS );
	}

	/**
	 * Satz zur Preisänderung für die Erinnerung, oder ''. Fehlen Teile (Ivo F2, 07.12.), gibt es keinen
	 * Preisvergleich, sonst wäre das tiefere Total eine falsche «günstiger»-Aussage.
	 */
	public static function price_note( $old_total, $new_total, $missing = 0 ) {
		if ( $missing > 0 ) {
			return 1 === (int) $missing
				? 'Hinweis: Ein Teil deiner Zusammenstellung ist leider nicht mehr erhältlich. Im Konfigurator findest du passende Alternativen.'
				: 'Hinweis: Einige Teile deiner Zusammenstellung sind leider nicht mehr erhältlich. Im Konfigurator findest du passende Alternativen.';
		}
		$d = round( (float) $new_total - (float) $old_total, 2 );
		if ( $d <= -1 ) {
			return 'Gute Nachricht: Deine Zusammenstellung ist seit deiner Anfrage günstiger geworden.';
		}
		if ( $d >= 1 ) {
			return 'Hinweis: Einzelne Preise haben sich seit deiner Anfrage geändert. Aktuelle Preise siehst du im Konfigurator.';
		}
		return '';
	}

	/** Cloudflare-Netze (cloudflare.com/ips, Stand 12.2026). */
	const CF_NETS = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
		'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * Besucher-IP für die Grenze «3 pro Stunde» (Ivo R1, 07.12.). Kommt die Anfrage von Cloudflare, gilt
	 * CF-Connecting-IP, sonst REMOTE_ADDR. Der Kopf allein wird nie geglaubt (fälschbar).
	 */
	public static function client_ip( $remote, $cf ) {
		if ( '' !== $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && self::in_nets( $remote, self::CF_NETS ) ) {
			return $cf;
		}
		return $remote;
	}

	public static function in_nets( $ip, $nets ) {
		$bin = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $bin ) {
			return false;
		}
		foreach ( $nets as $net ) {
			list( $base, $bits ) = explode( '/', $net );
			$b = inet_pton( $base );
			if ( strlen( $b ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $bin, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
				continue;
			}
			$rest = $bits % 8;
			if ( $rest && ( ( ord( $bin[ $bytes ] ) ^ ord( $b[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF ) ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/* ---------- WordPress ---------- */

	/** Artikel mit aktuellem Preis: [ ['id','name','price','sku'] ], nur sichtbare Produkte. */
	public static function lines( $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || 'publish' !== get_post_status( $p->get_parent_id() ? $p->get_parent_id() : $id ) ) {
				continue;
			}
			$out[] = array(
				'id'    => $id,
				'name'  => wp_strip_all_tags( $p->get_name() ),
				'sku'   => (string) $p->get_sku(),
				'price' => (float) wc_get_price_to_display( $p ),
			);
		}
		return $out;
	}

	private static function total( $lines ) {
		$t = 0.0;
		foreach ( $lines as $l ) {
			$t += $l['price'];
		}
		return $t;
	}

	public static function queue() {
		$q = get_option( self::OPTION, array() );
		return is_array( $q ) ? $q : array();
	}

	public static function ajax() {
		if ( ! AK_Data::visible_for_current_user() ) {
			wp_send_json_error( array( 'message' => 'Der Konfigurator ist noch nicht freigeschaltet.' ), 403 );
		}
		AK_Herkunft::pruefen( 'ak_mail' ); // 1.0.28 (Ivo 31.12.): nur von Seiten des Shops (Origin/Referer), kein Nonce aus dem Seiten-Cache
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! empty( $p['website'] ) ) { // Honeypot.
			wp_send_json_success( array( 'message' => 'Mail ist unterwegs.' ) );
		}
		$raw   = trim( (string) ( $p['email'] ?? '' ) );
		$email = sanitize_email( $raw );
		// Ivo F3 (07.12.): Adresse nicht still umbauen («a@b.ch<x>» wird sonst «a@b.chx»), sondern ablehnen.
		if ( ! $email || $email !== $raw || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => 'Bitte eine gültige E-Mail-Adresse eingeben.' ), 400 );
		}
		if ( empty( $p['consent'] ) ) {
			wp_send_json_error( array( 'message' => 'Bitte bestätige, dass wir dir die Mail schicken dürfen.' ), 400 );
		}
		// Höchstens 3 Mails pro Stunde je IP und 1 pro Tag je Adresse (Julia 06.12.: kein Zumüllen fremder Adressen).
		$ip  = self::client_ip(
			isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : ''
		);
		$kip = 'ak_mail_ip_' . wp_hash( $ip );
		$kem = 'ak_mail_em_' . wp_hash( strtolower( $email ) );
		// Ivo F5 (07.12.): getrennte Meldungen für Adresse und IP.
		if ( (int) get_transient( $kem ) >= 1 ) {
			wp_send_json_error( array( 'message' => 'Wir haben dir heute schon eine Mail mit deiner Zusammenstellung geschickt. Schau bitte auch im Spam-Ordner nach.' ), 429 );
		}
		if ( (int) get_transient( $kip ) >= 3 ) {
			wp_send_json_error( array( 'message' => 'Im Moment können wir dir keine weitere Mail senden. Bitte versuch es in einer Stunde nochmals.' ), 429 );
		}
		$weapon = absint( $p['weapon'] ?? 0 );
		$ids    = self::ids( $weapon . ',' . (string) ( $p['ids'] ?? '' ) );
		$lines  = self::lines( $ids );
		$url    = self::clean_url( (string) ( $p['url'] ?? '' ), home_url( '/' ) );
		if ( ! $lines || ! $url || AK_Data::parent_of( $weapon ) ) {
			wp_send_json_error( array( 'message' => 'Die Zusammenstellung konnte nicht gelesen werden.' ), 400 );
		}
		$queue = self::prune( self::queue(), time() );
		if ( count( $queue ) >= self::MAX_OPEN ) {
			wp_send_json_error( array( 'message' => 'Im Moment nicht möglich. Bitte später nochmals versuchen.' ), 503 );
		}
		set_transient( $kip, (int) get_transient( $kip ) + 1, HOUR_IN_SECONDS );
		set_transient( $kem, (int) get_transient( $kem ) + 1, DAY_IN_SECONDS );

		$token           = wp_generate_password( 24, false );
		$queue[ $token ] = array(
			'email'  => $email,
			'url'    => $url,
			'weapon' => $weapon,
			'ids'    => wp_list_pluck( $lines, 'id' ),
			'total'  => self::total( $lines ),
			'time'   => time(),
		);
		update_option( self::OPTION, $queue, false );
		wp_schedule_single_event( time() + self::DELAY, self::HOOK, array( $token ) );

		$ok = self::send( $email, 'Deine Zusammenstellung: ' . $lines[0]['name'], self::body( $lines, $url, $token, false, '' ) );
		if ( ! $ok ) {
			unset( $queue[ $token ] );
			update_option( self::OPTION, $queue, false );
			wp_clear_scheduled_hook( self::HOOK, array( $token ) );
			wp_send_json_error( array( 'message' => 'Die Mail konnte nicht gesendet werden.' ), 500 );
		}
		wp_send_json_success( array( 'message' => 'Mail ist unterwegs. Wir erinnern dich in 3 Tagen einmal daran.' ) );
	}

	/** Erinnerung nach 3 Tagen, danach Eintrag löschen. */
	public static function reminder( $token ) {
		$queue = self::queue();
		if ( ! isset( $queue[ $token ] ) ) {
			return;
		}
		$e = $queue[ $token ];
		unset( $queue[ $token ] );
		update_option( self::OPTION, $queue, false );
		if ( self::ordered_since( $e['email'], (int) $e['time'] ) ) {
			return;
		}
		$lines = self::lines( (array) $e['ids'] );
		if ( ! $lines || (int) $lines[0]['id'] !== (int) $e['weapon'] ) {
			return; // Waffe nicht mehr im Shop: keine Erinnerung.
		}
		$note = self::price_note( (float) $e['total'], self::total( $lines ), count( (array) $e['ids'] ) - count( $lines ) );
		self::send( $e['email'], 'Noch interessiert? ' . $lines[0]['name'], self::body( $lines, $e['url'], '', true, $note ) );
	}

	/** Hat diese Adresse seit $since bestellt? Dann keine Erinnerung. */
	private static function ordered_since( $email, $since ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}
		$orders = wc_get_orders(
			array(
				'billing_email' => $email,
				'date_created'  => '>=' . (int) $since,
				'limit'         => 1,
				'return'        => 'ids',
			)
		);
		return ! empty( $orders );
	}

	/** Abbestellen: ?ak_mail_stop=TOKEN löscht Eintrag und Erinnerung. */
	public static function stop() {
		if ( empty( $_GET['ak_mail_stop'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['ak_mail_stop'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$queue = self::queue();
		if ( $token && isset( $queue[ $token ] ) ) {
			unset( $queue[ $token ] );
			update_option( self::OPTION, $queue, false );
			wp_clear_scheduled_hook( self::HOOK, array( $token ) );
		}
		nocache_headers();
		wp_die( 'Erledigt: Du erhältst zu dieser Zusammenstellung keine Erinnerung, und wir haben deine Adresse gelöscht.', 'Armatum', array( 'response' => 200 ) );
	}

	private static function body( $lines, $url, $token, $reminder, $note ) {
		$rows = '';
		foreach ( $lines as $l ) {
			$rows .= '<tr><td style="padding:6px 0;border-bottom:1px solid #dcdcd6">' . esc_html( $l['name'] ) . ( $l['sku'] ? '<br><small style="color:#777">Art.-Nr. ' . esc_html( $l['sku'] ) . '</small>' : '' ) . '</td><td style="padding:6px 0 6px 12px;border-bottom:1px solid #dcdcd6;text-align:right;white-space:nowrap">' . wp_kses_post( wc_price( $l['price'] ) ) . '</td></tr>';
		}
		$rows .= '<tr><td style="padding:8px 0"><strong>Total</strong></td><td style="padding:8px 0 8px 12px;text-align:right"><strong>' . wp_kses_post( wc_price( self::total( $lines ) ) ) . '</strong></td></tr>';
		$intro = $reminder
			? '<p>Vor 3 Tagen hast du dir diese Zusammenstellung geschickt. Sie wartet im Konfigurator auf dich.</p>'
			: '<p>Hier ist deine Zusammenstellung aus dem Armatum Konfigurator. Mit dem Knopf kommst du jederzeit zurück und kannst weiter anpassen oder bestellen.</p>';
		$html  = $intro . ( $note ? '<p><strong>' . esc_html( $note ) . '</strong></p>' : '' );
		$html .= '<table style="width:100%;border-collapse:collapse;margin:12px 0">' . $rows . '</table>';
		$html .= '<p>Optik und Zubehör montieren wir im Paket gratis in unserer Werkstatt in Fulenbach, Optiken aus unserem Shop oder Laden auch ohne Waffe. Bewilligungspflichtige Artikel versenden wir, sobald deine Unterlagen bei uns sind und wir sie geprüft haben.</p>';
		$html .= '<p style="margin:20px 0"><a href="' . esc_url( $url ) . '" style="background:#4e5743;color:#fff;padding:12px 20px;border-radius:4px;text-decoration:none;display:inline-block">Zusammenstellung öffnen</a></p>';
		$html .= '<p>Fragen? Antworte einfach auf diese Mail.</p>';
		if ( $reminder ) {
			$html .= '<p style="color:#777;font-size:12px">Das war die einzige Erinnerung. Deine Adresse haben wir jetzt gelöscht.</p>';
		} else {
			$stop  = add_query_arg( 'ak_mail_stop', rawurlencode( $token ), home_url( '/' ) );
			$html .= '<p style="color:#777;font-size:12px">Du erhältst in 3 Tagen genau eine Erinnerung, danach (spätestens nach 7 Tagen) löschen wir deine Adresse. <a href="' . esc_url( $stop ) . '">Keine Erinnerung, Adresse jetzt löschen</a>.</p>';
		}
		return $html;
	}

	private static function send( $to, $subject, $html ) {
		$heading = $subject;
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			// Ivo F4 (07.12.): Rahmen selbst zusammensetzen statt wrap_message(), denn dessen wptexturize()
			// macht aus «1-8x24» «1-8×24» und aus «2'490» «2’490» (Art.-Nr. dann nicht mehr auffindbar).
			$head = wc_get_template_html( 'emails/email-header.php', array( 'email_heading' => $heading ) );
			$foot = wc_get_template_html( 'emails/email-footer.php', array( 'email' => null ) );
			$html = ( '' !== $head && '' !== $foot ) ? $head . $html . $foot : WC()->mailer()->wrap_message( $heading, $html );
			$html = ( new WC_Email() )->style_inline( $html );
		} else {
			// Ohne WooCommerce-Rahmen fehlt dessen Fusszeile: Firmenadresse selbst anhängen (Julia/Carla 06.12.).
			$html .= '<p style="color:#777777;font-size:12px">Armatum GmbH · Färchstrasse 6b · 4629 Fulenbach</p>';
		}
		$from    = sanitize_email( (string) get_option( 'woocommerce_email_from_address' ) );
		$name    = str_replace( array( "\r", "\n" ), '', wp_specialchars_decode( (string) get_option( 'woocommerce_email_from_name' ), ENT_QUOTES ) );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $from ) {
			$headers[] = 'Reply-To: ' . $from;
		}
		// Ivo F1 (07.12.): Absender wie die Shop-Mails statt «WordPress <wordpress@…>», nur für diesen Aufruf.
		$f_from = function ( $v ) use ( $from ) {
			return $from ? $from : $v;
		};
		$f_name = function ( $v ) use ( $name ) {
			return '' !== trim( $name ) ? $name : $v;
		};
		add_filter( 'wp_mail_from', $f_from );
		add_filter( 'wp_mail_from_name', $f_name );
		$ok = wp_mail( $to, $subject, $html, $headers );
		remove_filter( 'wp_mail_from', $f_from );
		remove_filter( 'wp_mail_from_name', $f_name );
		return $ok;
	}
}
