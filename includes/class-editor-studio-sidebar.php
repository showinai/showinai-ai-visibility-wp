<?php
/**
 * Gutenberg Block Editor Sidebar & WP REST Proxy (`showinai/v1/*`)
 * for GEO Audit, AI Video/Article Studio, 25+ Channel Publishing & Pending Brain Proposals.
 *
 * Delegates all outbound calls strictly through `ShowInAI_Admin_Connect_Card::connected_api_request()`
 * so local-only modules never make unattested outbound requests.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_Editor_Studio_Sidebar' ) ) {
class ShowInAI_Editor_Studio_Sidebar {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function get_enabled_tabs() {
		$order = array( 'score', 'share', 'create' );
		if ( isset( $GLOBALS['showinai_wp_registered_tabs'] ) && is_array( $GLOBALS['showinai_wp_registered_tabs'] ) && ! empty( $GLOBALS['showinai_wp_registered_tabs'] ) ) {
			$tabs = array_values( array_unique( array_filter( array_map( 'strval', $GLOBALS['showinai_wp_registered_tabs'] ) ) ) );
			usort(
				$tabs,
				function ( $a, $b ) use ( $order ) {
					$ia = array_search( $a, $order, true );
					$ib = array_search( $b, $order, true );
					return ( false === $ia ? 99 : $ia ) <=> ( false === $ib ? 99 : $ib );
				}
			);
			return ! empty( $tabs ) ? $tabs : $order;
		}
		if ( defined( 'SHOWINAI_WP_ENABLED_TABS' ) && '' !== trim( (string) SHOWINAI_WP_ENABLED_TABS ) ) {
			$tabs = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) SHOWINAI_WP_ENABLED_TABS ) ) ) ) );
			return ! empty( $tabs ) ? $tabs : $order;
		}
		return $order;
	}

	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	private static function make_idempotency_key( $prefix = 'wp' ) {
		$clean = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $prefix );
		$clean = substr( $clean ? $clean : 'wp', 0, 20 );
		return $clean . '_' . wp_generate_password( 20, false, false );
	}

	public static function enqueue_assets() {
		if ( ! self::can_edit() ) {
			return;
		}
		$meta = ShowInAI_Admin_Connect_Card::get_connected_meta();
		$base = plugin_dir_url( dirname( __FILE__ ) );

		wp_enqueue_script(
			'showinai-studio-rules',
			$base . 'assets/js/studio-rules.js',
			array(),
			SHOWINAI_WP_VERSION,
			true
		);
		wp_enqueue_script(
			'showinai-editor-sidebar-tabs',
			$base . 'assets/js/editor-sidebar-tabs.js',
			array( 'wp-element', 'wp-components', 'showinai-studio-rules' ),
			SHOWINAI_WP_VERSION,
			true
		);
		wp_enqueue_script(
			'showinai-editor-sidebar',
			$base . 'assets/js/editor-sidebar.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'showinai-studio-rules', 'showinai-editor-sidebar-tabs' ),
			SHOWINAI_WP_VERSION,
			true
		);
		wp_enqueue_style(
			'showinai-editor-sidebar',
			$base . 'assets/css/editor-sidebar.css',
			array( 'wp-components' ),
			SHOWINAI_WP_VERSION
		);
		$enabled_tabs  = self::get_enabled_tabs();
		$sidebar_title = count( $enabled_tabs ) > 1
			? 'ShowInAI'
			: ( defined( 'SHOWINAI_WP_SIDEBAR_TITLE' ) ? SHOWINAI_WP_SIDEBAR_TITLE : 'ShowInAI' );
		wp_localize_script(
			'showinai-editor-sidebar',
			'showinaiEditor',
			array(
				'connected'    => (bool) $meta['connected'],
				'siteId'       => (string) $meta['site_id'],
				'planId'       => (string) ( $meta['plan_id'] ?? '' ),
				'siteDomain'   => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
				'settingsUrl'  => admin_url( 'admin.php?page=showinai-ai-visibility' ),
				'dashboardUrl' => (string) $meta['dashboard_url'],
				'billingUrl'   => (string) ( $meta['billing_url'] ?? 'https://www.showinai.com/dashboard/settings/billing' ),
				'helpUrl'      => 'https://www.showinai.com/help/publishing-channels-setup/#wordpress',
				'enabledTabs'  => $enabled_tabs,
				'sidebarTitle' => $sidebar_title,
			)
		);
	}

	public static function register_routes() {
		$ns = 'showinai/v1';
		$routes = array(
			array( '/summary', 'GET', 'get_summary' ),
			array( '/audit', 'POST', 'create_audit' ),
			array( '/audit/(?P<id>[a-zA-Z0-9_.-]+)', 'GET', 'get_audit' ),
			array( '/content/estimate', 'POST', 'estimate_content' ),
			array( '/content/generate', 'POST', 'generate_content' ),
			array( '/content/(?P<id>[a-zA-Z0-9_-]+)', 'GET', 'get_content' ),
			array( '/channels', 'GET', 'list_channels' ),
			array( '/publish', 'POST', 'publish_content' ),
			array( '/decisions', 'GET', 'list_decisions' ),
			array( '/import-draft', 'POST', 'import_draft' ),
		);
		foreach ( $routes as $r ) {
			register_rest_route(
				$ns,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( __CLASS__, $r[2] ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
				)
			);
		}
	}

	private static function respond( $result ) {
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && ! empty( $data['status'] ) ? (int) $data['status'] : 400;
			return new WP_REST_Response(
				array(
					'error' => array(
						'code'       => $result->get_error_code(),
						'message'    => $result->get_error_message(),
						'action_url' => is_array( $data ) && ! empty( $data['action_url'] ) ? $data['action_url'] : '',
					),
				),
				$status
			);
		}
		return new WP_REST_Response( $result, 200 );
	}

	public static function get_summary() {
		$meta = ShowInAI_Admin_Connect_Card::get_connected_meta();
		if ( '' === $meta['site_id'] ) {
			return new WP_REST_Response( array( 'data' => null ), 200 );
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'GET', '/v1/sites/' . rawurlencode( $meta['site_id'] ) . '/summary' ) );
	}

	public static function create_audit( WP_REST_Request $req ) {
		$meta    = ShowInAI_Admin_Connect_Card::get_connected_meta();
		$payload = array(
			'max_pages'       => 10,
			'idempotency_key' => self::make_idempotency_key( 'wp_audit' ),
		);
		if ( '' !== $meta['site_id'] ) {
			// Public API /v1/audits enforces strict XOR between site_id and url.
			$payload['site_id'] = $meta['site_id'];
		} else {
			$url = esc_url_raw( (string) $req->get_param( 'url' ) );
			if ( '' !== $url ) {
				$payload['url'] = $url;
			}
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'POST', '/v1/audits', $payload ) );
	}

	public static function get_audit( WP_REST_Request $req ) {
		$id = trim( sanitize_text_field( (string) $req->get_param( 'id' ) ) );
		if ( '' === $id || '.' === $id || '..' === $id || false !== strpos( $id, '..' ) ) {
			return self::respond( new WP_Error( 'showinai_invalid_id', __( 'Invalid audit ID.', 'showinai-ai-visibility' ), array( 'status' => 400 ) ) );
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'GET', '/v1/audits/' . rawurlencode( $id ) . '?include_issues=true' ) );
	}

	public static function estimate_content( WP_REST_Request $req ) {
		$payload = array( 'asset_type' => sanitize_text_field( (string) $req->get_param( 'asset_type' ) ) );
		$dur     = $req->get_param( 'duration_seconds' );
		if ( is_numeric( $dur ) && (int) $dur > 0 ) {
			$payload['duration_seconds'] = (int) $dur;
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'POST', '/v1/content/estimate', $payload ) );
	}

	public static function generate_content( WP_REST_Request $req ) {
		$meta      = ShowInAI_Admin_Connect_Card::get_connected_meta();
		$raw_topic = trim( sanitize_text_field( (string) $req->get_param( 'topic' ) ) );
		$char_len  = function_exists( 'mb_strlen' ) ? mb_strlen( $raw_topic, 'UTF-8' ) : strlen( $raw_topic );
		if ( $char_len < 5 ) {
			$raw_topic = '' !== $raw_topic ? ( $raw_topic . ' — WordPress Post' ) : 'WordPress Post Adaptation';
		}
		$raw_topic = function_exists( 'mb_substr' ) ? mb_substr( $raw_topic, 0, 240, 'UTF-8' ) : substr( $raw_topic, 0, 240 );
		$payload   = array(
			'asset_type'      => sanitize_text_field( (string) $req->get_param( 'asset_type' ) ),
			'topic'           => $raw_topic,
			'brief'           => sanitize_textarea_field( (string) $req->get_param( 'brief' ) ),
			'locale'          => str_replace( '_', '-', get_locale() ),
			'draft_only'      => true,
			'idempotency_key' => self::make_idempotency_key( 'wp_gen' ),
		);
		if ( '' !== $meta['site_id'] ) {
			$payload['site_id'] = $meta['site_id'];
		}
		$dur = $req->get_param( 'duration_seconds' );
		if ( is_numeric( $dur ) && (int) $dur > 0 ) {
			$payload['duration_seconds'] = (int) $dur;
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'POST', '/v1/content', $payload ) );
	}

	public static function get_content( WP_REST_Request $req ) {
		$id = trim( sanitize_text_field( (string) $req->get_param( 'id' ) ) );
		if ( '' === $id || '.' === $id || '..' === $id || false !== strpos( $id, '..' ) ) {
			return self::respond( new WP_Error( 'showinai_invalid_id', __( 'Invalid content order ID.', 'showinai-ai-visibility' ), array( 'status' => 400 ) ) );
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'GET', '/v1/content/' . rawurlencode( $id ) ) );
	}

	public static function list_channels() {
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'GET', '/v1/channels?limit=50' ) );
	}

	public static function publish_content( WP_REST_Request $req ) {
		$channels       = $req->get_param( 'channels' );
		$clean_channels = is_array( $channels )
			? array_values( array_filter( array_map( 'sanitize_text_field', $channels ) ) )
			: array();
		if ( empty( $clean_channels ) ) {
			return self::respond(
				new WP_Error(
					'showinai_missing_channels',
					__( 'Select at least one channel.', 'showinai-ai-visibility' ),
					array( 'status' => 400 )
				)
			);
		}
		$body = trim( wp_kses_post( (string) $req->get_param( 'body' ) ) );
		if ( '' === $body ) {
			return self::respond(
				new WP_Error(
					'showinai_empty_body',
					__( 'Post content cannot be empty.', 'showinai-ai-visibility' ),
					array( 'status' => 400 )
				)
			);
		}
		// Convert block/HTML markup to clean plain text when targeting strictly social channels.
		$article_channels = array( 'wordpress', 'ghost', 'webflow', 'shopify', 'hubspot', 'devto', 'hashnode', 'medium', 'substack', 'qiita', 'github_pr', 'blogger' );
		$has_article_ch   = false;
		foreach ( $clean_channels as $ch_name ) {
			if ( in_array( strtolower( $ch_name ), $article_channels, true ) ) {
				$has_article_ch = true;
				break;
			}
		}
		if ( ! $has_article_ch ) {
			$no_comments = preg_replace( '/<!--.*?-->/s', '', $body );
			$with_breaks = preg_replace( '/<\/(?:p|div|li|h[1-6]|blockquote)>|<br\s*\/?>/i', "\n", (string) $no_comments );
			$plain_body  = function_exists( 'wp_strip_all_tags' )
				? wp_strip_all_tags( (string) $with_breaks, false )
				: strip_tags( (string) $with_breaks );
			$plain_body  = html_entity_decode( (string) $plain_body, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$plain_body  = preg_replace( '/[ \t]+/', ' ', (string) $plain_body );
			$plain_body  = preg_replace( '/\n{3,}/', "\n\n", (string) $plain_body );
			$plain_body  = trim( (string) $plain_body );
			if ( '' !== $plain_body ) {
				$body = $plain_body;
			}
		}
		$meta    = ShowInAI_Admin_Connect_Card::get_connected_meta();
		$payload = array(
			'channels'        => $clean_channels,
			'title'           => sanitize_text_field( (string) $req->get_param( 'title' ) ),
			'body'            => $body,
			'draft'           => (bool) $req->get_param( 'draft' ),
			'idempotency_key' => self::make_idempotency_key( 'wp_pub' ),
		);
		$canonical = esc_url_raw( (string) $req->get_param( 'canonical_url' ) );
		if ( '' !== $canonical ) {
			$parts = wp_parse_url( $canonical );
			$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
			$query = isset( $parts['query'] ) ? (string) $parts['query'] : '';
			if (
				isset( $parts['scheme'] )
				&& 'https' === strtolower( (string) $parts['scheme'] )
				&& empty( $parts['port'] )
				&& '' !== $host
				&& 'localhost' !== $host
				&& false === filter_var( $host, FILTER_VALIDATE_IP )
				&& false === strpos( $query, 'preview=' )
				&& ! preg_match( '/(?:^|&)p=\d+/', $query )
			) {
				$payload['canonical_url'] = $canonical;
			}
		}
		if ( '' !== $meta['site_id'] ) {
			$payload['site_id'] = $meta['site_id'];
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'POST', '/v1/publish', $payload ) );
	}

	public static function list_decisions() {
		$meta = ShowInAI_Admin_Connect_Card::get_connected_meta();
		if ( '' === $meta['site_id'] ) {
			return new WP_REST_Response( array( 'data' => array( 'decisions' => array() ) ), 200 );
		}
		return self::respond( ShowInAI_Admin_Connect_Card::connected_api_request( 'GET', '/v1/sites/' . rawurlencode( $meta['site_id'] ) . '/decisions?limit=5' ) );
	}

	public static function import_draft( WP_REST_Request $req ) {
		$title   = sanitize_text_field( (string) $req->get_param( 'title' ) );
		$content = wp_kses_post( (string) $req->get_param( 'body' ) );
		if ( '' === $title || '' === $content ) {
			return new WP_REST_Response( array( 'error' => array( 'message' => 'Title and body are required.' ) ), 400 );
		}
		$post_id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'draft',
				'post_type'    => 'post',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return self::respond( $post_id );
		}
		return new WP_REST_Response(
			array(
				'data' => array(
					'post_id'  => $post_id,
					'edit_url' => get_edit_post_link( $post_id, 'raw' ),
				),
			),
			200
		);
	}
}
}
