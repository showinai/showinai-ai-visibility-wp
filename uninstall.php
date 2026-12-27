<?php
/**
 * Clean uninstall handler for AI SEO, LLMs.txt, Blog to Video & Social Auto Poster — ShowInAI.
 * Drops plugin daily bot aggregate table and removes all plugin options.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'showinai_wp_uninstall_has_other_active_flavor' ) ) {
	function showinai_wp_uninstall_has_other_active_flavor() {
		$current_plugin = is_string( WP_UNINSTALL_PLUGIN ) ? WP_UNINSTALL_PLUGIN : '';
		$current_slug   = '' !== $current_plugin ? dirname( $current_plugin ) : '';
		$active         = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
		if ( ! is_array( $active ) ) {
			$active = array();
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network_active = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network_active ) ) {
				$active = array_merge( $active, array_keys( $network_active ) );
			}
		}
		foreach ( $active as $plugin_file ) {
			if ( ! is_string( $plugin_file ) || '' === $plugin_file ) {
				continue;
			}
			if ( '' !== $current_plugin && $plugin_file === $current_plugin ) {
				continue;
			}
			$slug = dirname( $plugin_file );
			if ( '.' === $slug || '' === $slug || $slug === $current_slug ) {
				continue;
			}
			if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]*$/i', $slug ) ) {
				continue;
			}
			if ( 0 === strpos( $slug, 'showinai-' ) ) {
				return true;
			}
			if ( defined( 'WP_PLUGIN_DIR' ) ) {
				$sibling_dir = rtrim( WP_PLUGIN_DIR, '/\\' ) . '/' . $slug;
				if (
					file_exists( $sibling_dir . '/flavor-config.php' ) &&
					file_exists( $sibling_dir . '/includes/class-admin-connect-card.php' )
				) {
					return true;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'showinai_wp_uninstall_single_site' ) ) {
	function showinai_wp_uninstall_single_site() {
		if ( showinai_wp_uninstall_has_other_active_flavor() ) {
			return;
		}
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
