<?php
/**
 * Admin Settings Page View Template (Overview, AI Readiness, Account).
 *
 * Pure presentation template included by `ShowInAI_Admin_Connect_Card::render_settings_page()`.
 * Receives `$view` data array prepared by the controller; performs zero outbound HTTP calls.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_connected        = ! empty( $view['is_connected'] );
$is_attested         = ! empty( $view['is_attested'] );
$site_domain         = (string) ( $view['site_domain'] ?? '' );
$dash_url            = (string) ( $view['dash_url'] ?? ShowInAI_Cloud_API_Client::DEFAULT_DASHBOARD_URL );
$billing_url         = (string) ( $view['billing_url'] ?? ShowInAI_Cloud_API_Client::DEFAULT_BILLING_URL );
$is_free_plan        = ! empty( $view['is_free_plan'] );
$llms_on             = ! empty( $view['llms_on'] );
$indexnow_on         = ! empty( $view['indexnow_on'] );
$bot_sync_on         = ! empty( $view['bot_sync_on'] );
$has_local_readiness = ! empty( $view['has_local_readiness'] );
$indexnow_key        = (string) ( $view['indexnow_key'] ?? '' );
$bot_rows            = is_array( $view['bot_rows'] ?? null ) ? $view['bot_rows'] : array();
$unique_bot_count    = (int) ( $view['unique_bot_count'] ?? 0 );
$summary             = is_array( $view['summary'] ?? null ) ? $view['summary'] : null;
$tab                 = (string) ( $view['tab'] ?? 'overview' );
$connect_err         = (string) ( $view['connect_err'] ?? '' );
$disconnect_failed   = ! empty( $view['disconnect_failed'] );
$last_bot_sync       = (string) ( $view['last_bot_sync'] ?? '' );
$score_raw           = $view['score_raw'] ?? null;
$ring_circ           = (float) ( $view['ring_circ'] ?? 276.46 );
$ring_off            = (float) ( $view['ring_off'] ?? 276.46 );
$ring_col            = (string) ( $view['ring_col'] ?? '#d2d2d7' );
$tab_urls            = is_array( $view['tab_urls'] ?? null ) ? $view['tab_urls'] : array();

$fmt_pct = static function ( $v ) {
	return ( null !== $v && is_numeric( $v ) ) ? $v . '%' : '--';
};
$fmt_num = static function ( $v ) {
	return ( null !== $v && is_numeric( $v ) ) ? (string) $v : '--';
};
?>
<div class="wrap sai-wrap">
	<div class="sai-topbar">
		<div class="sai-brand-row">
			<svg class="sai-brand-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" fill="none" aria-hidden="true">
				<path d="M 34.51 1.00 L 65.49 1.00 C 75.14 1.00 79.96 1.00 85.16 2.64 C 90.83 4.71 95.29 9.17 97.36 14.84 C 99.00 20.04 99.00 24.86 99.00 34.51 L 99.00 65.49 C 99.00 75.14 99.00 79.96 97.36 85.16 C 95.29 90.83 90.83 95.29 85.16 97.36 C 79.96 99.00 75.14 99.00 65.49 99.00 L 34.51 99.00 C 24.86 99.00 20.04 99.00 14.84 97.36 C 9.17 95.29 4.71 90.83 2.64 85.16 C 1.00 79.96 1.00 75.14 1.00 65.49 L 1.00 34.51 C 1.00 24.86 1.00 20.04 2.64 14.84 C 4.71 9.17 9.17 4.71 14.84 2.64 C 20.04 1.00 24.86 1.00 34.51 1.00 Z" fill="#0A0C10" stroke="#FFFFFF" stroke-opacity="0.14" stroke-width="1.2"/>
				<path fill-rule="evenodd" d="M 80.0 50.5 A 30.5 30.5 0 1 0 19.0 50.5 A 30.5 30.5 0 1 0 80.0 50.5 Z M 72.5 45.7 A 18.2 18.2 0 1 1 36.1 45.7 A 18.2 18.2 0 1 1 72.5 45.7 Z" fill="#FFFFFF"/>
			</svg>
			<h1>ShowInAI</h1>
			<?php if ( $is_connected ) : ?>
				<span class="sai-badge sai-badge-ok"><span class="sai-dot"></span><?php echo esc_html( $site_domain ); ?></span>
			<?php else : ?>
				<span class="sai-badge sai-badge-neutral"><span class="sai-dot"></span>Not Connected</span>
			<?php endif; ?>
		</div>
		<div class="sai-actions-bar">
			<?php if ( $is_free_plan ) : ?>
				<a class="sai-btn-upgrade" href="<?php echo esc_url( $billing_url ); ?>" target="_blank" rel="noopener noreferrer">Upgrade Plan &rarr;</a>
			<?php endif; ?>
			<a class="sai-btn-secondary" href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>">New Post</a>
			<?php if ( $is_connected ) : ?>
				<a class="sai-btn-primary" href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Open Dashboard &rarr;</a>
			<?php endif; ?>
		</div>
	</div>

	<nav class="sai-nav" aria-label="ShowInAI sections">
		<a href="<?php echo esc_url( $tab_urls['overview'] ?? '' ); ?>" class="<?php echo 'overview' === $tab ? 'is-active' : ''; ?>">Overview</a>
		<?php if ( $has_local_readiness ) : ?>
			<a href="<?php echo esc_url( $tab_urls['readiness'] ?? '' ); ?>" class="<?php echo 'readiness' === $tab ? 'is-active' : ''; ?>">AI Readiness</a>
		<?php endif; ?>
		<a href="<?php echo esc_url( $tab_urls['settings'] ?? '' ); ?>" class="<?php echo 'settings' === $tab ? 'is-active' : ''; ?>">Account</a>
	</nav>

	<?php if ( $is_connected && ! $is_attested ) : ?>
		<div class="notice notice-warning inline" style="margin:0 0 16px;">
			<p><strong>Re-authorization recommended:</strong> Please disconnect in Account and reconnect with a site API key.</p>
		</div>
	<?php endif; ?>

	<?php if ( 'overview' === $tab ) : ?>
		<?php if ( ! $is_connected ) : ?>
			<div class="sai-card">
				<div class="sai-card-head">
					<div class="sai-card-title-group">
						<h2>Connect ShowInAI</h2>
						<details class="sai-tip">
							<summary aria-label="About connecting">?</summary>
							<div class="sai-tip-body">
								<?php if ( $has_local_readiness ) : ?>
									Optional. Connect your account to see AI search mentions, create AI videos from posts, and share across social channels. Local /llms.txt and IndexNow work without an account.
								<?php else : ?>
									Connect your ShowInAI account with a single-site API key to unlock AI Studio and social publishing inside the WordPress editor.
								<?php endif; ?>
							</div>
						</details>
					</div>
				</div>
				<?php if ( 'owner_scoped_token' === $connect_err ) : ?>
					<div class="notice notice-error inline" style="margin:0 0 14px;">
						<p><strong>Please use a single-site API key</strong> restricted to <?php echo esc_html( $site_domain ); ?>.</p>
					</div>
				<?php elseif ( '' !== $connect_err ) : ?>
					<div class="notice notice-error inline" style="margin:0 0 14px;">
						<p><strong>Could not connect.</strong> Double-check your API key and site URL, then try again.</p>
					</div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sai-connect-row">
					<input type="hidden" name="action" value="showinai_wp_connect" />
					<?php wp_nonce_field( 'showinai_wp_connect' ); ?>
					<input type="password" name="showinai_token" placeholder="Paste your ShowInAI API key" required />
					<button type="submit" class="sai-btn-primary">Connect Account</button>
					<a class="sai-btn-secondary" href="https://www.showinai.com/dashboard/settings/api" target="_blank" rel="noopener noreferrer">Get API Key &rarr;</a>
				</form>
			</div>
		<?php else : ?>
			<div class="sai-card">
				<div class="sai-card-head">
					<div class="sai-card-title-group">
						<h2>AI Search Readiness</h2>
						<details class="sai-tip">
							<summary aria-label="About AI Search Readiness">?</summary>
							<div class="sai-tip-body">
								Shows how easily AI search engines (ChatGPT, Perplexity, Gemini, Google AI) can crawl, understand, and cite your site.
							</div>
						</details>
					</div>
					<a class="sai-btn-secondary" href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Full Report &rarr;</a>
				</div>
				<div class="sai-hero-grid">
					<div class="sai-gauge-box">
						<svg class="sai-gauge-svg" viewBox="0 0 100 100" role="img" aria-label="Readiness score">
							<circle cx="50" cy="50" r="44" fill="none" stroke="#e2e8f0" stroke-width="8" />
							<circle cx="50" cy="50" r="44" fill="none" stroke="<?php echo esc_attr( $ring_col ); ?>" stroke-width="8" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( (string) $ring_circ ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) round( $ring_off, 2 ) ); ?>" transform="rotate(-90 50 50)" />
							<text x="50" y="53" text-anchor="middle" font-size="24" font-weight="700" fill="#0f172a"><?php echo esc_html( null !== $score_raw ? (string) $score_raw : '--' ); ?></text>
							<text x="50" y="69" text-anchor="middle" font-size="10" font-weight="600" fill="#64748b">/ 100</text>
						</svg>
						<div class="sai-gauge-caption">AI Readiness</div>
					</div>
					<div>
						<div class="sai-stat-grid">
							<div class="sai-stat-tile">
								<div class="sai-stat-label">AI Mentions</div>
								<div class="sai-stat-val"><?php echo esc_html( $fmt_pct( $summary['visibility']['mention_rate_pct'] ?? null ) ); ?></div>
							</div>
							<div class="sai-stat-tile">
								<div class="sai-stat-label">AI Citations</div>
								<div class="sai-stat-val"><?php echo esc_html( $fmt_pct( $summary['visibility']['citation_rate_pct'] ?? null ) ); ?></div>
							</div>
							<div class="sai-stat-tile">
								<div class="sai-stat-label">Issues Found</div>
								<div class="sai-stat-val"><?php echo esc_html( $fmt_num( $summary['readiness']['open_blockers_count'] ?? null ) ); ?></div>
							</div>
						</div>
						<div class="sai-actions-bar">
							<a class="sai-btn-primary" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">Optimize &amp; Share Posts</a>
							<?php if ( $has_local_readiness ) : ?>
								<a class="sai-btn-secondary" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">View /llms.txt &rarr;</a>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>

			<?php if ( is_array( $summary ) && ! empty( $summary['top_issues'] ) && is_array( $summary['top_issues'] ) ) : ?>
				<div class="sai-card">
					<div class="sai-card-head">
						<div class="sai-card-title-group">
							<h2>Recommended Fixes</h2>
							<details class="sai-tip">
								<summary aria-label="About Recommended Fixes">?</summary>
								<div class="sai-tip-body">
									Click any item to view step-by-step fix guidance. Fixing high-priority items first improves AI crawler indexing fastest.
								</div>
							</details>
						</div>
					</div>
					<div class="sai-issue-list">
						<?php foreach ( array_slice( $summary['top_issues'], 0, 5 ) as $issue ) : ?>
							<?php
							$sev       = strtolower( (string) ( $issue['severity'] ?? 'medium' ) );
							$sev_class = in_array( $sev, array( 'critical', 'high', 'medium', 'low' ), true ) ? $sev : 'medium';
							$fix       = trim( (string) ( $issue['fix'] ?? '' ) );
							?>
							<details class="sai-issue-details">
								<summary>
									<span class="sai-issue-left">
										<span class="sai-sev sai-sev-<?php echo esc_attr( $sev_class ); ?>"><?php echo esc_html( strtoupper( $sev ) ); ?></span>
										<span class="sai-issue-title"><?php echo esc_html( (string) ( $issue['title'] ?? '' ) ); ?></span>
									</span>
									<?php if ( '' !== $fix ) : ?>
										<span class="sai-issue-toggle">How to fix</span>
									<?php endif; ?>
								</summary>
								<?php if ( '' !== $fix ) : ?>
									<div class="sai-issue-fix"><?php echo esc_html( $fix ); ?></div>
								<?php endif; ?>
							</details>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $has_local_readiness ) : ?>
			<div class="sai-card">
				<div class="sai-card-head">
					<div class="sai-card-title-group">
						<h2>Site Checklist</h2>
					</div>
					<a class="sai-btn-secondary" href="<?php echo esc_url( $tab_urls['readiness'] ?? '' ); ?>">Configure</a>
				</div>
				<div class="sai-checklist">
					<div class="sai-check-row">
						<span class="sai-check-left">
							<span class="sai-check-icon <?php echo $llms_on ? 'sai-check-pass' : 'sai-check-off'; ?>"><?php echo $llms_on ? '&#10003;' : '&ndash;'; ?></span>
							<span>/llms.txt AI Index</span>
						</span>
						<span class="sai-setting-meta"><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">Open /llms.txt &rarr;</a></span>
					</div>
					<div class="sai-check-row">
						<span class="sai-check-left">
							<span class="sai-check-icon <?php echo $indexnow_on ? 'sai-check-pass' : 'sai-check-off'; ?>"><?php echo $indexnow_on ? '&#10003;' : '&ndash;'; ?></span>
							<span>IndexNow Push Notifications</span>
						</span>
						<span class="sai-setting-meta"><?php echo $indexnow_on ? 'Enabled' : 'Off'; ?></span>
					</div>
					<div class="sai-check-row">
						<span class="sai-check-left">
							<span class="sai-check-icon sai-check-pass">&#10003;</span>
							<span>AI Crawler Monitor (7 Days)</span>
						</span>
						<span class="sai-setting-meta"><?php echo esc_html( (string) $unique_bot_count ); ?> <?php echo esc_html( 1 === $unique_bot_count ? 'crawler' : 'crawlers' ); ?> logged</span>
					</div>
				</div>
			</div>
		<?php endif; ?>

	<?php elseif ( 'readiness' === $tab ) : ?>
		<div class="sai-card">
			<div class="sai-card-head">
				<div class="sai-card-title-group">
					<h2>AI Indexing &amp; Discovery</h2>
					<details class="sai-tip">
						<summary aria-label="About AI Indexing">?</summary>
						<div class="sai-tip-body">
							Runs locally on your WordPress server and automatically respects Yoast, Rank Math, AIOSEO, and SEOPress <code>noindex</code> settings.
						</div>
					</details>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sai-local-form">
				<input type="hidden" name="action" value="showinai_wp_save_local" />
				<?php wp_nonce_field( 'showinai_wp_save_local' ); ?>
				<div class="sai-setting-list">
					<div class="sai-setting-row">
						<div class="sai-setting-main">
							<label class="sai-setting-label">
								<input type="checkbox" name="llmstxt_enabled" value="1" <?php checked( $llms_on ); ?> />
								<span>Generate /llms.txt</span>
							</label>
							<details class="sai-tip">
								<summary aria-label="About llms.txt">?</summary>
								<div class="sai-tip-body">Creates a clean Markdown index of your published pages and posts for AI search engines while skipping noindex URLs.</div>
							</details>
						</div>
						<span class="sai-setting-meta"><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer">Open /llms.txt &rarr;</a></span>
					</div>

					<div class="sai-setting-row">
						<div class="sai-setting-main">
							<label class="sai-setting-label">
								<input type="checkbox" name="indexnow_enabled" value="1" <?php checked( $indexnow_on ); ?> />
								<span>Ping IndexNow on Publish</span>
							</label>
							<details class="sai-tip">
								<summary aria-label="About IndexNow">?</summary>
								<div class="sai-tip-body">Notifies search engines immediately when you publish or update a post (6-hour cooldown per URL).</div>
							</details>
						</div>
						<span class="sai-setting-meta">Key <code><?php echo esc_html( substr( $indexnow_key, 0, 12 ) . '...' ); ?></code></span>
					</div>

					<?php if ( $is_connected ) : ?>
						<div class="sai-setting-row">
							<div class="sai-setting-main">
								<label class="sai-setting-label">
									<input type="checkbox" name="bot_sync_enabled" value="1" <?php checked( $bot_sync_on && ! $is_free_plan ); ?> <?php echo $is_free_plan ? 'disabled="disabled"' : ''; ?> />
									<span>Sync AI Crawler Counts</span>
								</label>
								<details class="sai-tip">
									<summary aria-label="About Crawler Sync">?</summary>
									<div class="sai-tip-body">Sends daily aggregated AI crawler counts to ShowInAI. Zero visitor IPs or personal data are ever sent. Requires a paid plan.</div>
								</details>
							</div>
							<span class="sai-setting-meta">
								<?php if ( $is_free_plan ) : ?>
									<a href="<?php echo esc_url( $billing_url ); ?>" target="_blank" rel="noopener noreferrer">Pro plan &rarr;</a>
								<?php elseif ( '' !== $last_bot_sync ) : ?>
									Last sync <?php echo esc_html( substr( $last_bot_sync, 0, 16 ) ); ?>
								<?php else : ?>
									Daily summary
								<?php endif; ?>
							</span>
						</div>
					<?php endif; ?>
				</div>
			</form>

			<div class="sai-actions-bar">
				<button type="submit" form="sai-local-form" class="sai-btn-primary">Save Settings</button>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="showinai_wp_rotate_indexnow" />
					<?php wp_nonce_field( 'showinai_wp_rotate_indexnow' ); ?>
					<button type="submit" class="sai-btn-secondary">Rotate IndexNow Key</button>
				</form>
			</div>
		</div>

		<div class="sai-card">
			<div class="sai-card-head">
				<div class="sai-card-title-group">
					<h2>AI Search Crawlers (Last 7 Days)</h2>
					<details class="sai-tip">
						<summary aria-label="About AI Crawlers">?</summary>
						<div class="sai-tip-body">Checks incoming AI bots against official publisher IP ranges to separate authentic crawlers from spoofed traffic.</div>
					</details>
				</div>
			</div>
			<table class="sai-table">
				<thead>
					<tr>
						<th>Day</th>
						<th>Crawler</th>
						<th>Verified</th>
						<th>Spoofed</th>
						<th>OK</th>
						<th>Errors</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $bot_rows ) ) : ?>
						<tr><td colspan="6" class="sai-empty">No AI crawlers recorded in the last 7 days.</td></tr>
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
		</div>

	<?php else : ?>
		<div class="sai-card">
			<div class="sai-card-head">
				<div class="sai-card-title-group">
					<h2>ShowInAI Account</h2>
				</div>
			</div>
			<?php if ( ! $is_connected ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sai-connect-row">
					<input type="hidden" name="action" value="showinai_wp_connect" />
					<?php wp_nonce_field( 'showinai_wp_connect' ); ?>
					<input type="password" name="showinai_token" placeholder="Paste your ShowInAI API key" required />
					<button type="submit" class="sai-btn-primary">Connect Account</button>
					<a class="sai-btn-secondary" href="https://www.showinai.com/dashboard/settings/api" target="_blank" rel="noopener noreferrer">Get API Key &rarr;</a>
				</form>
			<?php else : ?>
				<?php if ( $disconnect_failed ) : ?>
					<div class="notice notice-warning inline" style="margin:0 0 14px;">
						<p><strong>Could not reach ShowInAI to revoke this key.</strong> Try again or clear locally after revoking it in your dashboard.</p>
					</div>
				<?php endif; ?>
				<div class="sai-conn-summary">
					<div>
						<div class="sai-conn-domain"><?php echo esc_html( $site_domain ); ?></div>
						<div class="sai-conn-sub">Connected to ShowInAI</div>
					</div>
					<a class="sai-btn-secondary" href="<?php echo esc_url( $dash_url ); ?>" target="_blank" rel="noopener noreferrer">Open Dashboard &rarr;</a>
				</div>
				<div class="sai-actions-bar">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="showinai_wp_disconnect" />
						<?php wp_nonce_field( 'showinai_wp_disconnect' ); ?>
						<button type="submit" class="sai-btn-danger">Disconnect Account</button>
					</form>
					<?php if ( $disconnect_failed ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="showinai_wp_disconnect" />
							<input type="hidden" name="force_local" value="1" />
							<?php wp_nonce_field( 'showinai_wp_disconnect' ); ?>
							<button type="submit" class="sai-btn-secondary">Clear Local Connection</button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
