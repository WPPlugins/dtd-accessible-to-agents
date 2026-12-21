<?php
/**
 * Embedding providers for semantic search. Bring your own key: the site admin
 * signs up with the provider and pays it directly (or uses a free tier, or
 * runs Ollama themselves). The plugin never has costs of its own.
 *
 * This is the ONE place to update when a provider changes its API or default
 * model. Each entry:
 *  - label:      Name shown in the settings.
 *  - adapter:    How to call it: "openai" (OpenAI-style /embeddings API), "gemini" or "cloudflare".
 *  - url:        API base URL ("" = the admin must enter one).
 *  - model:      Default model (the admin can change it).
 *  - key:        "required", "optional" or "none".
 *  - dimensions: [ request field name, size ] to ask for shorter vectors, or null if the API has no such option.
 *                Shorter vectors make searching faster; quality loss at these sizes is small.
 *  - purpose:    [ request field name, document value, query value ] when the API wants to
 *                know whether it is embedding a page or a search query, or null.
 *  - connector:  Where the key can live in WordPress's Settings → Connectors (7.0+), or null:
 *                id (the connector to read), plus name, env (constant / environment
 *                variable name) and credentials_url for connectors this plugin
 *                registers when nothing else has (see Search\Credentials).
 *
 * Each provider's terms and privacy links are listed in readme.txt ("External services").
 *
 * @package AccessibleToAgents
 */

defined( 'ABSPATH' ) || exit;

return array(
	'openai'     => array(
		'label'      => 'OpenAI',
		'adapter'    => 'openai',
		'url'        => 'https://api.openai.com/v1',
		'model'      => 'text-embedding-3-small',
		'key'        => 'required',
		'dimensions' => array( 'dimensions', 512 ),
		'purpose'    => null,
		'connector'  => array( 'id' => 'openai' ), // Registered by WordPress core.
	),
	'gemini'     => array(
		'label'      => 'Google Gemini',
		'adapter'    => 'gemini',
		'url'        => 'https://generativelanguage.googleapis.com/v1beta',
		'model'      => 'gemini-embedding-001',
		'key'        => 'required',
		'dimensions' => array( 'outputDimensionality', 768 ),
		'purpose'    => array( 'taskType', 'RETRIEVAL_DOCUMENT', 'RETRIEVAL_QUERY' ),
		'connector'  => array( 'id' => 'google' ), // Registered by WordPress core.
	),
	'cloudflare' => array(
		'label'      => 'Cloudflare Workers AI',
		'adapter'    => 'cloudflare',
		'url'        => 'https://api.cloudflare.com/client/v4',
		'model'      => '@cf/baai/bge-m3',
		'key'        => 'required',
		'dimensions' => null,
		'purpose'    => null,
		'connector'  => array(
			'id'              => 'cloudflare',
			'name'            => 'Cloudflare Workers AI',
			'env'             => 'CLOUDFLARE_API_TOKEN',
		),
	),
	'mistral'    => array(
		'label'      => 'Mistral',
		'adapter'    => 'openai',
		'url'        => 'https://api.mistral.ai/v1',
		'model'      => 'mistral-embed',
		'key'        => 'required',
		'dimensions' => null,
		'purpose'    => null,
		'connector'  => array(
			'id'              => 'mistral',
			'name'            => 'Mistral AI',
			'env'             => 'MISTRAL_API_KEY',
			'credentials_url' => 'https://console.mistral.ai/api-keys',
		),
	),
	'voyage'     => array(
		'label'      => 'Voyage AI',
		'adapter'    => 'openai',
		'url'        => 'https://api.voyageai.com/v1',
		'model'      => 'voyage-3.5',
		'key'        => 'required',
		'dimensions' => array( 'output_dimension', 512 ),
		'purpose'    => array( 'input_type', 'document', 'query' ),
		'connector'  => array(
			'id'   => 'voyage',
			'name' => 'Voyage AI',
			'env'  => 'VOYAGE_API_KEY',
		),
	),
	'jina'       => array(
		'label'      => 'Jina AI',
		'adapter'    => 'openai',
		'url'        => 'https://api.jina.ai/v1',
		'model'      => 'jina-embeddings-v3',
		'key'        => 'required',
		'dimensions' => array( 'dimensions', 512 ),
		'purpose'    => array( 'task', 'retrieval.passage', 'retrieval.query' ),
		'connector'  => array(
			'id'   => 'jina',
			'name' => 'Jina AI',
			'env'  => 'JINA_API_KEY',
		),
	),
	'ollama'     => array(
		'label'      => 'Ollama (self-hosted)',
		'adapter'    => 'openai',
		'url'        => 'http://localhost:11434/v1',
		'model'      => 'nomic-embed-text',
		'key'        => 'none',
		'dimensions' => null,
		'purpose'    => null,
		'connector'  => null, // No key.
	),
	'custom'     => array(
		'label'      => 'Other OpenAI-compatible API',
		'adapter'    => 'openai',
		'url'        => '',
		'model'      => '',
		'key'        => 'optional',
		'dimensions' => null,
		'purpose'    => null,
		'connector'  => null, // Any server: key stored by this plugin.
	),
);
