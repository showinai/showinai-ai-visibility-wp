<?php
/**
 * Plugin Name:       ShowInAI AI Visibility & LLMs.txt Connector
 * Plugin URI:        https://www.showinai.com/features/ai-readiness-audit/
 * Description:       Auto-generate /llms.txt (respecting Yoast, Rank Math, AIOSEO, and SEOPress noindex rules), push IndexNow updates, verify AI search crawlers via official CIDR ranges, and optionally connect to ShowInAI.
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

require_once SHOWINAI_WP_DIR . 'includes/class-llmstxt-builder.php';
require_once SHOWINAI_WP_DIR . 'includes/class-indexnow-pinger.php';
require_once SHOWINAI_WP_DIR . 'includes/class-bot-verifier.php';
require_once SHOWINAI_WP_DIR . 'includes/class-admin-connect-card.php';

/**
 * Activation hook: create lightweight daily bot aggregate table and flush rewrite rules.
 * Zero outbound network requests are executed on activation.
 */
function showinai_wp_activate() {
	ShowInAI_Bot_Verifier::create_table();
	ShowInAI_LLMsTxt_Builder::register_rewrite_rules();
	ShowInAI_IndexNow_Pinger::ensure_key_exists();
	ShowInAI_IndexNow_Pinger::register_rewrite_rules();
	flush_rewrite_rules();

	if ( ! wp_next_scheduled( 'showinai_wp_daily_maintenance' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'showinai_wp_daily_maintenance' );
	}
}
register_activation_hook( __FILE__, 'showinai_wp_activate' );

/**
 * Deactivation hook: unschedule cron and flush rewrite rules.
 */
function showinai_wp_deactivate() {
	$ts = wp_next_scheduled( 'showinai_wp_daily_maintenance' );
	if ( $ts ) {
		wp_unschedule_event( $ts, 'showinai_wp_daily_maintenance' );
	}
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'showinai_wp_deactivate' );

/**
 * Bootstrap all plugin modules.
 * Strict privacy invariant: zero outbound HTTP calls to *.showinai.com unless explicitly connected by admin.
 */
function showinai_wp_bootstrap() {
	ShowInAI_LLMsTxt_Builder::init();
	ShowInAI_IndexNow_Pinger::init();
	ShowInAI_Bot_Verifier::init();
	ShowInAI_Admin_Connect_Card::init();

	add_action( 'showinai_wp_daily_maintenance', array( 'ShowInAI_Bot_Verifier', 'prune_old_rows' ) );
	add_action( 'showinai_wp_daily_maintenance', array( 'ShowInAI_Admin_Connect_Card', 'cron_sync_bot_crawls' ) );
}
add_action( 'plugins_loaded', 'showinai_wp_bootstrap' );
