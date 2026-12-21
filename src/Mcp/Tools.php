<?php
/**
 * The read-only tools agents can use, defined once and offered two ways:
 *  - by the plugin's MCP server (Mcp\Server), and
 *  - as WordPress Abilities (core since 6.9), so other AI plugins and the
 *    official MCP Adapter can use them too.
 *
 * Every tool only returns content agents may already see (included post types,
 * Exclusions), and none of them changes anything.
 *
 * Each tool returns an array with a "markdown" key (what the agent reads) plus
 * any structured data, or a WP_Error.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Mcp;

use AccessibleToAgents\Delivery\JsonInput;
use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Discovery\BusinessFacts;
use AccessibleToAgents\Discovery\ContentIndex;
use AccessibleToAgents\Discovery\LlmsTxt;
use AccessibleToAgents\Markdown\Faq\FaqItem;
use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Search\AskEndpoint;
use AccessibleToAgents\Search\Search;
use AccessibleToAgents\Settings\Settings;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Tools {

	/** Posts per page in list-pages. */
	private const LIST_PAGE_SIZE = 50;

	public function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Tool definitions: name => [ title, description, input_schema, callback ].
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		$url_input = array(
			'type'       => 'object',
			'properties' => array(
				'url' => array(
					'type'        => 'string',
					'description' => 'Full URL or path of a page on this site, e.g. "/pricing/" or "' . home_url( '/about/' ) . '". Use "/" for the homepage.',
				),
			),
			'required'   => array( 'url' ),
		);

		$tools = array(
			'site-overview' => array(
				'title'        => 'Site overview',
				'description'  => 'What this site is, its key pages and its main sections, as Markdown (the site\'s llms.txt). Start here.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( self::class, 'site_overview' ),
			),
			'get-page'      => array(
				'title'        => 'Read a page',
				'description'  => 'The full content of one page or post on this site as clean Markdown, with its title, URL, dates, summary and key facts.',
				'input_schema' => $url_input,
				'callback'     => array( self::class, 'get_page' ),
			),
			'list-pages'    => array(
				'title'        => 'List pages',
				'description'  => 'Pages and posts on this site with a one-line description of each, newest first. ' . self::LIST_PAGE_SIZE . ' per page.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'enum'        => array_values( (array) Settings::get( 'post_types' ) ),
							'description' => 'Only list this type of content.',
						),
						'page'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
				),
				'callback'     => array( self::class, 'list_pages' ),
			),
			'get-faqs'      => array(
				'title'        => 'Get FAQs',
				'description'  => 'The frequently asked questions (question and answer) on one page of this site.',
				'input_schema' => $url_input,
				'callback'     => array( self::class, 'get_faqs' ),
			),
		);

		if ( Settings::enabled( 'agent_search' ) ) {
			$tools = array(
				'search' => array(
					'title'        => 'Search this site',
					'description'  => 'Find the pages on this site that best answer a question or match keywords. Returns titles, URLs, Markdown URLs and the most relevant passage of each page.',
					'input_schema' => array(
						'type'       => 'object',
						'properties' => array(
							'query' => array(
								'type'        => 'string',
								'description' => 'A question or keywords, e.g. "do you install on Saturdays".',
							),
							'limit' => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => Search::MAX_RESULTS,
								'default' => 5,
							),
						),
						'required'   => array( 'query' ),
					),
					'callback'     => array( self::class, 'search' ),
				),
			) + $tools;
		}

		/**
		 * Filter the agent tools (MCP server and Abilities).
		 *
		 * @param array $tools Name => [ title, description, input_schema, callback ].
		 */
		return (array) apply_filters( 'accessible_to_agents_mcp_tools', $tools );
	}

	/**
	 * Check a tool's arguments against its schema, then run it. Used by the
	 * MCP server and WebMCP, so both treat input the same way.
	 *
	 * @param string $name      Tool name.
	 * @param mixed  $arguments Arguments as sent.
	 * @return array|WP_Error The tool's output; WP_Error "accessible_to_agents_invalid_input"
	 *                        for an unknown tool or bad arguments, or the tool's own error.
	 */
	public static function validate_and_run( string $name, $arguments ) {
		$tools = self::all();
		if ( ! isset( $tools[ $name ] ) ) {
			return new WP_Error( 'accessible_to_agents_invalid_input', 'Unknown tool: ' . sanitize_text_field( $name ) );
		}
		$schema    = $tools[ $name ]['input_schema'];
		// Every value sanitized first: the schema checks types, but leaves free text as sent.
		$arguments = is_array( $arguments ) ? JsonInput::sanitize( $arguments ) : array();
		$valid     = rest_validate_value_from_schema( $arguments, $schema, 'arguments' );
		if ( is_wp_error( $valid ) ) {
			return new WP_Error( 'accessible_to_agents_invalid_input', $valid->get_error_message() );
		}
		return self::run( $name, (array) rest_sanitize_value_from_schema( $arguments, $schema, 'arguments' ) );
	}

	/**
	 * Run a tool with already-validated input.
	 *
	 * @param string $name  Tool name.
	 * @param array  $input Arguments.
	 * @return array|WP_Error
	 */
	public static function run( string $name, array $input ) {
		$tools = self::all();
		if ( ! isset( $tools[ $name ] ) ) {
			return new WP_Error( 'accessible_to_agents_unknown_tool', 'Unknown tool: ' . sanitize_text_field( $name ) );
		}
		return call_user_func( $tools[ $name ]['callback'], $input );
	}

	/**
	 * The text an agent reads for a tool's output: its "markdown", or, for a
	 * tool that returns only data, that data as JSON. MCP asks for data to be
	 * repeated as text, because some clients ignore structuredContent.
	 *
	 * @param array $output A tool's output.
	 */
	public static function text_for( array $output ): string {
		$markdown = (string) ( $output['markdown'] ?? '' );
		unset( $output['markdown'] );
		if ( '' !== $markdown || ! $output ) {
			return $markdown;
		}
		return (string) wp_json_encode( $output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	// ------------------------------------------------------------------
	// Abilities.
	// ------------------------------------------------------------------

	public function register_category(): void {
		wp_register_ability_category(
			'accessible-to-agents',
			array(
				'label'       => __( 'Site content for AI agents', 'dtd-accessible-to-agents' ),
				'description' => __( 'Read-only access to the published content AI agents may see.', 'dtd-accessible-to-agents' ),
			)
		);
	}

	public function register_abilities(): void {
		if ( ! Settings::enabled( 'mcp_server' ) ) {
			return;
		}
		foreach ( self::all() as $name => $tool ) {
			wp_register_ability(
				'accessible-to-agents/' . $name,
				array(
					'label'               => $tool['title'],
					'description'         => $tool['description'],
					'category'            => 'accessible-to-agents',
					'input_schema'        => $tool['input_schema'],
					'execute_callback'    => $tool['callback'],
					'permission_callback' => '__return_true', // Only public content, same as the .md URLs.
					'meta'                => array(
						'annotations' => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
						'public'      => true,
						'mcp'         => array( 'public' => true ), // For the official MCP Adapter, if installed.
					),
				)
			);
		}
	}

	// ------------------------------------------------------------------
	// The tools.
	// ------------------------------------------------------------------

	/** @param array|null $input { query, limit }. */
	public static function search( $input ) {
		$input            = (array) $input;
		$data             = AskEndpoint::data( (string) ( $input['query'] ?? '' ), (int) ( $input['limit'] ?? 5 ) );
		\AccessibleToAgents\Insights\QueryLog::record( $data['query'], 'mcp', count( $data['results'] ) );
		$data['markdown'] = AskEndpoint::markdown( $data );
		return $data;
	}

	public static function site_overview( $input = null ): array {
		$markdown = LlmsTxt::build();
		if ( Settings::enabled( 'business_facts' ) ) {
			$markdown .= "\n" . BusinessFacts::markdown();
		}
		return array( 'markdown' => $markdown );
	}

	/** @param array|null $input { url }. */
	public static function get_page( $input ) {
		$input = (array) $input;
		$post = self::post_from_url( (string) ( $input['url'] ?? '' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return array(
			'url'      => get_permalink( $post ),
			'markdown' => ( new Renderer() )->render( $post ),
		);
	}

	/** @param array|null $input { url }. */
	public static function get_faqs( $input ) {
		$input = (array) $input;
		$post = self::post_from_url( (string) ( $input['url'] ?? '' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$renderer = new Renderer();
		$renderer->render( $post, false ); // FAQs are only collected by a fresh render.
		$faqs = array_map( static fn( FaqItem $item ) => $item->to_array(), $renderer->faqs() );

		$markdown = '# ' . html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ) . " — FAQs\n\n";
		if ( ! $faqs ) {
			$markdown .= "No FAQs found on this page.\n";
		}
		$converter = new Renderer();
		foreach ( $faqs as $faq ) {
			$markdown .= '## ' . $faq['question'] . "\n\n" . $converter->html_to_markdown( $faq['answer_html'] ) . "\n";
		}
		return array(
			'url'      => get_permalink( $post ),
			'faqs'     => $faqs,
			'markdown' => $markdown,
		);
	}

	/** @param array|null $input { post_type, page }. */
	public static function list_pages( $input ): array {
		$input = (array) $input;
		$types = (array) Settings::get( 'post_types' );
		$type  = (string) ( $input['post_type'] ?? '' );
		$page  = max( 1, (int) ( $input['page'] ?? 1 ) );

		$query = new \WP_Query(
			array(
				'post_type'           => in_array( $type, $types, true ) ? $type : $types,
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => self::LIST_PAGE_SIZE,
				'paged'               => $page,
				'ignore_sticky_posts' => true,
			)
		);

		$markdown = '# ' . sprintf( 'Pages on %1$s (page %2$d of %3$d)', get_bloginfo( 'name' ), $page, max( 1, (int) $query->max_num_pages ) ) . "\n\n";
		foreach ( array_filter( $query->posts, array( Exclusions::class, 'is_allowed' ) ) as $post ) {
			$markdown .= ContentIndex::list_item( $post );
		}
		if ( $page < (int) $query->max_num_pages ) {
			$markdown .= "\nMore: call list-pages with page " . ( $page + 1 ) . ".\n";
		}
		return array(
			'page'     => $page,
			'pages'    => (int) $query->max_num_pages,
			'markdown' => $markdown,
		);
	}

	/**
	 * The post at a URL or path on this site, if agents may see it.
	 *
	 * @param string $url URL or path.
	 * @return WP_Post|WP_Error
	 */
	private static function post_from_url( string $url ) {
		$home = wp_parse_url( home_url(), PHP_URL_PATH ) ?? '';
		$path = (string) ( wp_parse_url( $url, PHP_URL_PATH ) ?? '' );
		if ( '' !== $home && str_starts_with( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path = trim( (string) preg_replace( '/\.md$/', '', $path ), '/' );

		$post = Router::post_from_path( '' === $path ? 'index' : $path );
		if ( ! $post || ! Exclusions::is_allowed( $post ) || 'publish' !== $post->post_status ) {
			return new WP_Error( 'accessible_to_agents_not_found', 'There is no page agents can read at ' . $url . '. Use search or list-pages to find pages.' );
		}
		return $post;
	}
}
