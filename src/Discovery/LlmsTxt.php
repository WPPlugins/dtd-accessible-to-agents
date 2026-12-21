<?php
/**
 * Builds /llms.txt and /llms-full.txt (see https://llmstxt.org/).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Markdown\Cache;
use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class LlmsTxt {

	/** Default number of posts listed per post type in llms.txt. */
	private const LIMIT_PER_TYPE = 50;

	/** Default number of posts included in llms-full.txt. */
	private const FULL_LIMIT = 200;

	/** The llms.txt document. */
	public static function build(): string {
		$cached = Cache::get_file( 'llms' );
		if ( null !== $cached ) {
			return $cached;
		}

		$out  = self::intro();
		$out .= __( 'Every page on this site is available as Markdown: add ".md" to the URL or send the header "Accept: text/markdown".', 'dtd-accessible-to-agents' ) . "\n\n";
		if ( Settings::enabled( 'agent_search' ) ) {
			/* translators: %s: search URL */
			$out .= sprintf( __( 'Search this site: %s?query=your+question (JSON, or Markdown with "Accept: text/markdown").', 'dtd-accessible-to-agents' ), \AccessibleToAgents\Search\AskEndpoint::url() ) . "\n\n";
		}
		if ( Settings::enabled( 'mcp_server' ) ) {
			/* translators: %s: MCP server URL */
			$out .= sprintf( __( 'MCP server (read-only, Streamable HTTP): %s', 'dtd-accessible-to-agents' ), \AccessibleToAgents\Mcp\Server::url() ) . "\n\n";
		}

		/**
		 * Filter the sections of llms.txt: add your own, or change, reorder or
		 * remove the plugin's. Each section becomes "## heading", then an optional
		 * paragraph of text, then a list of links. Keys are free-form IDs; the
		 * plugin uses "key-pages", "type-{post type}" (e.g. "type-page") and "optional"
		 * (links agents may skip; always moved to the end).
		 *
		 *     add_filter( 'accessible_to_agents_llms_txt_sections', function ( $sections ) {
		 *         $sections['events'] = array(
		 *             'heading' => 'Upcoming events',
		 *             'text'    => 'Tickets go on sale a month before each event.',
		 *             'links'   => array(
		 *                 array( 'title' => 'Summer fair', 'url' => 'https://example.com/events/summer-fair.md', 'description' => '12 July, town square' ),
		 *             ),
		 *         );
		 *         return $sections;
		 *     } );
		 *
		 * llms.txt is cached. If a section shows data that changes outside of
		 * posts, call do_action( 'accessible_to_agents_flush_cache' ) after it changes.
		 *
		 * @param array $sections ID => array{ heading: string, text?: string, links?: array{ title: string, url: string, description?: string }[] }.
		 */
		$sections = (array) apply_filters( 'accessible_to_agents_llms_txt_sections', self::sections() );

		// The llms.txt format treats "Optional" as the part agents can skip, so it always goes last.
		if ( isset( $sections['optional'] ) ) {
			$optional = $sections['optional'];
			unset( $sections['optional'] );
			$sections['optional'] = $optional;
		}

		foreach ( $sections as $section ) {
			$out .= self::format_section( (array) $section );
		}

		/**
		 * Filter the llms.txt document.
		 *
		 * @param string $out llms.txt contents.
		 */
		$out = (string) apply_filters( 'accessible_to_agents_llms_txt', trim( $out ) . "\n" );

		Cache::set_file( 'llms', $out );
		return $out;
	}

	/** The llms-full.txt document: every included post's full Markdown. */
	public static function build_full(): string {
		$cached = Cache::get_file( 'llms-full' );
		if ( null !== $cached ) {
			return $cached;
		}

		/**
		 * Filter how many posts in total go into llms-full.txt.
		 *
		 * @param int $limit Max posts.
		 */
		$limit    = (int) apply_filters( 'accessible_to_agents_llms_full_limit', self::FULL_LIMIT );
		$renderer = new Renderer();
		$out      = self::intro();
		$count    = 0;

		foreach ( array_keys( ContentIndex::post_types() ) as $name ) {
			foreach ( ContentIndex::posts( $name, $limit - $count ) as $post ) {
				$out .= "\n" . $renderer->render( $post ) . "\n";
				++$count;
			}
			if ( $count >= $limit ) {
				break;
			}
		}

		$out = (string) apply_filters( 'accessible_to_agents_llms_full_txt', trim( $out ) . "\n" );

		Cache::set_file( 'llms-full', $out );
		return $out;
	}

	/** "# Site name" plus "> tagline" (and business description if set). */
	private static function intro(): string {
		$name        = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$description = html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' );

		$out = '# ' . $name . "\n\n";
		if ( '' !== trim( $description ) ) {
			$out .= '> ' . $description . "\n\n";
		}

		$business = (array) Settings::get( 'business' );
		if ( Settings::enabled( 'business_facts' ) && ! empty( $business['description'] ) ) {
			$out .= $business['description'] . "\n\n";
		}
		return $out;
	}

	/**
	 * The plugin's own llms.txt sections: pinned key pages, one per included
	 * post type, then links to the other agent files.
	 *
	 * @return array ID => section, see the accessible_to_agents_llms_txt_sections filter.
	 */
	private static function sections(): array {
		$sections = array();

		$pinned = ContentIndex::pinned();
		if ( $pinned ) {
			$sections['key-pages'] = array(
				'heading' => __( 'Key pages', 'dtd-accessible-to-agents' ),
				'links'   => array_map( array( ContentIndex::class, 'link' ), $pinned ),
			);
		}

		/**
		 * Filter how many posts of each type are listed in llms.txt.
		 *
		 * @param int $limit Posts per type.
		 */
		$limit = (int) apply_filters( 'accessible_to_agents_llms_txt_limit', self::LIMIT_PER_TYPE );

		$pinned_ids = wp_list_pluck( $pinned, 'ID' );
		foreach ( ContentIndex::post_types() as $name => $type ) {
			$posts = array_filter( ContentIndex::posts( $name, $limit ), static fn( $post ) => ! in_array( $post->ID, $pinned_ids, true ) );
			if ( $posts ) {
				$sections[ 'type-' . $name ] = array(
					'heading' => $type->labels->name,
					'links'   => array_map( array( ContentIndex::class, 'link' ), array_values( $posts ) ),
				);
			}
		}

		$optional = self::optional_links();
		if ( $optional ) {
			$sections['optional'] = array(
				'heading' => 'Optional', // Not translated: "Optional" has a special meaning in the llms.txt format.
				'links'   => $optional,
			);
		}
		return $sections;
	}

	/**
	 * One section as Markdown. Sections with nothing in them are left out.
	 *
	 * @param array $section Keys: heading, text (optional), links (optional).
	 */
	private static function format_section( array $section ): string {
		$heading = trim( (string) ( $section['heading'] ?? '' ) );
		$text    = trim( (string) ( $section['text'] ?? '' ) );
		$links   = array_filter( (array) ( $section['links'] ?? array() ), 'is_array' );
		if ( '' === $heading || ( '' === $text && ! $links ) ) {
			return '';
		}

		$out = '## ' . $heading . "\n\n";
		if ( '' !== $text ) {
			$out .= $text . "\n\n";
		}
		if ( $links ) {
			$out .= implode( "\n", array_map( array( ContentIndex::class, 'format_link' ), $links ) ) . "\n\n";
		}
		return $out;
	}

	/** Links to the other agent files that are switched on, for the "Optional" section. */
	private static function optional_links(): array {
		$links = array();
		if ( Settings::enabled( 'business_facts' ) && Settings::enabled( 'markdown_slug_urls' ) ) {
			$links[] = array(
				'title' => __( 'About / business facts', 'dtd-accessible-to-agents' ),
				'url'   => home_url( '/about.md' ),
			);
		}
		if ( Settings::enabled( 'markdown_sitemap' ) ) {
			$links[] = array(
				'title'       => __( 'Markdown sitemap', 'dtd-accessible-to-agents' ),
				'url'         => home_url( '/sitemap.md' ),
				'description' => __( 'every page on the site', 'dtd-accessible-to-agents' ),
			);
		}
		if ( Settings::enabled( 'llms_full_txt' ) ) {
			$links[] = array(
				'title'       => __( 'Full content', 'dtd-accessible-to-agents' ),
				'url'         => home_url( '/llms-full.txt' ),
				'description' => __( 'all pages in one file', 'dtd-accessible-to-agents' ),
			);
		}
		if ( \AccessibleToAgents\Policy\License::enabled() ) {
			$links[] = array(
				'title'       => __( 'Content licence', 'dtd-accessible-to-agents' ),
				'url'         => \AccessibleToAgents\Policy\License::url(),
				'description' => __( 'how this content may be used, in the RSL format', 'dtd-accessible-to-agents' ),
			);
		}
		return $links;
	}
}
