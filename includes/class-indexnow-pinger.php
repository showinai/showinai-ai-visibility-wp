<?php
/**
 * Deterministic IndexNow pinger with local 32-hex key hosting, rotation, scheduled blocking delivery,
 * and 6-hour per-URL cooldown recorded strictly after an accepted 2xx response.
 * Opt-in only: sends requests to api.indexnow.org solely when explicitly enabled by the site administrator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_IndexNow_Pinger' ) ) {
class ShowInAI_IndexNow_Pinger {

	const COOLDOWN_SECONDS          = 21600; // 6 hours.
	const CRON_HOOK                 = 'showinai_wp_indexnow_ping';
	const TRACKED_TRANSIENTS_OPTION = 'showinai_wp_indexnow_transients';
	const MAX_TRACKED_TRANSIENTS    = 500;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_key_file' ), 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_published' ), 10, 3 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'execute_scheduled_ping' ), 10, 1 );
	}

	public static function ensure_key_exists() {
		$key = get_option( 'showinai_wp_indexnow_key', '' );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( 'showinai_wp_indexnow_key', $key, false );
		}
		return $key;
	}

	public static function rotate_key() {
		$key = bin2hex( random_bytes( 16 ) );
		update_option( 'showinai_wp_indexnow_key', $key, false );
		self::register_rewrite_rules();
		flush_rewrite_rules();
		return $key;
	}

	public static function register_rewrite_rules() {
		$key = self::ensure_key_exists();
		add_rewrite_rule( '^' . preg_quote( $key, '/' ) . '\.txt$', 'index.php?showinai_indexnow_key=1', 'top' );
	}

	public static function register_query_vars( $vars ) {
		$vars[] = 'showinai_indexnow_key';
		return $vars;
	}

	public static function maybe_serve_key_file() {
		$req_path = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH )
			: '';
		if ( 1 !== preg_match( '/\/[a-f0-9]{32}\.txt$/', $req_path ) ) {
			return;
		}
		if ( '1' !== (string) get_option( 'showinai_wp_indexnow_enabled', '0' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$key           = self::ensure_key_exists();
		$expected_path = (string) wp_parse_url( home_url( '/' . $key . '.txt' ), PHP_URL_PATH );
		if ( '' === $expected_path ) {
			$expected_path = '/' . $key . '.txt';
		}
		if ( $req_path !== $expected_path ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: no-cache, must-revalidate' );
		if ( 'HEAD' !== $method ) {
			echo esc_html( $key );
		}
		exit;
	}

	public static function cooldown_transient_key( $url ) {
		return 'showinai_inow_' . md5( (string) $url );
	}

	private static function record_tracked_transient( $transient_key ) {
		$now     = time();
		$raw     = get_option( self::TRACKED_TRANSIENTS_OPTION, array() );
		$tracked = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $k => $expires_at ) {
				if (
					is_string( $k ) &&
					1 === preg_match( '/^showinai_(?:inow|indexnow)_[a-f0-9]{32}$/', $k ) &&
					is_numeric( $expires_at ) &&
					(int) $expires_at > $now
				) {
					$tracked[ $k ] = (int) $expires_at;
				}
			}
		}
		$tracked[ $transient_key ] = $now + self::COOLDOWN_SECONDS;
		if ( count( $tracked ) > self::MAX_TRACKED_TRANSIENTS ) {
			asort( $tracked, SORT_NUMERIC );
			$tracked = array_slice( $tracked, -self::MAX_TRACKED_TRANSIENTS, null, true );
		}
		update_option( self::TRACKED_TRANSIENTS_OPTION, $tracked, false );
	}

	public static function on_post_published( $new_status, $old_status, $post ) {
		if ( '1' !== (string) get_option( 'showinai_wp_indexnow_enabled', '0' ) ) {
			return;
		}
		$site_public = class_exists( 'ShowInAI_LLMsTxt_Builder' )
			? ShowInAI_LLMsTxt_Builder::is_site_public()
			: ( '0' !== (string) get_option( 'blog_public', '1' ) );
		if ( ! $site_public ) {
			return;
		}
		if ( 'publish' !== $new_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}
		if ( ! empty( $post->post_password ) ) {
			return;
		}
		if ( class_exists( 'ShowInAI_LLMsTxt_Builder' ) && ShowInAI_LLMsTxt_Builder::is_post_noindex( $post->ID ) ) {
			return;
		}

		$url = get_permalink( $post->ID );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		$transient_key = self::cooldown_transient_key( $url );
		if ( get_transient( $transient_key ) ) {
			return;
		}

		// Schedule a single background cron event so the blocking ping checks HTTP status
		// before setting the 6-hour cooldown (never lock out retries on failed deliveries).
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK, array( $url ) ) ) {
				wp_schedule_single_event( time(), self::CRON_HOOK, array( $url ) );
			}
			return;
		}

		self::execute_scheduled_ping( $url );
	}

	public static function execute_scheduled_ping( $url ) {
		if ( '1' !== (string) get_option( 'showinai_wp_indexnow_enabled', '0' ) ) {
			return false;
		}
		$site_public = class_exists( 'ShowInAI_LLMsTxt_Builder' )
			? ShowInAI_LLMsTxt_Builder::is_site_public()
			: ( '0' !== (string) get_option( 'blog_public', '1' ) );
		if ( ! $site_public ) {
			return false;
		}
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return false;
		}

		$url_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host     = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' === $host || $url_host !== $host ) {
			return false;
		}

		$transient_key = self::cooldown_transient_key( $url );
		if ( get_transient( $transient_key ) ) {
			return false;
		}

		$key     = self::ensure_key_exists();
		$key_loc = home_url( '/' . $key . '.txt' );

		$post_args = array(
			'timeout'             => 5,
			'redirection'         => 0,
			'blocking'            => true,
			'sslverify'           => true,
			'limit_response_size' => 16384,
			'headers'             => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'                => wp_json_encode(
				array(
					'host'        => $host,
					'key'         => $key,
					'keyLocation' => $key_loc,
					'urlList'     => array( $url ),
				)
			),
		);
		$response  = function_exists( 'wp_safe_remote_post' )
			? wp_safe_remote_post( 'https://api.indexnow.org/indexnow', $post_args )
			: wp_remote_post( 'https://api.indexnow.org/indexnow', $post_args );

		if ( is_wp_error( $response ) ) {
			return false;
		}
		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return false;
		}

		// Record the 6-hour cooldown strictly AFTER receiving an accepted 2xx response.
		set_transient( $transient_key, 1, self::COOLDOWN_SECONDS );
		self::record_tracked_transient( $transient_key );
		return true;
	}
}
}
