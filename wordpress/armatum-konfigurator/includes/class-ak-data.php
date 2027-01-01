<?php
/**
 * Konfigurator-Daten pro Produkt und Kompatibilitätsregeln.
 *
 * Rollen:
 *  - waffe:   hat Schnittstellen (z.B. picatinny) und einen Ankerpunkt auf der Schiene.
 *  - montage: sitzt auf einer Schnittstelle, hat Ringe für ein Mittelrohr (mm) und eine Rohrmitte.
 *  - optik:   entweder "direkt" auf eine Schnittstelle (Rotpunkt, Optik mit integrierter Montage)
 *             oder mit Mittelrohr, dann braucht sie eine passende Montage.
 *  - magnifier: Vergrösserung hinter einem Rotpunkt. «direkt» = mit eigener Halterung,
 *             sonst mit Mittelrohr und Montage der Art «magnifier».
 *  - zubehoer: gehört zu einer Gruppe (Schalldämpfer, Handgriff, Laser, Schulterstütze, Griff),
 *             die zu einem Steckplatz der Waffe gehört. Passt, wenn die Schnittstellen übereinstimmen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ab 1.0.26 (Ivo 23.12., Timeouts nach APCu-Leerung): Die Konfigurator-Seite kann gerade nicht fertig gerechnet werden.
 * Grund 'sperre': eine andere Anfrage rechnet diese Waffe, und nach kurzem Warten gibt es noch keinen Stand.
 * Grund 'zeit': die Zeitbremse (AK_Data::TIME_BUDGET) hat gegriffen. Die Seite zeigt dann einen Hinweis mit HTTP 503
 * und Retry-After (AK_Frontend::weapon_wait) statt eines Abbruchs nach 30 s. Teilergebnisse werden nicht gespeichert.
 */
class AK_Busy extends RuntimeException {
}

class AK_Data {

	/** Pro Anfrage: Optionen je Waffe, Produkte je Rolle. */
	private static $options_memo = array();
	private static $role_memo    = array();
	private static $bumped       = false;
	/** Ab 1.0.20 (Ivo F1): Rolle vor einer Änderung von _ak_role (Produkt-ID => alte Rolle), siehe cache_hooks(). */
	private static $old_roles    = array();

	/** Aufbewahrung der zwischengespeicherten Auswahl (Gültigkeit regelt ak_cache_ver), ab 1.0.9 7 Tage statt 12 h. */
	const CACHE_TTL = 604800;

	/** Sperre gegen gleichzeitiges Neuberechnen: nach so vielen Sekunden gilt sie als verwaist. */
	const LOCK_TTL = 60;

	/**
	 * Ab 1.0.26 (Ivo 23.12., Punkt 2): Sicherung der Auswahl je Waffe in wp_options (ak_opt_db_<id>, ohne Autoload),
	 * zusätzlich zum Transient ak_opt_<id>. Mit externem Objektcache (live APCu) liegt der Transient nur im Cache und ist
	 * nach jeder Leerung weg; die Sicherung bleibt. Gleicher Inhalt array( 'v' => ak_cache_ver, 'o' => Auswahl ), gepackt
	 * (pack_value). Gelesen und geschrieben direkt in der Datenbank (nicht über get_option), damit sie den Objektcache
	 * nicht ein zweites Mal füllt. Eine Sicherung einer älteren Version gilt nie als aktuell (nur wie bisher der alte
	 * Transient: als Überbrückung, solange eine andere Anfrage neu rechnet).
	 */
	const OPT_STORE = 'ak_opt_db_';

	/** Ab 1.0.26 (Ivo Punkt 4): Zeitbremse der Konfigurator-Seite in Sekunden ab Beginn der Anfrage (max_execution_time live 30 s). */
	const TIME_BUDGET = 20;

	/** Ab 1.0.26 (Ivo Punkt 1): so lange wartet eine Anfrage höchstens (je Anfrage gesamt) auf eine andere, die dieselbe Waffe rechnet. */
	const WAIT_MAX  = 3.0;
	const WAIT_STEP = 0.3;

	/** Ab 1.0.26: Zeitbremse aktiv bis (microtime), 0 = aus. Nur Konfigurator-Seite und Vorrechnen setzen sie (guard). */
	private static $deadline = 0.0;

	/** Ab 1.0.26: true = ohne Stand nach dem Warten nicht selbst rechnen, sondern AK_Busy (Hinweisseite mit 503). */
	private static $busy_page = false;

	/** Ab 1.0.26: in dieser Anfrage schon gewartet (Sekunden), höchstens WAIT_MAX. */
	private static $waited = 0.0;

	/** Ab 1.0.26: Waffen, für die diese Anfrage einen alten Stand gezeigt hat (Seite dann nicht in den Seiten-Cache). */
	private static $stale_served = array();

	/** Ab 1.0.26: Sperren, die diese Anfrage hält (Freigabe auch nach einem Abbruch, siehe release_held_locks). */
	private static $held_locks = array();

	/**
	 * Ab 1.0.20 (Ivo F1): dauerhafter Merker «Auswahl leer» je Waffe (Option ak_emp_last_<id>, nicht autoload,
	 * ohne Ablaufzeit): array( 'v' => Version, 'e' => 1|0 ). Der letzte bekannte Wert gilt auch nach einer neuen
	 * Version weiter («stale-while-revalidate»), bis warm_cache() die Waffe neu gerechnet hat.
	 */
	const EMPTY_MARK = 'ak_emp_last_';

	/** So viele meistbesuchte Waffen werden nach einer Änderung im Hintergrund vorgerechnet. */
	const WARM_TOP = 30;

	/** _ak_-Felder, die die Auswahl nicht beeinflussen (nur Anzeige oder Prüfliste): kein Leeren des Caches. */
	const CACHE_IGNORE_META = array( '_ak_warn', '_ak_checked', '_ak_auto', '_ak_hinweis', '_ak_freigestellt', '_ak_werks_muendung', // 1.0.20: Werks-Mündungsteil nur Bild
		'_ak_werks_griff', '_ak_griff_winkel', '_ak_neigung', // 1.0.23: Werksgriff und Drehen nur Bild
		'_ak_fp' ); // 1.0.27: Fingerabdruck der gelesenen Attributwerte (siehe attr_fingerprint), schreibt das Plugin selbst

	/**
	 * Ab 1.0.26.2 (Ivo, Texter-Runde 24.12.): Taxonomien, die der Konfigurator liest (grep get_attribute, wp_get_post_terms,
	 * get_the_terms in class-ak-data/-frontend/-erwerb/-auto). Bei Teilen (Rolle ausser «waffe») löst eine Begriffs- oder
	 * Attributänderung bump_cache() nur noch aus, wenn eine dieser Taxonomien wirklich geändert wurde (z.B. nicht
	 * Material, Farbe, Einsatzbereich). Erweitern über den Filter ak_config_taxonomies. Waffen: unverändert (drop_weapon).
	 */
	const CONFIG_TAXONOMIES = array(
		'pa_montage',               // Schnittstellen der Schienenteile (attribute_interfaces)
		'pa_mittelrohrdurchmesser', // Optik/Montage Rohr
		'pa_muendungsgewinde',      // Mündung, Mündungsteile, Dämpfer (thread_attribute, known_interfaces)
		'pa_hub-gewinde',           // HUB (hub_attribute, known_interfaces)
		'pa_laenge',                // Länge (AK_Auto::length über length())
		'pa_kaliber',               // Kaliber (Dämpfer, Waffe)
		'pa_objektivdurchmesser',   // Optik (Objektiv)
		'pa_hersteller',            // Marke/Hersteller (brand)
		'product_brand',            // Marke
		'pa_erwerbsbedingungen',    // AK_Erwerb::TAX
		'pa_magazinkapazitaet',     // AK_Erwerb::magazine
		'pa_schrotkaliber',         // Filter Waffenauswahl
		'pa_lauflaenge',            // Filter Waffenauswahl
		'product_cat',              // Waffenart, Funktion, Zuordnung ak_cat_map (AK_Auto::target_for)
		'product_type',             // kaufbar (is_purchasable_fast)
	);

	/** Ab 1.0.26.2: Taxonomien aus CONFIG_TAXONOMIES (Filter ak_config_taxonomies). */
	public static function config_taxonomies() {
		$list = apply_filters( 'ak_config_taxonomies', self::CONFIG_TAXONOMIES );
		return is_array( $list ) ? array_values( array_map( 'strval', $list ) ) : self::CONFIG_TAXONOMIES;
	}

	/** Ab 1.0.26.2: Liest der Konfigurator diese Taxonomie (bei Teilen Auslöser für bump_cache)? */
	public static function config_taxonomy( $taxonomy ) {
		return in_array( (string) $taxonomy, self::config_taxonomies(), true );
	}

	/**
	 * Ab 1.0.26.2: Haben sich in _product_attributes Einträge geändert, die der Konfigurator liest (CONFIG_TAXONOMIES)?
	 * Unlesbare Werte (kein Array) gelten als geändert (sicher). Einträge anderer Attribute (Material …) zählen nicht.
	 */
	public static function config_attributes_changed( $old, $new ) {
		$old = maybe_unserialize( $old );
		$new = maybe_unserialize( $new );
		$old = ( '' === $old || null === $old || false === $old ) ? array() : $old;
		$new = ( '' === $new || null === $new || false === $new ) ? array() : $new;
		if ( ! is_array( $old ) || ! is_array( $new ) ) {
			return true;
		}
		$keys = array_flip( self::config_taxonomies() );
		$a    = array_intersect_key( $old, $keys );
		$b    = array_intersect_key( $new, $keys );
		ksort( $a );
		ksort( $b );
		return wp_json_encode( $a ) !== wp_json_encode( $b );
	}

	/** Ab 1.0.26.2: alter Wert von _product_attributes je Produkt (vor dem Schreiben gemerkt). */
	private static $old_attrs = array();

	/** Shop-Felder (ausser _ak_), die bei Konfigurator-Produkten die Auswahl ändern können: Preis (kaufbar), Lager, Bild, Attribute. */
	const CACHE_SHOP_META = array( '_price', '_stock_status', '_thumbnail_id', '_product_attributes' );

	/**
	 * Ab 1.0.20 (Ivo F1): Lager und Preis bestimmen nicht, welche Teile auf eine Waffe passen. Die zwischengespeicherte
	 * Auswahl (ak_opt_<id>) enthält auch nicht lieferbare Teile, der Konfigurator blendet sie beim Anzeigen aus
	 * (available_options), der Warenkorb prüft frisch (validate_selection). Darum lösen Lagerwechsel (auch durch eine
	 * Bestellung) und Preisänderungen kein Neuberechnen aller Waffen aus. Ausnahme: ein Teil wird durch den Preis
	 * kaufbar oder nicht mehr kaufbar (leerer Preis), siehe purchasable_changed().
	 */
	const STOCK_PRICE_KEYS = array( '_price', '_stock_status', 'stock' );

