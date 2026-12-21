<?php
/**
 * Markdown for list pages: the homepage when it shows latest posts, the blog
 * page, and category / tag / taxonomy / author / date / post type archives.
 *
 * Agents get the page's title and description and a link list of the posts
 * on it (each pointing at that post's Markdown), plus links to the next and
 * previous pages. It is built from WordPress's main query, so it shows the
 * same posts, in the same order, as the HTML page.
 *
 * Not cached: it is quick to build, and would change with every new post.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Settings\Settings;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

final class Listing {

	/** Is the current page a list page we can serve as Markdown? */
	public static function is_supported(): bool {
		if ( ! Settings::enabled( 'markdown_listings' ) || is_search() || is_feed() || is_404() || is_preview() ) {
			return false;
		}
		if ( ! ( is_home() || is_category() || is_tag() || is_tax() || is_author() || is_date() || is_post_type_archive() ) ) {
			return false;
		}

		// Archives of excluded content stay HTML only.
		$term = get_queried_object();
		if ( $term instanceof WP_Term && in_array( $term->term_id, array_map( 'intval', (array) Settings::get( 'excluded_terms' ) ), true ) ) {
			return false;
		}
		if ( is_post_type_archive() ) {
			$types = (array) get_query_var( 'post_type' );
			return (bool) array_intersect( $types, (array) Settings::get( 'post_types' ) );
		}
		return true;
	}

	/** Markdown for the current list page. */
	public static function markdown(): string {
		global $wp_query;
		$paged = max( 1, (int) get_query_var( 'paged' ) );

		$front_matter = array(
			'title'       => self::title(),
			'description' => self::description(),
			'url'         => self::page_url( $paged ),
			'type'        => self::type_label(),
			'lang'        => get_bloginfo( 'language' ),
		);
		if ( $paged > 1 ) {
			$front_matter['page'] = $paged . ' / ' . max( $paged, (int) $wp_query->max_num_pages );
		}

		/**
		 * Filter the front matter of a list page (homepage, archives).
		 *
		 * @param array $front_matter Key => value.
		 */
		$front_matter = (array) apply_filters( 'accessible_to_agents_listing_front_matter', $front_matter );

		$out = "---\n";
		foreach ( $front_matter as $key => $value ) {
			if ( '' !== (string) $value ) {
				$out .= $key . ': "' . addcslashes( (string) $value, "\"\\" ) . "\"\n";
			}
		}
		$out .= "---\n\n# " . self::title() . "\n\n";

		if ( '' !== self::description() ) {
			$out .= self::description() . "\n\n";
		}
		if ( is_front_page() && Settings::enabled( 'llms_txt' ) ) {
			/* translators: %s: llms.txt URL */
			$out .= sprintf( __( 'A guide to this whole site for AI agents: [llms.txt](%s)', 'dtd-accessible-to-agents' ), home_url( '/llms.txt' ) ) . "\n\n";
		}

		$posts = self::posts();
		$out  .= '## ' . self::posts_heading( $posts ) . "\n\n";
		if ( ! $posts ) {
			$out .= __( 'Nothing here yet.', 'dtd-accessible-to-agents' ) . "\n\n";
		}
		foreach ( $posts as $post ) {
			$out .= ContentIndex::list_item( $post );
		}

		$out .= self::pagination( $paged, (int) $wp_query->max_num_pages );

		/**
		 * Filter the Markdown for a list page (homepage, archives).
		 *
		 * @param string $markdown Markdown.
		 */
		return trim( (string) apply_filters( 'accessible_to_agents_listing_markdown', $out ) ) . "\n";
	}

	/**
	 * Markdown URL for the current list page: the same URL with ?format=md, or
	 * the page itself when only Accept negotiation is on. Null when neither is on.
	 */
	public static function markdown_url(): ?string {
		$url = self::page_url( max( 1, (int) get_query_var( 'paged' ) ) );
		if ( Settings::enabled( 'markdown_query_fallback' ) ) {
			return add_query_arg( 'format', 'md', $url );
		}
		return Settings::enabled( 'markdown_accept' ) ? $url : null;
	}

	/** Posts on this page that agents may see. */
	private static function posts(): array {
		global $wp_query;
		$types = (array) Settings::get( 'post_types' );
		return array_values(
			array_filter(
				(array) $wp_query->posts,
				static fn( $post ) => $post instanceof WP_Post && in_array( $post->post_type, $types, true ) && \AccessibleToAgents\Policy\Exclusions::is_allowed( $post )
			)
		);
	}

	private static function title(): string {
		if ( is_front_page() ) {
			$title = get_bloginfo( 'name' );
		} elseif ( is_home() ) {
			$title = get_the_title( (int) get_option( 'page_for_posts' ) ); // The "Posts page" set under Settings → Reading.
		} else {
			$title = get_the_archive_title(); // "Category: News", "Author: Sam"...
		}
		return self::plain( (string) $title );
	}

	private static function description(): string {
		return self::plain( is_home() ? (string) get_bloginfo( 'description' ) : (string) get_the_archive_description() );
	}

	private static function type_label(): string {
		if ( is_front_page() ) {
			return __( 'Homepage', 'dtd-accessible-to-agents' );
		}
		if ( is_home() ) {
			return __( 'Blog', 'dtd-accessible-to-agents' );
		}
		return __( 'Archive', 'dtd-accessible-to-agents' );
	}

	/**
	 * "Posts", or the post type's own name when the page only lists one type.
	 *
	 * @param WP_Post[] $posts Posts on the page.
	 */
	private static function posts_heading( array $posts ): string {
		$types = array_unique( wp_list_pluck( $posts, 'post_type' ) );
		$type  = 1 === count( $types ) ? get_post_type_object( reset( $types ) ) : null;
		return $type ? $type->labels->name : __( 'Posts', 'dtd-accessible-to-agents' );
	}

	/** "Newer posts" / "Older posts" links, as Markdown URLs. */
	private static function pagination( int $paged, int $max_pages ): string {
		$links = array();
		if ( $paged > 1 ) {
			$links[] = '[' . __( 'Previous page', 'dtd-accessible-to-agents' ) . '](' . self::page_markdown_url( $paged - 1 ) . ')';
		}
		if ( $paged < $max_pages ) {
			$links[] = '[' . __( 'Next page', 'dtd-accessible-to-agents' ) . '](' . self::page_markdown_url( $paged + 1 ) . ')';
		}
		return $links ? "\n" . implode( ' · ', $links ) . "\n" : '';
	}

	/** HTML URL of page $page of the current list, without our ?format=md. */
	private static function page_url( int $page ): string {
		return remove_query_arg( 'format', get_pagenum_link( $page, false ) );
	}

	private static function page_markdown_url( int $page ): string {
		$url = self::page_url( $page );
		return Settings::enabled( 'markdown_query_fallback' ) ? add_query_arg( 'format', 'md', $url ) : $url;
	}

	/** Plain text: no tags, entities decoded, whitespace collapsed. */
	private static function plain( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}
}
