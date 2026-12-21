<?php
/**
 * FAQs typed into the "FAQs for agents" editor field (post meta accessible_to_agents_faqs).
 *
 * Format: one FAQ per block, blocks separated by a blank line. The first line
 * of a block is the question, the lines under it are the answer:
 *
 *   Do you offer static IPs?
 *   Yes, on every business plan.
 *
 *   Can I keep my number?
 *   Yes, we port numbers for free.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use AccessibleToAgents\Editor\PostMeta;

defined( 'ABSPATH' ) || exit;

final class ManualFaqs {

	public const SOURCE     = 'manual';
	public const CONFIDENCE = 1.0;

	/**
	 * Manual FAQs for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return FaqItem[]
	 */
	public static function for_post( int $post_id ): array {
		return self::parse( (string) get_post_meta( $post_id, PostMeta::FAQS, true ) );
	}

	/**
	 * Parse the field's text. Blocks without an answer line are skipped.
	 *
	 * @param string $text Field value.
	 * @return FaqItem[]
	 */
	public static function parse( string $text ): array {
		$items = array();
		foreach ( preg_split( '/\R[ \t]*\R/', trim( $text ) ) as $block ) {
			$lines    = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $block ) ), 'strlen' ) );
			$question = array_shift( $lines );
			if ( null === $question || ! $lines ) {
				continue;
			}
			$answer_html = trim( wpautop( esc_html( implode( "\n", $lines ) ) ) );
			$items[]     = new FaqItem( $question, $answer_html, self::SOURCE, self::CONFIDENCE );
		}
		return $items;
	}
}
