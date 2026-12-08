<?php
/**
 * Uninstall handler for Indian Stock Market Live Dashboard.
 *
 * @package ISM_Dashboard
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$ismd_delete_data = get_option( 'ismd_delete_data_on_uninstall', 'no' );

if ( 'yes' !== $ismd_delete_data ) {
	return;
}

global $wpdb;

$tables = array(
	$wpdb->prefix . 'ism_exchanges',
	$wpdb->prefix . 'ism_stocks',
	$wpdb->prefix . 'ism_quotes',
	$wpdb->prefix . 'ism_history',
	$wpdb->prefix . 'ism_fundamentals',
	$wpdb->prefix . 'ism_announcements',
	$wpdb->prefix . 'ism_news',
	$wpdb->prefix . 'ism_watchlists',
	$wpdb->prefix . 'ism_alerts',
	$wpdb->prefix . 'ism_signals',
	$wpdb->prefix . 'ism_sync_log',
);

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

$options = array(
	'ismd_settings',
	'ismd_db_version',
	'ismd_last_quotes_sync',
	'ismd_last_history_sync',
	'ismd_last_news_sync',
	'ismd_provider_health',
	'ismd_delete_data_on_uninstall',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// Remove user watchlist preferences stored in user meta.
delete_metadata( 'user', 0, 'ismd_custom_screens', '', true );

wp_clear_scheduled_hook( 'ismd_quotes_sync' );
wp_clear_scheduled_hook( 'ismd_history_sync' );
wp_clear_scheduled_hook( 'ismd_news_sync' );
