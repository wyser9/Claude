<?php
/**
 * Ab 1.0.28 (Ivo 31.12., Nebenbefund): Herkunftsprüfung für die öffentlichen wc-ajax-Endpunkte, die etwas schreiben oder
 * Mails senden (Paket in den Warenkorb, Mail an mich, Anfrage, Zurücklegen, Merkliste, Melden).
 *
 * Warum kein Nonce aus der Seite: Die Konfigurator-Seiten liegen im WP Super Cache. Ein eingebetteter Nonce wäre nach
 * 12–24 h veraltet und würde Käufe blockieren. Stattdessen muss die Anfrage von einer Seite dieses Shops kommen:
 * - Header Origin vorhanden: Host muss der Shop sein (home_url/site_url, mit und ohne «www.»), «null» = ablehnen.
 * - Origin fehlt (ältere Browser): Referer nehmen, gleiche Regel.
 * - Beides fehlt: ablehnen.
 * Eine veraltete Seite aus dem Cache schickt Origin/Referer wie eine frische, es gibt also keinen Fehlalarm.
 * Anfrage und Zurücklegen behalten zusätzlich ihren frischen Nonce (ungecachter Abruf).
 */

defined( 'ABSPATH' ) || exit;

class AK_Herkunft {

	const MELDUNG = 'Das hat nicht geklappt. Bitte lade die Seite neu und versuche es nochmals.';

	/** Erlaubte Hosts (klein, mit Port falls nicht Standard). Filter `ak_erlaubte_hosts` für Test- oder Zusatzdomains. */
	public static function hosts() {
		$urls = array( home_url( '/' ) );
		if ( function_exists( 'site_url' ) ) {
			$urls[] = site_url( '/' );
		}
		$hosts = array();
		foreach ( $urls as $u ) {
			$h = self::host_of( $u );
			if ( '' === $h ) {
				continue;
			}
			$hosts[] = $h;
			$hosts[] = 0 === strpos( $h, 'www.' ) ? substr( $h, 4 ) : 'www.' . $h;
		}
		if ( function_exists( 'apply_filters' ) ) {
			$hosts = (array) apply_filters( 'ak_erlaubte_hosts', $hosts );
		}
		return array_values( array_unique( array_filter( array_map( 'strtolower', $hosts ) ) ) );
	}

	/** Host[:Port] einer http(s)-Adresse, sonst ''. */
	public static function host_of( $url ) {
		$p = parse_url( trim( (string) $url ) );
		if ( ! is_array( $p ) || empty( $p['host'] ) || empty( $p['scheme'] ) || ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$host = strtolower( rtrim( $p['host'], '.' ) );
		if ( isset( $p['port'] ) && ! in_array( (int) $p['port'], array( 80, 443 ), true ) ) {
			$host .= ':' . (int) $p['port'];
		}
		return $host;
	}

	/** Rein, ohne WordPress testbar: kommt die Anfrage laut Origin bzw. Referer von einem erlaubten Host? */
	public static function erlaubt( $server, $hosts ) {
		$origin = isset( $server['HTTP_ORIGIN'] ) ? trim( (string) $server['HTTP_ORIGIN'] ) : '';
		$quelle = '' !== $origin ? $origin : ( isset( $server['HTTP_REFERER'] ) ? trim( (string) $server['HTTP_REFERER'] ) : '' );
		if ( '' === $quelle ) {
			return false;
		}
		$host = self::host_of( $quelle );
		return '' !== $host && in_array( $host, (array) $hosts, true );
	}

	/** Am Anfang jedes schreibenden Endpunkts: bei fremder oder fehlender Herkunft HTTP 403 (JSON), sonst nichts. */
	public static function pruefen( $endpunkt = '' ) {
		if ( self::erlaubt( $_SERVER, self::hosts() ) ) {
			return;
		}
		if ( function_exists( 'do_action' ) ) {
			do_action( 'ak_herkunft_abgelehnt', (string) $endpunkt );
		}
		wp_send_json_error( array( 'message' => self::MELDUNG, 'herkunft' => true ), 403 );
	}
}
