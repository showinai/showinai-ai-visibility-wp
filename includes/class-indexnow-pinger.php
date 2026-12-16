<?php
/**
 * Deterministic IndexNow pinger with local 32-hex key hosting, rotation, and 6-hour per-URL cooldown.
 * Opt-in only: sends requests to api.indexnow.org solely when explicitly enabled by the site administrator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShowInAI_IndexNow_Pinger {

	const COOLDOWN_SECONDS = 21600; // 6 hours.

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_key_file' ), 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_published' ), 10, 3 );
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
		$key      = self::ensure_key_exists();
		$req_path = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH )
			: '';
		$is_key   = ( '1' === (string) get_query_var( 'showinai_indexnow_key' ) ) || ( '/' . $key . '.txt' === $req_path );
		if ( ! $is_key ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=86400' );
		echo esc_html( $key );
		exit;
	}

	public static function on_post_published( $new_status, $old_status, $post ) {
		if ( '1' !== (string) get_option( 'showinai_wp_indexnow_enabled', '0' ) ) {
			return;
		}
		if ( 'publish' !== $new_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return;
		}
		if ( ShowInAI_LLMsTxt_Builder::is_post_noindex( $post->ID ) ) {
			return;
		}

		$url = get_permalink( $post->ID );
		if ( ! $url ) {
			return;
		}

		$transient_key = 'showinai_inow_' . md5( $url );
		if ( get_transient( $transient_key ) ) {
			return;
		}
		set_transient( $transient_key, 1, self::COOLDOWN_SECONDS );

		$key      = self::ensure_key_exists();
		$host     = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$key_loc  = home_url( '/' . $key . '.txt' );

		wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => $key_loc,
						'urlList'     => array( $url ),
					)
				),
			)
		);
	}
}
