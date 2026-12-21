<?php
/**
 * WebMCP: the same read-only tools as the MCP server, offered to AI agents
 * built into the visitor's browser, through document.modelContext
 * (https://webmachinelearning.github.io/webmcp/, a draft; Chrome and Edge run
 * it as an origin trial).
 *
 * assets/webmcp.js registers each tool when the browser supports WebMCP, and
 * runs it through admin-ajax.php (which security plugins don't block, unlike
 * the REST API for logged-out visitors). get-page and get-faqs default to the
 * page the visitor is on. Add-ons' MCP tools (e.g. WooCommerce's product
 * search) come along automatically.
 *
 * Add-ons can add browser-only tools with window.accessibleToAgentsWebMcp.registerTool()
 * from a script that depends on the "accessible-to-agents-webmcp" handle.
 *
 * Browsers only switch WebMCP on for sites in the origin trial, so the
 * settings take the site's trial tokens and print them as meta tags
 * (OriginTrial; Admin\WebMcpSetup explains how to get one).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Mcp;

use AccessibleToAgents\Delivery\JsonInput;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class WebMcp {

	public const HANDLE = 'accessible-to-agents-webmcp';

	private const AJAX_ACTION = 'accessible_to_agents_tool';

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_head', array( $this, 'origin_trial_meta' ), 1 );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'handle_ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'handle_ajax' ) );
	}

	public static function enabled(): bool {
		return Settings::enabled( 'webmcp' );
	}

	public function enqueue(): void {
		if ( ! self::enabled() ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/webmcp.js', ACCESSIBLE_TO_AGENTS_FILE ),
			array(),
			ACCESSIBLE_TO_AGENTS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// The same on every page, so it's safe with page caches.
		wp_add_inline_script(
			self::HANDLE,
			'window.accessibleToAgentsWebMcp = ' . wp_json_encode(
				array(
					'endpoint' => admin_url( 'admin-ajax.php' ),
					'action'   => self::AJAX_ACTION,
					'tools'    => self::tool_definitions(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The MCP tools as WebMCP tool definitions. Tools that take a page's
	 * "url" don't require it here: it defaults to the page being viewed.
	 */
	public static function tool_definitions(): array {
		$definitions = array();
		foreach ( Tools::all() as $name => $tool ) {
			$schema       = $tool['input_schema'];
			$current_page = is_array( $schema['properties'] ?? null ) && isset( $schema['properties']['url'] ) && in_array( 'url', (array) ( $schema['required'] ?? array() ), true );
			if ( $current_page ) {
				$schema['required'] = array_values( array_diff( $schema['required'], array( 'url' ) ) );
				if ( ! $schema['required'] ) {
					unset( $schema['required'] );
				}
				$schema['properties']['url']['description'] .= ' Leave out for the page the visitor is on.';
			}
			$definitions[] = array(
				'name'        => $name,
				'title'       => $tool['title'],
				'description' => $tool['description'],
				'inputSchema' => $schema,
				'currentPage' => $current_page,
			);
		}
		return $definitions;
	}

	/** admin-ajax.php: run one tool. Public and read-only, like the MCP server. */
	public function handle_ajax(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public read-only tools; a nonce would break on cached pages.
		$name  = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '';
		// JSON: JsonInput::decode() sanitizes every value in it as it is decoded.
		$input = isset( $_POST['input'] ) ? JsonInput::decode( (string) wp_unslash( $_POST['input'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized value by value by JsonInput::decode().
		// phpcs:enable

		if ( ! self::enabled() ) {
			wp_send_json( self::answer( __( 'WebMCP is switched off on this site.', 'dtd-accessible-to-agents' ), true ), 404 );
		}
		$output = Tools::validate_and_run( $name, $input );
		if ( is_wp_error( $output ) ) {
			wp_send_json( self::answer( $output->get_error_message(), true ) );
		}
		$text = Tools::text_for( $output );
		unset( $output['markdown'] );
		wp_send_json( self::answer( $text, false, $output ) );
	}

	/**
	 * A tool result, in the shape WebMCP and MCP use.
	 *
	 * @param string $text  Text (Markdown) for the agent.
	 * @param bool   $error Whether the tool failed.
	 * @param array  $data  Any other output, as data.
	 */
	private static function answer( string $text, bool $error, array $data = array() ): array {
		$answer = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $text,
				),
			),
			'isError' => $error,
		);
		if ( $data ) {
			$answer['structuredContent'] = $data;
		}
		return $answer;
	}

	/** The origin trial tokens, as browsers expect them (see OriginTrial). */
	public function origin_trial_meta(): void {
		if ( self::enabled() ) {
			OriginTrial::print_meta_tags();
		}
	}
}
