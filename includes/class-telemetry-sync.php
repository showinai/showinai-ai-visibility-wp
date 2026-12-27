<?php
/**
 * Connected Visibility Summary Cache & Daily Non-PII AI Bot Crawl Telemetry Sync.
 *
 * Delegates all network I/O strictly through `ShowInAI_Cloud_API_Client` and enforces
 * generation-guarded cache updates so disconnect/reconnect races never leak stale data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_Telemetry_Sync' ) ) {
class ShowInAI_Telemetry_Sync {

	const SUMMARY_CACHE_TTL       = 900;  // 15 minutes.
	const SUMMARY_STALE_GRACE_TTL = 3600; // 1 hour max fallback on transient errors.

	public static function purge_summary_cache_if_generation( $generation, $site_id = null ) {
		if ( ! ShowInAI_Cloud_API_Client::is_current_generation( $generation, $site_id ) ) {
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

	/**
	 * Fetches cached 15-minute visibility summary ONLY when the site is explicitly connected.
	 */
	public static function get_connected_summary() {
		$conn = ShowInAI_Cloud_API_Client::get_connection();
		if ( ! ShowInAI_Cloud_API_Client::is_connection_attested( $conn ) ) {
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

		$resp = ShowInAI_Cloud_API_Client::api_request( 'GET', '/v1/sites/' . rawurlencode( $site_id ) . '/summary', $token, null, 15 );
		$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );

		if ( in_array( $code, array( 401, 403, 404 ), true ) ) {
			self::purge_summary_cache_if_generation( $generation, $site_id );
			return null;
		}

		if ( is_wp_error( $resp ) || 200 !== $code ) {
			$is_transient = is_wp_error( $resp ) || $code >= 500 || 429 === $code;
			if ( $is_transient && $cache_matches && $cache_age >= 0 && $cache_age < self::SUMMARY_STALE_GRACE_TTL && ShowInAI_Cloud_API_Client::is_current_generation( $generation, $site_id ) ) {
				return $cached_data;
			}
			return null;
		}

		$parsed    = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$sanitized = self::sanitize_summary_payload( $parsed, $site_id );
		if ( null === $sanitized ) {
			return null;
		}

		if ( ! ShowInAI_Cloud_API_Client::is_current_generation( $generation, $site_id ) ) {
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
		$conn    = ShowInAI_Cloud_API_Client::get_connection();
		$enabled = '1' === (string) get_option( 'showinai_wp_bot_sync_enabled', '0' );
		if ( ! ShowInAI_Cloud_API_Client::is_connection_attested( $conn ) || ! $enabled ) {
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
		$resp         = ShowInAI_Cloud_API_Client::api_request(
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
		if ( in_array( $code, array( 200, 202 ), true ) && ShowInAI_Cloud_API_Client::is_current_generation( $generation, $site_id ) ) {
			update_option( 'showinai_wp_last_bot_sync_at', gmdate( 'c' ), false );
		}
	}
}
}
