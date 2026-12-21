<?php
/**
 * Layer 7 (off by default): a heading that ends in "?" followed by text.
 *
 *   <h3>Do you deliver?</h3>
 *   <p>Yes, within 10 miles.</p>
 *
 * The answer is everything after the heading up to the next heading. Plenty of
 * "?" headings aren't FAQs ("Why choose us?"), hence the low confidence and
 * the setting being off by default. The page is not changed: it's already a
 * heading.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use AccessibleToAgents\Markdown\Dom;
use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class HeadingDetector extends Detector {

	public const SOURCE     = 'heading';
	public const CONFIDENCE = 0.5;

	private const HEADINGS = 'self::h2 or self::h3 or self::h4 or self::h5 or self::h6';

	public function detect( DOMXPath $xpath ): array {
		$items = array();
		foreach ( $xpath->query( '//body//*[' . self::HEADINGS . ']' ) as $heading ) {
			/** @var DOMElement $heading */
			$question = Dom::text( $heading );
			if ( ! preg_match( '/[?？]$/u', $question ) || mb_strlen( $question ) > self::MAX_QUESTION_LENGTH || $this->is_tab( $xpath, $heading ) ) {
				continue;
			}

			$answer_html = $this->answer_after( $xpath, $heading );
			if ( '' === trim( wp_strip_all_tags( $answer_html ) ) ) {
				continue;
			}

			$item                   = new FaqItem( $question, $answer_html, self::SOURCE, self::CONFIDENCE );
			$item->question_element = $heading;
			$item->make_heading     = false;
			$items[]                = $item;
		}
		return $items;
	}

	/**
	 * HTML of the elements after the heading, up to the next heading.
	 *
	 * Builders often wrap a heading in its own <div>s, so first step out of any
	 * wrapper that holds nothing but the heading.
	 *
	 * @param DOMXPath   $xpath   XPath.
	 * @param DOMElement $heading Heading.
	 */
	private function answer_after( DOMXPath $xpath, DOMElement $heading ): string {
		$start = $heading;
		while (
			$start->parentNode instanceof DOMElement
			&& 'body' !== $start->parentNode->nodeName
			&& Dom::text( $start->parentNode ) === Dom::text( $heading )
		) {
			$start = $start->parentNode;
		}

		$html = '';
		for ( $sibling = $start->nextSibling; $sibling; $sibling = $sibling->nextSibling ) {
			if ( $sibling instanceof DOMElement && $xpath->query( 'descendant-or-self::*[' . self::HEADINGS . ' or self::h1]', $sibling )->length > 0 ) {
				break;
			}
			$html .= $sibling->ownerDocument->saveHTML( $sibling );
		}
		return trim( $html );
	}
}
