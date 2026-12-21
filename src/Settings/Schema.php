<?php
/**
 * Settings schema: every setting, its tab, type, label and default value.
 *
 * All settings live in ONE option array (see Settings::OPTION). This class is
 * the single source of truth for what keys exist and what they default to.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Settings;

defined( 'ABSPATH' ) || exit;

final class Schema {

	/** Tabs on the settings page, in display order. */
	public static function tabs(): array {
		return array(
			'content'   => __( 'Content', 'dtd-accessible-to-agents' ),
			'discovery' => __( 'Discovery', 'dtd-accessible-to-agents' ),
			'policy'    => __( 'Policy', 'dtd-accessible-to-agents' ),
			'search'    => __( 'Search & MCP', 'dtd-accessible-to-agents' ),
			'insights'  => __( 'Insights', 'dtd-accessible-to-agents' ),
			'advanced'  => __( 'Advanced', 'dtd-accessible-to-agents' ),
		);
	}

	/**
	 * Default values. These are the "Recommended" preset.
	 */
	public static function defaults(): array {
		return array(
			'preset'                  => 'recommended',

			// Content.
			'markdown_accept'         => true,
			'markdown_slug_urls'      => true,
			'markdown_query_fallback' => true,
			'markdown_listings'       => true,
			'builder_cleanup'         => true,
			'include_media'           => true,
			'include_alt_text'        => true,
			'include_tables'          => true,
			'include_modified_date'   => true,
			'date_post_types'         => array( 'post' ),
			'author_post_types'       => array( 'post' ),
			'full_page_content'       => false,
			'collapse_duplicates'     => false,
			'agent_fields'            => true,
			'faq_count'               => true,
			'faq_manual'              => true,
			'faq_preview_list'        => true,
			'faq_heading_heuristic'   => false,
			'faq_custom_selectors'    => false,
			'faq_selector_item'       => '',
			'faq_selector_question'   => '',
			'faq_selector_answer'     => '',
			'post_types'              => array( 'post', 'page' ),

			// Discovery.
			'alternate_links'         => true,
			'llms_txt'                => true,
			'llms_full_txt'           => false,
			'markdown_sitemap'        => true,
			'api_catalog'             => true,
			'agent_skills'            => true,
			'ard_manifest'            => true,
			'poppy'                   => true,
			'pinned_posts'            => array(),
			'business_facts'          => false,
			'business'                => array(
				'name'          => '',
				'type'          => 'Organization',
				'description'   => '',
				'address'       => '',
				'phone'         => '',
				'email'         => '',
				'opening_hours' => '',
				'same_as'       => '',
			),

			// Policy.
			'crawler_manager'         => true,
			'crawler_preset'          => 'search_no_training',
			'crawler_rules'           => array(),
			'content_signal'          => true,
			'content_signals'         => array(
				'search'   => true,
				'ai_input' => true,
				'ai_train' => false,
			),
			'rsl_license'             => true,
			'rsl_attribution'         => true,
			'rsl_contact'             => '',
			'exclude_comments'        => true,
			'respect_noindex'         => true,
			'excluded_terms'          => array(),
			'redact_emails'           => false,
			'redact_phrases'          => '',

			// Search & MCP.
			'agent_search'            => true,
			'search_meta_tags'        => true,
			'search_engine'           => 'fulltext',
			'embedding_provider'      => 'openai',
			'embedding_account_id'    => '',
			'embedding_url'           => '',
			'embedding_model'         => '',
			'semantic_hourly_limit'   => 100,
			'mcp_server'              => true,
			'a2a_agent'               => true,
			'webmcp'                  => false,
			'webmcp_origin_trial'     => '',

			// Insights.
			'analytics'               => true,
			'referral_tracking'       => true,
			'log_search_queries'      => true,
			'retention_days'          => 90,

			// Advanced.
			'site_health'             => true,
			'accessibility_checks'    => true,
			'cache_markdown'          => true,
		);
	}

	/**
	 * Field definitions used to build the settings UI and sanitise input.
	 *
	 * Keys match defaults(). "type" decides both rendering and sanitising.
	 */
	public static function fields(): array {
		return array(
			// ---- Content ----
			'markdown_accept'         => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Markdown via Accept header', 'dtd-accessible-to-agents' ),
				'description' => __( 'Serve Markdown when a request sends "Accept: text/markdown".', 'dtd-accessible-to-agents' ),
			),
			'markdown_slug_urls'      => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( '/slug.md URLs', 'dtd-accessible-to-agents' ),
				'description' => __( 'Add ".md" to any page or post URL to get its Markdown version.', 'dtd-accessible-to-agents' ),
			),
			'markdown_query_fallback' => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( '?format=md fallback', 'dtd-accessible-to-agents' ),
				'description' => __( 'Also serve Markdown when "?format=md" is added to a URL. Works even when .md URLs are blocked by the server.', 'dtd-accessible-to-agents' ),
			),
			'markdown_listings'       => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Homepage and archives', 'dtd-accessible-to-agents' ),
				'description' => __( 'Also serve Markdown (via ?format=md or the Accept header) on a latest-posts homepage and on category, tag, author and date archives: a list of the posts on the page, each linking to its own Markdown.', 'dtd-accessible-to-agents' ),
			),
			'builder_cleanup'         => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Page-builder cleanup', 'dtd-accessible-to-agents' ),
				'description' => __( 'Remove Elementor, Divi and WPBakery wrappers, leftover shortcodes, empty elements, scripts and styles.', 'dtd-accessible-to-agents' ),
			),
			'include_media'           => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Include media', 'dtd-accessible-to-agents' ),
				'description' => __( 'Keep images, video, audio and embeds (as links). When off, no media is output at all.', 'dtd-accessible-to-agents' ),
			),
			'include_alt_text'        => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Include image alt text', 'dtd-accessible-to-agents' ),
				'description' => __( 'Describe images with their alt text. Only applies when media is included.', 'dtd-accessible-to-agents' ),
			),
			'include_tables'          => array(
				'tab'   => 'content',
				'type'  => 'toggle',
				'label' => __( 'Keep tables as Markdown tables', 'dtd-accessible-to-agents' ),
			),
			'full_page_content'       => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Full page content', 'dtd-accessible-to-agents' ),
				'description' => __( 'Off: only the editor content (the_content). On: everything inside <body> as visitors see it, minus <header> and <footer> elements and the comments area. Use it when your theme\'s templates add content, such as a page that lists posts. Pages are fetched from your own site, then cached. In either mode, add data-agents-skip to any element to leave it out.', 'dtd-accessible-to-agents' ),
			),
			'date_post_types'         => array(
				'tab'         => 'content',
				'type'        => 'post_types',
				'label'       => __( 'Show dates for', 'dtd-accessible-to-agents' ),
				'description' => __( 'Add the published (and last-modified) date to the Markdown header for these post types.', 'dtd-accessible-to-agents' ),
			),
			'author_post_types'       => array(
				'tab'         => 'content',
				'type'        => 'post_types',
				'label'       => __( 'Show authors for', 'dtd-accessible-to-agents' ),
				'description' => __( 'Add the author\'s name to the Markdown header for these post types.', 'dtd-accessible-to-agents' ),
			),
			'include_modified_date'   => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Include last-modified date', 'dtd-accessible-to-agents' ),
				'description' => __( 'Only for post types that show dates.', 'dtd-accessible-to-agents' ),
			),
			'collapse_duplicates'     => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Collapse duplicate blocks', 'dtd-accessible-to-agents' ),
				'description' => __( 'Leave out paragraphs that already appeared earlier on the page. Useful for landing pages that repeat the same text in several sections.', 'dtd-accessible-to-agents' ),
			),
			'agent_fields'            => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Agent summary and key facts', 'dtd-accessible-to-agents' ),
				'description' => __( 'Adds "Agent summary" and "Key facts" fields to the editor. The summary becomes the description in the Markdown header; key facts appear below the title.', 'dtd-accessible-to-agents' ),
			),
			'faq_count'               => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'FAQ count in header', 'dtd-accessible-to-agents' ),
				'description' => __( 'Add "faq_count" to the Markdown front matter when a page has FAQs, so agents know to look for them.', 'dtd-accessible-to-agents' ),
			),
			'faq_manual'              => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Manual FAQs field', 'dtd-accessible-to-agents' ),
				'description' => __( 'Adds a "FAQs for agents" field to the editor. Questions there are added to the Markdown under "Frequently asked questions" (unless the page already shows them).', 'dtd-accessible-to-agents' ),
			),
			'faq_preview_list'        => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Detected FAQs in preview', 'dtd-accessible-to-agents' ),
				'description' => __( 'List the FAQs found on a page, and how they were found, in the editor\'s "See what agents see" preview.', 'dtd-accessible-to-agents' ),
			),
			'faq_heading_heuristic'   => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Treat "?" headings as FAQs', 'dtd-accessible-to-agents' ),
				'description' => __( 'Count a heading ending in "?" and the text below it as a FAQ. Catches hand-made FAQ sections, but also headings like "Why choose us?".', 'dtd-accessible-to-agents' ),
			),
			'faq_custom_selectors'    => array(
				'tab'         => 'content',
				'type'        => 'toggle',
				'label'       => __( 'Custom FAQ selectors', 'dtd-accessible-to-agents' ),
				'description' => __( 'Find FAQs in your theme\'s own markup, using the CSS selectors below.', 'dtd-accessible-to-agents' ),
			),
			'faq_selector_item'       => array(
				'tab'         => 'content',
				'type'        => 'selector',
				'label'       => __( 'FAQ item selector', 'dtd-accessible-to-agents' ),
				'description' => __( 'The element wrapping one question and its answer, e.g. ".faq-item". Supports tag, .class, #id, [attr="value"], "a b" and "a > b".', 'dtd-accessible-to-agents' ),
			),
			'faq_selector_question'   => array(
				'tab'         => 'content',
				'type'        => 'selector',
				'label'       => __( 'Question selector', 'dtd-accessible-to-agents' ),
				'description' => __( 'The question, inside an item, e.g. ".faq-question".', 'dtd-accessible-to-agents' ),
			),
			'faq_selector_answer'     => array(
				'tab'         => 'content',
				'type'        => 'selector',
				'label'       => __( 'Answer selector', 'dtd-accessible-to-agents' ),
				'description' => __( 'The answer, inside an item, e.g. ".faq-answer".', 'dtd-accessible-to-agents' ),
			),
			'post_types'              => array(
				'tab'         => 'content',
				'type'        => 'post_types',
				'label'       => __( 'Included post types', 'dtd-accessible-to-agents' ),
				'description' => __( 'Only these post types get Markdown versions and appear in llms.txt.', 'dtd-accessible-to-agents' ),
			),

			// ---- Discovery ----
			'alternate_links'         => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'Advertise Markdown versions', 'dtd-accessible-to-agents' ),
				'description' => __( 'Adds <link rel="alternate" type="text/markdown"> to the page head and a matching Link header.', 'dtd-accessible-to-agents' ),
			),
			'llms_txt'                => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'llms.txt', 'dtd-accessible-to-agents' ),
				'description' => __( 'A short guide to your site for AI agents at /llms.txt.', 'dtd-accessible-to-agents' ),
			),
			'llms_full_txt'           => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'llms-full.txt', 'dtd-accessible-to-agents' ),
				'description' => __( 'All included content in one file at /llms-full.txt. Can be large on big sites.', 'dtd-accessible-to-agents' ),
			),
			'markdown_sitemap'        => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'Markdown sitemap', 'dtd-accessible-to-agents' ),
				'description' => __( 'A list of every Markdown URL at /sitemap.md.', 'dtd-accessible-to-agents' ),
			),
			'api_catalog'             => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'API catalog', 'dtd-accessible-to-agents' ),
				'description' => __( 'Lists your site\'s APIs (the WordPress REST API, plus any added by other plugins) at /.well-known/api-catalog, and points to it from the homepage.', 'dtd-accessible-to-agents' ),
			),
			'agent_skills'            => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'Agent Skill', 'dtd-accessible-to-agents' ),
				'description' => __( 'Publishes a skill (SKILL.md) at /.well-known/agent-skills/ that teaches AI agents how to search and read your site, in the Agent Skills format.', 'dtd-accessible-to-agents' ),
			),
			'ard_manifest'            => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'ARD manifest', 'dtd-accessible-to-agents' ),
				'description' => __( 'Lists your MCP server, A2A agent and Agent Skill at /.well-known/ard.json (Agentic Resource Discovery, a draft standard), so AI tools searching for resources can find them.', 'dtd-accessible-to-agents' ),
			),
			'poppy'                   => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'Personal Agent Protocol (poppy.json)', 'dtd-accessible-to-agents' ),
				'description' => __( 'Publishes /.well-known/poppy.json, telling personal AI agents they may browse your site and use its read-only MCP server. No sign-in is offered.', 'dtd-accessible-to-agents' ),
			),
			'pinned_posts'            => array(
				'tab'         => 'discovery',
				'type'        => 'posts',
				'label'       => __( 'Key pages', 'dtd-accessible-to-agents' ),
				'description' => __( 'Pinned at the top of llms.txt. Hold Ctrl / Cmd to pick several.', 'dtd-accessible-to-agents' ),
			),
			'business_facts'          => array(
				'tab'         => 'discovery',
				'type'        => 'toggle',
				'label'       => __( 'Business facts', 'dtd-accessible-to-agents' ),
				'description' => __( 'Publishes the facts below at /about.md and as JSON-LD on the home page.', 'dtd-accessible-to-agents' ),
			),
			'business'                => array(
				'tab'   => 'discovery',
				'type'  => 'business',
				'label' => __( 'Business details', 'dtd-accessible-to-agents' ),
			),

			// ---- Policy ----
			'crawler_manager'         => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'AI crawler manager', 'dtd-accessible-to-agents' ),
				'description' => __( 'Adds allow / block rules for AI crawlers to robots.txt.', 'dtd-accessible-to-agents' ),
			),
			'crawler_preset'          => array(
				'tab'     => 'policy',
				'type'    => 'select',
				'label'   => __( 'Crawler policy', 'dtd-accessible-to-agents' ),
				'options' => array(
					'search_no_training' => __( 'Search & answers, no training', 'dtd-accessible-to-agents' ),
					'allow_all'          => __( 'Allow all AI crawlers', 'dtd-accessible-to-agents' ),
					'block_all'          => __( 'Block all AI crawlers', 'dtd-accessible-to-agents' ),
					'custom'             => __( 'Custom (choose per bot below)', 'dtd-accessible-to-agents' ),
				),
			),
			'crawler_rules'           => array(
				'tab'   => 'policy',
				'type'  => 'bot_rules',
				'label' => __( 'Per-bot rules', 'dtd-accessible-to-agents' ),
			),
			'content_signal'          => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'Content-Signal', 'dtd-accessible-to-agents' ),
				'description' => __( 'Sends a Content-Signal header (and robots.txt line) saying how your content may be used.', 'dtd-accessible-to-agents' ),
			),
			'content_signals'         => array(
				'tab'   => 'policy',
				'type'  => 'signals',
				'label' => __( 'Allowed uses', 'dtd-accessible-to-agents' ),
			),
			'rsl_license'             => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'Licence file (RSL)', 'dtd-accessible-to-agents' ),
				'description' => __( 'Publishes your allowed uses as a machine-readable licence at /license.xml (the RSL standard), linked from robots.txt, every page and every Markdown file. AI companies are not yet obliged to follow it, but it records your terms in the format the industry has agreed.', 'dtd-accessible-to-agents' ),
			),
			'rsl_attribution'         => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'Ask for attribution', 'dtd-accessible-to-agents' ),
				'description' => __( 'The licence says allowed uses must credit your site.', 'dtd-accessible-to-agents' ),
			),
			'rsl_contact'             => array(
				'tab'         => 'policy',
				'type'        => 'text',
				'label'       => __( 'Licensing contact', 'dtd-accessible-to-agents' ),
				'description' => __( 'Optional email address or web page for licensing enquiries, e.g. from AI companies that want to use your content for training.', 'dtd-accessible-to-agents' ),
			),
			'exclude_comments'        => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'Exclude comments and user content', 'dtd-accessible-to-agents' ),
				'description' => __( 'Keeps visitor comments out of the Markdown.', 'dtd-accessible-to-agents' ),
				'warning_off' => __( 'Warning: comments are written by anyone. Showing them to AI agents lets visitors plant instructions that agents may follow (prompt injection).', 'dtd-accessible-to-agents' ),
			),
			'respect_noindex'         => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'Respect noindex', 'dtd-accessible-to-agents' ),
				'description' => __( 'Exclude content marked noindex in Yoast SEO, Rank Math or SEOPress.', 'dtd-accessible-to-agents' ),
			),
			'excluded_terms'          => array(
				'tab'         => 'policy',
				'type'        => 'terms',
				'label'       => __( 'Excluded categories', 'dtd-accessible-to-agents' ),
				'description' => __( 'Posts in these categories are never shown to agents.', 'dtd-accessible-to-agents' ),
			),
			'redact_emails'           => array(
				'tab'         => 'policy',
				'type'        => 'toggle',
				'label'       => __( 'Redact email addresses', 'dtd-accessible-to-agents' ),
				'description' => __( 'Replace email addresses in Markdown with [email redacted].', 'dtd-accessible-to-agents' ),
			),
			'redact_phrases'          => array(
				'tab'         => 'policy',
				'type'        => 'textarea',
				'label'       => __( 'Redact phrases', 'dtd-accessible-to-agents' ),
				'description' => __( 'One word or phrase per line. Each is replaced with [redacted] in Markdown.', 'dtd-accessible-to-agents' ),
			),

			// ---- Search & MCP ----
			'agent_search'            => array(
				'tab'         => 'search',
				'type'        => 'toggle',
				'label'       => __( 'Agent search', 'dtd-accessible-to-agents' ),
				'description' => __( 'Lets agents search your site at /ask?query=… and get back the most relevant pages, with links to their Markdown.', 'dtd-accessible-to-agents' ),
			),
			'search_meta_tags'        => array(
				'tab'         => 'search',
				'type'        => 'toggle',
				'label'       => __( 'Advertise search in page head', 'dtd-accessible-to-agents' ),
				'description' => __( 'Adds agent:endpoint, agent:method and agent:instructions meta tags to every page, pointing agents to your search at /.well-known/search, as Cloudflare\'s Search for Agents does. Needs agent search on.', 'dtd-accessible-to-agents' ),
			),
			'search_engine'           => array(
				'tab'         => 'search',
				'type'        => 'select',
				'label'       => __( 'Search approach', 'dtd-accessible-to-agents' ),
				'options'     => \AccessibleToAgents\Search\Search::engines(),
				'description' => __( 'Full-text builds its own index of your content in the background. Semantic search also sends your published content and visitors\' search queries to the provider you choose below.', 'dtd-accessible-to-agents' ),
			),
			'embedding_provider'      => array(
				'tab'         => 'search',
				'type'        => 'select',
				'label'       => __( 'Embedding provider', 'dtd-accessible-to-agents' ),
				'options'     => wp_list_pluck( \AccessibleToAgents\Search\Embeddings::providers(), 'label' ),
				'description' => __( 'Bring your own key: you sign up with the provider and any usage is billed by them to you. Ollama runs on your own server, so nothing leaves it.', 'dtd-accessible-to-agents' ),
				'show_if'     => array( 'search_engine' => array( 'semantic' ) ),
			),
			'embedding_api_key'       => array(
				'tab'         => 'search',
				'type'        => 'secret',
				'label'       => __( 'API key', 'dtd-accessible-to-agents' ),
				'show_if'     => array(
					'search_engine'      => array( 'semantic' ),
					'embedding_provider' => array( 'openai', 'gemini', 'cloudflare', 'mistral', 'voyage', 'jina', 'custom' ),
				),
			),
			'embedding_account_id'    => array(
				'tab'         => 'search',
				'type'        => 'text',
				'label'       => __( 'Cloudflare account ID', 'dtd-accessible-to-agents' ),
				'show_if'     => array(
					'search_engine'      => array( 'semantic' ),
					'embedding_provider' => array( 'cloudflare' ),
				),
			),
			'embedding_url'           => array(
				'tab'         => 'search',
				'type'        => 'url',
				'label'       => __( 'API URL', 'dtd-accessible-to-agents' ),
				'description' => __( 'Leave empty for the provider\'s default. For Ollama, the address of your Ollama server followed by /v1, e.g. http://localhost:11434/v1.', 'dtd-accessible-to-agents' ),
				'show_if'     => array(
					'search_engine'      => array( 'semantic' ),
					'embedding_provider' => array( 'ollama', 'custom' ),
				),
			),
			'embedding_model'         => array(
				'tab'         => 'search',
				'type'        => 'text',
				'label'       => __( 'Model', 'dtd-accessible-to-agents' ),
				'description' => __( 'Leave empty for the provider\'s recommended model. Changing it rebuilds the index.', 'dtd-accessible-to-agents' ),
				'show_if'     => array( 'search_engine' => array( 'semantic' ) ),
			),
			'semantic_hourly_limit'   => array(
				'tab'         => 'search',
				'type'        => 'number',
				'label'       => __( 'Semantic searches per hour', 'dtd-accessible-to-agents' ),
				'description' => __( 'Caps what searches can cost you. Repeated questions are cached and don\'t count. Above the limit, search falls back to full-text until the hour is over.', 'dtd-accessible-to-agents' ),
				'min'         => 10,
				'max'         => 10000,
				'show_if'     => array( 'search_engine' => array( 'semantic' ) ),
			),
			'mcp_server'              => array(
				'tab'         => 'search',
				'type'        => 'toggle',
				'label'       => __( 'MCP server', 'dtd-accessible-to-agents' ),
				'description' => __( 'Lets AI assistants connect to your site as a read-only MCP server (search, read pages, list content, FAQs). It only ever shows content agents can already see.', 'dtd-accessible-to-agents' ),
			),
			'webmcp'                  => array(
				'tab'         => 'search',
				'type'        => 'toggle',
				'label'       => __( 'WebMCP', 'dtd-accessible-to-agents' ),
				'description' => __( 'Offers the same read-only tools to AI agents built into your visitors\' browsers (search, read this page, FAQs, and any tools your add-ons add), through WebMCP. A draft standard: Chrome and Edge only switch it on for sites in their origin trial, so add your trial token below.', 'dtd-accessible-to-agents' ),
			),
			'webmcp_origin_trial'     => array(
				'tab'         => 'search',
				'type'        => 'textarea',
				'label'       => __( 'WebMCP origin trial tokens', 'dtd-accessible-to-agents' ),
				'description' => __( 'One per line, e.g. Chrome\'s and Edge\'s. "Setting up WebMCP" at the top of this tab shows how to get one, and checks the tokens you paste here.', 'dtd-accessible-to-agents' ),
			),
			'a2a_agent'               => array(
				'tab'         => 'search',
				'type'        => 'toggle',
				'label'       => __( 'A2A agent', 'dtd-accessible-to-agents' ),
				'description' => __( 'A read-only agent at /a2a that other AI agents can message using the Agent2Agent protocol (A2A): send a question to search your site, or a page address to read it. Described by an Agent Card at /.well-known/agent-card.json.', 'dtd-accessible-to-agents' ),
			),

			// ---- Insights ----
			'analytics'               => array(
				'tab'         => 'insights',
				'type'        => 'toggle',
				'label'       => __( 'Agent analytics', 'dtd-accessible-to-agents' ),
				'description' => __( 'Count visits from AI agents and crawlers. Daily totals only: no IP addresses or full user agents are stored.', 'dtd-accessible-to-agents' ),
			),
			'referral_tracking'       => array(
				'tab'         => 'insights',
				'type'        => 'toggle',
				'label'       => __( 'AI referral tracking', 'dtd-accessible-to-agents' ),
				'description' => __( 'Count visitors arriving from ChatGPT, Perplexity, Claude, Gemini, Copilot and others.', 'dtd-accessible-to-agents' ),
			),
			'log_search_queries'      => array(
				'tab'         => 'insights',
				'type'        => 'toggle',
				'label'       => __( 'Log search queries', 'dtd-accessible-to-agents' ),
				'description' => __( 'Record what agents search for through /ask and the MCP server, and how many results each search found, so you can see what they ask and where your content has gaps. Email addresses and long numbers are masked before saving; no IP addresses are stored.', 'dtd-accessible-to-agents' ),
			),
			'retention_days'          => array(
				'tab'         => 'insights',
				'type'        => 'number',
				'label'       => __( 'Keep stats for (days)', 'dtd-accessible-to-agents' ),
				'min'         => 7,
				'max'         => 730,
			),

			// ---- Advanced ----
			'site_health'             => array(
				'tab'         => 'advanced',
				'type'        => 'toggle',
				'label'       => __( 'Site Health checks', 'dtd-accessible-to-agents' ),
				'description' => __( 'Adds checks to Tools → Site Health for common server and cache problems.', 'dtd-accessible-to-agents' ),
			),
			'accessibility_checks'    => array(
				'tab'         => 'advanced',
				'type'        => 'toggle',
				'label'       => __( 'Agent accessibility checks', 'dtd-accessible-to-agents' ),
				'description' => __( 'Check pages for things that stop AI agents (and screen readers) understanding them: missing alt text, skipped headings, vague links, unlabelled buttons and fields, hover-only menus. Shown in Site Health and the editor preview.', 'dtd-accessible-to-agents' ),
			),
			'cache_markdown'          => array(
				'tab'         => 'advanced',
				'type'        => 'toggle',
				'label'       => __( 'Cache Markdown', 'dtd-accessible-to-agents' ),
				'description' => __( 'Store rendered Markdown until the post is next saved.', 'dtd-accessible-to-agents' ),
			),
		);
	}

	/**
	 * Sanitise a single submitted value according to its field type.
	 *
	 * @param array $field   Field definition from fields().
	 * @param mixed $value   Raw submitted value (null when absent, e.g. unticked checkbox).
	 * @param mixed $default Fallback value.
	 * @return mixed
	 */
	public static function sanitize_field( array $field, $value, $default ) {
		switch ( $field['type'] ) {
			case 'toggle':
				return ! empty( $value );

			case 'post_types':
				$allowed = array_keys( self::available_post_types() );
				return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), $allowed ) );

			case 'posts':
			case 'terms':
				return array_values( array_filter( array_map( 'absint', (array) $value ) ) );

			case 'select':
				$value = sanitize_key( (string) $value );
				return array_key_exists( $value, $field['options'] ) ? $value : $default;

			case 'bot_rules':
				$rules = array();
				foreach ( (array) $value as $bot_id => $rule ) {
					if ( in_array( $rule, array( 'allow', 'block' ), true ) ) {
						$rules[ sanitize_key( $bot_id ) ] = $rule;
					}
				}
				return $rules;

			case 'signals':
				$value = (array) $value;
				return array(
					'search'   => ! empty( $value['search'] ),
					'ai_input' => ! empty( $value['ai_input'] ),
					'ai_train' => ! empty( $value['ai_train'] ),
				);

			case 'textarea':
				return sanitize_textarea_field( (string) $value );

			case 'text':
				return trim( sanitize_text_field( (string) $value ) );

			case 'url':
				return esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );

			case 'selector':
				$value = trim( sanitize_text_field( (string) $value ) );
				if ( '' !== $value && null === \AccessibleToAgents\Markdown\Faq\Selector::to_xpath( $value ) ) {
					/* translators: %s: CSS selector. */
					add_settings_error( Settings::OPTION, 'accessible_to_agents_selector', sprintf( __( 'The selector "%s" uses syntax that isn\'t supported, so it was not saved.', 'dtd-accessible-to-agents' ), $value ) );
					return $default;
				}
				return $value;

			case 'number':
				$number = absint( $value );
				return max( $field['min'] ?? 0, min( $field['max'] ?? PHP_INT_MAX, $number ? $number : (int) $default ) );

			case 'business':
				$value = (array) $value;
				$types = array_keys( self::business_types() );
				return array(
					'name'          => sanitize_text_field( $value['name'] ?? '' ),
					'type'          => in_array( $value['type'] ?? '', $types, true ) ? $value['type'] : 'Organization',
					'description'   => sanitize_textarea_field( $value['description'] ?? '' ),
					'address'       => sanitize_textarea_field( $value['address'] ?? '' ),
					'phone'         => sanitize_text_field( $value['phone'] ?? '' ),
					'email'         => sanitize_email( $value['email'] ?? '' ),
					'opening_hours' => sanitize_textarea_field( $value['opening_hours'] ?? '' ),
					'same_as'       => implode( "\n", array_filter( array_map( 'esc_url_raw', preg_split( '/\R/', (string) ( $value['same_as'] ?? '' ) ) ) ) ),
				);
		}

		return $default;
	}

	/** Public post types that can be included (attachments make no sense here). */
	public static function available_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/** schema.org types offered for business facts. */
	public static function business_types(): array {
		return array(
			'Organization'  => __( 'Organization', 'dtd-accessible-to-agents' ),
			'LocalBusiness' => __( 'Local business', 'dtd-accessible-to-agents' ),
			'Store'         => __( 'Shop / store', 'dtd-accessible-to-agents' ),
			'Restaurant'    => __( 'Restaurant', 'dtd-accessible-to-agents' ),
			'ProfessionalService' => __( 'Professional service', 'dtd-accessible-to-agents' ),
		);
	}
}
