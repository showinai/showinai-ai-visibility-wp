<?php
/**
 * Dynamic /llms.txt generator with automatic noindex filtering for Yoast SEO, Rank Math, AIOSEO, and SEOPress.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShowInAI_LLMsTxt_Builder {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_llmstxt' ), 1 );
		add_action( 'save_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'trashed_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate_cache' ) );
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
	 * Checks whether any major SEO plugin marks the post as noindex.
	 */
	public static function is_post_noindex( $post_id ) {
		if ( post_password_required( $post_id ) ) {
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
		$cached = get_option( 'showinai_wp_llmstxt_cache', '' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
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
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);

			$items = array();
			if ( $query->have_posts() ) {
				foreach ( $query->posts as $post ) {
					if ( self::is_post_noindex( $post->ID ) ) {
						continue;
					}
					$title   = wp_strip_all_tags( get_the_title( $post->ID ) );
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
		update_option( 'showinai_wp_llmstxt_cache', $markdown, false );
		return $markdown;
	}

	public static function maybe_serve_llmstxt() {
		$req_path = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH )
			: '';
		$is_llms  = ( '1' === (string) get_query_var( 'showinai_llmstxt' ) ) || ( '/llms.txt' === $req_path );
		if ( ! $is_llms ) {
			return;
		}
		if ( '0' === (string) get_option( 'showinai_wp_llmstxt_enabled', '1' ) ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain UTF-8 Markdown document.
		echo self::generate_markdown();
		exit;
	}
}
