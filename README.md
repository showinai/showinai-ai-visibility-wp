# ShowInAI AI Visibility & LLMs.txt (WordPress Plugin)

Open-source GPLv2 WordPress plugin by [ShowInAI](https://www.showinai.com/) that prepares WordPress sites for AI answer engines (**ChatGPT, Perplexity, Claude, Gemini, and Google AI Overviews**) with zero front-end bloat and zero silent telemetry.

## 100% Free Local Features (No Account Required)

- **Automatic `/llms.txt` Generation**: Publishes a clean Markdown index of public posts and pages, automatically excluding drafts, password-protected pages, and `noindex` entries from **Yoast SEO, Rank Math, AIOSEO, and SEOPress**. Validate your live output anytime with the [free online llms.txt validator](https://www.showinai.com/tools/llms-txt-validator/).
- **Opt-In IndexNow Push**: Automatically hosts a rotatable 32-character IndexNow verification key and pings `api.indexnow.org` on publish/update with a 6-hour per-URL cooldown.
- **Local CIDR-Verified AI Bot Analytics**: Verifies `OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `PerplexityBot`, `ClaudeBot`, `Claude-SearchBot`, `Google-Extended`, and `Applebot-Extended` against official published IP ranges. Stores only daily aggregate counts (zero visitor IPs or PII) with automatic 90-day pruning. Verify your site's crawler policy with the [AI Crawler robots.txt Checker](https://www.showinai.com/tools/ai-crawler-robots-txt-checker/).
- **Zero Front-End Link Injection**: Never injects `Powered by` links, tracking pixels, or scripts into your public pages.

## Optional ShowInAI Cloud Visibility Card

Optionally connect a free or paid [ShowInAI](https://www.showinai.com/pricing/) workspace under **Settings > ShowInAI** to view your [4-engine AI brand monitoring](https://www.showinai.com/features/ai-brand-monitoring/) summary, technical [AI readiness audit](https://www.showinai.com/features/ai-readiness-audit/) score, and top citation gaps directly inside WordPress. Disconnecting immediately revokes the scoped API token remotely and clears local options.

## Installation

1. Download `showinai-ai-visibility.zip` from [Releases](https://github.com/showinai/showinai-ai-visibility-wp/releases).
2. In WordPress Admin, go to **Plugins > Add New > Upload Plugin** and activate.
3. Visit `/llms.txt` on your site and open **Settings > ShowInAI**.

## Related Official Tools

- Looking for **ChatGPT, Claude, Claude Code, Codex, or Cursor MCP skills**? See [`showinai-agent-skills`](https://github.com/showinai/showinai-agent-skills) and [ShowInAI Hosted MCP Documentation](https://www.showinai.com/features/mcp-indexnow-integrations/).

## License & Privacy

- License: GPLv2 or later (`https://www.gnu.org/licenses/gpl-2.0.html`)
- Privacy Policy: https://www.showinai.com/privacy/
- Terms of Service: https://www.showinai.com/terms/
- Support: https://www.showinai.com/contact/ (`support@showinai.com`)
