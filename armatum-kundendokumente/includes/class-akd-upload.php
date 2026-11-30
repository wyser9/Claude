<?php
defined( 'ABSPATH' ) || exit;

/**
 * Upload-Seite für Kunden: Ausweis, WES, Ausnahmebewilligung, Strafregisterauszug, Jagdschein hochladen.
 *
 * Die Datei wird nicht im Shop gespeichert: Sie wird umbenannt («Datum Art Name.ext»), per E-Mail an den
 * bexio-Posteingang geschickt (Pascal ordnet sie dort dem Kontakt zu) und danach gelöscht. Der Shop merkt sich
 * nur den Dateinamen, damit die Prüfung sofort weiss, was vorliegt.
 */
class AKD_Upload {

	const META_TOKEN   = '_akd_upload_token';
	const META_UPLOADS = '_akd_uploads';
	const OPT_UPLOADS  = 'akd_uploads';
	const OPT_INBOX    = 'akd_bexio_inbox';
	const DEFAULT_INBOX = 'upload.Armatum@bexiofiles.com';
	const MAX_BYTES    = 12582912; // 12 MB (bexio nimmt max. 14 MB)

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ) );
	}

	/** Dokumentarten für das Formular: Schlüssel => [Bezeichnung im Dateinamen, Anzeige, Datumsfrage]. */
	public static function types() {
		return array(
			'ausweis'      => array( 'Ausweis', 'Pass oder Identitätskarte', 'gültig bis' ),
			'auslaender'   => array( 'Ausländerausweis', 'Ausländerausweis', 'gültig bis' ),
			'wes'          => array( 'Waffenerwerbsschein', 'Waffenerwerbsschein', 'ausgestellt am' ),
			'ausnahme'     => array( 'Ausnahmebewilligung', 'Ausnahmebewilligung (z.B. Sammler, Sportschütze)', 'ausgestellt am' ),
			'strafregister' => array( 'Strafregisterauszug', 'Strafregisterauszug', 'ausgestellt am' ),
			'jagd'         => array( 'Jagdschein', 'Jagdschein / Jagdpass', 'ausgestellt am' ),
		);
	}

	public static function inbox() {
		$a = get_option( self::OPT_INBOX );
		return is_email( $a ) ? $a : self::DEFAULT_INBOX;
	}

	/** Persönlicher Upload-Link zur Bestellung. */
	public static function url( WC_Order $order ) {
		$token = (string) $order->get_meta( self::META_TOKEN );
		if ( ! $token ) {
			$token = wp_generate_password( 24, false );
			$order->update_meta_data( self::META_TOKEN, $token );
			$order->save();
		}
		return add_query_arg( array( 'akd_upload' => $order->get_id(), 't' => $token ), home_url( '/' ) );
	}

	/** Hochgeladene Dateinamen eines Kontakts. */
	public static function names_for_contact( $contact ) {
		$all = get_option( self::OPT_UPLOADS, array() );
		return is_array( $all ) && isset( $all[ (int) $contact ] ) ? $all[ (int) $contact ] : array();
	}

	/** Dateiname merken (beim Kontakt, sonst nur bei der Bestellung). */
	public static function remember( WC_Order $order, $name ) {
		$list   = (array) $order->get_meta( self::META_UPLOADS );
		$list[] = $name;
		$order->update_meta_data( self::META_UPLOADS, array_values( array_filter( $list ) ) );
		$order->save();
		$contact = AKD_Check::contact_id( $order );
		if ( $contact ) {
			$all               = get_option( self::OPT_UPLOADS, array() );
			$all               = is_array( $all ) ? $all : array();
			$all[ $contact ]   = array_values( array_unique( array_merge( $all[ $contact ] ?? array(), array( $name ) ) ) );
			update_option( self::OPT_UPLOADS, $all, false );
		}
	}

	/**
	 * Dateiname nach Pascals Schema: «31.05.2031 Ausweis Roy Hilfiker.pdf».
	 *
	 * @param string $type Art (Schlüssel aus types()).
	 * @param int    $date Zeitstempel.
	 * @param string $who  Name des Kunden.
	 * @param string $ext  Endung.
	 */
	public static function file_name( $type, $date, $who, $ext ) {
		$types = self::types();
		$who   = preg_replace( '/[^\p{L}\p{N} .\-]/u', '', (string) $who );
		return trim( gmdate( 'd.m.Y', $date ) . ' ' . $types[ $type ][0] . ' ' . trim( $who ) ) . '.' . strtolower( $ext );
	}

	/** Dokumente (Dateinamen) eines Kundenkontos. */
	public static function names_for_user( $user_id ) {
		$l = $user_id ? get_user_meta( (int) $user_id, self::META_UPLOADS, true ) : array();
		return is_array( $l ) ? array_values( array_filter( $l ) ) : array();
	}

	/** Dateiname beim Kundenkonto und beim bexio-Kontakt merken. */
	public static function remember_for_user( $user_id, $name ) {
		$list = self::names_for_user( $user_id );
		$list[] = $name;
		update_user_meta( (int) $user_id, self::META_UPLOADS, array_values( array_unique( $list ) ) );
		$contact = (int) get_user_meta( (int) $user_id, '_bws_contact_id', true );
		if ( $contact ) {
			$all             = get_option( self::OPT_UPLOADS, array() );
			$all             = is_array( $all ) ? $all : array();
			$all[ $contact ] = array_values( array_unique( array_merge( $all[ $contact ] ?? array(), array( $name ) ) ) );
			update_option( self::OPT_UPLOADS, $all, false );
		}
	}

	/**
	 * Prüft und versendet ein Dokument an den bexio-Posteingang.
	 *
	 * @param string $type Art.
	 * @param string $date Datum TT.MM.JJJJ.
	 * @param array  $file Eintrag aus $_FILES.
	 * @param array  $who  name, email, ref (Bestellung/Konto als Text), contact (bexio-ID).
	 * @return array [ok, Meldung, Dateiname]
	 */
	public static function send_doc( $type, $date, array $file, array $who, $birth = '' ) {
		$types = self::types();
		if ( ! isset( $types[ $type ] ) ) {
			return array( false, 'Bitte die Art des Dokuments wählen.', '' );
		}
		$ts = AKD_Docs::dates( trim( (string) $date ) . '.txt' ); // Endung anhängen, sonst gilt «.2030» als Dateiendung.
		if ( ! $ts ) {
			return array( false, 'Bitte das Datum angeben (' . $types[ $type ][2] . ', z.B. 31.05.2031).', '' );
		}
		$ts  = end( $ts );
		$bts = 0;
		if ( 'gültig bis' === $types[ $type ][2] ) {
			$b = AKD_Docs::dates( trim( (string) $birth ) . '.txt' );
			if ( ! $b ) {
				return array( false, 'Bitte dein Geburtsdatum angeben (TT.MM.JJJJ).', '' );
			}
			$bts = end( $b );
			if ( $bts > time() || $bts < gmmktime( 0, 0, 0, 1, 1, 1900 ) ) {
				return array( false, 'Das Geburtsdatum stimmt nicht. Bitte prüfen.', '' );
			}
		}
		if ( 'gültig bis' === $types[ $type ][2] && $ts < time() - DAY_IN_SECONDS ) {
			return array( false, 'Der Ausweis ist abgelaufen. Bitte einen gültigen Ausweis hochladen.', '' );
		}
		if ( 'ausgestellt am' === $types[ $type ][2] && $ts > time() + DAY_IN_SECONDS ) {
			return array( false, 'Das Ausstelldatum liegt in der Zukunft. Bitte prüfen.', '' );
		}
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! akd_is_uploaded_file( $file['tmp_name'] ) ) {
			return array( false, 'Die Datei ist nicht angekommen. Bitte nochmals versuchen.', '' );
		}
		if ( (int) $file['size'] > self::MAX_BYTES ) {
			return array( false, 'Die Datei ist zu gross (max. 12 MB).', '' );
		}
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], array( 'pdf' => 'application/pdf', 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'heic' => 'image/heic' ) );
		if ( empty( $check['ext'] ) ) {
			return array( false, 'Bitte ein PDF oder Foto (JPG, PNG, HEIC) hochladen.', '' );
		}

		$name = self::file_name( $type, $ts, $who['name'], $check['ext'] );
		$dir  = trailingslashit( get_temp_dir() ) . 'akd-' . wp_generate_password( 12, false );
		wp_mkdir_p( $dir );
		$path = $dir . '/' . $name;
		$sent = false;
		if ( @copy( $file['tmp_name'], $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$subject = sprintf( 'Kundendokument %s – %s – %s', $types[ $type ][0], $who['ref'], $who['name'] );
			$body    = sprintf(
				"Neues Kundendokument aus dem Shop.\n\nArt: %s\n%s: %s%s\nKunde: %s, %s\n%s%s\n\nBitte in bexio dem Kontakt zuordnen.\n",
				$types[ $type ][1],
				ucfirst( $types[ $type ][2] ),
				gmdate( 'd.m.Y', $ts ),
				$bts ? "\nGeburtsdatum: " . gmdate( 'd.m.Y', $bts ) : '',
				$who['name'],
				$who['email'],
				$who['ref'],
				! empty( $who['contact'] ) ? ' (bexio-Kontakt-ID ' . (int) $who['contact'] . ')' : ''
			);
			$sent = wp_mail( self::inbox(), $subject, $body, array(), array( $path ) );
		}
		@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		@rmdir( $dir );   // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $sent ) {
			akd_log( 'error', sprintf( '%s: Kundendokument konnte nicht an bexio gesendet werden.', $who['ref'] ) );
			return array( false, 'Das Dokument konnte gerade nicht übermittelt werden. Bitte später nochmals versuchen oder per E-Mail schicken.', '' );
		}
		return array( true, $types[ $type ][1] . ' erhalten, vielen Dank.', $name, $bts ? gmdate( 'Y-m-d', $bts ) : '' );
	}

	/**
	 * Geburtsdatum im bexio-Kontakt eintragen, wenn dort noch keines steht (Pascal 30.11.2026).
	 * Ein abweichendes Datum in bexio wird nicht überschrieben, nur gemeldet.
	 *
	 * @param int    $contact bexio-Kontakt-ID.
	 * @param string $ymd     Geburtsdatum JJJJ-MM-TT.
	 * @return string set|same|different|error
	 */
	public static function bexio_birthday( $contact, $ymd ) {
		if ( ! $contact || ! $ymd || ! class_exists( 'BWS_Client' ) ) {
			return 'error';
		}
		try {
			$c   = BWS_Client::instance()->get( '2.0/contact/' . (int) $contact );
			$old = substr( (string) ( $c['birthday'] ?? '' ), 0, 10 );
			if ( $old === $ymd ) {
				return 'same';
			}
			if ( '' !== $old && '0000-00-00' !== $old ) {
				akd_log( 'warning', sprintf( 'bexio-Kontakt %d: Geburtsdatum %s in bexio weicht vom Ausweis-Upload (%s) ab, nicht überschrieben.', $contact, $old, $ymd ) );
				return 'different';
			}
			$base = array_filter( array_intersect_key( (array) $c, array_flip( array( 'contact_type_id', 'name_1', 'name_2', 'user_id', 'owner_id' ) ) ), function ( $v ) { return null !== $v && '' !== $v; } );
			BWS_Client::instance()->post( '2.0/contact/' . (int) $contact, $base + array( 'birthday' => $ymd ) );
			akd_log( 'info', sprintf( 'bexio-Kontakt %d: Geburtsdatum %s eingetragen.', $contact, $ymd ) );
			return 'set';
		} catch ( Exception $e ) {
			akd_log( 'error', sprintf( 'bexio-Kontakt %d: Geburtsdatum nicht eingetragen: %s', $contact, $e->getMessage() ) );
			return 'error';
		}
	}

	/** Text für die Bestellnotiz zum Geburtsdatum. */
	public static function birthday_note( $state, $ymd ) {
		$d = gmdate( 'd.m.Y', strtotime( $ymd ) );
		$m = array(
			'set'       => 'Geburtsdatum ' . $d . ' im bexio-Kontakt eingetragen.',
			'same'      => '',
			'different' => 'Achtung: Geburtsdatum laut Kunde ' . $d . ' weicht vom bexio-Kontakt ab (nicht überschrieben).',
			'error'     => 'Geburtsdatum ' . $d . ' konnte nicht in bexio eingetragen werden (wird bei der nächsten Prüfung erneut versucht).',
		);
		return $m[ $state ] ?? '';
	}

	/**
	 * Upload über den Link einer Bestellung.
	 *
	 * @return array [ok, Meldung]
	 */
	public static function process( WC_Order $order, $type, $date, array $file, $birth = '' ) {
		$res = self::send_doc(
			$type,
			$date,
			$file,
			array(
				'name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'email'   => $order->get_billing_email(),
				'ref'     => 'Bestellung ' . $order->get_order_number(),
				'contact' => AKD_Check::contact_id( $order ),
			),
			$birth
		);
		if ( ! $res[0] ) {
			return array( false, $res[1] );
		}
		self::remember( $order, $res[2] );
		if ( $order->get_customer_id() ) {
			self::remember_for_user( $order->get_customer_id(), $res[2] );
		}
		if ( ! empty( $res[3] ) ) {
			$order->update_meta_data( AKD_Check::META_BIRTH, $res[3] );
			$order->delete_meta_data( AKD_Check::META_BIRTH_SENT );
			$order->save();
			if ( $order->get_customer_id() ) {
				update_user_meta( $order->get_customer_id(), AKD_Check::META_BIRTH, $res[3] );
			}
		}
		$order->add_order_note( 'Kunde hat «' . $res[2] . '» hochgeladen, an den bexio-Posteingang (' . self::inbox() . ') gesendet. Bitte in bexio dem Kontakt zuordnen.' );
		AKD_Check::run( wc_get_order( $order->get_id() ), true );
		return array( true, $res[1] );
	}

	/**
	 * Upload im Kundenkonto («Mein Konto → Meine Dokumente»).
	 *
	 * @return array [ok, Meldung]
	 */
	public static function process_user( $user_id, $type, $date, array $file, $birth = '' ) {
		$c   = new WC_Customer( (int) $user_id );
		$res = self::send_doc(
			$type,
			$date,
			$file,
			array(
				'name'    => trim( $c->get_billing_first_name() . ' ' . $c->get_billing_last_name() ) ?: $c->get_display_name(),
				'email'   => $c->get_billing_email() ?: $c->get_email(),
				'ref'     => 'Kundenkonto ' . (int) $user_id,
				'contact' => (int) get_user_meta( (int) $user_id, '_bws_contact_id', true ),
			),
			$birth
		);
		if ( ! $res[0] ) {
			return array( false, $res[1] );
		}
		self::remember_for_user( $user_id, $res[2] );
		if ( ! empty( $res[3] ) ) {
			update_user_meta( (int) $user_id, AKD_Check::META_BIRTH, $res[3] );
			$contact = (int) get_user_meta( (int) $user_id, '_bws_contact_id', true );
			if ( $contact && 'error' !== self::bexio_birthday( $contact, $res[3] ) ) {
				update_user_meta( (int) $user_id, AKD_Check::META_BIRTH_SENT, $res[3] );
			}
		}
		akd_log( 'info', sprintf( 'Kundenkonto %d: «%s» hochgeladen und an bexio gesendet.', $user_id, $res[2] ) );
		// Offene Bestellungen dieses Kunden neu prüfen.
		foreach ( wc_get_orders( array( 'customer_id' => (int) $user_id, 'status' => array( 'wc-pending', 'wc-processing', 'wc-on-hold' ), 'limit' => 10 ) ) as $o ) {
			$o->add_order_note( 'Kunde hat im Kundenkonto «' . $res[2] . '» hochgeladen (an bexio-Posteingang gesendet).' );
			AKD_Check::run( $o );
		}
		return array( true, $res[1] );
	}

	/** Upload-Seite ausgeben, wenn ?akd_upload=ID&t=TOKEN aufgerufen wird. */
	public static function maybe_render() {
		if ( empty( $_GET['akd_upload'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$order = wc_get_order( absint( $_GET['akd_upload'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$token = sanitize_text_field( wp_unslash( $_GET['t'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! $order || ! $token || ! hash_equals( (string) $order->get_meta( self::META_TOKEN ), $token ) ) {
			status_header( 404 );
			self::page( 'Link ungültig', '<p>Dieser Link ist nicht (mehr) gültig. Bitte melde dich bei uns: <a href="mailto:' . esc_attr( get_option( 'woocommerce_email_from_address' ) ) . '">' . esc_html( get_option( 'woocommerce_email_from_address' ) ) . '</a>.</p>' );
		}
		$msgs = array();
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['akd_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['akd_nonce'] ) ), 'akd_upload_' . $order->get_id() ) ) {
			foreach ( self::posted_docs() as $d ) {
				$msgs[] = self::process( $order, $d[0], $d[1], $d[2], $d[3] );
			}
			if ( ! $msgs ) {
				$msgs[] = array( false, 'Bitte mindestens eine Datei wählen.' );
			}
			$order = wc_get_order( $order->get_id() );
		}
		self::page( 'Unterlagen hochladen', self::form( $order, $msgs ) );
	}

	private static function form( WC_Order $order, array $msgs ) {
		$r       = $order->get_meta( AKD_Check::META_RESULT );
		$missing = is_array( $r ) && ! empty( $r['missing'] ) ? $r['missing'] : array();
		$done    = is_array( $r ) && 'ok' === ( $r['status'] ?? '' );
		$h       = '';
		foreach ( $msgs as $m ) {
			$h .= '<p class="msg ' . ( $m[0] ? 'ok' : 'err' ) . '">' . esc_html( $m[1] ) . '</p>';
		}
		$h .= '<p>Bestellung <strong>' . esc_html( $order->get_order_number() ) . '</strong>, ' . esc_html( trim( $order->get_formatted_billing_full_name() ) ) . '</p>';
		if ( $done ) {
			$h .= '<p class="msg ok">Wir haben alle nötigen Unterlagen. Danke!</p>';
		} elseif ( $missing ) {
			$h .= '<p>Für den Kauf brauchen wir von dir noch:</p><ul>';
			foreach ( $missing as $m ) {
				$h .= '<li>' . esc_html( $m ) . '</li>';
			}
			$h .= '</ul>';
		}
		$h .= '<form method="post" enctype="multipart/form-data">' . wp_nonce_field( 'akd_upload_' . $order->get_id(), 'akd_nonce', true, false );
		$h .= self::fieldset( 0, false ) . self::fieldset( 1, true );
		$h .= '<button type="submit">Hochladen</button></form>';
		$h .= '<p class="small">Die Dateien werden direkt an unsere Buchhaltung (bexio) übermittelt und nicht auf der Webseite gespeichert.</p>';
		return $h;
	}

	/** Ein Formularblock (Art, Datum, Datei). */
	public static function fieldset( $i, $optional ) {
		$opts = '<option value="">Art des Dokuments wählen</option>';
		foreach ( self::types() as $k => $t ) {
			$opts .= '<option value="' . esc_attr( $k ) . '" data-q="' . esc_attr( $t[2] ) . '">' . esc_html( $t[1] ) . '</option>';
		}
		return '<fieldset class="akd-doc"><legend>Dokument ' . ( $i + 1 ) . ( $optional ? ' (optional)' : '' ) . '</legend>'
			. '<label>Art<select name="akd_type[]" onchange="var q=this.options[this.selectedIndex].dataset.q||\'Datum\',f=this.closest(\'fieldset\');f.querySelector(\'.q\').textContent=q.charAt(0).toUpperCase()+q.slice(1);f.querySelector(\'.akd-birth\').style.display=(q===\'gültig bis\')?\'block\':\'none\'">' . $opts . '</select></label>'
			. '<label class="akd-birth" style="display:none">Geburtsdatum (TT.MM.JJJJ)<input type="text" name="akd_birth[]" inputmode="numeric" placeholder="07.07.1990"></label>'
			. '<label><span class="q">Datum</span> (TT.MM.JJJJ)<input type="text" name="akd_date[]" inputmode="numeric" placeholder="31.05.2031" pattern="\\d{1,2}\\.\\d{1,2}\\.\\d{4}"></label>'
			. '<label>Datei (PDF oder Foto, Vorder- und Rückseite)<input type="file" name="akd_file[]" accept=".pdf,.jpg,.jpeg,.png,.heic,image/*,application/pdf"></label></fieldset>';
	}

	/** Dateien aus $_FILES['akd_file'] mit Art und Datum (bis 2). */
	public static function posted_docs() {
		$out = array();
		foreach ( array( 0, 1 ) as $i ) {
			if ( empty( $_FILES['akd_file']['name'][ $i ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				continue;
			}
			$out[] = array(
				sanitize_key( wp_unslash( $_POST['akd_type'][ $i ] ?? '' ) ),          // phpcs:ignore WordPress.Security.NonceVerification
				sanitize_text_field( wp_unslash( $_POST['akd_date'][ $i ] ?? '' ) ),   // phpcs:ignore WordPress.Security.NonceVerification
				array(
					'name'     => $_FILES['akd_file']['name'][ $i ],     // phpcs:ignore
					'tmp_name' => $_FILES['akd_file']['tmp_name'][ $i ], // phpcs:ignore
					'error'    => $_FILES['akd_file']['error'][ $i ],    // phpcs:ignore
					'size'     => $_FILES['akd_file']['size'][ $i ],     // phpcs:ignore
				),
				sanitize_text_field( wp_unslash( $_POST['akd_birth'][ $i ] ?? '' ) ),  // phpcs:ignore WordPress.Security.NonceVerification
			);
		}
		return $out;
	}

	private static function page( $title, $content ) {
		$name = get_bloginfo( 'name' );
		echo '<!doctype html><html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $title . ' – ' . $name ) . '</title>'
			. '<style>body{font:16px/1.5 system-ui,sans-serif;background:#f4f4f2;color:#1d2327;margin:0;padding:16px}main{max-width:560px;margin:0 auto;background:#fff;border-radius:8px;padding:20px 20px 24px;box-shadow:0 1px 4px rgba(0,0,0,.08)}h1{font-size:22px;margin:0 0 12px}fieldset{border:1px solid #ddd;border-radius:6px;margin:0 0 14px;padding:10px 12px}label{display:block;margin:8px 0;font-size:14px}select,input[type=text],input[type=file]{display:block;width:100%;box-sizing:border-box;margin-top:4px;padding:10px;font-size:16px;border:1px solid #bbb;border-radius:4px}button{background:#1d2327;color:#fff;border:0;border-radius:4px;padding:12px 22px;font-size:16px;cursor:pointer;width:100%}.msg{padding:8px 12px;border-radius:4px}.ok{background:#e7f6ea;color:#0a5c1d}.err{background:#fbeaea;color:#8a1f1f}.small{font-size:13px;color:#666}</style></head><body><main>'
			. '<h1>' . esc_html( $title ) . '</h1>' . $content . '<p class="small">' . esc_html( $name ) . '</p></main></body></html>';
		exit;
	}
}

/**
 * is_uploaded_file(), im Testlauf (AKD_TESTING) auch für normale Dateien.
 *
 * @param string $path Pfad.
 */
function akd_is_uploaded_file( $path ) {
	return is_uploaded_file( $path ) || ( defined( 'AKD_TESTING' ) && AKD_TESTING && is_file( $path ) );
}
