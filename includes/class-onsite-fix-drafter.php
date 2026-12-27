<?php
/**
 * Wave 2B Draft/Revision-Only Onsite Fix Applier (`C-10 / SP-05`).
 *
 * Security & Safety Invariants:
 * - Strictly creates a WordPress `draft` post or saves a revision copy (`post_status = 'draft'`).
 *   NEVER overwrites or directly mutates a live published post (`post_status = 'publish'`).
 * - NEVER triggers automatic `confirm-applied` or attribution callbacks on draft creation;
 *   only a human editor publishing the draft completes the change.
 * - Requires authenticated `edit_posts` capability (and `edit_post` on source post ID),
 *   strict `wp_kses_post` / `sanitize_text_field` sanitization, and zero outbound telemetry.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ShowInAI_Onsite_Fix_Drafter' ) ) {
class ShowInAI_Onsite_Fix_Drafter {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	public static function register_routes() {
		register_rest_route(
			'showinai/v1',
			'/onsite-fixes/apply-draft',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'apply_fix_as_draft' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);
	}

	/**
	 * Creates a safe, reviewable WordPress draft or linked draft copy from a structured fix payload.
	 * Does NOT touch any live published post and does NOT call any external confirmation webhook.
	 */
	public static function apply_fix_as_draft( WP_REST_Request $req ) {
		$fix_id          = sanitize_text_field( (string) $req->get_param( 'fix_id' ) );
		$source_post_id  = absint( $req->get_param( 'source_post_id' ) );
		$answer_capsule  = wp_kses_post( (string) $req->get_param( 'answer_capsule' ) );
		$comparison_html = wp_kses_post( (string) $req->get_param( 'comparison_html' ) );
		$proposed_title  = sanitize_text_field( (string) $req->get_param( 'title' ) );
		$proposed_body   = wp_kses_post( (string) $req->get_param( 'body' ) );
		$raw_preserve    = $req->get_param( 'preserve_existing_title' );
		$preserve_title  = null !== $raw_preserve ? (bool) $raw_preserve : true;

		if ( '' === $fix_id ) {
			return new WP_REST_Response(
				array( 'error' => array( 'code' => 'MISSING_FIX_ID', 'message' => 'fix_id is required.' ) ),
				400
			);
		}

		$base_title   = $proposed_title;
		$base_content = $proposed_body;
		$post_type    = 'post';

		if ( $source_post_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $source_post_id ) ) {
				return new WP_REST_Response(
					array( 'error' => array( 'code' => 'FORBIDDEN', 'message' => 'Insufficient permissions for target post.' ) ),
					403
				);
			}
			$source_post = get_post( $source_post_id );
			if ( ! $source_post ) {
				return new WP_REST_Response(
					array( 'error' => array( 'code' => 'POST_NOT_FOUND', 'message' => 'Source post not found.' ) ),
					404
				);
			}
			$post_type = in_array( $source_post->post_type, array( 'post', 'page' ), true )
				? $source_post->post_type
				: 'post';
			if ( $preserve_title || '' === $base_title ) {
				$base_title = $source_post->post_title . ' (ShowInAI Draft)';
			}
			if ( '' === $base_content ) {
				$base_content = $source_post->post_content;
			}
		}

		$blocks = array();
		if ( '' !== trim( $answer_capsule ) ) {
			$blocks[] = '<section class="showinai-answer-capsule">' . $answer_capsule . '</section>';
		}
		if ( '' !== trim( $base_content ) ) {
			$blocks[] = $base_content;
		}
		if ( '' !== trim( $comparison_html ) ) {
			$blocks[] = '<section class="showinai-comparison-table">' . $comparison_html . '</section>';
		}
		$final_content = implode( "\n\n", $blocks );

		if ( '' === trim( $base_title ) || '' === trim( $final_content ) ) {
			return new WP_REST_Response(
				array( 'error' => array( 'code' => 'EMPTY_DRAFT_CONTENT', 'message' => 'Draft title and content are required.' ) ),
				400
			);
		}

		// Idempotent retry guard: if an unconfirmed draft already exists for (fix_id, source_post_id),
		// return it instead of creating duplicate drafts on retry.
		if ( function_exists( 'get_posts' ) ) {
			$meta_query = array(
				array(
					'key'   => '_showinai_fix_id',
					'value' => $fix_id,
				),
			);
			if ( $source_post_id > 0 ) {
				$meta_query[] = array(
					'key'   => '_showinai_source_post_id',
					'value' => (string) $source_post_id,
				);
			} else {
				$meta_query[] = array(
					'key'     => '_showinai_source_post_id',
					'compare' => 'NOT EXISTS',
				);
			}
			$existing = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'draft',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => $meta_query,
				)
			);
			if ( is_array( $existing ) && ! empty( $existing ) ) {
				$existing_id = (int) $existing[0];
				if ( ! current_user_can( 'edit_post', $existing_id ) ) {
					return new WP_REST_Response(
						array( 'error' => array( 'code' => 'FORBIDDEN', 'message' => 'Insufficient permissions for existing draft.' ) ),
						403
					);
				}
				return new WP_REST_Response(
					array(
						'data' => array(
							'fix_id'                 => $fix_id,
							'draft_post_id'          => $existing_id,
							'source_post_id'         => $source_post_id > 0 ? $source_post_id : null,
							'post_status'            => 'draft',
							'live_post_mutated'      => false,
							'attribution_confirmed'  => false,
							'deduplicated'           => true,
							'edit_url'               => get_edit_post_link( $existing_id, 'raw' ),
						),
					),
					200
				);
			}
		}

		// Hard lock: ALWAYS insert as a separate 'draft' post — NEVER overwrite live published content.
		$draft_post_id = wp_insert_post(
			array(
				'post_title'   => $base_title,
				'post_content' => $final_content,
				'post_status'  => 'draft',
				'post_type'    => $post_type,
			),
			true
		);
		if ( is_wp_error( $draft_post_id ) ) {
			return new WP_REST_Response(
				array( 'error' => array( 'code' => 'DRAFT_CREATE_FAILED', 'message' => $draft_post_id->get_error_message() ) ),
				500
			);
		}

		update_post_meta( $draft_post_id, '_showinai_fix_id', $fix_id );
		if ( $source_post_id > 0 ) {
			update_post_meta( $draft_post_id, '_showinai_source_post_id', $source_post_id );
		}
		update_post_meta( $draft_post_id, '_showinai_draft_mode', 'draft_only_unconfirmed' );

		return new WP_REST_Response(
			array(
				'data' => array(
					'fix_id'                 => $fix_id,
					'draft_post_id'          => (int) $draft_post_id,
					'source_post_id'         => $source_post_id > 0 ? $source_post_id : null,
					'post_status'            => 'draft',
					'live_post_mutated'      => false,
					'attribution_confirmed'  => false,
					'edit_url'               => get_edit_post_link( $draft_post_id, 'raw' ),
				),
			),
			200
		);
	}
}
}
