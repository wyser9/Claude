<?php
/**
 * Frontend:
 *  - Konfigurator-Seite mit Shortcode [armatum_konfigurator] (ohne Waffe: Waffenauswahl).
 *    URL-Parameter: ?waffe=ID (Waffe vorwählen), ?teil=ID (Zubehör vorwählen),
 *    ?teile=ID,ID,… (ganze Zusammenstellung wiederherstellen, Teilen-Link ab 1.0.9), ?einstieg=… (Einstieg für GA4).
 *  - Knopf auf Produktseiten: Waffe → «Diese Waffe konfigurieren», Zubehör → «Im Konfigurator ansehen».
 *  - Ab 1.0.11: feste Handy-Leiste (bis 860 px) mit Total, Paket-Knopf und Warenkorb-Link; der schwebende
 *    Warenkorb-Knopf des Fly-Cart-Plugins wird auf der Konfigurator-Seite ausgeblendet oder über die Leiste geschoben.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AK_Frontend {

	/**
	 * Vorgabe «CSS-Selektor schwebender Warenkorb» (ab 1.0.11). Plugin «WooCommerce Modal Fly Cart + Ajax Add to Cart PRO»
	 * (aThemeArt, Ordner woocommerce-modal-fly-cart-pro, 2.0.3): Knopf <div id="wcspc-count" class="wcspc-count wcspc-count-bottom-left">,
	 * so im Quelltext von armatum.ch am 27.11.2026. Das Fly-Cart-Fenster selbst (#wcspc-area) bleibt unberührt.
	 */
	const FLYCART_DEFAULT = '#wcspc-count, .wcspc-count';

	/** Breite, bis zu der die Handy-Leiste erscheint (gleich wie das einspaltige Layout). */
	const BAR_MAX = 860;

	/**
	 * Ab 1.0.27 (Handy-Ladezeit): sizes des Waffenbilds in der Vorschau, gleich im Preload (Kopf) und im JavaScript,
	 * damit der Browser beide Male dieselbe Datei aus dem srcset nimmt (sonst doppelter Download). Handy: Vorschau
	 * höchstens ~87 % der Breite, meist weniger (Höhe begrenzt); Desktop: Vorschau-Spalte ~3/5 von höchstens ~1300 px.
	 */
	const STAGE_SIZES = '(max-width: 860px) 75vw, 800px';

	public static function init() {
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'cart_fragment' ) );
		// Ab 1.0.26 (Viktor/Theo 23.12.): Waffen mit Priorität 15, Blocksy setzt den Knopf damit direkt unter den Preis,
		// über den Kurztext (im ersten Bildschirm). Zubehör bleibt auf 34, vor «Vorneigung berechnen» (Snippet 89, Priorität 35).
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_button_weapon' ), 15 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_button_part' ), 34 );
		add_action( 'wc_ajax_ak_erwerb', array( __CLASS__, 'ajax_erwerb' ) );
		add_shortcode( 'armatum_konfigurator', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'early_picker' ), 5 ); // 1.0.23 (Ivo H5, H6)
		add_action( 'wp_head', array( __CLASS__, 'preload_weapon' ), 2 ); // 1.0.27 (Handy-Ladezeit)
		// 1.0.28 (Viktor 30.12., Vorschlag 3): Link «Konfigurieren» in Produktlisten, nach dem Warenkorb-Knopf (10).
		add_action( 'woocommerce_after_shop_loop_item', array( __CLASS__, 'loop_link' ), 15 );
	}

	/* ---------- 1.0.28: Link «Konfigurieren» in Produktlisten (Kategorie, Archiv, Shortcodes) ---------- */

	/** Text des Links in der Produktliste. */
	const LOOP_TEXT = 'Konfigurieren';

	/** GA4-Einstieg des Links (konfigurator.js EINSTIEG, wie «produkt» und «teilen»). */
	const LOOP_EINSTIEG = 'liste';

	/** Speicher der sichtbaren Waffen (Option, nicht autoload), je Variante wie die Waffenauswahl. */
	const LOOP_OPTION = 'ak_loop_waffen_';

	/** Sichtbare Waffen dieser Anfrage (ID => true), einmal gelesen. */
	private static $loop_visible = null;

	/** Adresse der Konfigurator-Seite dieser Anfrage ('' = keine Seite), einmal gelesen. */
	private static $loop_base = null;

	/**
	 * Ab 1.0.28: Waffen, für die der Knopf «Diese Waffe konfigurieren» auf der Produktseite erscheint (gleiche Regel
	 * wie product_button() und die Waffenauswahl build_picker(): eingerichtet, veröffentlicht, lieferbar, kaufbar,
	 * Auswahl nicht bekannt leer). Wenige Abfragen für alle Waffen (weapons(), Begriffe gesammelt, known_empty_map),
	 * gespeichert wie die Waffenauswahl (Schlüssel picker_key, höchstens PICKER_TTL), Variante 'a' (Bearbeiter) oder 'g'.
	 */
	public static function loop_visible() {
		if ( null !== self::$loop_visible ) {
			return self::$loop_visible;
		}
		// Angemeldete Kunden sehen dieselben Waffen wie Gäste (nur veröffentlichte, Preis vorhanden): Variante 'g'.
		$variant = self::picker_variant() ? self::picker_variant() : 'g';
		$key     = self::picker_key( $variant );
		$hit     = get_option( self::LOOP_OPTION . $variant );
		if ( is_array( $hit ) && isset( $hit['k'], $hit['t'], $hit['ids'] ) && $key === $hit['k'] && time() - (int) $hit['t'] <= self::PICKER_TTL ) {
			self::$loop_visible = array_fill_keys( array_map( 'intval', (array) $hit['ids'] ), true );
			return self::$loop_visible;
		}
		$weapons = array_values( array_filter( self::weapons(), array( 'AK_Data', 'orderable' ) ) );
		if ( $weapons && function_exists( 'update_object_term_cache' ) ) {
			update_object_term_cache( $weapons, 'product' );
		}
		$weapons = array_values( array_filter( $weapons, array( 'AK_Data', 'sellable' ) ) );
		$empty   = AK_Data::known_empty_map( $weapons );
		$ids     = array();
		foreach ( $weapons as $w ) {
			if ( empty( $empty[ (int) $w ] ) ) {
				$ids[] = (int) $w;
			}
		}
		update_option( self::LOOP_OPTION . $variant, array( 'k' => $key, 't' => time(), 'ids' => $ids ), false );
		self::$loop_visible = array_fill_keys( $ids, true );
		return self::$loop_visible;
	}

	/**
	 * Ab 1.0.28: HTML des Links (rein, ohne WordPress testbar). '' wenn die Waffe nicht sichtbar ist oder es keine
	 * Konfigurator-Seite gibt. $base = Adresse der Konfigurator-Seite.
	 */
	public static function loop_link_html( $product_id, $visible, $base ) {
		$product_id = (int) $product_id;
		if ( ! $product_id || '' === (string) $base || empty( $visible[ $product_id ] ) ) {
			return '';
		}
		$url = $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . 'waffe=' . $product_id . '&einstieg=' . self::LOOP_EINSTIEG;
		return '<a class="ak-loop-link" href="' . esc_url( $url ) . '">' . esc_html( self::LOOP_TEXT ) . '</a>';
	}

	/** Ab 1.0.28: Hook woocommerce_after_shop_loop_item. Keine Abfrage je Produkt: nur die Liste von loop_visible(). */
	public static function loop_link() {
		global $product;
		if ( ! $product instanceof WC_Product || ! AK_Data::visible_for_current_user() ) {
			return;
		}
		if ( null === self::$loop_base ) {
			self::$loop_base = (string) self::page_url();
		}
		if ( '' === self::$loop_base ) {
			return; // Noch keine Konfigurator-Seite: kein Link und keine Prüfung.
		}
		$html = self::loop_link_html( $product->get_id(), self::loop_visible(), self::$loop_base );
		if ( '' === $html ) {
			return;
		}
		static $css = false;
		if ( ! $css ) {
			$css = true; // Dezenter Textlink, konfigurator.css ist auf Listen nicht geladen.
			echo '<style>.ak-loop-link{display:block;margin-top:.5em;font-size:.875em;text-decoration:underline;text-underline-offset:2px}</style>';
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- loop_link_html() escaped
	}

	/**
	 * Ab 1.0.27 (Handy-Ladezeit, Punkt 2): Auf ?waffe= das Waffenbild der Vorschau schon im Kopf laden lassen
	 * (fetchpriority high), statt erst wenn das JavaScript die Vorschau zeichnet. Gleiche Kandidaten (srcset) und gleiche
	 * sizes wie im JavaScript (STAGE_SIZES). Nur wenn early_weapon() die Waffe zeigt (nicht beim Hinweis «wird berechnet»).
	 */
	public static function preload_weapon() {
		if ( ! self::$early_weapon || 'ok' !== self::$early_weapon_st ) {
			return;
		}
		echo self::preload_tag( self::$early_weapon ); // phpcs:ignore WordPress.Security.EscapeOutput -- in preload_tag maskiert
	}

	/** Ab 1.0.27: <link rel="preload"> für das Vorschau-Bild der Waffe ('' ohne Bild). */
	public static function preload_tag( $weapon_id ) {
		$image_id = AK_Data::image_id( $weapon_id );
		$src      = $image_id ? wp_get_attachment_image_src( $image_id, 'full' ) : false;
		if ( ! $src || empty( $src[0] ) ) {
			return '';
		}
		$set = AK_Data::img_srcset_full( $src[0], AK_Data::img_srcset( $image_id, $src ) );
		return '<link rel="preload" as="image" href="' . esc_url( $src[0] ) . '"' .
			( '' !== $set ? ' imagesrcset="' . esc_attr( $set ) . '" imagesizes="' . esc_attr( self::STAGE_SIZES ) . '"' : '' ) .
			' fetchpriority="high">' . "\n";
	}

	/** Ab 1.0.23: Entscheid über die Waffenauswahl vor der ersten Ausgabe: null (nicht entschieden), 'built' (gültig oder gerechnet), 'lock' (diese Anfrage hält die Sperre und rechnet im Shortcode), 'stale', 'wait'. */
	private static $early = null;

	/** Ab 1.0.23: in early_picker() fertig gerechnete Waffenauswahl (mit Links), sonst null. */
	private static $early_html = null;

	/** Ab 1.0.26: Waffe (?waffe=), deren Auswahl early_weapon() vor der Ausgabe geholt hat, und Ergebnis ('ok', 'wait'). */
	private static $early_weapon    = 0;
	private static $early_weapon_st = null;

	/**
	 * Ab 1.0.23 (Ivo H5, H6): Waffenauswahl schon vor der ersten Ausgabe (template_redirect) prüfen, damit Statuscode und
	 * Cache-Header auch ohne Ausgabepuffer (klassisches Theme, output_buffering=0) gesendet werden können.
	 *  - Speicher gültig: nichts zu tun (Seite darf gecacht werden).
	 *  - Speicher veraltet oder leer und Sperre frei: Sperre holen, gerechnet und gespeichert wird wie bisher im Shortcode.
	 *  - Sperre belegt (eine andere Anfrage rechnet): no-cache-Header und DONOTCACHEPAGE; gibt es noch gar keinen Stand,
	 *    zusätzlich HTTP 503 mit Retry-After: 5 und noindex (Hinweisseite nicht im Suchindex).
	 * Nur auf der Konfigurator-Seite (ak_page_id oder Seite mit dem Shortcode), ohne Waffe und ohne Teil.
	 */
	public static function early_picker() {
		self::$early           = null;
		self::$early_html      = null;
		self::$early_weapon    = 0;
		self::$early_weapon_st = null;
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! ( (int) get_option( 'ak_page_id' ) === (int) $post->ID || has_shortcode( (string) $post->post_content, 'armatum_konfigurator' ) ) ) {
			return;
		}
		if ( ! AK_Data::visible_for_current_user() ) {
			return;
		}
		if ( isset( $_GET['waffe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::early_weapon( absint( $_GET['waffe'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- 1.0.26
			return;
		}
		if ( isset( $_GET['teil'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$variant = self::picker_variant();
		if ( null === $variant ) {
			return;
		}
		$hit = self::picker_hit( $variant );
		$raw = null !== $hit ? self::unpack_html( (string) $hit['h'] ) : null;
		if ( null !== $raw && self::picker_fresh( $variant, $hit ) ) {
			// Gültig: für den Shortcode merken (nicht zweimal entpacken), Seite darf gecacht werden.
			self::$early_html = self::picker_links( $raw );
			self::$early      = 'built';
			return;
		}
		$lock = self::picker_lock( $variant );
		if ( AK_Data::try_lock( $lock, self::PICKER_LOCK_TTL ) ) {
			// Diese Anfrage rechnet: Sperre halten, gerechnet wird wie bisher im Shortcode (gleiches HTML wie 1.0.22).
			// Freigabe dort, sonst spätestens am Ende der Anfrage (auch nach einem Fehler).
			self::$early = 'lock';
			add_action(
				'shutdown',
				function () use ( $lock ) {
					if ( 'lock' === self::$early ) {
						AK_Data::release_lock( $lock );
					}
				}
			);
			return;
		}
		self::$early = null !== $raw ? 'stale' : 'wait';
		self::no_page_cache();
		if ( 'wait' === self::$early ) {
			self::wait_headers();
		}
	}

	/**
	 * Ab 1.0.26 (Ivo 23.12., Punkte 1 und 4): Auswahl der Waffe (?waffe=) schon vor der ersten Ausgabe holen, mit Sperre
	 * und Zeitbremse, damit Statuscode und Cache-Header noch gesendet werden können (wie early_picker für die Waffenauswahl).
	 *  - Stand da oder selbst gerechnet: Shortcode nutzt ihn (gleiche Seite wie bisher).
	 *  - Alter Stand, weil eine andere Anfrage neu rechnet: Seite wie bisher, aber nicht in den Seiten-Cache.
	 *  - Kein Stand (andere Anfrage rechnet, nach kurzem Warten nichts da) oder Zeitbremse: Hinweisseite mit HTTP 503,
	 *    Retry-After und noindex (wait_headers wie 1.0.23 H5), nicht in den Seiten-Cache.
	 */
	private static function early_weapon( $weapon_id ) {
		if ( ! self::weapon_ok( $weapon_id ) ) {
			return; // Shortcode zeigt wie bisher die Waffenauswahl.
		}
		self::$early_weapon = (int) $weapon_id;
		$guard              = AK_Data::guard( true, AK_Data::page_deadline() );
		try {
			AK_Data::options_for_weapon( $weapon_id );
			self::$early_weapon_st = 'ok';
			if ( AK_Data::served_stale( $weapon_id ) ) {
				self::no_page_cache();
			}
		} catch ( AK_Busy $e ) {
			self::$early_weapon_st = 'wait';
			self::no_page_cache();
			self::wait_headers();
		} finally {
			AK_Data::guard_end( $guard );
		}
	}

	/** Ab 1.0.26: Wird die Waffe im Konfigurator gezeigt (sonst Waffenauswahl)? Gleiche Regel wie bis 1.0.25 im Shortcode. */
	public static function weapon_ok( $weapon_id ) {
		$weapon_id = (int) $weapon_id;
		// Nur veröffentlichte Waffen (alte Teilen-Links auf Artikel im Papierkorb, 07.12.).
		$wst = $weapon_id ? get_post_status( $weapon_id ) : '';
		// 1.0.18 (Ivo F2): Papierkorb für alle zu, Entwurf/privat für Admins weiter prüfbar.
		return $weapon_id && 'trash' !== $wst && ( 'publish' === $wst || current_user_can( 'edit_post', $weapon_id ) ) && 'waffe' === AK_Data::role( $weapon_id ) && AK_Data::is_ready( $weapon_id );
	}

	/**
	 * Ab 1.0.26: Konfigurator einer Waffe mit Sperre und Zeitbremse. Kann die Seite gerade nicht fertig gerechnet werden
	 * (AK_Busy), kommt der Hinweis weapon_wait() statt eines Abbruchs nach 30 s.
	 */
	public static function render_guarded( $weapon_id, $part_id = 0, $restore = array() ) {
		if ( (int) $weapon_id === self::$early_weapon && 'wait' === self::$early_weapon_st ) {
			return self::weapon_wait( $weapon_id );
		}
		$guard = AK_Data::guard( true, AK_Data::page_deadline() );
		try {
			$html = self::render( $weapon_id, $part_id, $restore );
		} catch ( AK_Busy $e ) {
			self::no_page_cache();
			return self::weapon_wait( $weapon_id );
		} finally {
			AK_Data::guard_end( $guard );
		}
		if ( AK_Data::served_stale( $weapon_id ) ) {
			self::no_page_cache();
		}
		return $html;
	}

	/** Ab 1.0.26: Hinweis, solange die Auswahl dieser Waffe vorbereitet wird (503 wie picker_wait, falls Header noch offen). */
	public static function weapon_wait( $weapon_id ) {
		self::wait_headers();
		$url = esc_url( add_query_arg( array() ) );
		return '<section class="ak-konfigurator ak-empty ak-picker-wait"><h2>' . esc_html( get_the_title( $weapon_id ) ) . '</h2>'
			. '<p>Der Konfigurator für diese Waffe wird gerade vorbereitet. Die Seite lädt in wenigen Sekunden neu. <a href="' . $url . '">Jetzt neu laden</a></p>'
			. '<script>setTimeout(function(){location.reload();},5000);</script></section>';
	}

	/** Ab 1.0.23 (Ivo H5): Hinweisseite ohne Stand: 503 mit Retry-After und noindex (Header und Meta-Tag). */
	private static function wait_headers() {
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( 503 );
			}
			header( 'Retry-After: 5' );
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
		if ( function_exists( 'add_filter' ) && ! did_action( 'wp_head' ) ) {
			add_filter(
				'wp_robots',
				function ( $robots ) {
					$robots['noindex']  = true;
					$robots['nofollow'] = true;
					unset( $robots['max-image-preview'] );
					return $robots;
				},
				99
			);
		}
	}

	/** Body-Klasse ak-konfigurator-seite auf der Konfigurator-Seite bzw. jeder Seite mit dem Shortcode (JS setzt sie zusätzlich). */
	public static function body_class( $classes ) {
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && ( (int) get_option( 'ak_page_id' ) === (int) $post->ID || has_shortcode( (string) $post->post_content, 'armatum_konfigurator' ) ) ) {
				$classes[] = 'ak-konfigurator-seite';
			}
		}
		return $classes;
	}

	/** Anzahl im Warenkorb (0, wenn kein Warenkorb geladen ist). */
	public static function cart_count() {
		return function_exists( 'WC' ) && WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;
	}

	/** WooCommerce-Fragment: Zähler im Warenkorb-Link der Handy-Leiste. */
	public static function cart_fragment( $fragments ) {
		$fragments['span.ak-bar-count'] = '<span class="ak-bar-count">' . (int) self::cart_count() . '</span>';
		return $fragments;
	}

	/** Selektor des schwebenden Warenkorb-Knopfs (Einstellung, sonst Vorgabe). Leer = nichts anpassen. */
	public static function flycart_selector() {
		$sel = get_option( 'ak_flycart_sel', null );
		return null === $sel || false === $sel ? self::FLYCART_DEFAULT : self::clean_selector( $sel );
	}

	/** Nur Zeichen, die in einem Selektor vorkommen; nichts, was die Regel oder das style-Element verlassen könnte. */
	public static function clean_selector( $sel ) {
		$sel = preg_replace( '#[{}<;@/\\\\\r\n]#', '', (string) $sel );
		return trim( preg_replace( '/\s+/', ' ', $sel ), " \t," );
	}

	/** CSS für die Handy-Leiste: schwebenden Warenkorb ausblenden (Vorgabe) oder über die Leiste schieben. */
	public static function bar_css() {
		$sel  = self::flycart_selector();
		$mode = get_option( 'ak_flycart_mode', 'hide' );
		$body = 'body.ak-konfigurator-seite.ak-has-bar';
		$css  = '@media (max-width: ' . self::BAR_MAX . 'px) {';
		if ( '' !== $sel ) {
			// :is() übernimmt die Spezifität des Selektors (#wcspc-count) und schlägt damit die !important-Regeln des Plugins.
			$css .= 'lift' === $mode
				? $body . ' :is(' . $sel . ') { bottom: calc(var(--ak-bar-h, 96px) + 12px) !important; top: auto !important; transition: none !important; }'
				: $body . ' :is(' . $sel . ') { display: none !important; }';
		}
		// Blocksy «Nach oben»-Knopf ebenfalls über die Leiste.
		$css .= $body . ' .ct-back-to-top { bottom: calc(var(--ak-bar-h, 96px) + 12px) !important; }';
		return $css . '}';
	}

	public static function page_url( $args = array() ) {
		$page_id = (int) get_option( 'ak_page_id' );
		if ( ! $page_id || ! get_post( $page_id ) ) {
			return '';
		}
		return add_query_arg( $args, get_permalink( $page_id ) );
	}

	private static function assets() {
		wp_enqueue_style( 'ak-front', AK_URL . 'assets/konfigurator.css', array(), AK_VERSION );
		wp_enqueue_script( 'ak-front', AK_URL . 'assets/konfigurator.js', array( 'jquery' ), AK_VERSION, true );
	}

	/** Waffen, die im Konfigurator angeboten werden. Admins sehen auch Entwürfe (zum Testen). */
	public static function weapons() {
		$status = current_user_can( 'edit_products' ) ? array( 'publish', 'draft', 'private', 'pending' ) : array( 'publish' );
		$ids    = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => $status,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_ak_role',
				'meta_value'     => 'waffe',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		// 1.0.20: Beiträge und Felder aller Waffen mit zwei Abfragen laden statt zwei je Waffe (is_ready, Bild).
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, true );
		}
		return array_values( array_filter( $ids, array( 'AK_Data', 'is_ready' ) ) );
	}

	/** Ab 1.0.20: Version des Filter-Speichers der Waffenauswahl (ak_weapons_cache). */
	public static function weapons_cache_version() {
		return (int) get_option( 'ak_weapons_cache_ver', 1 );
	}

	/**
	 * Ab 1.0.20: ganzen Filter-Speicher der Waffenauswahl ungültig machen. Nur für Änderungen, die viele Waffen betreffen
	 * und nicht im Fingerabdruck einer Waffe stecken (AK_Data::weapons_cache_hooks): Begriff umbenannt, verschoben,
	 * gelöscht oder umsortiert, Attribut-Einstellung (Sortierung). Über eine Versionsnummer statt Löschen:
	 * eine Anfrage, die vorher gelesen hat, schreibt sonst alte Werte zurück. Danach füllt WP-Cron den Speicher neu.
	 */
	public static function bump_weapons_cache() {
		update_option( 'ak_weapons_cache_ver', self::weapons_cache_version() + 1, false );
		AK_Data::schedule_warm();
	}

	/**
	 * Ab 1.0.20: Fingerabdruck dessen, was weapon_facets() von einer Waffe liest: zugeordnete Kategorien, Marken und
	 * Attributwerte (Begriffs-IDs) und die Attributliste des Produkts (_product_attributes, enthält auch Text-Attribute).
	 * Ändert sich etwas an der Waffe, passt der Fingerabdruck nicht mehr und nur diese Waffe wird neu gerechnet.
	 * Braucht keine eigene Abfrage, wenn Begriffe und Felder vorab geladen sind (render_picker, weapons).
	 */
	public static function facet_print( $weapon_id ) {
		$tt = array();
		foreach ( get_object_taxonomies( 'product' ) as $tax ) {
			if ( ! AK_Data::facet_taxonomy( $tax ) ) {
				continue;
			}
			$terms = get_the_terms( $weapon_id, $tax );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $t ) {
					$tt[] = (int) $t->term_taxonomy_id;
				}
			}
		}
		sort( $tt );
		return md5( wp_json_encode( array( $tt, get_post_meta( $weapon_id, '_product_attributes', true ), taxonomy_exists( 'product_brand' ) ) ) );
	}

	/**
	 * Ab 1.0.20: Filterwerte (weapon_facets) aller Waffen aus dem Speicher ak_weapons_cache. Fehlende oder veraltete
	 * (Fingerabdruck anders) werden gerechnet und ergänzt. Grund: weapon_facets() braucht je Waffe vier
	 * Datenbankabfragen (Attribute, Marke), bei 730 Waffen der grösste Teil der Ladezeit der Waffenauswahl.
	 *
	 * @param int[] $weapons Waffen.
	 * @return array<int,array> id => Filterwerte.
	 */
	public static function facets_for( $weapons ) {
		$ver  = self::weapons_cache_version();
		$code = AK_Data::code_version(); // 1.0.26.1: Patch-Version lässt den Speicher gültig.
		$hit  = get_option( 'ak_weapons_cache' );
		$have = ( is_array( $hit ) && isset( $hit['v'], $hit['c'], $hit['f'] ) && $ver === (int) $hit['v'] && $code === $hit['c'] && is_array( $hit['f'] ) ) ? $hit['f'] : array();
		unset( $hit );
		if ( $weapons && function_exists( 'update_object_term_cache' ) ) {
			update_object_term_cache( $weapons, 'product' ); // Für den Fingerabdruck: alle Begriffe mit einer Abfrage.
		}
		$out = array();
		$new = false;
		foreach ( $weapons as $w ) {
			$w     = (int) $w;
			$print = self::facet_print( $w );
			if ( ! isset( $have[ $w ]['p'], $have[ $w ]['f'] ) || $print !== $have[ $w ]['p'] || ! is_array( $have[ $w ]['f'] ) ) {
				$have[ $w ] = array(
					'p' => $print,
					'f' => self::weapon_facets( $w ),
				);
				$new        = true;
			}
			$out[ $w ] = $have[ $w ]['f'];
		}
		if ( $new ) {
			update_option( 'ak_weapons_cache', array( 'v' => $ver, 'c' => $code, 'f' => $have ), false );
		}
		return $out;
	}

	/**
	 * Ab 1.0.13: Ist für die Waffe sicher nichts wählbar? Nur zwischengespeicherte Ergebnisse (wie der Knopf auf der
	 * Produktseite), damit Produktseite und Waffenauswahl schnell bleiben und sich nicht widersprechen.
	 */
	public static function known_empty( $weapon_id ) {
		// 1.0.20 (Ivo F1): gleicher Merker wie die Waffenauswahl (letzter bekannter Wert, auch nach neuer Version).
		$map = AK_Data::known_empty_map( array( (int) $weapon_id ) );
		return ! empty( $map[ (int) $weapon_id ] );
	}

	/** Ab 1.0.13: Kontakt aus den Shop-Einstellungen (Adresse des Ladens, Absender-Mail), nichts erfunden. */
	public static function contact_html() {
		$street = trim( (string) get_option( 'woocommerce_store_address', '' ) . ' ' . (string) get_option( 'woocommerce_store_address_2', '' ) );
		$place  = trim( (string) get_option( 'woocommerce_store_postcode', '' ) . ' ' . (string) get_option( 'woocommerce_store_city', '' ) );
		$mail   = (string) get_option( 'woocommerce_email_from_address', '' );
		if ( ! is_email( $mail ) ) {
			$mail = (string) get_option( 'admin_email', '' );
		}
		$bits = array();
		if ( '' !== $place ) {
			$bits[] = 'im Laden ' . esc_html( trim( $street . ', ' . $place, ', ' ) );
		}
		if ( is_email( $mail ) ) {
			$bits[] = 'per E-Mail an <a href="mailto:' . esc_attr( antispambot( $mail ) ) . '">' . esc_html( antispambot( $mail ) ) . '</a>';
		}
		return $bits ? 'Wir beraten dich gerne ' . implode( ' oder ', $bits ) . '.' : '';
	}

	/** Kommt das Produkt in den Optionen dieser Waffe vor? */
	public static function part_fits_weapon( $weapon_id, $part_id ) {
		return (bool) self::resolve_part( $weapon_id, $part_id );
	}

	/** ID im Konfigurator für ein Produkt: es selbst oder (bei variablen Produkten) die erste passende Variante, sonst 0. */
	public static function resolve_part( $weapon_id, $part_id ) {
		foreach ( array_merge( array( (int) $part_id ), AK_Data::variations( $part_id ) ) as $id ) {
			if ( self::in_options( $weapon_id, $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Runde 3 (01.01.2027): IDs aus ?teile= wie ?teil= auflösen. Ein variables Produkt (Eltern-ID, z.B. aus einem von Hand
	 * gebauten Link oder der Produkt-URL) wird zur ersten passenden Variante; bis 1.0.28 blieb es ungewählt und die Vorschau
	 * zeigte es nicht. Unpassende IDs bleiben, wie sie sind (der Browser übergeht sie wie bisher), doppelte fallen weg.
	 *
	 * @return int[]
	 */
	public static function resolve_restore( $weapon_id, $restore ) {
		$out = array();
		foreach ( (array) $restore as $id ) {
			$id    = (int) $id;
			$r     = $id ? self::resolve_part( $weapon_id, $id ) : 0;
			$out[] = $r ? $r : $id;
		}
		return array_values( array_unique( $out ) );
	}

	private static function in_options( $weapon_id, $part_id ) {
		$o = AK_Data::options_for_weapon( $weapon_id );
		if ( array_key_exists( $part_id, $o['optics'] ) || in_array( $part_id, $o['mounts'], true ) || in_array( $part_id, $o['mag_mounts'], true ) ) {
			return true;
		}
		if ( in_array( $part_id, isset( $o['bases'] ) ? (array) $o['bases'] : array(), true ) ) {
			return true; // 1.0.23: Basis unter der Optik
		}
		$has_mag = function ( $set ) use ( $part_id ) {
			return isset( $set['magnifiers'][ $part_id ] ) && array_filter( $set['optic_mags'], function ( $l ) use ( $part_id ) { return in_array( $part_id, $l, true ); } );
		};
		if ( $has_mag( $o ) ) {
			return true;
		}
		foreach ( isset( $o['via'] ) ? (array) $o['via'] : array() as $set ) {
			if ( $has_mag( $set ) ) {
				return true;
			}
		}
		foreach ( $o['parts'] as $ids ) {
			if ( in_array( $part_id, $ids, true ) ) {
				return true;
			}
		}
		foreach ( $o['adapters'] as $ids ) {
			if ( in_array( $part_id, $ids, true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Ab 1.0.26: Knopf nur für Waffen (Priorität 15). */
	public static function product_button_weapon() {
		self::product_button( 'waffe' );
	}

	/** Ab 1.0.26: Knopf nur für Zubehör, Optik, Montage (Priorität 34). */
	public static function product_button_part() {
		self::product_button( 'teil' );
	}

	/** @param string $only '' = jede Rolle, 'waffe' = nur Waffen, 'teil' = alles ausser Waffen. */
	public static function product_button( $only = '' ) {
		global $product;
		if ( ! $product instanceof WC_Product || ! AK_Data::visible_for_current_user() ) {
			return;
		}
		if ( ! self::page_url() ) {
			return; // Noch keine Konfigurator-Seite: kein Knopf und keine Prüfung.
		}
		$id   = $product->get_id();
		$role = AK_Data::role( $id );
		if ( ! $role || ( 'waffe' === $only && 'waffe' !== $role ) || ( 'teil' === $only && 'waffe' === $role ) ) {
			return;
		}
		if ( ! AK_Data::is_ready( $id ) ) {
			return;
		}
		if ( ! AK_Data::orderable( $id ) ) {
			return; // 1.0.20 (Ivo F2): nicht lieferbar (outofstock): kein Knopf in den Konfigurator.
		}
		if ( ! AK_Data::sellable( $id ) ) {
			return; // 1.0.23: ohne Preis kein Kaufknopf, dann auch kein Konfigurator-Knopf (Pascal 15.12., EC9409BFC-U).
		}
		if ( 'waffe' === $role ) {
			// Ab 1.0.9: kein Knopf, wenn die (zwischengespeicherte) Auswahl der Waffe leer ist.
			if ( self::known_empty( $id ) ) {
				return;
			}
			$url   = self::page_url( array( 'waffe' => $id, 'einstieg' => 'produkt' ) );
			$label = 'Diese Waffe konfigurieren';
		} else {
			// Zubehör: nur zwischengespeicherte Ergebnisse verwenden, damit die Produktseite schnell bleibt.
			// Die Waffenauswahl im Konfigurator zeigt danach nur passende Waffen.
			$args   = array( 'teil' => $id, 'einstieg' => 'produkt' );
			$fits   = array();
			$all    = true;
			$n      = 0;
			AK_Data::bulk( true );
			try {
				foreach ( self::weapons() as $w ) {
					// 1.0.26.1: Speicherbremse: Rest gilt als ungeprüft (Knopf ohne Vorauswahl der Waffe, wie ohne Cache).
					if ( AK_Data::memory_high() ) {
						$all = false;
						break;
					}
					if ( ! AK_Data::options_cached( $w ) ) {
						$all = false;
						continue;
					}
					if ( self::part_fits_weapon( $w, $id ) ) {
						$fits[] = $w;
					}
					AK_Data::release( $w ); // 1.0.19
					AK_Data::memory_tick( $n ); // 1.0.26.1: Objektcache-Kopien in Etappen freigeben.
				}
			} finally {
				AK_Data::bulk( false );
			}
			if ( $all && ! $fits ) {
				return;
			}
			if ( $all && 1 === count( $fits ) ) {
				$args['waffe'] = reset( $fits );
			}
			$url   = self::page_url( $args );
			$label = 'Im Konfigurator ansehen';
		}
		if ( ! $url ) {
			return;
		}
		self::assets();
		echo '<p class="ak-product-cta"><a class="button ak-cta" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * Waffen, auf die das Teil passt. Rechnet höchstens $budget Sekunden neu;
	 * Waffen, die danach noch nicht geprüft sind, werden mit angezeigt (Prüfung beim Öffnen der Waffe).
	 */
	public static function weapons_for_part( $weapons, $part_id, $budget = 3 ) {
		$start = microtime( true );
		$out   = array();
		$n     = 0;
		$stop  = false;
		AK_Data::bulk( true ); // 1.0.26.1: Sicherungen aus der Datenbank nicht in den APCu zurückschreiben.
		try {
			foreach ( $weapons as $w ) {
				// 1.0.26.1: Speicherbremse: übrige Waffen ungeprüft anzeigen (wie nach dem Zeitbudget).
				$stop = $stop || AK_Data::memory_high();
				if ( $stop || ( ! AK_Data::options_cached( $w ) && ( microtime( true ) - $start ) > $budget ) ) {
					$out[] = $w;
					continue;
				}
				if ( self::part_fits_weapon( $w, $part_id ) ) {
					$out[] = $w;
				}
				AK_Data::release( $w ); // 1.0.19
				AK_Data::memory_tick( $n ); // 1.0.26.1
			}
		} finally {
			AK_Data::bulk( false );
		}
		return $out;
	}

	public static function shortcode( $atts ) {
		if ( ! AK_Data::visible_for_current_user() ) {
			return '';
		}
		$atts      = shortcode_atts( array( 'waffe' => 0 ), $atts );
		$weapon_id = (int) $atts['waffe'];
		if ( ! $weapon_id && isset( $_GET['waffe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$weapon_id = absint( $_GET['waffe'] ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		$part_id = isset( $_GET['teil'] ) ? absint( $_GET['teil'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$restore = isset( $_GET['teile'] ) ? self::parse_ids( sanitize_text_field( wp_unslash( $_GET['teile'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification

		if ( self::weapon_ok( $weapon_id ) ) {
			return self::render_guarded( $weapon_id, $part_id, $restore ); // 1.0.26: Sperre, Zeitbremse, Hinweis statt Abbruch
		}
		return self::render_picker( $part_id );
	}

	/** «12,34,56» → array( 12, 34, 56 ), höchstens 30 IDs. */
	public static function parse_ids( $raw ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $raw ) ) ) ) );
		return array_slice( $ids, 0, 30 );
	}

	/**
	 * Erwerbs-Zusammenfassung zur aktuellen Auswahl (wc-ajax=ak_erwerb, ab 1.0.9).
	 * Ohne Personenbezug, ändert nichts. Ungültige IDs fliessen nur als Teile ohne Bedingung ein.
	 */
	public static function ajax_erwerb() {
		if ( ! AK_Data::visible_for_current_user() ) {
			wp_send_json_error( array( 'message' => 'Der Konfigurator ist noch nicht freigeschaltet.' ), 403 );
		}
		$weapon_id = isset( $_POST['weapon'] ) ? absint( $_POST['weapon'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'waffe' !== AK_Data::role( $weapon_id ) ) {
			wp_send_json_error( array( 'message' => 'Unbekannte Waffe.' ), 400 );
		}
		$ids = isset( $_POST['ids'] ) ? self::parse_ids( sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		$ids = array_values( array_filter( $ids, array( 'AK_Data', 'role' ) ) );
		// 1.0.28: «Ich habe die Waffe schon»: ohne Bedingung der Waffe, Kombinationsregeln mit der Kundenwaffe bleiben.
		$r   = AK_Erwerb::for_selection( $weapon_id, $ids, AK_Eigene_Waffe::aktiv( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		wp_send_json_success(
			array(
				'html'   => AK_Erwerb::kauf_html( $r ) . AK_Erwerb::html( $r ), // 1.0.25: Kauf-Hinweis zuoberst
				'satz'   => $r['satz'],
				'kurz'   => $r['kurz'],
				'sperre' => (bool) $r['sperre'],
				'teile_pflicht' => ! empty( $r['teile_pflicht'] ), // 1.0.28 (Julia 30.12.): Zurücklegen-Einleitung
				'ausnahme'      => ! empty( $r['waffe_ausnahme'] ), // 1.0.28 (Runde 01.01., P4): Anfrage-Knopf neben dem Warenkorb
				'technik'       => AK_Technik::html( AK_Technik::for_selection( $weapon_id, $ids ) ), // 1.0.28: Rückstossverstärker
			)
		);
	}

	private static function testmode_badge() {
		return 'no' !== get_option( 'ak_testmode', 'yes' ) ? '<p class="ak-testmode">Testmodus: nur für Admins sichtbar.</p>' : '';
	}

	/** Ab 1.0.26.1: Karten der Waffenauswahl in Etappen à so vielen Waffen, danach Speicher freigeben. */
	const PICKER_STAGE = 100;

	/** Ab 1.0.20: Begriffe (Produkttyp, Kategorie) und Bilder von Waffen gesammelt laden; ab 1.0.26.1 auch je Etappe. */
	private static function prime_cards( $weapons ) {
		if ( $weapons && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $weapons, false, true ); // Nach dem Freigeben (Etappe): Waffen selbst wieder gesammelt.
		}
		if ( $weapons && function_exists( 'update_object_term_cache' ) ) {
			update_object_term_cache( $weapons, 'product' );
		}
		if ( $weapons && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( array_unique( array_filter( array_map( array( 'AK_Data', 'image_id' ), $weapons ) ) ) ), false, true );
		}
	}

	/** Ab 1.0.21: wie lange die fertige Waffenauswahl (ak_picker_html_*) höchstens gilt, auch ohne erkannte Änderung. */
	const PICKER_TTL = HOUR_IN_SECONDS;

	/** Schritt 0: Waffe wählen (optional nur Waffen, auf die das Teil passt). */
	public static function render_picker( $part_id ) {
		self::assets();
		// 1.0.21: Waffenauswahl ohne Teil fertig gerechnet aus dem Speicher (Gäste und Admins je eigener Stand).
		if ( ! $part_id ) {
			$variant = self::picker_variant();
			if ( null !== $variant ) {
				return self::stored_picker( $variant );
			}
		}
		return self::build_picker( $part_id );
	}

	/** Ab 1.0.22: nach so vielen Sekunden gilt die Sperre beim Neubau der Waffenauswahl als verwaist (live 4,5 s, max_execution_time 30 s). */
	const PICKER_LOCK_TTL = 60;

	/**
	 * Ab 1.0.22 (Ausfall 14.12.): Waffenauswahl aus dem Speicher, sonst neu rechnen, aber nie mehrere Anfragen
	 * gleichzeitig (bis 1.0.21 rechnete jede Anfrage selbst, Ivo H3). Wer die Sperre bekommt, rechnet und speichert.
	 * Alle anderen bekommen bis dahin den letzten gespeicherten Stand («stale»), oder, wenn es noch keinen gibt, einen
	 * kurzen Hinweis, der die Seite nach wenigen Sekunden neu lädt. Beides nicht in WP Super Cache.
	 */
	public static function stored_picker( $variant ) {
		// 1.0.23: schon vor der Ausgabe entschieden (early_picker): gleiches Ergebnis wie die gesendeten Header.
		if ( 'built' === self::$early && null !== self::$early_html ) {
			return self::$early_html;
		}
		if ( 'lock' === self::$early ) {
			$lock = self::picker_lock( $variant );
			try {
				self::$early_html = self::store_picker( $variant );
				self::$early      = 'built';
				return self::$early_html;
			} catch ( AK_Busy $e ) {
				return self::picker_fallback( $variant ); // 1.0.26.1: Speicherbremse beim Neubau.
			} finally {
				self::$early = 'built';
				AK_Data::release_lock( $lock );
			}
		}
		$hit = self::picker_hit( $variant );
		if ( null !== $hit && self::picker_fresh( $variant, $hit ) ) {
			$raw = self::unpack_html( (string) $hit['h'] );
			if ( null !== $raw ) {
				return self::picker_links( $raw );
			}
		}
		$lock = self::picker_lock( $variant );
		if ( ! in_array( self::$early, array( 'stale', 'wait' ), true ) && AK_Data::try_lock( $lock, self::PICKER_LOCK_TTL ) ) {
			try {
				return self::store_picker( $variant );
			} catch ( AK_Busy $e ) {
				return self::picker_fallback( $variant ); // 1.0.26.1
			} finally {
				AK_Data::release_lock( $lock );
			}
		}
		self::no_page_cache();
		$raw = null !== $hit ? self::unpack_html( (string) $hit['h'] ) : null;
		if ( null !== $raw ) {
			return self::picker_links( $raw );
		}
		return self::picker_wait();
	}

	/** Ab 1.0.26.1: Neubau abgebrochen (Speicherbremse): letzter gespeicherter Stand, sonst Hinweis; nicht in den Seiten-Cache. */
	private static function picker_fallback( $variant ) {
		AK_Data::log( 'Waffenauswahl ' . $variant . ': Neubau abgebrochen (Speicher), Peak ' . AK_Data::peak_mb() . ' MB' );
		self::no_page_cache();
		$hit = self::picker_hit( $variant );
		$raw = null !== $hit ? self::unpack_html( (string) $hit['h'] ) : null;
		return null !== $raw ? self::picker_links( $raw ) : self::picker_wait();
	}

	/** Ab 1.0.22: Name der Sperre je Variante. */
	public static function picker_lock( $variant ) {
		return 'ak_lock_picker_' . preg_replace( '/[^a-z]/', '', (string) $variant );
	}

	/** Ab 1.0.22: gespeicherter Eintrag (auch veraltet) oder null. */
	private static function picker_hit( $variant ) {
		$hit = get_option( 'ak_picker_html_' . $variant );
		return is_array( $hit ) && isset( $hit['k'], $hit['t'], $hit['h'] ) ? $hit : null;
	}

	/** Ab 1.0.22: Eintrag gilt (Schlüssel gleich, nicht älter als PICKER_TTL). */
	private static function picker_fresh( $variant, $hit ) {
		return self::picker_key( $variant ) === $hit['k'] && time() - (int) $hit['t'] <= self::PICKER_TTL;
	}

	/** Ab 1.0.22: Seite nicht in WP Super Cache (und anderen Seiten-Caches) ablegen. */
	private static function no_page_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) {
			nocache_headers();
		}
	}

	/** Ab 1.0.22: Hinweis, solange eine andere Anfrage die Waffenauswahl zum ersten Mal rechnet. */
	private static function picker_wait() {
		self::wait_headers(); // 1.0.23 (Ivo H5): falls nicht schon in early_picker() gesendet (Shortcode auf anderer Seite).
		$url = esc_url( add_query_arg( array() ) );
		return '<section class="ak-konfigurator ak-empty ak-picker-wait"><h2>Waffe wählen</h2>'
			. '<p>Die Waffenauswahl wird gerade aktualisiert. Die Seite lädt in wenigen Sekunden neu. <a href="' . $url . '">Jetzt neu laden</a></p>'
			. '<script>setTimeout(function(){location.reload();},5000);</script></section>';
	}

	/**
	 * Ab 1.0.21: Speicher-Variante der Waffenauswahl für den aktuellen Benutzer: 'a' (darf Produkte bearbeiten, sieht
	 * Entwürfe), 'g' (nicht angemeldet), null (angemeldete Kunden: immer frisch, falls Preise je Kunde abweichen).
	 */
	public static function picker_variant() {
		if ( current_user_can( 'edit_products' ) ) {
			return 'a';
		}
		return is_user_logged_in() ? null : 'g';
	}

	/**
	 * Ab 1.0.21: Schlüssel des Speichers. Ändert sich, wenn sich etwas ändert, das die Waffenauswahl betrifft:
	 * Produkte und Varianten (Felder, Begriffe, Status, Lager, Preis), Merker «Auswahl leer» (AK_Data::picker_cache_hooks),
	 * Filter-Speicher (ak_weapons_cache_ver), Testmodus, Plugin-Version, ab 1.0.22 auch Cache-Version (ak_cache_ver).
	 */
	public static function picker_key( $variant ) {
		return md5(
			wp_json_encode(
				array(
					AK_Data::code_version(), // 1.0.26.1: ohne vierte Stelle (Patch lässt die Waffenauswahl gültig).
					AK_Data::picker_gen(),
					AK_Data::cache_version(), // 1.0.22 (Ivo B2): steigt bei jedem Versionswechsel, auch nach einer Rückstufung.
					self::weapons_cache_version(),
					(string) get_option( 'ak_testmode', 'yes' ),
					(string) $variant,
				)
			)
		);
	}

	/** Ab 1.0.21: gespeicherte Waffenauswahl, wenn gültig (Schlüssel gleich, nicht älter als PICKER_TTL), sonst null. */
	public static function cached_picker( $variant ) {
		$hit = self::picker_hit( $variant );
		if ( null === $hit || ! self::picker_fresh( $variant, $hit ) ) {
			return null;
		}
		$raw = self::unpack_html( (string) $hit['h'] );
		return null === $raw ? null : self::picker_links( $raw );
	}

	/**
	 * Ab 1.0.21: Waffenauswahl neu rechnen und speichern. Der Schlüssel wird vorher bestimmt: Ändert sich während des
	 * Rechnens etwas, passt der gespeicherte Stand nicht und wird beim nächsten Aufruf neu gerechnet.
	 */
	public static function store_picker( $variant ) {
		$key = self::picker_key( $variant );
		$t0  = microtime( true );
		AK_Data::log( 'Waffenauswahl ' . $variant . ': Neubau Start (' . AK_Data::request_label() . ', ' . AK_Data::peak_mb() . ' MB)' ); // 1.0.26.1
		$raw = self::build_picker( 0, true );
		AK_Data::log( 'Waffenauswahl ' . $variant . ': Neubau Ende ' . round( microtime( true ) - $t0, 1 ) . ' s, Peak ' . AK_Data::peak_mb() . ' MB' );
		update_option(
			'ak_picker_html_' . $variant,
			array(
				'k' => $key,
				't' => time(),
				'h' => self::pack_html( $raw ),
			),
			false
		);
		return self::picker_links( $raw );
	}

	/**
	 * Ab 1.0.21: im Hintergrund (WP-Cron, ohne Benutzer): Gäste-Stand neu rechnen, falls ungültig.
	 * Ab 1.0.22 mit derselben Sperre wie die Besucher: rechnet gerade eine Anfrage, lässt der Cron es bleiben.
	 */
	public static function refresh_picker() {
		if ( is_user_logged_in() || ! AK_Data::visible_for_current_user() ) {
			return;
		}
		if ( null !== self::cached_picker( 'g' ) ) {
			return;
		}
		$lock = self::picker_lock( 'g' );
		if ( ! AK_Data::try_lock( $lock, self::PICKER_LOCK_TTL ) ) {
			return;
		}
		try {
			self::store_picker( 'g' );
		} catch ( AK_Busy $e ) {
			AK_Data::log( 'Waffenauswahl g: Neubau im Hintergrund abgebrochen (Speicher), Peak ' . AK_Data::peak_mb() . ' MB' ); // 1.0.26.1
		} finally {
			AK_Data::release_lock( $lock );
		}
	}

	/** Ab 1.0.21: Platzhalter {ak_waffe:ID} durch den Link zur Waffe ersetzen (wie bisher mit den Parametern der Anfrage). */
	public static function picker_links( $raw ) {
		return preg_replace_callback(
			'/\{ak_waffe:(\d+)\}/',
			function ( $m ) {
				return esc_url( add_query_arg( array( 'waffe' => (int) $m[1] ) ) );
			},
			$raw
		);
	}

	/** Ab 1.0.21: HTML gepackt (rund 1.5 MB → rund 150 KB, nur ASCII) für die Option. */
	private static function pack_html( $raw ) {
		if ( function_exists( 'gzdeflate' ) ) {
			$z = gzdeflate( $raw, 6 );
			if ( false !== $z ) {
				return 'z:' . base64_encode( $z ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			}
		}
		return 'r:' . $raw;
	}

	private static function unpack_html( $packed ) {
		if ( 0 === strpos( $packed, 'r:' ) ) {
			return substr( $packed, 2 );
		}
		if ( 0 === strpos( $packed, 'z:' ) && function_exists( 'gzinflate' ) ) {
			$raw = gzinflate( (string) base64_decode( substr( $packed, 2 ), true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			return false === $raw ? null : $raw;
		}
		return null;
	}

	/**
	 * Waffenauswahl rechnen (bis 1.0.20 render_picker).
	 *
	 * @param int  $part_id      Teil (?teil=) oder 0.
	 * @param bool $placeholders 1.0.21: Links der Karten als Platzhalter {ak_waffe:ID} (für den Speicher, siehe picker_links).
	 */
	/**
	 * Ab 1.0.28 (Nacht-Export, Viktor 02.01.2027): Waffen der Waffenauswahl, genau die Regel von build_picker() (dort
	 * data-anzahl): eingerichtet und veröffentlicht (weapons()), lieferbar, kaufbar, passt zum Teil, nicht «Auswahl leer».
	 *
	 * @param int        $part_id Teil (?teil=) oder 0.
	 * @param int[]|null $missing Erhält die Waffen ohne aktuellen Merker (zum Nachrechnen).
	 * @param array|null $weg     Erhält id => Grund der ausgeblendeten Waffen aus weapons(): nicht_lieferbar,
	 *                            nicht_kaufbar, passt_nicht, keine_optionen.
	 * @return int[]
	 */
	public static function picker_ids( $part_id = 0, &$missing = null, &$weg = null ) {
		$weg = array();
		$all = self::weapons();
		// 1.0.20 (Ivo F2): nicht lieferbare Waffen (outofstock) nicht anbieten. Direktaufruf ?waffe= zeigt den Hinweis.
		$weapons = array_values( array_filter( $all, array( 'AK_Data', 'orderable' ) ) );
		foreach ( array_diff( $all, $weapons ) as $w ) {
			$weg[ (int) $w ] = 'nicht_lieferbar';
		}
		unset( $all );
		// 1.0.24 (H9): Waffen ohne Preis bzw. nicht kaufbar nicht anbieten (wie der Knopf auf der Produktseite).
		// Ivo H12: Begriffe (Produkttyp) vorher gesammelt laden, Felder sind über weapons() geladen: keine Abfrage je Waffe.
		if ( $weapons && function_exists( 'update_object_term_cache' ) ) {
			update_object_term_cache( $weapons, 'product' );
		}
		$before  = $weapons;
		$weapons = array_values( array_filter( $weapons, array( 'AK_Data', 'sellable' ) ) );
		foreach ( array_diff( $before, $weapons ) as $w ) {
			$weg[ (int) $w ] = 'nicht_kaufbar';
		}
		if ( $part_id && wc_get_product( $part_id ) ) {
			$before  = $weapons;
			$weapons = self::weapons_for_part( $weapons, $part_id );
			foreach ( array_diff( $before, $weapons ) as $w ) {
				$weg[ (int) $w ] = 'passt_nicht';
			}
		}
		// Ab 1.0.13: Waffen ohne jede Option nicht anbieten (gleiche Regel wie der Knopf auf der Produktseite).
		// 1.0.20: für alle Waffen auf einmal (known_empty_map), ohne jede Auswahl zu laden.
		$missing = array();
		$empty   = AK_Data::known_empty_map( $weapons, $missing );
		$out     = array();
		foreach ( $weapons as $w ) {
			if ( empty( $empty[ (int) $w ] ) ) {
				$out[] = $w;
			} else {
				$weg[ (int) $w ] = 'keine_optionen';
			}
		}
		return $out;
	}

	public static function build_picker( $part_id, $placeholders = false ) {
		$missing = array();
		$weapons = self::picker_ids( $part_id, $missing ); // 1.0.28: Regel in picker_ids() (auch für den Nacht-Export).
		$part    = $part_id ? wc_get_product( $part_id ) : null;
		// 1.0.20 (Funnel 14.12.): Waffen ohne Merker erscheinen noch (unbekannt ist nicht leer), WP-Cron rechnet sie
		// im Hintergrund nach (AK_Data::warm_cache). Danach sind Sackgassen ohne Zubehör ausgeblendet. Ivo F1: Merker
		// einer älteren Version gelten bis dahin weiter, Sackgassen bleiben also auch nach einer Teil-Änderung weg.
		if ( $missing ) {
			AK_Data::schedule_warm();
		}
		unset( $missing );
		// 1.0.20: Waffen an Lager zuerst, sonst Reihenfolge wie bisher (Felder sind über weapons() vorab geladen).
		$lager   = array();
		$bestell = array();
		foreach ( $weapons as $w ) {
			if ( self::in_stock( $w ) ) {
				$lager[] = $w;
			} else {
				$bestell[] = $w;
			}
		}
		$weapons = array_merge( $lager, $bestell );
		$n_lager = count( $lager );
		unset( $lager, $bestell );
		// 1.0.20: Begriffe (Produkttyp, Kategorie) und Bilder aller Waffen gesammelt laden statt je Karte.
		// 1.0.26.1: mit externem Objektcache vor den Karten freigeben und nur die erste Etappe laden (weitere im Loop).
		if ( count( $weapons ) > self::PICKER_STAGE && AK_Data::free_memory() ) {
			self::prime_cards( array_slice( $weapons, 0, self::PICKER_STAGE ) );
		} else {
			self::prime_cards( $weapons );
		}
		ob_start();
		?>
		<section class="ak-konfigurator ak-picker" data-anzahl="<?php echo (int) count( $weapons ); ?>" data-teil="<?php echo (int) $part_id; ?>">
			<?php echo self::testmode_badge(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<h2>Waffe wählen</h2>
			<?php if ( $part ) : ?>
				<p>Waffen, auf die <strong><?php echo esc_html( $part->get_name() ); ?></strong> passt:</p>
			<?php else : ?>
				<p>Wähle die Waffe, die du konfigurieren möchtest. Optik und Zubehör wählst du im nächsten Schritt.</p>
			<?php endif; ?>
			<?php if ( ! $weapons ) : ?>
				<p>Zurzeit ist keine passende Waffe im Konfigurator verfügbar.</p>
			<?php else : ?>
				<?php
				// Suche und Filter wie in der Shop-Kategorie Waffen (im Browser, ohne Neuladen).
				$labels = array(
					'brand'  => 'Alle Marken',
					'kal'    => 'Alle Kaliber',
					'schrot' => 'Alle Schrotkaliber',
					'lauf'   => 'Alle Lauflängen',
				);
				$facets = array_fill_keys( array_merge( array( 'cat' ), array_keys( $labels ) ), array() );
				$meta   = self::facets_for( $weapons ); // 1.0.20: aus ak_weapons_cache.
				foreach ( $weapons as $w ) {
					$m = $meta[ $w ];
					foreach ( array_keys( $facets ) as $f ) {
						foreach ( $m[ $f ] as $v ) {
							$facets[ $f ][ $v ] = isset( $facets[ $f ][ $v ] ) ? $facets[ $f ][ $v ] + 1 : 1;
						}
					}
				}
				uksort( $facets['cat'], 'strnatcasecmp' );
				?>
				<?php if ( count( $facets['cat'] ) > 1 ) : ?>
					<nav class="ak-type-tabs ak-pf-chips" aria-label="Kategorie">
						<button type="button" class="is-active" data-value="">Alle (<?php echo (int) count( $weapons ); ?>)</button>
						<?php foreach ( $facets['cat'] as $v => $n ) : ?>
							<button type="button" data-value="<?php echo esc_attr( $v ); ?>"><?php echo esc_html( $v . ' (' . $n . ')' ); ?></button>
						<?php endforeach; ?>
					</nav>
				<?php endif; ?>
				<div class="ak-picker-filter">
					<input type="search" class="ak-pf-q" placeholder="Waffe suchen, z.B. Glock 19 oder .308" aria-label="Waffe suchen">
					<?php foreach ( $labels as $f => $all ) : ?>
						<?php
						if ( count( $facets[ $f ] ) < 2 ) {
							continue;
						}
						uksort( $facets[ $f ], 'strnatcasecmp' );
						?>
						<select class="ak-pf-sel" data-facet="<?php echo esc_attr( $f ); ?>" aria-label="<?php echo esc_attr( $all ); ?>">
							<option value=""><?php echo esc_html( $all ); ?></option>
							<?php foreach ( $facets[ $f ] as $v => $n ) : ?>
								<option value="<?php echo esc_attr( $v ); ?>"><?php echo esc_html( $v . ' (' . $n . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endforeach; ?>
					<?php if ( $n_lager && $n_lager < count( $weapons ) ) : ?>
						<label class="ak-pf-lager"><input type="checkbox" class="ak-pf-lager-cb"> Nur an Lager (<?php echo (int) $n_lager; ?>)</label>
					<?php endif; ?>
					<span class="ak-pf-count"><?php echo (int) count( $weapons ); ?> Waffen</span>
				</div>
				<p class="ak-pf-none" hidden>Keine Waffe gefunden. Suche oder Filter anpassen.</p>
				<div class="ak-weapon-grid">
					<?php
					foreach ( $weapons as $i => $w ) :
						// 1.0.26.1: in Etappen à PICKER_STAGE Waffen Speicher freigeben (Fatal 23.12. hier unter 1.0.25).
						if ( $i > 0 && 0 === $i % self::PICKER_STAGE ) {
							if ( $placeholders && AK_Data::memory_high( AK_Data::MEM_PICKER ) ) {
								ob_end_clean();
								throw new AK_Busy( 'speicher' ); // Nur beim Speichern (store_picker), dort abgefangen.
							}
							if ( AK_Data::free_memory() ) {
								self::prime_cards( array_slice( $weapons, $i, self::PICKER_STAGE ) );
							}
						}
						$p     = wc_get_product( $w );
						$m     = $meta[ $w ];
						$stock = self::in_stock( $w );
						$args  = array( 'waffe' => $w );
						if ( $part ) {
							$args['teil'] = $part_id;
						}
						?>
						<a class="ak-weapon-card" href="<?php echo $placeholders ? '{ak_waffe:' . (int) $w . '}' : esc_url( add_query_arg( $args ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"
							data-q="<?php echo esc_attr( strtolower( $p->get_name() . ' ' . $p->get_sku() . ' ' . implode( ' ', $m['brand'] ) . ' ' . implode( ' ', $m['kal'] ) ) ); ?>"
							<?php foreach ( array( 'cat', 'brand', 'kal', 'schrot', 'lauf' ) as $f ) : ?>
								data-<?php echo esc_attr( $f ); ?>="<?php echo esc_attr( implode( '|', $m[ $f ] ) ); ?>"
							<?php endforeach; ?>
							data-lager="<?php echo $stock ? '1' : '0'; ?>">
							<?php echo wp_get_attachment_image( AK_Data::image_id( $w ), 'woocommerce_thumbnail', false, array( 'loading' => 'lazy' ) ); ?>
							<span class="ak-card-name"><?php echo esc_html( $p->get_name() ); ?></span>
							<span class="ak-card-price"><?php echo wp_kses_post( $p->get_price_html() ); ?></span>
							<?php // 1.0.20: kurze Lagerzeile; bei «Auf Bestellung» direkt darunter der Storno-Satz (Julia 14.12., Pflicht). ?>
							<?php if ( $stock ) : ?>
								<span class="ak-card-lager">An Lager</span>
							<?php else : ?>
								<span class="ak-card-bestellung">Auf Bestellung</span>
								<span class="ak-card-storno"><?php echo esc_html( self::STORNO ); ?></span>
							<?php endif; ?>
							<?php if ( 'publish' !== $p->get_status() ) : ?>
								<span class="ak-card-hint">Entwurf (nur für Admins)</span>
							<?php endif; ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Ab 1.0.20 (Julia 14.12., verbindlich): Satz zu Artikeln auf Bestellung. Steht vor dem Warenkorb: auf jeder Karte
	 * «Auf Bestellung» der Waffenauswahl und in Zusammenfassung und Handy-Leiste, sobald ein gewählter Artikel auf
	 * Bestellung ist. Nur dieser eine Satz je Ansicht (nicht der lange Liefertext des Shops).
	 */
	const STORNO = 'Storno und Rückgabe ausgeschlossen, sobald wir beim Lieferanten bestellt haben.';

	/**
	 * Ab 1.0.20: Satz für die Zusammenfassung, wenn ein Artikel der Auswahl nicht an Lager ist, sonst ''.
	 *
	 * @param array $items Daten aus AK_Data::item_payload.
	 */
	public static function backorder_text( $items ) {
		foreach ( $items as $it ) {
			// 1.0.20 (Ivo F2): nur «auf Bestellung», nicht «nicht lieferbar».
			$lager = isset( $it['lager'] ) ? $it['lager'] : ( 'An Lager' !== ( $it['stock'] ?? '' ) ? 'onbackorder' : 'instock' );
			if ( ! empty( $it['id'] ) && 'onbackorder' === $lager ) {
				return self::STORNO;
			}
		}
		return '';
	}

	/**
	 * 1.0.28 (Julia 31.12.): Einleitung vor dem bisherigen Storno-Satz, wenn die Waffe auf Bestellung ist.
	 * Der Teil ab «Storno und Rückgabe …» ist wörtlich STORNO (Pflichtsatz Julia 14.12.).
	 */
	const STORNO_WAFFE = 'Weil wir die Waffe für dich bestellen, sind ';

	/** 1.0.28: Lieferzeit-Felder des Shops (wie Snippet 65 / Versand-Schema), in dieser Reihenfolge. */
	const LIEFER_META = array( '_armatum_liefertermin', '_armatum_lieffrist' );

	/**
	 * 1.0.28 (Julia 31.12.): Zeitraum für «voraussichtlich lieferbar <Zeitraum>» nur aus den hinterlegten Daten:
	 * _armatum_liefertermin (z.B. «im Februar 2027»), sonst _armatum_lieffrist (z.B. «ca. 4 Monate» → «in ca. 4 Monaten»),
	 * bei Varianten auch am Elternprodukt. '' = nichts hinterlegt oder nicht als Zeitraum lesbar (dann keine Zeitangabe).
	 */
	public static function liefer_zeitraum( $product_id ) {
		$ids    = array( (int) $product_id );
		$parent = function_exists( 'wp_get_post_parent_id' ) ? (int) wp_get_post_parent_id( (int) $product_id ) : 0;
		if ( $parent ) {
			$ids[] = $parent;
		}
		foreach ( self::LIEFER_META as $key ) {
			foreach ( $ids as $id ) {
				$raw = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) get_post_meta( $id, $key, true ) ) ) );
				if ( '' === $raw ) {
					continue;
				}
				$z = self::zeitraum_text( $raw, '_armatum_liefertermin' === $key );
				if ( '' !== $z ) {
					return $z;
				}
			}
		}
		return '';
	}

	/** 1.0.28: hinterlegten Wert als Zeitraum nach «lieferbar» formulieren, '' = nicht lesbar. */
	public static function zeitraum_text( $raw, $termin ) {
		$raw = rtrim( $raw, '. ' );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/^(im|in|ab|bis|ende|anfang|mitte|innert)\s/iu', $raw ) ) {
			return $raw;
		}
		$monate = 'Januar|Februar|März|April|Mai|Juni|Juli|August|September|Oktober|November|Dezember';
		if ( $termin && preg_match( '/^(' . $monate . ')\b/u', $raw ) ) {
			return 'im ' . $raw;
		}
		// Frist «ca. 4 Monate», «2–3 Wochen», «10 Arbeitstage» → «in ca. 4 Monaten» usw.
		if ( preg_match( '/^((?:ca\.|etwa)\s*)?(\d+(?:\s*[–-]\s*\d+)?)\s*(Monate|Monat|Wochen|Woche|Arbeitstage|Arbeitstag|Tage|Tag)$/u', $raw, $m ) ) {
			$dativ = array( 'Monate' => 'Monaten', 'Monat' => 'Monat', 'Wochen' => 'Wochen', 'Woche' => 'Woche', 'Arbeitstage' => 'Arbeitstagen', 'Arbeitstag' => 'Arbeitstag', 'Tage' => 'Tagen', 'Tag' => 'Tag' );
			return 'in ' . trim( $m[1] ) . ( '' !== trim( $m[1] ) ? ' ' : '' ) . $m[2] . ' ' . $dativ[ $m[3] ];
		}
		return $termin ? $raw : '';
	}

	/**
	 * 1.0.28 (Julia 31.12.): Storno-Satz, wenn die Waffe auf Bestellung ist:
	 * «Auf Bestellung, voraussichtlich lieferbar <Zeitraum>. Weil wir die Waffe für dich bestellen, sind Storno und Rückgabe …»,
	 * ohne hinterlegte Lieferzeit «Auf Bestellung. Weil wir …». '' = Waffe nicht auf Bestellung.
	 */
	public static function waffe_storno_text( $weapon ) {
		if ( 'onbackorder' !== ( $weapon['lager'] ?? '' ) || empty( $weapon['id'] ) ) {
			return '';
		}
		return self::waffe_liefer_text( $weapon ) . '. ' . self::STORNO_WAFFE . self::STORNO;
	}

	/** 1.0.28 (Julia 31.12., Punkt 3): Lieferzeile der Waffe in der Zusammenfassung, gleiche Daten. '' = nicht lieferbar. */
	public static function waffe_liefer_text( $weapon ) {
		$lager = $weapon['lager'] ?? '';
		if ( 'instock' === $lager ) {
			return 'An Lager';
		}
		if ( 'onbackorder' !== $lager || empty( $weapon['id'] ) ) {
			return '';
		}
		$z = self::liefer_zeitraum( (int) $weapon['id'] );
		return 'Auf Bestellung' . ( '' !== $z ? ', voraussichtlich lieferbar ' . $z : '' );
	}

	/** Ab 1.0.20: Lagerstatus «An Lager» (instock) aus dem Feld _stock_status (in der Waffenauswahl vorab geladen). */
	public static function in_stock( $product_id ) {
		return 'instock' === get_post_meta( (int) $product_id, '_stock_status', true );
	}

	/** Kategorie, Marke, Kaliber, Schrotkaliber und Lauflänge einer Waffe für die Filter der Waffenauswahl (wie Shop-Kategorie Waffen). */
	public static function weapon_facets( $weapon_id ) {
		$p    = wc_get_product( $weapon_id );
		$attr = function ( $name ) use ( $p ) {
			$raw = $p ? (string) $p->get_attribute( $name ) : '';
			return array_values( array_filter( array_map( 'trim', array_map( 'html_entity_decode', explode( ',', $raw ) ) ) ) );
		};
		// Marke: wie der Shop-Filter (Taxonomie Marke), sonst Attribut Hersteller.
		$brand = taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $weapon_id, 'product_brand', array( 'fields' => 'names' ) ) : array();
		$brand = ( $brand && ! is_wp_error( $brand ) ) ? array_map( 'html_entity_decode', $brand ) : $attr( 'pa_hersteller' );
		// Kategorie: Unterkategorien von «Waffen».
		$cats   = array();
		$parent = get_term_by( 'slug', 'waffen', 'product_cat' );
		$terms  = get_the_terms( $weapon_id, 'product_cat' );
		if ( $parent && $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				if ( (int) $t->parent === (int) $parent->term_id ) {
					$cats[] = html_entity_decode( $t->name );
				}
			}
		}
		return array(
			'cat'    => $cats,
			'brand'  => array_values( $brand ),
			'kal'    => $attr( 'pa_kaliber' ),
			'schrot' => $attr( 'pa_schrotkaliber' ),
			'lauf'   => $attr( 'pa_lauflaenge' ),
		);
	}

	/**
	 * Ab 1.0.13: Waffe ohne Option (z.B. über einen alten Link): freundlicher Text statt Sackgasse.
	 *
	 * @param bool $stock 1.0.20: passende Teile gibt es, aber zurzeit ist keines lieferbar.
	 */
	public static function render_empty( $weapon_id, $stock = false ) {
		self::assets();
		$change_url = remove_query_arg( array( 'waffe', 'teil', 'teile' ) );
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $weapon_id ) : null;
		$contact    = self::contact_html();
		ob_start();
		?>
		<section class="ak-konfigurator ak-empty">
			<?php echo self::testmode_badge(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<h2><?php echo esc_html( get_the_title( $weapon_id ) ); ?></h2>
			<?php if ( $stock ) : ?>
				<p>Für diese Waffe ist zurzeit kein passendes Zubehör lieferbar. Wähle eine andere Waffe oder frag uns direkt, was passt.</p>
			<?php else : ?>
				<p>Für diese Waffe haben wir im Konfigurator noch kein passendes Zubehör erfasst. Wähle eine andere Waffe oder frag uns direkt, was passt.</p>
			<?php endif; ?>
			<p class="ak-empty-actions">
				<a class="button alt ak-empty-change" href="<?php echo esc_url( $change_url ); ?>">Andere Waffe wählen</a>
				<?php if ( $product ) : ?>
					<a class="button ak-empty-product" href="<?php echo esc_url( $product->get_permalink() ); ?>">Zur Produktseite</a>
				<?php endif; ?>
			</p>
			<?php if ( $contact ) : ?>
				<p class="ak-empty-contact"><?php echo wp_kses_post( $contact ); ?></p>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Ab 1.0.26 (Ivo Punkt 3): alle Produkte, für die render() item_payload() aufruft (Waffe, Optiken, Montagen,
	 * Magnifier mit Halterungen, Basen, Zubehör, Adapterschienen), aus der lieferbaren Auswahl (available_options).
	 *
	 * @return int[]
	 */
	public static function payload_ids( $weapon_id, $options ) {
		$ids  = array( (int) $weapon_id );
		$list = function ( $v ) {
			return array_map( 'intval', (array) $v );
		};
		$ids = array_merge( $ids, $list( array_keys( (array) ( $options['optics'] ?? array() ) ) ), $list( $options['mounts'] ?? array() ) );
		$ids = array_merge( $ids, $list( array_keys( (array) ( $options['magnifiers'] ?? array() ) ) ), $list( $options['mag_mounts'] ?? array() ), $list( $options['bases'] ?? array() ) );
		foreach ( (array) ( $options['optic_mags'] ?? array() ) as $l ) {
			$ids = array_merge( $ids, $list( $l ) );
		}
		foreach ( (array) ( $options['via'] ?? array() ) as $set ) {
			$ids = array_merge( $ids, $list( array_keys( (array) ( $set['magnifiers'] ?? array() ) ) ) );
		}
		foreach ( (array) ( $options['parts'] ?? array() ) as $l ) {
			$ids = array_merge( $ids, $list( $l ) );
		}
		foreach ( (array) ( $options['adapters'] ?? array() ) as $l ) {
			$ids = array_merge( $ids, $list( $l ) );
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	public static function render( $weapon_id, $part_id = 0, $restore = array() ) {
		AK_Data::note_visit( $weapon_id ); // Für das Vorwärmen der meistbesuchten Waffen.
		$options = AK_Data::options_for_weapon( $weapon_id );
		if ( empty( $options['optics'] ) && empty( $options['parts'] ) ) {
			return self::render_empty( $weapon_id );
		}
		// Serverzeit 02.01.2027: erst alles auf einmal laden (Felder, Begriffe, Bilder), dann den Lagerstatus filtern.
		// Bis dahin las available_options() den Lagerstatus je Teil einzeln (eine Abfrage je Teil, live rund 800 je Aufruf).
		AK_Data::prime_items( self::payload_ids( $weapon_id, $options ) ); // 1.0.26 (Ivo Punkt 3): alles auf einmal laden.
		$options = AK_Data::available_options( $options ); // 1.0.20 (Ivo F2): nicht lieferbare Teile nicht anbieten.
		if ( empty( $options['optics'] ) && empty( $options['parts'] ) ) {
			return self::render_empty( $weapon_id, true );
		}
		AK_Data::check_time();

		$optics   = array();
		$via      = isset( $options['via'] ) ? (array) $options['via'] : array();
		$via_mags = array();
		foreach ( $options['optics'] as $optic_id => $mount_ids ) {
			AK_Data::check_time(); // 1.0.26 (Ivo Punkt 4)
			$item           = AK_Data::item_payload( $optic_id );
			$item['mounts'] = array_map( 'intval', $mount_ids );
			$item['mags']   = isset( $options['optic_mags'][ $optic_id ] ) ? $options['optic_mags'][ $optic_id ] : array();
			// 1.0.23: Optik nur über eine Basis: je Basis die Montagen, Magnifier und deren Halterungen auf dem Ausgang.
			if ( ! empty( $options['optic_bases'][ $optic_id ] ) ) {
				$item['bases'] = array();
				foreach ( $options['optic_bases'][ $optic_id ] as $base_id ) {
					if ( empty( $via[ $base_id ]['optics'] ) || ! array_key_exists( $optic_id, $via[ $base_id ]['optics'] ) ) {
						continue;
					}
					$set       = $via[ $base_id ];
					$mag_ids   = isset( $set['optic_mags'][ $optic_id ] ) ? array_map( 'intval', $set['optic_mags'][ $optic_id ] ) : array();
					$mag_mount = array();
					foreach ( $mag_ids as $mag_id ) {
						$mag_mount[ $mag_id ] = array_map( 'intval', (array) $set['magnifiers'][ $mag_id ] );
						$via_mags[ $mag_id ]  = true;
					}
					$item['bases'][] = array(
						'id'        => (int) $base_id,
						'mounts'    => array_map( 'intval', (array) $set['optics'][ $optic_id ] ),
						'mags'      => $mag_ids,
						'magMounts' => (object) $mag_mount,
					);
				}
			}
			$optics[] = $item;
		}
		$mounts = array_map( array( 'AK_Data', 'item_payload' ), $options['mounts'] );
		$mags   = array();
		foreach ( $options['magnifiers'] as $mag_id => $mm ) {
			$item           = AK_Data::item_payload( $mag_id );
			$item['mounts'] = array_map( 'intval', $mm );
			$mags[]         = $item;
			unset( $via_mags[ $mag_id ] );
		}
		foreach ( array_keys( $via_mags ) as $mag_id ) {
			$item           = AK_Data::item_payload( $mag_id );
			$item['mounts'] = array(); // Halterungen je Basis: optics[].bases[].magMounts
			$item['viaOnly'] = true;
			$mags[]         = $item;
		}
		$mag_mounts = array_map( array( 'AK_Data', 'item_payload' ), $options['mag_mounts'] );
		$bases      = array_map( array( 'AK_Data', 'item_payload' ), isset( $options['bases'] ) ? (array) $options['bases'] : array() );

		$weapon          = AK_Data::item_payload( $weapon_id );
		if ( ! AK_Data::sellable( $weapon_id ) ) {
			// 1.0.24 (Ivo H14): Direktaufruf ?waffe= einer Waffe ohne Preis bzw. nicht kaufbar (alte Links, Newsletter,
			// Merkliste) wie «Zurzeit nicht lieferbar»: Hinweis im Kopf, Paket-Knopf gesperrt mit Grund.
			$weapon['lager'] = 'outofstock';
		}
		$weapon['slots'] = array();
		foreach ( array_keys( AK_Data::SLOTS ) as $slot ) {
			$data = AK_Data::weapon_slot( $weapon_id, $slot );
			if ( $data ) {
				$weapon['slots'][ $slot ] = $data['anchor'];
			}
		}
		$thread                 = AK_Data::weapon_slot( $weapon_id, 'muendung' );
		$weapon['threadIfs']    = $thread ? $thread['interfaces'] : array();
		$weapon['deviceIfs']    = AK_Data::matchable( AK_Data::split( AK_Data::meta( $weapon_id, 'muzzle_device_if' ) ) );
		$weapon['deviceAnchor'] = AK_Data::point( $weapon_id, 'muzzle_device_anchor' );
		$weapon['werksMuendung'] = AK_Data::werks_muendung( $weapon_id ); // 1.0.20: Rechteck des Werks-Mündungsteils im Bild
		$weapon['werksGriff']    = AK_Data::werks_griff( $weapon_id ); // 1.0.23: Fläche der Werks-Griffschale im Bild
		$weapon['griffWinkel']   = AK_Data::angle( $weapon_id, 'griff_winkel' ); // 1.0.23: Drehung jedes Griffs an dieser Waffe
		$weapon['railFront']    = AK_Data::weapon_x( $weapon_id, 'rail_front' );
		$weapon['railRear']     = AK_Data::weapon_x( $weapon_id, 'rail_rear' );
		$weapon['magGap']       = AK_Data::MAG_GAP;
		$weapon['magTol']       = AK_Data::MAG_TOL;
		$weapon['art']          = AK_Data::weapon_type( $weapon_id );
		$weapon['platforms']    = AK_Data::platforms( $weapon_id ); // 1.0.13: Sortierung der Montagen (AR-Höhe).
		$weapon['clearance']    = AK_Data::clearance( $weapon_id ); // 1.0.28 (Runde 01.01., P2): Montage-Empfehlung (Höhe)

		$groups   = array();
		$rail_ids = array();
		foreach ( AK_Data::GROUPS as $key => $def ) {
			if ( empty( $options['parts'][ $key ] ) ) {
				continue;
			}
			$items = array();
			foreach ( $options['parts'][ $key ] as $pid ) {
				AK_Data::check_time(); // 1.0.26
				$item             = AK_Data::item_payload( $pid );
				$item['slot']     = isset( $options['slots'][ $pid ] ) ? $options['slots'][ $pid ] : '';
				$item['adapters'] = isset( $options['adapters'][ $pid ] ) ? $options['adapters'][ $pid ] : array();
				$rail_ids         = array_merge( $rail_ids, $item['adapters'] );
				$items[]          = $item;
			}
			$groups[] = array(
				'key'   => $key,
				'slot'  => AK_Data::group_slots( $key )[0] ?? '',
				'label' => $def[1],
				'layer' => $def[2],
				'items' => $items,
			);
		}
		$rails = array_map( array( 'AK_Data', 'item_payload' ), array_values( array_unique( $rail_ids ) ) );
		AK_Data::check_time(); // 1.0.26

		$config = array(
			'weapon'    => $weapon,
			'optics'    => $optics,
			'mounts'    => $mounts,
			'mags'      => $mags,
			'magMounts' => $mag_mounts,
			'bases'     => $bases,
			'groups'    => $groups,
			'adapters'  => $rails,
			'preselect' => $part_id ? self::resolve_part( $weapon_id, $part_id ) : 0,
			'restore'   => self::resolve_restore( $weapon_id, $restore ), // Runde 3 (01.01.2027): Eltern-ID → Variante
			'ajaxUrl'   => WC_AJAX::get_endpoint( 'ak_add_package' ),
			'erwerbUrl' => WC_AJAX::get_endpoint( 'ak_erwerb' ),
			'reportUrl' => WC_AJAX::get_endpoint( 'ak_report' ),
			'cartUrl'   => wc_get_cart_url(),
			'merkUrl'   => WC_AJAX::get_endpoint( 'ak_merkliste' ),
			'merkPage'  => AK_Merkliste::page_url(),
			'mailUrl'   => WC_AJAX::get_endpoint( 'ak_mail' ),
			'anfrageUrl'   => WC_AJAX::get_endpoint( 'ak_anfrage' ), // 1.0.25
			'anfrageNonce' => WC_AJAX::get_endpoint( 'ak_anfrage_nonce' ), // 1.0.25: Nonce frisch holen (Seite kann im Cache liegen)
			'zurUrl'       => WC_AJAX::get_endpoint( 'ak_zuruecklegen' ), // 1.0.27 (Pascal 28.12., Julia 28.12.): Zurücklegen, im Laden bezahlen
			'zurNonce'     => WC_AJAX::get_endpoint( 'ak_zuruecklegen_nonce' ),
			'zurTage'      => AK_Zuruecklegen::cfg(), // 1.0.27 (Viktor 28.12.): Abholtage aus den Einstellungen, das JavaScript filtert mit dem heutigen Datum
			'kaufInfoUrl'  => home_url( AK_Erwerb::KAUF_INFO_PFAD ), // 1.0.25: Link «Kaufablauf» in der Handy-Leiste
			'cartCount' => self::cart_count(),
			'bestellWaffe' => self::waffe_storno_text( $weapon ), // 1.0.28 (Julia 31.12.)
			'lieferWaffe'  => self::waffe_liefer_text( $weapon ), // 1.0.28 (Julia 31.12., Punkt 3)
			'bestellText' => self::backorder_text( array_merge( array( $weapon ), $optics, $mounts, $mags, $mag_mounts, $bases, $rails, ...array_column( $groups, 'items' ) ) ),
			'currency'  => get_woocommerce_currency_symbol(),
			'decimals'  => wc_get_price_decimals(),
			'thouSep'   => wc_get_price_thousand_separator(), // 1.0.27: Kartenpreise im JavaScript (statt priceHtml)
			'decSep'    => wc_get_price_decimal_separator(),
			'stageSizes' => self::STAGE_SIZES, // 1.0.27: sizes des Waffenbilds wie im Preload
			'own'        => array( // 1.0.28 (Viktor 30.12.): «Ich habe die Waffe schon»
				'knopf' => AK_Eigene_Waffe::KNOPF,
				'ohne'  => AK_Eigene_Waffe::OHNE_TEIL,
				'text'  => AK_Eigene_Waffe::TEXT,
			),
		);

		self::assets();
		wp_add_inline_style( 'ak-front', self::bar_css() );
		$change_url = remove_query_arg( array( 'waffe', 'teil', 'teile' ) );
		$erwerb     = AK_Erwerb::for_selection( $weapon_id, array() );
		// 1.0.28 (Runde 01.01., P4): Waffe mit Ausnahmebewilligung: Anfrage gleichwertig neben dem Warenkorb.
		$config['ausnahme'] = ! empty( $erwerb['waffe_ausnahme'] );
		$config['anfLeiste'] = AK_Anfrage::AUSNAHME_LEISTE;

		ob_start();
		?>
		<section class="ak-konfigurator" id="konfigurator">
			<?php // 1.0.27 (Handy-Ladezeit, Punkt 4): Daten als JSON-Block statt Attribut (ohne &quot;-Maskierung, ~30 % kleiner). ?>
			<script type="application/json" class="ak-config"><?php echo self::config_json( $config ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON_HEX_TAG ?></script>
			<div class="ak-head">
				<?php echo self::testmode_badge(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<h2><?php echo esc_html( get_the_title( $weapon_id ) ); ?> konfigurieren</h2>
				<p>Wähle Optik und Zubehör und sieh direkt, wie die Waffe damit aussieht. Die Montage ist gratis, im Paket und für alle Optiken aus unserem Shop oder Laden. <a href="<?php echo esc_url( $change_url ); ?>">Andere Waffe wählen</a></p>
				<?php if ( 'outofstock' === ( $weapon['lager'] ?? '' ) ) : // 1.0.20 (Ivo F2): nur über einen Direktaufruf erreichbar. ?>
					<p class="ak-nicht-lieferbar"><strong>Zurzeit nicht lieferbar.</strong> Du kannst die Zusammenstellung ansehen und teilen, aber im Moment nicht bestellen.</p>
				<?php endif; ?>
			</div>
			<div class="ak-layout">
				<div class="ak-stage-wrap">
					<div class="ak-stage" aria-live="polite"></div>
					<p class="ak-note">Vorschau mit Herstellerbildern. Proportionen sind massstabsgetreu, Farben und Details können abweichen.</p>
					<p class="ak-note ak-ph-note" hidden>Grau dargestellt: Teil ohne Seitenbild, als Platzhalter in Originallänge.</p>
					<details class="ak-report">
						<summary>Passt etwas nicht? Melden</summary>
						<textarea class="ak-report-text" rows="3" maxlength="2000" aria-label="Was stimmt nicht?" placeholder="Was stimmt nicht? Zum Beispiel: Teil passt in Wirklichkeit nicht, Bild sitzt schief."></textarea>
						<input type="email" class="ak-report-mail" placeholder="E-Mail für Rückfragen (freiwillig)" aria-label="E-Mail für Rückfragen (freiwillig)">
						<input type="text" class="ak-report-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
						<button type="button" class="button ak-report-send">Meldung senden</button>
						<span class="ak-report-msg" role="status"></span>
						<small>Deine aktuelle Auswahl wird automatisch mitgeschickt.</small>
					</details>
				</div>
				<div class="ak-panel">
					<div class="ak-steps"></div>
					<div class="ak-summary">
						<ul class="ak-lines"></ul>
						<p class="ak-total"></p>
						<?php // 1.0.28 (Nachauftrag 4): technischer Hinweis zur Auswahl (Rückstossverstärker), füllt das JavaScript. ?>
						<div class="ak-technik" role="status" hidden></div>
						<?php // 1.0.20 (Funnel 14.12.): Total → Knopf → Grund (falls gesperrt) → Erwerbshinweis (kurz, Details aufklappbar). ?>
						<?php // 1.0.28 (Julia 31.12.): Storno-Satz direkt über dem Knopf, nur wenn der Knopf aktiv ist (JavaScript). ?>
						<p class="ak-bestellung" hidden></p>
						<button type="button" class="button alt ak-add" disabled aria-describedby="ak-add-why ak-erwerb">Paket in den Warenkorb</button>
						<?php // 1.0.28 (Runde 01.01., P4): bei Ausnahmebewilligung gleichwertig daneben (JavaScript blendet ein), Text prüft Julia. ?>
						<button type="button" class="button ak-anf-direkt" aria-describedby="ak-anf-direkt-satz"<?php echo $config['ausnahme'] ? '' : ' hidden'; ?>><?php echo esc_html( AK_Anfrage::AUSNAHME_KNOPF ); ?></button>
						<p class="ak-anf-direkt-satz" id="ak-anf-direkt-satz"<?php echo $config['ausnahme'] ? '' : ' hidden'; ?>><?php echo esc_html( AK_Anfrage::AUSNAHME_SATZ ); ?></p>
						<p class="ak-add-why" id="ak-add-why" hidden></p>
						<?php // 1.0.28 (Viktor 30.12.): «Ich habe die Waffe schon»: nur Teile in den Warenkorb, Text Pascals Regel (Julia prüft). ?>
						<div class="ak-own">
							<label class="ak-own-label"><input type="checkbox" class="ak-own-cb" aria-describedby="ak-own-text"> <span><?php echo esc_html( AK_Eigene_Waffe::SCHALTER ); ?></span></label>
							<p class="ak-own-text" id="ak-own-text"><?php echo esc_html( AK_Eigene_Waffe::TEXT ); ?></p>
						</div>
						<p class="ak-msg" role="status"></p>
						<?php // 1.0.25 (Viktor 21.12.): Kauf-Hinweis «Für den Kauf brauchst du: …» direkt unter dem Knopf (T1/T2), dann «Je Teil». ?>
						<div class="ak-erwerb" id="ak-erwerb" aria-live="polite"><?php echo AK_Erwerb::kauf_html( $erwerb ) . AK_Erwerb::html( $erwerb ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
						<?php echo AK_Anfrage::form_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- 1.0.25: «Paket als Anfrage senden» ?>
						<?php echo AK_Zuruecklegen::form_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- 1.0.27 (Pascal 28.12., Julia 28.12.): nur sichtbar, wenn alles an Lager ist (JavaScript) ?>
						<p class="ak-share"><button type="button" class="button ak-share-copy">Link kopieren</button> <span class="ak-share-msg" role="status"></span></p>
						<?php if ( AK_Merkliste::page_url() ) : ?>
						<p class="ak-merk-all"><button type="button" class="button ak-merk-alle">Alles auf die Merkliste</button> <span class="ak-merk-msg" role="status"></span></p>
						<?php endif; ?>
						<details class="ak-mailme">
							<summary>Zusammenstellung per Mail schicken</summary>
							<label class="screen-reader-text" for="ak-mail-email">E-Mail-Adresse</label>
							<input type="email" id="ak-mail-email" class="ak-mail-email" placeholder="deine@email.ch" autocomplete="email" inputmode="email">
							<input type="text" class="ak-mail-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
							<label class="ak-mail-consent"><input type="checkbox" class="ak-mail-ok"> <span>Zusammenstellung per Mail erhalten und einmal nach 3 Tagen erinnern. Danach löschen wir deine Adresse.<?php echo get_privacy_policy_url() ? ' <a href="' . esc_url( get_privacy_policy_url() ) . '" target="_blank" rel="noopener">Datenschutz</a>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></span></label>
							<button type="button" class="button ak-mail-send">Mail senden</button>
							<span class="ak-mail-msg" role="status"></span>
						</details>
						<p class="ak-legal">Bewilligungspflichtige Artikel liefern wir erst nach Prüfung der Erwerbsdokumente aus. Im Paket montieren wir Optik und Zubehör kostenlos.</p>
					</div>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Ab 1.0.27: Daten des Konfigurators für <script type="application/json">. JSON_HEX_TAG maskiert < und >, damit kein
	 * Text (Name, Hinweis) den Block mit </script> oder <!-- beenden kann; Schrägstriche und Umlaute ungeschützt (kürzer).
	 */
	public static function config_json( $config ) {
		return (string) wp_json_encode( $config, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
