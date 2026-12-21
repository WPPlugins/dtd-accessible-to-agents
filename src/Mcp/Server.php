<?php
/**
 * A small, read-only MCP server (Model Context Protocol) over Streamable HTTP:
 *
 *   POST /mcp                                    JSON-RPC requests → JSON responses
 *   GET  /mcp                                    405 (no event stream is offered)
 *
 * The same server also answers at /wp-json/accessible-to-agents/v1/mcp. /mcp is
 * advertised because many sites (and security plugins) block the REST API for
 * visitors who aren't logged in. The REST URL is used when permalinks are plain
 * or the site has its own page at /mcp.
 *
 * Supports the initialize handshake of protocol versions 2025-11-25,
 * 2025-06-18 and 2025-03-26, which current clients use. Requests in the newer
 * stateless style (2026-07-28) get the spec's "unsupported protocol version"
 * error listing these versions, which tells the client to retry with one of them.
 *
 * Stateless: no sessions, every request stands alone. No login needed: the
 * tools only return content agents can already read (see Tools).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Mcp;

use AccessibleToAgents\Delivery\JsonInput;
use AccessibleToAgents\Settings\Settings;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Server {

	/** Protocol versions we speak, newest first. */
	public const PROTOCOL_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26' );

	// JSON-RPC error codes.
	private const PARSE_ERROR          = -32700;
	private const INVALID_REQUEST      = -32600;
	private const METHOD_NOT_FOUND     = -32601;
	private const INVALID_PARAMS       = -32602;
	private const UNSUPPORTED_PROTOCOL = -32022;

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/** The URL agents should use: /mcp when possible, otherwise the REST route. */
	public static function url(): string {
		return self::pretty_urls() ? home_url( '/mcp' ) : rest_url( 'accessible-to-agents/v1/mcp' );
	}

	/** Can /mcp be used? Needs pretty permalinks, and no page of the site's own at /mcp. */
	public static function pretty_urls(): bool {
		return get_option( 'permalink_structure' ) && ! \AccessibleToAgents\Delivery\Router::post_from_path( 'mcp' );
	}

	public function register_routes(): void {
		if ( ! Settings::enabled( 'mcp_server' ) ) {
			return;
		}
		register_rest_route(
			'accessible-to-agents/v1',
			'/mcp',
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Public, read-only.
			)
		);
		register_rest_route(
			'accessible-to-agents/v1',
			'/mcp/server-card',
			array(
				'methods'             => 'GET',
				'callback'            => array( ServerCard::class, 'serve_card' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle one HTTP request to the MCP endpoint. Sends the response and exits,
	 * because MCP needs exact status codes and bodies the REST API would wrap.
	 */
	public function handle( WP_REST_Request $request ): void {
		$this->handle_http(
			sanitize_text_field( $request->get_method() ),
			sanitize_text_field( (string) $request->get_header( 'origin' ) ),
			sanitize_text_field( (string) $request->get_header( 'mcp_protocol_version' ) ),
			$request->get_body()
		);
	}

	/** Handle a request to the /mcp URL (called by Router). Sends and exits. */
	public function handle_current_request(): void {
		$this->handle_http(
			isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET',
			isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '',
			isset( $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ) ) : '',
			// The raw JSON body: handle_http() decodes it with JsonInput::decode(),
			// which sanitizes every value in it as it is decoded.
			(string) file_get_contents( 'php://input' )
		);
	}

	/**
	 * Handle one HTTP request, whichever URL it came in on. Sends and exits.
	 *
	 * @param string $method         HTTP method.
	 * @param string $origin         Origin header ("" when absent).
	 * @param string $header_version MCP-Protocol-Version header ("" when absent).
	 * @param string $body           Request body.
	 */
	private function handle_http( string $method, string $origin, string $header_version, string $body ): void {
		if ( 'POST' !== $method ) {
			self::send( 405, null, array( 'Allow' => 'POST' ) );
		}
		if ( ! self::origin_allowed( $origin ) ) {
			self::send( 403, self::error( null, self::INVALID_REQUEST, 'Origin not allowed.' ) );
		}

		if ( '' !== $header_version && ! in_array( $header_version, self::PROTOCOL_VERSIONS, true ) ) {
			self::send( 400, self::unsupported_version( null, $header_version ) );
		}

		$message = JsonInput::decode( $body ); // Every value sanitized as it is decoded.
		if ( ! is_array( $message ) ) {
			self::send( 400, self::error( null, self::PARSE_ERROR, 'Parse error: the body must be JSON.' ) );
		}

		// A batch (allowed by 2025-03-26): answer each request, skip notifications.
		if ( array_is_list( $message ) ) {
			$responses = array_values( array_filter( array_map( array( $this, 'handle_message' ), $message ) ) );
			$responses ? self::send( 200, $responses ) : self::send( 202, null );
		}

		$response = $this->handle_message( $message );
		if ( null === $response ) {
			self::send( 202, null ); // Notifications and client responses get "Accepted", no body.
		}
		$status = isset( $response['error']['code'] ) && self::UNSUPPORTED_PROTOCOL === $response['error']['code'] ? 400 : 200;
		self::send( $status, $response );
	}

	/**
	 * Handle one JSON-RPC message.
	 *
	 * @param mixed $message Decoded message.
	 * @return array|null Response, or null for notifications and responses.
	 */
	public function handle_message( $message ): ?array {
		if ( ! is_array( $message ) || '2.0' !== ( $message['jsonrpc'] ?? '' ) ) {
			return self::error( null, self::INVALID_REQUEST, 'Invalid request: expected JSON-RPC 2.0.' );
		}
		if ( ! isset( $message['method'] ) ) {
			return null; // A response from the client: nothing to do.
		}
		$id     = self::request_id( $message['id'] ?? null );
		$method = sanitize_text_field( (string) $message['method'] );
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : array();

		if ( ! array_key_exists( 'id', $message ) ) {
			return null; // A notification, e.g. notifications/initialized.
		}

		// Newer stateless clients put the version on every request instead of initializing.
		$meta_version = $params['_meta']['io.modelcontextprotocol/protocolVersion'] ?? null;
		if ( 'server/discover' === $method || ( is_string( $meta_version ) && ! in_array( $meta_version, self::PROTOCOL_VERSIONS, true ) ) ) {
			return self::unsupported_version( $id, is_string( $meta_version ) ? sanitize_text_field( $meta_version ) : '' );
		}

		switch ( $method ) {
			case 'initialize':
				return self::result( $id, $this->initialize( $params ) );
			case 'ping':
				return self::result( $id, new \stdClass() );
			case 'tools/list':
				return self::result( $id, array( 'tools' => $this->tool_list() ) );
			case 'tools/call':
				return $this->call_tool( $id, $params );
		}
		return self::error( $id, self::METHOD_NOT_FOUND, 'Method not found: ' . $method );
	}

	/** The initialize result: agree a protocol version and describe the server. */
	private function initialize( array $params ): array {
		$requested = (string) ( $params['protocolVersion'] ?? '' );
		return array(
			'protocolVersion' => in_array( $requested, self::PROTOCOL_VERSIONS, true ) ? $requested : self::PROTOCOL_VERSIONS[0],
			'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
			'serverInfo'      => array(
				'name'       => 'accessible-to-agents',
				'title'      => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
				'version'    => ACCESSIBLE_TO_AGENTS_VERSION,
				'websiteUrl' => home_url( '/' ),
			),
			'instructions'    => sprintf(
				'Read-only access to the published content of %s (%s). Start with site-overview, use search to find pages that answer a question, then get-page to read one in full.',
				html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
				home_url( '/' )
			),
		);
	}

	/** tools/list: every tool, marked read-only. */
	private function tool_list(): array {
		$list = array();
		foreach ( Tools::all() as $name => $tool ) {
			$list[] = array(
				'name'        => $name,
				'title'       => $tool['title'],
				'description' => $tool['description'],
				'inputSchema' => $tool['input_schema'],
				'annotations' => array(
					'title'           => $tool['title'],
					'readOnlyHint'    => true,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				),
			);
		}
		return $list;
	}

	/**
	 * tools/call. Bad arguments are a protocol error; a tool failing (e.g. page
	 * not found) is a normal result with isError, so the agent can read why.
	 */
	private function call_tool( $id, array $params ): array {
		$output = Tools::validate_and_run( sanitize_text_field( (string) ( $params['name'] ?? '' ) ), $params['arguments'] ?? array() );
		if ( is_wp_error( $output ) && 'accessible_to_agents_invalid_input' === $output->get_error_code() ) {
			return self::error( $id, self::INVALID_PARAMS, $output->get_error_message() );
		}
		if ( is_wp_error( $output ) ) {
			return self::result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $output->get_error_message(),
						),
					),
					'isError' => true,
				)
			);
		}

		$markdown = Tools::text_for( $output );
		unset( $output['markdown'] );
		$result = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $markdown,
				),
			),
			'isError' => false,
		);
		if ( $output ) {
			$result['structuredContent'] = $output; // Any keys besides the Markdown (results, FAQs...) as data, next to it.
		}
		return self::result( $id, $result );
	}

	/**
	 * Requests from web pages carry an Origin header. Only this site's own
	 * pages are allowed by default (the spec requires checking it); clients
	 * that aren't browsers send none. Add origins with accessible_to_agents_mcp_allowed_origins.
	 */
	private static function origin_allowed( string $origin ): bool {
		if ( '' === $origin ) {
			return true;
		}
		$allowed = array( untrailingslashit( home_url() ), untrailingslashit( site_url() ) );
		$allowed = array_map( static fn( $url ) => (string) preg_replace( '#^(https?://[^/]+).*$#', '$1', $url ), $allowed );

		/**
		 * Filter the browser origins allowed to call the MCP server. Include "*" to allow any.
		 *
		 * @param string[] $allowed Origins like "https://example.com".
		 */
		$allowed = (array) apply_filters( 'accessible_to_agents_mcp_allowed_origins', $allowed );
		return in_array( '*', $allowed, true ) || in_array( untrailingslashit( $origin ), $allowed, true );
	}

	// ------------------------------------------------------------------
	// JSON-RPC helpers.
	// ------------------------------------------------------------------

	private static function result( $id, $result ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	private static function error( $id, int $code, string $message, ?array $data = null ): array {
		$error = array(
			'code'    => $code,
			'message' => $message,
		);
		if ( null !== $data ) {
			$error['data'] = $data;
		}
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}

	/**
	 * A request's id, as JSON-RPC allows it (a string, a number or null), to send back.
	 *
	 * @param mixed $id The id the client sent.
	 * @return string|int|float|null
	 */
	private static function request_id( $id ) {
		if ( is_string( $id ) ) {
			return sanitize_text_field( $id );
		}
		return is_int( $id ) || is_float( $id ) ? $id : null;
	}

	private static function unsupported_version( $id, string $requested ): array {
		return self::error(
			$id,
			self::UNSUPPORTED_PROTOCOL,
			'Unsupported protocol version',
			array(
				'supported' => self::PROTOCOL_VERSIONS,
				'requested' => sanitize_text_field( $requested ),
			)
		);
	}

	/**
	 * Send the HTTP response and stop.
	 *
	 * @param int        $status  HTTP status.
	 * @param array|null $body    JSON body, or null for none.
	 * @param array      $headers Extra headers.
	 */
	private static function send( int $status, ?array $body, array $headers = array() ): void {
		status_header( $status );
		header_remove( 'Link' ); // The REST API's own discovery links mean nothing here.
		foreach ( $headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( null === $body ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
		} else {
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON.
		}
		exit;
	}
}
