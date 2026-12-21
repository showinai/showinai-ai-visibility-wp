<?php
/**
 * Dedicated Settings Page & Optional ShowInAI Cloud Connector.
 *
 * Privacy & UX Invariants:
 * - Zero global WordPress Admin Notice spam;
 * - Zero outbound HTTP calls to *.showinai.com until the administrator explicitly submits a token and clicks Connect;
 * - Stores only a single-site-scoped, revocable integration token in wp_options (never third-party upstream secrets);
 * - Enforces wp_verify_nonce and manage_options capability on all form actions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShowInAI_Admin_Connect_Card {

	const MAX_RESPONSE_BYTES      = 131072; // 128 KiB.
	const MIN_TOKEN_LEN           = 16;
	const MAX_TOKEN_LEN           = 512;
	const DEFAULT_DASHBOARD_URL   = 'https://www.showinai.com/dashboard';
	const SUMMARY_CACHE_TTL       = 900;  // 15 minutes.
	const SUMMARY_STALE_GRACE_TTL = 3600; // 1 hour max fallback on transient errors.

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
		// Official ShowInAI monochrome Eclipse ring SVG for WordPress left navigation bar.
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

	public static function is_valid_token_input( $token ) {
		if ( ! is_string( $token ) ) {
			return false;
		}
		$len = strlen( $token );
		if ( $len < self::MIN_TOKEN_LEN || $len > self::MAX_TOKEN_LEN ) {
			return false;
		}
		return 1 !== preg_match( '/[\s\x00-\x1F\x7F]/', $token );
	}

	public static function sanitize_dashboard_url( $raw_url ) {
		if ( ! is_string( $raw_url ) || '' === trim( $raw_url ) ) {
			return self::DEFAULT_DASHBOARD_URL;
		}
		$parts = wp_parse_url( trim( $raw_url ) );
		if ( ! is_array( $parts ) ) {
			return self::DEFAULT_DASHBOARD_URL;
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		$path   = (string) ( $parts['path'] ?? '' );
		if (
			'https' !== $scheme ||
			'www.showinai.com' !== $host ||
			isset( $parts['user'] ) ||
			isset( $parts['pass'] ) ||
			( null !== $port && 443 !== $port ) ||
			( '' !== $path && '/' !== $path[0] )
		) {
			return self::DEFAULT_DASHBOARD_URL;
		}
		$clean = esc_url_raw( trim( $raw_url ), array( 'https' ) );
		return '' !== $clean ? $clean : self::DEFAULT_DASHBOARD_URL;
	}

	private static function normalize_host( $host ) {
		$h = strtolower( trim( (string) $host ) );
		return (string) preg_replace( '/^www\./i', '', $h );
	}

	private static function parse_comparable_origin( $raw_url, $allow_bare_host = false ) {
		if ( ! is_string( $raw_url ) ) {
			return null;
		}
		$trimmed = trim( $raw_url );
		if ( '' === $trimmed ) {
			return null;
		}
		if ( false === strpos( $trimmed, '://' ) ) {
			if ( ! $allow_bare_host ) {
				return null;
			}
			$trimmed = 'https://' . $trimmed;
		}
		$parts = wp_parse_url( $trimmed );
		if ( ! is_array( $parts ) ) {
			return null;
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = self::normalize_host( (string) ( $parts['host'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'https', 'http' ), true ) || '' === $host ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( $port <= 0 || $port > 65535 ) {
			return null;
		}
		if ( ! $allow_bare_host ) {
			$path = (string) ( $parts['path'] ?? '' );
			if ( ( '' !== $path && '/' !== $path ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
				return null;
			}
		}
		$is_default_port = ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port );
		$normalized      = $scheme . '://' . $host . ( $is_default_port ? '' : ':' . $port );
		return array(
			'scheme'           => $scheme,
			'host'             => $host,
			'port'             => $port,
			'normalized'       => $normalized,
			'is_default_https' => ( 'https' === $scheme && 443 === $port ),
		);
	}

	private static function attested_origin_matches_local( $attested, $local ) {
		if ( ! is_array( $attested ) || ! is_array( $local ) ) {
			return false;
		}
		if ( $attested['host'] !== $local['host'] ) {
			return false;
		}
		// Default-port https://<host> is the portal's hostname-derived canonical origin;
		// allow exact host matches on http:// or custom-port WordPress installs.
		if ( ! empty( $attested['is_default_https'] ) ) {
			return true;
		}
		// Explicit http:// or non-default port requires exact (scheme, host, port) match.
		return $attested['normalized'] === $local['normalized'];
	}

	public static function is_connection_attested( $conn ) {
		if ( ! is_array( $conn ) ) {
			return false;
		}
		$scope       = isset( $conn['token_binding_scope'] ) && is_string( $conn['token_binding_scope'] ) ? $conn['token_binding_scope'] : '';
		$attested_at = isset( $conn['token_attested_at'] ) && is_string( $conn['token_attested_at'] ) ? trim( $conn['token_attested_at'] ) : '';
		return 'site_scoped' === $scope && '' !== $attested_at;
	}

	private static function api_request( $method, $path, $token, $body = null, $timeout = 8 ) {
		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'Accept'        => 'application/json',
		);
		$args    = array(
			'method'              => strtoupper( (string) $method ),
			'timeout'             => $timeout,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_RESPONSE_BYTES,
			'sslverify'           => true,
			'headers'             => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json; charset=utf-8';
			$args['body']                    = $body;
		}

		$resp = wp_remote_request( SHOWINAI_WP_API_BASE . $path, $args );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$raw_body = (string) wp_remote_retrieve_body( $resp );
		if ( strlen( $raw_body ) > self::MAX_RESPONSE_BYTES ) {
			return new WP_Error( 'showinai_response_too_large', 'Upstream response exceeded size limit.' );
		}
		return $resp;
	}

	private static function get_connection( $bypass_cache = false ) {
		if ( $bypass_cache && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'showinai_wp_connection', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		$record = get_option( 'showinai_wp_connection', null );
		if (
			is_array( $record ) &&
			! empty( $record['token'] ) && is_string( $record['token'] ) &&
			! empty( $record['site_id'] ) && is_string( $record['site_id'] ) &&
			! empty( $record['generation'] ) && is_string( $record['generation'] )
		) {
			return $record;
		}

		// One-time migration from legacy separate options.
		$legacy_token   = (string) get_option( 'showinai_wp_api_token', '' );
		$legacy_site_id = (string) get_option( 'showinai_wp_site_id', '' );
		if ( '' !== $legacy_token && '' !== $legacy_site_id ) {
			$migrated = array(
				'generation'    => bin2hex( random_bytes( 16 ) ),
				'token'         => $legacy_token,
				'site_id'       => $legacy_site_id,
				'owner_id'      => (string) get_option( 'showinai_wp_owner_id', '' ),
				'plan_id'       => (string) get_option( 'showinai_wp_plan_id', 'free_verified_v1' ),
				'dashboard_url' => self::sanitize_dashboard_url( (string) get_option( 'showinai_wp_dashboard_url', self::DEFAULT_DASHBOARD_URL ) ),
			);
			update_option( 'showinai_wp_connection', $migrated, false );
			foreach ( array(
				'showinai_wp_api_token',
				'showinai_wp_site_id',
				'showinai_wp_owner_id',
				'showinai_wp_plan_id',
				'showinai_wp_dashboard_url',
			) as $legacy_opt ) {
				delete_option( $legacy_opt );
			}
			delete_option( 'showinai_wp_summary_cache' );
			delete_option( 'showinai_wp_summary_cached_at' );
			return $migrated;
		}

		return null;
	}

	/**
	 * Public read-only connection metadata for the Gutenberg sidebar (never exposes bearer token).
	 *
	 * @return array{connected:bool,site_id:string,dashboard_url:string}
	 */
	public static function get_connected_meta() {
		$conn = self::get_connection();
		if ( ! self::is_connection_attested( $conn ) ) {
			return array(
				'connected'     => false,
				'site_id'       => '',
				'plan_id'       => '',
				'dashboard_url' => self::DEFAULT_DASHBOARD_URL,
				'billing_url'   => 'https://www.showinai.com/dashboard/settings/billing',
			);
		}
		return array(
			'connected'     => true,
			'site_id'       => (string) $conn['site_id'],
			'plan_id'       => sanitize_text_field( (string) ( $conn['plan_id'] ?? '' ) ),
			'dashboard_url' => self::sanitize_dashboard_url( (string) ( $conn['dashboard_url'] ?? self::DEFAULT_DASHBOARD_URL ) ),
			'billing_url'   => 'https://www.showinai.com/dashboard/settings/billing',
		);
	}

	/**
	 * Single attested outbound API gateway used by authenticated WP REST sidebar actions.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $path    Public API path starting with /v1/.
	 * @param array|null $payload Optional JSON payload.
	 * @param int        $timeout Timeout in seconds.
	 * @return array|WP_Error
	 */
	public static function connected_api_request( $method, $path, $payload = null, $timeout = 20 ) {
		$conn = self::get_connection();
		if ( ! self::is_connection_attested( $conn ) ) {
			return new WP_Error(
				'showinai_not_connected',
				__( 'Connect your WordPress site in Settings -> ShowInAI AI Visibility first.', 'showinai-ai-visibility' ),
				array( 'status' => 401 )
			);
		}
		$encoded = null !== $payload ? wp_json_encode( $payload ) : null;
		$resp    = self::api_request( $method, $path, $conn['token'], $encoded, $timeout );
		if ( is_wp_error( $resp ) ) {
			return new WP_Error( 'showinai_network_error', $resp->get_error_message(), array( 'status' => 502 ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $resp );
		$json   = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( $status < 200 || $status >= 300 ) {
			$err_obj = is_array( $json ) && isset( $json['error'] ) && is_array( $json['error'] ) ? $json['error'] : array();
			$code    = isset( $err_obj['code'] ) ? sanitize_text_field( (string) $err_obj['code'] ) : 'showinai_api_error';
			$message = isset( $err_obj['message'] ) ? sanitize_text_field( (string) $err_obj['message'] ) : sprintf( 'Upstream returned HTTP %d', $status );
			return new WP_Error(
				$code,
				$message,
				array(
					'status'     => $status,
					'action_url' => isset( $err_obj['action_url'] ) ? esc_url_raw( (string) $err_obj['action_url'] ) : '',
				)
			);
		}
		return is_array( $json ) ? $json : array( 'data' => array() );
	}

	private static function clear_connection_and_cache() {
		foreach ( array(
			'showinai_wp_connection',
			'showinai_wp_api_token',
			'showinai_wp_site_id',
			'showinai_wp_owner_id',
			'showinai_wp_plan_id',
			'showinai_wp_dashboard_url',
			'showinai_wp_summary_cache',
			'showinai_wp_summary_cached_at',
		) as $opt ) {
			delete_option( $opt );
		}
	}

	public static function validate_handshake_response( $data, $local_site ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$site_id  = isset( $data['site_id'] ) && is_string( $data['site_id'] ) ? trim( $data['site_id'] ) : '';
		$owner_id = isset( $data['owner_id'] ) && is_string( $data['owner_id'] ) ? trim( $data['owner_id'] ) : '';
		$status   = isset( $data['status'] ) && is_string( $data['status'] ) ? trim( $data['status'] ) : '';
		if (
			1 !== preg_match( '/^[a-z0-9][a-z0-9_-]{1,62}$/i', $site_id ) ||
			'' === $owner_id ||
			! in_array( $status, array( 'existing', 'created' ), true )
		) {
			return null;
		}

		$local_origin = self::parse_comparable_origin( (string) $local_site, true );
		if ( null === $local_origin ) {
			return null;
		}

		// Verify the handshake response attests binding to this WordPress site's domain.
		$returned_domain = self::normalize_host( (string) ( $data['normalized_domain'] ?? '' ) );
		if ( '' === $returned_domain || $local_origin['host'] !== $returned_domain ) {
			return null;
		}

		// Mandatory authoritative token_attestation check: refuse owner-scoped, unverified, or mismatched credentials.
		if ( ! isset( $data['token_attestation'] ) || ! is_array( $data['token_attestation'] ) ) {
			return null;
		}
		$att = $data['token_attestation'];
		if ( true !== ( $att['verified'] ?? null ) ) {
			return null;
		}
		if ( 'site_scoped' !== ( $att['binding_scope'] ?? null ) ) {
			return null;
		}
		$att_site_id  = isset( $att['site_id'] ) && is_string( $att['site_id'] ) ? trim( $att['site_id'] ) : '';
		$att_owner_id = isset( $att['owner_id'] ) && is_string( $att['owner_id'] ) ? trim( $att['owner_id'] ) : '';
		$att_origin   = isset( $att['canonical_origin'] ) && is_string( $att['canonical_origin'] ) ? trim( $att['canonical_origin'] ) : '';
		$attested_at  = isset( $att['attested_at'] ) && is_string( $att['attested_at'] ) ? trim( $att['attested_at'] ) : '';
		if (
			$att_site_id !== $site_id ||
			$att_owner_id !== $owner_id ||
			1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $attested_at )
		) {
			return null;
		}
		$parsed_att_origin = self::parse_comparable_origin( $att_origin, false );
		if ( null === $parsed_att_origin || ! self::attested_origin_matches_local( $parsed_att_origin, $local_origin ) ) {
			return null;
		}

		// Enforce single-site token scope whenever legacy attestation fields are also returned.
		if ( array_key_exists( 'token_site_bound', $data ) && true !== $data['token_site_bound'] ) {
			return null;
		}
		foreach ( array( 'allowed_target_keys', 'allowed_site_ids' ) as $scope_key ) {
			if ( array_key_exists( $scope_key, $data ) && null !== $data[ $scope_key ] ) {
				if ( ! is_array( $data[ $scope_key ] ) || array( $site_id ) !== array_values( $data[ $scope_key ] ) ) {
					return null;
				}
			}
		}

		$issued_token = null;
		foreach ( array( 'integration_token', 'site_token' ) as $tok_field ) {
			if ( isset( $data[ $tok_field ] ) && is_string( $data[ $tok_field ] ) ) {
				$candidate = trim( $data[ $tok_field ] );
				if ( self::is_valid_token_input( $candidate ) ) {
					$issued_token = $candidate;
					break;
				}
			}
		}

		return array(
			'site_id'               => $site_id,
			'owner_id'              => sanitize_text_field( $owner_id ),
			'plan_id'               => sanitize_text_field( (string) ( $data['plan_id'] ?? 'free_verified_v1' ) ),
			'dashboard_url'         => self::sanitize_dashboard_url( (string) ( $data['dashboard_url'] ?? self::DEFAULT_DASHBOARD_URL ) ),
			'issued_token'          => $issued_token,
			'token_binding_scope'   => 'site_scoped',
			'token_attested_at'     => sanitize_text_field( $attested_at ),
			'token_attested_origin' => $parsed_att_origin['normalized'],
		);
	}

	public static function is_disconnect_confirmed( $status_code, $raw_body ) {
		if ( 204 === $status_code || 401 === $status_code ) {
			return true;
		}
		if ( 200 !== $status_code ) {
			return false;
		}
		$parsed = json_decode( (string) $raw_body, true );
		return is_array( $parsed ) && true === ( $parsed['revoked'] ?? false );
	}

	public static function handle_save_local() {
		self::verify_admin_post( 'showinai_wp_save_local' );

		$llms_on     = isset( $_POST['llmstxt_enabled'] ) ? '1' : '0';
		$indexnow_on = isset( $_POST['indexnow_enabled'] ) ? '1' : '0';
		$sync_on     = isset( $_POST['bot_sync_enabled'] ) ? '1' : '0';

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
		if ( ! self::is_valid_token_input( $raw_token ) ) {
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

		$resp = self::api_request( 'POST', '/v1/sites/connect', $token, wp_json_encode( $body ), 10 );

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			wp_safe_redirect( self::admin_page_url( array( 'connect_err' => 'handshake_failed' ) ) );
			exit;
		}

		$data      = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$validated = self::validate_handshake_response( $data, $home_url );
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
		$connection   = array(
			'generation'            => bin2hex( random_bytes( 16 ) ),
			'token'                 => $stored_token,
			'site_id'               => $validated['site_id'],
			'owner_id'              => $validated['owner_id'],
			'plan_id'               => $validated['plan_id'],
			'dashboard_url'         => $validated['dashboard_url'],
			'token_binding_scope'   => $validated['token_binding_scope'],
			'token_attested_at'     => $validated['token_attested_at'],
			'token_attested_origin' => $validated['token_attested_origin'],
		);

		self::clear_connection_and_cache();
		update_option( 'showinai_wp_connection', $connection, false );

		wp_safe_redirect( self::admin_page_url( array( 'connected' => '1' ) ) );
		exit;
	}

	private static function is_current_generation( $generation, $site_id = null ) {
		if ( ! is_string( $generation ) || '' === $generation ) {
			return false;
		}
		$latest = self::get_connection( true );
		if ( ! is_array( $latest ) || (string) $latest['generation'] !== $generation ) {
			return false;
		}
		if ( null !== $site_id && (string) $latest['site_id'] !== (string) $site_id ) {
			return false;
		}
		return true;
	}

	private static function purge_summary_cache_if_generation( $generation, $site_id = null ) {
		if ( ! self::is_current_generation( $generation, $site_id ) ) {
			return false;
		}
		delete_option( 'showinai_wp_summary_cache' );
		delete_option( 'showinai_wp_summary_cached_at' );
		return true;
	}

	private static function optional_finite_number( $value ) {
		if ( null === $value || is_bool( $value ) || ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return null;
		}
		$num = (float) $value;
		if ( ! is_finite( $num ) ) {
			return null;
		}
		return is_int( $value ) ? $value : $num;
	}

	private static function optional_nonneg_int( $value ) {
		if ( null === $value || is_bool( $value ) || ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return null;
		}
		$num = (int) $value;
		return $num >= 0 ? $num : null;
	}

	public static function sanitize_summary_payload( $parsed, $expected_site_id ) {
		if ( ! is_array( $parsed ) || ! isset( $parsed['site_id'] ) || ! is_string( $parsed['site_id'] ) ) {
			return null;
		}
		if ( (string) $parsed['site_id'] !== (string) $expected_site_id ) {
			return null;
		}

		$allowed_completeness = array( 'complete', 'partial', 'missing_credentials', 'stale', 'upstream_lag' );
		$raw_completeness     = isset( $parsed['completeness'] ) && is_string( $parsed['completeness'] )
			? sanitize_text_field( $parsed['completeness'] )
			: 'unknown';
		$completeness         = in_array( $raw_completeness, $allowed_completeness, true ) ? $raw_completeness : 'unknown';

		$generated_at = isset( $parsed['generated_at'] ) && is_string( $parsed['generated_at'] )
			? substr( sanitize_text_field( $parsed['generated_at'] ), 0, 64 )
			: '';
		$stale_at     = isset( $parsed['stale_at'] ) && is_string( $parsed['stale_at'] )
			? substr( sanitize_text_field( $parsed['stale_at'] ), 0, 64 )
			: '';

		$vis_raw = isset( $parsed['visibility'] ) && is_array( $parsed['visibility'] ) ? $parsed['visibility'] : array();
		$rdy_raw = isset( $parsed['readiness'] ) && is_array( $parsed['readiness'] ) ? $parsed['readiness'] : array();

		$top_issues = array();
		if ( isset( $parsed['top_issues'] ) && is_array( $parsed['top_issues'] ) ) {
			foreach ( array_slice( $parsed['top_issues'], 0, 5 ) as $issue ) {
				if ( ! is_array( $issue ) ) {
					continue;
				}
				$title = isset( $issue['title'] ) && is_string( $issue['title'] ) ? substr( sanitize_text_field( $issue['title'] ), 0, 240 ) : '';
				if ( '' === $title ) {
					continue;
				}
				$severity = isset( $issue['severity'] ) && is_string( $issue['severity'] )
					? substr( sanitize_text_field( $issue['severity'] ), 0, 32 )
					: 'medium';
				$fix      = isset( $issue['fix'] ) && is_string( $issue['fix'] )
					? substr( sanitize_text_field( $issue['fix'] ), 0, 320 )
					: '';
				$top_issues[] = array(
					'severity' => '' !== $severity ? $severity : 'medium',
					'title'    => $title,
					'fix'      => $fix,
				);
			}
		}

		return array(
			'site_id'      => (string) $expected_site_id,
			'completeness' => $completeness,
			'generated_at' => $generated_at,
			'stale_at'     => $stale_at,
			'visibility'   => array(
				'mention_rate_pct'  => self::optional_finite_number( $vis_raw['mention_rate_pct'] ?? null ),
				'citation_rate_pct' => self::optional_finite_number( $vis_raw['citation_rate_pct'] ?? null ),
			),
			'readiness'    => array(
				'score'                 => self::optional_finite_number( $rdy_raw['score'] ?? null ),
				'scanned_pages'         => self::optional_nonneg_int( $rdy_raw['scanned_pages'] ?? null ),
				'open_blockers_count'   => self::optional_nonneg_int( $rdy_raw['open_blockers_count'] ?? null ),
				'ai_bots_blocked_count' => self::optional_nonneg_int( $rdy_raw['ai_bots_blocked_count'] ?? null ),
			),
			'top_issues'   => $top_issues,
		);
	}

	public static function handle_disconnect() {
		self::verify_admin_post( 'showinai_wp_disconnect' );
		$conn        = self::get_connection();
		$token       = is_array( $conn ) ? (string) $conn['token'] : '';
		$generation  = is_array( $conn ) ? (string) $conn['generation'] : '';
		$site_id     = is_array( $conn ) ? (string) $conn['site_id'] : '';
		$force_local = ! empty( $_POST['force_local'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' !== $token && ! $force_local ) {
			$resp = self::api_request( 'POST', '/v1/disconnect', $token, '{}', 8 );
			$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			$raw  = is_wp_error( $resp ) ? '' : (string) wp_remote_retrieve_body( $resp );
			// Only clear locally when remote revocation is explicitly confirmed (revoked=true / 204) or token is already invalid (401).
			if ( ! self::is_disconnect_confirmed( $code, $raw ) ) {
				wp_safe_redirect( self::admin_page_url( array( 'tab' => 'settings', 'disconnect_failed' => '1' ) ) );
				exit;
			}
		}

		// Only clear local connection state if no newer connection replaced the generation that initiated disconnect.
		if ( '' === $generation || self::is_current_generation( $generation, $site_id ) ) {
			self::clear_connection_and_cache();
			update_option( 'showinai_wp_bot_sync_enabled', '0', false );
		}

		wp_safe_redirect( self::admin_page_url( array( 'disconnected' => '1' ) ) );
		exit;
	}

	/**
	 * Fetches cached 15-minute visibility summary ONLY when the site is explicitly connected.
	 */
	private static function get_connected_summary() {
		$conn = self::get_connection();
		if ( ! is_array( $conn ) ) {
			return null;
		}
		$token      = (string) $conn['token'];
		$site_id    = (string) $conn['site_id'];
		$generation = (string) $conn['generation'];

		$cached        = get_option( 'showinai_wp_summary_cache', null );
		$cached_data   = ( is_array( $cached )
			&& isset( $cached['generation'], $cached['site_id'], $cached['cached_at'], $cached['data'] )
			&& $cached['generation'] === $generation
			&& $cached['site_id'] === $site_id )
			? self::sanitize_summary_payload( $cached['data'], $site_id )
			: null;
		$cache_matches = null !== $cached_data;
		$cache_age     = $cache_matches ? ( time() - (int) $cached['cached_at'] ) : PHP_INT_MAX;

		if ( $cache_matches && $cache_age >= 0 && $cache_age < self::SUMMARY_CACHE_TTL ) {
			return $cached_data;
		}

		$resp = self::api_request( 'GET', '/v1/sites/' . rawurlencode( $site_id ) . '/summary', $token, null, 15 );
		$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );

		// Purge cached telemetry on authorization or missing-site failure only if this generation is still current.
		if ( in_array( $code, array( 401, 403, 404 ), true ) ) {
			self::purge_summary_cache_if_generation( $generation, $site_id );
			return null;
		}

		if ( is_wp_error( $resp ) || 200 !== $code ) {
			$is_transient = is_wp_error( $resp ) || $code >= 500 || 429 === $code;
			if ( $is_transient && $cache_matches && $cache_age >= 0 && $cache_age < self::SUMMARY_STALE_GRACE_TTL && self::is_current_generation( $generation, $site_id ) ) {
				return $cached_data;
			}
			return null;
		}

		$parsed    = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$sanitized = self::sanitize_summary_payload( $parsed, $site_id );
		if ( null === $sanitized ) {
			return null;
		}

		// Guard against stale in-flight writes after disconnect or reconnect.
		if ( ! self::is_current_generation( $generation, $site_id ) ) {
			return null;
		}

		$now = time();
		update_option(
			'showinai_wp_summary_cache',
			array(
				'generation' => $generation,
				'site_id'    => $site_id,
				'cached_at'  => $now,
				'data'       => $sanitized,
			),
			false
		);
		update_option( 'showinai_wp_summary_cached_at', $now, false );
		return $sanitized;
	}

	/**
	 * Daily cron sync of aggregated non-PII AI bot crawl counts (runs ONLY when connected AND opted in).
	 */
	public static function cron_sync_bot_crawls() {
		$conn    = self::get_connection();
		$enabled = '1' === (string) get_option( 'showinai_wp_bot_sync_enabled', '0' );
		if ( ! is_array( $conn ) || ! $enabled ) {
			return;
		}
		$token      = (string) $conn['token'];
		$site_id    = (string) $conn['site_id'];
		$generation = (string) $conn['generation'];

		if ( ! class_exists( 'ShowInAI_Bot_Verifier' ) ) {
			return;
		}
		$rows = ShowInAI_Bot_Verifier::get_recent_stats( 7 );
		if ( empty( $rows ) ) {
			return;
		}

		$records = array();
		foreach ( $rows as $row ) {
			$records[] = array(
				'utc_day'       => (string) $row['utc_day'],
				'bot_name'      => (string) $row['bot_name'],
				'verified_hits' => (int) $row['verified_hits'],
				'impostor_hits' => (int) $row['impostor_hits'],
				'ok_2xx'        => (int) $row['ok_2xx'],
				'err_4xx_5xx'   => (int) $row['err_4xx_5xx'],
			);
		}

		$payload_hash = substr( md5( (string) wp_json_encode( $records ) ), 0, 12 );
		$resp         = self::api_request(
			'POST',
			'/v1/sites/' . rawurlencode( $site_id ) . '/signals/bot-crawls',
			$token,
			wp_json_encode(
				array(
					'idempotency_key' => 'wp_bots_' . gmdate( 'Ymd' ) . '_' . substr( md5( $site_id ), 0, 8 ) . '_' . $payload_hash,
					'records'         => $records,
				)
			),
			8
		);
		$code         = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			self::purge_summary_cache_if_generation( $generation, $site_id );
			return;
		}
		if ( in_array( $code, array( 200, 202 ), true ) && self::is_current_generation( $generation, $site_id ) ) {
			update_option( 'showinai_wp_last_bot_sync_at', gmdate( 'c' ), false );
		}
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$conn         = self::get_connection();
		$is_connected = is_array( $conn );
		$site_id      = $is_connected ? (string) $conn['site_id'] : '';
		$site_domain  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( '' === $site_domain ) {
			$site_domain = $site_id;
		}
		$dash_url     = self::sanitize_dashboard_url( $is_connected ? (string) ( $conn['dashboard_url'] ?? self::DEFAULT_DASHBOARD_URL ) : self::DEFAULT_DASHBOARD_URL );
		$plan_id      = $is_connected ? strtolower( (string) ( $conn['plan_id'] ?? '' ) ) : '';
		$is_free_plan = $is_connected && ( '' === $plan_id || 0 === strpos( $plan_id, 'free' ) );
		$billing_url  = 'https://www.showinai.com/dashboard/settings/billing';
		$llms_on      = '1' === (string) get_option( 'showinai_wp_llmstxt_enabled', '1' );
		$indexnow_on  = '1' === (string) get_option( 'showinai_wp_indexnow_enabled', '0' );
		$bot_sync_on  = '1' === (string) get_option( 'showinai_wp_bot_sync_enabled', '0' );
		$has_local_readiness = class_exists( 'ShowInAI_LLMsTxt_Builder' ) || class_exists( 'ShowInAI_IndexNow_Pinger' ) || class_exists( 'ShowInAI_Bot_Verifier' );
		$indexnow_key = class_exists( 'ShowInAI_IndexNow_Pinger' ) ? ShowInAI_IndexNow_Pinger::ensure_key_exists() : '';
		$bot_rows     = class_exists( 'ShowInAI_Bot_Verifier' ) ? ShowInAI_Bot_Verifier::get_recent_stats( 7 ) : array();
		$summary      = $is_connected ? self::get_connected_summary() : null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_tab      = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$allowed_tabs = $has_local_readiness ? array( 'overview', 'readiness', 'settings' ) : array( 'overview', 'settings' );
		$tab          = in_array( $raw_tab, $allowed_tabs, true ) ? $raw_tab : 'overview';

		$fmt_pct = function ( $v ) {
			return ( null !== $v && is_numeric( $v ) ) ? $v . '%' : '--';
		};
		$fmt_num = function ( $v ) {
			return ( null !== $v && is_numeric( $v ) ) ? (string) $v : '--';
		};

		$score_raw = ( is_array( $summary ) && isset( $summary['readiness']['score'] ) && is_numeric( $summary['readiness']['score'] ) )
			? max( 0, min( 100, (int) round( (float) $summary['readiness']['score'] ) ) )
			: null;
		$ring_circ = 276.46; // 2 * pi * 44
		$ring_off  = null !== $score_raw ? $ring_circ * ( 1 - ( $score_raw / 100 ) ) : $ring_circ;
		$ring_col  = null === $score_raw ? '#d2d2d7' : ( $score_raw >= 80 ? '#34c759' : ( $score_raw >= 50 ? '#0071e3' : '#ff9500' ) );
		?>
		<div class="wrap sai-wrap">
			<div class="sai-topbar">
				<div class="sai-brand-row">
					<svg class="sai-brand-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" fill="none" aria-hidden="true">
						<path d="M 34.51 1.00 L 65.49 1.00 C 75.14 1.00 79.96 1.00 85.16 2.64 C 90.83 4.71 95.29 9.17 97.36 14.84 C 99.00 20.04 99.00 24.86 99.00 34.51 L 99.00 65.49 C 99.00 75.14 99.00 79.96 97.36 85.16 C 95.29 90.83 90.83 95.29 85.16 97.36 C 79.96 99.00 75.14 99.00 65.49 99.00 L 34.51 99.00 C 24.86 99.00 20.04 99.00 14.84 97.36 C 9.17 95.29 4.71 90.83 2.64 85.16 C 1.00 79.96 1.00 75.14 1.00 65.49 L 1.00 34.51 C 1.00 24.86 1.00 20.04 2.64 14.84 C 4.71 9.17 9.17 4.71 14.84 2.64 C 20.04 1.00 24.86 1.00 34.51 1.00 Z" fill="#0A0C10" stroke="#FFFFFF" stroke-opacity="0.14" stroke-width="1.2"/>
						<path fill-rule="evenodd" d="M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z" fill="#FFFFFF"/>
					</svg>
					<h1>ShowInAI</h1>
					<?php if ( $is_connected ) : ?>
						<span class="sai-badge sai-badge-ok"><span class="sai-dot"></span><?php echo esc_html( $site_domain ); ?></span>
					<?php else : ?>
						<span class="sai-badge sai-badge-neutral"><span class="sai-dot"></span>Not Connected</span>
					<?php endif; ?>
				</div>
				<div class="sai-actions-bar">
					<?php if ( $is_free_plan ) : ?>
						<a class="sai-btn-upgrade" href="<?php echo esc_url( $billing_url ); ?>" target="_blank" rel="noopener noreferrer">Upgrade Plan &rarr;</a>
					<?php endif; ?>
					<a class="sai-btn-secondary" href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>">New Post</a>
					<?php if ( $is_connected ) : ?>
						<a class="sai-btn-primary" href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Open Dashboard &rarr;</a>
					<?php endif; ?>
				</div>
			</div>

			<nav class="sai-nav" aria-label="ShowInAI sections">
				<a href="<?php echo esc_url( self::admin_page_url( array( 'tab' => 'overview' ) ) ); ?>" class="<?php echo 'overview' === $tab ? 'is-active' : ''; ?>">Overview</a>
				<?php if ( $has_local_readiness ) : ?>
					<a href="<?php echo esc_url( self::admin_page_url( array( 'tab' => 'readiness' ) ) ); ?>" class="<?php echo 'readiness' === $tab ? 'is-active' : ''; ?>">AI Readiness</a>
				<?php endif; ?>
				<a href="<?php echo esc_url( self::admin_page_url( array( 'tab' => 'settings' ) ) ); ?>" class="<?php echo 'settings' === $tab ? 'is-active' : ''; ?>">Account</a>
			</nav>

			<?php if ( $is_connected && ! self::is_connection_attested( $conn ) ) : ?>
				<div class="notice notice-warning inline" style="margin:0 0 16px;">
					<p><strong>Re-authorization recommended:</strong> Please disconnect in Account and reconnect with a site API key.</p>
				</div>
			<?php endif; ?>

			<?php if ( 'overview' === $tab ) : ?>
				<?php if ( ! $is_connected ) : ?>
					<div class="sai-card">
						<div class="sai-card-head">
							<div class="sai-card-title-group">
								<h2>Connect ShowInAI</h2>
								<details class="sai-tip">
									<summary aria-label="About connecting">?</summary>
									<div class="sai-tip-body">
										Optional. Connect your account to see AI search mentions, create AI videos from posts, and share across social channels. Local /llms.txt and IndexNow work without an account.
									</div>
								</details>
							</div>
						</div>
						<?php
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$connect_err = isset( $_GET['connect_err'] ) && is_string( $_GET['connect_err'] ) ? sanitize_key( wp_unslash( $_GET['connect_err'] ) ) : '';
						?>
						<?php if ( 'owner_scoped_token' === $connect_err ) : ?>
							<div class="notice notice-error inline" style="margin:0 0 14px;">
								<p><strong>Please use a single-site API key</strong> restricted to <?php echo esc_html( $site_domain ); ?>.</p>
							</div>
						<?php elseif ( '' !== $connect_err ) : ?>
							<div class="notice notice-error inline" style="margin:0 0 14px;">
								<p><strong>Could not connect.</strong> Double-check your API key and site URL, then try again.</p>
							</div>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sai-connect-row">
							<input type="hidden" name="action" value="showinai_wp_connect" />
							<?php wp_nonce_field( 'showinai_wp_connect' ); ?>
							<input type="password" name="showinai_token" placeholder="Paste your ShowInAI API key" required />
							<button type="submit" class="sai-btn-primary">Connect Account</button>
							<a class="sai-btn-secondary" href="https://www.showinai.com/dashboard/settings/api" target="_blank" rel="noopener noreferrer">Get API Key &rarr;</a>
						</form>
					</div>
				<?php else : ?>
					<div class="sai-card">
						<div class="sai-card-head">
							<div class="sai-card-title-group">
								<h2>AI Search Readiness</h2>
								<details class="sai-tip">
									<summary aria-label="About AI Search Readiness">?</summary>
									<div class="sai-tip-body">
										Shows how easily AI search engines (ChatGPT, Perplexity, Gemini, Google AI) can crawl, understand, and cite your site.
									</div>
								</details>
							</div>
							<a class="sai-btn-secondary" href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Full Report &rarr;</a>
						</div>
						<div class="sai-hero-grid">
							<div class="sai-gauge-box">
								<svg class="sai-gauge-svg" viewBox="0 0 100 100" role="img" aria-label="Readiness score">
									<circle cx="50" cy="50" r="44" fill="none" stroke="#e2e8f0" stroke-width="8" />
									<circle cx="50" cy="50" r="44" fill="none" stroke="<?php echo esc_html( $ring_col ); ?>" stroke-width="8" stroke-linecap="round" stroke-dasharray="<?php echo esc_html( (string) $ring_circ ); ?>" stroke-dashoffset="<?php echo esc_html( (string) round( $ring_off, 2 ) ); ?>" transform="rotate(-90 50 50)" />
									<text x="50" y="53" text-anchor="middle" font-size="24" font-weight="700" fill="#0f172a"><?php echo esc_html( null !== $score_raw ? (string) $score_raw : '--' ); ?></text>
									<text x="50" y="69" text-anchor="middle" font-size="10" font-weight="600" fill="#64748b">/ 100</text>
								</svg>
								<div class="sai-gauge-caption">AI Readiness</div>
							</div>
							<div>
								<div class="sai-stat-grid">
									<div class="sai-stat-tile">
										<div class="sai-stat-label">AI Mentions</div>
										<div class="sai-stat-val"><?php echo esc_html( $fmt_pct( $summary['visibility']['mention_rate_pct'] ?? null ) ); ?></div>
									</div>
									<div class="sai-stat-tile">
										<div class="sai-stat-label">AI Citations</div>
										<div class="sai-stat-val"><?php echo esc_html( $fmt_pct( $summary['visibility']['citation_rate_pct'] ?? null ) ); ?></div>
									</div>
									<div class="sai-stat-tile">
										<div class="sai-stat-label">Issues Found</div>
										<div class="sai-stat-val"><?php echo esc_html( $fmt_num( $summary['readiness']['open_blockers_count'] ?? null ) ); ?></div>
									</div>
								</div>
								<div class="sai-actions-bar">
									<a class="sai-btn-primary" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">Optimize &amp; Share Posts</a>
									<a class="sai-btn-secondary" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">View /llms.txt &rarr;</a>
								</div>
							</div>
						</div>
					</div>

					<?php if ( is_array( $summary ) && ! empty( $summary['top_issues'] ) && is_array( $summary['top_issues'] ) ) : ?>
						<div class="sai-card">
							<div class="sai-card-head">
								<div class="sai-card-title-group">
									<h2>Recommended Fixes</h2>
									<details class="sai-tip">
										<summary aria-label="About Recommended Fixes">?</summary>
										<div class="sai-tip-body">
											Click any item to view step-by-step fix guidance. Fixing high-priority items first improves AI crawler indexing fastest.
										</div>
									</details>
								</div>
							</div>
							<div class="sai-issue-list">
								<?php foreach ( array_slice( $summary['top_issues'], 0, 5 ) as $issue ) : ?>
									<?php
									$sev       = strtolower( (string) ( $issue['severity'] ?? 'medium' ) );
									$sev_class = in_array( $sev, array( 'critical', 'high', 'medium', 'low' ), true ) ? $sev : 'medium';
									$fix       = trim( (string) ( $issue['fix'] ?? '' ) );
									?>
									<details class="sai-issue-details">
										<summary>
											<span class="sai-issue-left">
												<span class="sai-sev sai-sev-<?php echo esc_html( $sev_class ); ?>"><?php echo esc_html( strtoupper( $sev ) ); ?></span>
												<span class="sai-issue-title"><?php echo esc_html( (string) ( $issue['title'] ?? '' ) ); ?></span>
											</span>
											<?php if ( '' !== $fix ) : ?>
												<span class="sai-issue-toggle">How to fix</span>
											<?php endif; ?>
										</summary>
										<?php if ( '' !== $fix ) : ?>
											<div class="sai-issue-fix"><?php echo esc_html( $fix ); ?></div>
										<?php endif; ?>
									</details>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>
				<?php endif; ?>

				<div class="sai-card">
					<div class="sai-card-head">
						<div class="sai-card-title-group">
							<h2>Site Checklist</h2>
						</div>
						<a class="sai-btn-secondary" href="<?php echo esc_url( self::admin_page_url( array( 'tab' => 'readiness' ) ) ); ?>">Configure</a>
					</div>
					<div class="sai-checklist">
						<div class="sai-check-row">
							<span class="sai-check-left">
								<span class="sai-check-icon <?php echo $llms_on ? 'sai-check-pass' : 'sai-check-off'; ?>"><?php echo $llms_on ? '&#10003;' : '&ndash;'; ?></span>
								<span>/llms.txt AI Index</span>
							</span>
							<span class="sai-setting-meta"><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">Open /llms.txt &rarr;</a></span>
						</div>
						<div class="sai-check-row">
							<span class="sai-check-left">
								<span class="sai-check-icon <?php echo $indexnow_on ? 'sai-check-pass' : 'sai-check-off'; ?>"><?php echo $indexnow_on ? '&#10003;' : '&ndash;'; ?></span>
								<span>IndexNow Instant Indexing</span>
							</span>
							<span class="sai-setting-meta"><?php echo $indexnow_on ? 'Enabled' : 'Off'; ?></span>
						</div>
						<div class="sai-check-row">
							<span class="sai-check-left">
								<span class="sai-check-icon sai-check-pass">&#10003;</span>
								<span>AI Crawler Monitor (7 Days)</span>
							</span>
							<span class="sai-setting-meta"><?php echo esc_html( (string) count( $bot_rows ) ); ?> crawlers logged</span>
						</div>
					</div>
				</div>

			<?php elseif ( 'readiness' === $tab ) : ?>
				<div class="sai-card">
					<div class="sai-card-head">
						<div class="sai-card-title-group">
							<h2>AI Indexing &amp; Discovery</h2>
							<details class="sai-tip">
								<summary aria-label="About AI Indexing">?</summary>
								<div class="sai-tip-body">
									Runs locally on your WordPress server and automatically respects Yoast, Rank Math, AIOSEO, and SEOPress <code>noindex</code> settings.
								</div>
							</details>
						</div>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sai-local-form">
						<input type="hidden" name="action" value="showinai_wp_save_local" />
						<?php wp_nonce_field( 'showinai_wp_save_local' ); ?>
						<div class="sai-setting-list">
							<div class="sai-setting-row">
								<div class="sai-setting-main">
									<label class="sai-setting-label">
										<input type="checkbox" name="llmstxt_enabled" value="1" <?php checked( $llms_on ); ?> />
										<span>Generate /llms.txt</span>
									</label>
									<details class="sai-tip">
										<summary aria-label="About llms.txt">?</summary>
										<div class="sai-tip-body">Creates a clean Markdown index of your published pages and posts for AI search engines while skipping noindex URLs.</div>
									</details>
								</div>
								<span class="sai-setting-meta"><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">Open /llms.txt &rarr;</a></span>
							</div>

							<div class="sai-setting-row">
								<div class="sai-setting-main">
									<label class="sai-setting-label">
										<input type="checkbox" name="indexnow_enabled" value="1" <?php checked( $indexnow_on ); ?> />
										<span>Ping IndexNow on Publish</span>
									</label>
									<details class="sai-tip">
										<summary aria-label="About IndexNow">?</summary>
										<div class="sai-tip-body">Notifies search engines immediately when you publish or update a post (6-hour cooldown per URL).</div>
									</details>
								</div>
								<span class="sai-setting-meta">Key <code><?php echo esc_html( substr( $indexnow_key, 0, 12 ) . '...' ); ?></code></span>
							</div>

							<?php if ( $is_connected ) : ?>
							<div class="sai-setting-row">
								<div class="sai-setting-main">
									<label class="sai-setting-label">
										<input type="checkbox" name="bot_sync_enabled" value="1" <?php checked( $bot_sync_on ); ?> />
										<span>Sync AI Crawler Counts</span>
									</label>
									<details class="sai-tip">
										<summary aria-label="About Crawler Sync">?</summary>
										<div class="sai-tip-body">Sends daily aggregated AI crawler counts to ShowInAI. Zero visitor IPs or personal data are ever sent.</div>
									</details>
								</div>
								<span class="sai-setting-meta">Daily summary</span>
							</div>
							<?php endif; ?>
						</div>
					</form>

					<div class="sai-actions-bar">
						<button type="submit" form="sai-local-form" class="sai-btn-primary">Save Settings</button>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="showinai_wp_rotate_indexnow" />
							<?php wp_nonce_field( 'showinai_wp_rotate_indexnow' ); ?>
							<button type="submit" class="sai-btn-secondary">Rotate IndexNow Key</button>
						</form>
					</div>
				</div>

				<div class="sai-card">
					<div class="sai-card-head">
						<div class="sai-card-title-group">
							<h2>AI Search Crawlers (Last 7 Days)</h2>
							<details class="sai-tip">
								<summary aria-label="About AI Crawlers">?</summary>
								<div class="sai-tip-body">Checks incoming AI bots against official publisher IP ranges to separate authentic crawlers from spoofed traffic.</div>
							</details>
						</div>
					</div>
					<table class="sai-table">
						<thead>
							<tr>
								<th>Day</th>
								<th>Crawler</th>
								<th>Verified</th>
								<th>Spoofed</th>
								<th>OK</th>
								<th>Errors</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $bot_rows ) ) : ?>
								<tr><td colspan="6" class="sai-empty">No AI crawlers recorded in the last 7 days.</td></tr>
							<?php else : ?>
								<?php foreach ( $bot_rows as $r ) : ?>
									<tr>
										<td><?php echo esc_html( $r['utc_day'] ); ?></td>
										<td><code><?php echo esc_html( $r['bot_name'] ); ?></code></td>
										<td><?php echo esc_html( (string) $r['verified_hits'] ); ?></td>
										<td><?php echo esc_html( (string) $r['impostor_hits'] ); ?></td>
										<td><?php echo esc_html( (string) $r['ok_2xx'] ); ?></td>
										<td><?php echo esc_html( (string) $r['err_4xx_5xx'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

			<?php else : ?>
				<div class="sai-card">
					<div class="sai-card-head">
						<div class="sai-card-title-group">
							<h2>ShowInAI Account</h2>
						</div>
					</div>
					<?php if ( ! $is_connected ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sai-connect-row">
							<input type="hidden" name="action" value="showinai_wp_connect" />
							<?php wp_nonce_field( 'showinai_wp_connect' ); ?>
							<input type="password" name="showinai_token" placeholder="Paste your ShowInAI API key" required />
							<button type="submit" class="sai-btn-primary">Connect Account</button>
							<a class="sai-btn-secondary" href="https://www.showinai.com/dashboard/settings/api" target="_blank" rel="noopener noreferrer">Get API Key &rarr;</a>
						</form>
					<?php else : ?>
						<?php if ( ! empty( $_GET['disconnect_failed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
							<div class="notice notice-warning inline" style="margin:0 0 14px;">
								<p><strong>Could not reach ShowInAI to revoke this key.</strong> Try again or clear locally after revoking it in your dashboard.</p>
							</div>
						<?php endif; ?>
						<div class="sai-conn-summary">
							<div>
								<div class="sai-conn-domain"><?php echo esc_html( $site_domain ); ?></div>
								<div class="sai-conn-sub">Connected to ShowInAI</div>
							</div>
							<a class="sai-btn-secondary" href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Open Dashboard &rarr;</a>
						</div>
						<div class="sai-actions-bar">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="showinai_wp_disconnect" />
								<?php wp_nonce_field( 'showinai_wp_disconnect' ); ?>
								<button type="submit" class="sai-btn-danger">Disconnect Account</button>
							</form>
							<?php if ( ! empty( $_GET['disconnect_failed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="showinai_wp_disconnect" />
									<input type="hidden" name="force_local" value="1" />
									<?php wp_nonce_field( 'showinai_wp_disconnect' ); ?>
									<button type="submit" class="sai-btn-secondary">Clear Local Connection</button>
								</form>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
