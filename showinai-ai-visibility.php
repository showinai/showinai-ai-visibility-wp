<?php
/**
 * Plugin Name:       AI SEO, LLMs.txt, Blog to Video & Social Auto Poster — ShowInAI
 * Plugin URI:        https://www.showinai.com/features/ai-readiness-audit/
 * Description:       Free /llms.txt generator, IndexNow & AI crawler tracker, plus Gutenberg AI SEO score, blog-to-video AI, and social media auto poster.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            ShowInAI
 * Author URI:        https://www.showinai.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       showinai-ai-visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHOWINAI_WP_VERSION', '1.0.0' );
define( 'SHOWINAI_WP_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHOWINAI_WP_API_BASE', 'https://api.showinai.com' );

if ( file_exists( SHOWINAI_WP_DIR . 'flavor-config.php' ) ) {
	require_once SHOWINAI_WP_DIR . 'flavor-config.php';
}
if ( file_exists( SHOWINAI_WP_DIR . 'includes/class-llmstxt-builder.php' ) ) {
	require_once SHOWINAI_WP_DIR . 'includes/class-llmstxt-builder.php';
}
if ( file_exists( SHOWINAI_WP_DIR . 'includes/class-indexnow-pinger.php' ) ) {
	require_once SHOWINAI_WP_DIR . 'includes/class-indexnow-pinger.php';
}
if ( file_exists( SHOWINAI_WP_DIR . 'includes/class-bot-verifier.php' ) ) {
	require_once SHOWINAI_WP_DIR . 'includes/class-bot-verifier.php';
}
require_once SHOWINAI_WP_DIR . 'includes/class-admin-connect-card.php';
require_once SHOWINAI_WP_DIR . 'includes/class-editor-studio-sidebar.php';

/**
 * Per-site activation helper: create lightweight daily bot aggregate table and refresh rewrite rules.
 * Zero outbound network requests are executed on activation.
 */
function showinai_wp_activate_single_site( $is_switched = false ) {
	if ( class_exists( 'ShowInAI_Bot_Verifier' ) ) {
		ShowInAI_Bot_Verifier::create_table();
	}
	if ( class_exists( 'ShowInAI_LLMsTxt_Builder' ) ) {
		ShowInAI_LLMsTxt_Builder::register_rewrite_rules();
		ShowInAI_LLMsTxt_Builder::invalidate_cache();
	}
	if ( class_exists( 'ShowInAI_IndexNow_Pinger' ) ) {
		ShowInAI_IndexNow_Pinger::ensure_key_exists();
		ShowInAI_IndexNow_Pinger::register_rewrite_rules();
	}
	if ( $is_switched ) {
		delete_option( 'rewrite_rules' );
	} else {
		flush_rewrite_rules();
	}

	if ( class_exists( 'ShowInAI_Bot_Verifier' ) && ! wp_next_scheduled( 'showinai_wp_daily_maintenance' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'showinai_wp_daily_maintenance' );
	}
}

/**
 * Activation hook: supports both single-site and multisite network activation.
 */
function showinai_wp_activate( $network_wide = false ) {
	if ( function_exists( 'is_multisite' ) && is_multisite() && $network_wide ) {
		$query_args = array(
			'fields' => 'ids',
			'number' => 0,
		);
		if ( function_exists( 'get_current_network_id' ) ) {
			$query_args['network_id'] = get_current_network_id();
		}
		$site_ids = get_sites( $query_args );
		foreach ( $site_ids as $blog_id ) {
			switch_to_blog( (int) $blog_id );
			showinai_wp_activate_single_site( true );
			restore_current_blog();
		}
		return;
	}
	showinai_wp_activate_single_site( false );
}
register_activation_hook( __FILE__, 'showinai_wp_activate' );

/**
 * Initialize newly created multisite blogs when the plugin is network-activated.
 */
function showinai_wp_on_initialize_site( $new_site ) {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
		return;
	}
	$blog_id = is_object( $new_site ) && isset( $new_site->blog_id ) ? (int) $new_site->blog_id : (int) $new_site;
	if ( $blog_id <= 0 ) {
		return;
	}
	switch_to_blog( $blog_id );
	showinai_wp_activate_single_site( true );
	restore_current_blog();
}
add_action( 'wp_initialize_site', 'showinai_wp_on_initialize_site', 900 );

/**
 * Per-site deactivation helper: unschedule cron and refresh rewrite rules.
 */
function showinai_wp_deactivate_single_site( $is_switched = false ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'showinai_wp_daily_maintenance' );
		wp_clear_scheduled_hook( 'showinai_wp_indexnow_ping' );
	} else {
		$ts = wp_next_scheduled( 'showinai_wp_daily_maintenance' );
		if ( $ts ) {
			wp_unschedule_event( $ts, 'showinai_wp_daily_maintenance' );
		}
	}
	if ( $is_switched ) {
		delete_option( 'rewrite_rules' );
	} else {
		flush_rewrite_rules();
	}
}

/**
 * Deactivation hook: supports both single-site and multisite network deactivation.
 */
function showinai_wp_deactivate( $network_wide = false ) {
	if ( function_exists( 'is_multisite' ) && is_multisite() && $network_wide ) {
		$query_args = array(
			'fields' => 'ids',
			'number' => 0,
		);
		if ( function_exists( 'get_current_network_id' ) ) {
			$query_args['network_id'] = get_current_network_id();
		}
		$site_ids = get_sites( $query_args );
		foreach ( $site_ids as $blog_id ) {
			switch_to_blog( (int) $blog_id );
			showinai_wp_deactivate_single_site( true );
			restore_current_blog();
		}
		return;
	}
	showinai_wp_deactivate_single_site( false );
}
register_deactivation_hook( __FILE__, 'showinai_wp_deactivate' );

/**
 * Bootstrap all plugin modules.
 * Strict privacy invariant: zero outbound HTTP calls to *.showinai.com unless explicitly connected by admin.
 */
function showinai_wp_bootstrap() {
	if ( class_exists( 'ShowInAI_LLMsTxt_Builder' ) ) {
		ShowInAI_LLMsTxt_Builder::init();
	}
	if ( class_exists( 'ShowInAI_IndexNow_Pinger' ) ) {
		ShowInAI_IndexNow_Pinger::init();
	}
	if ( class_exists( 'ShowInAI_Bot_Verifier' ) ) {
		ShowInAI_Bot_Verifier::init();
		add_action( 'showinai_wp_daily_maintenance', array( 'ShowInAI_Bot_Verifier', 'prune_old_rows' ) );
		add_action( 'showinai_wp_daily_maintenance', array( 'ShowInAI_Admin_Connect_Card', 'cron_sync_bot_crawls' ) );
	}
	ShowInAI_Admin_Connect_Card::init();
	ShowInAI_Editor_Studio_Sidebar::init();

	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'ShowInAI_Admin_Connect_Card', 'add_plugin_action_links' ) );
}
add_action( 'plugins_loaded', 'showinai_wp_bootstrap' );
