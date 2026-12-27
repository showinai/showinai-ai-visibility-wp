<?php
/**
 * Local CIDR-verified AI searchbot detector and daily aggregate logger (zero visitor PII).
 * Distinguishes official AI crawlers from spoofed user-agents using bitmask CIDR verification.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_Bot_Verifier' ) ) {
class ShowInAI_Bot_Verifier {

	const RETENTION_DAYS = 90;

	/**
	 * Official published IPv4 CIDR prefixes for major AI search crawlers.
	 * Filterable via `showinai_wp_bot_cidr_catalog` for site-level updates.
	 */
	public static function get_cidr_catalog() {
		$catalog = array(
			'OAI-SearchBot'     => array( '20.171.206.0/24', '20.171.207.0/24', '4.227.36.0/25', '74.7.227.0/25', '172.182.202.0/25' ),
			'ChatGPT-User'      => array( '23.98.142.176/28', '40.84.180.224/28', '13.65.240.240/28', '20.97.188.144/28', '52.230.152.0/24' ),
			'GPTBot'            => array( '20.15.240.64/28', '20.15.240.80/28', '20.15.240.96/28', '20.15.240.176/28', '52.230.152.0/24', '132.196.86.0/24' ),
			'PerplexityBot'     => array( '107.20.236.150/32', '3.224.62.45/32', '18.210.92.235/32', '3.222.232.239/32', '18.97.1.228/30', '18.97.9.96/29' ),
			'ClaudeBot'         => array( '160.79.104.0/23', '34.162.46.92/32', '34.162.102.82/32', '34.162.136.91/32', '34.162.142.92/32', '34.162.183.95/32' ),
			'Claude-SearchBot'  => array( '160.79.104.0/23' ),
			'Google-Extended'   => array( '66.249.64.0/19', '66.249.96.0/19', '192.178.4.0/22', '34.100.182.96/28' ),
			'Applebot-Extended' => array( '17.0.0.0/8' ),
		);
		return apply_filters( 'showinai_wp_bot_cidr_catalog', $catalog );
	}

	public static function init() {
		add_action( 'shutdown', array( __CLASS__, 'record_current_request' ), 20 );
	}

	public static function create_table() {
		global $wpdb;
		$table           = $wpdb->prefix . 'showinai_bot_daily_stats';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			utc_day CHAR(10) NOT NULL,
			bot_name VARCHAR(64) NOT NULL,
			verified_hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
			impostor_hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
			ok_2xx BIGINT UNSIGNED NOT NULL DEFAULT 0,
			err_4xx_5xx BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (utc_day, bot_name)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public static function prune_old_rows() {
		global $wpdb;
		$table  = $wpdb->prefix . 'showinai_bot_daily_stats';
		$cutoff = gmdate( 'Y-m-d', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE utc_day < %s', $table, $cutoff ) );
	}

	public static function ip_matches_cidr( $ip, $cidr ) {
		if ( false === strpos( $cidr, '/' ) ) {
			return $ip === $cidr;
		}
		list( $subnet, $bits ) = explode( '/', $cidr, 2 );
		$bits                  = trim( (string) $bits );
		if ( '' === $bits || ! ctype_digit( $bits ) ) {
			return false;
		}
		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}
		$max_bits = strlen( $ip_bin ) * 8;
		$prefix   = (int) $bits;
		if ( $prefix < 0 || $prefix > $max_bits ) {
			return false;
		}
		$bytes    = (int) floor( $prefix / 8 );
		$rem      = $prefix % 8;

		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $bytes ] ) & $mask ) !== ( ord( $subnet_bin[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	public static function detect_bot_name( $ua ) {
		foreach ( array_keys( self::get_cidr_catalog() ) as $bot ) {
			if ( false !== stripos( $ua, $bot ) ) {
				return $bot;
			}
		}
		return null;
	}

	public static function is_verified_bot_ip( $bot_name, $ip ) {
		$catalog = self::get_cidr_catalog();
		if ( empty( $catalog[ $bot_name ] ) ) {
			return false;
		}
		foreach ( $catalog[ $bot_name ] as $cidr ) {
			if ( self::ip_matches_cidr( $ip, $cidr ) ) {
				return true;
			}
		}
		return false;
	}

	public static function record_current_request() {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua ) {
			return;
		}
		$bot_name = self::detect_bot_name( $ua );
		if ( null === $bot_name ) {
			return;
		}

		// Use REMOTE_ADDR directly; never store visitor IP addresses (zero PII).
		$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$verified = '' !== $ip && self::is_verified_bot_ip( $bot_name, $ip );
		$raw_status = function_exists( 'http_response_code' ) ? http_response_code() : 200;
		$status     = ( is_int( $raw_status ) && $raw_status > 0 ) ? $raw_status : 200;
		$is_ok    = ( $status >= 200 && $status < 300 ) ? 1 : 0;
		$is_err   = ( $status >= 400 ) ? 1 : 0;
		$v_inc    = $verified ? 1 : 0;
		$i_inc    = $verified ? 0 : 1;
		$utc_day  = gmdate( 'Y-m-d' );

		global $wpdb;
		$table = $wpdb->prefix . 'showinai_bot_daily_stats';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (utc_day, bot_name, verified_hits, impostor_hits, ok_2xx, err_4xx_5xx)
				 VALUES (%s, %s, %d, %d, %d, %d)
				 ON DUPLICATE KEY UPDATE
				   verified_hits = verified_hits + VALUES(verified_hits),
				   impostor_hits = impostor_hits + VALUES(impostor_hits),
				   ok_2xx        = ok_2xx + VALUES(ok_2xx),
				   err_4xx_5xx   = err_4xx_5xx + VALUES(err_4xx_5xx)',
				$table,
				$utc_day,
				$bot_name,
				$v_inc,
				$i_inc,
				$is_ok,
				$is_err
			)
		);
	}

	public static function get_recent_stats( $days = 7 ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'showinai_bot_daily_stats';
		$cutoff = gmdate( 'Y-m-d', time() - ( max( 1, (int) $days ) * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT utc_day, bot_name, verified_hits, impostor_hits, ok_2xx, err_4xx_5xx
				 FROM %i
				 WHERE utc_day >= %s
				 ORDER BY utc_day DESC, verified_hits DESC
				 LIMIT 200',
				$table,
				$cutoff
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
}
