<?php
/**
 * ShowInAI Cloud API Client, Connection Store & Handshake Attestation.
 *
 * Single authorized outbound gateway to `SHOWINAI_WP_API_BASE` (`https://api.showinai.com`).
 * Local-only modules (LLMs.txt, IndexNow, Bot Verifier) never import or invoke this class
 * until an administrator explicitly connects a single-site-scoped token.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_Cloud_API_Client' ) ) {
class ShowInAI_Cloud_API_Client {

	const MAX_RESPONSE_BYTES    = 131072; // 128 KiB.
	const MIN_TOKEN_LEN         = 16;
	const MAX_TOKEN_LEN         = 512;
	const DEFAULT_DASHBOARD_URL = 'https://www.showinai.com/dashboard';
	const DEFAULT_BILLING_URL   = 'https://www.showinai.com/dashboard/settings/billing';
	const TOKEN_ENC_PREFIX      = 'enc:v1:';
	const TOKEN_CIPHER          = 'aes-256-gcm';
	const TOKEN_AAD             = 'showinai-wp-token-v1';

	private static function derive_token_key() {
		if ( function_exists( 'wp_salt' ) ) {
			$material = (string) wp_salt( 'auth' ) . '|' . (string) wp_salt( 'secure_auth' );
		} else {
			$auth     = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
			$sec_auth = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';
			$abspath  = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
			$material = $auth . '|' . $sec_auth . '|' . $abspath;
		}
		if ( function_exists( 'hash_hkdf' ) ) {
			return hash_hkdf( 'sha256', $material, 32, self::TOKEN_AAD );
		}
		return hash( 'sha256', self::TOKEN_AAD . '|' . $material, true );
	}

	public static function encrypt_token( $plaintext ) {
		if ( ! is_string( $plaintext ) || '' === $plaintext ) {
			return '';
		}
		if ( 0 === strpos( $plaintext, self::TOKEN_ENC_PREFIX ) ) {
			return $plaintext;
		}
		if (
			function_exists( 'openssl_encrypt' ) &&
			function_exists( 'openssl_get_cipher_methods' ) &&
			in_array( self::TOKEN_CIPHER, openssl_get_cipher_methods(), true )
		) {
			$iv         = random_bytes( 12 );
			$tag        = '';
			$ciphertext = openssl_encrypt(
				$plaintext,
				self::TOKEN_CIPHER,
				self::derive_token_key(),
				OPENSSL_RAW_DATA,
				$iv,
				$tag,
				self::TOKEN_AAD,
				16
			);
			if ( false !== $ciphertext && 16 === strlen( $tag ) ) {
				return self::TOKEN_ENC_PREFIX . base64_encode( $iv . $tag . $ciphertext );
			}
		}
		return $plaintext;
	}

	public static function decrypt_token( $stored ) {
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}
		if ( 0 !== strpos( $stored, self::TOKEN_ENC_PREFIX ) ) {
			return $stored;
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::TOKEN_ENC_PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$iv         = substr( $raw, 0, 12 );
		$tag        = substr( $raw, 12, 16 );
		$ciphertext = substr( $raw, 28 );
		$plain      = openssl_decrypt(
			$ciphertext,
			self::TOKEN_CIPHER,
			self::derive_token_key(),
			OPENSSL_RAW_DATA,
			$iv,
			$tag,
			self::TOKEN_AAD
		);
		return false !== $plain ? $plain : '';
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
		if ( ! empty( $attested['is_default_https'] ) ) {
			return true;
		}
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

	public static function api_request( $method, $path, $token, $body = null, $timeout = 8 ) {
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

		$resp = function_exists( 'wp_safe_remote_request' )
			? wp_safe_remote_request( SHOWINAI_WP_API_BASE . $path, $args )
			: wp_remote_request( SHOWINAI_WP_API_BASE . $path, $args );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$raw_body = (string) wp_remote_retrieve_body( $resp );
		if ( strlen( $raw_body ) > self::MAX_RESPONSE_BYTES ) {
			return new WP_Error( 'showinai_response_too_large', 'Upstream response exceeded size limit.' );
		}
		return $resp;
	}

	public static function get_connection( $bypass_cache = false ) {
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
			$decrypted = self::decrypt_token( $record['token'] );
			if ( '' === $decrypted ) {
				return null;
			}
			$record['token'] = $decrypted;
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
			$stored          = $migrated;
			$stored['token'] = self::encrypt_token( $legacy_token );
			update_option( 'showinai_wp_connection', $stored, false );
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

	public static function save_connection( $connection ) {
		self::clear_connection_and_cache();
		$stored = is_array( $connection ) ? $connection : array();
		if ( isset( $stored['token'] ) && is_string( $stored['token'] ) && '' !== $stored['token'] ) {
			$stored['token'] = self::encrypt_token( $stored['token'] );
		}
		update_option( 'showinai_wp_connection', $stored, false );
	}

	public static function clear_connection_and_cache() {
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

	public static function is_current_generation( $generation, $site_id = null ) {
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

	public static function get_connected_meta() {
		$conn = self::get_connection();
		if ( ! self::is_connection_attested( $conn ) ) {
			return array(
				'connected'     => false,
				'site_id'       => '',
				'plan_id'       => '',
				'dashboard_url' => self::DEFAULT_DASHBOARD_URL,
				'billing_url'   => self::DEFAULT_BILLING_URL,
			);
		}
		return array(
			'connected'     => true,
			'site_id'       => (string) $conn['site_id'],
			'plan_id'       => sanitize_text_field( (string) ( $conn['plan_id'] ?? '' ) ),
			'dashboard_url' => self::sanitize_dashboard_url( (string) ( $conn['dashboard_url'] ?? self::DEFAULT_DASHBOARD_URL ) ),
			'billing_url'   => self::DEFAULT_BILLING_URL,
		);
	}

	public static function connected_api_request( $method, $path, $payload = null, $timeout = 20 ) {
		$conn = self::get_connection();
		if ( ! self::is_connection_attested( $conn ) ) {
			return new WP_Error(
				'showinai_not_connected',
				__( 'Connect your WordPress site in the ShowInAI admin menu first.', 'showinai-ai-visibility' ),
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
					'action_url' => isset( $err_obj['action_url'] ) ? esc_url_raw( (string) $err_obj['action_url'], array( 'https' ) ) : '',
				)
			);
		}
		return is_array( $json ) ? $json : array( 'data' => array() );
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

		$returned_domain = self::normalize_host( (string) ( $data['normalized_domain'] ?? '' ) );
		if ( '' === $returned_domain || $local_origin['host'] !== $returned_domain ) {
			return null;
		}

		if ( ! isset( $data['token_attestation'] ) || ! is_array( $data['token_attestation'] ) ) {
			return null;
		}
		$att = $data['token_attestation'];
		if ( true !== ( $att['verified'] ?? null ) || 'site_scoped' !== ( $att['binding_scope'] ?? null ) ) {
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
}
}
