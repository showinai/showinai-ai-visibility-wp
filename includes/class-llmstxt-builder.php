<?php
/**
 * Dynamic /llms.txt generator with automatic noindex filtering for Yoast SEO, Rank Math, AIOSEO, and SEOPress.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_LLMsTxt_Builder' ) ) {
class ShowInAI_LLMsTxt_Builder {

	const CACHE_VERSION = 2;

	private static $noindex_meta_keys = array(
		'_yoast_wpseo_meta-robots-noindex',
		'rank_math_robots',
		'_aioseo_noindex',
		'_seopress_robots_index',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_llmstxt' ), 1 );
		add_action( 'save_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'trashed_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'update_option_blog_public', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'added_post_meta', array( __CLASS__, 'maybe_invalidate_on_meta_change' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'maybe_invalidate_on_meta_change' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'maybe_invalidate_on_meta_change' ), 10, 4 );
	}

	public static function maybe_invalidate_on_meta_change( $meta_id, $object_id, $meta_key, $meta_value = null ) {
		if ( in_array( (string) $meta_key, self::$noindex_meta_keys, true ) ) {
			self::invalidate_cache();
		}
	}

	/**
	 * Honors WordPress site-wide "Discourage search engines from indexing this site" setting.
	 */
	public static function is_site_public() {
		return '0' !== (string) get_option( 'blog_public', '1' );
	}

	public static function register_rewrite_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?showinai_llmstxt=1', 'top' );
	}

	public static function register_query_vars( $vars ) {
		$vars[] = 'showinai_llmstxt';
		return $vars;
	}

	public static function invalidate_cache() {
		delete_option( 'showinai_wp_llmstxt_cache' );
	}

	/**
	 * Checks whether site visibility, password protection, or any major SEO plugin excludes the post.
	 * Never relies on cookie-dependent post_password_required().
	 */
	public static function is_post_noindex( $post_id ) {
		if ( ! self::is_site_public() ) {
			return true;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return true;
		}
		if ( 'publish' !== $post->post_status ) {
			return true;
		}
		if ( ! empty( $post->post_password ) ) {
			return true;
		}
		// Yoast SEO: '1' means noindex.
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		// Rank Math: array containing 'noindex'.
		$rm = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rm ) && in_array( 'noindex', $rm, true ) ) {
			return true;
		}
		// All in One SEO (AIOSEO).
		if ( '1' === (string) get_post_meta( $post_id, '_aioseo_noindex', true ) ) {
			return true;
		}
		// SEOPress.
		if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
			return true;
		}
		return false;
	}

	public static function generate_markdown() {
		if ( ! self::is_site_public() ) {
			self::invalidate_cache();
			return '';
		}
		$cached = get_option( 'showinai_wp_llmstxt_cache', null );
		if (
			is_array( $cached ) &&
			isset( $cached['v'], $cached['md'] ) &&
			self::CACHE_VERSION === (int) $cached['v'] &&
			is_string( $cached['md'] ) &&
			'' !== $cached['md']
		) {
			return $cached['md'];
		}

		$site_name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$site_desc = wp_strip_all_tags( get_bloginfo( 'description' ) );
		$home_url  = home_url( '/' );

		$lines   = array();
		$lines[] = '# ' . ( '' !== $site_name ? $site_name : wp_parse_url( $home_url, PHP_URL_HOST ) );
		$lines[] = '';
		if ( '' !== $site_desc ) {
			$lines[] = '> ' . $site_desc;
			$lines[] = '';
		}
		$lines[] = 'Canonical URL: ' . esc_url_raw( $home_url );
		$lines[] = '';

		$sections = array(
			'Pages' => 'page',
			'Posts' => 'post',
		);

		foreach ( $sections as $heading => $post_type ) {
			$query = new WP_Query(
				array(
					'post_type'              => $post_type,
					'post_status'            => 'publish',
					'has_password'           => false,
					'posts_per_page'         => 100,
					'orderby'                => 'modified',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);

			$items = array();
			if ( $query->have_posts() ) {
				foreach ( $query->posts as $post ) {
					if ( ! empty( $post->post_password ) || self::is_post_noindex( $post->ID ) ) {
						continue;
					}
					$title   = wp_strip_all_tags( get_the_title( $post->ID ) );
					$title   = preg_replace( '/\s+/', ' ', trim( (string) $title ) );
					$title   = str_replace( array( '[', ']' ), array( '\\[', '\\]' ), (string) $title );
					$url     = get_permalink( $post->ID );
					$excerpt = wp_strip_all_tags( has_excerpt( $post->ID ) ? $post->post_excerpt : wp_trim_words( $post->post_content, 24, '...' ) );
					$excerpt = preg_replace( '/\s+/', ' ', trim( (string) $excerpt ) );
					if ( '' !== $excerpt ) {
						$items[] = sprintf( '- [%s](%s): %s', $title, esc_url_raw( $url ), $excerpt );
					} else {
						$items[] = sprintf( '- [%s](%s)', $title, esc_url_raw( $url ) );
					}
				}
			}

			if ( ! empty( $items ) ) {
				$lines[] = '## ' . $heading;
				$lines[] = '';
				$lines   = array_merge( $lines, $items );
				$lines[] = '';
			}
		}

		$markdown = implode( "\n", $lines ) . "\n";
		update_option(
			'showinai_wp_llmstxt_cache',
			array(
				'v'  => self::CACHE_VERSION,
				'md' => $markdown,
			),
			false
		);
		return $markdown;
	}

	public static function maybe_serve_llmstxt() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$req_path      = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH )
			: '';
		$expected_path = (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
		if ( '' === $expected_path ) {
			$expected_path = '/llms.txt';
		}
		if ( $req_path !== $expected_path ) {
			return;
		}
		if ( '0' === (string) get_option( 'showinai_wp_llmstxt_enabled', '1' ) ) {
			return;
		}
		if ( ! self::is_site_public() ) {
			return;
		}

		$markdown = self::generate_markdown();
		if ( '' === $markdown ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		if ( 'HEAD' !== $method ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain UTF-8 Markdown document.
			echo $markdown;
		}
		exit;
	}
}
}
