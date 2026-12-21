<?php
/**
 * Decides whether a post may be shown to AI agents.
 *
 * Excluded posts get a 404 on their .md URL, keep normal HTML when Markdown is
 * requested via the Accept header, and are left out of llms.txt and sitemap.md.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

use AccessibleToAgents\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Exclusions {

	/**
	 * Why a post is excluded, or null when agents may see it.
	 *
	 * @param WP_Post $post Post.
	 * @return string|null Reason code (see label()).
	 */
	public static function reason( WP_Post $post ): ?string {
		$reason = null;

		if ( ! in_array( $post->post_type, (array) Settings::get( 'post_types' ), true ) ) {
			$reason = 'post_type';
		} elseif ( 'publish' !== $post->post_status ) {
			$reason = 'not_published';
		} elseif ( '' !== $post->post_password ) {
			$reason = 'password';
		} elseif ( get_post_meta( $post->ID, 'accessible_to_agents_exclude', true ) ) {
			$reason = 'manual';
		} elseif ( self::in_excluded_category( $post ) ) {
			$reason = 'category';
		} elseif ( Settings::enabled( 'respect_noindex' ) && self::is_noindex( $post ) ) {
			$reason = 'noindex';
		}

		/**
		 * Filter the exclusion decision. Return a reason string to exclude, null to include.
		 *
		 * @param string|null $reason Current reason.
		 * @param WP_Post     $post   Post.
		 */
		return apply_filters( 'accessible_to_agents_exclusion_reason', $reason, $post );
	}

	/** Is the post visible to agents? */
	public static function is_allowed( WP_Post $post ): bool {
		return null === self::reason( $post );
	}

	/**
	 * Human-readable explanation for a reason code.
	 *
	 * @param string $reason Reason code.
	 */
	public static function label( string $reason ): string {
		$labels = array(
			'post_type'     => __( 'This post type is not included in Accessible to Agents settings.', 'dtd-accessible-to-agents' ),
			'not_published' => __( 'Only published content is shown to agents.', 'dtd-accessible-to-agents' ),
			'password'      => __( 'Password-protected content is never shown to agents.', 'dtd-accessible-to-agents' ),
			'manual'        => __( 'Hidden from agents in this post’s settings.', 'dtd-accessible-to-agents' ),
			'category'      => __( 'It is in a category excluded in Accessible to Agents settings.', 'dtd-accessible-to-agents' ),
			'noindex'       => __( 'It is set to noindex in your SEO plugin.', 'dtd-accessible-to-agents' ),
		);
		return $labels[ $reason ] ?? $reason;
	}

	private static function in_excluded_category( WP_Post $post ): bool {
		$terms = (array) Settings::get( 'excluded_terms' );
		return $terms && has_term( $terms, 'category', $post );
	}

	/** Noindex as set by Yoast SEO, Rank Math or SEOPress. */
	private static function is_noindex( WP_Post $post ): bool {
		// Yoast SEO: "1" = noindex, "2" = index, "" = post type default.
		if ( '1' === get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}

		// Rank Math: array of robots directives.
		$rank_math = get_post_meta( $post->ID, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}

		// SEOPress: "yes" = noindex.
		return 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true );
	}
}
