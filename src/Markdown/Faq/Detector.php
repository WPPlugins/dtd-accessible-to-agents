<?php
/**
 * Base class for one FAQ detector layer.
 *
 * A detector looks at the page and returns the questions it recognises as
 * FaqItem objects. It must not change the page: Finder decides what to keep
 * and rewrites the markup afterwards.
 *
 * To add your own layer, extend this class and add an instance with the
 * accessible_to_agents_faq_detectors filter.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use AccessibleToAgents\Markdown\Dom;
use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

abstract class Detector {

	/** Longest text we accept as a question. Longer than this, it's a paragraph, not a question. */
	protected const MAX_QUESTION_LENGTH = 300;

	/**
	 * Find FAQs on the page.
	 *
	 * @param DOMXPath $xpath XPath for the page being cleaned.
	 * @return FaqItem[]
	 */
	abstract public function detect( DOMXPath $xpath ): array;

	/**
	 * Build an item from the question and answer elements, or null when either is
	 * empty. When the question sits inside the answer element (<details><summary>),
	 * it is left out of the answer.
	 *
	 * @param DOMElement $question   Element holding the question.
	 * @param DOMElement $answer     Element holding the answer.
	 * @param string     $source     Detector name.
	 * @param float      $confidence 0–1.
	 */
	protected function item( DOMElement $question, DOMElement $answer, string $source, float $confidence ): ?FaqItem {
		$text = Dom::text( $question );
		if ( '' === $text || mb_strlen( $text ) > self::MAX_QUESTION_LENGTH ) {
			return null;
		}

		$item                   = new FaqItem( $text, '', $source, $confidence );
		$item->question_element = $question;
		$item->answer_element   = $answer;
		$item->answer_html      = self::answer_html( $item );

		return '' === trim( wp_strip_all_tags( $item->answer_html ) ) ? null : $item;
	}

	/**
	 * The answer element's HTML, without the question if it is inside it.
	 *
	 * @param FaqItem $item Item with an answer element.
	 */
	public static function answer_html( FaqItem $item ): string {
		$answer = $item->answer_element;
		if ( ! $answer ) {
			return $item->answer_html;
		}
		$html = '';
		foreach ( $answer->childNodes as $child ) {
			$is_question = $item->question_element && ( $child->isSameNode( $item->question_element ) || ( $child instanceof DOMElement && self::contains( $child, $item->question_element ) ) );
			if ( ! $is_question ) {
				$html .= $answer->ownerDocument->saveHTML( $child );
			}
		}
		return trim( $html );
	}

	/**
	 * Is this element (or what it sits in) a tab? Tabs are handled by
	 * Markdown\Tabs, never as FAQs. Used by the generic layers; builder
	 * adapters know their own markup and don't need it.
	 *
	 * @param DOMXPath   $xpath   XPath.
	 * @param DOMElement $element Element.
	 */
	protected function is_tab( DOMXPath $xpath, DOMElement $element ): bool {
		return $xpath->query( 'ancestor-or-self::*[@role="tab" or @role="tablist"]', $element )->length > 0;
	}

	/** Is $inner somewhere inside $outer? */
	public static function contains( DOMElement $outer, DOMElement $inner ): bool {
		for ( $node = $inner->parentNode; $node; $node = $node->parentNode ) {
			if ( $node->isSameNode( $outer ) ) {
				return true;
			}
		}
		return false;
	}
}
