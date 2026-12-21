<?php
/**
 * Lists of posts that agents may see, shared by llms.txt and sitemap.md.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Markdown\Cleaner;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class ContentIndex {

	/**
	 * Included post types as objects: hierarchical types (pages) first, then the order chosen in settings.
	 *
	 * @return \WP_Post_Type[]
	 */
	public static function post_types(): array {
		$types = array();
		foreach ( (array) Settings::get( 'post_types' ) as $name ) {
			$object = get_post_type_object( $name );
			if ( $object ) {
				$types[ $name ] = $object;
			}
		}

		// Pages (and other hierarchical types) first: they usually hold what a
		// site offers (services, pricing, contact), while posts are news.
		// uasort() keeps the saved order within each group.
		uasort( $types, static fn( $a, $b ) => (int) $b->hierarchical <=> (int) $a->hierarchical );
		return $types;
	}

	/**
	 * Published, non-excluded posts of one type, newest first (pages by menu order).
	 *
	 * @param string $post_type Post type.
	 * @param int    $limit     Max posts.
	 * @return WP_Post[]
	 */
	public static function posts( string $post_type, int $limit ): array {
		$hierarchical = is_post_type_hierarchical( $post_type );
		$posts        = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => $limit,
				'orderby'          => $hierarchical ? array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				) : 'date',
				'order'            => $hierarchical ? 'ASC' : 'DESC',
				'suppress_filters' => false,
			)
		);
		return array_values( array_filter( $posts, array( Exclusions::class, 'is_allowed' ) ) );
	}

	/**
	 * Pinned "key pages" that agents may see.
	 *
	 * @return WP_Post[]
	 */
	public static function pinned(): array {
		$posts = array();
		foreach ( (array) Settings::get( 'pinned_posts' ) as $id ) {
			$post = get_post( (int) $id );
			if ( $post && Exclusions::is_allowed( $post ) ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}

	/**
	 * One-line description: agent summary, then excerpt, then the start of the content.
	 * Does not run the_content, so it stays fast for long lists.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function description( WP_Post $post ): string {
		$text = Settings::enabled( 'agent_fields' ) ? (string) get_post_meta( $post->ID, 'accessible_to_agents_summary', true ) : '';
		if ( '' === trim( $text ) ) {
			$text = $post->post_excerpt;
		}
		if ( '' === trim( $text ) ) {
			$content = strip_shortcodes( excerpt_remove_blocks( $post->post_content ) );
			$content = ( new Cleaner() )->strip_leftover_shortcodes( $content );
			// Remove script/style bodies, then turn every tag into a space so words don't run together.
			$content = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $content );
			$content = preg_replace( '/<[^>]+>/', ' ', $content );
			$text    = wp_trim_words( $content, 25, '…' );
		}
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/\s+/', ' ', $text );
		return trim( preg_replace( '/ ([,.;:!?])/', '$1', $text ) ); // "Friday ," → "Friday,".
	}

	/**
	 * Markdown link list item for a post: "- [Title](url.md): description".
	 *
	 * @param WP_Post $post             Post.
	 * @param bool    $with_description Add the description.
	 */
	public static function list_item( WP_Post $post, bool $with_description = true ): string {
		return self::format_link( self::link( $post, $with_description ) ) . "\n";
	}

	/**
	 * A post as a link: title, Markdown URL and (optionally) description.
	 *
	 * @param WP_Post $post             Post.
	 * @param bool    $with_description Add the description.
	 * @return array{title:string,url:string,description:string}
	 */
	public static function link( WP_Post $post, bool $with_description = true ): array {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
		$link  = array(
			'title'       => '' !== $title ? $title : __( '(no title)', 'dtd-accessible-to-agents' ),
			'url'         => \AccessibleToAgents\Delivery\Router::markdown_url( $post ) ?? get_permalink( $post ),
			'description' => $with_description ? self::description( $post ) : '',
		);

		/**
		 * Filter a post's link wherever posts are listed for agents: llms.txt,
		 * sitemap.md, list pages (homepage, archives) and the list-pages MCP tool.
		 *
		 * @param array   $link             Keys: title, url, description.
		 * @param WP_Post $post             Post.
		 * @param bool    $with_description False where the list shows no descriptions (sitemap.md).
		 */
		$link = (array) apply_filters( 'accessible_to_agents_link', $link, $post, $with_description );

		return array(
			'title'       => (string) ( $link['title'] ?? '' ),
			'url'         => (string) ( $link['url'] ?? '' ),
			'description' => (string) ( $link['description'] ?? '' ),
		);
	}

	/**
	 * One Markdown list line from a link array: "- [Title](url): description".
	 * Square brackets in the title are escaped so the link stays intact.
	 *
	 * @param array $link Keys: title, url, description (optional).
	 */
	public static function format_link( array $link ): string {
		$title = str_replace( array( '[', ']' ), array( '\[', '\]' ), (string) ( $link['title'] ?? '' ) );
		$line  = '- [' . $title . '](' . ( $link['url'] ?? '' ) . ')';

		$description = trim( (string) ( $link['description'] ?? '' ) );
		if ( '' !== $description ) {
			$line .= ': ' . $description;
		}
		return $line;
	}
}
