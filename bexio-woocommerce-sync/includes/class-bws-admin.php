<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin-Oberfläche: Einstellungsseite, Bestell-Metabox und Bestell-Aktionen.
 */
class BWS_Admin {

	const PAGE = 'bws-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_bws_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_bws_tool', array( __CLASS__, 'handle_tool' ) );

		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_bws_send_to_bexio', array( __CLASS__, 'order_action_send' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'order_meta_box' ) );

		// Sammelaktion in der Bestellübersicht (klassisch und HPOS).
		foreach ( array( 'bulk_actions-edit-shop_order', 'bulk_actions-woocommerce_page_wc-orders' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'bulk_actions' ) );
		}
		foreach ( array( 'handle_bulk_actions-edit-shop_order', 'handle_bulk_actions-woocommerce_page_wc-orders' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		}

		add_filter( 'plugin_action_links_' . plugin_basename( BWS_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'bexio Sync', 'bexio Sync', 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">Einstellungen</a>' );
		return $links;
	}

	/* ------------------------------------------------------------------ */
	/* Einstellungsseite                                                   */
	/* ------------------------------------------------------------------ */

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s         = BWS_Settings::all();
		$connected = false;
		$error     = '';
		$me        = null;

		if ( BWS_Settings::get( 'api_token' ) ) {
			try {
				$me        = BWS_Client::instance()->get( '3.0/users/me' );
				$connected = true;
			} catch ( BWS_Exception $e ) {
				$error = $e->getMessage();
			}
		}

		$lists = array();
		if ( $connected ) {
			$map = array(
				'units'          => array( 'BWS_Lookup', 'units' ),
				'taxes'          => array( 'BWS_Lookup', 'taxes' ),
				'stocks'         => array( 'BWS_Lookup', 'stocks' ),
				'stock_places'   => array( 'BWS_Lookup', 'stock_places' ),
				'accounts'       => array( 'BWS_Lookup', 'accounts' ),
				'pre_taxes'      => array( 'BWS_Lookup', 'pre_taxes' ),
				'contact_groups' => array( 'BWS_Lookup', 'contact_groups' ),
				'languages'      => array( 'BWS_Lookup', 'languages' ),
			);
			foreach ( $map as $key => $callback ) {
				try {
					$lists[ $key ] = call_user_func( $callback );
				} catch ( BWS_Exception $e ) {
					$lists[ $key ] = array();
					bws_log( 'warning', 'Stammdaten ' . $key . ' konnten nicht geladen werden: ' . $e->getMessage() );
				}
			}
		}

		$msg = isset( $_GET['bws_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['bws_msg'] ) ) : '';
		?>
		<div class="wrap">
			<h1>bexio WooCommerce Sync</h1>

			<?php if ( $msg ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>

			<?php if ( $connected ) : ?>
				<div class="notice notice-success inline"><p>Verbunden mit bexio als <strong><?php echo esc_html( trim( ( $me['firstname'] ?? '' ) . ' ' . ( $me['lastname'] ?? '' ) ) . ' (' . ( $me['email'] ?? '' ) . ')' ); ?></strong>.</p></div>
			<?php elseif ( $error ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $error ); ?></p></div>
			<?php else : ?>
				<div class="notice notice-warning inline"><p>Bitte API-Token hinterlegen. Erstellen unter bexio &rarr; Einstellungen &rarr; Sicherheit &rarr; API-Tokens (Personal Access Token).</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bws_save">
				<?php wp_nonce_field( 'bws_save' ); ?>

				<h2>Verbindung</h2>
				<table class="form-table">
					<tr>
						<th><label for="bws_api_token">API-Token</label></th>
						<td>
							<?php if ( defined( 'BEXIO_API_TOKEN' ) && BEXIO_API_TOKEN ) : ?>
								<em>Wird über die Konstante <code>BEXIO_API_TOKEN</code> in wp-config.php gesetzt.</em>
							<?php else : ?>
								<input type="password" id="bws_api_token" name="api_token" class="large-text" autocomplete="new-password" data-lpignore="true" data-1p-ignore readonly onfocus="this.removeAttribute('readonly');" placeholder="<?php echo $s['api_token'] ? '•••••••• (gespeichert – leer lassen, um beizubehalten)' : ''; ?>">
								<p class="description">Ein neuer Token wird vor dem Speichern bei bexio geprüft. Funktioniert er nicht, bleibt der bisherige Token aktiv.</p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2>Synchronisation</h2>
				<table class="form-table">
					<?php
					self::checkbox( 'sync_products', 'Artikel übertragen', 'Produkte und Varianten werden bei jeder Änderung als bexio-Artikel angelegt/aktualisiert (Zuordnung über SKU = Artikel-Nr.).', $s );
					self::checkbox( 'sync_orders', 'Bestellungen übertragen', 'Bestellungen werden inkl. Besteller als Auftrag in bexio angelegt.', $s );
					self::checkbox( 'status_from_bexio', 'Bestellstatus aus bexio', 'Stündlich prüfen: Rechnung zum Auftrag bezahlt &rarr; Bestellung „In Bearbeitung“ (bezahlt); Rechnung bezahlt und Auftrag „Erledigt“ &rarr; „Abgeschlossen“. Der Kunde erhält dabei die üblichen WooCommerce-E-Mails.', $s );
					self::checkbox( 'tracking_to_bexio', 'Sendungsnummer nach bexio', 'Wird mit „Armatum Post Label“ ein Label erstellt (nicht im Testmodus), steht die Sendungsnummer mit Tracking-Link als interner Kommentar im bexio-Auftrag.', $s );
					self::checkbox( 'health_mail', 'Warn-Mail bei Problemen', 'Die Prüfung läuft täglich um ' . BWS_Health::CHECK_TIME . ' Uhr immer. Mit Haken geht bei Befund zusätzlich eine E-Mail an „Hinweise an“, sonst ist das Ergebnis über REST bws/v1/health abrufbar. Geprüft werden: fehlgeschlagene Hintergrundaufgaben, Lager- oder Statusabgleich nicht gelaufen, Bestellungen ohne bexio-Auftrag, Produkte mit Übertragungsfehler.', $s );
					self::checkbox( 'twint_payout_mail', 'TWINT-Gutschrift per Mail', 'Am Morgen jedes Gutschriftstags (' . BWS_Twint::MAIL_TIME . ' Uhr) eine Mail mit den Bestellungen, der Kommission und dem Netto-Betrag der TWINT-Sammelgutschrift – ohne Login im TWINT-Portal. Details unter WooCommerce &rarr; TWINT-Abrechnung.', $s );
					self::checkbox( 'twint_invoice', 'TWINT: Rechnung automatisch', 'Bei mit TWINT bezahlten Bestellungen wird in bexio aus dem Auftrag sofort die Rechnung erstellt und ausgestellt. Gilt für Bestellungen, die ab dem Einschalten übertragen werden.', $s );
					self::checkbox( 'twint_payment', 'TWINT: Zahlung automatisch verbuchen', 'Nach dem Ausstellen der TWINT-Rechnung wird der Bestellbetrag als Zahlung auf das bexio-Bankkonto mit «TWINT» im Namen verbucht (Rechnung &rarr; Bezahlt). Gebucht wird nur, wenn die Rechnung offen ist und der Restbetrag zum Bestellbetrag passt; sonst Notiz an der Bestellung und Befund in der täglichen Prüfung. Die Bankgutschrift von TWINT weist du in bexio dem TWINT-Konto zu.', $s );
					self::checkbox( 'twint_fees', 'TWINT: Kommission buchen', 'Täglich um ' . BWS_Twint_Booking::FEES_TIME . ' Uhr: pro TWINT-Gutschrift eine Buchung Kommission an TWINT-Konto, Betrag aus dem Protokoll des TWINT-Plugins. Nur mit fest gesetztem Aufwandkonto (REST bws/v1/twint-payments fee_account_id), sonst bleibt es aus.', $s );
					self::checkbox( 'cancel_to_bexio', 'Storno melden', 'Wird eine übertragene Bestellung im Shop storniert, erhält der bexio-Auftrag einen Kommentar und du eine E-Mail, den Auftrag in bexio zu stornieren (die bexio-Schnittstelle kann Aufträge nicht selbst stornieren).', $s );
					self::checkbox( 'refund_to_bexio', 'Rückerstattung melden', 'Wird für eine übertragene Bestellung im Shop eine Rückerstattung erfasst (ganz oder teilweise, z. B. über TWINT), erhält der bexio-Auftrag einen Kommentar mit Betrag und Grund und du eine E-Mail, in bexio zu stornieren bzw. eine Gutschrift zu erstellen.', $s );
					?>
					<tr>
						<th><label for="bws_customer_reminder_days">Kunde an Zahlung erinnern nach</label></th>
						<td>
							<input type="number" min="0" max="365" id="bws_customer_reminder_days" name="customer_reminder_days" value="<?php echo (int) $s['customer_reminder_days']; ?>" class="small-text"> Tagen
							<p class="description">Täglich um <?php echo esc_html( BWS_Order_Events::REMINDER_TIME ); ?> Uhr: Kunden mit Banküberweisung, deren Bestellung nach dieser Frist noch „Wartend“ ist, erhalten einmal eine freundliche Erinnerung mit den Bankdaten (aus WooCommerce &rarr; Zahlungen &rarr; Direkte Banküberweisung). Gilt für Bestellungen ab dem Einschalten. 0 = aus.</p>
						</td>
					</tr>
					<tr>
						<th><label for="bws_payment_reminder_days">Unbezahlte Vorkasse melden nach</label></th>
						<td>
							<input type="number" min="0" max="365" id="bws_payment_reminder_days" name="payment_reminder_days" value="<?php echo (int) $s['payment_reminder_days']; ?>" class="small-text"> Tagen
							<p class="description">Täglich um <?php echo esc_html( BWS_Order_Events::REMINDER_TIME ); ?> Uhr: Sammel-E-Mail mit Banküberweisungs-Bestellungen, die nach dieser Frist noch „Wartend“ sind (jede nur einmal). 0 = aus.</p>
						</td>
					</tr>
					<tr>
						<th><label for="bws_notify_email">Hinweise an</label></th>
						<td>
							<input type="email" id="bws_notify_email" name="notify_email" value="<?php echo esc_attr( $s['notify_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
							<p class="description">E-Mail für Zahlungs-, Storno- und Rückerstattungs-Hinweise. Leer = Admin-E-Mail der Website.</p>
						</td>
					</tr>
					<?php
					self::checkbox( 'auto_article_group', 'Warengruppe wie Kategorie', 'Neue bexio-Artikel erhalten die Warengruppe mit dem gleichen Namen wie ihre Produktkategorie (genaueste Kategorie, Munition: Hauptgruppe). Hersteller- und Aktionskategorien zählen nicht. Eine Zuordnung unten in der Tabelle geht vor.', $s );
					self::checkbox( 'description_bullets', 'Beschreibung als Stichpunkte', 'Die bexio-Produktbeschreibung enthält die wichtigsten Fakten als Aufzählung (Merkmale wie Hersteller, Kaliber, Packungsgrösse sowie die Aufzählungspunkte der Shop-Beschreibung) statt Fliesstext.', $s );
					self::checkbox( 'new_article_stock', 'Neue Artikel als Lagerartikel', 'Neu in bexio angelegte Artikel erhalten „Ist ein Produkt mit Lager“ (Bestand/Mindestbestand 0, Lagerort und Lagerplatz aus den Zuordnungen unten). Bestehende Artikel bleiben unverändert.', $s );
					self::checkbox( 'sku_fallback', 'Ohne SKU übertragen', 'Produkte ohne SKU erhalten in bexio die Artikel-Nr. "WC-&lt;ID&gt;".', $s );
					self::checkbox( 'update_contacts', 'Bestehende Kontakte aktualisieren', 'Adressdaten bereits vorhandener bexio-Kontakte mit den Angaben der Bestellung überschreiben.', $s );
					?>
					<tr>
						<th><label for="bws_stock_mode">Lagerbestand</label></th>
						<td>
							<select id="bws_stock_mode" name="stock_mode">
								<option value="from_bexio" <?php selected( BWS_Settings::stock_mode(), 'from_bexio' ); ?>>bexio führt das Lager – täglich Lagerstatus aus bexio übernehmen</option>
								<option value="to_bexio" <?php selected( BWS_Settings::stock_mode(), 'to_bexio' ); ?>>WooCommerce führt das Lager – Bestand an bexio senden (nur ohne Lagerbuchungen in bexio)</option>
								<option value="off" <?php selected( BWS_Settings::stock_mode(), 'off' ); ?>>Kein Lagerabgleich</option>
							</select>
							<p class="description">bexio führt: Für jeden bexio-Lagerartikel mit passender SKU im Shop wird bei Bestand &gt; 0 „Vorrätig“, bei Bestand &lt;= 0 „Lieferrückstand“ gesetzt. Artikel, die es im Shop nicht gibt, werden ignoriert.</p>
						</td>
					</tr>
					<tr>
						<th><label for="bws_stock_field">Lagerfeld</label></th>
						<td>
							<select id="bws_stock_field" name="stock_field">
								<option value="stock_nr" <?php selected( $s['stock_field'], 'stock_nr' ); ?>>Lagerbestand (physisch)</option>
								<option value="stock_available_nr" <?php selected( $s['stock_field'], 'stock_available_nr' ); ?>>Verfügbarer Bestand (abzüglich reserviert)</option>
							</select>
							<p class="description">Welcher bexio-Bestand für Lagerimport und Lagerprüfung gilt. «Verfügbar» zieht die in bexio-Aufträgen reservierten Stück ab.</p>
						</td>
					</tr>
					<tr>
						<th><label for="bws_stock_import_time">Lagerimport täglich um</label></th>
						<td>
							<input type="time" id="bws_stock_import_time" name="stock_import_time" value="<?php echo esc_attr( BWS_Stock_Import::normalize_time( $s['stock_import_time'] ) ); ?>">
							<?php
							$last = get_option( BWS_Stock_Import::OPTION_LAST );
							$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( BWS_Stock_Import::HOOK, array(), BWS_AS_GROUP ) : false;
							?>
							<p class="description">
								<?php if ( is_int( $next ) ) : ?>
									Nächster Lauf: <?php echo esc_html( wp_date( 'd.m.Y H:i', $next ) ); ?>.
								<?php endif; ?>
								<?php if ( is_array( get_option( BWS_Stock_Import::OPTION_STATE ) ) ) : ?>
									Import läuft gerade in Etappen …
								<?php endif; ?>
								<?php if ( is_array( $last ) && ! empty( $last['error'] ) ) : ?>
									Letzter Lauf <?php echo esc_html( wp_date( 'd.m.Y H:i', $last['time'] ) ); ?> fehlgeschlagen: <?php echo esc_html( $last['error'] ); ?>
								<?php elseif ( is_array( $last ) ) : ?>
									Letzter Lauf <?php echo esc_html( wp_date( 'd.m.Y H:i', $last['time'] ) ); ?>: <?php echo (int) $last['instock']; ?> auf Vorrätig, <?php echo (int) $last['backorder']; ?> auf Lieferrückstand, <?php echo (int) $last['unchanged']; ?> unverändert, <?php echo (int) $last['not_found']; ?> nicht im Shop, <?php echo (int) ( $last['serial'] ?? 0 ); ?> Waffen über Seriennummern, <?php echo (int) $last['errors']; ?> Fehler.
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<tr>
						<th>Bestellungen übertragen bei Status</th>
						<td>
							<?php foreach ( wc_get_order_statuses() as $key => $label ) : $key = substr( $key, 3 ); ?>
								<label style="display:inline-block;margin-right:16px"><input type="checkbox" name="order_statuses[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['order_statuses'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th><label for="bws_price_mode">Preise in Aufträgen</label></th>
						<td>
							<select id="bws_price_mode" name="price_mode">
								<option value="gross" <?php selected( $s['price_mode'], 'gross' ); ?>>Brutto (inkl. MWST)</option>
								<option value="net" <?php selected( $s['price_mode'], 'net' ); ?>>Netto (exkl. MWST)</option>
							</select>
							<p class="description">Empfehlung für Schweizer B2C-Shops: Brutto. Die Beträge werden aus der Bestellung exakt übernommen.</p>
						</td>
					</tr>
					<tr>
						<th><label for="bws_order_title_prefix">Auftragstitel</label></th>
						<td><input type="text" id="bws_order_title_prefix" name="order_title_prefix" value="<?php echo esc_attr( $s['order_title_prefix'] ); ?>" class="regular-text"> <code>#&lt;Bestellnummer&gt;</code>
							<p class="description">Leer lassen, damit der Auftrag nur die Bestellnummer als Titel erhält. Vor dem Anlegen prüft das Plugin, ob in bexio schon ein Auftrag mit dieser Nummer im Titel existiert, und verknüpft dann nur.</p></td>
					</tr>
					<tr>
						<th><label for="bws_special_order_note">Hinweis Waffe auf Kundenbestellung</label></th>
						<td><textarea id="bws_special_order_note" name="special_order_note" rows="3" class="large-text"><?php echo esc_textarea( $s['special_order_note'] ); ?></textarea>
							<p class="description">Erscheint als Textposition unter den Positionen des bexio-Auftrags, wenn eine Waffe (Erwerbsbedingung WES, Ausnahmebewilligung, Vertrag/Strafregister) beim Bestellen nicht an Lager war. Nicht bei Lagerwaffen, Munition und Occasionen. Der Fusstext der bexio-Vorlage bleibt unverändert. Leer = kein Hinweis.</p></td>
					</tr>
					<tr>
						<th>Verkaufsdaten</th>
						<td><label><input type="checkbox" name="sales_import" value="yes" <?php checked( $s['sales_import'], 'yes' ); ?>> Jede Nacht (02:30) Rechnungen und Aufträge mit Positionen sowie den Lager-Tagesstand aus bexio holen</label>
							<br><label>ab Belegdatum <input type="date" name="sales_since" value="<?php echo esc_attr( $s['sales_since'] ); ?>"></label>
							<label style="margin-left:1em"><input type="checkbox" name="sales_offers" value="yes" <?php checked( $s['sales_offers'], 'yes' ); ?>> Angebote mitnehmen</label>
							<?php
							$bws_sales_last = get_option( BWS_Sales::OPTION_LAST );
							if ( is_array( $bws_sales_last ) && ! empty( $bws_sales_last['time'] ) ) {
								echo '<br><span class="description">' . esc_html( sprintf( 'Letzter Lauf: %s%s', wp_date( 'd.m.Y H:i', $bws_sales_last['time'] ), ! empty( $bws_sales_last['error'] ) ? ' – Fehler: ' . $bws_sales_last['error'] : sprintf( ' – %d Dokumente aktualisiert', $bws_sales_last['updated'] ?? 0 ) ) ) . '</span>';
							}
							if ( is_array( $bws_sales_last ) && ! empty( $bws_sales_last['missing_scopes'] ) ) {
								echo '<br><strong style="color:#b32d2e">' . esc_html( 'Dem bexio-Token fehlt die Berechtigung: ' . implode( ', ', $bws_sales_last['missing_scopes'] ) ) . '</strong>';
							}
							?>
							<p class="description">Nur lesend, in bexio wird nichts verändert. Kundenadressen werden nicht gespeichert, nur die Kontaktnummer. Abruf für Administratoren über REST <code>bws/v1/sales</code>, <code>bws/v1/stock</code> und <code>bws/v1/sales/status</code>. Benötigte Token-Berechtigungen: kb_invoice_show, kb_order_show, contact_show, article_show (für Angebote kb_offer_show).</p></td>
					</tr>
				</table>

				<h2>bexio-Zuordnungen</h2>
				<?php if ( ! $connected ) : ?>
					<p>Nach dem Speichern eines gültigen Tokens können hier Einheit, Lager, Konten usw. gewählt werden.</p>
				<?php else : ?>
					<table class="form-table">
						<?php
						self::select( 'unit_id', 'Einheit', $lists['units'], 'name', $s, 'Einheit für Artikel und Positionen (z.B. "Stk.").' );
						self::select( 'stock_id', 'Lager', $lists['stocks'], 'name', $s, 'Lagerort für Lagerartikel.' );
						self::select( 'stock_place_id', 'Lagerplatz', $lists['stock_places'], 'name', $s );
						self::select( 'account_id', 'Ertragskonto', $lists['accounts'], array( 'account_no', 'name' ), $s, 'Leer = Standard-Ertragskonto aus bexio.' );
						self::select( 'expense_account_id', 'Aufwandkonto (neue Artikel)', $lists['accounts'], array( 'account_no', 'name' ), $s, 'Leer = automatisch Konto 4200 (Einkauf Handelsware).' );
						?>
						<tr>
							<th>Kategorien mit Seriennummern</th>
							<td>
								<?php
								$serial_ids = BWS_Stock_Import::serial_category_ids();
								$top        = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false ) );
								foreach ( is_array( $top ) ? $top : array() as $cat ) :
									?>
									<label style="display:inline-block;margin-right:16px"><input type="checkbox" name="serial_categories[]" value="<?php echo (int) $cat->term_id; ?>" <?php checked( in_array( (int) $cat->term_id, $serial_ids, true ) ); ?>> <?php echo esc_html( $cat->name ); ?></label>
								<?php endforeach; ?>
								<p class="description">Für Produkte dieser Kategorien (inkl. Unterkategorien, z. B. „Waffenzubehör > Lampen / Laser“) zählt der Lagerimport den Bestand der bexio-Kopien mit, deren „Produktcode Lieferant“ die Artikelnummer des Hauptartikels trägt (z. B. Kopie „096-77116“ → Hauptartikel „19442“). Ohne Auswahl: automatisch Waffen, Waffenzubehör und Laser. Der Bestand in bexio wird nicht verändert.</p>
							</td>
						</tr>
						<?php
						self::checkbox( 'serial_to_order', 'Seriennummer in den Auftrag', 'Wird eine Waffe dieser Kategorien bestellt und ist eine Kopie mit Seriennummer an Lager, kommt diese Kopie (älteste zuerst, live in bexio geprüft) in den bexio-Auftrag statt des Hauptartikels – mit „Seriennummer: …“ im Positionstext. Bereits anderen Bestellungen zugeordnete Kopien werden übersprungen. Nichts an Lager → wie bisher der Hauptartikel.', $s );
						self::select( 'tax_expense_id', 'MWST Vorsteuer (neue Artikel)', $lists['pre_taxes'], array( 'name', 'value' ), $s, 'Leer = automatisch VM81 (Mat/DL 8.1 %).' );
						self::select( 'default_tax_id', 'Fallback-MWST', $lists['taxes'], array( 'name', 'value' ), $s, 'Wird verwendet, wenn zu einem Woo-Steuersatz keine bexio-Steuer mit gleichem Satz gefunden wird. Normalerweise leer lassen.' );
						self::select( 'contact_group_id', 'Kontaktgruppe für neue Kunden', $lists['contact_groups'], 'name', $s );
						self::select( 'language_id', 'Sprache', $lists['languages'], 'name', $s );
						?>
						<tr>
							<th><label for="bws_user_id">bexio Benutzer-ID</label></th>
							<td><input type="number" id="bws_user_id" name="user_id" value="<?php echo esc_attr( $s['user_id'] ); ?>" class="small-text"> <span class="description">Leer = Inhaber des API-Tokens (ID <?php echo (int) ( $me['id'] ?? 0 ); ?>).</span></td>
						</tr>
					</table>
				<?php endif; ?>

				<h2>Artikelgruppen</h2>
				<p>bexio-Artikelgruppe je Hauptkategorie. Die Gruppen zuerst in bexio anlegen und hier deren ID eintragen. Unterkategorien übernehmen die Gruppe ihrer Hauptkategorie. Leer = keine Gruppe (z. B. für „Hersteller“ oder „Sale“).</p>
				<table class="form-table">
					<?php
					$top_cats = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'parent'     => 0,
							'hide_empty' => false,
						)
					);
					$groups   = (array) $s['category_groups'];
					foreach ( is_array( $top_cats ) ? $top_cats : array() as $cat ) :
						?>
						<tr>
							<th><label for="bws_cat_<?php echo (int) $cat->term_id; ?>"><?php echo esc_html( $cat->name ); ?></label></th>
							<td><input type="number" min="1" id="bws_cat_<?php echo (int) $cat->term_id; ?>" name="category_groups[<?php echo (int) $cat->term_id; ?>]" value="<?php echo esc_attr( $groups[ $cat->term_id ] ?? '' ); ?>" class="small-text"> <span class="description">bexio Artikelgruppen-ID</span></td>
						</tr>
					<?php endforeach; ?>
				</table>

				<?php submit_button( 'Einstellungen speichern' ); ?>
			</form>

			<?php if ( $connected ) : ?>
				<h2>Werkzeuge</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="bws_tool">
					<?php wp_nonce_field( 'bws_tool' ); ?>
					<button class="button button-primary" name="tool" value="sync_all_products">Alle Artikel jetzt an bexio übertragen</button>
					<?php if ( 'from_bexio' === BWS_Settings::stock_mode() ) : ?>
						<button class="button" name="tool" value="import_stock">Lagerstatus jetzt aus bexio holen</button>
					<?php endif; ?>
					<?php if ( BWS_Status_Import::active() ) : ?>
						<button class="button" name="tool" value="import_status">Bestellstatus jetzt aus bexio holen</button>
					<?php endif; ?>
					<button class="button" name="tool" value="import_sales">Verkaufsdaten jetzt aus bexio holen</button>
					<button class="button" name="tool" value="health">Jetzt prüfen (Warn-Mail)</button>
					<button class="button" name="tool" value="backfill">Bestehende Artikel nachrüsten (Lager, Aufwandkonto, Vorsteuer)</button>
					<button class="button" name="tool" value="flush_cache">bexio-Stammdaten neu laden</button>
				</form>
				<?php
				$hl = get_option( BWS_Health::OPTION );
				if ( is_array( $hl ) ) :
					?>
					<p class="description">Letzte Prüfung (<?php echo esc_html( wp_date( 'd.m.Y H:i', $hl['time'] ) ); ?>): <?php echo $hl['findings'] ? esc_html( count( $hl['findings'] ) . ' Hinweis(e) – ' . implode( ' | ', $hl['findings'] ) ) : 'alles in Ordnung'; ?></p>
					<?php
				endif;
				$st = get_option( BWS_Status_Import::OPTION_LAST );
				if ( is_array( $st ) ) :
					?>
					<p class="description">Letzter Statusabgleich (<?php echo esc_html( wp_date( 'd.m.Y H:i', $st['time'] ) ); ?>):
						<?php echo isset( $st['error'] ) ? esc_html( 'Fehler – ' . $st['error'] ) : esc_html( sprintf( '%d offene Bestellungen geprüft, %d bezahlt, %d abgeschlossen, %d Fehler.', $st['checked'], $st['paid'], $st['completed'], $st['errors'] ) ); ?>
					</p>
					<?php
				endif;
				$bf = get_option( BWS_Backfill::OPT_STATUS );
				if ( is_array( $bf ) ) :
					?>
					<p class="description">Nachrüsten: <?php echo esc_html( 'done' === $bf['state'] ? 'abgeschlossen' : ( 'scanning' === $bf['state'] ? 'liest Artikel …' : 'läuft …' ) ); ?>
						<?php if ( isset( $bf['todo'] ) ) : ?>
							– <?php echo (int) $bf['done']; ?> von <?php echo (int) $bf['todo']; ?> Artikeln aktualisiert, <?php echo (int) $bf['errors']; ?> Fehler (Stand <?php echo esc_html( wp_date( 'd.m.Y H:i', $bf['time'] ) ); ?>).
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<p class="description">Die Übertragung läuft im Hintergrund (WooCommerce &rarr; Status &rarr; Geplante Aktionen, Gruppe "bexio-sync"). Protokoll: WooCommerce &rarr; Status &rarr; Logs, Quelle "bexio-sync".</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function checkbox( $key, $label, $description, array $s ) {
		?>
		<tr>
			<th><?php echo esc_html( $label ); ?></th>
			<td>
				<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="yes" <?php checked( 'yes', $s[ $key ] ); ?>> <?php echo wp_kses_post( $description ); ?></label>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param string       $key         Einstellung.
	 * @param string       $label       Beschriftung.
	 * @param array        $items       bexio-Liste.
	 * @param string|array $label_field Feld(er) für die Anzeige.
	 * @param array        $s           Einstellungen.
	 * @param string       $description Hilfetext.
	 */
	private static function select( $key, $label, array $items, $label_field, array $s, $description = '' ) {
		?>
		<tr>
			<th><label for="bws_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="bws_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>">
					<option value="">— keine Auswahl —</option>
					<?php foreach ( $items as $item ) : ?>
						<?php
						if ( ! isset( $item['id'] ) ) {
							continue;
						}
						$text = array();
						foreach ( (array) $label_field as $field ) {
							if ( isset( $item[ $field ] ) && '' !== (string) $item[ $field ] ) {
								$text[] = 'value' === $field ? $item[ $field ] . ' %' : $item[ $field ];
							}
						}
						?>
						<option value="<?php echo (int) $item['id']; ?>" <?php selected( (string) $s[ $key ], (string) $item['id'] ); ?>><?php echo esc_html( implode( ' – ', $text ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function handle_save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'bws_save' );

		$values = array();
		foreach ( array( 'sync_products', 'sync_orders', 'status_from_bexio', 'tracking_to_bexio', 'cancel_to_bexio', 'refund_to_bexio', 'serial_to_order', 'health_mail', 'twint_payout_mail', 'twint_invoice', 'twint_payment', 'twint_fees', 'sku_fallback', 'update_contacts', 'new_article_stock', 'description_bullets', 'sales_import', 'sales_offers', 'auto_article_group' ) as $key ) {
			$values[ $key ] = isset( $_POST[ $key ] ) ? 'yes' : 'no';
		}
		$token        = isset( $_POST['api_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_token'] ) ) ) : '';
		$token_notice = '';
		if ( '' !== $token && BWS_Settings::get( 'api_token' ) !== $token ) {
			$token_notice = self::check_token( $token );
			if ( '' === $token_notice ) {
				$values['api_token'] = $token;
				BWS_Lookup::flush();
			}
		}
		$values['stock_mode']         = ( isset( $_POST['stock_mode'] ) && in_array( $_POST['stock_mode'], array( 'from_bexio', 'to_bexio', 'off' ), true ) ) ? sanitize_key( $_POST['stock_mode'] ) : 'from_bexio';
		$values['stock_import_time']  = BWS_Stock_Import::normalize_time( isset( $_POST['stock_import_time'] ) ? sanitize_text_field( wp_unslash( $_POST['stock_import_time'] ) ) : '' );
		$values['stock_field']        = ( isset( $_POST['stock_field'] ) && 'stock_available_nr' === $_POST['stock_field'] ) ? 'stock_available_nr' : 'stock_nr';
		$values['order_statuses']     = isset( $_POST['order_statuses'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['order_statuses'] ) ) : array();
		$values['price_mode']         = ( isset( $_POST['price_mode'] ) && 'net' === $_POST['price_mode'] ) ? 'net' : 'gross';
		$values['customer_reminder_days'] = isset( $_POST['customer_reminder_days'] ) ? min( 365, absint( $_POST['customer_reminder_days'] ) ) : 0;
		$values['payment_reminder_days'] = isset( $_POST['payment_reminder_days'] ) ? min( 365, absint( $_POST['payment_reminder_days'] ) ) : 0;
		$values['notify_email']          = isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '';
		$values['order_title_prefix'] = isset( $_POST['order_title_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['order_title_prefix'] ) ) : '';
		$values['special_order_note'] = isset( $_POST['special_order_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['special_order_note'] ) ) : '';
		$since                        = isset( $_POST['sales_since'] ) ? sanitize_text_field( wp_unslash( $_POST['sales_since'] ) ) : '';
		$values['sales_since']        = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ? $since : '2024-01-01';

		$values['serial_categories'] = isset( $_POST['serial_categories'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['serial_categories'] ) ) ) ) : array();
		$values['category_groups'] = array();
		if ( isset( $_POST['category_groups'] ) && is_array( $_POST['category_groups'] ) ) {
			foreach ( wp_unslash( $_POST['category_groups'] ) as $term_id => $group_id ) {
				if ( absint( $term_id ) && absint( $group_id ) ) {
					$values['category_groups'][ absint( $term_id ) ] = absint( $group_id );
				}
			}
		}

		foreach ( array( 'user_id', 'unit_id', 'stock_id', 'stock_place_id', 'account_id', 'expense_account_id', 'tax_expense_id', 'default_tax_id', 'contact_group_id', 'language_id' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$raw            = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
				$values[ $key ] = '' === $raw ? '' : (string) absint( $raw );
			}
		}

		BWS_Settings::save( $values );
		BWS_Stock_Import::ensure_schedule();
		BWS_Sales::ensure_schedule();
		BWS_Status_Import::ensure_schedule();
		BWS_Order_Events::ensure_schedule();
		BWS_Health::ensure_schedule();
		BWS_Twint::ensure_schedule();
		BWS_Twint_Booking::ensure_schedule();
		self::redirect( 'Einstellungen gespeichert.' . ( $token_notice ? ' ' . $token_notice : '' ) );
	}

	/**
	 * Prüft einen neu eingegebenen API-Token, bevor er den gespeicherten ersetzt.
	 * Schützt vor Browser-Autofill (z. B. WordPress-Passwort im Token-Feld) und Tippfehlern.
	 *
	 * @param string $token Neuer Token.
	 * @return string Leer, wenn der Token übernommen werden darf, sonst ein Hinweis.
	 */
	public static function check_token( $token ) {
		$keep = BWS_Settings::get( 'api_token' ) ? ' Der bisherige Token bleibt aktiv.' : '';
		if ( strlen( $token ) < 40 || preg_match( '/\s/', $token ) ) {
			return 'Der eingegebene API-Token wurde NICHT übernommen: Das ist kein bexio-Token (zu kurz, evtl. vom Browser automatisch ausgefüllt).' . $keep;
		}
		try {
			( new BWS_Client( $token ) )->get( '3.0/users/me' );
		} catch ( BWS_Exception $e ) {
			if ( in_array( $e->getCode(), array( 401, 403 ), true ) ) {
				return 'Der eingegebene API-Token wurde NICHT übernommen: bexio lehnt ihn ab (' . $e->getCode() . ').' . $keep;
			}
			// bexio nicht erreichbar o. ä.: Token trotzdem übernehmen, die Verbindungsanzeige zeigt den Fehler.
		}
		return '';
	}

	public static function handle_tool() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'bws_tool' );
		$tool = isset( $_POST['tool'] ) ? sanitize_key( $_POST['tool'] ) : '';

		if ( 'sync_all_products' === $tool ) {
			as_enqueue_async_action( 'bws_bulk_sync_products', array( 1 ), BWS_AS_GROUP );
			self::redirect( 'Übertragung aller Artikel wurde im Hintergrund gestartet.' );
		}
		if ( 'backfill' === $tool ) {
			BWS_Backfill::start();
			self::redirect( 'Nachrüsten der bestehenden Artikel wurde im Hintergrund gestartet.' );
		}
		if ( 'import_stock' === $tool ) {
			as_enqueue_async_action( BWS_Stock_Import::HOOK, array(), BWS_AS_GROUP );
			self::redirect( 'Lagerimport aus bexio wurde im Hintergrund gestartet.' );
		}
		if ( 'import_status' === $tool ) {
			as_enqueue_async_action( BWS_Status_Import::HOOK, array(), BWS_AS_GROUP );
			self::redirect( 'Statusabgleich aus bexio wurde im Hintergrund gestartet.' );
		}
		if ( 'health' === $tool ) {
			$found = BWS_Health::run();
			self::redirect( $found ? sprintf( 'Prüfung: %d Hinweis(e) gefunden, E-Mail an %s gesendet.', count( $found ), BWS_Order_Events::notify_email() ) : 'Prüfung: alles in Ordnung.' );
		}
		if ( 'import_sales' === $tool ) {
			BWS_Sales::start();
			self::redirect( BWS_Sales::active() ? 'Verkaufsdaten und Lager-Tagesstand werden im Hintergrund aus bexio geholt.' : 'Verkaufsdaten sind ausgeschaltet.' );
		}
		if ( 'flush_cache' === $tool ) {
			BWS_Lookup::flush();
			self::redirect( 'bexio-Stammdaten werden neu geladen.' );
		}
		self::redirect( '' );
	}

	private static function redirect( $message ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'bws_msg' => rawurlencode( $message ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Bestellungen                                                        */
	/* ------------------------------------------------------------------ */

	public static function order_actions( $actions, $order = null ) {
		if ( ! $order instanceof WC_Order || ! $order->get_meta( BWS_Order_Sync::META_ORDER_ID ) ) {
			$actions['bws_send_to_bexio'] = 'An bexio übertragen';
		}
		return $actions;
	}

	public static function order_action_send( WC_Order $order ) {
		try {
			BWS_Order_Sync::sync( $order );
		} catch ( BWS_Exception $e ) {
			bws_log( 'error', sprintf( 'Bestellung #%s: %s', $order->get_order_number(), $e->getMessage() ) );
			$order->update_meta_data( BWS_Order_Sync::META_ERROR, $e->getMessage() );
			$order->add_order_note( 'bexio-Übertragung fehlgeschlagen: ' . $e->getMessage() );
			$order->save();
		}
	}

	public static function bulk_actions( $actions ) {
		$actions['bws_send_to_bexio'] = 'An bexio übertragen';
		return $actions;
	}

	public static function handle_bulk_action( $redirect, $action, $ids ) {
		if ( 'bws_send_to_bexio' !== $action ) {
			return $redirect;
		}
		foreach ( (array) $ids as $id ) {
			BWS_Order_Sync::enqueue( (int) $id );
		}
		return $redirect;
	}

	public static function order_meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'bws-order', 'bexio', array( __CLASS__, 'render_order_meta_box' ), $screen, 'side', 'default' );
	}

	public static function render_order_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$id    = (int) $order->get_meta( BWS_Order_Sync::META_ORDER_ID );
		$nr    = $order->get_meta( BWS_Order_Sync::META_ORDER_NR );
		$error = $order->get_meta( BWS_Order_Sync::META_ERROR );

		if ( $id ) {
			printf(
				'<p>Auftrag <strong>%s</strong><br><a href="%s" target="_blank" rel="noopener">In bexio öffnen</a></p>',
				esc_html( $nr ? $nr : $id ),
				esc_url( 'https://office.bexio.com/index.php/kb_order/show/id/' . $id )
			);
		} else {
			echo '<p>Noch nicht übertragen. Aktion „An bexio übertragen“ wählen, um manuell zu senden.</p>';
		}
		if ( $error ) {
			echo '<p style="color:#b32d2e">Letzter Fehler: ' . esc_html( $error ) . '</p>';
		}
	}
}
