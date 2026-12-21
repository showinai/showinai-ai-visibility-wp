=== AI SEO, LLMs.txt, Blog to Video & Social Auto Poster — ShowInAI ===
Contributors: showinai
Tags: llms.txt, ai seo, indexnow, social media, auto post
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free /llms.txt generator, IndexNow & AI crawler stats, plus AI SEO score, blog-to-video AI, and social media auto poster inside WordPress.

== Description ==

[ShowInAI](https://www.showinai.com/) is an all-in-one WordPress **AI SEO / GEO (Generative Engine Optimization)**, **`/llms.txt` generator**, **blog-to-video AI**, and **social media auto poster** built to grow your brand visibility across ChatGPT, Perplexity, Claude, Gemini, Google AI Overviews, and social platforms—without slowing down your site, injecting front-end footer links, or cluttering your dashboard.

**100% Free Local Features (Zero Account Required):**
* **Automatic `/llms.txt` Generator**: Publishes a clean Markdown index of your public pages and posts, automatically excluding drafts, password-protected entries, and `noindex` pages marked by Yoast SEO, Rank Math, AIOSEO, or SEOPress. Verify your live file anytime with the [free online llms.txt validator](https://www.showinai.com/tools/llms-txt-validator/).
* **Opt-In IndexNow WordPress Push**: Automatically hosts a rotatable 32-character IndexNow verification key and pings `api.indexnow.org` on publish or update with a 6-hour per-URL cooldown.
* **Local CIDR-Verified AI Bot Analytics**: Verifies `OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `PerplexityBot`, `ClaudeBot`, `Claude-SearchBot`, `Google-Extended`, and `Applebot-Extended` against official published CIDR prefixes. Stores only daily aggregate counts with zero visitor IP or PII storage and automatic 90-day pruning. Pair with our [AI crawler robots.txt checker](https://www.showinai.com/tools/ai-crawler-robots-txt-checker/) to confirm crawler rules.
* **Instant On-Page AI SEO & GEO Score (Gutenberg Sidebar)**: Runs 100% locally in your WordPress Block Editor to score heading hierarchy, opening answer capsule readiness, internal links, and structured metadata before you publish.

**Optional Cloud Studio & Multi-Platform Distribution (Requires ShowInAI Account):**
* **4-Engine AI Search Visibility & Citation Tracker**: Connect your site (free monthly self-hosted scan credits included on [ShowInAI Pricing](https://www.showinai.com/pricing/)) to view your [AI brand monitoring](https://www.showinai.com/features/ai-brand-monitoring/) summary and top citation gaps directly in WordPress Settings.
* **Blog to Video AI (Gutenberg Sidebar)**: Turn any WordPress blog post into a short vertical video for YouTube Shorts, TikTok, and Instagram Reels with [ShowInAI AI Video Studio](https://www.showinai.com/features/byoa-video-podcast-studio/).
* **Social Media Auto Poster (28+ Channels)**: Cross-post and auto publish WordPress posts as drafts or scheduled updates to LinkedIn, X, Reddit, Medium, Facebook, Telegram, YouTube, and more via [ShowInAI Multi-Platform Publishing](https://www.showinai.com/features/agent-multi-platform-publishing/). Prefer self-hosted local publishing? Use our open-source MIT CLI [PostZebra](https://postzebra.com/).

== External Services ==

This plugin makes **zero outbound network requests** until you explicitly enable an opt-in feature or click **Connect** in Settings > ShowInAI:

1. **ShowInAI Public API (`https://api.showinai.com`)**
   * **When used**: Only when you paste a scoped ShowInAI token and click Connect (handshake & 15-minute cached visibility summary), when you explicitly trigger a cloud AI video or social auto-post action in the Gutenberg sidebar, or when you explicitly enable the opt-in daily AI crawler aggregate sync.
   * **Data sent**: Your site's public domain name, site title, primary locale, explicitly submitted post title/content when you trigger cloud video or social distribution, and (if opted in) daily aggregated AI searchbot counts (`utc_day`, `bot_name`, hit totals). Zero visitor IP addresses, cookies, or personal user data are ever collected or transmitted.
   * **Terms & Privacy**: [Terms of Service](https://www.showinai.com/terms/) | [Privacy Policy](https://www.showinai.com/privacy/)

2. **IndexNow API (`https://api.indexnow.org`)**
   * **When used**: Only when you explicitly enable the IndexNow toggle in Settings > ShowInAI and publish or update a public post or page.
   * **Data sent**: Your site hostname, generated IndexNow key, key location URL, and the published public post/page URL.
   * **Terms & Privacy**: [IndexNow Protocol Documentation](https://www.indexnow.org/documentation)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/showinai-ai-visibility` or install via WordPress Plugins.
2. Activate the plugin. Visit `/llms.txt` immediately to verify your generated Markdown index.
3. Open **Settings > ShowInAI** to view verified AI crawler statistics, enable IndexNow, or connect your ShowInAI workspace for Gutenberg Blog-to-Video AI and Social Auto Posting.

== Frequently Asked Questions ==

= Does this plugin phone home before I connect an account? =
No. Zero outbound HTTP requests are made to `showinai.com` unless you explicitly click Connect or trigger a cloud action.

= Does this plugin inject "Powered by" links on my public pages? =
Never. Your public theme HTML and footer remain 100% clean.

= What happens when I uninstall the plugin? =
The `uninstall.php` handler deletes all `showinai_wp_*` options (including any stored token) and drops the `wp_showinai_bot_daily_stats` table completely.

== Changelog ==

= 1.0.0 =
* Initial release: automatic `/llms.txt` generator with Yoast/Rank Math/AIOSEO/SEOPress `noindex` sync, opt-in IndexNow pinger with key rotation, local CIDR-verified AI bot daily aggregation, local Gutenberg AI SEO score, and optional ShowInAI cloud blog-to-video AI & social media auto poster.
