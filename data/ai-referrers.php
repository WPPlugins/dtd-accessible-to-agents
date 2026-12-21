<?php
/**
 * AI assistants that send visitors to sites.
 *
 * The ONE place to update when a new assistant appears. Each entry:
 *  - hosts: referrer hostnames (subdomains match too).
 *  - utm:   utm_source values the assistant adds to links.
 *
 * @package AccessibleToAgents
 */

defined( 'ABSPATH' ) || exit;

return array(
	'ChatGPT'    => array( 'hosts' => array( 'chatgpt.com', 'chat.openai.com' ), 'utm' => array( 'chatgpt.com', 'chatgpt' ) ),
	'Perplexity' => array( 'hosts' => array( 'perplexity.ai' ), 'utm' => array( 'perplexity', 'perplexity.ai' ) ),
	'Claude'     => array( 'hosts' => array( 'claude.ai' ), 'utm' => array( 'claude.ai', 'claude' ) ),
	'Gemini'     => array( 'hosts' => array( 'gemini.google.com', 'bard.google.com' ), 'utm' => array( 'gemini' ) ),
	'Copilot'    => array( 'hosts' => array( 'copilot.microsoft.com', 'copilot.cloud.microsoft' ), 'utm' => array( 'copilot', 'copilot.com' ) ),
	'Meta AI'    => array( 'hosts' => array( 'meta.ai' ), 'utm' => array( 'meta.ai' ) ),
	'DeepSeek'   => array( 'hosts' => array( 'chat.deepseek.com' ), 'utm' => array( 'deepseek' ) ),
	'Grok'       => array( 'hosts' => array( 'grok.com' ), 'utm' => array( 'grok', 'grok.com' ) ),
	'Mistral'    => array( 'hosts' => array( 'chat.mistral.ai' ), 'utm' => array( 'mistral', 'chat.mistral.ai' ) ),
	'You.com'    => array( 'hosts' => array( 'you.com' ), 'utm' => array( 'you.com' ) ),
);
