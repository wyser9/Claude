<?php
defined( 'ABSPATH' ) || exit;

/**
 * Prüfung je Bestellung und Erinnerungs-Mail an den Kunden.
 */
class AKD_Check {

	const META_RESULT   = '_akd_result';
	const META_REMINDED = '_akd_reminded';
	const META_COMMENT  = '_akd_bexio_comment';
	const META_BIRTH      = '_akd_birthday';
	const META_BIRTH_SENT = '_akd_birthday_sent';
	const HOOK          = 'akd_check_order';
	const TAXONOMY      = 'pa_erwerbsbedingungen';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_job' ) );
		add_action( 'bws_order_synced', array( __CLASS__, 'queue' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'queue' ), 30, 1 );
		add_action( 'woocommerce_order_status_on-hold', array( __CLASS__, 'queue' ), 30, 1 );
	}

	/**
	 * Prüfung für eine Bestellung einplanen (ein Lauf je Bestellung).
	 *
	 * @param int|WC_Order $order Bestellung.
	 */
	public static function queue( $order ) {
		$id = $order instanceof WC_Order ? $order->get_id() : (int) $order;
		if ( $id && ! wp_next_scheduled( self::HOOK, array( $id ) ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK, array( $id ) );
		}
	}

	public static function run_job( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::run( $order );
		}
	}

	/**
	 * Braucht die Bestellung Unterlagen? (mind. ein Artikel mit Erwerbsbedingung)
	 *
	 * @param WC_Order $order Bestellung.
	 * @return string[] Namen der betroffenen Artikel.
	 */
	public static function relevant_items( WC_Order $order ) {
		$tax   = apply_filters( 'akd_taxonomy', self::TAXONOMY );
		$names = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
				continue;
			}
			foreach ( array_unique( array_filter( array( (int) $item->get_product_id(), (int) $item->get_variation_id() ) ) ) as $pid ) {
				$terms = get_the_terms( $pid, $tax );
				if ( $terms && ! is_wp_error( $terms ) ) {
					$names[] = $item->get_name();
					break;
				}
			}
		}
		return $names;
	}

	/**
	 * Offene Bestellstatus (mit wc-Präfix), deren Dokumente nach einer Übertragung oder einem Upload neu geprüft werden.
	 * Filter akd_open_order_statuses (ohne Präfix), z. B. für «Beim Lieferanten bestellt» (lief-bestellt).
	 *
	 * @return string[]
	 */
	public static function open_statuses() {
		$list = (array) apply_filters( 'akd_open_order_statuses', array( 'pending', 'processing', 'on-hold', 'lief-bestellt' ) );
		return array_values( array_unique( array_map( function ( $s ) { return 'wc-' . preg_replace( '/^wc-/', '', (string) $s ); }, $list ) ) );
	}

	/** bexio-Kontakt der Bestellung (vom bexio-Sync gesetzt). */
	public static function contact_id( WC_Order $order ) {
		$id = (int) $order->get_meta( '_bws_contact_id' );
		if ( ! $id && $order->get_customer_id() ) {
			$id = (int) get_user_meta( $order->get_customer_id(), '_bws_contact_id', true );
		}
		return $id;
	}

	/**
	 * Prüft die Bestellung und speichert das Ergebnis.
	 *
	 * @param WC_Order $order Bestellung.
	 * @param bool     $force Auch ohne Erwerbsbedingung prüfen.
	 * @return array|null Ergebnis oder null, wenn keine Prüfung nötig.
	 */
	public static function run( WC_Order $order, $force = false ) {
		$items = self::relevant_items( $order );
		if ( ! $items && ! $force ) {
			return null;
		}
		$contact = self::contact_id( $order );
		$old     = $order->get_meta( self::META_RESULT );
		$result  = array(
			'time'    => time(),
			'contact' => $contact,
			'items'   => $items,
		);

		$files = array();
		if ( $contact ) {
			$run = get_option( AKD_Index::OPTION_RUN );
			if ( ! is_array( $run ) || empty( $run['time'] ) || time() - $run['time'] > 10 * MINUTE_IN_SECONDS ) {
				AKD_Index::refresh( 40 );
			}
			$files = AKD_Index::files_for( $contact );
		}
		// Uploads der Bestellung und des Kundenkontos dazunehmen.
		$known = wp_list_pluck( $files, 'name' );
		$extra = array_merge( (array) $order->get_meta( AKD_Upload::META_UPLOADS ), AKD_Upload::names_for_user( $order->get_customer_id() ) );
		foreach ( $extra as $up ) {
			if ( $up && ! in_array( $up, $known, true ) ) {
				$files[] = array( 'id' => 0, 'name' => $up, 'created' => 0 );
				$known[] = $up;
			}
		}

		if ( ! $contact && ! $files ) {
			$result += array(
				'status'  => 'warten',
				'note'    => 'Noch kein bexio-Kontakt (Bestellung noch nicht an bexio übertragen).',
				'docs'    => array(),
				'missing' => array(),
			);
		} else {
			$result += AKD_Docs::evaluate( $files, time(), self::is_ammo( $order ), AKD_Checkout::need( AKD_Checkout::order_requirements( $order ) ) );
			$result['files'] = count( $files );
			if ( $contact && ! $files && ! AKD_Index::contact_files( $contact ) ) {
				$result['status'] = 'pruefen';
				$result['note']   = 'Die Dateien dieses Kunden wurden noch nie aus bexio übertragen: Kontakt in bexio einmal öffnen (Userscript «bexio Kundendokumente»), die Prüfung läuft danach automatisch.';
			}
		}

		// Geburtsdatum aus dem Ausweis-Upload: Mindestalter 18 und Eintrag im bexio-Kontakt.
		$birth = (string) $order->get_meta( self::META_BIRTH );
		if ( ! $birth && $order->get_customer_id() ) {
			$birth = (string) get_user_meta( $order->get_customer_id(), self::META_BIRTH, true );
		}
		if ( $birth && ! empty( $result['docs'] ) ) {
			$result['birthday'] = $birth;
			$age = (int) ( new DateTime( $birth ) )->diff( new DateTime( 'today' ) )->y;
			$result['age'] = $age;
			if ( $age < 18 ) {
				$result['status']    = 'fehlt';
				$result['missing'][] = 'Erwerb erst ab 18 Jahren möglich';
				$result['note']      = trim( ( $result['note'] ?? '' ) . ' Kunde ist laut Geburtsdatum ' . $age . ' Jahre alt (unter 18).' );
			}
			if ( $contact && $order->get_meta( self::META_BIRTH_SENT ) !== $birth ) {
				$state = AKD_Upload::bexio_birthday( $contact, $birth );
				if ( 'error' !== $state ) {
					$order->update_meta_data( self::META_BIRTH_SENT, $birth );
					if ( $order->get_customer_id() ) {
						update_user_meta( $order->get_customer_id(), self::META_BIRTH_SENT, $birth );
					}
				}
				$bn = AKD_Upload::birthday_note( $state, $birth );
				if ( $bn ) {
					$order->add_order_note( $bn );
				}
			}
		}

		// Von Hand geprüft (Status «Dokumente geprüft», 1.9.0): bleibt grün.
		$checked = $order->get_meta( '_akd_checked' );
		if ( is_array( $checked ) && ! empty( $checked['time'] ) ) { // 1.9.1 (Ivo N1): auch ohne bexio-Kontakt grün.
			$result['status']  = 'ok';
			$result['checked'] = $checked;
			$result['note']    = trim( ( $result['note'] ?? '' ) . ' Von Hand geprüft durch ' . ( $checked['user'] ?? '' ) . ' am ' . wp_date( 'd.m.Y', (int) $checked['time'] ) . '.' );
		}

		$order->update_meta_data( self::META_RESULT, $result );
		$order->save();

		if ( 'warten' !== $result['status'] && ( ! is_array( $old ) || ( $old['status'] ?? '' ) !== $result['status'] ) ) {
			$order->add_order_note( self::note_text( $result ) );
		}
		if ( 'ok' === $result['status'] ) {
			self::bexio_comment( $order, $result );
		}
		return $result;
	}

	/** Text für den Kommentar im bexio-Auftrag. */
	public static function comment_text( array $r ) {
		// 1.9.7 (Ivo H15): nach der Handprüfung keine Kopien aufzählen und nicht «automatisch geprüft» schreiben.
		if ( ! empty( $r['checked']['time'] ) ) {
			return 'Kundendokumente von Hand geprüft durch ' . ( $r['checked']['user'] ?? '' ) . ' am ' . wp_date( 'd.m.Y H:i', (int) $r['checked']['time'] ) . '.';
		}
		$a     = $r['docs'][ AKD_Docs::AUSWEIS ];
		$parts = array( ! empty( $a['until'] ) ? 'Ausweiskopie gültig bis ' . gmdate( 'd.m.Y', $a['until'] ) . ' (' . ( $a['name'] ?? '' ) . ')' : 'Ausweiskopie von Hand geprüft' );
		foreach ( array( AKD_Docs::WES => 'Waffenerwerbsschein', AKD_Docs::AUSNAHME => 'Ausnahmebewilligung', AKD_Docs::STRAF => 'Strafregisterauszug' ) as $t => $label ) {
			$d = $r['docs'][ $t ] ?? array( 'status' => '' );
			if ( AKD_Docs::OK === $d['status'] ) {
				$parts[] = sprintf( '%s vom %s%s, gültig bis %s (%s)', $label, gmdate( 'd.m.Y', $d['date'] ), 'Upload-Datum' === $d['date_source'] ? ' (Upload-Datum)' : '', gmdate( 'd.m.Y', $d['until'] ), $d['name'] );
			}
		}
		return 'Kundendokumente vorhanden (automatisch geprüft ' . wp_date( 'd.m.Y H:i' ) . '): ' . implode( '; ', $parts ) . '.';
	}

	/**
	 * Einmal je Bestellung einen internen Kommentar in den bexio-Auftrag schreiben, wenn alles vorhanden ist.
	 *
	 * @param WC_Order $order Bestellung.
	 * @param array    $r     Ergebnis.
	 */
	public static function bexio_comment( WC_Order $order, array $r ) {
		if ( $order->get_meta( self::META_COMMENT ) || ! $order->get_meta( '_bws_order_id' ) || ! is_callable( array( 'BWS_Order_Events', 'comment' ) ) ) {
			return;
		}
		$text = self::comment_text( $r );
		try {
			BWS_Order_Events::comment( $order, $text );
			$order->update_meta_data( self::META_COMMENT, time() );
			$order->save();
			$order->add_order_note( 'Kommentar im bexio-Auftrag ' . $order->get_meta( '_bws_order_nr' ) . ' eingetragen: ' . $text );
		} catch ( Exception $e ) {
			akd_log( 'error', sprintf( 'Bestellung #%s: bexio-Kommentar fehlgeschlagen: %s', $order->get_order_number(), $e->getMessage() ) );
			$order->add_order_note( 'Kommentar «Dokumente vorhanden» im bexio-Auftrag fehlgeschlagen: ' . $e->getMessage() . ' (wird bei der nächsten Prüfung erneut versucht).' );
		}
	}

	/** Kurztext für die Bestellnotiz. */
	public static function note_text( array $r ) {
		$head = array(
			'ok'      => 'Kundendokumente vollständig',
			'pruefen' => 'Kundendokumente bitte von Hand prüfen',
			'fehlt'   => 'Kundendokumente fehlen',
			'warten'  => 'Kundendokumente noch nicht geprüft',
		);
		$text = ( $head[ $r['status'] ] ?? $r['status'] ) . '.';
		if ( ! empty( $r['docs'] ) ) {
			$labels = AKD_Docs::labels();
			$parts  = array();
			foreach ( array( AKD_Docs::AUSWEIS, AKD_Docs::WES, AKD_Docs::AUSNAHME, AKD_Docs::STRAF, AKD_Docs::JAGD, AKD_Docs::DIENST, AKD_Docs::EFP ) as $t ) {
				if ( ! isset( $r['docs'][ $t ] ) ) {
					continue;
				}
				if ( in_array( $t, array( AKD_Docs::JAGD, AKD_Docs::DIENST, AKD_Docs::EFP ), true ) && AKD_Docs::FEHLT === $r['docs'][ $t ]['status'] && empty( $r['docs'][ $t ]['name'] ) ) {
					continue; // nur nennen, wenn vorhanden (Ivo H5).
				}
				$parts[] = $labels[ $t ] . ': ' . $r['docs'][ $t ]['note'];
			}
			$text .= ' ' . implode( '; ', $parts ) . '.';
		}
		if ( ! empty( $r['note'] ) ) {
			$text .= ' ' . $r['note'];
		}
		return $text;
	}

	/**
	 * Nur Munition bestellt? Alle Artikel mit Erwerbsbedingung haben eine Bedingung, die auch
	 * Jagdschein oder Polizeiausweis erlaubt (Munitions-Bedingung im Shop, z. B. «WES, Jagdschein,
	 * Strafregisterauszug oder Polizeiausweis (eines davon, ab 18)»).
	 *
	 * @param WC_Order $order Bestellung.
	 * @return bool
	 */
	public static function is_ammo( WC_Order $order ) {
		$tax   = apply_filters( 'akd_taxonomy', self::TAXONOMY );
		$found = false;
		foreach ( $order->get_items() as $item ) {
			if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
				continue;
			}
			$names = array();
			foreach ( array_unique( array_filter( array( (int) $item->get_product_id(), (int) $item->get_variation_id() ) ) ) as $pid ) {
				$terms = get_the_terms( $pid, $tax );
				if ( $terms && ! is_wp_error( $terms ) ) {
					foreach ( $terms as $t ) {
						$names[] = $t->name;
					}
				}
			}
			if ( ! $names ) {
				continue; // Artikel ohne Erwerbsbedingung.
			}
			if ( ! preg_match( '/jagdschein|polizei|munition/i', implode( ' ', $names ) ) ) {
				return false; // Waffe oder anderer bewilligungspflichtiger Artikel.
			}
			$found = true;
		}
		return (bool) apply_filters( 'akd_is_ammo', $found, $order );
	}

	/** Vorschlag für die Erinnerungs-Mail. */
	public static function reminder_text( WC_Order $order, array $r ) {
		if ( self::is_ammo( $order ) ) {
			return self::ammo_text( $order, $r );
		}
		$name    = trim( $order->get_billing_first_name() );
		$missing = $r['missing'] ?? array();
		$need    = AKD_Checkout::need( AKD_Checkout::order_requirements( $order ) );
		$checking = false;
		if ( ! $missing ) {
			// 1.9.7 (Ivo H11): keine feste Standardliste mehr. Ohne Prüfergebnis: was diese Bestellung verlangt;
			// mit Ergebnis «prüfen» und nichts fehlt: nur Hinweis, dass wir prüfen.
			if ( empty( $r['docs'] ) ) {
				$missing = AKD_Docs::evaluate( array(), time(), false, $need )['missing'];
			} else {
				$checking = true;
			}
		}
		// 1.9.5 (Pascal 22.12.): Bei Waffen kommt der Waffenerwerbsschein im Original, nicht als Upload.
		$post = AKD_Checkout::order_wes_post( $order );
		if ( $post ) {
			$keep = array();
			foreach ( $missing as $m ) {
				if ( false === stripos( $m, 'Waffenerwerbsschein' ) ) {
					$keep[] = $m;
				}
			}
			$groups = array();
			foreach ( $order->get_items() as $item ) {
				if ( is_callable( array( $item, 'get_product_id' ) ) ) {
					$groups[] = array_values( array_filter( array( (int) $item->get_product_id(), (int) $item->get_variation_id() ) ) );
				}
			}
			$has_ausn = (bool) array_filter( $keep, function ( $m ) { return false !== stripos( $m, 'Ausnahmebewilligung' ); } );
			$ausn_ok  = isset( $r['docs'][ AKD_Docs::AUSNAHME ]['status'] ) && AKD_Docs::FEHLT !== $r['docs'][ AKD_Docs::AUSNAHME ]['status'];
			if ( ! $has_ausn && ! $ausn_ok && isset( AKD_Checkout::requirements( $groups )['groups']['nachweis'] ) ) {
				$keep[] = 'eine Kopie deiner Ausnahmebewilligung (nicht älter als 2 Jahre)';
			}
			$missing = $keep;
		}
		$lines   = array();
		$lines[] = 'Hallo' . ( $name ? ' ' . $name : '' );
		$lines[] = '';
		$lines[] = sprintf( 'Vielen Dank für deine Bestellung %s bei Armatum.', $order->get_order_number() );
		if ( $checking && ! $post ) {
			$lines[] = ! empty( $need['ausnahme'] )
				? 'Deine Unterlagen liegen uns vor. Wir prüfen noch, ob deine Ausnahmebewilligung für genau diese Waffe gilt, und melden uns, falls etwas fehlt.'
				: 'Deine Unterlagen liegen uns vor. Wir prüfen sie noch von Hand und melden uns, falls etwas fehlt.';
			$lines[] = '';
			$lines[] = 'Freundliche Grüsse';
			$lines[] = 'Armatum GmbH';
			return implode( "\n", $lines );
		}
		$lines[] = 'Damit wir sie ausliefern dürfen, brauchen wir von dir noch:';
		foreach ( $missing as $m ) {
			$lines[] = '- ' . $m;
		}
		if ( $post ) {
			$lines[] = '- den Waffenerwerbsschein im Original';
			$lines[] = '';
			$lines[] = AKD_Checkout::wes_post_text();
		}
		$lines[] = '';
		if ( $missing ) {
			$lines[] = 'Am einfachsten lädst du ' . ( $post ? 'die Kopien' : 'die Unterlagen' ) . ' hier hoch (Foto oder PDF):';
			$lines[] = AKD_Upload::url( $order );
			$lines[] = '';
			$lines[] = 'Du kannst sie auch als Antwort auf diese E-Mail schicken. Sobald alles bei uns ist, geht deine Bestellung raus.';
		} else {
			$lines[] = 'Sobald der Waffenerwerbsschein bei uns ist, geht deine Bestellung raus.';
		}
		$lines[] = '';
		$lines[] = 'Freundliche Grüsse';
		$lines[] = 'Armatum GmbH';
		return implode( "\n", $lines );
	}

	/**
	 * Standard-Mail für fehlende Unterlagen beim Munitionskauf (Pascal 30.11.).
	 *
	 * @param WC_Order $order Bestellung.
	 * @param array    $r     Prüfergebnis.
	 * @return string
	 */
	public static function ammo_text( WC_Order $order, array $r ) {
		$name    = trim( $order->get_billing_first_name() );
		$docs    = $r['docs'] ?? array();
		$known   = ! empty( $r['status'] ) && 'warten' !== $r['status'];
		$need_id = ! $known || 'ok' !== ( $docs[ AKD_Docs::AUSWEIS ]['status'] ?? '' );
		$need_pr = ! $known || ! array_filter(
			array( AKD_Docs::WES, AKD_Docs::AUSNAHME, AKD_Docs::STRAF, AKD_Docs::JAGD, AKD_Docs::DIENST, AKD_Docs::EFP ),
			function ( $k ) use ( $docs ) {
				return in_array( $docs[ $k ]['status'] ?? '', array( 'ok', 'pruefen' ), true );
			}
		);
		$expired = isset( $docs[ AKD_Docs::AUSWEIS ]['until'] ) && $need_id;
		$young   = in_array( 'Erwerb erst ab 18 Jahren möglich', $r['missing'] ?? array(), true );

		$l   = array();
		$l[] = 'Hallo' . ( $name ? ' ' . $name : '' );
		$l[] = '';
		$l[] = sprintf( 'Vielen Dank für deine Bestellung %s bei Armatum.', $order->get_order_number() );
		$l[] = 'Munition dürfen wir nach dem Waffengesetz nur abgeben, wenn uns deine Unterlagen vorliegen. Bei uns fehlt noch:';
		$l[] = '';
		if ( $need_id ) {
			$l[] = $expired
				? '- eine Kopie deines gültigen Ausweises (die Kopie, die wir haben, ist abgelaufen)'
				: '- eine Kopie deines gültigen Ausweises (Pass, Identitätskarte oder Ausländerausweis, Vorder- und Rückseite)';
		}
		if ( $need_pr ) {
			$l[] = ( $need_id ? '- und ' : '- ' ) . 'eines der folgenden Dokumente:';
			$l[] = '  - Waffenerwerbsschein oder Ausnahmebewilligung, nicht älter als 2 Jahre (der Waffenerwerbsschein darf leer sein)';
			$l[] = '  - Strafregisterauszug, nicht älter als 3 Monate (online bestellen unter www.strafregister.admin.ch)';
			$l[] = '  - gültiger Jagdschein (Jagdpass)';
			$l[] = '  - gültiger Dienstausweis der Polizei (Bund, Kanton, Gemeinde) oder des BAZG (ohne Ablaufdatum genügt die sichtbare Dienstausweisnummer)';
			$l[] = '  - gültiger Europäischer Feuerwaffenpass (für die Kaliber der darin eingetragenen Waffen)';
		}
		if ( ! $need_id && ! $need_pr ) {
			foreach ( $r['missing'] ?? array() as $m ) {
				$l[] = '- ' . $m;
			}
		}
		$l[] = '';
		$l[] = $young ? 'Bitte beachte: Munition dürfen wir erst ab 18 Jahren abgeben.' : 'Munition geben wir nur an Personen ab 18 Jahren ab.';
		$l[] = '';
		$l[] = 'Am einfachsten lädst du die Unterlagen hier hoch (Foto oder PDF genügt):';
		$l[] = AKD_Upload::url( $order );
		$l[] = '';
		$l[] = 'Du kannst sie auch als Antwort auf diese E-Mail schicken. Wir legen sie bei deinen Kundendaten ab, damit du sie beim nächsten Kauf nicht nochmals schicken musst, solange sie gültig sind.';
		$l[] = 'Sobald die Unterlagen bei uns sind, geht deine Bestellung raus.';
		$l[] = '';
		$l[] = 'Freundliche Grüsse';
		$l[] = 'Armatum GmbH';
		return implode( "\n", $l );
	}

	/**
	 * Erinnerungs-Mail über den WooCommerce-Mailer senden (Absender = Shop-Absender).
	 *
	 * @param WC_Order $order Bestellung.
	 * @param string   $text  Text.
	 * @return bool
	 */
	public static function send_reminder( WC_Order $order, $text ) {
		$to = $order->get_billing_email();
		if ( ! $to || ! is_email( $to ) ) {
			return false;
		}
		$subject = self::is_ammo( $order )
			? sprintf( 'Bestellung %s: Unterlagen für deinen Munitionskauf', $order->get_order_number() )
			: sprintf( 'Bestellung %s: Unterlagen für den Waffen- und Munitionskauf', $order->get_order_number() );
		$mailer  = WC()->mailer();
		$body    = $mailer->wrap_message( 'Unterlagen für deine Bestellung', wpautop( make_clickable( esc_html( $text ) ) ) );
		$sent    = $mailer->send( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		if ( $sent ) {
			$order->update_meta_data( self::META_REMINDED, time() );
			$order->save();
			$order->add_order_note( 'Erinnerung Kundendokumente an ' . $to . ' gesendet:' . "\n" . $text );
		}
		return (bool) $sent;
	}
}
