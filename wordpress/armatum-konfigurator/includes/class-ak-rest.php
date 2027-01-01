<?php
/**
 * REST-Schnittstelle (Namespace ak/v1) zum Einrichten vieler Produkte, z.B. durch einen Assistenten.
 * Nur für Benutzer mit manage_woocommerce.
 *
 * GET  /ak/v1/products  Liste mit Status (Filter: role, category, status=offen|geprueft|fehler|alle, page, per_page)
 * POST /ak/v1/setup     { ids:[], set:{feld:wert}, measure:true, overwrite:false, dry:false } → Felder setzen und einmessen
 *                      Punkte (anchor, p1, p2, tube_anchor, bottom, rail_*, slot_*_anchor) als «x,y» in Bildpixeln.
 *                      Für Waffen auch Steckplätze slot_{muendung|unten|seite|vorne|schaft|griff}_if und _anchor.
 *                      Ab 1.0.20: werks_muendung = «x1,y1,x2,y2» (Bildrechteck des montierten Werks-Mündungsteils,
 *                      Pixel des Vorschaubilds vor dem Spiegeln, leer = löschen). Antwort: state.werks_muendung(_hinweis).
 *                      Ab 1.0.23: werks_griff = Polygon «x1,y1;x2,y2;x3,y3;…» oder Rechteck «x1,y1,x2,y2» (Werks-Griffschale,
 *                      Pixel vor dem Spiegeln), griff_winkel (Waffe) und neigung (Teil der Gruppe griff) in Grad (±45,
 *                      positiv = im Uhrzeigersinn in der Vorschau). Antwort: state.werks_griff(_aktiv, _hinweis).
 * POST /ak/v1/check     { ids:[], checked:true } → als geprüft markieren
 * GET  /ak/v1/stats     ?monat=JJJJ-MM (Standard: laufender Monat) → Pakete in den Warenkorb je Tag (ab 1.0.20)
 *                      Ab 1.0.26.3: cache = { version, ak_code_ver, ak_cache_ver, waffen, offen, naechste_etappe } (Vorrechnen).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AK_Rest {

	/** Felder, die über /setup gesetzt werden dürfen. */
	const SETTABLE = array( 'role', 'gruppe', 'direkt', 'schnittstelle', 'ausgang', 'laenge', 'mittelrohr', 'hinweis', 'freigestellt', 'flip', 'vflip', 'image_id', 'freiraum', 'montage_art', 'achshoehe', 'rail_front', 'rail_rear',
		'anchor', 'p1', 'p2', 'ref_mm', 'tube_anchor', 'bottom', 'muzzle_device_if', 'muzzle_device_anchor', 'gesperrt', 'waffenart', 'plattform', 'kaliber',
		'funktion', 'laenge_ohne_schaft', 'magazin', 'schaft_art', 'brace', 'laenge_eingeklappt', 'eingeklappt_funktion', 'laser', 'magazin_plus',
		'werks_muendung', // 1.0.20
		'werks_griff', 'griff_winkel', 'neigung' ); // 1.0.23

	/** Erlaubte Felder inkl. Steckplätze der Waffe. */
	public static function settable() {
		$list = self::SETTABLE;
		foreach ( array_keys( AK_Data::SLOTS ) as $slot ) {
			$list[] = 'slot_' . $slot . '_if';
			$list[] = 'slot_' . $slot . '_anchor';
		}
		return $list;
	}

	/** Ist das Feld ein Bildpunkt «x,y»? */
	public static function is_point_field( $k ) {
		return in_array( $k, array( 'anchor', 'p1', 'p2', 'tube_anchor', 'bottom', 'muzzle_device_anchor', 'rail_front', 'rail_rear' ), true ) || (bool) preg_match( '/^slot_.+_anchor$/', $k );
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function can() {
		return current_user_can( 'manage_woocommerce' );
	}

	public static function routes() {
		register_rest_route(
			'ak/v1',
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'products' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
		// 1.0.28 (Viktor 02.01.2027): Nacht-Export lesen, rechnet nichts neu (AK_Export).
		register_rest_route(
			'ak/v1',
			'/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'export' ),
				'permission_callback' => array( __CLASS__, 'can' ),
				'args'                => array(
					'nur'       => array( 'type' => 'string', 'enum' => array( 'zaehlung', 'kopf' ) ),
					'typ'       => array( 'type' => 'string', 'enum' => array( 'produkt', 'konfig', 'merker' ) ),
					'seite'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'pro_seite' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::EXPORT_MAX_SEITE ),
				),
			)
		);
		register_rest_route(
			'ak/v1',
			'/setup',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'setup' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
		register_rest_route(
			'ak/v1',
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'stats' ),
				'permission_callback' => array( __CLASS__, 'can' ),
				'args'                => array(
					'monat' => array(
						'type'    => 'string',
						'pattern' => '^\\d{4}-\\d{2}$',
					),
				),
			)
		);
		register_rest_route(
			'ak/v1',
			'/check',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'check' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
	}

	/** Ab 1.0.20: Zähler aus AK_Cart::count_package (Option ak_stats_<JJJJ-MM>), nur lesen. */
	public static function stats( $request ) {
		$monat = (string) $request->get_param( 'monat' );
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $monat ) ) {
			$monat = current_time( 'Y-m' );
		}
		$tage = get_option( 'ak_stats_' . $monat, array() );
		$tage = is_array( $tage ) ? $tage : array();
		ksort( $tage );
		$pakete = 0;
		$chf    = 0.0;
		foreach ( $tage as $row ) {
			$pakete += (int) ( $row['pakete'] ?? 0 );
			$chf    += (float) ( $row['chf'] ?? 0 );
		}
		return rest_ensure_response(
			array(
				'monat'  => $monat,
				'pakete' => $pakete,
				'chf'    => round( $chf, 2 ),
				'tage'   => (object) $tage,
				'cache'  => self::cache_state(), // 1.0.26.3 (Ivo T1)
			)
		);
	}

	/**
	 * Ab 1.0.26.3 (Ivo, Live-Prüfung 25.12., T1): Stand des Vorrechnens, nur lesen. offen = Waffen ohne aktuellen
	 * Stand (AK_Data::warm_todo, wie das Vorrechnen), naechste_etappe = geplante Etappe (UTC, ISO 8601) oder null.
	 */
	public static function cache_state() {
		$weapons = class_exists( 'AK_Frontend' ) ? AK_Frontend::weapons() : array();
		$next    = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'ak_warm_cache' ) : false;
		return array(
			'version'         => defined( 'AK_VERSION' ) ? AK_VERSION : '',
			'ak_code_ver'     => (string) get_option( 'ak_code_ver', '' ),
			'ak_cache_ver'    => AK_Data::cache_version(),
			'waffen'          => count( $weapons ),
			'offen'           => count( AK_Data::warm_todo() ),
			'naechste_etappe' => $next ? gmdate( 'c', (int) $next ) : null,
		);
	}

	/** Statuszeile eines Produkts (auch für die Prüfliste). */
	public static function status( $id ) {
		$p    = wc_get_product( $id );
		$role = AK_Data::role( $id );
		$g    = AK_Data::group( $id );
		$warn = array_filter( explode( ' ', (string) get_post_meta( $id, '_ak_warn', true ) ) );
		return array(
			'id'       => $id,
			'name'     => $p ? $p->get_name() : get_the_title( $id ),
			'type'     => $p ? $p->get_type() : '',
			'status'   => get_post_status( $id ),
			'role'     => $role,
			'gruppe'   => $g,
			'direkt'   => AK_Data::is_direct( $id ),
			'ifs'      => AK_Data::interfaces( $id ),
			'outs'     => AK_Data::outputs( $id ),
			'tube'     => AK_Data::tube( $id ),
			'montage_art' => 'montage' === $role ? AK_Data::mount_type( $id ) : '',
			'achshoehe'   => AK_Data::own_axis( $id ),
			'achshoehe_gemessen' => 'montage' === $role ? round( AK_Data::measured_axis_height( $id ), 1 ) : 0,
			'waffenart'   => 'waffe' === $role ? AK_Data::weapon_type( $id ) : ( in_array( $g, AK_Data::TYPED_GROUPS, true ) ? AK_Data::part_weapon_type( $id ) : ( in_array( $g, AK_Data::LONG_ONLY_GROUPS, true ) ? 'langwaffe' : ( 'schalldaempfer' === $g && AK_Data::suppressor_short_classes( $id ) ? 'pistole' : '' ) ) ),
			'kaliber_klasse' => in_array( $role, array( 'waffe', 'zubehoer' ), true ) ? AK_Data::caliber_classes( $id ) : array(),
			'sd_fuer'     => 'schalldaempfer' === $g ? AK_Data::suppressor_short_classes( $id ) : array(),
			'platzhalter' => AK_Data::shows_placeholder( $id ),
			'erwerb'      => self::erwerb_status( $id, $role, $g ),
			'plattform'   => AK_Data::platforms( $id ),
			'kaliber_mm'  => AK_Data::caliber_mm( $id ),
			'slots'       => 'waffe' === $role ? self::slots( $id ) : array(),
			'werks_muendung'         => 'waffe' === $role ? (string) AK_Data::meta( $id, 'werks_muendung' ) : '', // 1.0.20
			'werks_muendung_aktiv'   => 'waffe' === $role && null !== AK_Data::werks_muendung( $id ),
			'werks_muendung_hinweis' => 'waffe' === $role ? AK_Data::werks_muendung_hinweis( $id ) : '',
			'werks_griff'            => 'waffe' === $role ? (string) AK_Data::meta( $id, 'werks_griff' ) : '', // 1.0.23
			'werks_griff_aktiv'      => 'waffe' === $role && null !== AK_Data::werks_griff( $id ),
			'werks_griff_hinweis'    => 'waffe' === $role ? AK_Data::werks_griff_hinweis( $id ) : '',
			'griff_winkel'           => 'waffe' === $role ? AK_Data::angle( $id, 'griff_winkel' ) : 0,
			'neigung'                => 'griff' === $g ? AK_Data::angle( $id, 'neigung' ) : 0,
			'points'      => self::points( $id ),
			'axis_height' => 'montage' === $role ? round( AK_Data::axis_height( $id ), 1 ) : 0,
			'laenge'   => AK_Auto::length( $id ),
			'image_id' => AK_Data::image_id( $id ),
			'flip'     => 'yes' === get_post_meta( $id, '_ak_flip', true ),
			'vflip'    => 'yes' === get_post_meta( $id, '_ak_vflip', true ), // 1.0.18 (Ivo F4)
			'lager'    => $p ? $p->get_stock_status() : '',
			'mmPerPx'  => round( AK_Data::scale( $id ), 4 ),
			'ready'    => AK_Data::is_ready( $id ),
			'warn'     => array_values( $warn ),
			'setup_warn' => 'waffe' === $role ? array_values( AK_Erwerb::setup_warnungen( $id ) ) : array(), // Runde 3 (01.01.2027)
			'checked'  => (string) get_post_meta( $id, '_ak_checked', true ),
			'cats'     => wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) ),
			'attrs'    => $p ? array(
				'montage'      => $p->get_attribute( 'pa_montage' ),
				'mittelrohr'   => $p->get_attribute( 'pa_mittelrohrdurchmesser' ),
				'gewinde'      => $p->get_attribute( 'pa_muendungsgewinde' ),
				'hub_gewinde'  => $p->get_attribute( 'pa_hub-gewinde' ),
				'laenge'       => $p->get_attribute( 'pa_laenge' ),
				'objektiv'     => $p->get_attribute( 'pa_objektivdurchmesser' ),
				'kaliber'      => $p->get_attribute( 'pa_kaliber' ),
				'hersteller'   => $p->get_attribute( 'pa_hersteller' ),
			) : array(),
			'sku'      => $p ? $p->get_sku() : '',
		);
	}

	/** Angaben für die Erwerbs-Zusammenfassung (ab 1.0.9), damit Ruedi fehlende Längen findet. */
	public static function erwerb_status( $id, $role, $g ) {
		$out = array( 'text' => AK_Erwerb::product_text( $id ) );
		if ( 'waffe' === $role ) {
			$len                       = AK_Erwerb::length_without_stock( $id );
			$out['funktion']           = AK_Erwerb::function_type( $id );
			$out['magazin']            = AK_Erwerb::magazine( $id );
			$out['laenge_ohne_schaft'] = round( $len[0] );
			$out['laenge_geschaetzt']  = $len[1];
			$out['laenge_eingeklappt'] = (string) AK_Data::meta( $id, 'laenge_eingeklappt' );
			$out['schaft_art']         = (string) AK_Data::meta( $id, 'schaft_art' );
		} elseif ( 'schaft' === $g ) {
			$f                         = AK_Erwerb::part_facts( $id );
			$out['schaft_art']         = $f['schaft_art'];
			$out['brace']              = $f['brace'];
			$out['laenge_eingeklappt'] = $f['laenge_eingeklappt'];
		} elseif ( in_array( $g, array( 'lampe', 'laser' ), true ) ) {
			$out['laser'] = AK_Erwerb::is_laser( $id );
		}
		return $out;
	}

	/** Steckplätze der Waffe: Schnittstellen (auch aus Attribut) und Punkt. */
	public static function slots( $id ) {
		$out = array();
		foreach ( array_keys( AK_Data::SLOTS ) as $slot ) {
			$s = AK_Data::weapon_slot( $id, $slot );
			$out[ $slot ] = array(
				'if'     => $s ? $s['interfaces'] : AK_Data::split( AK_Data::meta( $id, 'slot_' . $slot . '_if' ) ),
				'anchor' => $s ? $s['anchor'] : null,
			);
		}
		return $out;
	}

	/** Gesetzte Bildpunkte und Bildgrösse (zum Setzen weiterer Punkte per REST). */
	public static function points( $id ) {
		$out = array();
		foreach ( array( 'p1', 'p2', 'anchor', 'tube_anchor', 'bottom', 'rail_front', 'rail_rear', 'muzzle_device_anchor' ) as $k ) {
			$pt = AK_Data::point( $id, $k );
			if ( $pt ) {
				$out[ $k ] = $pt;
			}
		}
		$src = wp_get_attachment_image_src( AK_Data::image_id( $id ), 'full' );
		if ( $src ) {
			$out['img'] = array( 'url' => $src[0], 'w' => (int) $src[1], 'h' => (int) $src[2] );
		}
		return $out;
	}

	/** 1.0.28: Seitengrösse der Export-Route (Zeilen) und Grenze für die ganze Datei ohne Seiten (entpackt). */
	const EXPORT_SEITE     = 250;
	const EXPORT_MAX_SEITE = 1000;
	const EXPORT_MAX_GANZ  = 8388608;

	/**
	 * 1.0.28: GET /ak/v1/export. Liest nur die Datei des letzten Nacht-Exports (bzw. die Option ak_export_aktuell).
	 *  ?nur=zaehlung  Zahlen (eingemessen, sichtbar, ausgeblendet mit Grund) und Stand
	 *  ?nur=kopf      Kopfzeile der Datei (Stand, Version, Zeilen je Typ, Zählung)
	 *  ?seite=N[&pro_seite=250][&typ=produkt|konfig|merker]  eine Seite der Zeilen
	 *  ohne Parameter  die ganze Datei, solange sie entpackt höchstens EXPORT_MAX_GANZ Bytes hat, sonst 413
	 */
	public static function export( WP_REST_Request $r ) {
		$cur = get_option( AK_Export::CURRENT );
		if ( ! is_array( $cur ) || ! AK_Export::current_file() ) {
			return new WP_Error( 'ak_kein_export', 'Noch kein Nacht-Export vorhanden (ak_nacht_export läuft um 04:15).', array( 'status' => 404 ) );
		}
		$meta = array(
			'stand'   => $cur['stand'],
			'bytes'   => $cur['bytes'],
			'roh'     => $cur['roh'],
			'zeilen'  => $cur['zeilen'],
			'etappen' => $cur['etappen'],
			'dauer_s' => $cur['dauer_s'],
			'peak_mb' => $cur['peak_mb'],
		);
		if ( 'zaehlung' === $r['nur'] ) {
			return array( 'stand' => $cur['stand'], 'zaehlung' => $cur['zaehlung'], 'datei' => $meta );
		}
		$typ = (string) $r['typ'];
		if ( 'kopf' === $r['nur'] ) {
			$d = AK_Export::read( 'merker', 0, 1 );
			return array( 'kopf' => $d ? $d[0] : null, 'datei' => $meta );
		}
		$n = '' === $typ ? array_sum( (array) $cur['zeilen'] ) : (int) ( $cur['zeilen'][ $typ ] ?? 0 );
		if ( ! $r['seite'] ) {
			if ( (int) $cur['roh'] > self::EXPORT_MAX_GANZ ) {
				return new WP_Error( 'ak_export_gross', 'Datei zu gross für einen Abruf, bitte mit ?seite= lesen.', array( 'status' => 413, 'zeilen' => $n, 'pro_seite' => self::EXPORT_SEITE ) );
			}
			$d = AK_Export::read( $typ );
			return array( 'kopf' => $d[0], 'seite' => 1, 'seiten' => 1, 'pro_seite' => $n, 'zeilen_gesamt' => $n, 'zeilen' => $d[1] );
		}
		$pro = $r['pro_seite'] ? (int) $r['pro_seite'] : self::EXPORT_SEITE;
		$s   = (int) $r['seite'];
		$d   = AK_Export::read( $typ, ( $s - 1 ) * $pro, $pro );
		return array(
			'kopf'          => $d[0],
			'seite'         => $s,
			'seiten'        => max( 1, (int) ceil( $n / $pro ) ),
			'pro_seite'     => $pro,
			'zeilen_gesamt' => $n,
			'zeilen'        => $d[1],
		);
	}

	public static function products( WP_REST_Request $r ) {
		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
			'posts_per_page' => min( 100, max( 1, (int) ( $r['per_page'] ?: 50 ) ) ),
			'paged'          => max( 1, (int) $r['page'] ),
			'fields'         => 'ids',
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( $r['category'] ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'product_cat',
					'field'    => is_numeric( $r['category'] ) ? 'term_id' : 'slug',
					'terms'    => array_map( 'trim', explode( ',', (string) $r['category'] ) ),
				),
			);
		}
		$meta = array();
		if ( $r['role'] ) {
			$meta[] = array( 'key' => '_ak_role', 'value' => sanitize_key( $r['role'] ) );
		} elseif ( ! $r['category'] ) {
			$meta[] = array( 'key' => '_ak_role', 'compare' => 'EXISTS' );
		}
		if ( 'geprueft' === $r['status'] ) {
			$meta[] = array( 'key' => '_ak_checked', 'compare' => 'EXISTS' );
		} elseif ( 'offen' === $r['status'] ) {
			$meta[] = array( 'key' => '_ak_checked', 'compare' => 'NOT EXISTS' );
		} elseif ( 'fehler' === $r['status'] ) {
			$meta[] = array( 'key' => '_ak_warn', 'compare' => 'EXISTS' );
		}
		if ( $meta ) {
			$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$q = new WP_Query( $args );
		return array(
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
			'items' => array_map( array( __CLASS__, 'status' ), array_map( 'intval', $q->posts ) ),
		);
	}

	/** Felder setzen (gleiche Normalisierung wie im Produkt-Editor). */
	public static function set_fields( $id, $set ) {
		foreach ( (array) $set as $k => $v ) {
			if ( ! in_array( $k, self::settable(), true ) ) {
				continue;
			}
			$v = is_bool( $v ) ? ( $v ? 'yes' : 'no' ) : sanitize_text_field( (string) $v );
			if ( in_array( $k, array( 'direkt', 'freigestellt', 'flip', 'vflip' ), true ) ) {
				$v = 'yes' === $v || '1' === $v ? 'yes' : 'no';
			}
			if ( 'role' === $k && ! in_array( $v, AK_Data::ROLES, true ) ) {
				$v = '';
			}
			if ( 'gruppe' === $k && ! isset( AK_Data::GROUPS[ $v ] ) ) {
				$v = '';
			}
			if ( 'montage_art' === $k && ! isset( AK_Data::MOUNT_TYPES[ $v ] ) ) {
				$v = '';
			}
			if ( 'waffenart' === $k && ! isset( AK_Data::WEAPON_TYPES[ $v ] ) && ! isset( AK_Data::PART_WEAPON_TYPES[ $v ] ) ) {
				$v = '';
			}
			if ( 'funktion' === $k && ! isset( AK_Erwerb::FUNKTIONEN[ $v ] ) ) {
				$v = '';
			}
			if ( 'schaft_art' === $k && ! isset( AK_Erwerb::SCHAFT_ARTEN[ $v ] ) ) {
				$v = '';
			}
			if ( in_array( $k, array( 'brace', 'laser' ), true ) && ! in_array( $v, array( 'yes', 'no' ), true ) ) {
				$v = '';
			}
			if ( 'eingeklappt_funktion' === $k && 'nein' !== $v ) {
				$v = '';
			}
			if ( in_array( $k, array( 'laenge_ohne_schaft', 'magazin', 'laenge_eingeklappt', 'magazin_plus' ), true ) ) {
				$v = preg_match( '/\d+([.,]\d+)?/', $v, $num ) ? str_replace( ',', '.', $num[0] ) : '';
			}
			if ( 'plattform' === $k ) {
				$v = implode( ', ', array_intersect( array_map( 'trim', explode( ',', strtolower( $v ) ) ), array_keys( AK_Data::PLATFORMS ) ) );
			}
			if ( 'gesperrt' === $k ) {
				$v = implode( ',', array_filter( array_map( 'absint', explode( ',', $v ) ) ) );
			}
			if ( self::is_point_field( $k ) && ! preg_match( '/^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/', $v ) ) {
				$v = '';
			}
			if ( 'werks_muendung' === $k ) {
				$v = self::rect_value( $v );
			}
			if ( 'werks_griff' === $k ) {
				$v = self::poly_value( $v );
			}
			if ( in_array( $k, array( 'griff_winkel', 'neigung' ), true ) ) {
				$v = self::angle_value( $v );
			}
			if ( in_array( $k, array( 'schnittstelle', 'ausgang', 'muzzle_device_if' ), true ) || preg_match( '/^slot_.+_if$/', $k ) ) {
				$v = implode( ', ', AK_Data::split( $v ) );
			}
			if ( '' === $v ) {
				delete_post_meta( $id, '_ak_' . $k );
			} else {
				update_post_meta( $id, '_ak_' . $k, $v );
			}
		}
	}

	/** Ab 1.0.20: Rechteck «x1,y1,x2,y2» normalisiert (links, oben, rechts, unten; 1 Nachkommastelle), ungültig = ''. */
	public static function rect_value( $v ) {
		$r = AK_Data::parse_rect( (string) $v );
		return $r ? implode( ',', array_map( function ( $n ) { return rtrim( rtrim( number_format( $n, 1, '.', '' ), '0' ), '.' ); }, $r ) ) : '';
	}

	/** Ab 1.0.23: Polygon «x1,y1;x2,y2;…» normalisiert (Rechteck wird zu 4 Ecken; 1 Nachkommastelle), ungültig = ''. */
	public static function poly_value( $v ) {
		$pts = AK_Data::parse_poly( (string) $v );
		if ( ! $pts ) {
			return '';
		}
		$num = function ( $n ) {
			return rtrim( rtrim( number_format( $n, 1, '.', '' ), '0' ), '.' );
		};
		return implode( ';', array_map( function ( $p ) use ( $num ) { return $num( $p[0] ) . ',' . $num( $p[1] ); }, $pts ) );
	}

	/** Ab 1.0.23: Winkel in Grad (Komma erlaubt), auf ±45 begrenzt, 0 oder ungültig = '' (Feld löschen). */
	public static function angle_value( $v ) {
		if ( ! preg_match( '/^\s*(-?\d+(?:[.,]\d+)?)\s*°?\s*$/u', (string) $v, $m ) ) {
			return '';
		}
		$a = max( -45.0, min( 45.0, (float) str_replace( ',', '.', $m[1] ) ) );
		return abs( $a ) < 0.01 ? '' : rtrim( rtrim( number_format( $a, 2, '.', '' ), '0' ), '.' );
	}

	public static function setup( WP_REST_Request $r ) {
		$ids     = array_filter( array_map( 'absint', (array) $r['ids'] ) );
		$dry     = ! empty( $r['dry'] );
		$measure = null === $r['measure'] ? true : (bool) $r['measure'];
		$out     = array();
		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			if ( 'product' !== get_post_type( $id ) ) {
				$out[] = array( 'id' => $id, 'status' => 'error', 'msg' => 'Kein Produkt.' );
				continue;
			}
			if ( ! $dry && $r['set'] ) {
				self::set_fields( $id, $r['set'] );
			}
			$res   = $measure ? AK_Auto::process( $id, ! empty( $r['overwrite'] ), $dry ) : array( 'id' => $id, 'status' => 'ok', 'msg' => 'Felder gesetzt.' );
			$out[] = array_merge( $res, array( 'state' => self::status( $id ) ) );
		}
		return array( 'results' => $out );
	}

	public static function check( WP_REST_Request $r ) {
		$ids = array_filter( array_map( 'absint', (array) $r['ids'] ) );
		foreach ( $ids as $id ) {
			if ( false === $r['checked'] ) {
				delete_post_meta( $id, '_ak_checked' );
			} else {
				update_post_meta( $id, '_ak_checked', gmdate( 'Y-m-d' ) );
			}
		}
		return array( 'updated' => count( $ids ) );
	}
}
