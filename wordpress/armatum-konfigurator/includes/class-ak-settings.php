<?php
/**
 * Einstellungen unter WooCommerce → Konfigurator: Konfigurator-Seite, Testmodus, Vorwärm-Liste,
 * schwebender Warenkorb auf dem Handy (ab 1.0.11).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AK_Settings {

	const SLUG = 'ak-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_ak_save_settings', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ak_create_page', array( __CLASS__, 'create_page' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'ak-admin', AK_URL . 'assets/admin.css', array(), AK_VERSION );
		wp_enqueue_script( 'ak-settings', AK_URL . 'assets/settings.js', array( 'jquery' ), AK_VERSION, true );
		wp_localize_script( 'ak-settings', 'akSettings', array( 'nonce' => wp_create_nonce( 'ak_auto' ) ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Konfigurator', 'Konfigurator', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function post_state( $states, $post ) {
		if ( (int) get_option( 'ak_page_id' ) === $post->ID ) {
			$states['ak_page'] = 'Konfigurator-Seite';
		}
		return $states;
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'ak_msg' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ak_settings' );
		update_option( 'ak_page_id', isset( $_POST['ak_page_id'] ) ? absint( $_POST['ak_page_id'] ) : 0 );
		update_option( 'ak_testmode', empty( $_POST['ak_testmode'] ) ? 'no' : 'yes' );
		// Ab 1.0.9: feste Vorwärm-Liste (z.B. Kampagnenwaffen), wird immer zuerst vorgerechnet.
		$warm = isset( $_POST['ak_warm_fixed'] ) ? AK_Data::parse_warm_ids( sanitize_text_field( wp_unslash( $_POST['ak_warm_fixed'] ) ) ) : array();
		update_option( 'ak_warm_fixed', $warm, false );
		// Ab 1.0.11: schwebender Warenkorb-Knopf (Fly Cart) auf der Konfigurator-Seite neben der Handy-Leiste.
		if ( isset( $_POST['ak_flycart_sel'] ) ) {
			update_option( 'ak_flycart_sel', AK_Frontend::clean_selector( sanitize_text_field( wp_unslash( $_POST['ak_flycart_sel'] ) ) ) );
		}
		$mode = isset( $_POST['ak_flycart_mode'] ) ? sanitize_key( $_POST['ak_flycart_mode'] ) : 'hide';
		update_option( 'ak_flycart_mode', 'lift' === $mode ? 'lift' : 'hide' );
		$map = array();
		$raw = isset( $_POST['ak_cat'] ) && is_array( $_POST['ak_cat'] ) ? wp_unslash( $_POST['ak_cat'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array_keys( AK_Auto::TARGETS ) as $t ) {
			if ( ! empty( $raw[ $t ] ) && is_array( $raw[ $t ] ) ) {
				$map[ $t ] = array_values( array_filter( array_map( 'absint', $raw[ $t ] ) ) );
			}
		}
		update_option( 'ak_cat_map', $map, false );
		// 1.0.27 (Viktor 28.12.): Abholtage für «Zurücklegen, im Laden bezahlen». Ungültige Eingaben fallen weg.
		$zur_wt  = isset( $_POST['ak_zur_wt'] ) && is_array( $_POST['ak_zur_wt'] ) ? AK_Zuruecklegen::parse_wochentage( array_map( 'sanitize_text_field', wp_unslash( $_POST['ak_zur_wt'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$zur_d   = isset( $_POST['ak_zur_daten'] ) ? AK_Zuruecklegen::parse_daten( sanitize_textarea_field( wp_unslash( $_POST['ak_zur_daten'] ) ) ) : array();
		update_option( 'ak_zur_wochentage', $zur_wt, false );
		update_option( 'ak_zur_daten', $zur_d, false );
		// 1.0.28 (Runde 01.01., P5): Schliesstage (leer speichern = keine).
		$zur_zu = isset( $_POST['ak_zur_geschlossen'] ) ? AK_Zuruecklegen::parse_daten( sanitize_textarea_field( wp_unslash( $_POST['ak_zur_geschlossen'] ) ) ) : AK_Zuruecklegen::geschlossen();
		update_option( 'ak_zur_geschlossen', $zur_zu, false );
		// 1.0.27.1 (Ivo 02.01.): immer leeren, auch ohne Änderung (auch mit den Schliesstagen aus 1.0.28). Die
		// Öffnungs-Samstage kommen aus Snippet 109 (armatum_samstage_liste) und ändern sich ohne dieses Formular;
		// «Speichern» muss sie nachziehen.
		AK_Data::purge_page_cache(); // Die Tage stehen in den Daten der Seite (Seiten-Cache).
		self::back( 'saved' );
	}

	/** Legt eine private Seite mit dem Shortcode an (sichtbar nur für Admins, bis sie veröffentlicht wird). */
	public static function create_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'publish_pages' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ak_create_page' );
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'private',
				'post_title'   => 'Konfigurator',
				'post_name'    => 'konfigurator',
				'post_content' => '<!-- wp:shortcode -->[armatum_konfigurator]<!-- /wp:shortcode -->',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			self::back( 'error' );
		}
		update_option( 'ak_page_id', (int) $id );
		self::back( 'created' );
	}

	public static function render() {
		$page_id  = (int) get_option( 'ak_page_id' );
		$testmode = 'no' !== get_option( 'ak_testmode', 'yes' );
		$msg      = isset( $_GET['ak_msg'] ) ? sanitize_key( $_GET['ak_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$messages = array(
			'saved'   => 'Einstellungen gespeichert.',
			'created' => 'Seite «Konfigurator» als private Seite angelegt.',
			'error'   => 'Die Seite konnte nicht angelegt werden.',
			'cleared' => 'Alle Meldungen gelöscht.',
		);
		?>
		<div class="wrap">
			<h1>Konfigurator</h1>
			<?php if ( isset( $messages[ $msg ] ) ) : ?>
				<div class="notice notice-<?php echo 'error' === $msg ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $messages[ $msg ] ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ak_save_settings">
				<?php wp_nonce_field( 'ak_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ak_page_id">Konfigurator-Seite</label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'ak_page_id',
									'id'                => 'ak_page_id',
									'selected'          => $page_id,
									'show_option_none'  => '– keine –',
									'option_none_value' => 0,
									'post_status'       => array( 'publish', 'private', 'draft' ),
								)
							);
							?>
							<p class="description">Seite mit dem Shortcode <code>[armatum_konfigurator]</code>. Die Knöpfe auf den Produktseiten führen dorthin.</p>
							<?php if ( $page_id && get_post( $page_id ) ) : ?>
								<p><a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener">Seite ansehen</a> · <a href="<?php echo esc_url( get_edit_post_link( $page_id ) ); ?>">bearbeiten</a> · Status: <?php echo esc_html( get_post_status_object( get_post_status( $page_id ) )->label ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row">Testmodus</th>
						<td>
							<label><input type="checkbox" name="ak_testmode" value="1" <?php checked( $testmode ); ?>> Nur Admins und Shop-Manager sehen den Konfigurator</label>
							<p class="description">Zum Freischalten für alle: Haken entfernen und die Seite veröffentlichen.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ak_warm_fixed">Immer zuerst vorrechnen</label></th>
						<td>
							<?php $ak_warm = AK_Data::warm_fixed(); ?>
							<input type="text" class="regular-text" id="ak_warm_fixed" name="ak_warm_fixed" value="<?php echo esc_attr( implode( ', ', $ak_warm ) ); ?>" placeholder="z.B. 13269, 32948">
							<p class="description">Produkt-IDs von Waffen (kommagetrennt), z.B. die Kampagnenwaffen. Sie werden nach jeder Änderung vor den meistbesuchten Waffen vorgerechnet.
							<?php
							foreach ( $ak_warm as $ak_wid ) {
								echo '<br>' . (int) $ak_wid . ': ' . esc_html( get_the_title( $ak_wid ) ) . ( 'waffe' === AK_Data::role( $ak_wid ) ? ( AK_Data::options_cached( $ak_wid ) ? ' (vorgerechnet)' : ' (noch nicht vorgerechnet)' ) : ' (keine Waffe im Konfigurator, wird übersprungen)' );
							}
							?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ak_flycart_sel">CSS-Selektor schwebender Warenkorb</label></th>
						<td>
							<?php $ak_mode = get_option( 'ak_flycart_mode', 'hide' ); ?>
							<input type="text" class="regular-text code" id="ak_flycart_sel" name="ak_flycart_sel" value="<?php echo esc_attr( AK_Frontend::flycart_selector() ); ?>" placeholder="<?php echo esc_attr( AK_Frontend::FLYCART_DEFAULT ); ?>">
							<p>
								<label><input type="radio" name="ak_flycart_mode" value="hide" <?php checked( 'lift' !== $ak_mode ); ?>> ausblenden</label>
								&nbsp; <label><input type="radio" name="ak_flycart_mode" value="lift" <?php checked( 'lift' === $ak_mode ); ?>> über die Leiste schieben</label>
							</p>
							<p class="description">Nur auf der Konfigurator-Seite und nur auf dem Handy (bis <?php echo (int) AK_Frontend::BAR_MAX; ?> px), solange die feste Leiste mit Total, «Paket in den Warenkorb» und Warenkorb-Link sichtbar ist.
							Vorgabe <code><?php echo esc_html( AK_Frontend::FLYCART_DEFAULT ); ?></code> = Knopf des Plugins «WooCommerce Modal Fly Cart PRO» (aThemeArt). Mehrere Selektoren mit Komma trennen, leer = nichts anpassen. Wechselt das Plugin: im Browser Rechtsklick auf den Knopf → Untersuchen, id oder class hier eintragen.</p>
						</td>
					</tr>
					<?php // 1.0.27 (Viktor 28.12.): Abholtage für «Zurücklegen, im Laden bezahlen» (AK_Zuruecklegen). ?>
					<tr>
						<th scope="row">Zurücklegen: Abholtage</th>
						<td>
							<?php
							$ak_zur_wt = AK_Zuruecklegen::wochentage();
							foreach ( AK_Zuruecklegen::WOCHENTAGE as $ak_n => $ak_tag ) {
								echo '<label style="margin-right:1em"><input type="checkbox" name="ak_zur_wt[]" value="' . (int) $ak_n . '" ' . checked( in_array( $ak_n, $ak_zur_wt, true ), true, false ) . '> ' . esc_html( $ak_tag ) . '</label>';
							}
							$ak_zur_d = AK_Zuruecklegen::parse_daten( get_option( 'ak_zur_daten', array() ) );
							?>
							<p class="description">Jede Woche wählbar (Standard: Donnerstag, Laden 16–19 Uhr).</p>
							<p><label for="ak_zur_daten">Zusätzliche einzelne Tage (z.B. offene Samstage)</label><br>
							<textarea id="ak_zur_daten" name="ak_zur_daten" rows="4" cols="20" class="code" placeholder="2027-01-16"><?php echo esc_textarea( implode( "\n", $ak_zur_d ) ); ?></textarea></p>
							<p class="description">Ein Datum pro Zeile oder kommagetrennt, Form JJJJ-MM-TT. Ungültige Einträge werden beim Speichern verworfen.
							Leer = offene Samstage aus dem Shortcode <code>[armatum_samstage]</code> (Snippet 109<?php echo function_exists( 'armatum_samstage_liste' ) ? ', zurzeit: ' . esc_html( implode( ', ', AK_Zuruecklegen::parse_daten( (array) armatum_samstage_liste() ) ) ) : ', zurzeit nicht gefunden: dann nur die Wochentage'; ?>).
							Wählbar sind die Tage von heute + <?php echo (int) AK_Zuruecklegen::MIN_TAGE; ?> bis heute + <?php echo (int) AK_Zuruecklegen::MAX_TAGE; ?> Tage, ohne Geschlossene Tage. Zurzeit: <?php echo esc_html( implode( ', ', array_map( array( 'AK_Zuruecklegen', 'datum' ), AK_Zuruecklegen::tage( AK_Zuruecklegen::today(), $ak_zur_wt, AK_Zuruecklegen::daten(), AK_Zuruecklegen::geschlossen() ) ) ) ?: 'keiner' ); ?>.</p>
							<?php // 1.0.28 (Runde 01.01., P5, Pascal): Schliesstage, vorbelegt mit 2027-05-27. ?>
							<p><label for="ak_zur_geschlossen">Geschlossene Tage</label><br>
							<textarea id="ak_zur_geschlossen" name="ak_zur_geschlossen" rows="4" cols="20" class="code" placeholder="2027-05-27"><?php echo esc_textarea( implode( "\n", AK_Zuruecklegen::geschlossen() ) ); ?></textarea></p>
							<p class="description">An diesen Tagen kann man nicht abholen, auch wenn der Wochentag oder ein einzelner Tag oben sie erlauben würde (Feiertage, Ferien). Ein Datum pro Zeile oder kommagetrennt, Form JJJJ-MM-TT. Leer speichern = keine Schliesstage.</p>
						</td>
					</tr>
				</table>
				<h2>Kategorien zuordnen</h2>
				<p>Produkte ohne Rolle bekommen beim automatischen Einrichten Rolle und Gruppe aus ihrer Kategorie. Mehrfachauswahl mit Ctrl/Cmd. Produkte mit eingetragener Rolle bleiben unverändert.</p>
				<table class="form-table ak-catmap" role="presentation">
					<?php
					$map   = AK_Auto::cat_map();
					$terms = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => true,
							'orderby'    => 'name',
						)
					);
					$terms = is_wp_error( $terms ) ? array() : $terms;
					foreach ( AK_Auto::TARGETS as $tkey => $def ) :
						$sel = isset( $map[ $tkey ] ) ? array_map( 'intval', $map[ $tkey ] ) : array();
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $def[3] ); ?></th>
							<td>
								<select name="ak_cat[<?php echo esc_attr( $tkey ); ?>][]" multiple size="5">
									<?php foreach ( $terms as $term ) : ?>
										<option value="<?php echo (int) $term->term_id; ?>" <?php selected( in_array( (int) $term->term_id, $sel, true ) ); ?>><?php echo esc_html( $term->name . ' (' . $term->count . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button( 'Speichern' ); ?>
			</form>
			<?php if ( ! $page_id || ! get_post( $page_id ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ak_create_page">
					<?php wp_nonce_field( 'ak_create_page' ); ?>
					<p>Noch keine Seite? <?php submit_button( 'Seite anlegen', 'secondary', 'submit', false ); ?> (privat, nur für Admins sichtbar)</p>
				</form>
			<?php endif; ?>
			<hr>
			<h2>Automatisch einrichten</h2>
			<p>Geht alle Produkte mit Rolle oder in einer zugeordneten Kategorie durch: setzt fehlende Rollen aus der Kategorie und misst das Bild ein (Umriss erkennen, Länge aus Attribut «Länge [mm]» oder Feld «Länge»). Bereits eingemessene Produkte werden übersprungen.</p>
			<p>
				<button type="button" class="button ak-run" data-dry="1">Probelauf (nichts speichern)</button>
				<button type="button" class="button button-primary ak-run" data-dry="0">Einrichten</button>
				<label><input type="checkbox" class="ak-overwrite"> Bestehende Punkte überschreiben</label>
				<span class="ak-run-status"></span>
			</p>
			<table class="widefat striped ak-run-table" hidden>
				<thead><tr><th>Produkt</th><th>Rolle / Gruppe</th><th>Länge</th><th>Ergebnis</th></tr></thead>
				<tbody></tbody>
			</table>
			<?php AK_Report::render_list(); ?>
		</div>
		<?php
	}
}
