<?php
/**
 * Turns text into embedding vectors with the provider the admin chose
 * (data/embedding-providers.php). Used by semantic search only.
 *
 * Three API shapes cover every provider:
 *  - openai:     POST {url}/embeddings            OpenAI, Mistral, Voyage, Jina, Ollama, custom
 *  - gemini:     POST {url}/models/{model}:batchEmbedContents
 *  - cloudflare: POST {url}/accounts/{account}/ai/run/{model}
 *
 * Vectors are scaled to length 1, so comparing two of them is a plain dot product.
 *
 * Why not the WordPress AI Client (wp_ai_client_prompt(), core since 7.0)? As of
 * WordPress 7.1 it can check for embedding support but has no method to
 * generate embeddings, and providers come from separate plugins. Switch to it
 * (as one more provider choice) once core can generate embeddings.
 *
 * API keys come from Search\Credentials (environment, wp-config.php, WordPress
 * Connectors, or the plugin's encrypted storage).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

use AccessibleToAgents\Settings\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Embeddings {

	/** Texts sent per request. Well under every provider's limit. */
	public const BATCH_SIZE = 16;

	private const TIMEOUT = 30;

	private string $provider_id;
	private array $provider;
	private string $url;
	private string $model;
	private string $key;
	private string $account;

	/**
	 * @param string $provider_id Key in data/embedding-providers.php.
	 * @param string $url         API base URL, "" for the provider's default.
	 * @param string $model       Model, "" for the provider's default.
	 * @param string $key         API key.
	 * @param string $account     Account ID (Cloudflare).
	 */
	public function __construct( string $provider_id, string $url = '', string $model = '', string $key = '', string $account = '' ) {
		$providers         = self::providers();
		$this->provider_id = isset( $providers[ $provider_id ] ) ? $provider_id : 'openai';
		$this->provider    = $providers[ $this->provider_id ];
		$this->url         = untrailingslashit( '' !== $url ? $url : $this->provider['url'] );
		$this->model       = '' !== $model ? $model : $this->provider['model'];
		$this->key         = $key;
		$this->account     = $account;
	}

	/** The provider configured in the settings. */
	public static function from_settings(): self {
		$provider = (string) Settings::get( 'embedding_provider' );
		return new self(
			$provider,
			(string) Settings::get( 'embedding_url' ),
			(string) Settings::get( 'embedding_model' ),
			Credentials::api_key( $provider ),
			(string) Settings::get( 'embedding_account_id' )
		);
	}

	/** All providers, filterable with accessible_to_agents_embedding_providers. */
	public static function providers(): array {
		$providers = require ACCESSIBLE_TO_AGENTS_DIR . 'data/embedding-providers.php';
		return (array) apply_filters( 'accessible_to_agents_embedding_providers', $providers );
	}

	/** What's missing before this provider can be used, or "" when it's ready. */
	public function missing_setting(): string {
		if ( '' === $this->url ) {
			return __( 'API URL', 'dtd-accessible-to-agents' );
		}
		if ( '' === $this->model ) {
			return __( 'model', 'dtd-accessible-to-agents' );
		}
		if ( 'required' === $this->provider['key'] && '' === $this->key ) {
			return __( 'API key', 'dtd-accessible-to-agents' );
		}
		if ( 'cloudflare' === $this->provider['adapter'] && '' === $this->account ) {
			return __( 'Cloudflare account ID', 'dtd-accessible-to-agents' );
		}
		return '';
	}

	/**
	 * Identifies the vectors this setup makes. Vectors from different providers
	 * or models can't be compared, so stored vectors with another signature are
	 * ignored (and rebuilt).
	 */
	public function signature(): string {
		$size = $this->provider['dimensions'][1] ?? 0;
		return substr( $this->provider_id . ':' . $this->model . ':' . $size, 0, 100 );
	}

	/**
	 * Embed texts.
	 *
	 * @param string[] $texts   Texts, at most BATCH_SIZE.
	 * @param string   $purpose "document" (page content) or "query" (a search).
	 * @return float[][]|WP_Error One vector per text, in the same order.
	 */
	public function embed( array $texts, string $purpose ) {
		$missing = $this->missing_setting();
		if ( '' !== $missing ) {
			/* translators: %s: missing setting, e.g. "API key" */
			return new WP_Error( 'accessible_to_agents_embeddings_setup', sprintf( __( 'Semantic search needs a %s.', 'dtd-accessible-to-agents' ), $missing ) );
		}

		$texts = array_values( $texts );
		switch ( $this->provider['adapter'] ) {
			case 'gemini':
				$vectors = $this->embed_gemini( $texts, $purpose );
				break;
			case 'cloudflare':
				$vectors = $this->embed_cloudflare( $texts );
				break;
			default:
				$vectors = $this->embed_openai( $texts, $purpose );
		}

		if ( is_wp_error( $vectors ) ) {
			return $vectors;
		}
		if ( count( $vectors ) !== count( $texts ) ) {
			return new WP_Error( 'accessible_to_agents_embeddings_response', __( 'The embedding provider returned an unexpected response.', 'dtd-accessible-to-agents' ) );
		}
		return array_map( array( self::class, 'normalise' ), $vectors );
	}

	/** OpenAI-style: { model, input: [...] } → data[].embedding. */
	private function embed_openai( array $texts, string $purpose ) {
		$body = array(
			'model' => $this->model,
			'input' => $texts,
		);
		$body    = $this->add_options( $body, $purpose );
		$headers = '' !== $this->key ? array( 'Authorization' => 'Bearer ' . $this->key ) : array();

		$data = $this->post( $this->url . '/embeddings', $body, $headers );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = (array) ( $data['data'] ?? array() );
		usort( $rows, static fn( $a, $b ) => ( $a['index'] ?? 0 ) <=> ( $b['index'] ?? 0 ) );
		return array_map( static fn( $row ) => (array) ( $row['embedding'] ?? array() ), $rows );
	}

	/** Gemini: one request item per text → embeddings[].values. */
	private function embed_gemini( array $texts, string $purpose ) {
		$requests = array();
		foreach ( $texts as $text ) {
			$requests[] = $this->add_options(
				array(
					'model'   => 'models/' . $this->model,
					'content' => array( 'parts' => array( array( 'text' => $text ) ) ),
				),
				$purpose
			);
		}
		$data = $this->post(
			$this->url . '/models/' . rawurlencode( $this->model ) . ':batchEmbedContents',
			array( 'requests' => $requests ),
			array( 'x-goog-api-key' => $this->key )
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array_map( static fn( $row ) => (array) ( $row['values'] ?? array() ), (array) ( $data['embeddings'] ?? array() ) );
	}

	/** Cloudflare Workers AI: { text: [...] } → result.data. */
	private function embed_cloudflare( array $texts ) {
		$data = $this->post(
			$this->url . '/accounts/' . rawurlencode( $this->account ) . '/ai/run/' . $this->model, // Model names contain "/" on purpose.
			array( 'text' => $texts ),
			array( 'Authorization' => 'Bearer ' . $this->key )
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return (array) ( $data['result']['data'] ?? array() );
	}

	/** Add the provider's "shorter vectors" and "document or query" options to a request. */
	private function add_options( array $body, string $purpose ): array {
		if ( $this->provider['dimensions'] ) {
			list( $field, $size ) = $this->provider['dimensions'];
			$body[ $field ]       = $size;
		}
		if ( $this->provider['purpose'] ) {
			list( $field, $document, $query ) = $this->provider['purpose'];
			$body[ $field ]                   = 'query' === $purpose ? $query : $document;
		}
		return $body;
	}

	/**
	 * POST JSON, return the decoded response or an error with the provider's message.
	 *
	 * wp_remote_post (not wp_safe_remote_post) because Ollama and custom servers
	 * usually run on localhost or the local network. Only admins can set the URL.
	 */
	private function post( string $url, array $body, array $headers ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code > 299 || ! is_array( $data ) ) {
			$message = is_array( $data ) ? self::error_message( $data ) : '';
			return new WP_Error(
				'accessible_to_agents_embeddings_http',
				/* translators: 1: provider name, 2: HTTP status, 3: error message from the provider */
				trim( sprintf( __( '%1$s returned HTTP %2$d. %3$s', 'dtd-accessible-to-agents' ), $this->provider['label'], $code, $message ) )
			);
		}
		return $data;
	}

	/** Pull a readable message out of the different error shapes providers use. */
	private static function error_message( array $data ): string {
		$candidates = array( $data['error']['message'] ?? null, $data['errors'][0]['message'] ?? null, $data['detail'] ?? null, $data['message'] ?? null, is_string( $data['error'] ?? null ) ? $data['error'] : null );
		foreach ( $candidates as $message ) {
			if ( is_string( $message ) && '' !== $message ) {
				return mb_substr( wp_strip_all_tags( $message ), 0, 300 );
			}
		}
		return '';
	}

	/**
	 * Scale a vector to length 1.
	 *
	 * @param array $vector Numbers.
	 * @return float[]
	 */
	public static function normalise( array $vector ): array {
		$vector = array_map( 'floatval', array_values( $vector ) );
		$length = sqrt( array_sum( array_map( static fn( $x ) => $x * $x, $vector ) ) );
		return $length > 0 ? array_map( static fn( $x ) => $x / $length, $vector ) : $vector;
	}
}