	/**
	 * Cache gezielt leeren (ab 1.0.8):
	 *  - Waffe geändert: nur der Eintrag dieser Waffe.
	 *  - Teil (Optik, Montage, Zubehör …) geändert: alle Waffen (das Teil kann bei jeder Waffe vorkommen).
	 *  - Produkte ohne Konfigurator-Rolle: nichts.
	 * Auslöser: _ak_-Felder, Rolle, Status (veröffentlicht, Papierkorb), Name, Preis, Lager, Bild, Attribute, Kategorie.
	 */
	public static function cache_hooks() {
		// Neue Plugin-Version: Regeln können sich geändert haben, Auswahl neu berechnen.
		// 1.0.26.1: nur die ersten drei Stellen (code_version): ein Patch wie 1.0.26.1 verwirft die Stände nicht.
		if ( defined( 'AK_VERSION' ) && get_option( 'ak_code_ver' ) !== self::code_version() ) {
			update_option( 'ak_code_ver', self::code_version(), false );
			self::bump_cache();
		}
		$meta = function ( $meta_id, $object_id, $meta_key ) {
			$key = (string) $meta_key;
			if ( 0 === strpos( $key, '_ak_' ) ) {
				// 1.0.28 (Viktor 31.12.): jedes _ak-Feld einer Waffe (auch Bild-Felder wie _ak_werks_muendung, die die
				// Auswahl nicht neu rechnen) ändert die Seite /konfigurator/?waffe=<id>: diese Kopien gezielt leeren.
				if ( ! in_array( $key, array( '_ak_checked', '_ak_fp', '_ak_role' ), true ) && 'waffe' === self::role( (int) $object_id ) ) {
					$parent = self::parent_of( (int) $object_id );
					self::queue_weapon_pages( $parent ? $parent : (int) $object_id );
				}
				if ( ! in_array( $key, self::CACHE_IGNORE_META, true ) ) {
					self::product_changed( (int) $object_id, $key );
				}
			} elseif ( '_product_attributes' === $key ) {
				// 1.0.26.2: bei Teilen nur, wenn Einträge der gelesenen Taxonomien geändert wurden (Waffen: wie bisher).
				$id  = (int) $object_id;
				$old = array_key_exists( $id, self::$old_attrs ) ? self::$old_attrs[ $id ] : array();
				unset( self::$old_attrs[ $id ] );
				if ( self::config_attributes_changed( $old, get_post_meta( $id, '_product_attributes', true ) ) ) {
					self::attr_changed( $id, $key ); // 1.0.27: Teile erst am Ende der Anfrage nach Fingerabdruck.
				}
			} elseif ( 0 === strpos( $key, 'attribute_pa_' ) ) {
				// 1.0.26.2: Variantenattribut einer Taxonomie: bei Teilen nur die gelesenen. Eigene Attribute: wie bisher.
				if ( self::config_taxonomy( substr( $key, 10 ) ) ) {
					self::attr_changed( (int) $object_id, $key ); // 1.0.27: Teile nach Fingerabdruck.
				} else {
					self::product_changed( (int) $object_id, $key, false );
				}
			} elseif ( in_array( $key, self::CACHE_SHOP_META, true ) || 0 === strpos( $key, 'attribute_' ) ) {
				self::product_changed( (int) $object_id, $key );
			} elseif ( in_array( $key, AK_Frontend::LIEFER_META, true ) && 'waffe' === self::role( (int) $object_id ) ) {
				// 1.0.28 (Julia 31.12.): Lieferzeit der Waffe steht in den Seitendaten (Storno-Satz, Zusammenfassung).
				$parent = self::parent_of( (int) $object_id );
				self::queue_weapon_pages( $parent ? $parent : (int) $object_id );
			}
		};
		add_action( 'added_post_meta', $meta, 10, 3 );
		add_action( 'updated_post_meta', $meta, 10, 3 );
		add_action( 'deleted_post_meta', $meta, 10, 3 );
		// 1.0.20 (Ivo F1): alte Rolle merken (vor dem Schreiben), damit eine Rollenänderung einer Waffe nur diese Waffe betrifft.
		$before = function ( $meta_id, $object_id, $meta_key ) {
			if ( '_ak_role' === $meta_key ) {
				self::$old_roles[ (int) $object_id ] = (string) get_post_meta( (int) $object_id, '_ak_role', true );
			}
			if ( '_product_attributes' === $meta_key ) {
				// 1.0.26.2: alten Stand merken (Vergleich im Haken danach). Neu angelegt (added_post_meta): leer.
				self::$old_attrs[ (int) $object_id ] = get_post_meta( (int) $object_id, '_product_attributes', true );
			}
		};
		add_action( 'update_post_meta', $before, 10, 3 );
		add_action( 'delete_post_meta', $before, 10, 3 );
		// Attribute (pa_*), Kategorie (Waffenart) und Produkttyp: nur wenn sich die Zuordnung wirklich ändert.
		add_action(
			'set_object_terms',
			function ( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
				if ( 0 !== strpos( (string) $taxonomy, 'pa_' ) && ! in_array( $taxonomy, array( 'product_cat', 'product_type' ), true ) ) {
					return;
				}
				$new = array_map( 'intval', (array) $tt_ids );
				$old = array_map( 'intval', (array) $old_tt_ids );
				sort( $new );
				sort( $old );
				if ( $new !== $old ) {
					// 1.0.26.2: bei Teilen nur gelesene Taxonomien (CONFIG_TAXONOMIES), z.B. nicht pa_material.
					// 1.0.27: Attribute (pa_*) bei Teilen erst am Ende der Anfrage nach Fingerabdruck (attr_changed);
					// Kategorie und Produkttyp wie bisher sofort.
					if ( 0 === strpos( (string) $taxonomy, 'pa_' ) && self::config_taxonomy( $taxonomy ) ) {
						self::attr_changed( (int) $object_id, $taxonomy );
					} else {
						self::product_changed( (int) $object_id, $taxonomy, self::config_taxonomy( $taxonomy ) );
					}
				}
			},
			10,
			6
		);
		add_action(
			'transition_post_status',
			function ( $new_status, $old_status, $post ) {
				if ( $new_status !== $old_status && $post instanceof WP_Post ) {
					self::product_changed( (int) $post->ID, 'status' );
				}
			},
			10,
			3
		);
		add_action(
			'post_updated',
			function ( $post_id, $after, $before ) {
				// Name: Kaliber, Lampen-Art und Schalldämpfer-Art werden auch aus dem Namen erkannt.
				if ( $after instanceof WP_Post && $before instanceof WP_Post && $after->post_title !== $before->post_title ) {
					self::product_changed( (int) $post_id, 'title' );
				}
			},
			10,
			3
		);
		$gone = function ( $post_id ) {
			self::product_changed( (int) $post_id, 'delete' );
		};
		add_action( 'before_delete_post', $gone );
		add_action( 'trashed_post', $gone );
		$stock = function ( $product_id ) {
			self::product_changed( (int) $product_id, 'stock' );
		};
		add_action( 'woocommerce_product_set_stock_status', $stock );
		add_action( 'woocommerce_variation_set_stock_status', $stock );
		add_action( 'ak_warm_cache', array( __CLASS__, 'warm_cache' ) );
		add_action( 'ak_bump_flush', array( __CLASS__, 'bump_flush' ) ); // 1.0.27: gebündelter Neubau
		add_action( 'ak_fp_fill', array( __CLASS__, 'fp_fill' ) );       // 1.0.27: Fingerabdrücke einmalig anlegen
		if ( get_option( 'ak_fp_done' ) !== self::code_version() && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'ak_fp_fill' ) ) {
			wp_schedule_single_event( time() + 120, 'ak_fp_fill' );
		}
		self::weapons_cache_hooks();
		self::picker_cache_hooks();
	}

	/** Ab 1.0.21: Sekunde des letzten Schreibens von ak_picker_gen in dieser Anfrage; ob seither gelesen wurde; ob etwas aussteht. */
	private static $picker_bumped = 0;
	private static $picker_read = true;
	private static $picker_pending = false;

	/**
	 * Ab 1.0.21: fertige Waffenauswahl (AK_Frontend::render_picker, Option ak_picker_html_*) ungültig machen über den
	 * Zähler ak_picker_gen. Bei Massenänderungen (Import, bexio-Abgleich) höchstens einmal je Sekunde geschrieben, solange
	 * diese Anfrage den Zähler nicht gelesen hat; Ausstehendes vor dem nächsten Lesen und am Ende der Anfrage.
	 * WP-Cron rechnet die Auswahl danach neu (warm_cache).
	 */
	public static function bump_picker() {
		if ( ! self::$picker_read && time() === self::$picker_bumped ) {
			if ( ! self::$picker_pending ) {
				self::$picker_pending = true;
				add_action( 'shutdown', array( __CLASS__, 'bump_picker_late' ) );
			}
			return;
		}
		self::write_picker_gen();
		self::schedule_warm();
	}

	/** Ab 1.0.24 (H11): Seiten-Cache der Konfigurator-Seite wird am Ende der Anfrage geleert (einmal je Anfrage). */
	private static $page_purge_pending = false;

	/**
	 * Ab 1.0.24 (H11): Preis oder Kaufbarkeit einer Waffe hat sich geändert (Feld _price, Status). Die gespeicherte
	 * Waffenauswahl (ak_picker_gen) und die Seite im Cache von WP Super Cache (Konfigurator-Seite, Option ak_page_id,
	 * live 32961) gelten nicht mehr: sonst bleibt eine Waffe ohne Preis in der Auswahl (H9) oder eine wieder kaufbare fehlt.
	 * Bei Massenänderungen (bexio-Abgleich, Import) wird die Seite nur einmal am Ende der Anfrage geleert.
	 */
	public static function weapon_sale_changed() {
		self::bump_picker();
		if ( ! self::$page_purge_pending ) {
			self::$page_purge_pending = true;
			add_action( 'shutdown', array( __CLASS__, 'purge_page_cache' ) );
		}
	}

	/** 1.0.28: Waffen, deren Seiten /konfigurator/?waffe=<id> am Ende der Anfrage aus dem Seiten-Cache fallen. */
	private static $weapon_purge = array();

	/**
	 * 1.0.28 (Viktor 31.12.): _ak-Feld, Rolle oder Lieferzeit einer Waffe geändert: am Ende der Anfrage gezielt die
	 * Kopien von /konfigurator/?waffe=<id>… aus WP Super Cache nehmen (einmal je Waffe und Anfrage).
	 */
	public static function queue_weapon_pages( $weapon_id ) {
		$weapon_id = (int) $weapon_id;
		if ( $weapon_id <= 0 ) {
			return;
		}
		if ( ! self::$weapon_purge ) {
			add_action( 'shutdown', array( __CLASS__, 'purge_weapon_pages_queued' ) );
		}
		self::$weapon_purge[ $weapon_id ] = true;
	}

	/** 1.0.28: Ausstehendes aus queue_weapon_pages() abarbeiten. */
	public static function purge_weapon_pages_queued() {
		$ids                = array_keys( self::$weapon_purge );
		self::$weapon_purge = array();
		foreach ( $ids as $id ) {
			self::purge_weapon_pages( $id );
		}
	}

	/**
	 * 1.0.28 (Viktor 31.12.): Kopien der Konfigurator-Seite mit ?waffe=<id> aus dem Cache von WP Super Cache löschen,
	 * ohne die übrigen Seiten (andere Waffen, Waffenauswahl) anzufassen.
	 * WP Super Cache legt Seiten mit GET-Parametern nicht als Supercache-Datei ab, sondern als wp-cache-Datei mit
	 * Meta-Datei («meta-wp-cache-<key>.php» im Supercache-Ordner der Seite, ältere Versionen «meta/wp-cache-<key>.php»
	 * im Cache-Ordner). wpsc_delete_url_cache() lehnt Adressen mit «?» ab, wpsc_delete_post_cache() leert die ganze
	 * Seite. Darum: Meta-Dateien lesen (Format von WP Super Cache: 15 Zeichen PHP-Sperre, dann JSON mit «uri»),
	 * nur Einträge löschen, deren uri der Pfad der Konfigurator-Seite mit Parameter waffe=<id> ist.
	 *
	 * @return int|false Anzahl gelöschter Seiten, false = WP Super Cache nicht aktiv oder keine Konfigurator-Seite.
	 */
	public static function purge_weapon_pages( $weapon_id ) {
		$weapon_id = (int) $weapon_id;
		$page_id   = (int) get_option( 'ak_page_id' );
		$cache     = isset( $GLOBALS['cache_path'] ) ? (string) $GLOBALS['cache_path'] : '';
		if ( $weapon_id <= 0 || ! $page_id || '' === $cache || ! function_exists( 'get_supercache_dir' ) ) {
			return false;
		}
		$path = (string) wp_parse_url( (string) get_permalink( $page_id ), PHP_URL_PATH );
		if ( '' === $path ) {
			return false;
		}
		$path   = trailingslashit( $path );
		$folder = function_exists( 'wpsc_supercache_folder_path' ) ? wpsc_supercache_folder_path( $path ) : strtolower( str_replace( '..', '', $path ) );
		$dirs   = array(
			// Neuere Versionen: im Supercache-Ordner der Seite, Daten = Name ohne «meta-».
			array( trailingslashit( get_supercache_dir() . ltrim( $folder, '/' ) ), 'meta-*.php', 'meta-' ),
			// Ältere Versionen: Cache-Ordner, Meta in «meta/» mit gleichem Namen.
			array( trailingslashit( isset( $GLOBALS['blog_cache_dir'] ) ? (string) $GLOBALS['blog_cache_dir'] : $cache ) . 'meta/', 'wp-cache-*.php', '' ),
		);
		$root = realpath( $cache );
		$n    = 0;
		foreach ( $dirs as $d ) {
			list( $dir, $pattern, $prefix ) = $d;
			$real = realpath( $dir );
			if ( ! $real || ! $root || 0 !== strpos( $real, $root ) ) {
				continue; // nur innerhalb des Cache-Ordners von WP Super Cache
			}
			foreach ( (array) glob( trailingslashit( $real ) . $pattern ) as $meta_file ) {
				$meta = json_decode( (string) substr( (string) @file_get_contents( $meta_file ), 15 ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( ! is_array( $meta ) || empty( $meta['uri'] ) || ! self::uri_is_weapon_page( (string) $meta['uri'], $path, $weapon_id ) ) {
					continue;
				}
				$name = basename( $meta_file );
				$data = '' === $prefix ? dirname( dirname( $meta_file ) ) . '/' . $name : dirname( $meta_file ) . '/' . substr( $name, strlen( $prefix ) );
				@unlink( $meta_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				if ( is_file( $data ) ) {
					@unlink( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				}
				$n++;
			}
		}
		do_action( 'ak_weapon_pages_purged', $weapon_id, $n );
		return $n;
	}

	/** 1.0.28: Ist die gespeicherte uri (Host + Anfrage) die Konfigurator-Seite mit waffe=<id>? */
	public static function uri_is_weapon_page( $uri, $page_path, $weapon_id ) {
		$q = strpos( $uri, '?' );
		if ( false === $q ) {
			return false;
		}
		$u_path = substr( $uri, 0, $q );
		$slash  = strpos( $u_path, '/' );
		$u_path = false === $slash ? '' : trailingslashit( substr( $u_path, $slash ) ); // Host vorne abschneiden
		if ( strtolower( $u_path ) !== strtolower( trailingslashit( $page_path ) ) ) {
			return false;
		}
		parse_str( (string) substr( $uri, $q + 1 ), $args );
		return isset( $args['waffe'] ) && is_scalar( $args['waffe'] ) && (string) (int) $weapon_id === (string) $args['waffe'];
	}

	/** Ab 1.0.24 (H11): Konfigurator-Seite aus dem Cache von WP Super Cache nehmen (falls das Plugin aktiv ist). */
	public static function purge_page_cache() {
		self::$page_purge_pending = false;
		$page_id = (int) get_option( 'ak_page_id' );
		if ( ! $page_id ) {
			return false;
		}
		if ( function_exists( 'wpsc_delete_post_cache' ) ) {
			wpsc_delete_post_cache( $page_id );
		} elseif ( function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $page_id );
		} else {
			return false;
		}
		do_action( 'ak_page_cache_purged', $page_id );
		return true;
	}

	/** Ab 1.0.21: Ausstehendes schreiben (am Ende der Anfrage und vor dem Lesen des Zählers). */
	public static function bump_picker_late() {
		if ( self::$picker_pending ) {
			self::write_picker_gen();
		}
	}

	private static function write_picker_gen() {
		self::$picker_pending = false;
		self::$picker_read    = false;
		self::$picker_bumped  = time();
		update_option( 'ak_picker_gen', (int) get_option( 'ak_picker_gen', 0 ) + 1, false );
	}

	/** Ab 1.0.21: Zähler für den Schlüssel der Waffenauswahl (AK_Frontend::picker_key). */
	public static function picker_gen() {
		self::bump_picker_late();
		self::$picker_read = true;
		return (int) get_option( 'ak_picker_gen', 0 );
	}

	/**
	 * Ab 1.0.21: Haken für den Speicher der Waffenauswahl. Bewusst breit: jedes Feld, jeder Begriff und jeder Status
	 * eines Produkts oder einer Variante (Name, Preis, Lager, Bild, eingerichtet, Rolle …), Bilder, und der Merker
	 * «Auswahl leer», wenn er wechselt. Was nicht erfasst ist (z.B. Steuer-Einstellungen), gilt nach PICKER_TTL neu.
	 */
	public static function picker_cache_hooks() {
		$product = function ( $post_id ) {
			return in_array( get_post_type( (int) $post_id ), array( 'product', 'product_variation' ), true );
		};
		// 1.0.26 (Ivo Punkt 5): nur Felder, die die Waffenauswahl zeigt oder die über sie entscheiden (Whitelist,
		// picker_meta_relevant), und nur bei Waffen (die Auswahl zeigt nur Waffen; Änderungen an Teilen wirken über
		// ak_cache_ver und den Merker «Auswahl leer», beide im Schlüssel). Bis 1.0.25 löste jedes Feld jedes Produkts
		// aus (bexio-Lager, Google-Feed _wc_gla_*, Zeitstempel), danach plante jedes Mal ak_warm_cache.
		$meta = function ( $meta_id, $object_id, $meta_key ) use ( $product ) {
			if ( self::picker_meta_relevant( $meta_key ) && $product( $object_id ) && ( '_ak_role' === $meta_key || 'waffe' === self::role( (int) $object_id ) ) ) {
				self::bump_picker();
			}
		};
		add_action( 'added_post_meta', $meta, 10, 3 );
		add_action( 'updated_post_meta', $meta, 10, 3 );
		add_action( 'deleted_post_meta', $meta, 10, 3 );
		$weapon = function ( $post_id ) use ( $product ) {
			return $product( $post_id ) && 'waffe' === self::role( (int) $post_id );
		};
		$post = function ( $post_id ) use ( $weapon ) {
			if ( $weapon( $post_id ) ) {
				self::bump_picker();
			}
		};
		// 1.0.26: Begriffe nur, wenn sich die Zuordnung wirklich ändert (WooCommerce setzt sie bei jedem Speichern neu).
		add_action(
			'set_object_terms',
			function ( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) use ( $weapon ) {
				$new = array_map( 'intval', (array) $tt_ids );
				$old = array_map( 'intval', (array) $old_tt_ids );
				sort( $new );
				sort( $old );
				if ( $new !== $old && $weapon( $object_id ) ) {
					self::bump_picker();
				}
			},
			10,
			6
		);
		// 1.0.26: statt save_post (jedes Speichern) nur Status und Titel (Name, Sortierung) sowie Hauptprodukt.
		add_action(
			'transition_post_status',
			function ( $new_status, $old_status, $p ) use ( $post ) {
				if ( $new_status !== $old_status && $p instanceof WP_Post ) {
					$post( $p->ID );
				}
			},
			10,
			3
		);
		add_action(
			'post_updated',
			function ( $post_id, $after, $before ) use ( $post ) {
				if ( $after instanceof WP_Post && $before instanceof WP_Post && ( $after->post_title !== $before->post_title || (int) $after->post_parent !== (int) $before->post_parent ) ) {
					$post( $post_id );
				}
			},
			10,
			3
		);
		add_action( 'before_delete_post', $post );
		add_action( 'trashed_post', $post );
		add_action( 'untrashed_post', $post );
		add_action( 'edit_attachment', array( __CLASS__, 'bump_picker' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'bump_picker' ) );
		// 1.0.22 (Ivo B1): Bild in der Mediathek bearbeitet (drehen, zuschneiden, wp_save_image) oder Grössen neu
		// erzeugt: ändert nur Felder am Anhang (Datei, Metadaten mit den Grössen), nicht am Produkt.
		$file = function ( $meta_id, $object_id, $meta_key ) {
			if ( in_array( $meta_key, array( '_wp_attached_file', '_wp_attachment_metadata' ), true ) && 'attachment' === get_post_type( (int) $object_id ) ) {
				self::bump_picker();
			}
		};
		add_action( 'added_post_meta', $file, 10, 3 );
		add_action( 'updated_post_meta', $file, 10, 3 );
		$mark = function ( $option ) {
			return 0 === strpos( (string) $option, self::EMPTY_MARK );
		};
		$empty = function ( $v ) {
			return is_array( $v ) && ! empty( $v['e'] );
		};
		// Neuer Merker: nur «leer» blendet eine Waffe aus (unbekannt erscheint wie nicht leer).
		add_action(
			'added_option',
			function ( $option, $value ) use ( $mark, $empty ) {
				if ( $mark( $option ) && $empty( $value ) ) {
					self::bump_picker();
				}
			},
			10,
			2
		);
		add_action(
			'updated_option',
			function ( $option, $old, $value ) use ( $mark, $empty ) {
				if ( $mark( $option ) && $empty( $old ) !== $empty( $value ) ) {
					self::bump_picker();
				}
			},
			10,
			3
		);
		add_action(
			'deleted_option',
			function ( $option ) use ( $mark ) {
				if ( $mark( $option ) ) {
					self::bump_picker();
				}
			}
		);
	}

	/**
	 * Ab 1.0.26 (Ivo Punkt 5): Felder eines Produkts, die die fertige Waffenauswahl betreffen (Whitelist): eigene _ak_-Felder
	 * (ausser Prüfliste _ak_checked), Preis (auch Aktion, Steuer), Lagerstatus, Artikelnummer (Suche), Bild, Attribute.
	 * Nicht: _stock (Menge, zeigt die Auswahl nicht; der Lagerstatus hat ein eigenes Feld), _wc_gla_*, _bws_*, _bexio_*,
	 * _edit_lock, _edit_last, total_sales, Zeitstempel und alles andere ohne Bezug zur Darstellung.
	 */
	const PICKER_META = array( '_price', '_regular_price', '_sale_price', '_tax_status', '_tax_class', '_stock_status', '_sku', '_thumbnail_id', '_product_attributes' );

	public static function picker_meta_relevant( $meta_key ) {
		$key = (string) $meta_key;
		if ( 0 === strpos( $key, '_ak_' ) ) {
			return ! in_array( $key, array( '_ak_checked', '_ak_fp' ), true );
		}
		return in_array( $key, self::PICKER_META, true ) || 0 === strpos( $key, 'attribute_' );
	}

	/** Ab 1.0.20: Ist die Taxonomie für die Filter der Waffenauswahl relevant (Kategorie, Marke, Attribute)? */
	public static function facet_taxonomy( $taxonomy ) {
		$taxonomy = (string) $taxonomy;
		return 0 === strpos( $taxonomy, 'pa_' ) || in_array( $taxonomy, array( 'product_cat', 'product_brand' ), true );
	}

	/**
	 * Ab 1.0.20: Filter-Speicher der Waffenauswahl (AK_Frontend::facets_for, Option ak_weapons_cache) ganz ungültig
	 * machen, wenn sich etwas ändert, das viele Waffen betrifft: Name, Eltern oder Reihenfolge eines Begriffs
	 * (Kategorie, Marke, Attributwert) und Attribut-Einstellungen. Änderungen an einer einzelnen Waffe (Kategorie,
	 * Marke, Attribute) erkennt der Fingerabdruck je Waffe (AK_Frontend::facet_print) ohne Haken.
	 * Welche Waffen erscheinen (Status, eingerichtet, Auswahl leer), wird weiterhin bei jedem Aufruf frisch geprüft.
	 */
	public static function weapons_cache_hooks() {
		$bump = array( 'AK_Frontend', 'bump_weapons_cache' );
		$term = function ( $term, $tt_id, $taxonomy ) use ( $bump ) {
			if ( self::facet_taxonomy( $taxonomy ) ) {
				call_user_func( $bump );
			}
		};
		add_action( 'edited_term', $term, 10, 3 );
		add_action( 'delete_term', $term, 10, 3 );
		// Reihenfolge der Attributwerte (Ziehen in der Begriffsliste) bestimmt die Reihenfolge in get_attribute().
		$order = function ( $meta_id, $object_id, $meta_key ) use ( $bump ) {
			if ( 'order' === $meta_key || 0 === strpos( (string) $meta_key, 'order_' ) ) {
				call_user_func( $bump );
			}
		};
		add_action( 'added_term_meta', $order, 10, 3 );
		add_action( 'updated_term_meta', $order, 10, 3 );
		add_action( 'deleted_term_meta', $order, 10, 3 );
		add_action( 'woocommerce_attribute_updated', $bump );
		add_action( 'woocommerce_attribute_deleted', $bump );
	}

	/**
	 * Ein Produkt hat sich geändert: Cache je nach Rolle leeren.
	 * Änderung der Rolle selbst oder Unklarheit: ganzer Cache (sicher).
	 *
	 * @param bool $part_relevant 1.0.26.2: false = Änderung, die der Konfigurator bei Teilen nicht liest (Begriffe oder
	 *                            Attribute ausserhalb CONFIG_TAXONOMIES): bei Teilen kein bump_cache(). Waffen: wie bisher.
	 */
	public static function product_changed( $product_id, $what = '', $part_relevant = true ) {
		if ( ! $product_id || ! in_array( get_post_type( $product_id ), array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		if ( '_ak_role' === $what ) {
			// 1.0.20 (Ivo F1): Rolle «waffe» gesetzt oder entfernt (sonst keine Rolle): betrifft nur diese Waffe.
			$old = isset( self::$old_roles[ $product_id ] ) ? self::$old_roles[ $product_id ] : '';
			unset( self::$old_roles[ $product_id ] );
			$old = in_array( $old, self::ROLES, true ) ? $old : '';
			$new = self::role( $product_id );
			if ( 'waffe' === $old || 'waffe' === $new ) {
				$parent = self::parent_of( $product_id );
				self::queue_weapon_pages( $parent ? $parent : $product_id ); // 1.0.28: Rolle einer Waffe
			}
			if ( in_array( $old, array( '', 'waffe' ), true ) && in_array( $new, array( '', 'waffe' ), true ) ) {
				if ( $old !== $new ) {
					$parent = self::parent_of( $product_id );
					self::drop_weapon( $parent ? $parent : $product_id );
				}
				return;
			}
			self::request_bump( 'Rolle ' . $old . '->' . $new, $product_id, true );
			return;
		}
		$role = self::role( $product_id );
		if ( '' === $role ) {
			return; // Kein Konfigurator-Produkt: Auswahl unverändert.
		}
		if ( ! $part_relevant && 'waffe' !== $role ) {
			return; // 1.0.26.2: Teil, Begriff/Attribut wird nicht gelesen (z.B. Material): kein Neubau aller Waffen.
		}
		if ( 'waffe' === $role && in_array( $what, array( '_price', 'status', '_stock_status', 'stock' ), true ) ) {
			// 1.0.24 (H11): Preis oder Kaufbarkeit einer Waffe. Ivo H13: auch Lagerstatus (nicht lieferbare Waffe fällt
			// aus der Auswahl, «an Lager» bestimmt die Reihenfolge), sonst zeigt die Seite im Cache sie weiter.
			self::weapon_sale_changed();
		}
		if ( in_array( $what, self::STOCK_PRICE_KEYS, true ) ) {
			// 1.0.20 (Ivo F1): Lager und Preis ändern die passenden Teile nicht (siehe STOCK_PRICE_KEYS).
			if ( 'waffe' !== $role && '_price' === $what && self::purchasable_changed( $product_id, $role ) ) {
				self::request_bump( 'kaufbar', $product_id, true );
			}
			return;
		}
		if ( 'waffe' === $role ) {
			$parent = self::parent_of( $product_id );
			self::drop_weapon( $parent ? $parent : $product_id );
			return;
		}
		self::request_bump( (string) $what, $product_id, in_array( $what, array( 'status', 'delete' ), true ) );
	}

	// ------------------------------------------------------------------------------------------
	// 1.0.27 (Kai, 26.12.): Neubau nur bei wirksamer Änderung, Grund im Log, gebündelt
	// ------------------------------------------------------------------------------------------

	/** Teile, deren gelesene Attribute in dieser Anfrage geändert wurden (ID => Auslöser). */
	private static $attr_queue = array();
	/** Teile, deren Fingerabdruck am Ende der Anfrage neu gespeichert wird (nach einem Neubau aus anderem Grund). */
	private static $fp_refresh = array();
	private static $attr_hooked = false;
	private static $attr_busy   = false;

	/** Sekunden zwischen zwei Neubauten aller Waffen (Filter ak_bump_debounce, 0 = sofort wie bis 1.0.26). */
	const BUMP_DEBOUNCE = 600;

	/**
	 * Ab 1.0.27: Ein Attribut einer gelesenen Taxonomie (pa_montage, pa_laenge …) wurde gesetzt. Live 25.12. (Texter-Runde):
	 * 73 Neubauten in 4,5 h, fast alle, weil Texter pa_laenge oder pa_montage an Teilen ergänzten, die ihre Länge oder
	 * Schnittstelle schon im eigenen Feld (_ak_laenge, _ak_schnittstelle) haben: das Attribut ist dort nur Ersatz und
	 * ändert nichts. Darum bei Teilen erst am Ende der Anfrage vergleichen, was der Konfigurator tatsächlich liest
	 * (attr_fingerprint), und nur bei einem Unterschied neu bauen. Waffen: wie bisher sofort (nur diese Waffe).
	 */
	public static function attr_changed( $product_id, $what ) {
		$product_id = (int) $product_id;
		if ( ! $product_id || ! in_array( get_post_type( $product_id ), array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		$role = self::role( $product_id );
		if ( '' === $role ) {
			return;
		}
		if ( 'waffe' === $role ) {
			self::product_changed( $product_id, $what );
			return;
		}
		$id = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : $product_id;
		self::$attr_queue[ $id ] = (string) $what;
		if ( ! self::$attr_hooked ) {
			self::$attr_hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'attr_flush' ), 5 );
		}
	}

	/**
	 * Ab 1.0.27: Was der Konfigurator an einem Teil aus Attributen liest (über dieselben Funktionen wie beim Rechnen),
	 * bei variablen Teilen samt Varianten. Felder _ak_ haben Vorrang, darum ändert ein Attribut hinter einem eigenen
	 * Feld den Abdruck nicht. Kategorie und Produkttyp sind nicht enthalten (lösen weiterhin direkt aus).
	 */
	public static function attr_fingerprint( $product_id ) {
		$ids = array( (int) $product_id );
		$p   = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $product_id ) : null;
		if ( $p && $p->is_type( 'variable' ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $p->get_children() ) );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				self::role( $id ),
				self::interfaces( $id ),
				self::outputs( $id ),
				self::tube( $id ),
				self::length_mm( $id ),
				self::caliber_mm( $id ),
				self::caliber_text( $id ),
				self::optic_depth( $id ),
				self::hub_attribute( $id ),
				self::thread_attribute( $id ),
				self::brand( $id ),
				class_exists( 'AK_Erwerb' ) ? AK_Erwerb::terms( $id ) : array(),
				class_exists( 'AK_Erwerb' ) ? AK_Erwerb::magazine( $id ) : 0,
			);
		}
		return md5( (string) wp_json_encode( $out ) );
	}

	/** Ab 1.0.27: Fingerabdruck still speichern (eigenes Feld, in CACHE_IGNORE_META). */
	private static function store_fp( $id, $fp ) {
		if ( get_post_meta( $id, '_ak_fp', true ) !== $fp ) {
			update_post_meta( $id, '_ak_fp', $fp );
		}
	}

	/** Ab 1.0.27: Warteschlange abarbeiten (Ende der Anfrage, vor dem Lesen von ak_cache_ver). */
	public static function attr_flush() {
		if ( self::$attr_busy ) {
			return;
		}
		self::$attr_busy = true;
		$queue            = self::$attr_queue;
		$refresh          = self::$fp_refresh;
		self::$attr_queue = array();
		self::$fp_refresh = array();
		foreach ( $queue as $id => $what ) {
			if ( ! get_post( $id ) ) {
				continue;
			}
			$old = (string) get_post_meta( $id, '_ak_fp', true );
			$new = self::attr_fingerprint( $id );
			if ( $old !== $new ) {
				// Ohne gespeicherten Abdruck (erstes Mal) sicherheitshalber neu bauen.
				self::request_bump( $what . ( '' === $old ? ' (erstmals)' : '' ), $id );
			} elseif ( defined( 'AK_BUMP_LOG' ) && AK_BUMP_LOG ) {
				error_log( '[AK] kein Neubau: ' . $what . ' ' . $id . ' (Konfigurator liest dasselbe)' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
			self::store_fp( $id, $new );
			unset( $refresh[ $id ] );
		}
		foreach ( array_keys( $refresh ) as $id ) {
			if ( get_post( $id ) && self::role( $id ) && 'waffe' !== self::role( $id ) ) {
				self::store_fp( $id, self::attr_fingerprint( $id ) );
			}
		}
		self::$attr_busy = false;
	}

	/**
	 * Ab 1.0.27: Neubau aller Waffen anfordern. Schreibt «[AK] bump: <Grund> <Produkt>» ins Log und bündelt: liegt der
	 * letzte Neubau weniger als BUMP_DEBOUNCE Sekunden zurück, wird er per Cron (ak_bump_flush) nachgeholt, so dass eine
	 * Texter-Runde höchstens einen Neubau je 10 Minuten auslöst. Status, Löschen, Rolle und Kaufbarkeit: sofort.
	 */
	public static function request_bump( $reason, $product_id = 0, $now = false ) {
		$product_id = (int) $product_id;
		if ( $product_id && self::role( $product_id ) && 'waffe' !== self::role( $product_id ) ) {
			$id                       = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : $product_id;
			self::$fp_refresh[ $id ] = true;
			if ( ! self::$attr_hooked ) {
				self::$attr_hooked = true;
				add_action( 'shutdown', array( __CLASS__, 'attr_flush' ), 5 );
			}
		}
		if ( self::$bumped ) {
			return;
		}
		$gap  = max( 0, (int) apply_filters( 'ak_bump_debounce', self::BUMP_DEBOUNCE ) );
		$last = (int) get_option( 'ak_bump_last', 0 );
		$wait = ( ! $now && $gap > 0 && $last > 0 && time() - $last < $gap ) ? $last + $gap : 0;
		error_log( '[AK] bump: ' . $reason . ' ' . $product_id . ( $wait ? ' (gebündelt bis ' . gmdate( 'H:i', $wait ) . ' UTC)' : '' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		if ( $wait ) {
			if ( ! get_option( 'ak_bump_pending' ) ) {
				update_option( 'ak_bump_pending', time(), false );
			}
			if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'ak_bump_flush' ) ) {
				wp_schedule_single_event( $wait, 'ak_bump_flush' );
			}
			return;
		}
		update_option( 'ak_bump_last', time(), false );
		delete_option( 'ak_bump_pending' );
		self::bump_cache();
	}

	/** Ab 1.0.27 (Cron ak_bump_flush): gebündelten Neubau ausführen. */
	public static function bump_flush() {
		if ( ! get_option( 'ak_bump_pending' ) ) {
			return;
		}
		delete_option( 'ak_bump_pending' );
		update_option( 'ak_bump_last', time(), false );
		error_log( '[AK] bump: gebündelt ausgeführt' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		self::bump_cache();
	}

	/** Ab 1.0.27 (Cron ak_fp_fill): Fingerabdrücke aller Teile einmalig anlegen, 300 je Lauf, ohne Neubau. */
	public static function fp_fill() {
		global $wpdb;
		$after = (int) get_option( 'ak_fp_fill_pos', 0 );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_ak_role' AND m.meta_value <> 'waffe' AND m.meta_value <> '' AND p.post_type = 'product' AND m.post_id > %d ORDER BY m.post_id LIMIT 300", $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( '' === (string) get_post_meta( $id, '_ak_fp', true ) ) {
				self::store_fp( $id, self::attr_fingerprint( $id ) );
			}
			$after = $id;
		}
		if ( count( $ids ) < 300 ) {
			update_option( 'ak_fp_done', self::code_version(), false );
			delete_option( 'ak_fp_fill_pos' );
			return;
		}
		update_option( 'ak_fp_fill_pos', $after, false );
		wp_schedule_single_event( time() + 60, 'ak_fp_fill' );
	}

	/**
	 * Ab 1.0.20: Ist ein Teil durch eine Preisänderung kaufbar geworden oder nicht mehr kaufbar (leerer Preis)?
	 * Vergleicht die zwischengespeicherte Liste der Rolle (products_by_role) mit dem jetzigen Stand.
	 */
	public static function purchasable_changed( $product_id, $role ) {
		$id     = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : (int) $product_id;
		$p      = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		if ( ! $p ) {
			return true;
		}
		$live = 'publish' === get_post_status( $id ) && self::is_ready( $id ); // wie query_role()
		if ( $p->is_type( 'variable' ) ) {
			$cands = array_map( 'intval', $p->get_children() );
			$now   = $live ? self::variations( $id ) : array();
		} else {
			$cands = array( $id );
			$now   = ( $live && $p->is_purchasable() ) ? array( $id ) : array();
		}
		$listed = array_values( array_intersect( $cands, self::products_by_role( $role ) ) );
		sort( $listed );
		sort( $now );
		return $listed !== $now;
	}

	/** Nur den Eintrag einer Waffe verwerfen (Teile-Listen bleiben gültig). */
	public static function drop_weapon( $weapon_id ) {
		$weapon_id = (int) $weapon_id;
		unset( self::$options_memo[ $weapon_id ] );
		delete_transient( 'ak_opt_' . $weapon_id );
		self::delete_stored_options( $weapon_id ); // 1.0.26: Sicherung gehört zum Eintrag.
		// 1.0.20: Merker «Auswahl leer» gehört zum Eintrag. Die Waffe selbst hat sich geändert (Schnittstellen, Rolle …),
		// der alte Wert gilt nicht mehr: «unbekannt», bis neu gerechnet (Waffe erscheint, Sackgasse erst danach weg).
		delete_option( self::EMPTY_MARK . $weapon_id );
		self::schedule_warm();
	}

	public static function schedule_warm() {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'ak_warm_cache' ) ) {
			wp_schedule_single_event( time() + 60, 'ak_warm_cache' );
		}
	}

	/**
	 * Serverzeit 02.01.2027: Nur jeder VISIT_SAMPLE-te Besuch (zufällig) wird geschrieben und zählt dafür VISIT_SAMPLE.
	 * Die Reihenfolge der meistbesuchten Waffen bleibt im Mittel gleich, aber nicht mehr jeder ungecachte Aufruf schreibt
	 * die Option ak_visits (unter Last stauten sich die Schreibzugriffe auf dieselbe Zeile). 1 = jeder Besuch wie bisher.
	 */
	const VISIT_SAMPLE = 10;

	/** Besuch einer Waffe im Konfigurator zählen (für das Vorwärmen der meistbesuchten Waffen). */
	public static function note_visit( $weapon_id, $roll = null ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|preview|monitor/i', $ua ) ) {
			return false;
		}
		$roll = null === $roll ? wp_rand( 1, self::VISIT_SAMPLE ) : (int) $roll;
		if ( 1 !== $roll ) {
			return false;
		}
		$visits = get_option( 'ak_visits', array() );
		$visits = is_array( $visits ) ? $visits : array();
		$id     = (int) $weapon_id;
		$visits[ $id ] = ( isset( $visits[ $id ] ) ? (int) $visits[ $id ] : 0 ) + self::VISIT_SAMPLE;
		if ( count( $visits ) > 300 ) {
			arsort( $visits );
			$visits = array_slice( $visits, 0, 200, true );
		}
		update_option( 'ak_visits', $visits, false );
		return true;
	}

	/** Feste Vorwärm-Liste (Option ak_warm_fixed, Einstellungen), ab 1.0.9. */
	public static function warm_fixed() {
		$ids = get_option( 'ak_warm_fixed', array() );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
	}

	/** «13269, 32948» → array( 13269, 32948 ), höchstens 50 IDs. */
	public static function parse_warm_ids( $raw ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) $raw ) ) ) ) );
		return array_slice( $ids, 0, 50 );
	}

	/**
	 * Waffen zum Vorwärmen: zuerst die feste Liste (Kampagnenwaffen), dann die meistbesuchten,
	 * aufgefüllt mit weiteren Waffen bis WARM_TOP.
	 */
	public static function warm_list() {
		if ( ! class_exists( 'AK_Frontend' ) ) {
			return array();
		}
		$fixed = array_values(
			array_filter(
				self::warm_fixed(),
				function ( $id ) {
					return 'waffe' === self::role( $id ) && self::is_ready( $id );
				}
			)
		);
		$weapons = array_values( array_diff( AK_Frontend::weapons(), $fixed ) );
		$visits  = get_option( 'ak_visits', array() );
		$visits  = is_array( $visits ) ? $visits : array();
		$order   = array_flip( $weapons ); // Bei gleich vielen Besuchen: alphabetisch wie in der Waffenauswahl.
		usort(
			$weapons,
			function ( $a, $b ) use ( $visits, $order ) {
				$va = isset( $visits[ $a ] ) ? (int) $visits[ $a ] : 0;
				$vb = isset( $visits[ $b ] ) ? (int) $visits[ $b ] : 0;
				return $va !== $vb ? $vb - $va : $order[ $a ] - $order[ $b ];
			}
		);
		return array_merge( $fixed, array_slice( $weapons, 0, self::WARM_TOP ) );
	}

	/**
	 * Hintergrund (WP-Cron): Optionen der meistbesuchten Waffen vorrechnen, in Etappen von höchstens WARM_STAGE_SECONDS.
	 * 1.0.21: danach die fertige Waffenauswahl für Gäste neu rechnen, falls ungültig (AK_Frontend::refresh_picker).
	 */
	public static function warm_cache() {
		// 1.0.22 (Ausfall 14.12.): nie zwei Etappen gleichzeitig (Host-Cron und wp-cron.php, überlappende Läufe).
		if ( ! self::try_lock( self::WARM_LOCK, self::WARM_LOCK_TTL ) ) {
			self::schedule_warm();
			return;
		}
		// 1.0.26 (Ivo Punkt 4): Zeitbremse auch hier (wp-cron.php über HTTP hat dieselbe Grenze von 30 s), nicht in WP-CLI.
		$guard = self::guard( false, ( defined( 'WP_CLI' ) && WP_CLI ) ? 0.0 : self::page_deadline() );
		try {
			try {
				self::warm_stage();
			} catch ( AK_Busy $e ) {
				// Abgebrochene Waffe wurde nicht gespeichert: nächste Etappe später.
				self::schedule_next_stage(); // 1.0.26.2: Pause wie nach der Zeitgrenze.
				return;
			}
			if ( class_exists( 'AK_Frontend' ) ) {
				// 1.0.26.3: Teile des Vorrechnens vorher freigeben (live 25.12.: «Waffenauswahl g: Neubau im Hintergrund
				// abgebrochen (Speicher)» nach jeder Etappe, danach baute ein Besucher sie neu, rund 8 s).
				self::free_memory();
				AK_Frontend::refresh_picker(); // Rechnet nur, wenn der Gäste-Stand veraltet ist und niemand sonst rechnet.
			}
		} finally {
			self::guard_end( $guard );
			self::release_lock( self::WARM_LOCK );
		}
	}

	/** Ab 1.0.22: Sperre des Vorrechnens (warm_cache) und nach wie vielen Sekunden sie als verwaist gilt. */
	const WARM_LOCK     = 'ak_lock_warm';
	const WARM_LOCK_TTL = 120;

	/**
	 * Ab 1.0.22: höchstens so viele Sekunden je Etappe (bis 1.0.21: 20). Mit der Waffenauswahl danach (live rund 4,5 s)
	 * bleibt ein Lauf deutlich unter max_execution_time (live 30 s), auch wenn der Host-Cron wp-cron.php über HTTP aufruft.
	 */
	const WARM_STAGE_SECONDS = 10;

	/**
	 * Ab 1.0.26.2: Pause bis zur nächsten Etappe, wenn eine Etappe wegen Zeit- oder Speicherbremse abbricht (bis 1.0.26.1
	 * immer 30 s: nach einer Änderung an einem Teil lief das Vorrechnen live über eine Stunde praktisch ohne Pause,
	 * je Etappe rund 10 s CPU und 150 MB, 24.12.). Tagsüber (06–22 Uhr Ortszeit) länger, nachts kurz.
	 */
	const WARM_PAUSE_DAY   = 120;
	const WARM_PAUSE_NIGHT = 30;

	/** Ab 1.0.26.2: Pause bis zur nächsten Etappe (Sekunden), Filter ak_warm_pause. */
	public static function warm_pause() {
		$hour  = function_exists( 'current_time' ) ? (int) current_time( 'G' ) : (int) gmdate( 'G' );
		$pause = ( $hour >= 6 && $hour < 22 ) ? self::WARM_PAUSE_DAY : self::WARM_PAUSE_NIGHT;
		return function_exists( 'apply_filters' ) ? max( 10, (int) apply_filters( 'ak_warm_pause', $pause, $hour ) ) : $pause;
	}

	/** Ab 1.0.26.2: nächste Etappe planen (nach warm_pause()). */
	private static function schedule_next_stage() {
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time() + self::warm_pause(), 'ak_warm_cache' );
		}
	}

	/**
	 * Ab 1.0.26.2: Waffen, die das Vorrechnen noch rechnen muss, in dieser Reihenfolge: zuerst die der Vorwärm-Liste
	 * (warm_list: feste Liste, meistbesuchte), dann alle übrigen. «Schon gerechnet» heisst: Merker «Auswahl leer»
	 * (ak_emp_last_<id>) der aktuellen Version. store_result() schreibt ihn mit derselben Version zusammen mit der
	 * Sicherung ak_opt_db_<id>, drop_weapon() löscht beide. So muss für eine fertige Waffe weder der Transient (live im
	 * vollen APCu meist verdrängt) noch die Sicherung gelesen und entpackt werden. Bis 1.0.26.1 lud jede Etappe die
	 * ganze Vorwärm-Liste neu und schrieb sie in den APCu zurück.
	 *
	 * @return int[] Zu rechnende Waffen; leer = alles aktuell.
	 */
	public static function warm_todo() {
		if ( ! class_exists( 'AK_Frontend' ) ) {
			return array();
		}
		$missing = array();
		self::known_empty_map( AK_Frontend::weapons(), $missing );
		if ( ! $missing ) {
			return array();
		}
		$first = array_values( array_intersect( self::warm_list(), $missing ) );
		return array_merge( $first, array_values( array_diff( $missing, $first ) ) );
	}

	/**
	 * Ab 1.0.26.2: alle Teile (products_by_role je Rolle) mit wenigen Sammelabfragen laden (Beiträge, Felder, Begriffe).
	 * Sonst lädt die erste Waffe einer Etappe jedes Teil einzeln (lokal rund 2000 Abfragen, 2–4 s je Etappe).
	 *
	 * 1.0.26.3 (live 25.12.: jede Etappe «Speicherbremse bei 200–220 MB», «0 Waffen gerechnet»): in Häppchen zu
	 * PRIME_CHUNK Teilen. Eine einzige Abfrage über alle rund 4000 Teile hielt das ganze Ergebnis (Beiträge mit Text,
	 * rund 180 000 Felder) zusätzlich zum Objektcache im Speicher; lokal (4000 Teile) +168 MB statt +100 MB belegt.
	 * Filter ak_prime_parts (false = Teile einzeln laden wie bis 1.0.26.1).
	 */
	const PRIME_CHUNK = 200;

	public static function prime_parts() {
		if ( ! function_exists( '_prime_post_caches' ) ) {
			return;
		}
		if ( function_exists( 'apply_filters' ) && ! apply_filters( 'ak_prime_parts', true ) ) {
			return;
		}
		$ids = array();
		foreach ( array_diff( self::ROLES, array( 'waffe' ) ) as $role ) {
			$ids = array_merge( $ids, self::products_by_role( $role ) );
		}
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		self::prime_chunked( $ids );
		$parents = array();
		foreach ( $ids as $id ) {
			$parent = (int) wp_get_post_parent_id( $id ); // aus dem eben geladenen Beitrag, ohne Abfrage
			if ( $parent ) {
				$parents[ $parent ] = $parent;
			}
		}
		if ( $parents ) {
			self::prime_chunked( array_values( $parents ) );
		}
	}

	/** Ab 1.0.26.3: _prime_post_caches in Häppchen, Ergebnis der letzten Abfrage danach freigeben. */
	private static function prime_chunked( $ids ) {
		global $wpdb;
		foreach ( array_chunk( $ids, self::PRIME_CHUNK ) as $chunk ) {
			_prime_post_caches( $chunk, true, true );
			if ( is_object( $wpdb ) && method_exists( $wpdb, 'flush' ) ) {
				$wpdb->flush();
			}
		}
	}

	/**
	 * Eine Etappe des Vorrechnens (bis 1.0.20 warm_cache).
	 *
	 * 1.0.26.3 (live 25.12. mit 1.0.26.2: jede Etappe «Speicherbremse bei 200–220 MB», «0 Waffen gerechnet» nach 2–3 s):
	 * Die Speicherbremse wurde vor der ersten Waffe geprüft, also direkt nach prime_parts(), das alle Teile in den
	 * Speicher der Anfrage lädt (mit APCu Manager bleiben sie dort bis zum Ende). Damit lag jede Etappe schon vor der
	 * ersten Waffe über MEM_HARD, gab frei (die Teile waren verloren) und brach ab. Jetzt:
	 *  - Speicher der Waffen (facets_for) vor dem Laden der Teile freigeben.
	 *  - Bis zur ersten Waffe gilt nur die obere Grenze MEM_PICKER (Schutz vor dem Fatal), danach die Grenze
	 *    stage_cap(): der Stand nach der ersten Waffe (Teile geladen) plus MEM_GROW, mindestens MEM_HARD, höchstens
	 *    MEM_PICKER. Die Bremse fängt so Wachstum ab, nicht die einmal geladenen Teile.
	 *  - Kein Freigeben alle MEM_FREE_EVERY Waffen mehr (im bulk wächst der Speicher nicht mit jeder Waffe, jedes
	 *    Freigeben lud danach alle Teile neu und schrieb sie erneut in den APCu); nur noch über der Grenze.
	 */
	public static function warm_stage() {
		$start = microtime( true );
		$done  = 0;
		$left  = 0;
		$prev  = self::$mem_cap;
		self::log( 'Vorrechnen: Etappe Start (' . self::peak_mb() . ' MB)' ); // 1.0.26.1
		self::bulk( true ); // 1.0.26.2: Ergebnisse nur in die Datenbank, nicht in den (vollen) APCu.
		try {
			// 1.0.20: Filter-Speicher der Waffenauswahl (fehlende Einträge) im Hintergrund füllen.
			if ( class_exists( 'AK_Frontend' ) ) {
				AK_Frontend::facets_for( AK_Frontend::weapons() );
			}
			// 1.0.26.2: nur Waffen ohne aktuellen Stand (warm_todo), Vorwärm-Liste zuerst. Fortsetzen ergibt sich aus den
			// Merkern: was eine Etappe gerechnet hat, fehlt in der nächsten. Ist nichts mehr offen, endet der Lauf.
			$todo = self::warm_todo();
			$left = count( $todo );
			if ( $todo ) {
				self::free_memory(); // 1.0.26.3: Waffen (facets_for, warm_todo) vor den Teilen freigeben.
				self::$mem_cap = self::MEM_PICKER; // 1.0.26.3: bis zur ersten Waffe nur die obere Grenze (check_time).
				self::prime_parts();
			}
			foreach ( $todo as $w ) {
				// 1.0.26.1: Speicherbremse wie die Zeitgrenze der Etappe; 1.0.26.3: Grenze $mem_cap (siehe oben).
				if ( ( microtime( true ) - $start ) > self::WARM_STAGE_SECONDS || self::stage_memory_high( $done ) ) {
					self::schedule_next_stage();
					return;
				}
				$o = self::options_for_weapon( $w, false );
				// 1.0.26.2: Kam die Auswahl aus einer aktuellen Sicherung (ohne store_result), den Merker nachführen, sonst
				// bliebe die Waffe in warm_todo() und der Lauf endete nie.
				self::mark_empty( $w, $o );
				unset( $o );
				self::release( $w ); // 1.0.19: nicht alle Waffen im Speicher halten.
				++$done;
				--$left;
				if ( 1 === $done ) {
					self::$mem_cap = self::stage_cap( self::memory_ratio() );
				}
			}
		} finally {
			self::$mem_cap = $prev;
			self::bulk( false );
			self::log( 'Vorrechnen: Etappe Ende, ' . $done . ' Waffen gerechnet, ' . $left . ' offen, ' . round( microtime( true ) - $start, 1 ) . ' s, Peak ' . self::peak_mb() . ' MB' );
		}
	}

	/** Ab 1.0.26.3: Spielraum der Speicherbremse im Vorrechnen über dem Stand nach der ersten Waffe (Anteil am memory_limit). */
	const MEM_GROW = 0.1;

	/** Ab 1.0.26.3: Grenze der Speicherbremse im Vorrechnen aus dem Stand nach der ersten Waffe (Anteil, siehe warm_stage). */
	public static function stage_cap( $base ) {
		return max( self::MEM_HARD, min( self::MEM_PICKER, (float) $base + self::MEM_GROW ) );
	}

	/**
	 * Ab 1.0.26.3: Speicherbremse im Vorrechnen. Vor der ersten Waffe nur über MEM_PICKER (dann freigeben, reicht das,
	 * rechnet die Waffe mit einzeln geladenen Teilen), danach über $mem_cap ohne Freigeben: Wachstum über den Stand
	 * nach der ersten Waffe beendet die Etappe, die nächste beginnt mit leerem Speicher.
	 */
	private static function stage_memory_high( $done ) {
		if ( ! $done ) {
			return self::memory_high( self::MEM_PICKER );
		}
		$cap = self::$mem_cap > 0 ? self::$mem_cap : self::MEM_HARD;
		if ( self::memory_ratio() <= $cap ) {
			return false;
		}
		if ( ! self::$mem_logged ) {
			self::$mem_logged = true;
			self::log( 'Speicherbremse bei ' . round( memory_get_usage( true ) / 1048576 ) . ' MB (' . self::request_label() . ', Vorrechnen nach ' . (int) $done . ' Waffen)' );
		}
		return true;
	}

	const ROLES = array( 'waffe', 'montage', 'optik', 'magnifier', 'zubehoer' );

	/** Arten von Montagen: '' = für Optik mit Mittelrohr (Zielfernrohr). */
	const MOUNT_TYPES = array(
		''          => 'Optik mit Mittelrohr (Zielfernrohr)',
		'magnifier' => 'nur Magnifier',
		'footprint' => 'Adapterplatte / Erhöhung für Rotpunkt (Schiene auf Footprint)',
		// 1.0.23: Basis bzw. Schiene auf einer eigenen Aufnahme der Waffe (z.B. M1A, Marlin), Ausgang meist picatinny.
		// Darauf sitzt alles, was auf den Ausgang passt: Rotpunkt direkt, Zielfernrohr mit Montage, Magnifier.
		'basis'     => 'Basis / Schiene (eigene Aufnahme der Waffe, Ausgang z.B. picatinny: trägt Montage, Rotpunkt, Magnifier)',
	);

	/** Waffenarten: bestimmen die Auswahl im Konfigurator (Pistolen: Rotpunkt mit Footprint, Lauf, Unterschiene). */
	const WEAPON_TYPES = array(
		'langwaffe' => 'Langwaffe',
		'pistole'   => 'Pistole',
	);

	/** Lampe/Laser: für welche Waffenart (leer = automatisch aus dem Namen). */
	const PART_WEAPON_TYPES = array(
		'beide'     => 'Lang- und Kurzwaffen',
		'langwaffe' => 'nur Langwaffen',
		'pistole'   => 'nur Kurzwaffen (Pistole)',
	);

	/** Gruppen, die nach Waffenart getrennt werden. */
	const TYPED_GROUPS = array( 'lampe', 'laser' );

	/** Gruppen nur für Langwaffen (Pistolen haben keinen Handschutz für Frontgriff oder Zweibein). */
	const LONG_ONLY_GROUPS = array( 'handgriff', 'zweibein' );

	/** Plattformen (Waffe: eine, Teil: eine oder mehrere, leer = passt auf alle). */
	const PLATFORMS = array(
		'ar15'   => 'AR-15 / M4',
		'ar10'   => 'AR-10 / SR-25',
		'ak'     => 'AK (Kalaschnikow)',
		'repetierer' => 'Repetierer (Bolt Action)',
		'pistole'    => 'Pistole',
		'flinte'     => 'Flinte',
		'sig550'     => 'SIG 55x / 56x', // 1.0.26: live bei den SG55x/56x gesetzt, /ak/v1/setup verwarf den Wert bisher.
		'andere'     => 'andere',
	);

	/**
	 * Geschossdurchmesser in mm je Kaliber-Schreibweise (Reihenfolge egal, es gilt der grösste Treffer).
	 * Mündungsteile passen nur, wenn ihre Bohrung mindestens so gross ist wie das Kaliber der Waffe.
	 */
	const CALIBERS = array(
		'/\.50(?!\d)|\.50\s*bmg|12[.,]7\s*x/i'                              => 12.95,
		'/(?<![\d.,])\.45(?!\d)|(?<![\d.,])\.45\s*acp|11[.,]43/i'                => 11.5, // 1.0.13: nicht in «5.45».
		'/\.416(?!\d)/i'                                                     => 10.6,
		'/\.40(?!\d)|\.40\s*s\s*&?\s*w|(?<![.,])\b10\s*mm\b|(?<![.,])\b10mm|10x25/i' => 10.2,
		'/\.375(?!\d)|9[.,]3\s*x/i'                                          => 9.5,
		'/\.35[5-8](?!\d)|\.38(?!\d)|\.380(?!\d)|(?<![.,])\b9\s*mm|(?<![.,])\b9\s*x\s*(19|21|18|17)(?!\d)/i' => 9.1,
		'/\.338(?!\d)|8[.,]6\s*(x|mm|blk)/i'                                 => 8.6,
		'/\b8\s*x\s*(57|68|60)|\.32[3-5](?!\d)|(?<![.,])\b8\s*mm\b/i'                 => 8.2,
		'/\.303(?!\d)|7[.,]62\s*x\s*54|7[.,]7\s*x/i'                         => 7.9,
		'/\.30(?!\d)|\.30\s*cal|\.30[0-9](?!\d)|7[.,]62|7[.,]5\s*x\s*55/i'   => 7.8,
		'/(?<![.,])\b7\s*mm\b|\.28[04](?!\d)|\b7\s*x\s*(57|64|65)|7-08/i'       => 7.2,
		'/\.270(?!\d)|6[.,]8\s*(x|mm|spc|blk)?/i'                            => 7.0,
		'/6[.,]5\s*(x|mm|creed|prc|grendel)?|\.26[04](?!\d)/i'               => 6.7,
		'/\.25(?!\d)|\.25-|\.257(?!\d)/i'                                    => 6.5,
		'/(?<![.,])\b6\s*mm\b|\.243(?!\d)|\.24(?!\d)|6\s*arc|6\s*creedmoor/i'   => 6.2,
		'/\.22(?!\d)|\.22[0-9](?!\d)|5[.,]56|5[.,]45|5[.,]6\s*mm|5[.,]7\s*x\s*28|\b22\s*lr\b|\.204(?!\d)|\.17(?!\d)/i' => 5.7,
	);

	/**
	 * Kaliberklassen (für Schalldämpfer ab 1.0.8): Randfeuer (KK) und Pistolenkaliber.
	 * Alles andere Erkannte gilt als Gewehrkaliber (Zentralfeuer).
	 */
	const RIMFIRE_RE = '/\.22\s*(?:l\.?\s*r\b|long\s*rifle|wmr|win\.?\s*mag|magnum|mag\b|short|kurz)|\b22\s*(?:lr|wmr)\b|\.22(?!\d|\s*(?:-|hornet|k\s*-?\s*hornet|rem|win(?!\.?\s*mag)|swift|br\b|ppc|arc\b|nosler|creed|grendel|wylde|cal))|\.17\s*(?:hmr|hm2|mach|wsm)|5[.,]6\s*mm\s*l\.?\s*f\.?\s*b|\blfb\b|randfeuer|rimfire|kleinkaliber|\bkk\b/i';
	const PISTOL_RE  = '/(?<![.,])\b9\s*(?:x\s*(?:19|21|18|17)(?!\d)|mm(?![.,]?\d)|(?:para|luger|pb|kurz|makarov|browning))|\.380(?!\d)|\.38(?![\d-])|\.357(?!\d)|\.40(?![\d-])|(?<![.,])\b10\s*mm|\b10x25|(?<![\d.,])\.45(?![\d-])|\.44(?![\d-])|\.32\s*(?:acp|auto|s\s*&\s*w)|7[.,]65\s*(?:mm\s*)?(?:br|browning|para|x\s*(?:17|21))|5[.,]7\s*x\s*28|4[.,]6\s*x\s*30|7[.,]62\s*x\s*25|\.30\s*super|\.25\s*acp|6[.,]35\s*(?:mm|br|browning)/i';

	/** Abstand Rotpunkt – Magnifier in mm und erlaubte Abweichung der Achshöhe. */
	const MAG_GAP = 10;
	const MAG_TOL = 1.5;

	/** Steckplätze an der Waffe (ausser Optik, die den Hauptanker nutzt). */
	const SLOTS = array(
		'muendung' => 'Mündung',
		'unten'    => 'Schiene unten (Handschutz oder Pistolenrahmen)',
		'seite'    => 'Schiene seitlich/oben am Handschutz',
		'vorne'    => 'Schiene unten vorne (Zweibein)',
		'schaft'   => 'Schaftaufnahme',
		'griff'    => 'Aufnahme Pistolengriff',
	);

	/** Mündungskette in Reihenfolge: jedes Teil sitzt auf dem Ausgang des vorherigen. */
	const MUZZLE_CHAIN = array( 'muendungsaufsatz', 'blastregulator', 'hub', 'schalldaempfer' );

	/**
	 * Ab 1.0.14: Gewinde, die es links- und rechtsgängig gibt. Ohne Drehrichtung (z.B. «M13.5 x 1 mm», SIG MPX)
	 * bleibt der Wert «offen» gespeichert, wird aber mit nichts abgeglichen. Zuordnung nur mit -lh bzw. -rh.
	 */
	const THREADS_NEED_DIRECTION = array( 'm13.5x1' );

	/** Ab 1.0.14: Schienen unter Zielfernrohren ohne Mittelrohr (untereinander nicht kompatibel). */
	const OPTIC_RAILS = array( 'zeiss-schiene', 'swarovski-schiene' );

	/** Gewinde, die als HUB-Standard (Ausgang zum Schalldämpfer) gelten. */
	const HUB_STANDARDS = array( '1.375x24', '1.5x24', '1.5x18', '1.75x24' );

	/** Zubehörgruppen: Schlüssel => array( Steckplatz (mehrere mit Komma, erster passender gilt), Bezeichnung, Ebene ). */
	const GROUPS = array(
		'muendungsaufsatz' => array( 'muendung', 'Mündungsaufsatz', 2 ),
		// Ab 1.0.13: Blast Regulator (z.B. SureFire Warden). Sitzt auf dem Gewinde, dem Originalaufsatz oder dem Ausgang
		// eines Mündungsaufsatzes (QD), ist Kettenende (kein HUB/Dämpfer davor). Erwerb: nur eigenes Attribut (Julia: frei).
		'blastregulator' => array( 'muendung', 'Blast Regulator', 3 ),
		'hub'            => array( 'muendung', 'HUB (Schalldämpfer-Adapter)', 3 ),
		'schalldaempfer' => array( 'muendung', 'Schalldämpfer', 4 ),
		'handgriff'      => array( 'unten', 'Frontgriff (am Handschutz)', 3 ),
		'laser'          => array( 'seite,unten', 'Laser', 3 ),
		'lampe'          => array( 'unten,seite', 'Lampe (Waffenlicht)', 3 ),
		'zweibein'       => array( 'vorne,unten', 'Zweibein', 3 ),
		'schaft'         => array( 'schaft', 'Schulterstütze', 2 ),
		'griff'          => array( 'griff', 'Pistolengriff (beim Abzug)', 2 ),
		// Adapterschiene (z.B. M-LOK → Picatinny): kein eigener Schritt, wird beim Handgriff/Laser mitgewählt.
		'adapterschiene' => array( '', 'Adapterschiene (z.B. M-LOK auf Picatinny)', 2 ),
	);

	/** Gängige Schnittstellen (Vorschläge im Backend). */
	const KNOWN_INTERFACES = array(
		'picatinny'   => 'schiene',
		'rmr'         => 'optik',
		'dpp'         => 'optik',
		'rms'         => 'optik',
		'rmsc'        => 'optik',
		'acro'        => 'optik',
		'docter'      => 'optik',
		'micro'       => 'optik',
		'm-lok'       => 'schiene',
		'keymod'      => 'schiene',
		'1/2x28'      => 'gewinde',
		'5/8x24'      => 'gewinde',
		'm14x1-lh'    => 'gewinde',
		'm13.5x1-lh'  => 'gewinde',
		'm13.5x1-rh'  => 'gewinde',
		'm15x1'       => 'gewinde',
		'm16x1-lh'    => 'gewinde',
		'.578x28'     => 'gewinde',
		'1.375x24'    => 'gewinde',
		'1.5x24'      => 'gewinde',
		'1.75x24'     => 'gewinde',
		'3-lug'       => 'gewinde',
		'taper-lok'   => 'gewinde',
		'zeiss-schiene'     => 'optik',
		'swarovski-schiene' => 'optik',
		'ar15-buffer' => 'schaft',
		'ar15-griff'  => 'griff',
	);

	/** Schreibweisen, die auf eine Schnittstelle vereinheitlicht werden. */
	const ALIASES = array(
		'mlok'               => 'm-lok',
		'm-lock'             => 'm-lok',
		'mlock'              => 'm-lok',
		'picatiny'           => 'picatinny',
		'picatinnyschiene'   => 'picatinny',
		'picatinny-schiene'  => 'picatinny',
		'picatinnyrail'      => 'picatinny',
		'picatinny-rail'     => 'picatinny',
		'pica'               => 'picatinny',
		'mil-std-1913'       => 'picatinny',
		'1913'               => 'picatinny',
		'weaver/picatinny'   => 'picatinny',
		'key-mod'            => 'keymod',
		// Footprints für Rotpunkte (Pistolenschlitten, Adapterplatten).
		'rmr/sro'            => 'rmr',
		'trijiconrmr'        => 'rmr',
		'trijiconrmr/sro'    => 'rmr',
		'sro'                => 'rmr',
		'deltapointpro'      => 'dpp',
		'deltapoint'         => 'dpp',
		'leupolddeltapointpro' => 'dpp',
		'delta-point-pro'    => 'dpp',
		'leupold-dpp'        => 'dpp',
		'shieldrms'          => 'rms',
		'shieldrmsc'         => 'rmsc',
		'rms/rmsc'           => 'rms',
		'aimpointacro'       => 'acro',
		'docter/noblex'      => 'docter',
		'doctor/noblex'      => 'docter',
		'noblex'             => 'docter',
		'doctor'             => 'docter',
		'aimpointmicro'      => 'micro',
		'aimpoint-micro'     => 'micro',
		'microt1'            => 'micro',
		't1'                 => 'micro',
		't2'                 => 'micro',
		't1/t2'              => 'micro',
		// Ab 1.0.14: Zielfernrohr-Schienen (Zeiss ZM/VM und Swarovski SR passen nicht aufeinander).
		'zeissschiene'       => 'zeiss-schiene',
		'zeiss-rail'         => 'zeiss-schiene',
		'zeissrail'          => 'zeiss-schiene',
		'zm/vm'              => 'zeiss-schiene',
		'zm-vm'              => 'zeiss-schiene',
		'zeiss-zm/vm'        => 'zeiss-schiene',
		'swarovskischiene'   => 'swarovski-schiene',
		'swarovski-rail'     => 'swarovski-schiene',
		'swarovskirail'      => 'swarovski-schiene',
		'swarovskisr'        => 'swarovski-schiene',
		'swarovski-sr'       => 'swarovski-schiene',
		'sr-schiene'         => 'swarovski-schiene',
		'srschiene'          => 'swarovski-schiene',
		'sr-rail'            => 'swarovski-schiene',
	);

	/** Steckplätze einer Gruppe in Reihenfolge. */
	public static function group_slots( $group ) {
		if ( ! isset( self::GROUPS[ $group ] ) || '' === self::GROUPS[ $group ][0] ) {
			return array();
		}
		return explode( ',', self::GROUPS[ $group ][0] );
	}

	/** Elternprodukt einer Variante, sonst 0. */
	public static function parent_of( $product_id ) {
		static $cache = array();
		if ( ! isset( $cache[ $product_id ] ) ) {
			$cache[ $product_id ] = 'product_variation' === get_post_type( $product_id ) ? (int) wp_get_post_parent_id( $product_id ) : 0;
		}
		return $cache[ $product_id ];
	}

	/** Kaufbare Varianten eines variablen Produkts. */
	public static function variations( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$out = array();
		foreach ( $product->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			// 1.0.20 (Ivo F1): ohne Lagerprüfung (nicht lieferbare Varianten blendet available_options aus).
			// Nicht variation_is_visible(): das blendet je nach Shop-Einstellung auch ausverkaufte Varianten aus.
			if ( $v && 'publish' === $v->get_status() && $v->is_purchasable() ) {
				$out[] = (int) $vid;
			}
		}
		return $out;
	}

	/**
	 * Testmodus: Konfigurator nur für Shop-Manager/Admins sichtbar.
	 * Standard an. Ausschalten mit der Option ak_testmode = 'no'.
	 */
	public static function visible_for_current_user() {
		if ( 'no' === get_option( 'ak_testmode', 'yes' ) ) {
			return true;
		}
		return current_user_can( 'manage_woocommerce' );
	}

	/** Liest einen Meta-Wert mit Präfix _ak_. */
	public static function meta( $product_id, $key, $default = '' ) {
		$value = get_post_meta( $product_id, '_ak_' . $key, true );
		if ( ( '' === $value || null === $value ) && self::parent_of( $product_id ) ) {
			// Varianten übernehmen die Einrichtung des Hauptprodukts.
			$value = get_post_meta( self::parent_of( $product_id ), '_ak_' . $key, true );
		}
		return ( '' === $value || null === $value ) ? $default : $value;
	}

	public static function role( $product_id ) {
		$role = self::meta( $product_id, 'role' );
		return in_array( $role, self::ROLES, true ) ? $role : '';
	}

	/** "x,y" -> array(x, y) als float oder null. */
	public static function point( $product_id, $key ) {
		$raw = self::meta( $product_id, $key );
		if ( ! is_string( $raw ) || false === strpos( $raw, ',' ) ) {
			return null;
		}
		list( $x, $y ) = array_map( 'floatval', explode( ',', $raw, 2 ) );
		return array( $x, $y );
	}

	/** Liste von Schnittstellen in Kleinbuchstaben. */
	public static function interfaces( $product_id ) {
		$list = self::split( self::meta( $product_id, 'schnittstelle' ) );
		// Attribut «Mündungsgewinde» = Eingang bei Mündungsaufsatz und Schalldämpfer.
		// Beim HUB ist es der Ausgang zum Schalldämpfer (siehe outputs()), der Eingang muss eingetragen werden.
		if ( ! $list && 'schalldaempfer' === self::group( $product_id ) ) {
			$list = self::hub_attribute( $product_id );
		}
		if ( ! $list && 'zubehoer' === self::role( $product_id ) && in_array( self::group( $product_id ), array( 'muendungsaufsatz', 'blastregulator', 'schalldaempfer' ), true ) ) {
			$list = self::thread_attribute( $product_id );
		}
		// HUB: Attributwerte, die kein HUB-Standard sind, gelten als Eingang (z.B. 1/2-28" neben 1.375x24 UNEF).
		if ( ! $list && 'hub' === self::group( $product_id ) ) {
			$list = array_values( array_diff( self::thread_attribute( $product_id ), self::HUB_STANDARDS ) );
		}
		// Schienenteile (Montage, Rotpunkt, Griff, Laser, Lampe, Zweibein): Attribut «Montage», z.B. Picatinny oder M-LOK.
		if ( ! $list && self::role( $product_id ) && 'waffe' !== self::role( $product_id ) && ! in_array( self::group( $product_id ), array_merge( self::MUZZLE_CHAIN, array( 'schaft', 'griff' ) ), true ) ) {
			$list = self::attribute_interfaces( $product_id );
		}
		return self::matchable( $list );
	}

	/** Schnittstellen aus dem Attribut «Montage» (nur bekannte Schienen und Footprints). */
	public static function attribute_interfaces( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}
		$known = array_keys( self::KNOWN_INTERFACES );
		return array_values( array_intersect( self::split( $product->get_attribute( 'pa_montage' ) ), $known ) );
	}

	/**
	 * Julia 01.01.2027: Kategorien, aus denen die Waffenart folgt, wenn das Feld «Waffenart» leer ist (genaue Namen wie im
	 * Shop, Stand Waffenliste 24.12.2026). Faustfeuerwaffe nur bei «Pistolen» und «Revolver». Alle übrigen Kategorien
	 * (Marken, «Gebrauchtwaffen / Occasionen», Kommission, «Luftpistolen / Luftgewehr», «Sale %» …) sagen nichts zur Art.
	 */
	const KAT_FAUST = array( 'Pistolen', 'Revolver' );
	const KAT_LANG  = array( 'Gewehre', 'Sturmgewehre', 'Präzisionsgewehre', 'Repetierer', 'Unterhebelrepetierer', 'Flinten' );

	/**
	 * Julia 02.01.2027: «Maschinenpistolen» heisst seit 30.12.2026 «Pistolenkaliber-Karabiner (PCC)». Der erste Name gilt,
	 * die übrigen sind Aliase (alter Name) und werden in Texten durch den ersten ersetzt.
	 */
	const KAT_PCC = array( 'Pistolenkaliber-Karabiner (PCC)', 'Maschinenpistolen' );

	/**
	 * PCC_SICHER: false = eine Waffe nur in PCC ohne erfasste Waffenart kommt in die Abklärung (in der Kategorie gibt es
	 * auch Pistolen ohne Schaft, z.B. TP9, GHM9-/APC9-Pistolen). Auf true stellen, sobald bei allen Waffen der Kategorie
	 * das Feld «Waffenart» erfasst ist: dann zählt PCC wie KAT_LANG als Langwaffe.
	 */
	const PCC_SICHER = false;

	/** Brace (Pistolen-Stabilisator) im Namen: Brace, Pistol Brace, Stabilizer/Stabiliser, Armstütze (Julia 02.01.2027). */
	const BRACE_RE = '/\bbrace\b|pistol[- ]?brace|stabili[sz]er|armst(ü|ue|u)tze/iu';

	/** Brace im Produktnamen (HTML-Entities werden aufgelöst). */
	public static function name_has_brace( $name ) {
		return (bool) preg_match( self::BRACE_RE, str_replace( "\u{00AD}", '', html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) ) ); // ohne weiche Trennstriche
	}

	/** Waffenart für die Auswahl im Konfigurator: Feld, sonst aus der Kategorie, bei Abklärung die Vermutung. */
	public static function weapon_type( $product_id ) {
		$i = self::weapon_type_info( $product_id );
		return '' !== $i['art'] ? $i['art'] : $i['vermutung'];
	}

	/**
	 * Waffenart mit Herkunft (Julia 01.01.2027). Rückgabe array(
	 *   art       => 'pistole' | 'langwaffe' | '' ('' = Abklärung durch Armatum, nicht raten),
	 *   quelle    => 'feld' | 'kategorie' | 'abklaerung',
	 *   vermutung => 'pistole' | 'langwaffe' (nur für die Auswahl der Teile, nie für den Erwerb; ohne Kategorie wie bis 1.0.28),
	 *   grund     => kurzer Text (Kategorie bzw. Grund der Abklärung) ).
	 * Ein erfasstes Feld hat immer Vorrang. Ohne Feld: genau eine Art aus KAT_FAUST/KAT_LANG = diese Art; keine Art
	 * (z.B. nur «Gebrauchtwaffen / Occasionen») oder ein Konflikt (Faust- und Langwaffen-Kategorie, Langwaffen-Kategorie
	 * mit Brace) = Abklärung. Nur PCC (auch Alias «Maschinenpistolen»): Abklärung, solange PCC_SICHER false ist, sonst
	 * wie KAT_LANG. Eine Faust- oder Langwaffen-Kategorie daneben entscheidet.
	 */
	public static function weapon_type_info( $product_id ) {
		$t = (string) self::meta( $product_id, 'waffenart' );
		if ( isset( self::WEAPON_TYPES[ $t ] ) ) {
			return array( 'art' => $t, 'quelle' => 'feld', 'vermutung' => $t, 'grund' => 'Feld «Waffenart»' );
		}
		$pid   = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : $product_id;
		$names = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
		$faust = array();
		$lang  = array();
		$pcc   = array();
		foreach ( is_wp_error( $names ) ? array() : (array) $names as $n ) {
			$n = trim( html_entity_decode( (string) $n, ENT_QUOTES, 'UTF-8' ) );
			if ( in_array( $n, self::KAT_FAUST, true ) ) {
				$faust[] = $n;
			} elseif ( in_array( $n, self::KAT_LANG, true ) ) {
				$lang[] = $n;
			} elseif ( in_array( $n, self::KAT_PCC, true ) ) {
				$pcc[] = self::KAT_PCC[0]; // Alias «Maschinenpistolen» = neuer Name
			}
		}
		if ( $pcc && self::PCC_SICHER ) {
			$lang = array_merge( $lang, $pcc );
		}
		$brace = 'yes' === (string) self::meta( $product_id, 'brace' ) || ( 'no' !== (string) self::meta( $product_id, 'brace' ) && self::name_has_brace( get_the_title( $pid ) ) );
		if ( $faust && ! $lang ) {
			return array( 'art' => 'pistole', 'quelle' => 'kategorie', 'vermutung' => 'pistole', 'grund' => 'Kategorie «' . $faust[0] . '»' );
		}
		if ( $lang && ! $faust && ! $brace ) {
			return array( 'art' => 'langwaffe', 'quelle' => 'kategorie', 'vermutung' => 'langwaffe', 'grund' => 'Kategorie «' . $lang[0] . '»' );
		}
		if ( $faust && $lang ) {
			$grund = 'Kategorien «' . $faust[0] . '» und «' . $lang[0] . '» widersprechen sich';
			$verm  = 'pistole';
		} elseif ( $lang ) {
			$grund = 'Kategorie «' . $lang[0] . '», aber mit Brace';
			$verm  = 'pistole';
		} elseif ( $pcc ) {
			// PCC_SICHER = false: Pistole ohne Schaft oder Karabiner? Für die Teile-Auswahl wie bisher Langwaffe, mit Brace Pistole.
			$grund = 'Kategorie «' . $pcc[0] . '»: Pistole oder Karabiner nicht erfasst';
			$verm  = $brace ? 'pistole' : 'langwaffe';
		} else {
			$grund = 'keine Kategorie mit Waffenart';
			$verm  = 'langwaffe'; // wie bis 1.0.28: «pistol»/«revolver» im Namen einer Kategorie, sonst Langwaffe
			foreach ( is_wp_error( $names ) ? array() : (array) $names as $n ) {
				if ( preg_match( '/pistol|revolver/i', (string) $n ) ) {
					$verm = 'pistole';
				}
			}
		}
		return array( 'art' => '', 'quelle' => 'abklaerung', 'vermutung' => $verm, 'grund' => $grund );
	}

	/** Lampe/Laser aus dem Namen erkennen: Scout, M600, Rail Mount = Langwaffe; TLR-7, X300, XC1 = Kurzwaffe; sonst beide. */
	public static function detect_part_weapon_type( $name ) {
		$name = wp_specialchars_decode( (string) $name );
		if ( preg_match( '/scout|\bM\d{3}|rail ?mount|TLR[- ]?RM|hellfighter|\bIRIS|PEQ|DBAL|langwaffe|gewehr|long ?gun/i', $name ) ) {
			return 'langwaffe';
		}
		if ( preg_match( '/\bTLR[- ]?\d|\bX[1-4]\d\d|\bXC\d|\bXH\d|\bXR\d|\bGTL\b|pistol|kurzwaffe|glock|\bAPL\b/i', $name ) ) {
			return 'pistole';
		}
		return 'beide';
	}

	/** Für welche Waffenart ist die Lampe/der Laser: Feld, sonst aus dem Namen. */
	public static function part_weapon_type( $product_id ) {
		$t = (string) self::meta( $product_id, 'waffenart' );
		if ( isset( self::PART_WEAPON_TYPES[ $t ] ) ) {
			return $t;
		}
		$pid = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : $product_id;
		return self::detect_part_weapon_type( get_the_title( $pid ) );
	}

	/**
	 * Passt das Teil zur Waffenart (Pistole/Langwaffe)?
	 *  - Lampe/Laser: nach Feld «Für Waffenart» bzw. Name.
	 *  - Frontgriff, Zweibein: nur Langwaffen.
	 *  - Schalldämpfer: Pistolen- und KK-Dämpfer nur an passenden Waffen (suppressor_ok).
	 * Andere Teile immer.
	 */
	public static function weapon_type_ok( $weapon_id, $part_id ) {
		$g = self::group( $part_id );
		if ( in_array( $g, self::LONG_ONLY_GROUPS, true ) ) {
			return 'langwaffe' === self::weapon_type( $weapon_id );
		}
		if ( 'schalldaempfer' === $g ) {
			return self::suppressor_ok( $weapon_id, $part_id );
		}
		if ( ! in_array( $g, self::TYPED_GROUPS, true ) ) {
			return true;
		}
		$t = self::part_weapon_type( $part_id );
		return 'beide' === $t || self::weapon_type( $weapon_id ) === $t;
	}

	/**
	 * Kaliberklassen eines Textes: 'kk' (Randfeuer), 'pistole' (Pistolenkaliber), 'gewehr' (übrige Zentralfeuer).
	 * Mehrere Kaliber (Komma, Schrägstrich, «und», Bereich «7mm - .30», «bis .30») ergeben mehrere Klassen.
	 * Reine Zahlen («9», «bis 9.3 mm») sind keine Angabe einer Klasse.
	 */
	public static function caliber_classes_from_text( $text, $loose = true ) {
		$text = str_replace( '×', 'x', wp_specialchars_decode( (string) $text ) );
		$out  = array();
		foreach ( preg_split( '/\s*(?:,|;|\||\/|\bund\b|\s[-–]\s|\bbis\b)\s*/iu', $text ) as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			// Erkannte Randfeuer- und Pistolenkaliber herausnehmen, der Rest kann noch ein Gewehrkaliber sein («.224 and 9mm»).
			$rest = $part;
			if ( preg_match( self::RIMFIRE_RE, $rest ) ) {
				$out[] = 'kk';
				$rest  = preg_replace( self::RIMFIRE_RE, ' ', $rest );
			}
			if ( preg_match( self::PISTOL_RE, $rest ) ) {
				$out[] = 'pistole';
				$rest  = preg_replace( self::PISTOL_RE, ' ', $rest );
			}
			if ( self::caliber_pattern_mm( $rest ) > 0 || ( $loose && ! preg_match( '/^\s*\d+(?:[.,]\d+)?\s*(?:mm)?\s*$/i', $rest ) && self::caliber_from_text( $rest, true ) > 0 ) ) {
				$out[] = 'gewehr';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Kaliberklassen eines Produkts: Feld «kaliber», sonst Attribut «Kaliber», sonst Produktname. */
	public static function caliber_classes( $product_id ) {
		$text = self::caliber_text( $product_id );
		if ( '' !== $text ) {
			return self::caliber_classes_from_text( $text, true );
		}
		$pid  = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : $product_id;
		$name = function_exists( 'wc_get_product' ) && wc_get_product( $product_id ) ? wc_get_product( $product_id )->get_name() : get_the_title( $pid );
		return self::caliber_classes_from_text( $name, false );
	}

	/**
	 * Für welche Kaliberklassen ist der Schalldämpfer bestimmt, wenn er ein Kurzwaffen- oder KK-Dämpfer ist?
	 * Leer = Gewehrdämpfer oder unbekannt: dann gilt nur die Bohrungsregel (caliber_ok).
	 * Kurzwaffen-Dämpfer: Plattform nur «pistole», Feld «Für Waffenart» = Kurzwaffe,
	 * oder Kaliberangabe nur Pistolen-/KK-Kaliber (z.B. «9x19 mm», «.22 LR»).
	 */
	public static function suppressor_short_classes( $part_id ) {
		$platforms  = self::platforms( $part_id );
		$for_pistol = ( $platforms && ! array_diff( $platforms, array( 'pistole' ) ) ) || 'pistole' === (string) self::meta( $part_id, 'waffenart' );
		$classes    = self::caliber_classes( $part_id );
		if ( ! $for_pistol && ( in_array( 'gewehr', $classes, true ) || ! $classes ) ) {
			return array(); // Gewehrdämpfer (darf z.B. als .243-Dämpfer auch an .22) oder ohne Angabe.
		}
		$short = array_values( array_intersect( $classes, array( 'pistole', 'kk' ) ) );
		return $short ? $short : array( 'pistole' );
	}

	/**
	 * Pistolen- und KK-Schalldämpfer nur an Waffen derselben Kaliberklasse
	 * (Pistole oder Pistolenkaliber-Karabiner bzw. Randfeuerwaffe), nie an Zentralfeuer-Gewehren.
	 * Waffe ohne erkanntes Kaliber: Kurzwaffen-Dämpfer nur an Pistolen, KK-Dämpfer gar nicht (im Zweifel nicht anbieten).
	 */
	public static function suppressor_ok( $weapon_id, $part_id ) {
		$short = self::suppressor_short_classes( $part_id );
		if ( ! $short ) {
			return true;
		}
		$w = self::caliber_classes( $weapon_id );
		if ( $w ) {
			return (bool) array_intersect( $w, $short );
		}
		return in_array( 'pistole', $short, true ) && 'pistole' === self::weapon_type( $weapon_id );
	}

	/** Plattformen eines Produkts (Feld «plattform», kommagetrennt), leer = keine Einschränkung. */
	public static function platforms( $product_id ) {
		$raw = strtolower( (string) self::meta( $product_id, 'plattform' ) );
		return array_values( array_intersect( array_map( 'trim', explode( ',', $raw ) ), array_keys( self::PLATFORMS ) ) );
	}

	/** Passt das Teil zur Plattform der Waffe? Teil ohne Plattform passt immer, Teil mit Plattform nur auf Waffen dieser Plattform. */
	public static function platform_ok( $weapon_id, $part_id ) {
		$need = self::platforms( $part_id );
		return ! $need || (bool) array_intersect( $need, self::platforms( $weapon_id ) );
	}

	/** Grösster Geschossdurchmesser in mm aus einem Text, 0 = unbekannt. */
	public static function caliber_from_text( $text, $loose = false ) {
		$text = str_replace( '×', 'x', wp_specialchars_decode( (string) $text ) );
		if ( preg_match( '/^\s*(\d+(?:[.,]\d+)?)\s*$/', $text, $m ) ) {
			return (float) str_replace( ',', '.', $m[1] ); // Zahl = mm.
		}
		$best = self::caliber_pattern_mm( $text );
		return ( $best > 0 || ! $loose ) ? $best : self::caliber_loose( $text );
	}

	/** Grösster Geschossdurchmesser aus der Liste CALIBERS (nur bekannte Schreibweisen), 0 = keine. */
	public static function caliber_pattern_mm( $text ) {
		$best = 0.0;
		foreach ( self::CALIBERS as $re => $mm ) {
			if ( preg_match( $re, (string) $text ) ) {
				$best = max( $best, $mm );
			}
		}
		return $best;
	}

	/**
	 * Grobe Erkennung für Kaliberbezeichnungen ohne eigenen Eintrag (nur Feld und Attribut, nicht Produktname):
	 * «.44 Magnum» = Zoll, «8x57», «5.7x28», «bis 9.3 mm» = mm, «308 Norma» = Zoll ohne Punkt. Schrot = unbekannt.
	 */
	private static function caliber_loose( $text ) {
		if ( preg_match( '/schrot|\b\d{2}\/\d{2}\b|kal\.\s*\d+\s*\(/i', $text ) ) {
			return 0.0;
		}
		if ( preg_match( '/(?:^|[\s(])\.(\d{2,3})(?!\d)/', $text, $m ) ) {
			return round( (int) $m[1] / ( 3 === strlen( $m[1] ) ? 1000 : 100 ) * 25.4, 2 );
		}
		if ( preg_match( '/(?:^|\s)(\d{1,2}(?:\.\d{1,2})?)\s*(?:x\s*\d|mm\b)/i', $text, $m ) ) {
			return (float) $m[1];
		}
		if ( preg_match( '/^\s*([2-5]\d{2})\s+[a-z]/i', $text, $m ) ) {
			return round( (int) $m[1] / 1000 * 25.4, 2 );
		}
		if ( preg_match( '/^\s*(\d{1,2}(?:\.\d{1,2})?)(?:\s|-|$)/', $text, $m ) && (float) $m[1] >= 4 && (float) $m[1] <= 13 ) {
			return (float) $m[1];
		}
		return 0.0;
	}

	/** Kaliber (Bohrung) in mm: Feld «kaliber», sonst Attribut «Kaliber», sonst Produktname. 0 = unbekannt. */
	public static function caliber_mm( $product_id ) {
		$own = self::caliber_from_text( self::meta( $product_id, 'kaliber' ), true );
		if ( $own > 0 ) {
			return $own;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return 0.0;
		}
		$attr = self::caliber_from_text( $product->get_attribute( 'pa_kaliber' ), true );
		return $attr > 0 ? $attr : self::caliber_from_text( $product->get_name() );
	}

	/** Kaliber als Text, wie er gilt: Feld «kaliber», sonst Attribut «Kaliber». Leer = nur aus Produktname erkannt. */
	public static function caliber_text( $product_id ) {
		$own = trim( (string) self::meta( $product_id, 'kaliber' ) );
		if ( '' !== $own ) {
			return $own;
		}
		$product = wc_get_product( $product_id );
		return $product ? trim( wp_specialchars_decode( (string) $product->get_attribute( 'pa_kaliber' ) ) ) : '';
	}

	/**
	 * Kaliberbereiche eines Teils in mm: je Eintrag array( min, max ).
	 * «7mm - .30 (.308)» = Bereich, «bis .30» = bis, «.308 Win» = genau dieses Kaliber. Leer = unbekannt.
	 */
	public static function caliber_ranges( $product_id ) {
		$text = self::caliber_text( $product_id );
		if ( '' === $text ) {
			$mm = self::caliber_from_text( wc_get_product( $product_id ) ? wc_get_product( $product_id )->get_name() : '' );
			return $mm > 0 ? array( array( $mm, $mm ) ) : array();
		}
		$out = array();
		foreach ( preg_split( '/\s*[,|]\s*/', $text ) as $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( preg_match( '/^\s*bis\s+(.+)$/i', $part, $m ) ) {
				$max = self::caliber_from_text( $m[1], true );
				if ( $max > 0 ) {
					$out[] = array( 0.0, $max );
				}
				continue;
			}
			if ( preg_match( '/^(.+?)\s+[-–]\s+(.+)$/', $part, $m ) ) {
				$lo = self::caliber_from_text( $m[1], true );
				$hi = self::caliber_from_text( $m[2], true );
				if ( $lo > 0 && $hi > 0 ) {
					$out[] = array( min( $lo, $hi ), max( $lo, $hi ) );
					continue;
				}
			}
			$mm = self::caliber_from_text( $part, true );
			if ( $mm > 0 ) {
				$out[] = array( $mm, $mm );
			}
		}
		return $out;
	}

	/**
	 * Passt das Mündungsteil zum Kaliber der Waffe? Unbekannt = kein Ausschluss.
	 * Mündungsaufsatz (Bremse, Feuerdämpfer, Kompensator): Kaliber muss passen (gleiches Kaliber oder im Bereich).
	 * HUB und Schalldämpfer: Bohrung mindestens so gross wie das Kaliber.
	 */
	public static function caliber_ok( $weapon_id, $part_id ) {
		if ( ! self::released_caliber_ok( $weapon_id, $part_id ) ) {
			return false; // Ab 1.0.13: Feld «freigegebene Kaliber» schränkt zusätzlich ein.
		}
		$w = self::caliber_mm( $weapon_id );
		if ( $w <= 0 ) {
			return true;
		}
		if ( in_array( self::group( $part_id ), array( 'muendungsaufsatz', 'blastregulator' ), true ) ) {
			$ranges = self::caliber_ranges( $part_id );
			if ( ! $ranges ) {
				return true;
			}
			foreach ( $ranges as $r ) {
				if ( $w >= $r[0] - 0.05 && $w <= $r[1] + 0.05 ) {
					return true;
				}
			}
			return false;
		}
		$p = self::caliber_mm( $part_id );
		return $p <= 0 || $p >= $w - 0.05;
	}

	/** Kaliberbezeichnung zum Vergleichen: klein, ohne Leerzeichen, «mm», «×» und Komma vereinheitlicht. */
	public static function caliber_key( $text ) {
		$t = strtolower( wp_specialchars_decode( trim( (string) $text ) ) );
		$t = str_replace( array( '×', ',', ' ', "\u{00a0}" ), array( 'x', '.', '', '' ), $t );
		return str_replace( 'mm', '', $t );
	}

	/**
	 * Ab 1.0.13: Feld «freigegebene Kaliber» (_ak_kaliber_frei) eines Mündungsteils, z.B. Schalldämpfer.
	 * Liste (Komma, Semikolon oder |): Kaliberklassen «kk», «pistole», «gewehr» und/oder Kaliber genau wie im Attribut
	 * «Kaliber» (z.B. «.300 AAC Blackout», «7.62x35 mm»). Leer = keine Einschränkung (nur die Bohrungsregel).
	 * Gesetzt: Das Teil passt nur, wenn ein Kaliber der Waffe (Feld bzw. Attribut, gleiche Schreibweise ohne Leerzeichen,
	 * «mm», Gross/klein) in der Liste steht oder die Klasse der Waffe genannt ist. Waffe ohne Kaliberangabe: passt nicht.
	 * Grund: Gleiche Bohrung heisst nicht freigegeben (.300 BLK-Dämpfer an .308 / .300 WM).
	 */
	public static function released_calibers( $part_id ) {
		$raw = (string) self::meta( $part_id, 'kaliber_frei' );
		return array_values( array_filter( array_map( 'trim', preg_split( '/\s*[,;|]\s*/', $raw ) ), 'strlen' ) );
	}

	public static function released_caliber_ok( $weapon_id, $part_id ) {
		$list = self::released_calibers( $part_id );
		if ( ! $list ) {
			return true;
		}
		$classes = self::caliber_classes( $weapon_id );
		$w_keys  = array();
		foreach ( preg_split( '/\s*[,|\/]\s*/', self::caliber_text( $weapon_id ) ) as $c ) {
			if ( '' !== trim( $c ) ) {
				$w_keys[] = self::caliber_key( $c );
			}
		}
		foreach ( $list as $entry ) {
			$e = strtolower( $entry );
			if ( in_array( $e, array( 'kk', 'pistole', 'gewehr' ), true ) ) {
				if ( in_array( $e, $classes, true ) ) {
					return true;
				}
				continue;
			}
			if ( in_array( self::caliber_key( $entry ), $w_keys, true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Mittelrohr in mm: eigenes Feld, sonst Attribut pa_mittelrohrdurchmesser. */
	public static function tube( $product_id ) {
		if ( self::parent_of( $product_id ) ) {
			$v = wc_get_product( $product_id );
			$a = $v ? (string) $v->get_attribute( 'pa_mittelrohrdurchmesser' ) : '';
			if ( '' !== trim( $a ) && self::tube_mm( $a ) > 0 ) { // 1.0.26 (Ivo H8): auch «34 mm» oder «1" / 25.4mm».
				return self::tube_mm( $a );
			}
		}
		$own = self::meta( $product_id, 'mittelrohr' );
		if ( '' !== $own ) {
			return (float) str_replace( ',', '.', $own );
		}
		// 1.0.25 (Pascal 21.12., Element Titan fehlte): Eine Variante kennt nur ihre Varianten-Attribute. Ist das
		// Mittelrohr ein festes Attribut des Hauptprodukts, dort lesen, sonst Rohr 0 und die Optik fällt still weg.
		$parent  = self::parent_of( $product_id );
		$product = wc_get_product( $parent ? $parent : $product_id );
		if ( ! $product ) {
			return 0.0;
		}
		$attr = $product->get_attribute( 'pa_mittelrohrdurchmesser' );
		if ( '' === $attr ) {
			return 0.0;
		}
		return self::tube_mm( $attr );
	}

	/**
	 * 1.0.26 (Ivo H8): Zahl in mm aus einem Mittelrohr-Wert. «1" / 25.4mm» = 25.4 (Wert mit mm hat Vorrang vor Zoll),
	 * «34 mm» = 34, reine Zahl = Zahl. Bei mehreren Werten (z.B. «30, 34» am variablen Hauptprodukt) gilt der erste.
	 */
	public static function tube_mm( $value ) {
		$value = (string) $value;
		if ( preg_match( '/(\d+(?:[.,]\d+)?)\s*mm/i', $value, $m ) ) {
			return (float) str_replace( ',', '.', $m[1] );
		}
		if ( preg_match( '/^\s*(\d+(?:[.,]\d+)?)\s*(?:"|”|zoll|in)\s*$/iu', $value, $m ) ) {
			return round( (float) str_replace( ',', '.', $m[1] ) * 25.4, 1 );
		}
		return preg_match( '/\d+(?:[.,]\d+)?/', $value, $m ) ? (float) str_replace( ',', '.', $m[0] ) : 0.0;
	}

	public static function is_direct( $product_id ) {
		return 'yes' === self::meta( $product_id, 'direkt', 'no' );
	}

	/** Millimeter pro Bildpixel aus zwei Messpunkten und Referenzlänge. */
	public static function scale( $product_id ) {
		$p1  = self::point( $product_id, 'p1' );
		$p2  = self::point( $product_id, 'p2' );
		$ref = (float) str_replace( ',', '.', (string) self::meta( $product_id, 'ref_mm', '0' ) );
		if ( ! $p1 || ! $p2 || $ref <= 0 ) {
			return 0.0;
		}
		$dist = sqrt( pow( $p2[0] - $p1[0], 2 ) + pow( $p2[1] - $p1[1], 2 ) );
		return $dist > 0 ? $ref / $dist : 0.0;
	}

	public static function image_id( $product_id ) {
		$id = (int) self::meta( $product_id, 'image_id', 0 );
		if ( ! $id ) {
			$parent = self::parent_of( $product_id );
			$id     = (int) get_post_thumbnail_id( $parent ? $parent : $product_id );
		}
		return $id;
	}

	/** Ist das Produkt vollständig eingerichtet (Bild, Massstab, Anker)? */
	public static function is_ready( $product_id ) {
		return ! self::missing( $product_id );
	}

	/** Was fehlt noch bis «eingerichtet»? Liste kurzer Hinweise, leer = alles da. */
	public static function missing( $product_id ) {
		$role = self::role( $product_id );
		if ( ! $role ) {
			return array( 'Rolle wählen' );
		}
		$out = array();
		if ( ! self::image_id( $product_id ) ) {
			$out[] = 'Bild';
		}
		if ( ! self::point( $product_id, 'p1' ) || ! self::point( $product_id, 'p2' ) ) {
			$out[] = 'Messpunkt 1 und 2';
		}
		if ( (float) str_replace( ',', '.', (string) self::meta( $product_id, 'ref_mm', '0' ) ) <= 0 ) {
			$out[] = 'Abstand der Messpunkte [mm]';
		}
		if ( ! self::point( $product_id, 'anchor' ) ) {
			$out[] = 'Ankerpunkt';
		}
		if ( 'montage' === $role && ! self::point( $product_id, 'tube_anchor' ) ) {
			$out[] = 'Rohrmitte';
		}
		if ( 'montage' === $role && 'footprint' === self::mount_type( $product_id ) && ! self::outputs( $product_id ) ) {
			$out[] = 'Ausgang (Footprint des Rotpunkts)';
		}
		if ( 'montage' === $role && 'basis' === self::mount_type( $product_id ) && ! self::outputs( $product_id ) ) {
			$out[] = 'Ausgang (Schiene der Basis, z.B. picatinny)';
		}
		if ( 'zubehoer' === $role && ! self::group( $product_id ) ) {
			$out[] = 'Gruppe';
		}
		if ( 'zubehoer' === $role && in_array( self::group( $product_id ), array( 'muendungsaufsatz', 'hub', 'adapterschiene' ), true ) ) {
			if ( ! self::point( $product_id, 'tube_anchor' ) ) {
				$out[] = 'Ausgangspunkt';
			}
			if ( ! self::outputs( $product_id ) ) {
				$out[] = 'Ausgang';
			}
		}
		return $out;
	}

	/** Kann die Optik ohne Montage auf diese Waffe? */
	public static function optic_direct_fits( $weapon_id, $optic_id ) {
		if ( ! self::is_direct( $optic_id ) ) {
			return false;
		}
		return (bool) array_intersect( self::interfaces( $weapon_id ), self::interfaces( $optic_id ) );
	}

	/** Höhe der Rohrachse über der Schiene in mm (Montage: Ankerpunkt Unterseite → Rohrmitte). */
	public static function axis_height( $mount_id ) {
		$own = self::own_axis( $mount_id );
		if ( $own > 0 && 'montage' === self::role( $mount_id ) ) {
			return $own; // Von Hand eingetragen (Bildmessung bei Schrägbildern oft zu hoch).
		}
		return self::measured_axis_height( $mount_id );
	}

	/** Achshöhe aus den Bildpunkten Anker → Rohrmitte. */
	public static function measured_axis_height( $mount_id ) {
		$a = self::point( $mount_id, 'anchor' );
		$t = self::point( $mount_id, 'tube_anchor' );
		return $a && $t ? ( $a[1] - $t[1] ) * self::scale( $mount_id ) : 0.0;
	}

	/**
	 * Wie weit die Optik unter die Rohrachse reicht (Objektiv/Okular) in mm.
	 * Aus dem Punkt «Tiefster Punkt», sonst geschätzt aus dem Attribut Objektivdurchmesser (+ 4 mm Gehäuse), sonst 0 = unbekannt.
	 */
	public static function optic_depth( $optic_id ) {
		// Ab 1.0.13: «Tiefe manuell» (_ak_tiefe, mm unter der Rohrachse) ersetzt den Bildpunkt, z.B. bei Schrägbildern.
		$own = self::manual_depth( $optic_id );
		if ( $own > 0 ) {
			return $own;
		}
		$a = self::point( $optic_id, 'anchor' );
		$b = self::point( $optic_id, 'bottom' );
		if ( $a && $b && self::scale( $optic_id ) > 0 ) {
			return max( 0.0, ( $b[1] - $a[1] ) * self::scale( $optic_id ) );
		}
		$p   = wc_get_product( $optic_id );
		$obj = $p ? (string) $p->get_attribute( 'pa_objektivdurchmesser' ) : '';
		return preg_match( '/\d+(?:[.,]\d+)?/', $obj, $m ) ? (float) str_replace( ',', '.', $m[0] ) / 2 + 4 : 0.0;
	}

	/** «Tiefe manuell» in mm (Feld _ak_tiefe), 0 = nicht gesetzt. */
	public static function manual_depth( $optic_id ) {
		return max( 0.0, (float) str_replace( ',', '.', (string) self::meta( $optic_id, 'tiefe', '0' ) ) );
	}

	/** Freiraum der Waffe unter der Optik in mm (wie tief unter der Schienen-Oberkante vor/hinter der Montage noch Platz ist). */
	public static function clearance( $weapon_id ) {
		return max( 0.0, (float) str_replace( ',', '.', (string) self::meta( $weapon_id, 'freiraum', '0' ) ) );
	}

	/** Steht die Optik mit dieser Montage auf der Waffe auf? 1 mm Luft. Unbekannte Werte = kein Ausschluss. */
	public static function height_ok( $weapon_id, $mount_id, $optic_id ) {
		$depth  = self::optic_depth( $optic_id );
		$height = self::axis_height( $mount_id );
		if ( $depth <= 0 || $height <= 0 ) {
			return true;
		}
		return $height + self::clearance( $weapon_id ) >= $depth + 1;
	}

	/** Passt die Montage auf die Waffe und zur Optik? */
	public static function mount_fits( $weapon_id, $mount_id, $optic_id ) {
		if ( self::is_direct( $optic_id ) || '' !== self::mount_type( $mount_id ) ) {
			return false;
		}
		if ( ! array_intersect( self::interfaces( $weapon_id ), self::interfaces( $mount_id ) ) ) {
			return false;
		}
		$optic_tube = self::tube( $optic_id );
		$mount_tube = self::tube( $mount_id );
		return $optic_tube > 0 && abs( $optic_tube - $mount_tube ) < 0.01 && self::height_ok( $weapon_id, $mount_id, $optic_id );
	}

	/** Art der Montage: '', 'magnifier' oder 'footprint'. */
	public static function mount_type( $mount_id ) {
		$t = (string) self::meta( $mount_id, 'montage_art' );
		return isset( self::MOUNT_TYPES[ $t ] ) ? $t : '';
	}

	/** Länge des Produkts im Bild in mm (Abstand der Messpunkte, sonst Feld/Attribut Länge). */
	public static function length_mm( $product_id ) {
		$ref = (float) str_replace( ',', '.', (string) self::meta( $product_id, 'ref_mm', '0' ) );
		return $ref > 0 ? $ref : AK_Auto::length( $product_id );
	}

	/** Eigene Achshöhe in mm über der Auflagefläche (Rotpunkt, Magnifier mit Halterung), 0 = unbekannt. */
	public static function own_axis( $product_id ) {
		return max( 0.0, (float) str_replace( ',', '.', (string) self::meta( $product_id, 'achshoehe', '0' ) ) );
	}

	/** Passt die Adapterplatte (Montage-Art footprint) auf die Waffe und zum Footprint des Rotpunkts? */
	public static function plate_fits( $weapon_id, $plate_id, $optic_id ) {
		return self::is_direct( $optic_id ) && 'footprint' === self::mount_type( $plate_id )
			&& array_intersect( self::interfaces( $weapon_id ), self::interfaces( $plate_id ) )
			&& array_intersect( self::outputs( $plate_id ), self::interfaces( $optic_id ) );
	}

	/** Passt die Magnifier-Montage auf die Waffe und zum Mittelrohr des Magnifiers? */
	public static function mag_mount_fits( $weapon_id, $mount_id, $mag_id ) {
		if ( self::is_direct( $mag_id ) || 'magnifier' !== self::mount_type( $mount_id ) ) {
			return false;
		}
		$tube = self::tube( $mag_id );
		return $tube > 0 && abs( $tube - self::tube( $mount_id ) ) < 0.01 && array_intersect( self::interfaces( $weapon_id ), self::interfaces( $mount_id ) );
	}

	/** Kann ein Magnifier hinter diese Optik? Nur Rotpunkte (direkt, ohne Mittelrohr, ab 1.0.14 kein Zielfernrohr mit Schiene). */
	public static function takes_magnifier( $optic_id ) {
		return self::is_direct( $optic_id ) && self::tube( $optic_id ) <= 0 && ! self::is_rail_scope( $optic_id );
	}

	/** Ab 1.0.14: Zielfernrohr mit Schiene statt Mittelrohr (Zeiss- oder Swarovski-Schiene)? */
	public static function is_rail_scope( $optic_id ) {
		return (bool) array_intersect( self::interfaces( $optic_id ), self::OPTIC_RAILS );
	}

	/** Achshöhe des Rotpunkts über der Schiene (mit Adapterplatte), 0 = unbekannt. */
	public static function red_axis( $optic_id, $plate_id = 0 ) {
		$own = self::own_axis( $optic_id );
		if ( $own <= 0 ) {
			return 0.0;
		}
		return $own + ( $plate_id ? self::axis_height( $plate_id ) : 0.0 );
	}

	/** Achshöhe des Magnifiers über der Schiene, 0 = unbekannt. */
	public static function mag_axis( $mag_id, $mount_id = 0 ) {
		return $mount_id ? self::axis_height( $mount_id ) : self::own_axis( $mag_id );
	}

	/** x eines Punkts der Waffe in mm relativ zum Optik-Anker (Mündung = +x). */
	public static function weapon_x( $weapon_id, $key ) {
		$p = self::point( $weapon_id, $key );
		$a = self::point( $weapon_id, 'anchor' );
		$s = self::scale( $weapon_id );
		if ( ! $p || ! $a || $s <= 0 ) {
			return null;
		}
		$dx = $p[0] - $a[0];
		return ( 'yes' === self::meta( $weapon_id, 'flip', 'no' ) ? -$dx : $dx ) * $s;
	}

	/**
	 * Lage von Rotpunkt und Magnifier auf der Schiene: Mitte des Paars am Optik-Anker,
	 * Rotpunkt vorne, wenn nötig verschoben bis zum Schienenende. Liefert [x Rotpunkt, x Magnifier] oder null (kein Platz).
	 */
	public static function pair_offsets( $weapon_id, $len_red, $len_mag ) {
		$total = $len_red + self::MAG_GAP + $len_mag;
		$xr    = $total / 2 - $len_red / 2;
		$xm    = -$total / 2 + $len_mag / 2;
		$front = self::weapon_x( $weapon_id, 'rail_front' );
		$rear  = self::weapon_x( $weapon_id, 'rail_rear' );
		if ( null === $front || null === $rear ) {
			return array( $xr, $xm );
		}
		if ( $front < $rear ) {
			list( $front, $rear ) = array( $rear, $front );
		}
		if ( $total > $front - $rear + 0.5 ) {
			return null;
		}
		$shift = min( 0, $front - ( $xr + $len_red / 2 ) ) + max( 0, $rear - ( $xm - $len_mag / 2 ) );
		return array( $xr + $shift, $xm + $shift );
	}

	/** Passt diese Kombination aus Rotpunkt (+ Platte) und Magnifier (+ Montage)? Unbekannte Höhen = kein Ausschluss. */
	public static function mag_combo_ok( $weapon_id, $optic_id, $plate_id, $mag_id, $mag_mount_id ) {
		$a = self::red_axis( $optic_id, $plate_id );
		$b = self::mag_axis( $mag_id, $mag_mount_id );
		if ( $a > 0 && $b > 0 && abs( $a - $b ) > self::MAG_TOL ) {
			return false;
		}
		$lr = max( self::length_mm( $optic_id ), $plate_id ? self::length_mm( $plate_id ) : 0 );
		$lm = max( self::length_mm( $mag_id ), $mag_mount_id ? self::length_mm( $mag_mount_id ) : 0 );
		return null !== self::pair_offsets( $weapon_id, $lr, $lm );
	}

	/** Ausnahmen: manuell gesperrte Produkt-IDs an der Waffe. */
	public static function blocked( $weapon_id ) {
		$raw = (string) self::meta( $weapon_id, 'gesperrt' );
		$ids = array_filter( array_map( 'intval', explode( ',', $raw ) ) );
		foreach ( $ids as $id ) {
			$ids = array_merge( $ids, self::variations( $id ) );
		}
		return array_values( array_unique( $ids ) );
	}

	public static function group( $product_id ) {
		$g = (string) self::meta( $product_id, 'gruppe' );
		return isset( self::GROUPS[ $g ] ) ? $g : '';
	}

	/** Steckplatz der Waffe: Anker (Bildpixel) und Schnittstellen, oder null. */
	public static function weapon_slot( $weapon_id, $slot ) {
		$anchor = self::point( $weapon_id, 'slot_' . $slot . '_anchor' );
		if ( ! $anchor ) {
			return null;
		}
		$list = self::split( self::meta( $weapon_id, 'slot_' . $slot . '_if' ) );
		if ( ! $list && 'muendung' === $slot ) {
			$list = self::thread_attribute( $weapon_id );
		}
		return array(
			'anchor'     => $anchor,
			'interfaces' => self::matchable( $list ),
		);
	}

	/**
	 * Ab 1.0.20 (Pascal 14.12.): Bildrechteck des Werks-Mündungsteils (Mündungsbremse, Feuerdämpfer, Kompensator), das
	 * im Waffenbild montiert ist. Feld «werks_muendung» = «x1,y1,x2,y2» in Bildpixeln des Vorschaubilds (_ak_image_id
	 * bzw. Produktbild) vor dem Spiegeln, wie alle anderen Punkte. Die Vorschau deckt das Rechteck weiss ab, sobald ein
	 * Mündungsaufsatz, Blast Regulator, HUB oder Schalldämpfer auf dem Laufgewinde (Punkt M) sitzt.
	 * Nur bei Waffen mit Steckplatz Mündung (Punkt und Gewinde); ändert nichts an der Auswahl (kein Cache-Leeren).
	 *
	 * @return array|null array( x1, y1, x2, y2 ) mit x1 < x2, y1 < y2, sonst null.
	 */
	public static function werks_muendung( $weapon_id ) {
		$r = self::parse_rect( self::meta( $weapon_id, 'werks_muendung' ) );
		if ( ! $r || 'waffe' !== self::role( $weapon_id ) ) {
			return null;
		}
		$thread = self::weapon_slot( $weapon_id, 'muendung' );
		return $thread && $thread['interfaces'] ? $r : null;
	}

	/** «x1,y1,x2,y2» → array( links, oben, rechts, unten ) als float, sonst null (auch bei Fläche 0). */
	public static function parse_rect( $raw ) {
		if ( ! is_string( $raw ) || ! preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $raw, $m ) ) {
			return null;
		}
		$r = array( min( (float) $m[1], (float) $m[3] ), min( (float) $m[2], (float) $m[4] ), max( (float) $m[1], (float) $m[3] ), max( (float) $m[2], (float) $m[4] ) );
		return ( $r[2] - $r[0] >= 1 && $r[3] - $r[1] >= 1 ) ? $r : null;
	}

	/**
	 * Ab 1.0.20: Plausibilität für Einmessung und REST. Der neue Teil sitzt an Punkt M (Gewindeschulter); M muss deshalb
	 * am hinteren Ende des Werksteils liegen (Mündung zeigt nach rechts, bei «Bild spiegeln» nach links im Originalbild).
	 * Liegt M am vorderen Ende, entstünde nach dem Abdecken eine Lücke. '' = in Ordnung.
	 */
	public static function werks_muendung_hinweis( $weapon_id ) {
		$raw = (string) self::meta( $weapon_id, 'werks_muendung' );
		if ( '' === $raw ) {
			return '';
		}
		$r = self::parse_rect( $raw );
		if ( ! $r ) {
			return 'Werks-Mündungsteil: Rechteck ungültig (erwartet «x1,y1,x2,y2» in Bildpixeln).';
		}
		$thread = self::weapon_slot( $weapon_id, 'muendung' );
		if ( ! $thread || ! $thread['interfaces'] ) {
			return 'Werks-Mündungsteil wirkt erst mit Steckplatz Mündung (Gewinde und Punkt M).';
		}
		$m    = $thread['anchor'];
		$w    = $r[2] - $r[0];
		$h    = $r[3] - $r[1];
		$flip = 'yes' === self::meta( $weapon_id, 'flip', 'no' );
		$rear = $flip ? $r[2] : $r[0];
		$tol  = max( 10, 0.25 * $w );
		if ( abs( $m[0] - $rear ) > $tol || $m[1] < $r[1] - 0.25 * $h || $m[1] > $r[3] + 0.25 * $h ) {
			return 'Werks-Mündungsteil: Punkt M (Gewindeschulter) sollte am hinteren Ende des Rechtecks auf der Laufachse liegen, sonst sitzt der neue Teil nicht an der Schulter.';
		}
		return '';
	}

	/**
	 * Ab 1.0.23 (Ruedi 15.12.): Fläche der Werks-Griffschale im Waffenbild. Feld «werks_griff» = Polygon
	 * «x1,y1;x2,y2;x3,y3;…» (mindestens 3 Punkte) oder Rechteck «x1,y1,x2,y2», in Bildpixeln des Vorschaubilds vor dem
	 * Spiegeln (wie werks_muendung). Die Vorschau deckt die Fläche weiss ab, sobald ein Teil der Gruppe «griff» gewählt
	 * ist; der neue Griff liegt darüber. Nur bei Waffen mit Steckplatz Griff (Punkt G und Schnittstelle). Ändert nichts an
	 * der Auswahl (kein Cache-Leeren).
	 *
	 * @return array|null Liste von Punkten array( x, y ), sonst null.
	 */
	public static function werks_griff( $weapon_id ) {
		$poly = self::parse_poly( self::meta( $weapon_id, 'werks_griff' ) );
		if ( ! $poly || 'waffe' !== self::role( $weapon_id ) ) {
			return null;
		}
		$slot = self::weapon_slot( $weapon_id, 'griff' );
		return $slot && $slot['interfaces'] ? $poly : null;
	}

	/**
	 * Ab 1.0.23: «x1,y1;x2,y2;…» (Polygon, ab 3 Punkten) oder «x1,y1,x2,y2» (Rechteck, wird zu 4 Ecken) → Punkte als float,
	 * sonst null (auch bei Fläche unter 1 px² oder mehr als 64 Punkten).
	 */
	public static function parse_poly( $raw ) {
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return null;
		}
		$rect = self::parse_rect( $raw );
		if ( $rect ) {
			return array( array( $rect[0], $rect[1] ), array( $rect[2], $rect[1] ), array( $rect[2], $rect[3] ), array( $rect[0], $rect[3] ) );
		}
		$pts = array();
		foreach ( explode( ';', trim( $raw, " \t;" ) ) as $pair ) {
			if ( ! preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $pair, $m ) ) {
				return null;
			}
			$pts[] = array( (float) $m[1], (float) $m[2] );
		}
		if ( count( $pts ) < 3 || count( $pts ) > 64 ) {
			return null;
		}
		return self::poly_area( $pts ) >= 1 ? $pts : null;
	}

	/** Ab 1.0.23: Fläche eines Polygons (Gausssche Trapezformel), Betrag. */
	public static function poly_area( $pts ) {
		$a = 0.0;
		$n = count( $pts );
		for ( $i = 0; $i < $n; $i++ ) {
			$j  = ( $i + 1 ) % $n;
			$a += $pts[ $i ][0] * $pts[ $j ][1] - $pts[ $j ][0] * $pts[ $i ][1];
		}
		return abs( $a ) / 2;
	}

	/**
	 * Ab 1.0.23: Plausibilität für Einmessung und REST. Der neue Griff sitzt mit seinem Anker an Punkt G (Griffaufnahme
	 * oben vorne). G muss deshalb am Rand der Werksschale liegen (innerhalb des umschliessenden Rechtecks, 25 % Toleranz),
	 * sonst liegt der neue Griff neben der abgedeckten Fläche. '' = in Ordnung.
	 */
	public static function werks_griff_hinweis( $weapon_id ) {
		$raw = (string) self::meta( $weapon_id, 'werks_griff' );
		if ( '' === $raw ) {
			return '';
		}
		$poly = self::parse_poly( $raw );
		if ( ! $poly ) {
			return 'Werksgriff: Fläche ungültig (erwartet «x1,y1;x2,y2;x3,y3;…» oder «x1,y1,x2,y2» in Bildpixeln).';
		}
		$slot = self::weapon_slot( $weapon_id, 'griff' );
		if ( ! $slot || ! $slot['interfaces'] ) {
			return 'Werksgriff wirkt erst mit Steckplatz Griff (Schnittstelle und Punkt G).';
		}
		$xs = array_column( $poly, 0 );
		$ys = array_column( $poly, 1 );
		$w  = max( $xs ) - min( $xs );
		$h  = max( $ys ) - min( $ys );
		$g  = $slot['anchor'];
		if ( $g[0] < min( $xs ) - 0.25 * $w || $g[0] > max( $xs ) + 0.25 * $w || $g[1] < min( $ys ) - 0.25 * $h || $g[1] > max( $ys ) + 0.25 * $h ) {
			return 'Werksgriff: Punkt G (Griffaufnahme oben vorne) liegt weit ausserhalb der Fläche. Der neue Griff sitzt an G und deckt die Fläche dann nicht ab.';
		}
		return '';
	}

	/**
	 * Ab 1.0.23: Winkel in Grad aus einem Feld (griff_winkel an der Waffe, neigung am Teil), auf ±45° begrenzt, 0 = keiner.
	 * Positiv = im Uhrzeigersinn, so wie die Vorschau das Bild zeigt (Mündung rechts, nach dem Spiegeln).
	 */
	public static function angle( $product_id, $key ) {
		$v = (float) str_replace( ',', '.', (string) self::meta( $product_id, $key, '0' ) );
		return max( -45.0, min( 45.0, $v ) );
	}

	/**
	 * Schnittstellen-Liste vereinheitlichen, damit Attributwerte und Eingaben vergleichbar sind:
	 * «1/2-28"» → 1/2x28, «1.375x24 UNEF» → 1.375x24, «MT5/8-24» → 5/8x24, «M14x1 L» → m14x1-lh,
	 * «3-Lug und 1/2-28"» → 3-lug, 1/2x28. Ab 1.0.14: «M16x1LH» → m16x1-lh, «.578-28» → .578x28,
	 * «M13.5 x 1 mm» → m13.5x1 (Drehrichtung offen, siehe matchable()), «M13.5x1 RH» → m13.5x1-rh, «M15x1 RH» → m15x1.
	 */
	public static function split( $raw ) {
		$raw   = strtolower( str_replace( array( '×', '"', '″' ), array( 'x', '', '' ), (string) $raw ) );
		$parts = preg_split( '/\s*(,|;|\bund\b|\/\/)\s*/u', $raw );
		$out   = array();
		foreach ( $parts as $p ) {
			$p = trim( $p );
			if ( '' === $p ) {
				continue;
			}
			$p = preg_replace( '/\s+(unef|unf|uns|un|tpi)$/', '', $p );
			// Ab 1.0.14: metrisch mit «mm» («M13.5 x 1 mm»), Drehrichtung auch angehängt oder englisch («M16x1LH», «left»).
			$p = preg_replace( '/^(m\d+(?:\.\d+)?\s*x\s*\d+(?:\.\d+)?)\s*mm(?=\s|-|$)/', '$1', $p );
			$p = preg_replace( '/^(m\d+(?:\.\d+)?\s*x\s*\d+(?:\.\d+)?)-?(lh|rh)$/', '$1 $2', $p );
			$p = preg_replace( '/\s+(links|lh|l|left)$/', '-lh', $p );
			$p = preg_replace( '/\s+(rechts|rh|r|right)$/', '-rh', $p );
			$p = preg_replace( '/^mt(?=\d)/', '', $p );
			$p = preg_replace( '/^0(?=\.\d)/', '', $p ); // «0.578x28» → .578x28.
			// «1/2-28 RH» → 1/2x28: Bindestrich auch vor angehängter Drehrichtung umwandeln (Befund Ivo 02.12.).
			$p = preg_replace( '/^(\d+(?:[\/.]\d+)?|\.\d+)\s*-\s*(\d+)(?=-lh$|-rh$|$)/', '$1x$2', $p );
			$p = preg_replace( '/\s+/', '', $p );
			// Rechtsgewinde ist der Normalfall ohne Zusatz; -rh bleibt nur, wo es beide Richtungen gibt (m13.5x1-rh).
			if ( '-rh' === substr( $p, -3 ) && ! in_array( substr( $p, 0, -3 ), self::THREADS_NEED_DIRECTION, true ) ) {
				$p = substr( $p, 0, -3 );
			}
			$p = isset( self::ALIASES[ $p ] ) ? self::ALIASES[ $p ] : $p;
			$out[] = $p;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Ab 1.0.14: Schnittstellen für den Abgleich. Gewinde ohne nötige Drehrichtung (THREADS_NEED_DIRECTION) fallen weg,
	 * damit «M13.5 x 1 mm» weder auf M13.5x1 LH noch RH passt. Gespeichert und angezeigt bleibt der Wert.
	 */
	public static function matchable( $list ) {
		return array_values( array_diff( $list, self::THREADS_NEED_DIRECTION ) );
	}

	/** HUB-Gewinde (Schalldämpfer-Seite) aus dem Produktattribut «HUB-Gewinde». */
	public static function hub_attribute( $product_id ) {
		$product = wc_get_product( $product_id );
		return $product ? self::split( $product->get_attribute( 'pa_hub-gewinde' ) ) : array();
	}

	/** Mündungsgewinde aus dem Produktattribut «Mündungsgewinde». */
	public static function thread_attribute( $product_id ) {
		$product = wc_get_product( $product_id );
		return $product ? self::split( $product->get_attribute( 'pa_muendungsgewinde' ) ) : array();
	}

	/** Ausgang (Schnittstelle nach vorne) eines Mündungsaufsatzes oder HUBs. */
	public static function outputs( $product_id ) {
		$list = self::split( self::meta( $product_id, 'ausgang' ) );
		if ( ! $list && 'hub' === self::group( $product_id ) ) {
			$list = self::hub_attribute( $product_id );
		}
		if ( ! $list && 'hub' === self::group( $product_id ) ) {
			$list = array_values( array_intersect( self::thread_attribute( $product_id ), self::HUB_STANDARDS ) );
		}
		return self::matchable( $list );
	}

	/**
	 * Mündungs-Enden der Waffe ohne Zubehör:
	 *  - Gewinde (Steckplatz Mündung, Punkt = Gewindeende)
	 *  - Original-Mündungsaufsatz (falls eingetragen, Punkt = vorderes Ende)
	 */
	public static function muzzle_ends( $weapon_id ) {
		$ends   = array();
		$thread = self::weapon_slot( $weapon_id, 'muendung' );
		if ( $thread ) {
			$ends[] = array( 'type' => 'gewinde', 'interfaces' => $thread['interfaces'] );
		}
		$dev_if = self::matchable( self::split( self::meta( $weapon_id, 'muzzle_device_if' ) ) );
		if ( $dev_if && self::point( $weapon_id, 'muzzle_device_anchor' ) ) {
			$ends[] = array( 'type' => 'original', 'interfaces' => $dev_if );
		}
		return $ends;
	}

	/**
	 * Prüft eine Mündungskette. $chain = Gruppe => Produkt-ID (nur gewählte).
	 * Mündungsaufsatz ersetzt den Originalaufsatz und sitzt immer auf dem Gewinde.
	 */
	public static function muzzle_chain_valid( $weapon_id, $chain ) {
		foreach ( $chain as $id ) {
			if ( $id && ! self::caliber_ok( $weapon_id, $id ) ) {
				return false; // Bohrung zu klein für das Kaliber der Waffe.
			}
		}
		$thread = self::weapon_slot( $weapon_id, 'muendung' );
		if ( ! empty( $chain['muendungsaufsatz'] ) ) {
			$id = $chain['muendungsaufsatz'];
			if ( ! $thread || ! array_intersect( $thread['interfaces'], self::interfaces( $id ) ) ) {
				return false;
			}
			$current = self::outputs( $id );
		} else {
			$current = array();
			foreach ( self::muzzle_ends( $weapon_id ) as $end ) {
				$current = array_merge( $current, $end['interfaces'] );
			}
		}
		if ( ! empty( $chain['blastregulator'] ) ) {
			if ( ! array_intersect( $current, self::interfaces( $chain['blastregulator'] ) ) ) {
				return false;
			}
			$current = array(); // Kettenende: nichts mehr davor.
		}
		if ( ! empty( $chain['hub'] ) ) {
			if ( ! array_intersect( $current, self::interfaces( $chain['hub'] ) ) ) {
				return false;
			}
			$current = self::outputs( $chain['hub'] );
		}
		if ( ! empty( $chain['schalldaempfer'] ) && ! array_intersect( $current, self::interfaces( $chain['schalldaempfer'] ) ) ) {
			return false;
		}
		return true;
	}

	/** Passt das Zubehör auf den Steckplatz der Waffe? */
	public static function accessory_fits( $weapon_id, $acc_id ) {
		$g = self::group( $acc_id );
		if ( ! $g ) {
			return false;
		}
		if ( in_array( $g, self::MUZZLE_CHAIN, true ) ) {
			return true; // Mündungsteile werden in options_for_weapon über die Kette geprüft.
		}
		return '' !== self::fitting_slot( $weapon_id, $acc_id );
	}

	/** Erster Steckplatz der Waffe, auf den das Zubehör direkt passt, sonst ''. */
	public static function fitting_slot( $weapon_id, $acc_id ) {
		$need = self::interfaces( $acc_id );
		foreach ( self::group_slots( self::group( $acc_id ) ) as $slot_key ) {
			$slot = self::weapon_slot( $weapon_id, $slot_key );
			if ( $slot && array_intersect( $slot['interfaces'], $need ) ) {
				return $slot_key;
			}
		}
		return '';
	}

	/** Produkte einer Rolle, die eingerichtet und kaufbar sind. */
	public static function products_by_role( $role ) {
		if ( isset( self::$role_memo[ $role ] ) ) {
			return self::$role_memo[ $role ];
		}
		// Liste je Rolle zwischenspeichern (gleiche Version wie die Optionen): spart bei der ersten Berechnung
		// je Waffe das Laden und Prüfen aller Teile. Änderungen an Teilen erhöhen die Version.
		$ver   = self::cache_version();
		$fresh = function ( $e ) use ( $ver ) {
			return is_array( $e ) && isset( $e['v'], $e['ids'] ) && $ver === (int) $e['v'] && is_array( $e['ids'] );
		};
		$hit = get_transient( 'ak_role_' . $role );
		if ( ! $fresh( $hit ) ) {
			// 1.0.26.2: Sicherung in der Datenbank wie ak_opt_db_<id> (live verdrängt der volle APCu den Transient, dann
			// lud jede Etappe des Vorrechnens alle Teile neu: rund 3000 Abfragen und 4–7 s, bevor die erste Waffe rechnete).
			$hit = self::stored_role( $role );
			if ( $fresh( $hit ) && ! self::$bulk ) {
				set_transient( 'ak_role_' . $role, $hit, self::CACHE_TTL );
			}
		}
		if ( $fresh( $hit ) ) {
			$ids = array_map( 'intval', $hit['ids'] );
		} else {
			$ids   = self::query_role( $role );
			$entry = array( 'v' => $ver, 'ids' => $ids );
			set_transient( 'ak_role_' . $role, $entry, self::CACHE_TTL );
			self::write_stored( self::ROLE_STORE . $role, $entry );
		}
		unset( $hit );
		self::$role_memo[ $role ] = $ids;
		return $ids;
	}

	/** Ab 1.0.26.2: Sicherung der Teile-Liste je Rolle in wp_options (ak_role_db_<rolle>, ohne Autoload, gepackt). */
	const ROLE_STORE = 'ak_role_db_';

	/** Ab 1.0.26.2: Sicherung ak_role_db_<rolle> lesen (direkt aus der Datenbank), array( 'v', 'ids' ) oder null. */
	public static function stored_role( $role ) {
		$v = self::read_stored( self::ROLE_STORE . $role );
		return is_array( $v ) && isset( $v['v'], $v['ids'] ) ? $v : null;
	}

	private static function query_role( $role ) {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_ak_role',
				'meta_value'     => $role,
			)
		);
		$out = array();
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			// 1.0.26.2: Beiträge, Felder und Begriffe aller Teile mit wenigen Sammelabfragen statt drei je Teil.
			// 1.0.26.3: in Häppchen (siehe prime_parts).
			self::prime_chunked( array_map( 'intval', $ids ) );
		}
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || ! self::is_ready( $id ) ) {
				continue;
			}
			if ( $p->is_type( 'variable' ) ) {
				// Jede kaufbare Variante ist ein eigener Eintrag (eigener Preis, Lager, Mittelrohr).
				$out = array_merge( $out, self::variations( $id ) );
			} elseif ( $p->is_purchasable() ) { // 1.0.20 (Ivo F1): Lager wird erst beim Anzeigen geprüft (available_options).
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Alle passenden Optiken und Montagen für eine Waffe.
	 *
	 * @return array{optics: array, mounts: array}
	 */
	public static function options_for_weapon( $weapon_id, $allow_stale = true ) {
		$weapon_id = (int) $weapon_id;
		if ( isset( self::$options_memo[ $weapon_id ] ) ) {
			return self::$options_memo[ $weapon_id ];
		}
		$ver = self::cache_version();
		$hit = get_transient( 'ak_opt_' . $weapon_id ); // Ein Eintrag pro Waffe, mit Version (kein Anwachsen der Tabelle).
		if ( self::entry_fresh( $hit, $ver ) ) {
			self::$options_memo[ $weapon_id ] = $hit['o'];
			return $hit['o'];
		}
		// 1.0.26 (Ivo Punkt 2): Objektcache leer oder veraltet: Sicherung in der Datenbank. Gleiche Version: wie ein Treffer
		// (und den Transient wieder füllen), sonst höchstens als alter Stand (wie ein alter Transient).
		$db = self::stored_options( $weapon_id );
		if ( self::entry_fresh( $db, $ver ) ) {
			if ( ! self::$bulk ) {
				// 1.0.26.1: nicht in Schleifen über alle Waffen (bulk): sonst schreibt eine Anfrage Hunderte Auswahlen
				// (je rund 50 KB) in den meist vollen APCu und hält jede im Speicher der Anfrage (Fatal 23.12.).
				set_transient( 'ak_opt_' . $weapon_id, $db, self::CACHE_TTL );
			}
			self::$options_memo[ $weapon_id ] = $db['o'];
			return $db['o'];
		}
		$old    = self::entry_any( $hit ) ? $hit : ( self::entry_any( $db ) ? $db : null );
		$locked = false;
		unset( $hit, $db );
		if ( $allow_stale ) {
			// 1.0.26 (Ivo Punkt 1): Sperre immer nehmen, nicht nur, wenn noch ein alter Stand im Transient liegt (nach einer
			// APCu-Leerung rechnete sonst jede gleichzeitige Anfrage dieselbe Waffe).
			$locked = self::lock( $weapon_id );
			if ( ! $locked ) {
				if ( null !== $old ) {
					// Ab 1.0.9: Ein anderer Prozess rechnet diese Waffe gerade neu. Bis er fertig ist, die letzte Auswahl zeigen
					// (statt dass viele Besucher gleichzeitig dasselbe rechnen). Der Warenkorb prüft frisch (validate_selection).
					self::$stale_served[ $weapon_id ] = true;
					return $old['o'];
				}
				// 1.0.26: noch gar kein Stand: kurz warten, bis die andere Anfrage fertig ist.
				$o = self::wait_for_options( $weapon_id, $ver );
				if ( null !== $o ) {
					self::$options_memo[ $weapon_id ] = $o;
					return $o;
				}
				if ( self::$busy_page ) {
					throw new AK_Busy( 'sperre' ); // Konfigurator-Seite: Hinweis mit 503 statt mitrechnen.
				}
				// Sonst (z.B. Produktseite, ?teil=) wie bis 1.0.25 selbst rechnen.
			}
		}
		$o = null;
		if ( $locked ) {
			self::$held_locks[ 'ak_lock_' . $weapon_id ] = true;
			self::hook_shutdown();
		}
		try {
			$o = self::compute_options_for_weapon( $weapon_id );
			self::store_result( $weapon_id, $ver, $o );
		} finally {
			// 1.0.26: auch nach Zeitbremse (AK_Busy) freigeben; ein Teilergebnis wurde dann nicht gespeichert.
			if ( $locked ) {
				unset( self::$held_locks[ 'ak_lock_' . $weapon_id ] );
				self::unlock( $weapon_id );
			}
		}
		self::$options_memo[ $weapon_id ] = $o;
		return $o;
	}

	/** Ab 1.0.26: Ergebnis speichern (Transient, Sicherung in der Datenbank, Merker «Auswahl leer»), vor dem Freigeben der Sperre. */
	private static function store_result( $weapon_id, $ver, $o ) {
		$entry = array( 'v' => $ver, 'o' => $o );
		if ( self::$bulk && function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			// 1.0.26.2: in Schleifen über viele Waffen (Vorrechnen) mit externem Objektcache (live APCu, voll) nur die
			// Sicherung: rund 50 KB je Waffe in den APCu verdrängten sonst laufend andere Einträge. Ein alter Transient
			// gilt nicht (Version), der erste Aufruf der Waffe liest die Sicherung und füllt ihn.
			delete_transient( 'ak_opt_' . $weapon_id );
		} else {
			// Gültigkeit regelt die Version; die Ablaufzeit ist nur Aufräumen (7 Tage statt 12 h, damit nichts von selbst kalt wird).
			set_transient( 'ak_opt_' . $weapon_id, $entry, self::CACHE_TTL );
		}
		self::write_stored_options( $weapon_id, $entry ); // 1.0.26 (Ivo Punkt 2)
		// 1.0.20: kleiner Merker daneben, damit die Waffenauswahl nicht jede Auswahl laden muss (known_empty_map).
		update_option( self::EMPTY_MARK . $weapon_id, array( 'v' => $ver, 'e' => self::options_empty( $o ) ? 1 : 0 ), false );
	}

	/** Ab 1.0.26.2: Merker «Auswahl leer» der aktuellen Version setzen, falls er fehlt oder veraltet ist. */
	public static function mark_empty( $weapon_id, $o ) {
		if ( ! is_array( $o ) ) {
			return;
		}
		$want = array( 'v' => self::cache_version(), 'e' => self::options_empty( $o ) ? 1 : 0 );
		$have = get_option( self::EMPTY_MARK . (int) $weapon_id );
		if ( ! is_array( $have ) || ! isset( $have['v'], $have['e'] ) || (int) $have['v'] !== $want['v'] || (int) $have['e'] !== $want['e'] ) {
			update_option( self::EMPTY_MARK . (int) $weapon_id, $want, false );
		}
	}

	/** Ab 1.0.26: Eintrag array( 'v', 'o' ) der aktuellen Version? */
	public static function entry_fresh( $entry, $ver ) {
		return is_array( $entry ) && isset( $entry['v'], $entry['o'] ) && (int) $ver === (int) $entry['v'] && is_array( $entry['o'] );
	}

	/** Ab 1.0.26: brauchbarer Eintrag (auch einer älteren Version)? */
	public static function entry_any( $entry ) {
		return is_array( $entry ) && isset( $entry['o'] ) && is_array( $entry['o'] );
	}

	/**
	 * Ab 1.0.26 (Ivo Punkt 1): auf eine andere Anfrage warten, die diese Waffe rechnet (Sperre belegt, kein Stand).
	 * Prüft alle WAIT_STEP Sekunden die Sicherung in der Datenbank (direkt, nicht über den Objektcache), höchstens
	 * WAIT_MAX Sekunden je Anfrage gesamt. Ist die Sperre frei, ohne dass ein Ergebnis da ist (die andere Anfrage hat
	 * abgebrochen), wird nicht länger gewartet.
	 *
	 * @return array|null Auswahl der aktuellen Version oder null.
	 */
	public static function wait_for_options( $weapon_id, $ver ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return null;
		}
		while ( self::$waited < self::WAIT_MAX ) {
			usleep( (int) ( self::WAIT_STEP * 1000000 ) );
			self::$waited += self::WAIT_STEP;
			$db = self::stored_options( $weapon_id );
			if ( self::entry_fresh( $db, $ver ) ) {
				return $db['o'];
			}
			unset( $db );
			$since = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'ak_lock_' . (int) $weapon_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( null === $since ) {
				break;
			}
		}
		return null;
	}

	/** Ab 1.0.26: Wert für die Sicherung packen (serialisiert, gzdeflate, base64: nur ASCII, rund ein Zehntel). */
	public static function pack_value( $value ) {
		$raw = serialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( function_exists( 'gzdeflate' ) ) {
			$z = gzdeflate( $raw, 6 );
			if ( false !== $z ) {
				return 'z:' . base64_encode( $z ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			}
		}
		return 's:' . $raw;
	}

	/** Ab 1.0.26: Gegenstück zu pack_value(), null bei unbekanntem oder beschädigtem Inhalt. Nie Objekte. */
	public static function unpack_value( $packed ) {
		$packed = (string) $packed;
		$raw    = null;
		if ( 0 === strpos( $packed, 's:' ) ) {
			$raw = substr( $packed, 2 );
		} elseif ( 0 === strpos( $packed, 'z:' ) && function_exists( 'gzinflate' ) ) {
			$bin = base64_decode( substr( $packed, 2 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$raw = false === $bin ? false : @gzinflate( $bin ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$raw = false === $raw ? null : $raw;
		}
		if ( null === $raw ) {
			return null;
		}
		$v = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors
		return false === $v && 'b:0;' !== $raw ? null : $v;
	}

	/** Ab 1.0.26: Sicherung ak_opt_db_<id> lesen (direkt aus der Datenbank), array( 'v', 'o' ) oder null. */
	public static function stored_options( $weapon_id ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return null;
		}
		$v = self::read_stored( self::OPT_STORE . (int) $weapon_id );
		return self::entry_any( $v ) && isset( $v['v'] ) ? $v : null;
	}

	/** Ab 1.0.26.2: gepackten Wert direkt aus wp_options lesen (am Objektcache vorbei), null wenn nicht da. */
	private static function read_stored( $name ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return null;
		}
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null === $raw ? null : self::unpack_value( $raw );
	}

	/** Ab 1.0.26.2: Wert gepackt direkt in wp_options schreiben (ohne Autoload, am Objektcache vorbei). */
	private static function write_stored( $name, $value ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return;
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
				$name,
				self::pack_value( $value )
			)
		);
	}

	/** Ab 1.0.26: Sicherung schreiben (ohne Autoload, am Objektcache vorbei). */
	private static function write_stored_options( $weapon_id, $entry ) {
		self::write_stored( self::OPT_STORE . (int) $weapon_id, $entry );
	}

	/** Ab 1.0.26: Sicherung einer Waffe löschen (drop_weapon). */
	public static function delete_stored_options( $weapon_id ) {
		global $wpdb;
		if ( $wpdb instanceof wpdb ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => self::OPT_STORE . (int) $weapon_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Ab 1.0.26 (Ivo Punkte 1 und 4): Schutz für die Konfigurator-Seite bzw. das Vorrechnen einschalten.
	 *  - Zeitbremse: check_time() wirft AK_Busy ab $deadline (microtime).
	 *  - $busy_page: ohne Stand nach dem Warten AK_Busy statt selbst rechnen.
	 *
	 * @return array Vorheriger Zustand für guard_end().
	 */
	public static function guard( $busy_page, $deadline ) {
		$prev            = array( self::$busy_page, self::$deadline, self::$mem_guard );
		self::$busy_page = (bool) $busy_page;
		self::$deadline  = (float) $deadline;
		self::$mem_guard = true; // 1.0.26.1: Speicherbremse wie die Zeitbremse.
		return $prev;
	}

	private static $shutdown_hooked = false;

	private static function hook_shutdown() {
		if ( ! self::$shutdown_hooked && function_exists( 'add_action' ) ) {
			self::$shutdown_hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'release_held_locks' ) );
		}
	}

	public static function guard_end( $prev ) {
		self::$busy_page = (bool) $prev[0];
		self::$deadline  = (float) $prev[1];
		self::$mem_guard = ! empty( $prev[2] );
	}

	/** Ab 1.0.26: Ende der Zeitbremse der Konfigurator-Seite (TIME_BUDGET Sekunden ab Beginn der Anfrage). */
	public static function page_deadline() {
		$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true );
		return $start + self::TIME_BUDGET;
	}

	/** Ab 1.0.26 (Ivo Punkt 4): Zeitbremse prüfen (nur wenn mit guard() eingeschaltet). */
	public static function check_time() {
		if ( self::$deadline > 0 && microtime( true ) > self::$deadline ) {
			throw new AK_Busy( 'zeit' );
		}
		// 1.0.26.1: Speicherbremse (nur mit guard()): über MEM_HARD des memory_limit, auch nach dem Freigeben.
		if ( self::$mem_guard && self::memory_high( self::$mem_cap > 0 ? self::$mem_cap : self::MEM_HARD ) ) { // 1.0.26.3: Grenze des Vorrechnens
			throw new AK_Busy( 'speicher' );
		}
	}

	/**
	 * Ab 1.0.26.1 (Fatal «Allowed memory size of 268435456 bytes exhausted», 23.12.): Speicher in Schleifen über viele
	 * Waffen (Knopf auf Zubehörseiten, ?teil=, Waffenauswahl, Vorrechnen) in Etappen freigeben.
	 * Grund: APCu Manager (wie jeder externe Objektcache) behält jeden gelesenen Eintrag bis zum Ende der Anfrage im
	 * Speicher (local_cache), release() kann dort nichts löschen (das würde den Eintrag im APCu selbst löschen).
	 * Gemessen lokal (730 Waffen): /konfigurator/?teil= mit 1.0.26 rund 300 MB, mit 1.0.25 rund 75–107 MB.
	 */
	const MEM_FREE_EVERY = 25;
	/** Ab diesem Anteil am memory_limit wird in Schleifen bei jedem Schritt freigegeben. */
	const MEM_SOFT = 0.5;
	/** Speicherbremse: ab diesem Anteil (nach dem Freigeben) AK_Busy bzw. Schleife abbrechen. */
	const MEM_HARD = 0.7;
	/** Speicherbremse beim Neubau der Waffenauswahl (höher, damit sie nicht dauerhaft nur den alten Stand zeigt). */
	const MEM_PICKER = 0.85;

	private static $mem_guard = false;
	/** Ab 1.0.26.3: > 0 = Grenze der Speicherbremse für check_time() (nur im Vorrechnen, siehe warm_stage). */
	private static $mem_cap = 0.0;
	private static $mem_limit = null;
	private static $mem_logged = false;
	/** Ab 1.0.26.1: > 0 in Schleifen über viele Waffen (bulk()): Sicherung aus der Datenbank nicht in den Transient zurückschreiben. */
	private static $bulk = 0;

	/** Ab 1.0.26.1: memory_limit in Bytes, 0 = ohne Grenze. */
	public static function memory_limit_bytes() {
		if ( null === self::$mem_limit ) {
			$raw = (string) ini_get( 'memory_limit' );
			$b   = function_exists( 'wp_convert_hr_to_bytes' ) ? (int) wp_convert_hr_to_bytes( $raw ) : (int) $raw;
			self::$mem_limit = $b > 0 ? $b : 0;
		}
		return self::$mem_limit;
	}

	/** Ab 1.0.26.1: belegter Anteil am memory_limit (0 ohne Grenze). */
	public static function memory_ratio() {
		$limit = self::memory_limit_bytes();
		return $limit > 0 ? memory_get_usage( true ) / $limit : 0.0;
	}

	/** Ab 1.0.26.1: Spitzenspeicher in MB (für error_log). */
	public static function peak_mb() {
		return round( memory_get_peak_usage( true ) / 1048576, 1 );
	}

	/**
	 * Ab 1.0.26.1: Speicher der Anfrage freigeben: eigene Merker und, bei externem Objektcache, dessen Kopien im
	 * Speicher (flush_runtime; die Einträge bleiben im APCu bzw. in der Datenbank). Ohne externen Objektcache ist der
	 * Objektcache der einzige Speicher, dort löscht release() gezielt.
	 */
	public static function free_memory() {
		self::$options_memo = array();
		if ( ! function_exists( 'wp_using_ext_object_cache' ) || ! wp_using_ext_object_cache() ) {
			return false;
		}
		$done = false;
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) && function_exists( 'wp_cache_flush_runtime' ) ) {
			$done = (bool) wp_cache_flush_runtime();
		} else {
			global $wp_object_cache;
			if ( is_object( $wp_object_cache ) && method_exists( $wp_object_cache, 'flush_runtime' ) ) {
				$done = (bool) $wp_object_cache->flush_runtime(); // APCu Manager: eigene Funktion, meldet wp_cache_supports() nicht.
			}
		}
		if ( $done ) {
			self::return_memory(); // 1.0.26.3
		}
		return $done;
	}

	/**
	 * Ab 1.0.26.3: freie Speicherblöcke an das System zurückgeben (gc_mem_caches). memory_ratio() misst den vom System
	 * belegten Speicher (memory_get_usage( true )); ohne das blieb er nach dem Freigeben hoch (lokal 4000 Teile:
	 * 288 MB vor, 86 MB nach gc_mem_caches), und die Speicherbremse griff weiter, obwohl kaum noch etwas belegt war.
	 */
	public static function return_memory() {
		if ( function_exists( 'gc_mem_caches' ) ) {
			gc_mem_caches();
		}
	}

	/** Ab 1.0.26.1: in Schleifen nach jeder Waffe aufrufen: alle MEM_FREE_EVERY Waffen (bzw. über MEM_SOFT jedes Mal) freigeben. */
	public static function memory_tick( &$n ) {
		++$n;
		if ( 0 === $n % self::MEM_FREE_EVERY || self::memory_ratio() > self::MEM_SOFT ) {
			self::free_memory();
		}
	}

	/** Ab 1.0.26.1: Speicher über MEM_HARD, auch nach dem Freigeben? Meldet es einmal je Anfrage im error_log. */
	public static function memory_high( $hard = self::MEM_HARD ) {
		if ( self::memory_ratio() <= $hard ) {
			return false;
		}
		self::free_memory();
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
		self::return_memory();
		if ( self::memory_ratio() <= $hard ) {
			return false;
		}
		if ( ! self::$mem_logged ) {
			self::$mem_logged = true;
			self::log( 'Speicherbremse bei ' . round( memory_get_usage( true ) / 1048576 ) . ' MB (' . self::request_label() . ')' );
		}
		return true;
	}

	/** Ab 1.0.26.1: Schleife über viele Waffen beginnen (true) bzw. beenden (false), siehe $bulk. */
	public static function bulk( $on ) {
		self::$bulk = max( 0, self::$bulk + ( $on ? 1 : -1 ) );
	}

	/** Ab 1.0.26.1: kurze Zeile im error_log, Präfix [AK]. */
	public static function log( $msg ) {
		error_log( '[AK] ' . $msg ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}

	/** Ab 1.0.26.1: Anfrage für das error_log (Pfad ohne Domain, Cron bzw. CLI). */
	public static function request_label() {
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return 'Cron';
		}
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			return substr( preg_replace( '/[^\x20-\x7e]/', '', (string) $_SERVER['REQUEST_URI'] ), 0, 120 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		return PHP_SAPI;
	}

	/** Ab 1.0.26: Hat diese Anfrage für die Waffe einen alten Stand gezeigt (während eine andere neu rechnet)? */
	public static function served_stale( $weapon_id ) {
		return ! empty( self::$stale_served[ (int) $weapon_id ] );
	}

	/**
	 * Ab 1.0.26: am Ende der Anfrage noch gehaltene Sperren freigeben (nach einem Abbruch, z.B. max_execution_time,
	 * läuft finally nicht, shutdown schon). Nur die Datenbank, nicht der Objektcache (der kann der Grund des Abbruchs sein).
	 */
	public static function release_held_locks() {
		global $wpdb;
		foreach ( array_keys( self::$held_locks ) as $name ) {
			if ( $wpdb instanceof wpdb ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		self::$held_locks = array();
	}

	/**
	 * Sperre gegen gleichzeitiges Neuberechnen derselben Waffe (ab 1.0.9).
	 * Nach LOCK_TTL Sekunden gilt sie als verwaist. Ab 1.0.22 über try_lock() (INSERT IGNORE statt add_option).
	 *
	 * @return bool true = Sperre erhalten (selbst rechnen), false = ein anderer Prozess rechnet.
	 */
	public static function lock( $weapon_id ) {
		return self::try_lock( 'ak_lock_' . (int) $weapon_id, self::LOCK_TTL );
	}

	public static function unlock( $weapon_id ) {
		self::release_lock( 'ak_lock_' . (int) $weapon_id );
	}

	/**
	 * Ab 1.0.22 (Ausfall 14.12.): Sperre unter einem Namen in wp_options, ohne zu warten. INSERT IGNORE ist atomar
	 * (eindeutiger Schlüssel option_name), anders als add_option (prüft zuerst den Objektcache, dann ON DUPLICATE KEY
	 * UPDATE: zwei Prozesse können beide «erhalten» melden). Eine Sperre älter als $ttl Sekunden gilt als verwaist und
	 * wird nur gelöscht, wenn sie noch denselben Zeitstempel trägt (sonst hat sie inzwischen ein anderer übernommen).
	 * Ohne Datenbank (Tests ohne WordPress): immer erhalten.
	 *
	 * @param string $name Optionsname, z.B. ak_lock_picker_g.
	 * @param int    $ttl  Sekunden, nach denen die Sperre als verwaist gilt.
	 * @return bool true = Sperre erhalten.
	 */
	public static function try_lock( $name, $ttl ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return true;
		}
		for ( $i = 0; $i < 2; $i++ ) {
			$ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $ok ) {
				return true;
			}
			$since = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( null !== $since && (int) $since > 0 && time() - (int) $since < (int) $ttl ) {
				return false;
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, (string) $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return false;
	}

	/** Ab 1.0.22: Sperre aus try_lock() freigeben. */
	public static function release_lock( $name ) {
		global $wpdb;
		if ( $wpdb instanceof wpdb ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $name, 'options' ); // Falls 1.0.21 (add_option) sie noch im Objektcache hat.
		}
	}

	/** Ab 1.0.20: Keine Optik und kein Zubehör in der Auswahl (gleiche Regel wie AK_Frontend::known_empty). */
	public static function options_empty( $o ) {
		return empty( $o['optics'] ) && empty( $o['parts'] );
	}

	/**
	 * Ab 1.0.20: known_empty für viele Waffen auf einmal (Waffenauswahl, Knopf auf der Produktseite), ohne jede
	 * zwischengespeicherte Auswahl (je rund 50 KB) zu laden: options_for_weapon() schreibt daneben den Merker
	 * ak_emp_last_<id> (EMPTY_MARK). Ohne externen Objektcache: eine Datenbankabfrage für alle Merker.
	 *
	 * 1.0.20 (Ivo F1, «stale-while-revalidate»): Ein Merker einer älteren Version (bump_cache, z.B. nach einer
	 * Änderung an einem Teil oder einer neuen Plugin-Version) gilt weiter, bis warm_cache() die Waffe neu gerechnet
	 * hat. Sackgassen bleiben so ausgeblendet. Nur Waffen ganz ohne Merker (nie gerechnet oder selbst geändert,
	 * drop_weapon) gelten als «unbekannt» und erscheinen.
	 *
	 * @param int[]      $ids     Waffen.
	 * @param int[]|null $missing Erhält die Waffen ohne Merker der aktuellen Version (zum Nachrechnen in warm_cache):
	 *                            zuerst bisher leere (neues Teil könnte passen), dann unbekannte, dann übrige.
	 * @return array<int,bool> id => true, wenn die Auswahl (zuletzt bekannt) leer ist.
	 */
	public static function known_empty_map( $ids, &$missing = null ) {
		$ids     = array_map( 'intval', (array) $ids );
		$ver     = self::cache_version();
		$marks   = self::empty_marks( $ids );
		$out     = array();
		$todo    = array( array(), array(), array() );
		foreach ( $ids as $id ) {
			if ( isset( self::$options_memo[ $id ] ) ) {
				$out[ $id ] = self::options_empty( self::$options_memo[ $id ] );
				continue;
			}
			$m     = isset( $marks[ $id ] ) ? $marks[ $id ] : null;
			$known = is_array( $m ) && isset( $m['v'], $m['e'] );
			$out[ $id ] = $known && (bool) $m['e'];
			if ( ! $known ) {
				$todo[1][] = $id;
			} elseif ( $ver !== (int) $m['v'] ) {
				$todo[ $m['e'] ? 0 : 2 ][] = $id;
			}
		}
		$missing = array_merge( $todo[0], $todo[1], $todo[2] );
		return $out;
	}

	/** Merker ak_emp_last_<id> lesen: wenige Waffen einzeln, sonst alle mit einer Abfrage. */
	private static function empty_marks( $ids ) {
		global $wpdb;
		$out = array();
		if ( count( $ids ) <= 3 || ! ( $wpdb instanceof wpdb ) || ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) ) {
			foreach ( $ids as $id ) {
				$out[ $id ] = get_option( self::EMPTY_MARK . $id );
			}
			return $out;
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::EMPTY_MARK ) . '%'
			)
		);
		$len = strlen( self::EMPTY_MARK );
		foreach ( (array) $rows as $r ) {
			$out[ (int) substr( $r->option_name, $len ) ] = maybe_unserialize( $r->option_value );
		}
		return $out;
	}

	/**
	 * Ab 1.0.20 (Ivo F2): Lieferbar (Lagerstatus nicht «nicht vorrätig»)? Liest nur das Feld _stock_status
	 * (schnell, im Feld-Cache). Varianten haben ein eigenes Feld.
	 */
	public static function orderable( $product_id ) {
		return 'outofstock' !== get_post_meta( (int) $product_id, '_stock_status', true );
	}

	/**
	 * Ab 1.0.24 (H9): Hat die Waffe einen Preis und ist sie kaufbar? Gleiche Regel wie der Knopf auf der Produktseite
	 * (1.0.23): ohne Preis kein Kaufknopf, dann auch kein Eintrag in der Waffenauswahl.
	 */
	public static function sellable( $product_id ) {
		$id   = (int) $product_id;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			return false;
		}
		// 1.0.24 (Ivo H12): schneller Weg ohne WC-Objekt (wc_get_product kostete beim Neubau der Waffenauswahl rund
		// 7 Abfragen je Waffe). Gleiche Regel wie WC_Product::is_purchasable() für einfache und variable Produkte:
		// veröffentlicht (oder Bearbeiter) und Preis nicht leer. Bei variablen Produkten hält WooCommerce _price am
		// Hauptprodukt mit den Preisen der sichtbaren Varianten nach (sync_price), ohne Variante mit Preis fehlt es,
		// genau das liest auch get_price(). Andere Typen (gruppiert, extern: nie kaufbar), Varianten und ein fremder
		// Filter woocommerce_is_purchasable gehen über das WC-Objekt. Begriffe und Felder sind beim Neubau vorab geladen.
		if ( 'product' === $post->post_type && ! has_filter( 'woocommerce_is_purchasable' ) ) {
			$types = get_the_terms( $id, 'product_type' );
			$type  = ( $types && ! is_wp_error( $types ) ) ? (string) reset( $types )->slug : 'simple';
			if ( in_array( $type, array( 'simple', 'variable' ), true ) ) {
				$viewable = 'publish' === $post->post_status || current_user_can( 'edit_post', $id );
				return $viewable && '' !== (string) get_post_meta( $id, '_price', true );
			}
		}
		$p = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		return $p && $p->is_purchasable() && '' !== (string) $p->get_price();
	}

	/**
	 * Ab 1.0.20 (Ivo F2): Auswahl einer Waffe ohne nicht lieferbare Teile (outofstock). Die zwischengespeicherte Auswahl
	 * hängt nicht vom Lager ab (siehe STOCK_PRICE_KEYS), darum hier beim Anzeigen. Eine Optik, deren passende Montagen
	 * alle nicht lieferbar sind, fällt mit weg, ebenso Zubehör, dessen nötige Adapterschienen alle fehlen.
	 */
	public static function available_options( $o ) {
		$ok   = array( __CLASS__, 'orderable' );
		$keep = function ( $ids ) use ( $ok ) {
			return array_values( array_filter( array_map( 'intval', (array) $ids ), $ok ) );
		};
		// Ab 1.0.23: direkt auf der Waffe und je Basis getrennt; eine nicht lieferbare Basis fällt mit ihren Optiken weg.
		$bases  = isset( $o['optic_bases'] ) ? (array) $o['optic_bases'] : array();
		$direct = self::available_optic_set(
			array(
				'optics'     => array_diff_key( $o['optics'], $bases ),
				'mounts'     => $o['mounts'],
				'magnifiers' => isset( $o['magnifiers'] ) ? $o['magnifiers'] : array(),
				'mag_mounts' => isset( $o['mag_mounts'] ) ? $o['mag_mounts'] : array(),
				'optic_mags' => isset( $o['optic_mags'] ) ? $o['optic_mags'] : array(),
			)
		);
		$via = array();
		foreach ( isset( $o['via'] ) ? (array) $o['via'] : array() as $base_id => $set ) {
			if ( ! self::orderable( $base_id ) ) {
				continue;
			}
			$set = self::available_optic_set( $set );
			if ( $set['optics'] ) {
				$via[ (int) $base_id ] = $set;
			}
		}
		$o = array_merge( $o, self::merge_via( $direct, $via, array_keys( $o['optics'] ) ) );
		$adapters = array();
		$parts    = array();
		foreach ( isset( $o['parts'] ) ? $o['parts'] : array() as $g => $ids ) {
			foreach ( $keep( $ids ) as $id ) {
				$need = isset( $o['adapters'][ $id ] ) ? (array) $o['adapters'][ $id ] : array();
				if ( $need ) {
					$have = $keep( $need );
					if ( ! $have ) {
						continue;
					}
					$adapters[ $id ] = $have;
				}
				$parts[ $g ][] = $id;
			}
		}
		$o['parts']      = $parts;
		$o['adapters']   = $adapters;
		return $o;
	}

	/** Ab 1.0.23: nicht lieferbare Optiken, Montagen und Magnifier aus einer Teil-Auswahl (optic_set) entfernen. */
	public static function available_optic_set( $o ) {
		$ok     = array( __CLASS__, 'orderable' );
		$keep   = function ( $ids ) use ( $ok ) {
			return array_values( array_filter( array_map( 'intval', (array) $ids ), $ok ) );
		};
		$mounts = $keep( $o['mounts'] );
		$optics = array();
		foreach ( $o['optics'] as $id => $need ) {
			if ( ! self::orderable( $id ) ) {
				continue;
			}
			$have = array_values( array_intersect( array_map( 'intval', (array) $need ), $mounts ) );
			if ( $need && ! $have ) {
				continue;
			}
			$optics[ $id ] = $have;
		}
		$mag_mounts = $keep( isset( $o['mag_mounts'] ) ? $o['mag_mounts'] : array() );
		$mags       = array();
		foreach ( isset( $o['magnifiers'] ) ? $o['magnifiers'] : array() as $id => $need ) {
			if ( ! self::orderable( $id ) ) {
				continue;
			}
			$have = array_values( array_intersect( array_map( 'intval', (array) $need ), $mag_mounts ) );
			if ( $need && ! $have ) {
				continue;
			}
			$mags[ $id ] = $have;
		}
		$optic_mags = array();
		foreach ( isset( $o['optic_mags'] ) ? $o['optic_mags'] : array() as $id => $list ) {
			if ( isset( $optics[ $id ] ) ) {
				$list = array_values( array_intersect( array_map( 'intval', (array) $list ), array_keys( $mags ) ) );
				if ( $list ) {
					$optic_mags[ $id ] = $list;
				}
			}
		}
		return array(
			'optics'     => $optics,
			'mounts'     => $mounts,
			'magnifiers' => $mags,
			'mag_mounts' => $mag_mounts,
			'optic_mags' => $optic_mags,
		);
	}

	/** Liegen die Optionen dieser Waffe schon im Cache? */
	public static function options_cached( $weapon_id ) {
		if ( isset( self::$options_memo[ (int) $weapon_id ] ) ) {
			return true;
		}
		$hit = get_transient( 'ak_opt_' . (int) $weapon_id );
		$ok  = is_array( $hit ) && isset( $hit['v'] ) && self::cache_version() === (int) $hit['v'];
		unset( $hit );
		self::release( $weapon_id );
		return $ok;
	}

	/**
	 * Ab 1.0.19: Optionen einer Waffe wieder aus dem Speicher nehmen. Schleifen über alle Waffen (Waffenauswahl,
	 * Knopf auf Zubehörseiten) hielten sonst jede Auswahl im Speicher (eigener Merker und WordPress-Optionscache)
	 * und brachen am 10.12. mit über 256 MB ab («kritischer Fehler»). Nur ohne externen Objektcache, sonst würde
	 * das Löschen den Eintrag selbst entfernen.
	 */
	public static function release( $weapon_id ) {
		$weapon_id = (int) $weapon_id;
		unset( self::$options_memo[ $weapon_id ] );
		if ( function_exists( 'wp_using_ext_object_cache' ) && ! wp_using_ext_object_cache() && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( '_transient_ak_opt_' . $weapon_id, 'options' );
			wp_cache_delete( '_transient_timeout_ak_opt_' . $weapon_id, 'options' );
		}
	}

	/**
	 * Ab 1.0.26.1: Plugin-Version für die Gültigkeit der Stände (Auswahl je Waffe, Waffenauswahl, Filter-Speicher):
	 * nur die ersten drei Stellen von AK_VERSION. Ein Patch (vierte Stelle, z.B. 1.0.26.1) darf Regeln und Ausgabe
	 * nicht ändern und lässt darum alle Stände gültig; eine neue Version (1.0.27) rechnet wie bisher neu.
	 */
	public static function code_version() {
		$v = defined( 'AK_VERSION' ) ? (string) AK_VERSION : '';
		return implode( '.', array_slice( explode( '.', $v ), 0, 3 ) );
	}

	/** Cache-Version: eine Änderung an einem Teil (oder neue Plugin-Version) macht alle Einträge ungültig. */
	public static function cache_version() {
		if ( ( self::$attr_queue || self::$fp_refresh ) && ! self::$attr_busy ) {
			self::attr_flush(); // 1.0.27: ausstehende Attribut-Änderungen vor dem Lesen werten.
		}
		return (int) get_option( 'ak_cache_ver', 1 );
	}

	public static function bump_cache() {
		if ( self::$bumped ) {
			return;
		}
		self::$bumped       = true;
		self::$options_memo = array();
		self::$role_memo    = array();
		update_option( 'ak_cache_ver', self::cache_version() + 1, false );
		self::schedule_warm();
	}

	public static function compute_options_for_weapon( $weapon_id ) {
		self::check_time(); // 1.0.26 (Ivo Punkt 4): Zeitbremse, nur mit guard() aktiv.
		$blocked = self::blocked( $weapon_id );
		$allowed = function ( $ids ) use ( $weapon_id, $blocked ) {
			return array_values(
				array_filter(
					array_diff( $ids, $blocked ),
					function ( $id ) use ( $weapon_id ) {
						return self::platform_ok( $weapon_id, $id ) && self::weapon_type_ok( $weapon_id, $id );
					}
				)
			);
		};
		$mounts    = $allowed( self::products_by_role( 'montage' ) );
		$optic_ids = $allowed( self::products_by_role( 'optik' ) );
		$pistol    = 'pistole' === self::weapon_type( $weapon_id );
		$mag_ids   = $pistol ? array() : $allowed( self::products_by_role( 'magnifier' ) );
		$w_ifs     = self::interfaces( $weapon_id );

		// Optik, Montage und Magnifier direkt auf der Optik-Aufnahme der Waffe (wie bis 1.0.22).
		$direct = self::optic_set( $weapon_id, $w_ifs, $mounts, $optic_ids, $mag_ids, $pistol, 0.0 );

		// Ab 1.0.23 (Ruedi 15.12.): zweistufige Kette wie an der Mündung. Eine Basis (Montage-Art «basis») sitzt auf der
		// Optik-Aufnahme der Waffe (z.B. m1a) und hat einen Ausgang (z.B. picatinny). Darauf passt alles, was auf den
		// Ausgang passt (Rotpunkt direkt oder mit Platte, Zielfernrohr mit Montage, Magnifier). Nur für Optiken, die nicht
		// schon direkt auf die Waffe passen. Eine Basis ohne passende Optik wird nicht angeboten (keine Sackgasse).
		$via   = array();
		$skip  = array_map( 'intval', array_keys( $direct['optics'] ) );
		$rest  = array_values( array_diff( $optic_ids, $skip ) );
		if ( $w_ifs && $rest ) {
			foreach ( $mounts as $base_id ) {
				self::check_time();
				if ( 'basis' !== self::mount_type( $base_id ) || ! array_intersect( $w_ifs, self::interfaces( $base_id ) ) ) {
					continue;
				}
				$outs = self::outputs( $base_id );
				if ( ! $outs ) {
					continue;
				}
				$set = self::optic_set( $weapon_id, $outs, $mounts, $rest, $mag_ids, $pistol, self::axis_height( $base_id ) );
				if ( $set['optics'] ) {
					$via[ (int) $base_id ] = $set;
				}
			}
		}
		$merged = self::merge_via( $direct, $via, $optic_ids );


		$parts = array();
		$muzzle = array();
		$all_acc  = $allowed( self::products_by_role( 'zubehoer' ) );
		$rails    = array_values(
			array_filter(
				$all_acc,
				function ( $id ) {
					return 'adapterschiene' === self::group( $id );
				}
			)
		);
		$adapters = array();
		$slots    = array();
		foreach ( $all_acc as $acc_id ) {
			self::check_time();
			$g = self::group( $acc_id );
			if ( 'adapterschiene' === $g ) {
				continue;
			}
			if ( in_array( $g, self::MUZZLE_CHAIN, true ) ) {
				$muzzle[ $g ][] = $acc_id;
			} elseif ( '' !== ( $slot_key = self::fitting_slot( $weapon_id, $acc_id ) ) ) { // phpcs:ignore
				$parts[ $g ][]      = $acc_id;
				$slots[ $acc_id ]   = $slot_key;
			} else {
				list( $via, $slot_key ) = self::adapters_for( $weapon_id, $acc_id, $rails );
				if ( $via ) {
					$parts[ $g ][]       = $acc_id;
					$adapters[ $acc_id ] = $via;
					$slots[ $acc_id ]    = $slot_key;
				}
			}
		}
		// Mündung: nur Teile, die in mindestens einer gültigen Kette vorkommen.
		$aufs = array_merge( array( 0 ), isset( $muzzle['muendungsaufsatz'] ) ? $muzzle['muendungsaufsatz'] : array() );
		$hubs = array_merge( array( 0 ), isset( $muzzle['hub'] ) ? $muzzle['hub'] : array() );
		$sds  = array_merge( array( 0 ), isset( $muzzle['schalldaempfer'] ) ? $muzzle['schalldaempfer'] : array() );
		// Lineare Prüfung statt Dreifachschleife (gleiches Ergebnis wie muzzle_chain_valid für jede Kombination).
		$ok     = array();
		$thread = self::weapon_slot( $weapon_id, 'muendung' );
		$t_ifs  = $thread ? $thread['interfaces'] : array();
		$base   = array(); // Enden ohne Mündungsaufsatz (Gewinde, Originalaufsatz).
		foreach ( self::muzzle_ends( $weapon_id ) as $end ) {
			$base = array_merge( $base, $end['interfaces'] );
		}
		$cal = array();
		$cal_ok = function ( $id ) use ( $weapon_id, &$cal ) {
			if ( ! isset( $cal[ $id ] ) ) {
				$cal[ $id ] = self::caliber_ok( $weapon_id, $id );
			}
			return $cal[ $id ];
		};
		// Ausgänge der gültigen Mündungsaufsätze.
		$sources = array( 0 => $base ); // 0 = kein Aufsatz.
		foreach ( array_slice( $aufs, 1 ) as $a ) {
			if ( $t_ifs && $cal_ok( $a ) && array_intersect( $t_ifs, self::interfaces( $a ) ) ) {
				$ok['muendungsaufsatz'][ $a ] = true;
				$sources[ $a ]                = self::outputs( $a );
			}
		}
		// Ab 1.0.13: Blast Regulator auf einem gültigen Ende (Gewinde, Originalaufsatz, Ausgang eines Aufsatzes).
		foreach ( isset( $muzzle['blastregulator'] ) ? $muzzle['blastregulator'] : array() as $b ) {
			if ( ! $cal_ok( $b ) ) {
				continue;
			}
			$b_ifs = self::interfaces( $b );
			foreach ( $sources as $outs ) {
				if ( array_intersect( $outs, $b_ifs ) ) {
					$ok['blastregulator'][ $b ] = true;
					break;
				}
			}
		}
		// HUBs: auf einem gültigen Ende. Merkt sich, über welche Aufsätze der HUB erreichbar ist.
		$hub_out = array();
		foreach ( array_slice( $hubs, 1 ) as $h ) {
			if ( ! $cal_ok( $h ) ) {
				continue;
			}
			$h_ifs = self::interfaces( $h );
			foreach ( $sources as $a => $outs ) {
				if ( array_intersect( $outs, $h_ifs ) ) {
					$hub_out[ $h ][] = $a;
				}
			}
		}
		// Schalldämpfer: direkt auf einem Ende oder auf einem erreichbaren HUB.
		// Ab 1.0.13: Ein HUB ist nur wählbar, wenn mindestens ein passender Dämpfer auf ihm sitzt (sonst Sackgasse).
		foreach ( array_slice( $sds, 1 ) as $d ) {
			if ( ! $cal_ok( $d ) ) {
				continue;
			}
			$d_ifs = self::interfaces( $d );
			foreach ( $sources as $a => $outs ) {
				if ( array_intersect( $outs, $d_ifs ) ) {
					$ok['schalldaempfer'][ $d ] = true;
					break;
				}
			}
			foreach ( $hub_out as $h => $via ) {
				if ( array_intersect( self::outputs( $h ), $d_ifs ) ) {
					$ok['schalldaempfer'][ $d ] = true;
					$ok['hub'][ $h ]            = true;
				}
			}
		}
		if ( ! empty( $ok['hub'] ) ) {
			// Reihenfolge wie bisher (wie die HUB-Liste der Rolle).
			$ok['hub'] = array_fill_keys( array_values( array_intersect( array_slice( $hubs, 1 ), array_keys( $ok['hub'] ) ) ), true );
		}
		foreach ( self::MUZZLE_CHAIN as $g ) {
			if ( ! empty( $ok[ $g ] ) ) {
				$parts[ $g ] = array_map( 'intval', array_keys( $ok[ $g ] ) );
			}
		}

		return array_merge(
			$merged,
			array(
				'parts'    => $parts,
				'adapters' => $adapters,
				'slots'    => $slots,
			)
		);
	}

	/**
	 * Ab 1.0.23: Optiken, Montagen und Magnifier auf einer Optik-Aufnahme (Schnittstellen $ifs): der Waffe selbst oder
	 * dem Ausgang einer Basis. Gleiche Regeln wie bis 1.0.22 (Rohr, Achshöhe gegen Freiraum, Adapterplatte, Magnifier).
	 *
	 * @param int   $weapon_id Waffe (Freiraum, Schienenenden für Rotpunkt + Magnifier).
	 * @param array $ifs       Schnittstellen der Aufnahme.
	 * @param int[] $mounts    erlaubte Montagen.
	 * @param int[] $optic_ids erlaubte Optiken.
	 * @param int[] $mag_ids   erlaubte Magnifier (Pistole: keine).
	 * @param bool  $pistol    Pistole: nur Rotpunkte.
	 * @param float $base_h    Höhe der Basis in mm (Auflage Waffe → Ausgang), 0 = direkt auf der Waffe.
	 * @return array{optics: array, mounts: int[], magnifiers: array, mag_mounts: int[], optic_mags: array}
	 */
	public static function optic_set( $weapon_id, $ifs, $mounts, $optic_ids, $mag_ids, $pistol, $base_h ) {
		$optics      = array();
		$used_mounts = array();
		// Einmal pro Montage vorrechnen statt für jedes Paar Optik/Montage (sonst bei vielen Montagen zu langsam).
		// Auf einer Basis steht die Optik um die Höhe der Basis höher: mehr Freiraum unter Objektiv und Okular.
		$clearance = self::clearance( $weapon_id ) + max( 0.0, (float) $base_h );
		$ring      = array(); // Montagen für Optik mit Mittelrohr: id => array( Rohr, Achshöhe ).
		$plate_out = array(); // Adapterplatten: id => Ausgänge.
		$mag_ring  = array(); // Magnifier-Montagen auf dieser Aufnahme.
		foreach ( $mounts as $mount_id ) {
			$type = self::mount_type( $mount_id );
			if ( 'basis' === $type || ! array_intersect( $ifs, self::interfaces( $mount_id ) ) ) {
				continue;
			}
			if ( 'magnifier' === $type ) {
				$mag_ring[] = $mount_id;
			} elseif ( 'footprint' === $type ) {
				$plate_out[ $mount_id ] = self::outputs( $mount_id );
			} else {
				$ring[ $mount_id ] = array( self::tube( $mount_id ), self::axis_height( $mount_id ) );
			}
		}

		foreach ( $optic_ids as $optic_id ) {
			self::check_time(); // 1.0.26
			$direct = self::is_direct( $optic_id );
			if ( $pistol && ( ! $direct || self::is_rail_scope( $optic_id ) ) ) {
				continue; // Pistole: nur Rotpunkte (direkt oder über Adapterplatte), keine Zielfernrohre (auch nicht mit Schiene).
			}
			if ( $direct ) {
				$o_ifs = self::interfaces( $optic_id );
				if ( array_intersect( $ifs, $o_ifs ) ) {
					$optics[ $optic_id ] = array();
					continue;
				}
				// Rotpunkt mit Footprint auf Schiene: über eine passende Adapterplatte.
				$plates = array();
				foreach ( $plate_out as $plate_id => $outs ) {
					if ( array_intersect( $outs, $o_ifs ) ) {
						$plates[] = $plate_id;
					}
				}
				if ( $plates ) {
					$optics[ $optic_id ] = $plates;
					$used_mounts         = array_merge( $used_mounts, $plates );
				}
				continue;
			}
			$o_tube = self::tube( $optic_id );
			if ( $o_tube <= 0 ) {
				continue;
			}
			$depth   = self::optic_depth( $optic_id );
			$fitting = array();
			foreach ( $ring as $mount_id => $info ) {
				list( $m_tube, $height ) = $info;
				if ( abs( $o_tube - $m_tube ) >= 0.01 ) {
					continue;
				}
				// Wie height_ok(): Optik darf nicht auf der Waffe aufliegen.
				if ( $depth > 0 && $height > 0 && $height + $clearance < $depth + 1 ) {
					continue;
				}
				$fitting[] = $mount_id;
			}
			if ( $fitting ) {
				$optics[ $optic_id ] = $fitting;
				$used_mounts         = array_merge( $used_mounts, $fitting );
			}
		}

		// Magnifier: mit eigener Halterung direkt auf die Schiene, sonst über eine Magnifier-Montage.
		$mags       = array();
		$mag_mounts = array();
		foreach ( $mag_ids as $mag_id ) {
			if ( self::is_direct( $mag_id ) ) {
				if ( array_intersect( $ifs, self::interfaces( $mag_id ) ) ) {
					$mags[ $mag_id ] = array();
				}
				continue;
			}
			$tube = self::tube( $mag_id );
			$fit  = array();
			foreach ( $mag_ring as $m ) {
				if ( $tube > 0 && abs( $tube - self::tube( $m ) ) < 0.01 ) {
					$fit[] = $m;
				}
			}
			if ( $fit ) {
				$mags[ $mag_id ] = $fit;
				$mag_mounts      = array_merge( $mag_mounts, $fit );
			}
		}
		$optic_mags = array();
		foreach ( $optics as $optic_id => $plates ) {
			if ( ! $mags || ! self::takes_magnifier( $optic_id ) ) {
				continue;
			}
			foreach ( $mags as $mag_id => $mm ) {
				$ok = false;
				foreach ( ( $plates ? $plates : array( 0 ) ) as $plate ) {
					foreach ( ( $mm ? $mm : array( 0 ) ) as $m ) {
						if ( self::mag_combo_ok( $weapon_id, $optic_id, $plate, $mag_id, $m ) ) {
							$ok = true;
							break 2;
						}
					}
				}
				if ( $ok ) {
					$optic_mags[ $optic_id ][] = (int) $mag_id;
				}
			}
		}

		return array(
			'optics'     => $optics,
			'mounts'     => array_values( array_unique( $used_mounts ) ),
			'magnifiers' => $mags,
			'mag_mounts' => array_values( array_unique( $mag_mounts ) ),
			'optic_mags' => $optic_mags,
		);
	}

	/**
	 * Ab 1.0.23: Auswahl direkt auf der Waffe und über Basen zusammenführen.
	 *  - optics: alle Optiken in der Reihenfolge der Rolle; Optiken über eine Basis mit allen Montagen aller Basen.
	 *  - mounts, mag_mounts: alle vorkommenden (für die Vorschau und die Knöpfe auf den Produktseiten).
	 *  - magnifiers, optic_mags: nur direkt auf der Waffe (über eine Basis: via[Basis]).
	 *  - via: Basis-ID => Auswahl auf ihrem Ausgang (gleicher Aufbau), optic_bases: Optik => Basen, bases: alle Basen.
	 *
	 * @param array $direct Auswahl direkt auf der Waffe (optic_set).
	 * @param array $via    Basis-ID => Auswahl (optic_set).
	 * @param int[] $order  Reihenfolge der Optiken (Rolle).
	 */
	public static function merge_via( $direct, $via, $order = null ) {
		$out = array(
			'optics'      => $direct['optics'],
			'mounts'      => array_map( 'intval', (array) $direct['mounts'] ),
			'magnifiers'  => $direct['magnifiers'],
			'mag_mounts'  => array_map( 'intval', (array) $direct['mag_mounts'] ),
			'optic_mags'  => $direct['optic_mags'],
			'via'         => array(),
			'optic_bases' => array(),
			'bases'       => array(),
		);
		if ( ! $via ) {
			return $out;
		}
		$extra = array();
		foreach ( $via as $base_id => $set ) {
			$out['via'][ (int) $base_id ] = $set;
			$out['bases'][]               = (int) $base_id;
			foreach ( $set['optics'] as $optic_id => $m ) {
				if ( isset( $out['optics'][ $optic_id ] ) ) {
					continue; // Passt direkt auf die Waffe: keine Basis nötig.
				}
				$out['optic_bases'][ $optic_id ][] = (int) $base_id;
				$extra[ $optic_id ]                = array_values( array_unique( array_merge( isset( $extra[ $optic_id ] ) ? $extra[ $optic_id ] : array(), array_map( 'intval', (array) $m ) ) ) );
			}
			$out['mounts']     = array_merge( $out['mounts'], array_map( 'intval', (array) $set['mounts'] ) );
			$out['mag_mounts'] = array_merge( $out['mag_mounts'], array_map( 'intval', (array) $set['mag_mounts'] ) );
		}
		$all = $out['optics'] + $extra;
		if ( null !== $order ) {
			$sorted = array();
			foreach ( $order as $id ) {
				if ( isset( $all[ $id ] ) ) {
					$sorted[ $id ] = $all[ $id ];
				}
			}
			$all = $sorted + $all;
		}
		$out['optics']     = $all;
		$out['mounts']     = array_values( array_unique( $out['mounts'] ) );
		$out['mag_mounts'] = array_values( array_unique( $out['mag_mounts'] ) );
		return $out;
	}

	/**
	 * Ab 1.0.23: Auswahl für eine Optik: direkt auf der Waffe (Basis 0) oder auf dem Ausgang der Basis.
	 * Liefert die Teil-Auswahl (optics, magnifiers, optic_mags …) oder null, wenn die Optik so nicht passt.
	 */
	public static function optic_source( $o, $optic_id, $base_id = 0 ) {
		$bases = isset( $o['optic_bases'][ $optic_id ] ) ? (array) $o['optic_bases'][ $optic_id ] : array();
		if ( ! $base_id ) {
			return ! $bases && array_key_exists( $optic_id, $o['optics'] ) ? $o : null;
		}
		if ( ! in_array( (int) $base_id, array_map( 'intval', $bases ), true ) || empty( $o['via'][ $base_id ]['optics'] ) ) {
			return null;
		}
		$set = $o['via'][ $base_id ];
		return array_key_exists( $optic_id, $set['optics'] ) ? $set : null;
	}


	/** Adapterschienen, über die ein Zubehör an seinen Steckplatz passt (Eingang = Steckplatz, Ausgang = Zubehör). */
	public static function adapters_for( $weapon_id, $acc_id, $rails ) {
		$need = self::interfaces( $acc_id );
		foreach ( self::group_slots( self::group( $acc_id ) ) as $slot_key ) {
			$slot = self::weapon_slot( $weapon_id, $slot_key );
			if ( ! $slot ) {
				continue;
			}
			$out = array();
			foreach ( $rails as $r ) {
				if ( array_intersect( $slot['interfaces'], self::interfaces( $r ) ) && array_intersect( self::outputs( $r ), $need ) ) {
					$out[] = (int) $r;
				}
			}
			if ( $out ) {
				return array( $out, $slot_key );
			}
		}
		return array( array(), '' );
	}

	/**
	 * Ab 1.0.22 (Ivo N1): Produktname als reiner Text für Meldungen, die der Browser mit .text() setzt (JSON).
	 * get_the_title() macht aus «1/2x28» «1/2&#215;28» (wptexturize); get_name() liefert den gespeicherten Namen.
	 */
	public static function plain_name( $product_id ) {
		$p = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$name = $p ? $p->get_name() : get_the_title( $product_id );
		return html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Serverseitige Prüfung einer Auswahl.
	 *
	 * @param int   $weapon_id Waffe.
	 * @param int   $optic_id  Optik oder 0.
	 * @param int   $mount_id  Montage oder 0.
	 * @param array $parts     Gruppe => Produkt-ID.
	 * @param int   $base_id   Ab 1.0.23: Basis (Montage-Art «basis») unter der Optik oder 0.
	 */
	public static function validate_selection( $weapon_id, $optic_id, $mount_id, $parts = array(), $adapters = array(), $mag_id = 0, $mag_mount_id = 0, $base_id = 0 ) {
		if ( 'waffe' !== self::role( $weapon_id ) || ! self::is_ready( $weapon_id ) ) {
			return new WP_Error( 'ak_weapon', 'Diese Waffe ist nicht für den Konfigurator eingerichtet.' );
		}
		// 1.0.20 (Ivo F2): nicht lieferbare Waffe oder Teile mit klarem Grund statt Fehlermeldung von WooCommerce.
		if ( ! self::orderable( $weapon_id ) ) {
			return new WP_Error( 'ak_stock', 'Diese Waffe ist zurzeit nicht lieferbar.' );
		}
		foreach ( array_merge( array( $optic_id, $mount_id, $mag_id, $mag_mount_id, $base_id ), array_values( (array) $parts ), array_values( (array) $adapters ) ) as $sel_id ) {
			if ( $sel_id && ! self::orderable( $sel_id ) ) {
				return new WP_Error( 'ak_stock', self::plain_name( $sel_id ) . ' ist zurzeit nicht lieferbar. Bitte ein anderes Teil wählen.' );
			}
		}
		$all     = self::options_for_weapon( $weapon_id, false ); // Warenkorb: nie die alte Auswahl während des Neuberechnens.
		$options = $all;
		if ( $optic_id ) {
			if ( ! array_key_exists( $optic_id, $all['optics'] ) ) {
				return new WP_Error( 'ak_optic', 'Diese Optik passt nicht auf die gewählte Waffe.' );
			}
			// Ab 1.0.23: Optik über eine Basis (z.B. Schiene auf der M1A-Aufnahme): Montage und Magnifier auf deren Ausgang.
			$needs_base = ! empty( $all['optic_bases'][ $optic_id ] );
			if ( $needs_base && ! $base_id ) {
				return new WP_Error( 'ak_basis', 'Für ' . self::plain_name( $optic_id ) . ' braucht es eine passende Basis (Schiene) auf der Waffe.' );
			}
			if ( ! $needs_base && $base_id ) {
				return new WP_Error( 'ak_basis', 'Diese Optik braucht keine Basis.' );
			}
			$options = self::optic_source( $all, $optic_id, $base_id );
			if ( null === $options ) {
				return new WP_Error( 'ak_basis', 'Diese Basis passt nicht zur gewählten Optik.' );
			}
			$needs_mount = ! empty( $options['optics'][ $optic_id ] );
			if ( $needs_mount && ! in_array( $mount_id, $options['optics'][ $optic_id ], true ) ) {
				return new WP_Error( 'ak_mount', 'Bitte eine passende Montage wählen.' );
			}
			if ( ! $needs_mount && $mount_id ) {
				return new WP_Error( 'ak_mount', 'Diese Optik braucht keine zusätzliche Montage.' );
			}
		} elseif ( $mount_id ) {
			return new WP_Error( 'ak_mount', 'Eine Montage gibt es nur zusammen mit einer Optik.' );
		} elseif ( $base_id ) {
			return new WP_Error( 'ak_basis', 'Eine Basis gibt es nur zusammen mit einer Optik.' );
		}
		if ( $mag_id ) {
			if ( ! $optic_id || empty( $options['optic_mags'][ $optic_id ] ) || ! in_array( $mag_id, $options['optic_mags'][ $optic_id ], true ) ) {
				return new WP_Error( 'ak_mag', 'Dieser Magnifier passt nicht zur gewählten Optik.' );
			}
			$need = $options['magnifiers'][ $mag_id ];
			if ( $need && ! in_array( $mag_mount_id, $need, true ) ) {
				return new WP_Error( 'ak_mag', 'Bitte eine passende Halterung für den Magnifier wählen.' );
			}
			if ( ! $need && $mag_mount_id ) {
				return new WP_Error( 'ak_mag', 'Dieser Magnifier hat schon eine Halterung.' );
			}
			if ( ! self::mag_combo_ok( $weapon_id, $optic_id, $mount_id, $mag_id, $mag_mount_id ) ) {
				return new WP_Error( 'ak_mag', 'Magnifier und Rotpunkt haben nicht die gleiche Achshöhe oder zu wenig Platz auf der Schiene.' );
			}
		} elseif ( $mag_mount_id ) {
			return new WP_Error( 'ak_mag', 'Eine Magnifier-Halterung gibt es nur zusammen mit einem Magnifier.' );
		}
		$options = $all;
		foreach ( $parts as $group => $acc_id ) {
			if ( ! isset( self::GROUPS[ $group ] ) || empty( $options['parts'][ $group ] ) || ! in_array( $acc_id, $options['parts'][ $group ], true ) ) {
				return new WP_Error( 'ak_part', 'Ein gewähltes Zubehör passt nicht auf diese Waffe.' );
			}
		}
		foreach ( $parts as $group => $acc_id ) {
			$need = isset( $options['adapters'][ $acc_id ] ) ? $options['adapters'][ $acc_id ] : array();
			$got  = isset( $adapters[ $group ] ) ? (int) $adapters[ $group ] : 0;
			if ( $need && ! in_array( $got, $need, true ) ) {
				return new WP_Error( 'ak_adapter', 'Für ' . self::plain_name( $acc_id ) . ' braucht es eine passende Adapterschiene.' );
			}
			if ( ! $need && $got ) {
				return new WP_Error( 'ak_adapter', 'Für ' . self::plain_name( $acc_id ) . ' braucht es keine Adapterschiene.' );
			}
		}
		if ( array_diff_key( $adapters, $parts ) ) {
			return new WP_Error( 'ak_adapter', 'Eine Adapterschiene gibt es nur zusammen mit einem Zubehör.' );
		}
		$chain = array_intersect_key( $parts, array_flip( self::MUZZLE_CHAIN ) );
		if ( $chain && ! self::muzzle_chain_valid( $weapon_id, $chain ) ) {
			return new WP_Error( 'ak_muzzle', 'Die gewählten Teile an der Mündung passen nicht zusammen. Ein Schalldämpfer passt direkt auf ein gleiches Mündungsgewinde oder auf einen passenden HUB.' );
		}
		if ( ! $optic_id && ! $parts ) {
			return new WP_Error( 'ak_empty', 'Bitte mindestens ein Zubehör wählen.' );
		}
		// Ab 1.0.9: gesperrte Kombinationen (z.B. Langwaffe ohne Schulterstütze, Art. 33 Abs. 3 WV).
		$erwerb = AK_Erwerb::for_selection( $weapon_id, array_merge( array( $optic_id, $mount_id, $mag_id, $mag_mount_id, $base_id ), array_values( $parts ), array_values( $adapters ) ) );
		if ( $erwerb['sperre'] ) {
			return new WP_Error( 'ak_sperre', implode( ' ', $erwerb['sperre'] ) );
		}
		return true;
	}

	/** Bekannte Schnittstellen: Standardliste, im Shop verwendete Werte und Gewinde-Attribute. */
	public static function known_interfaces() {
		global $wpdb;
		$list = array_keys( self::KNOWN_INTERFACES );
		$rows = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_ak_schnittstelle','_ak_ausgang','_ak_muzzle_device_if') OR meta_key LIKE '\\_ak\\_slot\\_%\\_if'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $r ) {
			$list = array_merge( $list, self::split( $r ) );
		}
		foreach ( array( 'pa_muendungsgewinde', 'pa_hub-gewinde' ) as $tax ) {
			$terms = taxonomy_exists( $tax ) ? get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'names' ) ) : array();
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $t ) {
					$list = array_merge( $list, self::split( $t ) );
				}
			}
		}
		$out = array();
		foreach ( array_unique( array_filter( $list ) ) as $v ) {
			$out[ $v ] = self::interface_kind( $v );
		}
		return $out;
	}

	/** Art einer Schnittstelle für die Vorschläge im Backend: optik, schiene, gewinde, schaft, griff, andere. */
	public static function interface_kind( $v ) {
		if ( isset( self::KNOWN_INTERFACES[ $v ] ) ) {
			return self::KNOWN_INTERFACES[ $v ];
		}
		if ( preg_match( '/buffer|schaft|stock/', $v ) ) {
			return 'schaft';
		}
		if ( preg_match( '/griff|grip/', $v ) ) {
			return 'griff';
		}
		if ( preg_match( '/\d.*x\s*\d|-lh$|lug|taper/', $v ) ) {
			return 'gewinde';
		}
		return 'andere';
	}

	/**
	 * Hersteller für den Filter: Marke (Taxonomie product_brand) wie im Shop, sonst Attribut «Hersteller» (pa_hersteller).
	 * Varianten nehmen die Marke des Hauptprodukts.
	 */
	public static function brand( $product_id ) {
		$pid = self::parent_of( $product_id ) ? self::parent_of( $product_id ) : $product_id;
		if ( taxonomy_exists( 'product_brand' ) ) {
			$names = self::term_names( $pid, 'product_brand' );
			if ( $names ) {
				return trim( implode( ', ', array_map( 'wp_specialchars_decode', $names ) ) );
			}
		}
		$product = wc_get_product( $product_id );
		return $product ? trim( wp_specialchars_decode( (string) $product->get_attribute( 'pa_hersteller' ) ) ) : '';
	}

	/**
	 * Serverzeit 02.01.2027: Namen der Begriffe eines Produkts, nach Namen sortiert (wie wp_get_post_terms mit
	 * fields=names). Liegen die Begriffe schon im Objektcache (prime_items → update_object_term_cache), ohne Abfrage;
	 * wp_get_post_terms fragt dagegen jedes Mal die Datenbank (bis dahin eine Abfrage je Karte für die Marke).
	 *
	 * @return string[]
	 */
	public static function term_names( $product_id, $taxonomy ) {
		$pid = (int) $product_id;
		if ( function_exists( 'wp_cache_get' ) && function_exists( 'get_the_terms' ) && false !== wp_cache_get( $pid, $taxonomy . '_relationships' ) ) {
			$terms = get_the_terms( $pid, $taxonomy );
			if ( is_wp_error( $terms ) ) {
				return array();
			}
			$names = array();
			foreach ( $terms ? $terms : array() as $t ) {
				$names[] = (string) $t->name;
			}
			sort( $names, SORT_STRING | SORT_FLAG_CASE );
			return $names;
		}
		$names = wp_get_post_terms( $pid, $taxonomy, array( 'fields' => 'names' ) );
		return is_wp_error( $names ) || ! $names ? array() : array_map( 'strval', (array) $names );
	}

	/** Teil mit Bildhinweis «winkel» (nur Schrägansicht): in der Vorschau grauer Platzhalter statt Foto. Waffen nie. */
	public static function shows_placeholder( $product_id ) {
		if ( 'waffe' === self::role( $product_id ) ) {
			return false;
		}
		return in_array( 'winkel', preg_split( '/\s+/', (string) self::meta( $product_id, 'warn' ) ), true );
	}

	/** Kurzer Name für den Platzhalter: höchstens 4 Wörter bzw. 28 Zeichen. */
	public static function short_name( $name ) {
		$name  = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( wp_specialchars_decode( (string) $name ) ) ) );
		$words = explode( ' ', $name );
		$short = implode( ' ', array_slice( $words, 0, 4 ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $short ) > 28 ) {
			$short = rtrim( mb_substr( $short, 0, 27 ) ) . '…';
		}
		return $short;
	}

	/** Ab 1.0.20 (Ivo F2): Lagertext im Konfigurator: instock «An Lager», onbackorder «Lieferbar auf Bestellung», outofstock «Nicht lieferbar». */
	public static function stock_label( $status ) {
		if ( 'outofstock' === $status ) {
			return 'Nicht lieferbar';
		}
		return 'onbackorder' === $status ? 'Lieferbar auf Bestellung' : 'An Lager';
	}

	/**
	 * Ab 1.0.26 (Ivo Punkt 3): Beiträge, Felder und Begriffe aller Teile einer Konfigurator-Seite (und ihrer Hauptprodukte
	 * und Bilder) in wenigen Abfragen laden, bevor render() item_payload() für jedes Teil aufruft. Bei kaltem Objektcache
	 * lud sonst jedes Teil Produkt, Felder, Begriffe und Bilder einzeln (Timeouts class-ak-data.php:2706/2707 in 1.0.23).
	 * Ändert keine Daten, nur den Cache der Anfrage.
	 *
	 * @param int[] $ids Produkte bzw. Varianten.
	 * @return int Anzahl geladener Produkte und Bilder (für Tests).
	 */
	public static function prime_items( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
		if ( ! $ids || ! function_exists( '_prime_post_caches' ) ) {
			return 0;
		}
		_prime_post_caches( $ids, true, true );
		update_meta_cache( 'post', $ids ); // Auch für schon geladene Beiträge ohne Felder.
		// Hauptprodukte der Varianten (meta() liest _ak_-Felder dort nach, Name, Bild).
		$parents = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && 'product_variation' === $post->post_type && $post->post_parent ) {
				$parents[] = (int) $post->post_parent;
			}
		}
		$parents = array_values( array_diff( array_unique( $parents ), $ids ) );
		if ( $parents ) {
			_prime_post_caches( $parents, true, true );
			update_meta_cache( 'post', $parents );
		}
		$all = array_merge( $ids, $parents );
		if ( function_exists( 'update_object_term_cache' ) ) {
			update_object_term_cache( $all, array( 'product', 'product_variation' ) );
		}
		// Bilder: eigenes Seitenbild (_ak_image_id) und Beitragsbild, je mit Metadaten (Grössen für wp_get_attachment_image_src).
		$images = array();
		foreach ( $all as $id ) {
			foreach ( array( '_ak_image_id', '_thumbnail_id' ) as $key ) {
				$img = (int) get_post_meta( $id, $key, true );
				if ( $img > 0 ) {
					$images[] = $img;
				}
			}
		}
		$images = array_values( array_unique( $images ) );
		if ( $images ) {
			_prime_post_caches( $images, false, true );
			update_meta_cache( 'post', $images );
		}
		return count( $all ) + count( $images );
	}

	/** Daten eines Produkts für die Vorschau (JavaScript). */
	public static function item_payload( $product_id ) {
		$product  = wc_get_product( $product_id );
		$image_id = self::image_id( $product_id );
		$src      = wp_get_attachment_image_src( $image_id, 'full' );
		$thumb    = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $product_id ), 'woocommerce_thumbnail' );
		$anchor   = self::point( $product_id, 'anchor' );
		$tube_a   = self::point( $product_id, 'tube_anchor' );
		if ( $anchor && 'montage' === self::role( $product_id ) && self::own_axis( $product_id ) > 0 && self::scale( $product_id ) > 0 ) {
			// Achshöhe von Hand: Rohrmitte senkrecht über dem Ankerpunkt in der eingetragenen Höhe.
			$tube_a = array( $tube_a ? $tube_a[0] : $anchor[0], $anchor[1] - self::own_axis( $product_id ) / self::scale( $product_id ) );
		}

		return array_merge(
			self::price_fields( $product ),
			array(
				'id'         => $product_id,
				'name'       => $product->get_name(),
				'sku'        => (string) $product->get_sku(),
				'erwerb'     => class_exists( 'AK_Erwerb' ) ? AK_Erwerb::product_text( $product_id ) : '',
				'price'      => (float) wc_get_price_to_display( $product ),
				// 1.0.20 (Ivo F2): drei Fälle statt zwei (ausverkauft war «An Lager»).
				'stock'      => self::stock_label( $product->get_stock_status() ),
				'lager'      => (string) $product->get_stock_status(),
				'url'        => $product->get_permalink(),
				'img'        => $src ? $src[0] : '',
				'imgW'       => $src ? (int) $src[1] : 0,
				'imgH'       => $src ? (int) $src[2] : 0,
				'imgSet'     => $src ? self::img_srcset( $image_id, $src ) : '', // 1.0.27: kleinere Grössen fürs Handy
				'thumb'      => $thumb ? $thumb[0] : ( $src ? $src[0] : '' ),
				'mmPerPx'    => self::scale( $product_id ),
				'anchor'     => $anchor,
				'tubeAnchor' => $tube_a,
				'flip'       => 'yes' === self::meta( $product_id, 'flip', 'no' ),
				'vflip'      => 'yes' === self::meta( $product_id, 'vflip', 'no' ),
				'direct'     => self::is_direct( $product_id ),
				'tube'       => self::tube( $product_id ),
				'group'      => self::group( $product_id ),
				'ifs'        => self::interfaces( $product_id ),
				'outs'       => self::outputs( $product_id ),
				'hinweis'    => (string) self::meta( $product_id, 'hinweis' ),
				'cutout'     => 'yes' === self::meta( $product_id, 'freigestellt', 'no' ),
				'brand'      => self::brand( $product_id ),
				'ph'         => self::shows_placeholder( $product_id ),
				'short'      => self::short_name( $product->get_name() ),
				'length'     => self::length_mm( $product_id ),
				'axis'       => self::own_axis( $product_id ),
				'axisHeight' => 'montage' === self::role( $product_id ) ? self::axis_height( $product_id ) : 0,
				'mountType'  => 'montage' === self::role( $product_id ) ? self::mount_type( $product_id ) : '',
				'neigung'    => 'griff' === self::group( $product_id ) ? self::angle( $product_id, 'neigung' ) : 0, // 1.0.23
			),
			// 1.0.28 (Runde 01.01., P2): Tiefe unter der Rohrachse (Objektiv/Okular) für die Montage-Empfehlung, nur Optiken.
			'optik' === self::role( $product_id ) ? array( 'depth' => round( self::optic_depth( $product_id ), 1 ) ) : array()
		);
	}

	/**
	 * Ab 1.0.27 (Handy-Ladezeit): Preisfelder für die Karten. Statt des WooCommerce-Preis-HTML (je Artikel bis 400 Byte,
	 * mit Wrapper des Staffelpreis-Plugins) nur der Streichpreis «reg», das JavaScript baut die Anzeige aus price/reg.
	 * priceHtml bleibt nur, wenn die Anzeige nicht aus den Zahlen entsteht (kein Preis, «Preis auf Anfrage», Preisspanne,
	 * Filter, der den Betrag ersetzt): dann wie bisher das HTML von WooCommerce.
	 */
	public static function price_fields( $product ) {
		$html  = (string) $product->get_price_html();
		$price = (float) wc_get_price_to_display( $product );
		$reg   = 0.0;
		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
			$reg = (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) );
		}
		$dec    = wc_get_price_decimals();
		$digits = function ( $n ) use ( $dec ) {
			return preg_replace( '/\D/', '', number_format( (float) $n, $dec, '.', '' ) );
		};
		$text = preg_replace( '/\D/', '', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		$type = $product->get_type();
		$ok   = $price > 0 && in_array( $type, array( 'simple', 'variation' ), true ) && '' !== $text
			&& false !== strpos( $text, $digits( $price ) ) && ( $reg <= $price || false !== strpos( $text, $digits( $reg ) ) );
		if ( ! $ok ) {
			return array( 'priceHtml' => $html );
		}
		return $reg > $price ? array( 'reg' => $reg ) : array();
	}

	/**
	 * Ab 1.0.27 (Handy-Ladezeit): srcset der Vorschau-Bilder aus den Zwischengrössen medium_large (768) und large (1024)
	 * plus Original. Nur Grössen mit gleichem Seitenverhältnis (nie beschnittene wie woocommerce_single/thumbnail) und
	 * kleiner als das Original. Positionen rechnen weiter mit imgW/imgH des Originals, nur das geladene Bild wird kleiner.
	 * Liegen die Grössen im gleichen Ordner wie das Original (WordPress-Standard), nur der Dateiname, sonst die ganze URL.
	 * Leer, wenn es keine passende Zwischengrösse gibt (Bild bleibt wie bisher das Original).
	 *
	 * @param int   $image_id Anhang.
	 * @param array $src      wp_get_attachment_image_src( $image_id, 'full' ).
	 */
	public static function img_srcset( $image_id, $src ) {
		$full_w = (int) $src[1];
		$full_h = (int) $src[2];
		if ( ! $image_id || $full_w < 1 || $full_h < 1 ) {
			return '';
		}
		$dir   = dirname( (string) $src[0] ) . '/';
		$parts = array();
		$seen  = array();
		foreach ( array( 'medium_large', 'large' ) as $size ) {
			$s = image_get_intermediate_size( $image_id, $size );
			if ( ! $s || empty( $s['url'] ) || empty( $s['width'] ) || empty( $s['height'] ) ) {
				continue;
			}
			$w = (int) $s['width'];
			$h = (int) $s['height'];
			if ( $w >= $full_w || isset( $seen[ $w ] ) || ! wp_image_matches_ratio( $w, $h, $full_w, $full_h ) ) {
				continue;
			}
			$seen[ $w ] = true;
			$url        = (string) $s['url'];
			if ( preg_match( '/[\s,]/', $url ) ) {
				return ''; // Dateiname mit Leerzeichen oder Komma: srcset wäre mehrdeutig, Original wie bisher.
			}
			$parts[]    = ( 0 === strpos( $url, $dir ) ? substr( $url, strlen( $dir ) ) : $url ) . ' ' . $w . 'w';
		}
		if ( ! $parts || preg_match( '/[\s,]/', (string) $src[0] ) || 0 !== strpos( (string) $src[0], $dir ) ) {
			return '';
		}
		$parts[] = substr( (string) $src[0], strlen( $dir ) ) . ' ' . $full_w . 'w';
		return implode( ', ', $parts );
	}

	/**
	 * Ab 1.0.27: srcset mit ganzen URLs (für den Preload im Kopf), gleiche Kandidaten wie im JavaScript.
	 */
	public static function img_srcset_full( $img, $set ) {
		if ( '' === (string) $set ) {
			return '';
		}
		$dir = dirname( (string) $img ) . '/';
		$out = array();
		foreach ( explode( ', ', (string) $set ) as $c ) {
			$out[] = ( preg_match( '#^(https?:)?//|^/#', $c ) ? '' : $dir ) . $c;
		}
		return implode( ', ', $out );
	}
}
