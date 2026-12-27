=== AI SEO, LLMs.txt, Blog to Video & Social Auto Poster — ShowInAI ===
Contributors: showinai
Tags: llms.txt, ai seo, indexnow, social media, auto post
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free /llms.txt generator, IndexNow & AI crawler stats, plus AI SEO score, blog-to-video AI, and social media auto poster inside WordPress.

== Description ==

[ShowInAI](https://www.showinai.com/) is an all-in-one WordPress **AI SEO / GEO**, **`/llms.txt` generator**, **blog-to-video AI**, and **social media auto poster** built to grow brand visibility across ChatGPT, Perplexity, Claude, Gemini, Google AI Overviews, and social platforms—without slowing down your site or injecting front-end footer links.

**100% Free Local Features (Zero Account Required):**
* **Automatic `/llms.txt` Generator**: Publishes a clean Markdown index excluding drafts and Yoast, Rank Math, AIOSEO, or SEOPress `noindex` pages. Verify anytime with our [free llms.txt validator](https://www.showinai.com/tools/llms-txt-validator/).
* **Opt-In IndexNow Push**: Hosts a rotatable 32-character verification key and pings `api.indexnow.org` on publish with a 6-hour per-URL cooldown.
* **Local CIDR-Verified AI Bot Analytics**: Verifies `OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `PerplexityBot`, `ClaudeBot`, `Google-Extended`, and `Applebot-Extended` with zero visitor IP or PII storage.

**Optional Cloud Studio & Multi-Platform Distribution:**
* **4-Engine AI Visibility**: View [AI brand monitoring](https://www.showinai.com/features/ai-brand-monitoring/) and citation gaps in the **ShowInAI** admin menu.
* **Blog to Video AI**: Turn posts into vertical Shorts, Reels, and TikTok videos via [ShowInAI Blog to Video AI](https://www.showinai.com/integrations/blog-to-video-ai/).
* **Social Media Auto Poster**: Cross-post across 25+ channels via [ShowInAI Multi-Platform Publishing](https://www.showinai.com/features/agent-multi-platform-publishing/), or use our MIT open-source CLI [PostZebra](https://postzebra.com/).

== External Services ==

This plugin makes **zero outbound network requests** until you explicitly enable an opt-in feature or click **Connect** in the **ShowInAI** admin menu:

1. **ShowInAI Public API (`https://api.showinai.com`)**
   * **When used**: Only when you paste a scoped ShowInAI token and click Connect, or when you explicitly trigger a cloud action inside the WordPress Block Editor.
   * **Data sent**: Your site's public domain name, site title, primary locale, and any post title/content you explicitly submit for cloud video generation or multi-platform publishing. Zero visitor IP addresses, cookies, or personal user data are ever collected.
   * **Terms & Privacy**: [Terms of Service](https://www.showinai.com/terms/) | [Privacy Policy](https://www.showinai.com/privacy/)

2. **IndexNow API (`https://api.indexnow.org`)**
   * **When used**: Only when you explicitly enable the IndexNow toggle in the **ShowInAI** admin menu and publish or update a public post or page.
   * **Data sent**: Your site hostname, generated IndexNow key, key location URL, and the published public post/page URL.
   * **Terms & Privacy**: [IndexNow Protocol Documentation](https://www.indexnow.org/documentation)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/showinai-ai-visibility` or install via WordPress Plugins.
2. Activate the plugin and open **ShowInAI** in the WordPress admin sidebar (or the Block Editor sidebar) to configure.

== Frequently Asked Questions ==

= Does this plugin phone home before I connect an account? =
No. Zero outbound HTTP requests are made unless you explicitly click Connect or trigger a cloud action.

= Does this plugin inject "Powered by" links on my public pages? =
Never. Your public theme HTML and footer remain 100% clean.

= What happens when I uninstall the plugin? =
The `uninstall.php` handler deletes all `showinai_wp_*` options and cleans up plugin data completely (unless another ShowInAI plugin is still active on the same site).

== Changelog ==

= 1.0.1 =
* Security hardening: AES-256-GCM integration token encryption at rest, strict `X-Content-Type-Options: nosniff` on `/llms.txt`, and XSS/SSRF validation guards.
* Co-install safety across all ShowInAI & PostZebra WordPress flavors and synchronized Block Editor Studio rules.

= 1.0.0 =
* Initial release of AI SEO, LLMs.txt, Blog to Video & Social Auto Poster — ShowInAI.
