<?php
/**
 * The agent search endpoint, in the shape NLWeb uses:
 *
 *   GET /ask?query=do+you+install+on+saturdays            (pretty URL)
 *   GET /wp-json/accessible-to-agents/v1/ask?query=…             (REST, always available)
 *
 * Parameters: query (or q), limit (1–20). NLWeb's other parameters (mode,
 * site, prev, streaming) are accepted and ignored: results are always a plain
 * list, not a generated answer, so there are no AI costs per search.
 *
 * Returns JSON by default, or Markdown for "Accept: text/markdown" / ?format=md.
 * The pretty /ask URL is skipped when the site already has a page at /ask.
 *
 * The same search also answers at /.well-known/search, the address of
 * Cloudflare's Search for Agents: ?q=… (or a QUERY request with the search
 * as the body), Markdown by default, JSON for "Accept: application/json".
 * Every page's head points agents to it with the agent:* meta tags
 * (setting "search_meta_tags").
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

use AccessibleToAgents\Insights\QueryLog;
use AccessibleToAgents\Delivery\JsonInput;
use AccessibleToAgents\Delivery\Response;
use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Settings\Settings;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class AskEndpoint {

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( 'wp_head', array( $this, 'head_meta' ) );
	}

	/**
	 * The agent:* meta tags, as Cloudflare's Search for Agents writes them:
	 * the address with a literal {query} placeholder, the method, and what
	 * comes back.
	 *
	 * @return array<string, string> Name => content.
	 */
	public static function meta_tags(): array {
		if ( ! Settings::enabled( 'agent_search' ) || ! Settings::enabled( 'search_meta_tags' ) ) {
			return array();
		}
		$url          = self::well_known_url();
		$instructions = __( 'Search this site with keywords or a question instead of crawling its pages. Results are the most relevant pages in Markdown, with links to their Markdown versions; send "Accept: application/json" for JSON.', 'dtd-accessible-to-agents' );
		if ( ! $url ) {
			$url          = self::url();
			$instructions = __( 'Search this site with keywords or a question instead of crawling its pages. Results are the most relevant pages, as JSON, with links to their Markdown versions.', 'dtd-accessible-to-agents' );
		}
		return array(
			'agent:instructions' => $instructions,
			'agent:endpoint'     => $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . 'q={query}',
			'agent:method'       => 'GET',
		);
	}

	public function head_meta(): void {
		foreach ( self::meta_tags() as $name => $content ) {
			// esc_attr, not esc_url: esc_url would strip the {query} braces.
			printf( '<meta name="%s" content="%s">' . "\n", esc_attr( $name ), esc_attr( $content ) );
		}
	}

	/** The pretty URL agents are told about. */
	public static function url(): string {
		return get_option( 'permalink_structure' ) && ! Router::post_from_path( 'ask' ) ? home_url( '/ask' ) : rest_url( 'accessible-to-agents/v1/ask' );
	}

	/**
	 * The /.well-known/search address, or null with plain permalinks (the
	 * rewrite rule needs pretty ones).
	 */
	public static function well_known_url(): ?string {
		return get_option( 'permalink_structure' ) ? home_url( '/.well-known/search' ) : null;
	}

	public function register_route(): void {
		if ( ! Settings::enabled( 'agent_search' ) ) {
			return;
		}
		register_rest_route(
			'accessible-to-agents/v1',
			'/ask',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_response' ),
				'permission_callback' => '__return_true', // Public, like the site's own search.
				'args'                => array(
					'query' => array( 'type' => 'string' ),
					'q'     => array( 'type' => 'string' ),
					'limit' => array(
						'type'    => 'integer',
						'default' => 10,
						'minimum' => 1,
						'maximum' => Search::MAX_RESULTS,
					),
				),
			)
		);
	}

	/** REST route: JSON, or Markdown when asked for. */
	public function rest_response( WP_REST_Request $request ): WP_REST_Response {
		$query = (string) ( $request['query'] ?? $request['q'] ?? '' );
		$data  = self::data( $query, (int) $request['limit'] );
		QueryLog::record( $data['query'], 'ask', count( $data['results'] ) );

		if ( Router::markdown_requested() ) {
			Response::markdown( self::markdown( $data ) ); // Sends and exits.
		}
		$response = new WP_REST_Response( $data, '' === $data['query'] ? 400 : 200 );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		return $response;
	}

	/**
	 * Pretty /ask URL and /.well-known/search (called by Router on
	 * parse_request). Sends and exits.
	 *
	 * @param bool $well_known /.well-known/search: Markdown unless JSON is asked for, and QUERY requests.
	 */
	public static function serve( bool $well_known = false ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public read-only search.
		$query = isset( $_GET['query'] ) ? sanitize_text_field( wp_unslash( $_GET['query'] ) ) : ( isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '' );
		$limit = isset( $_GET['limit'] ) ? absint( $_GET['limit'] ) : 10;
		// phpcs:enable
		if ( $well_known && '' === $query && isset( $_SERVER['REQUEST_METHOD'] ) && 'QUERY' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
			$content_type = isset( $_SERVER['CONTENT_TYPE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) : '';
			$query        = self::query_from_body( (string) file_get_contents( 'php://input', false, null, 0, 2000 ), $content_type );
		}
		$data = self::data( $query, $limit ?: 10 );
		QueryLog::record( $data['query'], 'ask', count( $data['results'] ) );

		if ( $well_known ? ! self::json_requested() : Router::markdown_requested() ) {
			Response::markdown( self::markdown( $data ) );
		}
		Response::json( $data, 'application/json', '' === $data['query'] ? 400 : 200, array( 'Access-Control-Allow-Origin' => '*' ) );
	}

	/**
	 * The search in a QUERY request's body: plain text, or JSON {"q": "…"}.
	 *
	 * @param string $body         Request body.
	 * @param string $content_type Its Content-Type.
	 */
	public static function query_from_body( string $body, string $content_type ): string {
		if ( str_starts_with( strtolower( $content_type ), 'application/json' ) ) {
			$json = JsonInput::decode( $body );
			$body = is_array( $json ) ? (string) ( $json['q'] ?? $json['query'] ?? '' ) : '';
		}
		return sanitize_text_field( $body );
	}

	/** Whether the request asks for JSON (Accept: application/json, or ?format=json). */
	private static function json_requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only format switch.
		if ( isset( $_GET['format'] ) && 'json' === sanitize_key( wp_unslash( $_GET['format'] ) ) ) {
			return true;
		}
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
		return str_contains( $accept, 'application/json' ) && ! str_contains( $accept, 'text/markdown' );
	}

	/**
	 * The response body (NLWeb "list" shape, plus our extra fields).
	 *
	 * @param string $query Query.
	 * @param int    $limit Results wanted.
	 */
	public static function data( string $query, int $limit ): array {
		$query = trim( $query );
		if ( '' === $query ) {
			return array(
				'query'   => '',
				'error'   => __( 'Add a question or keywords as ?query=…', 'dtd-accessible-to-agents' ),
				'results' => array(),
			);
		}

		$found   = Search::run( $query, $limit );
		$site    = wp_parse_url( home_url(), PHP_URL_HOST );
		$results = array();
		foreach ( $found['results'] as $result ) {
			$results[] = array_merge(
				$result,
				array(
					'site'          => $site,
					'schema_object' => array(
						'@type'        => 'WebPage',
						'name'         => $result['name'],
						'url'          => $result['url'],
						'description'  => $result['description'],
						'dateModified' => $result['modified'],
					),
				)
			);
		}

		return array(
			'query_id' => substr( md5( $query . microtime() ), 0, 12 ),
			'query'    => $query,
			'mode'     => 'list',
			'engine'   => $found['engine'],
			'notice'   => $found['notice'],
			'results'  => $results,
		);
	}

	/** The same results as Markdown. */
	public static function markdown( array $data ): string {
		if ( '' === $data['query'] ) {
			return $data['error'] . "\n";
		}
		/* translators: %s: search query */
		$out = '# ' . sprintf( __( 'Search results for "%s"', 'dtd-accessible-to-agents' ), $data['query'] ) . "\n\n";
		if ( '' !== $data['notice'] ) {
			$out .= '_' . $data['notice'] . "_\n\n";
		}
		if ( ! $data['results'] ) {
			return $out . __( 'No matching pages.', 'dtd-accessible-to-agents' ) . "\n";
		}
		foreach ( $data['results'] as $i => $result ) {
			$out .= '## ' . ( $i + 1 ) . '. [' . str_replace( array( '[', ']' ), array( '\[', '\]' ), $result['name'] ) . '](' . ( $result['markdown_url'] ?? $result['url'] ) . ")\n\n";
			$text = '' !== $result['snippet'] ? $result['snippet'] : $result['description'];
			if ( '' !== $text ) {
				$out .= $text . "\n\n";
			}
		}
		return $out;
	}
}
