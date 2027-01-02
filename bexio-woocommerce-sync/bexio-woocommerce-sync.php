<?php
/**
 * Plugin Name:       bexio WooCommerce Sync
 * Description:       Überträgt Artikel und Bestellungen inkl. Besteller (Kontakt) von WooCommerce nach bexio übernimmt täglich den Lagerstatus und stündlich den Zahlungs-/Erledigt-Status aus bexio.
 * Version:           1.16.16
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * Text Domain:       bexio-woo-sync
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'BWS_VERSION', '1.16.16' );
define( 'BWS_FILE', __FILE__ );
define( 'BWS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BWS_LOG_SOURCE', 'bexio-sync' );
define( 'BWS_AS_GROUP', 'bexio-sync' );

require_once BWS_DIR . 'includes/class-bws-util.php';
require_once BWS_DIR . 'includes/class-bws-exception.php';
require_once BWS_DIR . 'includes/class-bws-retry.php';
require_once BWS_DIR . 'includes/class-bws-settings.php';
require_once BWS_DIR . 'includes/class-bws-client.php';
require_once BWS_DIR . 'includes/class-bws-lookup.php';
require_once BWS_DIR . 'includes/class-bws-product-sync.php';
require_once BWS_DIR . 'includes/class-bws-copy-prices.php';
require_once BWS_DIR . 'includes/class-bws-contact-sync.php';
require_once BWS_DIR . 'includes/class-bws-order-sync.php';
require_once BWS_DIR . 'includes/class-bws-stock-import.php';
require_once BWS_DIR . 'includes/class-bws-backfill.php';
require_once BWS_DIR . 'includes/class-bws-status-import.php';
require_once BWS_DIR . 'includes/class-bws-order-events.php';
require_once BWS_DIR . 'includes/class-bws-health.php';
require_once BWS_DIR . 'includes/class-bws-twint.php';
require_once BWS_DIR . 'includes/class-bws-invoice.php';
require_once BWS_DIR . 'includes/class-bws-twint-booking.php';
require_once BWS_DIR . 'includes/class-bws-sales.php';
require_once BWS_DIR . 'includes/class-bws-article-price.php';
require_once BWS_DIR . 'includes/class-bws-purchase-orders.php';
require_once BWS_DIR . 'includes/class-bws-admin.php';

// High-Performance Order Storage (HPOS) kompatibel.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BWS_FILE, true );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'bws_import_stock' );
			as_unschedule_all_actions( 'bws_import_stock_step' );
			as_unschedule_all_actions( 'bws_import_order_status' );
			as_unschedule_all_actions( 'bws_payment_reminder' );
			as_unschedule_all_actions( 'bws_health_check' );
			as_unschedule_all_actions( 'bws_twint_payout_mail' );
			as_unschedule_all_actions( 'bws_sales_import' );
			as_unschedule_all_actions( 'bws_sales_import_step' );
		}
		delete_option( 'bws_stock_import_scheduled' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>bexio WooCommerce Sync benötigt ein aktives WooCommerce.</p></div>';
				}
			);
			return;
		}

		// Einmalige Anpassungen beim Update.
		$installed = (string) get_option( 'bws_version', '' );
		if ( $installed !== BWS_VERSION ) {
			// Vor 1.13.2 gab es kein bws_version – bestehende Installation an den gespeicherten Einstellungen erkennen.
			$upgrade = '' === $installed ? false !== get_option( BWS_Settings::OPTION ) : version_compare( $installed, '1.13.2', '<' );
			if ( $upgrade ) {
				// Pascal 30.11.2026: Warn-Mail nicht mehr nötig, das Team prüft das Ergebnis selbst.
				BWS_Settings::save( array( 'health_mail' => 'no' ) );
			}
			// Pascal 02.01.2027: «Bestellungen sollen immer nach Bexio übertragen werden» – auch «In Wartestellung»
			// (Banküberweisung, später Barzahlung), in bexio nie als bezahlt.
			BWS_Order_Sync::upgrade_on_hold( $installed );
			BWS_Sales::install();
			update_option( 'bws_version', BWS_VERSION, false );
		}

		BWS_Product_Sync::init();
		BWS_Copy_Prices::init();
		BWS_Order_Sync::init();
		BWS_Stock_Import::init();
		BWS_Backfill::init();
		BWS_Status_Import::init();
		BWS_Order_Events::init();
		BWS_Health::init();
		BWS_Invoice::init();
		BWS_Twint_Booking::init();
		BWS_Sales::init();
		BWS_Article_Price::init();
		BWS_Purchase_Orders::init();
		BWS_Twint::init_cron();

		if ( is_admin() ) {
			BWS_Admin::init();
			BWS_Twint::init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once BWS_DIR . 'includes/class-bws-cli.php';
			WP_CLI::add_command( 'bexio', 'BWS_CLI' );
		}
	}
);

/**
 * Schreibt einen Eintrag ins WooCommerce-Log (WooCommerce > Status > Logs, Quelle "bexio-sync").
 *
 * @param string $level   debug|info|notice|warning|error.
 * @param string $message Nachricht.
 */
function bws_log( $level, $message ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->log( $level, $message, array( 'source' => BWS_LOG_SOURCE ) );
	}
}
