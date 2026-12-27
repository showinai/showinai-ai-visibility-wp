<?php
/**
 * Plugin Name:       AI SEO, LLMs.txt, Blog to Video & Social Auto Poster — ShowInAI
 * Plugin URI:        https://www.showinai.com/features/ai-readiness-audit/
 * Description:       Free /llms.txt generator, IndexNow & AI crawler stats, plus AI SEO score, blog-to-video AI, and social media auto poster inside WordPress.
 * Version:           1.0.1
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

$showinai_flavor_dir      = plugin_dir_path( __FILE__ );
$showinai_flavor_basename = plugin_basename( __FILE__ );

if ( ! defined( 'SHOWINAI_WP_VERSION' ) ) {
	define( 'SHOWINAI_WP_VERSION', '1.0.1' );
}
if ( ! defined( 'SHOWINAI_WP_DIR' ) ) {
	define( 'SHOWINAI_WP_DIR', $showinai_flavor_dir );
}
if ( ! defined( 'SHOWINAI_WP_API_BASE' ) ) {
	define( 'SHOWINAI_WP_API_BASE', 'https://api.showinai.com' );
}

if ( ! isset( $GLOBALS['showinai_wp_loaded_flavors'] ) || ! is_array( $GLOBALS['showinai_wp_loaded_flavors'] ) ) {
	$GLOBALS['showinai_wp_loaded_flavors'] = array();
}
$GLOBALS['showinai_wp_loaded_flavors'][ $showinai_flavor_basename ] = $showinai_flavor_dir;

if ( file_exists( $showinai_flavor_dir . 'flavor-config.php' ) ) {
	require $showinai_flavor_dir . 'flavor-config.php';
}
if ( ! class_exists( 'ShowInAI_LLMsTxt_Builder' ) && file_exists( $showinai_flavor_dir . 'includes/class-llmstxt-builder.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-llmstxt-builder.php';
}
if ( ! class_exists( 'ShowInAI_IndexNow_Pinger' ) && file_exists( $showinai_flavor_dir . 'includes/class-indexnow-pinger.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-indexnow-pinger.php';
}
if ( ! class_exists( 'ShowInAI_Bot_Verifier' ) && file_exists( $showinai_flavor_dir . 'includes/class-bot-verifier.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-bot-verifier.php';
}
if ( ! class_exists( 'ShowInAI_Cloud_API_Client' ) && file_exists( $showinai_flavor_dir . 'includes/class-cloud-api-client.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-cloud-api-client.php';
}
if ( ! class_exists( 'ShowInAI_Telemetry_Sync' ) && file_exists( $showinai_flavor_dir . 'includes/class-telemetry-sync.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-telemetry-sync.php';
}
if ( ! class_exists( 'ShowInAI_Admin_Connect_Card' ) && file_exists( $showinai_flavor_dir . 'includes/class-admin-connect-card.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-admin-connect-card.php';
}
if ( ! class_exists( 'ShowInAI_Editor_Studio_Sidebar' ) && file_exists( $showinai_flavor_dir . 'includes/class-editor-studio-sidebar.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-editor-studio-sidebar.php';
}
if ( ! class_exists( 'ShowInAI_Onsite_Fix_Drafter' ) && file_exists( $showinai_flavor_dir . 'includes/class-onsite-fix-drafter.php' ) ) {
	require_once $showinai_flavor_dir . 'includes/class-onsite-fix-drafter.php';
}

if ( ! function_exists( 'showinai_wp_has_other_active_flavor' ) ) {
	/**
	 * Checks whether another ShowInAI WordPress flavor plugin is still active on this site.
	 */
	function showinai_wp_has_other_active_flavor( $current_basename = '' ) {
		$current_slug = '' !== $current_basename ? dirname( (string) $current_basename ) : '';
		$active       = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
		if ( ! is_array( $active ) ) {
			$active = array();
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network_active = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network_active ) ) {
				$active = array_merge( $active, array_keys( $network_active ) );
			}
		}
		if ( isset( $GLOBALS['showinai_wp_loaded_flavors'] ) && is_array( $GLOBALS['showinai_wp_loaded_flavors'] ) ) {
			foreach ( array_keys( $GLOBALS['showinai_wp_loaded_flavors'] ) as $loaded_file ) {
				if ( '' !== $current_basename && $loaded_file === $current_basename ) {
					continue;
				}
				if ( dirname( (string) $loaded_file ) !== $current_slug ) {
					return true;
				}
			}
		}
		foreach ( $active as $plugin_file ) {
			if ( ! is_string( $plugin_file ) || '' === $plugin_file ) {
				continue;
			}
			if ( '' !== $current_basename && $plugin_file === $current_basename ) {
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

if ( ! function_exists( 'showinai_wp_activate_single_site' ) ) {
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
}

if ( ! function_exists( 'showinai_wp_activate' ) ) {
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
}
register_activation_hook( __FILE__, 'showinai_wp_activate' );

if ( ! function_exists( 'showinai_wp_on_initialize_site' ) ) {
	/**
	 * Initialize newly created multisite blogs when any ShowInAI flavor plugin is network-activated.
	 */
	function showinai_wp_on_initialize_site( $new_site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$is_network_active = false;
		if ( isset( $GLOBALS['showinai_wp_loaded_flavors'] ) && is_array( $GLOBALS['showinai_wp_loaded_flavors'] ) ) {
			foreach ( array_keys( $GLOBALS['showinai_wp_loaded_flavors'] ) as $loaded_basename ) {
				if ( is_plugin_active_for_network( $loaded_basename ) ) {
					$is_network_active = true;
					break;
				}
			}
		}
		if ( ! $is_network_active ) {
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
}

if ( ! function_exists( 'showinai_wp_deactivate_single_site' ) ) {
	/**
	 * Per-site deactivation helper: unschedule shared cron only if no sibling flavor remains active.
	 */
	function showinai_wp_deactivate_single_site( $is_switched = false, $current_basename = '' ) {
		if ( ! showinai_wp_has_other_active_flavor( $current_basename ) ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( 'showinai_wp_daily_maintenance' );
				wp_clear_scheduled_hook( 'showinai_wp_indexnow_ping' );
			} else {
				$ts = wp_next_scheduled( 'showinai_wp_daily_maintenance' );
				if ( $ts ) {
					wp_unschedule_event( $ts, 'showinai_wp_daily_maintenance' );
				}
			}
		}
		if ( $is_switched ) {
			delete_option( 'rewrite_rules' );
		} else {
			flush_rewrite_rules();
		}
	}
}

if ( ! function_exists( 'showinai_wp_deactivate' ) ) {
	/**
	 * Deactivation hook: supports both single-site and multisite network deactivation.
	 */
	function showinai_wp_deactivate( $network_wide = false ) {
		$current_basename = '';
		if ( function_exists( 'current_filter' ) ) {
			$filter = (string) current_filter();
			if ( 0 === strpos( $filter, 'deactivate_' ) ) {
				$current_basename = substr( $filter, strlen( 'deactivate_' ) );
			}
		}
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
				showinai_wp_deactivate_single_site( true, $current_basename );
				restore_current_blog();
			}
			return;
		}
		showinai_wp_deactivate_single_site( false, $current_basename );
	}
}
register_deactivation_hook( __FILE__, 'showinai_wp_deactivate' );

if ( ! function_exists( 'showinai_wp_bootstrap' ) ) {
	/**
	 * Bootstrap all plugin modules.
	 * Shared singletons boot once while newly loaded optional modules still initialize cleanly.
	 * Strict privacy invariant: zero outbound HTTP calls to *.showinai.com unless explicitly connected by admin.
	 */
	function showinai_wp_bootstrap() {
		static $booted         = false;
		static $inited_modules = array();

		if ( empty( $inited_modules['llmstxt'] ) && class_exists( 'ShowInAI_LLMsTxt_Builder' ) ) {
			ShowInAI_LLMsTxt_Builder::init();
			$inited_modules['llmstxt'] = true;
		}
		if ( empty( $inited_modules['indexnow'] ) && class_exists( 'ShowInAI_IndexNow_Pinger' ) ) {
			ShowInAI_IndexNow_Pinger::init();
			$inited_modules['indexnow'] = true;
		}
		if ( empty( $inited_modules['bot_verifier'] ) && class_exists( 'ShowInAI_Bot_Verifier' ) ) {
			ShowInAI_Bot_Verifier::init();
			add_action( 'showinai_wp_daily_maintenance', array( 'ShowInAI_Bot_Verifier', 'prune_old_rows' ) );
			add_action( 'showinai_wp_daily_maintenance', array( 'ShowInAI_Admin_Connect_Card', 'cron_sync_bot_crawls' ) );
			$inited_modules['bot_verifier'] = true;
		}

		if ( ! $booted ) {
			if ( class_exists( 'ShowInAI_Admin_Connect_Card' ) ) {
				ShowInAI_Admin_Connect_Card::init();
			}
			if ( class_exists( 'ShowInAI_Editor_Studio_Sidebar' ) ) {
				ShowInAI_Editor_Studio_Sidebar::init();
			}
			if ( class_exists( 'ShowInAI_Onsite_Fix_Drafter' ) ) {
				ShowInAI_Onsite_Fix_Drafter::init();
			}
			$booted = true;
		}

		if ( ! isset( $GLOBALS['showinai_wp_action_links_added'] ) || ! is_array( $GLOBALS['showinai_wp_action_links_added'] ) ) {
			$GLOBALS['showinai_wp_action_links_added'] = array();
		}
		if ( isset( $GLOBALS['showinai_wp_loaded_flavors'] ) && is_array( $GLOBALS['showinai_wp_loaded_flavors'] ) ) {
			foreach ( array_keys( $GLOBALS['showinai_wp_loaded_flavors'] ) as $loaded_basename ) {
				if ( empty( $GLOBALS['showinai_wp_action_links_added'][ $loaded_basename ] ) ) {
					add_filter( 'plugin_action_links_' . $loaded_basename, array( 'ShowInAI_Admin_Connect_Card', 'add_plugin_action_links' ) );
					$GLOBALS['showinai_wp_action_links_added'][ $loaded_basename ] = true;
				}
			}
		}
	}
	add_action( 'plugins_loaded', 'showinai_wp_bootstrap' );
}
