=== DTD: Accessible to Agents ===
Contributors: dannyhearnah
Donate link: https://ko-fi.com/dannythedev
Tags: ai, markdown, llms.txt, robots.txt, crawlers
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Make your site easy and safe for AI agents to read, and see how AI uses your content.

== Description ==

DTD: Accessible to Agents gives AI agents a clean Markdown version of your content and gives you control and insight over how AI uses it. Every feature can be switched on or off under Accessible to Agents → Settings.

* Markdown versions of posts and pages via `/page.md`, `?format=md` or the `Accept: text/markdown` header, plus Markdown post lists for a latest-posts homepage and archives.
* Page-builder cleanup for Elementor, Divi and WPBakery. Add `data-agents-skip` to any element to leave it out.
* Optional "Full page content" mode for themes whose templates add content (such as a page listing posts): uses everything inside `<body>` minus `<header>`, `<footer>` and comments.
* Choose which post types show publish dates and authors.
* FAQ detection (FAQPage JSON-LD, microdata, details/summary, accessible accordions and page-builder accordions) with `faq_count` in the Markdown header, a manual FAQs field and a "Detected FAQs" list in the preview.
* `llms.txt`, optional `llms-full.txt`, a Markdown sitemap at `/sitemap.md` and an API catalog (RFC 9727) at `/.well-known/api-catalog`.
* Agent summary and key facts fields in the editor, with a "See what agents see" preview.
* Agent search at `/ask?query=…` (NLWeb-style JSON or Markdown). Choose WordPress search, the plugin's own full-text index (default), or semantic search with an embedding provider you bring your own key for.
* A read-only MCP server (Model Context Protocol) at `/mcp`, outside the REST API so it still works where the REST API is locked down, so AI assistants can search and read your site, discoverable through an MCP Server Card, `/.well-known/ai-catalog.json` and the API catalog. Its tools are also registered as WordPress Abilities.
* WebMCP (off by default): the same read-only tools for AI agents built into your visitors' browsers, with step-by-step help to join the browsers' origin trial, and a check of each token you paste (site address, trial, expiry).
* A read-only A2A agent (Agent2Agent protocol) at `/a2a` with an Agent Card at `/.well-known/agent-card.json`: other AI agents can message it to search your site or read a page.
* More ways for agents to find you: an Agent Skill (`/.well-known/agent-skills/`), an ARD manifest (`/.well-known/ard.json`) and a Personal Agent Protocol file (`/.well-known/poppy.json`). The Discovery tab checks that every one of these addresses reaches WordPress, and if your server blocks them, tells you how to fix it or what to ask your host.
* AI crawler manager: allow or block training, search and user-triggered bots in robots.txt.
* Content-Signal header and an RSL licence file (/license.xml) stating how your content may be used, plus comment exclusion and redaction rules.
* Site Health checks for common server and cache problems, plus agent accessibility checks: missing alt text, heading problems, vague or empty links, unlabelled buttons and fields, hover-only menus. AI agents read pages much like screen readers, so these fixes help both.
* Insights: which agents visit, which pages they read, what they search for (and which searches find nothing), and how many visitors AI assistants send you. Daily totals only, no IP addresses stored; emails and long numbers in search queries are masked.
* Spots another llms.txt in the way (Yoast SEO, Rank Math or a file in the site root) and offers a one-click fix in an admin notice.
* Works with a real robots.txt file too (from Yoast's file editor, your host or a developer): with one click, the AI crawler rules are added to it in a marked block, kept up to date, and removed again on deactivation. Nothing else in the file changes.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` (run `composer install --no-dev` first when installing from source).
2. Activate the plugin. The Recommended preset is applied.
3. Review Accessible to Agents → Settings and Tools → Site Health.

== Screenshots ==

1. "See what agents see" in the editor: the exact Markdown agents get, the FAQs found on the page, a token estimate and any accessibility problems.
2. The AI agents panel in the block editor: a summary and key facts for agents, manual FAQs, and a switch to hide the page from AI agents.
3. Content settings: Markdown via the Accept header, .md URLs and page-builder cleanup.
4. Policy settings: allow AI search and assistants, block AI training, per bot or with one preset.
5. Search & MCP settings: agent search at /ask and a read-only MCP server.
6. AI Insights: charts of which agents visit, which pages they read, Markdown vs HTML, and visitors arriving from AI assistants, each compared with the previous period. No IP addresses stored.
7. Site Health checks for agents, with the exact fix for your server.

== WP-CLI ==

* `wp accessible-to-agents preview <id> [--fresh]` – show the Markdown for a post.
* `wp accessible-to-agents accessibility <id|url>` – check a page for agent accessibility problems.
* `wp accessible-to-agents faqs <id> [--format=table|json|yaml]` – list the FAQs found on a post and how each was found.
* `wp accessible-to-agents set-api-key <provider> < key.txt` – save an embedding API key, encrypted (`--remove` to delete it).
* `wp accessible-to-agents search-index` – build the agent search index now.
* `wp accessible-to-agents search "<question>" [--engine=wordpress|fulltext|semantic]` – search the site the way agents do.
* `wp accessible-to-agents regenerate` – clear caches and re-render all content.
* `wp accessible-to-agents preset <minimal|recommended|full>` – apply a preset.

== External services ==

Accessible to Agents works without any outside service. Only one optional feature connects to one:

**Semantic search** (Accessible to Agents → Settings → Search & MCP → Search approach: Semantic). It is off unless you choose it, and you bring your own account and API key: any usage is billed to you by the provider you pick. When it is on, the plugin sends:

* the text of your published pages and posts that agents may see (title, summary, key facts and the start of the content), when they are indexed or updated, and
* the search queries agents and visitors send to `/ask` or the MCP search tool (each query is sent once and then cached for a day),

to the provider you select, to turn them into embeddings (lists of numbers used to compare meaning). Nothing else is sent, and no visitor data such as IP addresses.

The providers you can choose (only the one you pick is contacted, at the API address shown):

* OpenAI (`api.openai.com`): terms https://openai.com/policies/terms-of-use/ and privacy policy https://openai.com/policies/privacy-policy/
* Google Gemini API (`generativelanguage.googleapis.com`): terms https://ai.google.dev/gemini-api/terms and privacy policy https://policies.google.com/privacy
* Cloudflare Workers AI (`api.cloudflare.com`): terms https://www.cloudflare.com/service-specific-terms-developer-platform/ and privacy policy https://www.cloudflare.com/privacypolicy/
* Mistral AI (`api.mistral.ai`): terms https://legal.mistral.ai/terms/commercial-terms-of-service and privacy policy https://legal.mistral.ai/terms/privacy-policy
* Voyage AI (`api.voyageai.com`): terms https://www.voyageai.com/tos and privacy policy https://www.voyageai.com/privacy
* Jina AI (`api.jina.ai`): terms and privacy policy https://jina.ai/legal/
* Ollama, or another OpenAI-compatible server: runs at an address you enter, usually your own server, so content goes wherever you host it.

WordPress's AI Client (WordPress 7.0+) can't make embeddings yet, which is why semantic search talks to these providers itself. It still uses the API keys you save in Settings → Connectors (see below).

**Addresses that are only names.** The MCP Server Card (`/mcp/server-card`) names its format with `https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json`, as the MCP specification asks. That address is written into the card as a label: the plugin never fetches it, and nothing is sent there. The same goes for the other format and licence addresses written into discovery files: `https://schemas.agentskills.io/discovery/0.2.0/schema.json` (Agent Skills), `https://rslstandard.org/rsl` (RSL licence) and `https://schema.org` (structured data). The links to Chrome and Edge origin trials on the settings page are ordinary links for you to follow.

**Requests to your own site.** Some features fetch pages from your own site, never from anywhere else: "Full page content" mode, the accessibility check in the editor, Site Health checks and "Check agent addresses". Nothing is sent to a third party.

**Where API keys are kept.** The first of these that has a key is used:

1. The `ACCESSIBLE_TO_AGENTS_EMBEDDING_API_KEY` environment variable or wp-config.php constant (never stored in the database).
2. Settings → Connectors (WordPress 7.0+), where a key can be shared with other plugins. Accessible to Agents adds connectors for Mistral, Voyage AI, Jina AI and Cloudflare; OpenAI and Google use WordPress's own, and their saved keys are taken from WordPress's AI Client (installed with the provider's plugin).
3. The key box in Accessible to Agents's settings. It is stored encrypted (libsodium) with a key derived from your wp-config.php security keys, or from `ACCESSIBLE_TO_AGENTS_ENCRYPTION_KEY` if you define one, so it stays unreadable in database backups and copies. It is never shown again after saving.

== Development ==

Other plugins and themes can add their own data: a section in llms.txt with the `accessible_to_agents_llms_txt_sections` filter, read-only MCP tools with `accessible_to_agents_mcp_tools`, and more. After changing data that isn't stored in posts, call `do_action( 'accessible_to_agents_flush_cache' )` so llms.txt and the Markdown are rebuilt. Every hook is listed in the "For developers" section of the [setup guide](https://accessibletoagents.com/guide#developers).

Tests run against a local WordPress install with the plugin active: `composer install`, then `vendor/bin/phpunit` (set `ACCESSIBLE_TO_AGENTS_WP_LOAD` to another site's `wp-load.php` if needed). Builder snapshots live in `tests/fixtures`; after an intended output change run `UPDATE_FIXTURES=1 vendor/bin/phpunit` and review the diff.

== Changelog ==

= 0.1.0 =
* First release.
