<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'bws_settings' );
delete_option( 'bws_stock_import_last' );
delete_option( 'bws_stock_import_tight' );
delete_option( 'bws_article_group_codes' );
delete_option( 'bws_article_group_map' );
delete_transient( 'bws_learned_article_groups' );
delete_option( 'bws_stock_import_scheduled' );
delete_option( 'bws_customer_reminder_since' );
foreach ( array( 'bws_twint_bank_account_id', 'bws_twint_fee_account_id', 'bws_twint_fees_since', 'bws_twint_fees_booked', 'bws_twint_fees_error' ) as $opt ) {
	delete_option( $opt );
}
delete_transient( 'bws_lookup_bank_accounts' );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bws\\_lock\\_%'" );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'bws_import_stock' );
}
foreach ( array( 'me', 'taxes', 'pre_taxes', 'countries', 'currencies', 'units', 'stocks', 'stock_places', 'accounts', 'contact_groups', 'languages', 'article_groups' ) as $key ) {
	delete_transient( 'bws_lookup_' . $key );
}
// Verknüpfungen (_bws_article_id, _bws_order_id, _bws_contact_id) bleiben bewusst erhalten,
// damit bei einer Neuinstallation keine Duplikate in bexio entstehen.
