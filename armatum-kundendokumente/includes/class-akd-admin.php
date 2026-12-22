<?php
defined( 'ABSPATH' ) || exit;

/**
 * Anzeige in der Bestellung, Spalte in der Bestellliste, Einstellungsseite.
 */
class AKD_Admin {

	const PAGE = 'armatum-kundendokumente';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_action( 'admin_post_akd_recheck', array( __CLASS__, 'recheck' ) );
		add_action( 'admin_post_akd_remind', array( __CLASS__, 'remind' ) );
		add_action( 'admin_post_akd_refresh', array( __CLASS__, 'refresh_index' ) );
		add_action( 'admin_post_akd_checkout_toggle', array( __CLASS__, 'checkout_toggle' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );

		// Spalte in der Bestellliste (HPOS und klassisch).
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column_hpos' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column_legacy' ), 10, 2 );
	}

	/** Farbe und Text je Status. */
	public static function badge( $status ) {
		$map = array(
			'ok'      => array( '#00a32a', '✔ vollständig' ),
			'pruefen' => array( '#dba617', '? prüfen' ),
			'fehlt'   => array( '#d63638', '✘ fehlt' ),
			'warten'  => array( '#8c8f94', '… ausstehend' ),
		);
		$m = $map[ $status ] ?? array( '#8c8f94', $status );
		return '<span style="display:inline-block;padding:1px 7px;border-radius:3px;color:#fff;background:' . esc_attr( $m[0] ) . '">' . esc_html( $m[1] ) . '</span>';
	}

	public static function add_column( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$new['akd_docs'] = 'Dokumente';
			}
		}
		if ( ! isset( $new['akd_docs'] ) ) {
			$new['akd_docs'] = 'Dokumente';
		}
		return $new;
	}

	public static function column_hpos( $col, $order ) {
		if ( 'akd_docs' === $col ) {
			self::column_output( $order );
		}
	}

	public static function column_legacy( $col, $post_id ) {
		if ( 'akd_docs' === $col ) {
			self::column_output( wc_get_order( $post_id ) );
		}
	}

	private static function column_output( $order ) {
		if ( ! $order ) {
			return;
		}
		$r = $order->get_meta( AKD_Check::META_RESULT );
		if ( is_array( $r ) ) {
			echo self::badge( $r['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $order->get_meta( AKD_Check::META_REMINDED ) ) {
				echo ' <span title="Erinnerung gesendet">✉</span>';
			}
		}
	}

	public static function meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'akd-docs', 'Kundendokumente (bexio)', array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
	}

	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$r      = $order->get_meta( AKD_Check::META_RESULT );
		$labels = AKD_Docs::labels();
		if ( ! is_array( $r ) ) {
			echo '<p>' . ( AKD_Check::relevant_items( $order ) ? 'Noch nicht geprüft.' : 'Keine Artikel mit Erwerbsbedingung – keine Prüfung nötig.' ) . '</p>';
		} else {
			echo '<p>' . self::badge( $r['status'] ) . ' <span class="description">geprüft ' . esc_html( wp_date( 'd.m.Y H:i', $r['time'] ) ) . ( ! empty( $r['contact'] ) ? ', bexio-Kontakt ' . (int) $r['contact'] : '' ) . '</span></p>'; // phpcs:ignore
			if ( ! empty( $r['docs'] ) ) {
				echo '<ul style="margin:0 0 8px 0">';
				foreach ( array( AKD_Docs::AUSWEIS, AKD_Docs::WES, AKD_Docs::AUSNAHME, AKD_Docs::STRAF, AKD_Docs::JAGD, AKD_Docs::DIENST, AKD_Docs::EFP ) as $t ) {
					if ( ! isset( $r['docs'][ $t ] ) ) {
						continue; // ältere Prüfergebnisse ohne diese Art.
					}
					$d = $r['docs'][ $t ];
					if ( in_array( $t, array( AKD_Docs::JAGD, AKD_Docs::DIENST, AKD_Docs::EFP ), true ) && AKD_Docs::FEHLT === $d['status'] ) {
						continue;
					}
					$icon = array( 'ok' => '✔', 'pruefen' => '?', 'fehlt' => '✘' )[ $d['status'] ] ?? '';
					echo '<li><strong>' . esc_html( $icon . ' ' . $labels[ $t ] ) . '</strong><br><span class="description">' . esc_html( $d['note'] ) . ( ! empty( $d['name'] ) ? ' – ' . esc_html( $d['name'] ) : '' ) . '</span></li>';
				}
				echo '</ul>';
				if ( ! empty( $r['unknown'] ) ) {
					echo '<p class="description">Weitere Dateien beim Kontakt (Art nicht erkannt): ' . esc_html( implode( ', ', $r['unknown'] ) ) . '</p>';
				}
			}
			if ( ! empty( $r['birthday'] ) ) {
				echo '<p class="description">Geburtsdatum laut Ausweis-Upload: ' . esc_html( gmdate( 'd.m.Y', strtotime( $r['birthday'] ) ) . ' (' . (int) $r['age'] . ' Jahre)' ) . '</p>';
			}
			if ( ! empty( $r['note'] ) ) {
				echo '<p class="description">' . esc_html( $r['note'] ) . '</p>';
			}
		}

		$choice = (string) $order->get_meta( AKD_Checkout::META_CHOICE );
		if ( $choice ) {
			$cl = array( 'ok' => 'Dokumente lagen vor', 'upload' => 'im Checkout hochgeladen', 'later' => 'reicht innert 30 Tagen nach', 'pickup' => 'zeigt Originale bei Abholung' );
			echo '<p><strong>Checkout:</strong> ' . esc_html( $cl[ $choice ] ?? $choice ) . '</p>';
		}
		$chk = $order->get_meta( AKD_Checkout::META_CHECKED );
		if ( is_array( $chk ) && ! empty( $chk['time'] ) ) {
			echo '<p><strong>Von Hand geprüft:</strong> ' . esc_html( ( $chk['user'] ?? '' ) . ', ' . wp_date( 'd.m.Y H:i', (int) $chk['time'] ) ) . '</p>';
		} elseif ( AKD_Checkout::needs_hold( $order ) ) {
			echo '<p class="description">Nach der Prüfung Status «Dokumente geprüft» wählen und speichern: die Bestellung geht danach in ihren alten Status zurück und darf versendet werden.</p>';
		}

		$url = admin_url( 'admin-post.php' );
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'akd_recheck', 'order' => $order->get_id() ), $url ), 'akd_recheck_' . $order->get_id() ) ) . '">Jetzt prüfen</a></p>';

		if ( is_array( $r ) && in_array( $r['status'], array( 'fehlt', 'pruefen' ), true ) ) {
			$sent = (int) $order->get_meta( AKD_Check::META_REMINDED );
			// Eigenes Formular ausserhalb des Bestellformulars geht in der Seitenleiste nicht -> Felder mit form-Attribut.
			echo '<details' . ( $sent ? '' : ' open' ) . '><summary><strong>Erinnerung an Kunden</strong>' . ( $sent ? ' <span class="description">(gesendet ' . esc_html( wp_date( 'd.m.Y H:i', $sent ) ) . ')</span>' : '' ) . '</summary>';
			echo '<p class="description">An ' . esc_html( $order->get_billing_email() ) . '. Text vor dem Senden anpassen. <a href="' . esc_url( AKD_Upload::url( $order ) ) . '" target="_blank">Upload-Link des Kunden</a></p>';
			echo '<textarea form="akd-remind-form" name="akd_text" rows="12" style="width:100%">' . esc_textarea( AKD_Check::reminder_text( $order, $r ) ) . '</textarea>';
			echo '<p><button class="button button-primary" form="akd-remind-form" onclick="return confirm(\'Erinnerung jetzt an den Kunden senden?\')">Erinnerung senden</button></p></details>';
			add_action(
				'admin_footer',
				function () use ( $order, $url ) {
					echo '<form id="akd-remind-form" method="post" action="' . esc_url( $url ) . '" style="display:none"><input type="hidden" name="action" value="akd_remind"><input type="hidden" name="order" value="' . (int) $order->get_id() . '">';
					wp_nonce_field( 'akd_remind_' . $order->get_id() );
					echo '</form>';
				}
			);
		}
	}

	private static function back( $order_id, $msg ) {
		set_transient( 'akd_notice_' . get_current_user_id(), $msg, 60 );
		$order = wc_get_order( $order_id );
		wp_safe_redirect( $order ? $order->get_edit_order_url() : admin_url() );
		exit;
	}

	public static function recheck() {
		$id = absint( $_GET['order'] ?? 0 );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'akd_recheck_' . $id );
		$order = wc_get_order( $id );
		if ( ! $order ) {
			wp_die( 'Bestellung nicht gefunden.' );
		}
		$r = AKD_Check::run( $order, true );
		self::back( $id, 'Kundendokumente geprüft: ' . AKD_Check::note_text( $r ) );
	}

	public static function remind() {
		$id = absint( $_POST['order'] ?? 0 );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'akd_remind_' . $id );
		$order = wc_get_order( $id );
		$text  = sanitize_textarea_field( wp_unslash( $_POST['akd_text'] ?? '' ) );
		if ( ! $order || '' === $text ) {
			wp_die( 'Bestellung oder Text fehlt.' );
		}
		$ok = AKD_Check::send_reminder( $order, $text );
		self::back( $id, $ok ? 'Erinnerung an ' . $order->get_billing_email() . ' gesendet.' : 'Erinnerung konnte nicht gesendet werden (E-Mail-Adresse oder Mailversand prüfen).' );
	}

	public static function notice() {
		$key = 'akd_notice_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( $msg ) {
			delete_transient( $key );
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Kundendokumente', 'Kundendokumente', 'manage_woocommerce', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/** Pflicht-Upload im Checkout ein- oder ausschalten (1.9.0). */
	public static function checkout_toggle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'akd_checkout_toggle' );
		$on = ! empty( $_POST['on'] ); // phpcs:ignore WordPress.Security.NonceVerification
		update_option( 'akd_checkout_upload', $on ? 'yes' : 'no', true );
		if ( ! $on ) {
			AKD_Checkout::cleanup( 0 ); // Zwischendateien sofort löschen (Ivo N2).
		}
		akd_log( 'info', sprintf( 'Pflicht-Upload im Checkout %s durch %s.', $on ? 'eingeschaltet' : 'ausgeschaltet', wp_get_current_user()->display_name ) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '#akd-checkout' ) );
		exit;
	}

	public static function refresh_index() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'akd_refresh' );
		delete_transient( 'akd_index_lock' );
		AKD_Index::refresh( 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/** Kurzbeschreibung einer bexio-Antwort ohne Texte: Anzahl und Feldnamen. */
	private static function shape( $res ) {
		if ( ! is_array( $res ) ) {
			return gettype( $res );
		}
		$first = isset( $res[0] ) ? $res[0] : $res;
		$keys  = is_array( $first ) ? implode( ', ', array_slice( array_keys( $first ), 0, 14 ) ) : '';
		return ( isset( $res[0] ) ? count( $res ) . ' Einträge' : 'Objekt' ) . ( $keys ? ' – Felder: ' . $keys : '' );
	}

	/** Fehlersuche: Datei nach Namen suchen und mögliche Schnittstellen für Kontaktdateien testen. */
	private static function diagnose() {
		$fq  = sanitize_text_field( wp_unslash( $_GET['fq'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$dcid = absint( $_GET['dcontact'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<h2>Fehlersuche</h2><form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="search" name="fq" value="' . esc_attr( $fq ) . '" placeholder="Teil eines Dateinamens, z.B. Waffenerwerbsschein"> <input type="number" name="dcontact" value="' . ( $dcid ? (int) $dcid : '' ) . '" placeholder="oder Kontakt-ID"> <button class="button">Prüfen</button></form>';
		if ( '' === $fq && ! $dcid ) {
			return;
		}
		if ( ! class_exists( 'BWS_Client' ) ) {
			echo '<p>bexio-Sync-Plugin ist nicht aktiv.</p>';
			return;
		}
		$client = BWS_Client::instance();
		$rows   = array();
		if ( '' !== $fq ) {
			$n = 0;
			foreach ( AKD_Index::all() as $id => $f ) {
				if ( false !== stripos( $f['n'], $fq ) && $n++ < 10 ) {
					try {
						$u    = $client->get( '3.0/files/' . (int) $id . '/usage' );
						$list = isset( $u[0] ) ? $u : ( $u ? array( $u ) : array() );
						$use  = implode( ', ', array_map( function ( $x ) { return ( $x['ref_class'] ?? '?' ) . ' ' . ( $x['id'] ?? '' ); }, $list ) );
					} catch ( Exception $e ) {
						$use = 'Fehler: ' . $e->getMessage();
					}
					$rows[] = array( 'Verzeichnis', $f['n'], $use ?: '(keine Zuordnung)' );
				}
			}
			if ( ! $rows ) {
				$rows[] = array( 'Verzeichnis', 'keine Datei mit «' . $fq . '» unter ' . count( AKD_Index::all() ) . ' Dateien', '' );
			}
			try {
				$res    = $client->post( '3.0/files/search', array( array( 'field' => 'name', 'value' => $fq, 'criteria' => 'like' ) ), array( 'archived_state' => 'all', 'limit' => 10 ) );
				$rows[] = array( 'POST 3.0/files/search', self::shape( $res ), '' );
			} catch ( Exception $e ) {
				$rows[] = array( 'POST 3.0/files/search', $e->getMessage(), '' );
			}
		}
		if ( $dcid ) {
			$paths = array(
				'3.0/files?contact_id=' . $dcid,
				'2.0/contact/' . $dcid . '/file',
				'2.0/contact/' . $dcid . '/files',
				'2.0/contact/' . $dcid . '/document',
				'3.0/contacts/' . $dcid . '/files',
				'2.0/contact/' . $dcid,
			);
			foreach ( $paths as $p ) {
				$parts = explode( '?', $p, 2 );
				$query = array();
				if ( isset( $parts[1] ) ) {
					parse_str( $parts[1], $query );
				}
				try {
					$res    = $client->get( $parts[0], $query );
					$rows[] = array( 'GET ' . $p, self::shape( $res ), '' );
				} catch ( Exception $e ) {
					$rows[] = array( 'GET ' . $p, $e->getMessage(), '' );
				}
			}
		}
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function page() {
		$run   = get_option( AKD_Index::OPTION_RUN );
		$index = AKD_Index::all();
		$open  = 0;
		$with  = 0;
		$types = array();
		foreach ( $index as $f ) {
			if ( empty( $f['u'] ) ) {
				$open++;
			} elseif ( ! empty( $f['k'] ) ) {
				$with++;
				$t = AKD_Docs::classify( $f['n'] ) ?: 'unbekannt';
				$types[ $t ] = ( $types[ $t ] ?? 0 ) + 1;
			}
		}
		$labels = AKD_Docs::labels() + array( 'unbekannt' => 'Art nicht erkannt' );
		echo '<div class="wrap"><h1>Kundendokumente (bexio)</h1>';
		echo '<p>Bei Bestellungen mit Erwerbsbedingung wird anhand der Dateien beim bexio-Kontakt geprüft: <strong>Ausweiskopie gültig</strong> und <strong>Waffenerwerbsschein max. 2 Jahre</strong> oder <strong>Strafregisterauszug max. 3 Monate</strong>. Das Ergebnis steht in der Bestellung (Kasten «Kundendokumente») und in der Bestellliste (Spalte «Dokumente»).</p>';
		$co = 'yes' === get_option( 'akd_checkout_upload', 'no' );
		echo '<h2 id="akd-checkout">Pflicht-Upload im Checkout</h2>';
		echo '<p>Status: <strong>' . ( $co ? 'eingeschaltet' : 'ausgeschaltet' ) . '</strong>. Eingeschaltet erscheint bei Artikeln mit Erwerbsbedingung über der Kasse der Kasten «Deine Dokumente»: hochladen, «innert 30 Tagen nachreichen» oder «bei Abholung zeigen». Bezahlte Bestellungen ohne grüne Prüfung erhalten den Status «Dokumente fehlen», bis jemand «Dokumente geprüft» setzt.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="akd_checkout_toggle"><input type="hidden" name="on" value="' . ( $co ? '' : '1' ) . '">';
		wp_nonce_field( 'akd_checkout_toggle' );
		echo '<button class="button' . ( $co ? '' : ' button-primary' ) . '">' . ( $co ? 'Pflicht-Upload ausschalten' : 'Pflicht-Upload einschalten' ) . '</button></form>';
		echo '<h2>Dateinamen in bexio</h2><ul style="list-style:disc;margin-left:20px">';
		echo '<li>Die Art wird aus dem Dateinamen erkannt: <code>Ausweis</code>, <code>ID</code>, <code>Pass</code>, <code>Identitätskarte</code>, <code>Ausländerausweis</code> · <code>WES</code>, <code>Waffenerwerbsschein</code>, <code>Sammler</code>, <code>Ausnahmebewilligung</code> (neuestes zählt) · <code>Strafregister</code> · <code>Jagdschein</code>.</li>';
		echo '<li>Ausweis: ein Datum im Namen gilt als <strong>gültig bis</strong>, z.B. <code>Ausweis bis 31.05.2031.pdf</code>. Ohne Datum: «bitte prüfen».</li>';
		echo '<li>WES und Strafregister: ein Datum im Namen gilt als <strong>Ausstelldatum</strong>, z.B. <code>WES 12.03.2025.pdf</code>. Ohne Datum zählt das Upload-Datum in bexio.</li>';
		echo '<li>Datumsformate: 31.05.2031, 2031-05-31, 20310531, 05.2031.</li></ul>';

		$script = plugins_url( 'userscript/bexio-kundendokumente.user.js', AKD_FILE );
		echo '<h2 id="akd-script">Userscript für bexio</h2>';
		echo '<p>bexio gibt die Dateien im Reiter «Dateien» beim Kontakt über die Schnittstelle nicht heraus. Darum liest das Userscript «bexio Kundendokumente» (Tampermonkey) die Dateinamen, sobald du einen Kontakt in bexio öffnest, und schickt sie hierher. Offene Bestellungen dieses Kunden werden dabei sofort neu geprüft. Unten rechts in bexio erscheint ab Skript-Version 1.1 immer ein Knopf «📄 Kundendokumente», der zeigt, dass das Skript läuft, und nach dem Senden das Ergebnis. Klick sendet von Hand, Alt+Klick zeigt die Fehlersuche.</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $script ) . '">Userscript installieren</a> <span class="description">(öffnet Tampermonkey)</span></p>';
		echo '<p>Beim ersten Mal fragt das Script nach diesem Schlüssel:</p><p><input type="text" readonly value="' . esc_attr( AKD_Bexio::key() ) . '" class="regular-text code" onclick="this.select()"></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="akd_new_key">';
		wp_nonce_field( 'akd_new_key' );
		echo '<button class="button" onclick="return confirm(\'Neuen Schlüssel erzeugen? Der alte funktioniert danach nicht mehr.\')">Neuen Schlüssel erzeugen</button></form>';
		$synced = get_option( AKD_Index::OPTION_CONTACTS, array() );
		echo '<p>' . ( is_array( $synced ) ? count( $synced ) : 0 ) . ' Kontakte aus bexio übertragen.</p>';
		$blog = get_option( 'akd_bexio_log', array() );
		if ( is_array( $blog ) && $blog ) {
			echo '<p>Letzte Übertragungen:</p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $blog as $b ) {
				printf(
					'<li>%s: Kontakt %d (Nr. %s, Adresse %s), %d Datei(en)</li>',
					esc_html( wp_date( 'd.m.Y H:i', $b['t'] ) ),
					(int) $b['c'],
					esc_html( $b['nr'] ?: '–' ),
					$b['u'] ? (int) $b['u'] : '–',
					(int) $b['n']
				);
			}
			echo '</ul>';
		}

		echo '<h2>Upload für Kunden</h2><p>Die Erinnerungs-Mail enthält einen persönlichen Upload-Link. Hochgeladene Dateien werden «Datum Art Name» benannt, an <strong>' . esc_html( AKD_Upload::inbox() ) . '</strong> (bexio-Posteingang) gesendet und nicht im Shop gespeichert. Die Prüfung zählt sie sofort.</p>';
		echo '<h2>Dateiverzeichnis (bexio-Posteingang)</h2>';
		if ( is_array( $run ) ) {
			printf(
				'<p>Letzter Lauf %s: %d Dateien in bexio, %d neu, %d Zuordnungen gelesen, %d noch offen.%s</p>',
				esc_html( wp_date( 'd.m.Y H:i', $run['time'] ) ),
				(int) $run['files'],
				(int) $run['new'],
				(int) $run['usage'],
				(int) $open,
				$run['error'] ? ' <strong style="color:#d63638">Fehler: ' . esc_html( $run['error'] ) . '</strong>' : ''
			);
		} else {
			echo '<p>Noch kein Lauf.</p>';
		}
		echo '<p>' . (int) $with . ' Dateien hängen an Kontakten, ' . (int) ( count( $index ) - $with - $open ) . ' ohne Kontakt (z.B. Rechnungen, Belege).';
		foreach ( $types as $t => $n ) {
			echo ' ' . esc_html( $labels[ $t ] ?? $t ) . ': ' . (int) $n . '.';
		}
		echo '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="akd_refresh">';
		wp_nonce_field( 'akd_refresh' );
		echo '<button class="button">Verzeichnis jetzt aktualisieren</button> <span class="description">Liest die Dateiliste und bis 300 neue Zuordnungen (sonst stündlich automatisch).</span></form>';

		$sample = get_option( AKD_Index::OPTION_RAW );
		if ( $sample ) {
			echo '<h3>Beispielantwort Zuordnung (ohne Texte)</h3><pre style="background:#fff;padding:8px;max-width:700px;overflow:auto">' . esc_html( wp_json_encode( $sample, JSON_PRETTY_PRINT ) ) . '</pre>';
		}

		self::diagnose();

		$cid = absint( $_GET['contact'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$q   = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<h2>Kunde testen</h2><form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Name, z.B. Hans Muster" class="regular-text"> <button class="button">Suchen</button></form>';
		if ( '' !== $q && ! $cid ) {
			try {
				$hits = AKD_Index::search_contacts( $q );
			} catch ( Exception $e ) {
				$hits = array();
				echo '<p style="color:#d63638">bexio-Suche fehlgeschlagen: ' . esc_html( $e->getMessage() ) . '</p>';
			}
			if ( ! $hits ) {
				echo '<p>Kein bexio-Kontakt gefunden.</p>';
			} else {
				echo '<table class="widefat striped" style="max-width:700px"><thead><tr><th>Name</th><th>Ort</th><th>Dateien</th><th></th></tr></thead><tbody>';
				foreach ( $hits as $h ) {
					$link = add_query_arg( array( 'page' => self::PAGE, 'q' => $q, 'contact' => $h['id'] ), admin_url( 'admin.php' ) );
					echo '<tr><td>' . esc_html( $h['name'] ) . '</td><td>' . esc_html( $h['ort'] ) . '</td><td>' . (int) $h['files'] . '</td><td><a class="button" href="' . esc_url( $link ) . '">Dokumente anzeigen</a> <a class="button" href="' . esc_url( add_query_arg( array( 'page' => self::PAGE, 'fq' => 'Waffenerwerbsschein', 'dcontact' => $h['id'] ), admin_url( 'admin.php' ) ) ) . '">Fehlersuche</a></td></tr>';
				}
				echo '</tbody></table>';
			}
		}
		if ( $cid ) {
			echo '<h3>Dokumente</h3>';
			$files = AKD_Index::files_for( $cid );
			$r     = AKD_Docs::evaluate( $files, time() );
			echo '<p>' . self::badge( $r['status'] ) . ' ' . count( $files ) . ' Datei(en).</p><table class="widefat striped" style="max-width:900px"><thead><tr><th>Datei</th><th>Erkannt als</th><th>Datum im Namen</th><th>Upload</th></tr></thead><tbody>'; // phpcs:ignore
			foreach ( $files as $f ) {
				$t = AKD_Docs::classify( $f['name'] );
				$d = AKD_Docs::dates( $f['name'] );
				echo '<tr><td>' . esc_html( $f['name'] ) . '</td><td>' . esc_html( $t ? $labels[ $t ] : '–' ) . '</td><td>' . esc_html( $d ? gmdate( 'd.m.Y', end( $d ) ) : '–' ) . '</td><td>' . esc_html( $f['created'] ? wp_date( 'd.m.Y', $f['created'] ) : '–' ) . '</td></tr>';
			}
			echo '</tbody></table><ul>';
			foreach ( $r['docs'] as $t => $d ) {
				echo '<li>' . esc_html( $labels[ $t ] . ': ' . $d['note'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}
}
