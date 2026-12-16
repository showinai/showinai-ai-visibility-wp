=== ShowInAI AI Visibility & LLMs.txt ===
Contributors: showinai
Tags: llms.txt, ai seo, indexnow, geo, structured data
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Auto-generate /llms.txt (with Yoast, Rank Math, AIOSEO, and SEOPress noindex sync), push IndexNow updates, and verify real AI search crawlers locally.

== Description ==

[ShowInAI](https://www.showinai.com/) AI Visibility & LLMs.txt prepares your WordPress site for AI answer engines (ChatGPT, Perplexity, Claude, Gemini, and Google AI Overviews) without slowing down your site, injecting front-end footer links, or nagging you with dashboard banners.

**100% Free Local Features (Zero Account Required):**
* **Automatic `/llms.txt` Generation**: Publishes a clean Markdown index of your public pages and posts, automatically excluding drafts, password-protected entries, and `noindex` pages marked by Yoast SEO, Rank Math, AIOSEO, or SEOPress. You can also test your live manifest anytime with the [free online llms.txt validator](https://www.showinai.com/tools/llms-txt-validator/).
* **Opt-In IndexNow Push**: Automatically hosts a rotatable 32-character IndexNow verification key and pings `api.indexnow.org` on publish/update with a 6-hour per-URL cooldown.
* **Local CIDR-Verified AI Bot Analytics**: Verifies `OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `PerplexityBot`, `ClaudeBot`, `Claude-SearchBot`, `Google-Extended`, and `Applebot-Extended` against official published CIDR prefixes. Stores only daily aggregate counts with zero visitor IP or PII storage and automatic 90-day pruning. Pair with our [AI crawler robots.txt checker](https://www.showinai.com/tools/ai-crawler-robots-txt-checker/) to confirm crawler rules.

**Optional Cloud Visibility Connection:**
* Connect your site to a free or paid ShowInAI workspace to view your [4-engine AI brand monitoring](https://www.showinai.com/features/ai-brand-monitoring/) summary and top citation gaps directly in WordPress Settings.

== External Services ==

This plugin makes **zero outbound network requests** until you explicitly enable an opt-in feature or click **Connect** in Settings > ShowInAI:

1. **ShowInAI Integration API (`https://api.showinai.com`)**
   * **When used**: Only when you paste a scoped ShowInAI token and click Connect (handshake & 15-minute cached visibility summary), or when you explicitly enable the opt-in daily AI crawler aggregate sync.
   * **Data sent**: Your site's public domain name, site title, primary locale, and (if opted in) daily aggregated AI searchbot counts (`utc_day`, `bot_name`, hit totals). Zero visitor IP addresses, cookies, or personal user data are ever collected or transmitted.
   * **Terms & Privacy**: [Terms of Service](https://www.showinai.com/terms/) | [Privacy Policy](https://www.showinai.com/privacy/)

2. **IndexNow API (`https://api.indexnow.org`)**
   * **When used**: Only when you explicitly enable the IndexNow toggle in Settings > ShowInAI and publish or update a public post or page.
   * **Data sent**: Your site hostname, generated IndexNow key, key location URL, and the published public post/page URL.
   * **Terms & Privacy**: [IndexNow Protocol Documentation](https://www.indexnow.org/documentation)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/showinai-ai-visibility` or install via WordPress Plugins.
2. Activate the plugin. Visit `/llms.txt` immediately to verify your generated Markdown index.
3. Open **Settings > ShowInAI** to view verified AI crawler statistics, optionally enable IndexNow, or connect your ShowInAI workspace.

== Frequently Asked Questions ==

= Does this plugin phone home before I connect an account? =
No. Zero outbound HTTP requests are made to `showinai.com` unless you explicitly click Connect.

= What happens when I uninstall the plugin? =
The `uninstall.php` handler deletes all `showinai_wp_*` options (including any stored token) and drops the `wp_showinai_bot_daily_stats` table completely.

== Changelog ==

= 1.0.0 =
* Initial release: automatic `/llms.txt` with Yoast/Rank Math/AIOSEO/SEOPress `noindex` sync, opt-in IndexNow pinger with key rotation, local CIDR-verified AI bot daily aggregation, and optional ShowInAI cloud visibility summary card.
