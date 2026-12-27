<?php
/**
 * Dedicated Settings Page Controller & Backwards-Compatible Facade.
 *
 * Delegates cloud transport & handshake attestation to `ShowInAI_Cloud_API_Client`,
 * summary caching & daily bot sync to `ShowInAI_Telemetry_Sync`, and page HTML
 * rendering to `includes/views/settings-page.php`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_Cloud_API_Client' ) && file_exists( __DIR__ . '/class-cloud-api-client.php' ) ) {
	require_once __DIR__ . '/class-cloud-api-client.php';
}
if ( ! class_exists( 'ShowInAI_Telemetry_Sync' ) && file_exists( __DIR__ . '/class-telemetry-sync.php' ) ) {
	require_once __DIR__ . '/class-telemetry-sync.php';
}

if ( ! class_exists( 'ShowInAI_Admin_Connect_Card' ) ) {
class ShowInAI_Admin_Connect_Card {

	const MAX_RESPONSE_BYTES      = ShowInAI_Cloud_API_Client::MAX_RESPONSE_BYTES;
	const MIN_TOKEN_LEN           = ShowInAI_Cloud_API_Client::MIN_TOKEN_LEN;
	const MAX_TOKEN_LEN           = ShowInAI_Cloud_API_Client::MAX_TOKEN_LEN;
	const DEFAULT_DASHBOARD_URL   = ShowInAI_Cloud_API_Client::DEFAULT_DASHBOARD_URL;
	const SUMMARY_CACHE_TTL       = ShowInAI_Telemetry_Sync::SUMMARY_CACHE_TTL;
	const SUMMARY_STALE_GRACE_TTL = ShowInAI_Telemetry_Sync::SUMMARY_STALE_GRACE_TTL;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_showinai_wp_save_local', array( __CLASS__, 'handle_save_local' ) );
		add_action( 'admin_post_showinai_wp_rotate_indexnow', array( __CLASS__, 'handle_rotate_indexnow' ) );
		add_action( 'admin_post_showinai_wp_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_showinai_wp_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'toplevel_page_showinai-ai-visibility', 'settings_page_showinai-ai-visibility' ), true ) ) {
			return;
		}
		$base = plugin_dir_url( dirname( __FILE__ ) );
		wp_enqueue_style(
			'showinai-admin-settings',
			$base . 'assets/css/admin-settings.css',
			array(),
			SHOWINAI_WP_VERSION
		);
	}

	public static function register_settings_page() {
		$menu_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><path fill-rule="evenodd" d="M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z" fill="black"/></svg>';
		add_menu_page(
			'ShowInAI',
			'ShowInAI',
			'manage_options',
			'showinai-ai-visibility',
			array( __CLASS__, 'render_settings_page' ),
			'data:image/svg+xml;base64,' . base64_encode( $menu_svg ),
			58
		);
	}

	public static function add_plugin_action_links( $links ) {
		$url = admin_url( 'admin.php?page=showinai-ai-visibility' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Settings</a>' );
		return $links;
	}

	private static function admin_page_url( $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => 'showinai-ai-visibility' ), $args ),
			admin_url( 'admin.php' )
		);
	}

	private static function verify_admin_post( $nonce_action ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Method not allowed.', 'showinai-ai-visibility' ), 405 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'showinai-ai-visibility' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	// --- Public Facade Delegations (preserve 100% API compatibility) ---

	public static function is_valid_token_input( $token ) {
		return ShowInAI_Cloud_API_Client::is_valid_token_input( $token );
	}

	public static function sanitize_dashboard_url( $raw_url ) {
		return ShowInAI_Cloud_API_Client::sanitize_dashboard_url( $raw_url );
	}

	public static function is_connection_attested( $conn ) {
		return ShowInAI_Cloud_API_Client::is_connection_attested( $conn );
	}

	public static function get_connected_meta() {
		return ShowInAI_Cloud_API_Client::get_connected_meta();
	}

	public static function connected_api_request( $method, $path, $payload = null, $timeout = 20 ) {
		return ShowInAI_Cloud_API_Client::connected_api_request( $method, $path, $payload, $timeout );
	}

	public static function validate_handshake_response( $data, $local_site ) {
		return ShowInAI_Cloud_API_Client::validate_handshake_response( $data, $local_site );
	}

	public static function is_disconnect_confirmed( $status_code, $raw_body ) {
		return ShowInAI_Cloud_API_Client::is_disconnect_confirmed( $status_code, $raw_body );
	}

	public static function sanitize_summary_payload( $parsed, $expected_site_id ) {
		return ShowInAI_Telemetry_Sync::sanitize_summary_payload( $parsed, $expected_site_id );
	}

	public static function cron_sync_bot_crawls() {
		ShowInAI_Telemetry_Sync::cron_sync_bot_crawls();
	}

	// --- Admin POST Action Handlers ---

	public static function handle_save_local() {
		self::verify_admin_post( 'showinai_wp_save_local' );

		$llms_on     = isset( $_POST['llmstxt_enabled'] ) ? '1' : '0';
		$indexnow_on = isset( $_POST['indexnow_enabled'] ) ? '1' : '0';
		$conn        = ShowInAI_Cloud_API_Client::get_connection();
		$plan_id     = is_array( $conn ) ? strtolower( (string) ( $conn['plan_id'] ?? '' ) ) : '';
		$is_paid     = is_array( $conn ) && '' !== $plan_id && 0 !== strpos( $plan_id, 'free' );
		$sync_on     = ( $is_paid && isset( $_POST['bot_sync_enabled'] ) ) ? '1' : '0';

		update_option( 'showinai_wp_llmstxt_enabled', $llms_on, false );
		update_option( 'showinai_wp_indexnow_enabled', $indexnow_on, false );
		update_option( 'showinai_wp_bot_sync_enabled', $sync_on, false );
		if ( class_exists( 'ShowInAI_LLMsTxt_Builder' ) ) {
			ShowInAI_LLMsTxt_Builder::invalidate_cache();
		}

		wp_safe_redirect( self::admin_page_url( array( 'tab' => 'readiness', 'updated' => '1' ) ) );
		exit;
	}

	public static function handle_rotate_indexnow() {
		self::verify_admin_post( 'showinai_wp_rotate_indexnow' );
		if ( class_exists( 'ShowInAI_IndexNow_Pinger' ) ) {
			ShowInAI_IndexNow_Pinger::rotate_key();
		}
		wp_safe_redirect( self::admin_page_url( array( 'tab' => 'readiness', 'rotated' => '1' ) ) );
		exit;
	}

	public static function handle_connect() {
		self::verify_admin_post( 'showinai_wp_connect' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in verify_admin_post().
		$raw_token = ( isset( $_POST['showinai_token'] ) && is_string( $_POST['showinai_token'] ) )
			? trim( (string) wp_unslash( $_POST['showinai_token'] ) )
			: '';
		if ( ! ShowInAI_Cloud_API_Client::is_valid_token_input( $raw_token ) ) {
			wp_safe_redirect( self::admin_page_url( array( 'connect_err' => 'invalid_token' ) ) );
			exit;
		}
		$token = $raw_token;

		$home_url = (string) home_url( '/' );
		$domain   = (string) wp_parse_url( $home_url, PHP_URL_HOST );
		$body     = array(
			'channel'         => 'wordpress',
			'domain'          => $domain,
			'site_name'       => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'primary_locale'  => str_replace( '_', '-', get_locale() ),
			'idempotency_key' => 'wp_hs_' . wp_generate_uuid4(),
		);

		$resp = ShowInAI_Cloud_API_Client::api_request( 'POST', '/v1/sites/connect', $token, wp_json_encode( $body ), 10 );
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			wp_safe_redirect( self::admin_page_url( array( 'connect_err' => 'handshake_failed' ) ) );
			exit;
		}

		$data      = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$validated = ShowInAI_Cloud_API_Client::validate_handshake_response( $data, $home_url );
		if ( null === $validated ) {
			$err_code = 'bad_response';
			if ( is_array( $data ) ) {
				if ( ! isset( $data['token_attestation'] ) || ! is_array( $data['token_attestation'] ) ) {
					$err_code = 'unattested_token';
				} elseif ( 'owner_scoped' === ( $data['token_attestation']['binding_scope'] ?? null ) ) {
					$err_code = 'owner_scoped_token';
				} elseif ( true !== ( $data['token_attestation']['verified'] ?? null ) || 'site_scoped' !== ( $data['token_attestation']['binding_scope'] ?? null ) ) {
					$err_code = 'unattested_token';
				}
			}
			wp_safe_redirect( self::admin_page_url( array( 'connect_err' => $err_code ) ) );
			exit;
		}

		$stored_token = null !== $validated['issued_token'] ? $validated['issued_token'] : $token;
		ShowInAI_Cloud_API_Client::save_connection(
			array(
				'generation'            => bin2hex( random_bytes( 16 ) ),
				'token'                 => $stored_token,
				'site_id'               => $validated['site_id'],
				'owner_id'              => $validated['owner_id'],
				'plan_id'               => $validated['plan_id'],
				'dashboard_url'         => $validated['dashboard_url'],
				'token_binding_scope'   => $validated['token_binding_scope'],
				'token_attested_at'     => $validated['token_attested_at'],
				'token_attested_origin' => $validated['token_attested_origin'],
			)
		);

		wp_safe_redirect( self::admin_page_url( array( 'connected' => '1' ) ) );
		exit;
	}

	public static function handle_disconnect() {
		self::verify_admin_post( 'showinai_wp_disconnect' );
		$conn        = ShowInAI_Cloud_API_Client::get_connection();
		$token       = is_array( $conn ) ? (string) $conn['token'] : '';
		$generation  = is_array( $conn ) ? (string) $conn['generation'] : '';
		$site_id     = is_array( $conn ) ? (string) $conn['site_id'] : '';
		$force_local = ! empty( $_POST['force_local'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' !== $token && ! $force_local ) {
			$resp = ShowInAI_Cloud_API_Client::api_request( 'POST', '/v1/disconnect', $token, '{}', 8 );
			$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			$raw  = is_wp_error( $resp ) ? '' : (string) wp_remote_retrieve_body( $resp );
			if ( ! ShowInAI_Cloud_API_Client::is_disconnect_confirmed( $code, $raw ) ) {
				wp_safe_redirect( self::admin_page_url( array( 'tab' => 'settings', 'disconnect_failed' => '1' ) ) );
				exit;
			}
		}

		if ( '' === $generation || ShowInAI_Cloud_API_Client::is_current_generation( $generation, $site_id ) ) {
			ShowInAI_Cloud_API_Client::clear_connection_and_cache();
			update_option( 'showinai_wp_bot_sync_enabled', '0', false );
		}

		wp_safe_redirect( self::admin_page_url( array( 'disconnected' => '1' ) ) );
		exit;
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$conn         = ShowInAI_Cloud_API_Client::get_connection();
		$is_connected = is_array( $conn );
		$site_id      = $is_connected ? (string) $conn['site_id'] : '';
		$site_domain  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( '' === $site_domain ) {
			$site_domain = $site_id;
		}
		$plan_id             = $is_connected ? strtolower( (string) ( $conn['plan_id'] ?? '' ) ) : '';
		$has_local_readiness = class_exists( 'ShowInAI_LLMsTxt_Builder' ) || class_exists( 'ShowInAI_IndexNow_Pinger' ) || class_exists( 'ShowInAI_Bot_Verifier' );
		$bot_rows            = class_exists( 'ShowInAI_Bot_Verifier' ) ? ShowInAI_Bot_Verifier::get_recent_stats( 7 ) : array();
		$summary             = $is_connected ? ShowInAI_Telemetry_Sync::get_connected_summary() : null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_tab      = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$allowed_tabs = $has_local_readiness ? array( 'overview', 'readiness', 'settings' ) : array( 'overview', 'settings' );
		$tab          = in_array( $raw_tab, $allowed_tabs, true ) ? $raw_tab : 'overview';

		$score_raw = ( is_array( $summary ) && isset( $summary['readiness']['score'] ) && is_numeric( $summary['readiness']['score'] ) )
			? max( 0, min( 100, (int) round( (float) $summary['readiness']['score'] ) ) )
			: null;
		$ring_circ = 276.46; // 2 * pi * 44
		$ring_off  = null !== $score_raw ? $ring_circ * ( 1 - ( $score_raw / 100 ) ) : $ring_circ;
		$ring_col  = null === $score_raw ? '#d2d2d7' : ( $score_raw >= 80 ? '#34c759' : ( $score_raw >= 50 ? '#0071e3' : '#ff9500' ) );

		$unique_bot_count = count(
			array_unique(
				array_filter(
					array_column( $bot_rows, 'bot_name' ),
					static function ( $name ) {
						return is_string( $name ) && '' !== $name;
					}
				)
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$connect_err = isset( $_GET['connect_err'] ) && is_string( $_GET['connect_err'] ) ? sanitize_key( wp_unslash( $_GET['connect_err'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$disconnect_failed = ! empty( $_GET['disconnect_failed'] );

		$view = array(
			'is_connected'        => $is_connected,
			'is_attested'         => ShowInAI_Cloud_API_Client::is_connection_attested( $conn ),
			'site_domain'         => $site_domain,
			'dash_url'            => ShowInAI_Cloud_API_Client::sanitize_dashboard_url( $is_connected ? (string) ( $conn['dashboard_url'] ?? self::DEFAULT_DASHBOARD_URL ) : self::DEFAULT_DASHBOARD_URL ),
			'billing_url'         => ShowInAI_Cloud_API_Client::DEFAULT_BILLING_URL,
			'is_free_plan'        => $is_connected && ( '' === $plan_id || 0 === strpos( $plan_id, 'free' ) ),
			'llms_on'             => '1' === (string) get_option( 'showinai_wp_llmstxt_enabled', '1' ),
			'indexnow_on'         => '1' === (string) get_option( 'showinai_wp_indexnow_enabled', '0' ),
			'bot_sync_on'         => '1' === (string) get_option( 'showinai_wp_bot_sync_enabled', '0' ),
			'has_local_readiness' => $has_local_readiness,
			'indexnow_key'        => class_exists( 'ShowInAI_IndexNow_Pinger' ) ? ShowInAI_IndexNow_Pinger::ensure_key_exists() : '',
			'bot_rows'            => $bot_rows,
			'unique_bot_count'    => $unique_bot_count,
			'summary'             => $summary,
			'tab'                 => $tab,
			'connect_err'         => $connect_err,
			'disconnect_failed'   => $disconnect_failed,
			'last_bot_sync'       => trim( (string) get_option( 'showinai_wp_last_bot_sync_at', '' ) ),
			'score_raw'           => $score_raw,
			'ring_circ'           => $ring_circ,
			'ring_off'            => $ring_off,
			'ring_col'            => $ring_col,
			'tab_urls'            => array(
				'overview'  => self::admin_page_url( array( 'tab' => 'overview' ) ),
				'readiness' => self::admin_page_url( array( 'tab' => 'readiness' ) ),
				'settings'  => self::admin_page_url( array( 'tab' => 'settings' ) ),
			),
		);

		require __DIR__ . '/views/settings-page.php';
	}
}
}
