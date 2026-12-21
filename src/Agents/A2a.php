<?php
/**
 * A small, read-only A2A agent (Agent2Agent protocol, version 1.0):
 *
 *   GET  /.well-known/agent-card.json      the Agent Card: who we are, where to send messages
 *   POST /a2a                              JSON-RPC 2.0: SendMessage
 *
 * Send it a message with a question and it replies with search results; send
 * it a page's address and it replies with that page as Markdown. It answers
 * straight away with a Message (the spec allows this for simple agents), so
 * it never creates tasks: GetTask and CancelTask say the task isn't found, and
 * streaming and push notifications are declared unsupported in the card.
 *
 * The older 0.3 method name (message/send, with "kind" on parts) is answered
 * too, in that version's shape, because many clients still use it.
 *
 * Needs pretty permalinks, and no page of the site's own at /a2a. No login:
 * it only returns what agents can already read (the same as the MCP tools).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Agents;

use AccessibleToAgents\Delivery\JsonInput;
use AccessibleToAgents\Delivery\Response;
use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Mcp\Tools;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class A2a {

	public const PROTOCOL_VERSION = '1.0';

	// JSON-RPC and A2A error codes.
	private const PARSE_ERROR           = -32700;
	private const INVALID_REQUEST       = -32600;
	private const METHOD_NOT_FOUND      = -32601;
	private const INVALID_PARAMS        = -32602;
	private const TASK_NOT_FOUND        = -32001;
	private const PUSH_NOT_SUPPORTED    = -32003;
	private const UNSUPPORTED_OPERATION = -32004;

	/** Is the agent switched on, and can its addresses work on this site? */
	public static function available(): bool {
		return Settings::enabled( 'a2a_agent' ) && get_option( 'permalink_structure' ) && ! Router::post_from_path( 'a2a' );
	}

	public static function url(): string {
		return home_url( '/a2a' );
	}

	public static function card_url(): string {
		return home_url( '/.well-known/agent-card.json' );
	}

	/** The Agent Card. */
	public static function card(): array {
		$site = self::site_name();
		$card = array(
			/* translators: %s: site name */
			'name'                => sprintf( __( '%s agent', 'dtd-accessible-to-agents' ), $site ),
			/* translators: 1: site name, 2: site address */
			'description'         => sprintf( __( 'Answers questions about %1$s (%2$s) from its published content: send a question to search the site, or a page address to read that page as Markdown. Read-only.', 'dtd-accessible-to-agents' ), $site, home_url( '/' ) ),
			'supportedInterfaces' => array(
				array(
					'url'             => self::url(),
					'protocolBinding' => 'JSONRPC',
					'protocolVersion' => self::PROTOCOL_VERSION,
				),
			),
			'provider'            => array(
				'organization' => $site,
				'url'          => home_url( '/' ),
			),
			'version'             => ACCESSIBLE_TO_AGENTS_VERSION,
			'capabilities'        => array(
				'streaming'         => false,
				'pushNotifications' => false,
				'extendedAgentCard' => false,
			),
			'defaultInputModes'   => array( 'text/plain' ),
			'defaultOutputModes'  => array( 'text/markdown' ),
			'skills'              => array(
				array(
					'id'          => 'search',
					'name'        => __( 'Search the site', 'dtd-accessible-to-agents' ),
					'description' => __( 'Finds the pages that best answer a question or match some keywords, with a short extract and a link to each page\'s Markdown.', 'dtd-accessible-to-agents' ),
					'tags'        => array( 'search', 'website' ),
					'examples'    => array( __( 'What are your opening hours?', 'dtd-accessible-to-agents' ) ),
				),
				array(
					'id'          => 'read-page',
					'name'        => __( 'Read a page', 'dtd-accessible-to-agents' ),
					'description' => __( 'Send the address of a page on this site to get its content as Markdown.', 'dtd-accessible-to-agents' ),
					'tags'        => array( 'read', 'markdown', 'website' ),
					'examples'    => array( home_url( '/' ) ),
				),
			),
		);
		if ( Settings::enabled( 'llms_txt' ) ) {
			$card['documentationUrl'] = home_url( '/llms.txt' );
		}
		$icon = get_site_icon_url( 256 );
		if ( $icon ) {
			$card['iconUrl'] = $icon;
		}
		return $card;
	}

	/** /.well-known/agent-card.json (called by Router). Sends and exits. */
	public static function serve_card(): void {
		$card = self::card();
		Response::json(
			$card,
			'application/json',
			200,
			array(
				'Access-Control-Allow-Origin' => '*',
				'Cache-Control'               => 'public, max-age=3600',
				'ETag'                        => '"' . md5( (string) wp_json_encode( $card ) ) . '"',
			)
		);
	}

	/** POST /a2a (called by Router). Sends and exits. */
	public static function serve_endpoint(): void {
		$cors   = array(
			'Access-Control-Allow-Origin'  => '*',
			'Access-Control-Allow-Methods' => 'POST',
			'Access-Control-Allow-Headers' => 'Content-Type, A2A-Version',
		);
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'OPTIONS' === $method ) {
			Response::json( array(), 'application/json', 204, $cors );
		}
		if ( 'POST' !== $method ) {
			Response::json( self::error( null, self::INVALID_REQUEST, 'Send JSON-RPC 2.0 requests with POST. The Agent Card is at ' . self::card_url() ), 'application/json', 405, $cors + array( 'Allow' => 'POST' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the request body.
		// JsonInput::decode() sanitizes every value in the body as it is decoded.
		$request = JsonInput::decode( (string) file_get_contents( 'php://input', false, null, 0, 100000 ) );
		Response::json( self::handle( $request ), 'application/json', 200, $cors );
	}

	/**
	 * Answer one JSON-RPC request.
	 *
	 * @param mixed $request Decoded request body.
	 */
	public static function handle( $request ): array {
		if ( ! is_array( $request ) ) {
			return self::error( null, self::PARSE_ERROR, 'Parse error: the body must be a JSON-RPC 2.0 request.' );
		}
		$id = self::request_id( $request['id'] ?? null );
		if ( '2.0' !== ( $request['jsonrpc'] ?? '' ) || ! is_string( $request['method'] ?? null ) ) {
			return self::error( $id, self::INVALID_REQUEST, 'Invalid request: expected JSON-RPC 2.0 with a method.' );
		}
		$method = sanitize_text_field( $request['method'] ); // Echoed back below when unknown.
		$params = is_array( $request['params'] ?? null ) ? $request['params'] : array();

		switch ( $method ) {
			case 'SendMessage':
				return self::send_message( $id, $params, false );
			case 'message/send': // A2A 0.3.
				return self::send_message( $id, $params, true );
			case 'GetTask':
			case 'CancelTask':
			case 'SubscribeToTask':
			case 'tasks/get':
			case 'tasks/cancel':
			case 'tasks/resubscribe':
				return self::error( $id, self::TASK_NOT_FOUND, 'Task not found: this agent answers every message straight away and keeps no tasks.' );
			case 'CreateTaskPushNotificationConfig':
			case 'GetTaskPushNotificationConfig':
			case 'ListTaskPushNotificationConfigs':
			case 'DeleteTaskPushNotificationConfig':
				return self::error( $id, self::PUSH_NOT_SUPPORTED, 'Push notifications are not supported.' );
			case 'SendStreamingMessage':
			case 'message/stream':
			case 'ListTasks':
			case 'GetExtendedAgentCard':
				return self::error( $id, self::UNSUPPORTED_OPERATION, 'Not supported: use SendMessage.' );
		}
		return self::error( $id, self::METHOD_NOT_FOUND, 'Method not found: ' . $method );
	}

	/**
	 * The request's ID, sanitized: JSON-RPC IDs are strings or numbers (anything else becomes null).
	 *
	 * @param mixed $id ID as sent.
	 * @return string|int|float|null
	 */
	private static function request_id( $id ) {
		if ( is_string( $id ) ) {
			return sanitize_text_field( $id );
		}
		return is_int( $id ) || is_float( $id ) ? $id : null;
	}

	/**
	 * SendMessage: reply with search results, or a page's Markdown.
	 *
	 * @param mixed $id     Request ID.
	 * @param array $params Request params.
	 * @param bool  $legacy A2A 0.3 shapes.
	 */
	private static function send_message( $id, array $params, bool $legacy ): array {
		$message = is_array( $params['message'] ?? null ) ? $params['message'] : array();
		$text    = '';
		foreach ( (array) ( $message['parts'] ?? array() ) as $part ) {
			if ( is_array( $part ) && is_string( $part['text'] ?? null ) ) {
				$text .= ' ' . $part['text'];
			}
		}
		$text = trim( sanitize_text_field( $text ) );
		if ( '' === $text ) {
			return self::error( $id, self::INVALID_PARAMS, 'Send a message with a text part: a question, or the address of a page on this site.' );
		}

		$reply = array(
			'messageId' => wp_generate_uuid4(),
			'role'      => $legacy ? 'agent' : 'ROLE_AGENT',
			'parts'     => array( self::text_part( self::answer( $text ), $legacy ) ),
		);
		if ( is_string( $message['contextId'] ?? null ) ) {
			$reply['contextId'] = sanitize_text_field( $message['contextId'] );
		}
		if ( $legacy ) {
			return self::result( $id, array( 'kind' => 'message' ) + $reply );
		}
		return self::result( $id, array( 'message' => $reply ) );
	}

	/**
	 * The reply's Markdown: the page when the message is one of this site's
	 * addresses, otherwise search results.
	 *
	 * @param string $text The message's text.
	 */
	public static function answer( string $text ): string {
		if ( self::is_own_address( $text ) ) {
			$page = Tools::get_page( array( 'url' => $text ) );
			if ( ! is_wp_error( $page ) ) {
				return $page['markdown'];
			}
		}
		if ( ! Settings::enabled( 'agent_search' ) ) {
			return __( 'Search is switched off on this site. Send the address of a page on this site to read it.', 'dtd-accessible-to-agents' ) . "\n";
		}
		return Tools::search(
			array(
				'query' => $text,
				'limit' => 5,
			)
		)['markdown'];
	}

	/**
	 * Is this text an address on this site ("https://example.com/about/" or "/about/")?
	 *
	 * @param string $text Text.
	 */
	private static function is_own_address( string $text ): bool {
		if ( preg_match( '#^/[^\s]*$#', $text ) ) {
			return true;
		}
		$host = wp_parse_url( $text, PHP_URL_HOST );
		return is_string( $host ) && ! str_contains( $text, ' ' ) && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	private static function text_part( string $markdown, bool $legacy ): array {
		return $legacy
			? array(
				'kind' => 'text',
				'text' => $markdown,
			)
			: array(
				'text'      => $markdown,
				'mediaType' => 'text/markdown',
			);
	}

	private static function result( $id, array $result ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	private static function error( $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	private static function site_name(): string {
		$name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		return '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}
}
