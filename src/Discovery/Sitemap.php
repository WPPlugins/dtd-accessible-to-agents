<?php
/**
 * Builds /sitemap.md: every Markdown URL on the site, grouped by post type.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Markdown\Cache;

defined( 'ABSPATH' ) || exit;

final class Sitemap {

	/** Default max entries per post type. */
	private const LIMIT_PER_TYPE = 1000;

	public static function build(): string {
		$cached = Cache::get_file( 'sitemap' );
		if ( null !== $cached ) {
			return $cached;
		}

		/**
		 * Filter how many posts of each type are listed in sitemap.md.
		 *
		 * @param int $limit Posts per type.
		 */
		$limit = (int) apply_filters( 'accessible_to_agents_sitemap_limit', self::LIMIT_PER_TYPE );

		$site = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		/* translators: %s: site name */
		$out = '# ' . sprintf( __( '%s – Markdown sitemap', 'dtd-accessible-to-agents' ), $site ) . "\n\n";

		foreach ( ContentIndex::post_types() as $name => $type ) {
			$posts = ContentIndex::posts( $name, $limit );
			if ( ! $posts ) {
				continue;
			}
			$out .= '## ' . $type->labels->name . "\n\n";
			foreach ( $posts as $post ) {
				$line = rtrim( ContentIndex::list_item( $post, false ) );
				/* translators: %s: date */
				$out .= $line . ' – ' . sprintf( __( 'updated %s', 'dtd-accessible-to-agents' ), get_post_modified_time( 'Y-m-d', true, $post ) ) . "\n";
			}
			$out .= "\n";
		}

		$out = (string) apply_filters( 'accessible_to_agents_sitemap_md', trim( $out ) . "\n" );

		Cache::set_file( 'sitemap', $out );
		return $out;
	}
}
