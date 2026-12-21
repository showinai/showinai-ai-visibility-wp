<?php
/**
 * Clean uninstall handler for ShowInAI AI Visibility & LLMs.txt Connector.
 * Drops plugin daily bot aggregate table and removes all plugin options.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function showinai_wp_uninstall_single_site() {
	global $wpdb;

	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'showinai_wp_daily_maintenance' );
		wp_clear_scheduled_hook( 'showinai_wp_indexnow_ping' );
	}

	// Delete tracked IndexNow cooldown transients via delete_transient() so external object caches
	// (Redis, Memcached, APCu) are also purged rather than only wp_options rows.
	$tracked_transients = get_option( 'showinai_wp_indexnow_transients', array() );
	if ( is_array( $tracked_transients ) && function_exists( 'delete_transient' ) ) {
		foreach ( array_keys( $tracked_transients ) as $transient_key ) {
			if ( is_string( $transient_key ) && 1 === preg_match( '/^showinai_(?:inow|indexnow)_[a-zA-Z0-9_-]{1,64}$/', $transient_key ) ) {
				delete_transient( $transient_key );
			}
		}
	}

	$showinai_options = array(
		'showinai_wp_connection',
		'showinai_wp_api_token',
		'showinai_wp_site_id',
		'showinai_wp_owner_id',
		'showinai_wp_plan_id',
		'showinai_wp_dashboard_url',
		'showinai_wp_bot_sync_enabled',
		'showinai_wp_indexnow_enabled',
		'showinai_wp_indexnow_key',
		'showinai_wp_indexnow_transients',
		'showinai_wp_llmstxt_enabled',
		'showinai_wp_llmstxt_cache',
		'showinai_wp_summary_cache',
		'showinai_wp_summary_cached_at',
		'showinai_wp_last_bot_sync_at',
	);

	foreach ( $showinai_options as $opt_name ) {
		delete_option( $opt_name );
	}

	// Purge plugin-owned IndexNow cooldown transients for this blog.
	$like_inow        = $wpdb->esc_like( '_transient_showinai_inow_' ) . '%';
	$like_inow_to     = $wpdb->esc_like( '_transient_timeout_showinai_inow_' ) . '%';
	$like_indexnow    = $wpdb->esc_like( '_transient_showinai_indexnow_' ) . '%';
	$like_indexnow_to = $wpdb->esc_like( '_transient_timeout_showinai_indexnow_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$like_inow,
			$like_inow_to,
			$like_indexnow,
			$like_indexnow_to
		)
	);

	$table_name = $wpdb->prefix . 'showinai_bot_daily_stats';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );
}

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	$showinai_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $showinai_site_ids as $showinai_blog_id ) {
		switch_to_blog( (int) $showinai_blog_id );
		showinai_wp_uninstall_single_site();
		restore_current_blog();
	}
} else {
	showinai_wp_uninstall_single_site();
}
