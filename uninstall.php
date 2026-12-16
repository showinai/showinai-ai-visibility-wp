<?php
/**
 * Clean uninstall handler for ShowInAI AI Visibility & LLMs.txt Connector.
 * Drops plugin daily bot aggregate table and removes all plugin options.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$showinai_options = array(
	'showinai_wp_api_token',
	'showinai_wp_site_id',
	'showinai_wp_owner_id',
	'showinai_wp_plan_id',
	'showinai_wp_dashboard_url',
	'showinai_wp_bot_sync_enabled',
	'showinai_wp_indexnow_enabled',
	'showinai_wp_indexnow_key',
	'showinai_wp_llmstxt_enabled',
	'showinai_wp_llmstxt_cache',
	'showinai_wp_summary_cache',
	'showinai_wp_summary_cached_at',
	'showinai_wp_last_bot_sync_at',
);

foreach ( $showinai_options as $opt_name ) {
	delete_option( $opt_name );
}

$table_name = $wpdb->prefix . 'showinai_bot_daily_stats';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );
