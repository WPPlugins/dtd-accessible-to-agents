<?php
/**
 * Known AI crawlers and agents.
 *
 * This is the ONE place to update when a new bot appears. Each entry:
 *  - name:     Display name.
 *  - operator: Company behind it.
 *  - token:    The User-agent token used in robots.txt.
 *  - ua:       Text to look for in the User-Agent header (case-insensitive),
 *              or null for robots.txt-only tokens that never visit by
 *              themselves (e.g. Google-Extended).
 *  - category: training  = collects content to train AI models
 *              search    = indexes content for AI search / answers
 *              user      = fetches a page because a person asked it to
 *
 * Order matters for detection: more specific UA strings must come before
 * shorter ones they contain.
 *
 * @package AccessibleToAgents
 */

defined( 'ABSPATH' ) || exit;

return array(
	// ---- Training ----
	'gptbot'              => array( 'name' => 'GPTBot', 'operator' => 'OpenAI', 'token' => 'GPTBot', 'ua' => 'GPTBot', 'category' => 'training' ),
	'claudebot'           => array( 'name' => 'ClaudeBot', 'operator' => 'Anthropic', 'token' => 'ClaudeBot', 'ua' => 'ClaudeBot', 'category' => 'training' ),
	'anthropic-ai'        => array( 'name' => 'anthropic-ai', 'operator' => 'Anthropic', 'token' => 'anthropic-ai', 'ua' => 'anthropic-ai', 'category' => 'training' ),
	'google-extended'     => array( 'name' => 'Google-Extended', 'operator' => 'Google', 'token' => 'Google-Extended', 'ua' => null, 'category' => 'training' ),
	'applebot-extended'   => array( 'name' => 'Applebot-Extended', 'operator' => 'Apple', 'token' => 'Applebot-Extended', 'ua' => null, 'category' => 'training' ),
	'ccbot'               => array( 'name' => 'CCBot', 'operator' => 'Common Crawl', 'token' => 'CCBot', 'ua' => 'CCBot', 'category' => 'training' ),
	'meta-externalagent'  => array( 'name' => 'Meta-ExternalAgent', 'operator' => 'Meta', 'token' => 'meta-externalagent', 'ua' => 'meta-externalagent', 'category' => 'training' ),
	'bytespider'          => array( 'name' => 'Bytespider', 'operator' => 'ByteDance', 'token' => 'Bytespider', 'ua' => 'Bytespider', 'category' => 'training' ),
	'cohere-training'     => array( 'name' => 'Cohere training crawler', 'operator' => 'Cohere', 'token' => 'cohere-training-data-crawler', 'ua' => 'cohere-training-data-crawler', 'category' => 'training' ),
	'ai2bot'              => array( 'name' => 'AI2Bot', 'operator' => 'Allen Institute for AI', 'token' => 'AI2Bot', 'ua' => 'AI2Bot', 'category' => 'training' ),
	'diffbot'             => array( 'name' => 'Diffbot', 'operator' => 'Diffbot', 'token' => 'Diffbot', 'ua' => 'Diffbot', 'category' => 'training' ),
	'omgilibot'           => array( 'name' => 'Omgilibot', 'operator' => 'Webz.io', 'token' => 'omgilibot', 'ua' => 'omgilibot', 'category' => 'training' ),
	'timpibot'            => array( 'name' => 'Timpibot', 'operator' => 'Timpi', 'token' => 'Timpibot', 'ua' => 'Timpibot', 'category' => 'training' ),

	// ---- Search indexing ----
	'oai-searchbot'       => array( 'name' => 'OAI-SearchBot', 'operator' => 'OpenAI', 'token' => 'OAI-SearchBot', 'ua' => 'OAI-SearchBot', 'category' => 'search' ),
	'claude-searchbot'    => array( 'name' => 'Claude-SearchBot', 'operator' => 'Anthropic', 'token' => 'Claude-SearchBot', 'ua' => 'Claude-SearchBot', 'category' => 'search' ),
	'perplexitybot'       => array( 'name' => 'PerplexityBot', 'operator' => 'Perplexity', 'token' => 'PerplexityBot', 'ua' => 'PerplexityBot', 'category' => 'search' ),
	'amazonbot'           => array( 'name' => 'Amazonbot', 'operator' => 'Amazon', 'token' => 'Amazonbot', 'ua' => 'Amazonbot', 'category' => 'search' ),
	'duckassistbot'       => array( 'name' => 'DuckAssistBot', 'operator' => 'DuckDuckGo', 'token' => 'DuckAssistBot', 'ua' => 'DuckAssistBot', 'category' => 'search' ),
	'applebot'            => array( 'name' => 'Applebot', 'operator' => 'Apple', 'token' => 'Applebot', 'ua' => 'Applebot', 'category' => 'search' ),

	// ---- User-triggered fetch ----
	'chatgpt-user'        => array( 'name' => 'ChatGPT-User', 'operator' => 'OpenAI', 'token' => 'ChatGPT-User', 'ua' => 'ChatGPT-User', 'category' => 'user' ),
	'claude-user'         => array( 'name' => 'Claude-User', 'operator' => 'Anthropic', 'token' => 'Claude-User', 'ua' => 'Claude-User', 'category' => 'user' ),
	'perplexity-user'     => array( 'name' => 'Perplexity-User', 'operator' => 'Perplexity', 'token' => 'Perplexity-User', 'ua' => 'Perplexity-User', 'category' => 'user' ),
	'meta-externalfetcher' => array( 'name' => 'Meta-ExternalFetcher', 'operator' => 'Meta', 'token' => 'meta-externalfetcher', 'ua' => 'meta-externalfetcher', 'category' => 'user' ),
	'mistralai-user'      => array( 'name' => 'MistralAI-User', 'operator' => 'Mistral', 'token' => 'MistralAI-User', 'ua' => 'MistralAI-User', 'category' => 'user' ),
);
