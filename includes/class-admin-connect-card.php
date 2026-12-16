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

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
		add_action( 'admin_post_showinai_wp_save_local', array( __CLASS__, 'handle_save_local' ) );
		add_action( 'admin_post_showinai_wp_rotate_indexnow', array( __CLASS__, 'handle_rotate_indexnow' ) );
		add_action( 'admin_post_showinai_wp_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_showinai_wp_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	public static function register_settings_page() {
		add_options_page(
			'ShowInAI AI Visibility',
			'ShowInAI',
			'manage_options',
			'showinai-ai-visibility',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	private static function verify_admin_post( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'showinai-ai-visibility' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	public static function handle_save_local() {
		self::verify_admin_post( 'showinai_wp_save_local' );

		$llms_on     = isset( $_POST['llmstxt_enabled'] ) ? '1' : '0';
		$indexnow_on = isset( $_POST['indexnow_enabled'] ) ? '1' : '0';
		$sync_on     = isset( $_POST['bot_sync_enabled'] ) ? '1' : '0';

		update_option( 'showinai_wp_llmstxt_enabled', $llms_on, false );
		update_option( 'showinai_wp_indexnow_enabled', $indexnow_on, false );
		update_option( 'showinai_wp_bot_sync_enabled', $sync_on, false );
		ShowInAI_LLMsTxt_Builder::invalidate_cache();

		wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'updated' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function handle_rotate_indexnow() {
		self::verify_admin_post( 'showinai_wp_rotate_indexnow' );
		ShowInAI_IndexNow_Pinger::rotate_key();
		wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'rotated' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function handle_connect() {
		self::verify_admin_post( 'showinai_wp_connect' );

		$token = isset( $_POST['showinai_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['showinai_token'] ) ) ) : '';
		if ( strlen( $token ) < 16 ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'connect_err' => 'invalid_token' ), admin_url( 'options-general.php' ) ) );
			exit;
		}

		$domain = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$body   = array(
			'channel'         => 'wordpress',
			'domain'          => (string) $domain,
			'site_name'       => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'primary_locale'  => str_replace( '_', '-', get_locale() ),
			'idempotency_key' => 'wp_hs_' . wp_generate_uuid4(),
		);

		$resp = wp_remote_post(
			SHOWINAI_WP_API_BASE . '/v1/integrations/handshake',
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json; charset=utf-8',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'connect_err' => 'handshake_failed' ), admin_url( 'options-general.php' ) ) );
			exit;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( ! is_array( $data ) || empty( $data['site_id'] ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'connect_err' => 'bad_response' ), admin_url( 'options-general.php' ) ) );
			exit;
		}

		update_option( 'showinai_wp_api_token', $token, false );
		update_option( 'showinai_wp_site_id', sanitize_text_field( $data['site_id'] ), false );
		update_option( 'showinai_wp_owner_id', sanitize_text_field( (string) ( $data['owner_id'] ?? '' ) ), false );
		update_option( 'showinai_wp_plan_id', sanitize_text_field( (string) ( $data['plan_id'] ?? 'free_verified_v1' ) ), false );
		update_option( 'showinai_wp_dashboard_url', esc_url_raw( (string) ( $data['dashboard_url'] ?? 'https://www.showinai.com/dashboard' ) ), false );
		delete_option( 'showinai_wp_summary_cache' );

		wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'connected' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function handle_disconnect() {
		self::verify_admin_post( 'showinai_wp_disconnect' );
		$token       = (string) get_option( 'showinai_wp_api_token', '' );
		$force_local = ! empty( $_POST['force_local'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' !== $token && ! $force_local ) {
			$resp = wp_remote_post(
				SHOWINAI_WP_API_BASE . '/v1/integrations/disconnect',
				array(
					'timeout' => 8,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json; charset=utf-8',
					),
					'body'    => '{}',
				)
			);
			$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			// Only clear locally once remote revocation succeeds OR token is already invalid/revoked (401/403).
			if ( ! in_array( $code, array( 200, 204, 401, 403 ), true ) ) {
				wp_safe_redirect(
					add_query_arg(
						array(
							'page'               => 'showinai-ai-visibility',
							'disconnect_failed'  => '1',
						),
						admin_url( 'options-general.php' )
					)
				);
				exit;
			}
		}

		foreach ( array(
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
		update_option( 'showinai_wp_bot_sync_enabled', '0', false );

		wp_safe_redirect( add_query_arg( array( 'page' => 'showinai-ai-visibility', 'disconnected' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * Fetches cached 15-minute visibility summary ONLY when the site is explicitly connected.
	 */
	private static function get_connected_summary() {
		$token   = (string) get_option( 'showinai_wp_api_token', '' );
		$site_id = (string) get_option( 'showinai_wp_site_id', '' );
		if ( '' === $token || '' === $site_id ) {
			return null;
		}
		$cached_at = (int) get_option( 'showinai_wp_summary_cached_at', 0 );
		$cached    = get_option( 'showinai_wp_summary_cache', null );
		if ( is_array( $cached ) && ( time() - $cached_at ) < 900 ) {
			return $cached;
		}

		$resp = wp_remote_get(
			SHOWINAI_WP_API_BASE . '/v1/integrations/sites/' . rawurlencode( $site_id ) . '/summary',
			array(
				'timeout' => 6,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return is_array( $cached ) ? $cached : null;
		}
		$parsed = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( is_array( $parsed ) ) {
			update_option( 'showinai_wp_summary_cache', $parsed, false );
			update_option( 'showinai_wp_summary_cached_at', time(), false );
			return $parsed;
		}
		return null;
	}

	/**
	 * Daily cron sync of aggregated non-PII AI bot crawl counts (runs ONLY when connected AND opted in).
	 */
	public static function cron_sync_bot_crawls() {
		$token   = (string) get_option( 'showinai_wp_api_token', '' );
		$site_id = (string) get_option( 'showinai_wp_site_id', '' );
		$enabled = '1' === (string) get_option( 'showinai_wp_bot_sync_enabled', '0' );
		if ( '' === $token || '' === $site_id || ! $enabled ) {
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
		$resp         = wp_remote_post(
			SHOWINAI_WP_API_BASE . '/v1/integrations/sites/' . rawurlencode( $site_id ) . '/signals/bot-crawls',
			array(
				'timeout' => 8,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json; charset=utf-8',
				),
				'body'    => wp_json_encode(
					array(
						'idempotency_key' => 'wp_bots_' . gmdate( 'Ymd' ) . '_' . substr( md5( $site_id ), 0, 8 ) . '_' . $payload_hash,
						'records'         => $records,
					)
				),
			)
		);
		if ( ! is_wp_error( $resp ) && in_array( (int) wp_remote_retrieve_response_code( $resp ), array( 200, 202 ), true ) ) {
			update_option( 'showinai_wp_last_bot_sync_at', gmdate( 'c' ), false );
		}
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$site_id      = (string) get_option( 'showinai_wp_site_id', '' );
		$is_connected = '' !== $site_id && '' !== (string) get_option( 'showinai_wp_api_token', '' );
		$dash_url     = (string) get_option( 'showinai_wp_dashboard_url', 'https://www.showinai.com/dashboard' );
		$llms_on      = '1' === (string) get_option( 'showinai_wp_llmstxt_enabled', '1' );
		$indexnow_on  = '1' === (string) get_option( 'showinai_wp_indexnow_enabled', '0' );
		$bot_sync_on  = '1' === (string) get_option( 'showinai_wp_bot_sync_enabled', '0' );
		$indexnow_key = ShowInAI_IndexNow_Pinger::ensure_key_exists();
		$bot_rows     = ShowInAI_Bot_Verifier::get_recent_stats( 7 );
		$summary      = $is_connected ? self::get_connected_summary() : null;
		?>
		<div class="wrap">
			<h1>ShowInAI — AI Visibility &amp; LLMs.txt</h1>

			<h2>1. Local AI Readiness Features (100% Free, Zero Account Required)</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="showinai_wp_save_local" />
				<?php wp_nonce_field( 'showinai_wp_save_local' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row">Auto-Generate /llms.txt</th>
						<td>
							<label>
								<input type="checkbox" name="llmstxt_enabled" value="1" <?php checked( $llms_on ); ?> />
								Serve <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">/llms.txt</a> (automatically excludes Yoast, Rank Math, AIOSEO, and SEOPress <code>noindex</code> pages)
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">IndexNow Push (Opt-In)</th>
						<td>
							<label>
								<input type="checkbox" name="indexnow_enabled" value="1" <?php checked( $indexnow_on ); ?> />
								Notify <code>api.indexnow.org</code> on publish/update (6-hour URL cooldown; Key: <code><?php echo esc_html( $indexnow_key ); ?></code>)
							</label>
						</td>
					</tr>
					<?php if ( $is_connected ) : ?>
					<tr>
						<th scope="row">Sync Verified AI Bot Counts (Opt-In)</th>
						<td>
							<label>
								<input type="checkbox" name="bot_sync_enabled" value="1" <?php checked( $bot_sync_on ); ?> />
								Send daily aggregated CIDR-verified AI crawler totals to ShowInAI (zero visitor PII)
							</label>
						</td>
					</tr>
					<?php endif; ?>
				</table>
				<?php submit_button( 'Save Local Settings' ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:24px;">
				<input type="hidden" name="action" value="showinai_wp_rotate_indexnow" />
				<?php wp_nonce_field( 'showinai_wp_rotate_indexnow' ); ?>
				<button type="submit" class="button">Rotate IndexNow Key</button>
			</form>

			<h2>2. Verified AI Search Crawler Activity (Last 7 Days · Local CIDR Check)</h2>
			<table class="widefat striped" style="max-width:780px;margin-bottom:24px;">
				<thead>
					<tr>
						<th>UTC Day</th>
						<th>Crawler</th>
						<th>Verified Hits</th>
						<th>Impostor Hits</th>
						<th>2xx</th>
						<th>4xx / 5xx</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $bot_rows ) ) : ?>
						<tr><td colspan="6">No AI search crawlers recorded in the last 7 days yet.</td></tr>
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

			<h2>3. Optional ShowInAI Cloud Visibility Connection</h2>
			<?php if ( ! $is_connected ) : ?>
				<p>Want to see if ChatGPT, Perplexity, Gemini, and Google AI Overviews actually recommend your brand? Create a free workspace (150 diagnosis credits) at <a href="https://www.showinai.com/dashboard/settings/api" target="_blank" rel="noopener noreferrer">showinai.com</a> and paste a scoped Workspace API Key below. Zero requests are sent to ShowInAI until you click Connect.</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="showinai_wp_connect" />
					<?php wp_nonce_field( 'showinai_wp_connect' ); ?>
					<input type="password" name="showinai_token" class="regular-text" placeholder="Paste scoped ShowInAI Workspace API Key" required />
					<button type="submit" class="button button-primary">Connect ShowInAI Free (150 Credits)</button>
				</form>
			<?php else : ?>
				<?php if ( ! empty( $_GET['disconnect_failed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-warning inline">
						<p><strong>Remote token revocation could not reach ShowInAI.</strong> Please retry Disconnect below (or revoke the key in your ShowInAI Dashboard and clear locally).</p>
					</div>
				<?php endif; ?>
				<p><strong>Connected Site ID:</strong> <code><?php echo esc_html( $site_id ); ?></code> &nbsp;|&nbsp; <a href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Open ShowInAI Dashboard &rarr;</a></p>
				<?php if ( is_array( $summary ) ) : ?>
					<?php
					$completeness = sanitize_text_field( (string) ( $summary['completeness'] ?? 'complete' ) );
					$generated_at = sanitize_text_field( (string) ( $summary['generated_at'] ?? '' ) );
					$stale_at     = sanitize_text_field( (string) ( $summary['stale_at'] ?? '' ) );
					$is_unready   = in_array( $completeness, array( 'upstream_lag', 'missing_credentials', 'stale' ), true );
					?>
					<p>
						<strong>Data Status:</strong> <code><?php echo esc_html( $completeness ); ?></code>
						<?php if ( '' !== $generated_at ) : ?>
							&nbsp;|&nbsp; <strong>Updated:</strong> <?php echo esc_html( $generated_at ); ?>
						<?php endif; ?>
						<?php if ( '' !== $stale_at ) : ?>
							&nbsp;|&nbsp; <strong>Valid Until:</strong> <?php echo esc_html( $stale_at ); ?>
						<?php endif; ?>
					</p>
					<?php if ( $is_unready ) : ?>
						<p><em>Telemetry snapshot is currently <strong><?php echo esc_html( $completeness ); ?></strong>; figures will refresh automatically once upstream sync completes.</em></p>
					<?php else : ?>
						<p>
							<strong>Mention Rate:</strong> <?php echo esc_html( isset( $summary['visibility']['mention_rate_pct'] ) ? $summary['visibility']['mention_rate_pct'] . '%' : 'Pending' ); ?> &nbsp;|&nbsp;
							<strong>Citation Rate:</strong> <?php echo esc_html( isset( $summary['visibility']['citation_rate_pct'] ) ? $summary['visibility']['citation_rate_pct'] . '%' : 'Pending' ); ?> &nbsp;|&nbsp;
							<strong>Readiness Score:</strong> <?php echo esc_html( isset( $summary['readiness']['score'] ) ? (string) $summary['readiness']['score'] : 'Pending' ); ?> &nbsp;|&nbsp;
							<strong>Scanned Pages:</strong> <?php echo esc_html( (string) ( $summary['readiness']['scanned_pages'] ?? 0 ) ); ?> &nbsp;|&nbsp;
							<strong>Open Blockers:</strong> <?php echo esc_html( (string) ( $summary['readiness']['open_blockers_count'] ?? 0 ) ); ?> &nbsp;|&nbsp;
							<strong>Blocked AI Bots:</strong> <?php echo esc_html( isset( $summary['readiness']['ai_bots_blocked_count'] ) ? (string) $summary['readiness']['ai_bots_blocked_count'] : 'Pending' ); ?>
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $summary['top_issues'] ) && is_array( $summary['top_issues'] ) ) : ?>
						<h3>Top Technical GEO Fixes</h3>
						<ul style="list-style:disc;margin-left:20px;">
							<?php foreach ( array_slice( $summary['top_issues'], 0, 5 ) as $issue ) : ?>
								<li>
									<strong>[<?php echo esc_html( strtoupper( (string) ( $issue['severity'] ?? 'medium' ) ) ); ?>] <?php echo esc_html( (string) ( $issue['title'] ?? '' ) ); ?></strong>
									<?php if ( ! empty( $issue['fix'] ) ) : ?>
										&mdash; <?php echo esc_html( (string) $issue['fix'] ); ?>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px;">
					<input type="hidden" name="action" value="showinai_wp_disconnect" />
					<?php wp_nonce_field( 'showinai_wp_disconnect' ); ?>
					<button type="submit" class="button">Disconnect &amp; Revoke Token</button>
				</form>
				<?php if ( ! empty( $_GET['disconnect_failed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
						<input type="hidden" name="action" value="showinai_wp_disconnect" />
						<input type="hidden" name="force_local" value="1" />
						<?php wp_nonce_field( 'showinai_wp_disconnect' ); ?>
						<button type="submit" class="button button-link-delete">Force Clear Local Token Only</button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
