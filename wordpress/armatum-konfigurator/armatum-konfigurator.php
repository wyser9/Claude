<?php
/**
 * Plugin Name: Armatum Konfigurator
 * Description: Waffen-Konfigurator für WooCommerce: Kunde wählt Optik, Montage, Magnifier und Zubehör (Schalldämpfer, Frontgriff, Laser, Lampe, Zweibein, Schulterstütze, Pistolengriff), sieht eine Vorschau und legt das Paket (jede Komponente als eigene Position) in den Warenkorb. Montage im Paket gratis.
 * Version: 1.0.28
 * Author: Armatum GmbH
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: armatum-konfigurator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AK_VERSION', '1.0.28' );
define( 'AK_FILE', __FILE__ );
define( 'AK_DIR', plugin_dir_path( __FILE__ ) );
define( 'AK_URL', plugin_dir_url( __FILE__ ) );

require_once AK_DIR . 'includes/class-ak-herkunft.php'; // 1.0.28 (Ivo 31.12.): Herkunftsprüfung der schreibenden Endpunkte
require_once AK_DIR . 'includes/class-ak-data.php';
require_once AK_DIR . 'includes/class-ak-erwerb.php';
require_once AK_DIR . 'includes/class-ak-eigene-waffe.php';
require_once AK_DIR . 'includes/class-ak-technik.php'; // 1.0.28 (Nachauftrag 4): Hinweis Rückstossverstärker // 1.0.28 (Viktor 30.12.): «Ich habe die Waffe schon»
require_once AK_DIR . 'includes/class-ak-admin.php';
require_once AK_DIR . 'includes/class-ak-frontend.php';
require_once AK_DIR . 'includes/class-ak-cart.php';
require_once AK_DIR . 'includes/class-ak-merkliste.php';
require_once AK_DIR . 'includes/class-ak-mail.php';
require_once AK_DIR . 'includes/class-ak-anfrage.php';
require_once AK_DIR . 'includes/class-ak-zuruecklegen.php'; // 1.0.27 (Pascal 28.12., Julia 28.12.)
require_once AK_DIR . 'includes/class-ak-settings.php';
require_once AK_DIR . 'includes/class-ak-auto.php';
require_once AK_DIR . 'includes/class-ak-report.php';
require_once AK_DIR . 'includes/class-ak-rest.php';
require_once AK_DIR . 'includes/class-ak-export.php'; // 1.0.28 (Viktor 02.01.2027): Nacht-Export
require_once AK_DIR . 'includes/class-ak-review.php';

// 1.0.22 (Ivo B2): Beim Deaktivieren den Speicher der Waffenauswahl ungültig machen. Was sich ändert, solange das Plugin
// aus ist, zählt niemand mit; nach dem Aktivieren wird die Auswahl darum neu gerechnet statt bis zu 1 h alt gezeigt.
register_deactivation_hook(
	__FILE__,
	function () {
		update_option( 'ak_picker_gen', (int) get_option( 'ak_picker_gen', 0 ) + 1, false );
		wp_clear_scheduled_hook( 'ak_nacht_export' );        // 1.0.28: Nacht-Export
		wp_clear_scheduled_hook( 'ak_nacht_export_etappe' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		AK_Data::cache_hooks();
		AK_Admin::init();
		AK_Frontend::init();
		AK_Cart::init();
		AK_Merkliste::init();
		AK_Mail::init();
		AK_Anfrage::init();
		AK_Zuruecklegen::init();
		AK_Settings::init();
		AK_Auto::init();
		AK_Report::init();
		AK_Rest::init();
		AK_Export::init();
		AK_Review::init();
	}
);
