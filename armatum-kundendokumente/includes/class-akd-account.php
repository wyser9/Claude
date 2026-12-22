<?php
defined( 'ABSPATH' ) || exit;

/**
 * «Mein Konto → Meine Dokumente»: Kunden sehen den Stand ihrer Unterlagen und laden neue hoch.
 * Dateien gehen an den bexio-Posteingang, im Shop bleiben nur Art und Datum (Dateiname). Pascal 29.11.2026.
 * Dazu Hinweise an der Kasse, auf der Danke-Seite und in der Bestell-Mail.
 */
class AKD_Account {

	const ENDPOINT = 'meine-dokumente';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'checkout_notice' ), 5 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 5 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email' ), 20, 4 );
	}

	public static function endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		if ( get_option( 'akd_rewrite' ) !== AKD_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'akd_rewrite', AKD_VERSION, false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function menu( $items ) {
		$new = array();
		foreach ( $items as $k => $v ) {
			if ( 'customer-logout' === $k ) {
				$new[ self::ENDPOINT ] = 'Meine Dokumente';
			}
			$new[ $k ] = $v;
		}
		if ( ! isset( $new[ self::ENDPOINT ] ) ) {
			$new[ self::ENDPOINT ] = 'Meine Dokumente';
		}
		return $new;
	}

	public static function title() {
		return 'Meine Dokumente';
	}

	public static function url() {
		return wc_get_account_endpoint_url( self::ENDPOINT );
	}

	/**
	 * Dokumente eines Kunden: Uploads im Konto + Dateien beim bexio-Kontakt.
	 *
	 * @param int $user_id Benutzer.
	 * @return array Ergebnis von AKD_Docs::evaluate plus names.
	 */
	public static function status( $user_id, $ammo = false, array $need = array() ) {
		$names   = AKD_Upload::names_for_user( $user_id );
		$contact = (int) get_user_meta( (int) $user_id, '_bws_contact_id', true );
		if ( $contact ) {
			$names = array_merge( $names, wp_list_pluck( AKD_Index::files_for( $contact ), 'name' ) );
		}
		$names = array_values( array_unique( $names ) );
		$files = array_map( function ( $n ) { return array( 'name' => $n, 'created' => 0 ); }, $names );
		$r     = AKD_Docs::evaluate( $files, time(), $ammo, $need );
		$r['names'] = $names;
		return $r;
	}

	/** Kundentext je Dokumentart. */
	private static function line( array $d, $kind ) {
		if ( AKD_Docs::OK === $d['status'] ) {
			return array( 'ok', isset( $d['date'] ) && AKD_Docs::AUSWEIS !== $kind ? sprintf( 'vom %s, gültig bis %s', gmdate( 'd.m.Y', $d['date'] ), gmdate( 'd.m.Y', $d['until'] ) ) : sprintf( 'gültig bis %s', gmdate( 'd.m.Y', $d['until'] ) ) );
		}
		// 1.9.4 (Ivo H2): «prüfen» vor «abgelaufen», sonst erscheint ein gültiger Dienstausweis rot.
		if ( AKD_Docs::PRUEFEN === $d['status'] ) {
			return array( 'wait', 'vorhanden, wird von uns geprüft' . ( ! empty( $d['until'] ) ? ' (gültig bis ' . gmdate( 'd.m.Y', $d['until'] ) . ')' : '' ) );
		}
		if ( ! empty( $d['until'] ) ) {
			return array( 'err', ( in_array( $kind, array( AKD_Docs::AUSWEIS, AKD_Docs::DIENST, AKD_Docs::EFP ), true ) ? 'abgelaufen am ' : 'zu alt seit ' ) . gmdate( 'd.m.Y', $d['until'] ) );
		}
		return array( 'none', 'nicht vorhanden' );
	}

	public static function handle_post() {
		if ( ! is_user_logged_in() || ! isset( $_POST['akd_account_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['akd_account_nonce'] ) ), 'akd_account_upload' ) ) {
			wc_add_notice( 'Die Seite war zu lange offen. Bitte nochmals versuchen.', 'error' );
			return;
		}
		$docs = AKD_Upload::posted_docs();
		if ( ! $docs ) {
			wc_add_notice( 'Bitte eine Datei wählen.', 'error' );
			return;
		}
		foreach ( $docs as $d ) {
			$res = AKD_Upload::process_user( get_current_user_id(), $d[0], $d[1], $d[2], $d[3] );
			wc_add_notice( $res[1], $res[0] ? 'success' : 'error' );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render() {
		$uid = get_current_user_id();
		$r   = self::status( $uid, true ); // 1.9.8 (Ivo H18): «vollständig» gilt nur für Munition, Waffen prüfen wir je Bestellung.
		$d   = $r['docs'];
		$rows = array(
			array( 'Ausweiskopie (Pass, Identitätskarte oder Ausländerausweis)', $d[ AKD_Docs::AUSWEIS ], AKD_Docs::AUSWEIS ),
			array( 'Waffenerwerbsschein (max. 2 Jahre alt, zählt nur für Munition; für eine Waffe im Original per Post)', $d[ AKD_Docs::WES ], AKD_Docs::WES ),
			array( 'Ausnahmebewilligung (max. 2 Jahre alt)', $d[ AKD_Docs::AUSNAHME ], AKD_Docs::AUSNAHME ),
			array( 'Strafregisterauszug (max. 3 Monate alt)', $d[ AKD_Docs::STRAF ], AKD_Docs::STRAF ),
		);
		if ( AKD_Docs::FEHLT !== $d[ AKD_Docs::JAGD ]['status'] ) {
			$rows[] = array( 'Jagdschein', $d[ AKD_Docs::JAGD ], AKD_Docs::JAGD );
		}
		foreach ( array( AKD_Docs::DIENST => 'Dienstausweis Polizei oder BAZG (nur für Munition)', AKD_Docs::EFP => 'Europäischer Feuerwaffenpass (nur für Munition)' ) as $k => $lab ) {
			if ( isset( $d[ $k ] ) && AKD_Docs::FEHLT !== $d[ $k ]['status'] ) {
				$rows[] = array( $lab, $d[ $k ], $k );
			}
		}
		$icons = array( 'ok' => '✔', 'err' => '✘', 'wait' => '?', 'none' => '–' );
		$color = array( 'ok' => '#0a7c2f', 'err' => '#b32d2e', 'wait' => '#8a6d00', 'none' => '#777' );

		echo '<p>Für Waffen, Munition und weitere Artikel mit Erwerbsbedingung brauchen wir eine Kopie deines Ausweises und je nach Artikel einen Nachweis (z.B. Ausnahmebewilligung oder Strafregisterauszug). Lade sie hier hoch, dann müssen wir dich bei der nächsten Bestellung nicht danach fragen. Den Waffenerwerbsschein für eine Waffe schickst du uns im Original per Post oder gibst ihn im Laden ab.</p>';
		echo '<table class="shop_table akd-docs"><tbody>';
		foreach ( $rows as $row ) {
			if ( AKD_Docs::JAGD === $row[2] ) {
				$l = array( 'wait', 'vorhanden' );
			} else {
				$l = self::line( $row[1], $row[2] );
			}
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td style="color:' . esc_attr( $color[ $l[0] ] ) . '"><strong>' . esc_html( $icons[ $l[0] ] ) . '</strong> ' . esc_html( $l[1] ) . '</td></tr>';
		}
		echo '</tbody></table>';

		if ( AKD_Docs::OK === $r['status'] ) {
			echo '<p class="woocommerce-message" role="status">Deine Unterlagen reichen für den Kauf von Munition. Bei Waffen prüfen wir jede Bestellung einzeln: Den Waffenerwerbsschein schickst du uns im Original per Post, für Waffen ohne Erwerbsschein brauchen wir einen Strafregisterauszug (max. 3 Monate), für Sammler- und Sportschützenwaffen die Ausnahmebewilligung.</p>';
		} elseif ( $r['missing'] ) {
			echo '<p><strong>Es fehlt noch:</strong></p><ul>';
			foreach ( $r['missing'] as $m ) {
				echo '<li>' . esc_html( $m ) . '</li>';
			}
			echo '</ul>';
		}

		echo '<h3>Dokument hochladen</h3>';
		echo '<form method="post" enctype="multipart/form-data" class="akd-upload">';
		wp_nonce_field( 'akd_account_upload', 'akd_account_nonce' );
		echo AKD_Upload::fieldset( 0, false ) . AKD_Upload::fieldset( 1, true ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><button type="submit" class="button">Hochladen</button></p></form>';
		echo '<p><small>Die Dateien werden direkt an unsere Buchhaltung übermittelt und nicht auf der Webseite gespeichert. Hier siehst du nur Art und Datum.</small></p>';
		echo '<style>.akd-upload fieldset{border:1px solid #ddd;border-radius:6px;padding:10px 12px;margin:0 0 14px}.akd-upload label{display:block;margin:8px 0}.akd-upload select,.akd-upload input[type=text],.akd-upload input[type=file]{display:block;width:100%;max-width:420px;margin-top:4px}.akd-docs th{width:55%}</style>';
	}

	/** Hat der Warenkorb Artikel mit Erwerbsbedingung? */
	private static function cart_relevant() {
		if ( ! WC()->cart ) {
			return false;
		}
		$tax = apply_filters( 'akd_taxonomy', AKD_Check::TAXONOMY );
		foreach ( WC()->cart->get_cart() as $item ) {
			foreach ( array_filter( array( (int) ( $item['product_id'] ?? 0 ), (int) ( $item['variation_id'] ?? 0 ) ) ) as $pid ) {
				$t = get_the_terms( $pid, $tax );
				if ( $t && ! is_wp_error( $t ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function checkout_notice() {
		if ( ! self::cart_relevant() ) {
			return;
		}
		// 1.9.6 (Ivo H2): Hinweis aufs WES-Original nur, wenn der Warenkorb eine Waffe mit WES-Pflicht enthält.
		$req  = AKD_Checkout::requirements( AKD_Checkout::cart_product_ids() );
		$post = ! empty( $req['wes_post'] ) ? ' ' . esc_html( AKD_Checkout::wes_post_text() ) : '';
		if ( is_user_logged_in() ) {
			if ( AKD_Docs::OK === self::status( get_current_user_id(), ! empty( $req['ammo'] ), AKD_Checkout::need( $req ) )['status'] ) {
				return;
			}
			$msg = 'Für einige Artikel brauchen wir eine Ausweiskopie und je nach Artikel einen Nachweis. Du kannst sie unter <a href="' . esc_url( self::url() ) . '">Mein Konto → Meine Dokumente</a> hochladen, auch nach der Bestellung.' . $post;
		} else {
			$msg = 'Für einige Artikel brauchen wir eine Ausweiskopie und je nach Artikel einen Nachweis. Nach der Bestellung erhältst du einen Link zum Hochladen.' . $post;
		}
		wc_print_notice( $msg, 'notice' );
	}

	/** Link zum Hochladen für eine Bestellung, oder leer, wenn nichts nötig ist. */
	public static function order_link( WC_Order $order ) {
		if ( ! AKD_Check::relevant_items( $order ) ) {
			return '';
		}
		$chk = $order->get_meta( AKD_Checkout::META_CHECKED );
		if ( is_array( $chk ) && ! empty( $chk['time'] ) ) {
			return '';
		}
		$uid = $order->get_customer_id();
		if ( $uid ) {
			// 1.9.6 (Ivo B2): mit dem Bedarf der Bestellung prüfen, ein gespeicherter WES zählt bei einer Waffe nicht.
			return AKD_Docs::OK === self::status( $uid, AKD_Check::is_ammo( $order ), AKD_Checkout::need( AKD_Checkout::order_requirements( $order ) ) )['status'] ? '' : self::url();
		}
		$r = $order->get_meta( AKD_Check::META_RESULT );
		if ( is_array( $r ) && 'ok' === ( $r['status'] ?? '' ) ) {
			return '';
		}
		return AKD_Upload::url( $order );
	}

	public static function thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		$link  = $order ? self::order_link( $order ) : '';
		if ( $link ) {
			echo '<div class="woocommerce-info">Für deine Bestellung brauchen wir eine Ausweiskopie und je nach Artikel einen Nachweis, falls wir sie noch nicht haben.' . ( AKD_Checkout::order_wes_post( $order ) ? ' ' . esc_html( AKD_Checkout::wes_post_text() ) : '' ) . ' <a class="button" href="' . esc_url( $link ) . '">Dokumente hochladen</a></div>';
		}
	}

	public static function email( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ! $email || ! in_array( $email->id, array( 'customer_processing_order', 'customer_on_hold_order' ), true ) ) {
			return;
		}
		$link = self::order_link( $order );
		if ( ! $link ) {
			return;
		}
		$text = 'Für Artikel mit Erwerbsbedingung brauchen wir eine Ausweiskopie und je nach Artikel einen Nachweis, falls wir sie noch nicht haben.' . ( AKD_Checkout::order_wes_post( $order ) ? ' ' . AKD_Checkout::wes_post_text() . ' Die übrigen Dokumente kannst du hier hochladen:' : ' Hier kannst du sie hochladen:' );
		if ( $plain_text ) {
			echo "\n" . esc_html( $text ) . "\n" . esc_url_raw( $link ) . "\n\n";
		} else {
			echo '<p>' . esc_html( $text ) . ' <a href="' . esc_url( $link ) . '">Dokumente hochladen</a></p>';
		}
	}
}
