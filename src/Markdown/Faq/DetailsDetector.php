<?php
/**
 * Layer 3: native disclosure widgets, <details><summary>Question</summary>Answer</details>.
 * Used by the core Details block, Elementor's nested accordion and many themes.
 *
 * <details> is also used for "Show more" boxes, so a summary that reads like a
 * question ("…?") is trusted more than one that doesn't.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class DetailsDetector extends Detector {

	public const SOURCE              = 'details';
	public const CONFIDENCE          = 0.7;
	public const CONFIDENCE_QUESTION = 0.9;

	public function detect( DOMXPath $xpath ): array {
		$items = array();
		foreach ( $xpath->query( '//details/summary[1]' ) as $summary ) {
			/** @var DOMElement $summary */
			$details = $summary->parentNode;
			if ( ! $details instanceof DOMElement || $this->is_tab( $xpath, $summary ) ) {
				continue;
			}
			$item = $this->item( $summary, $details, self::SOURCE, self::CONFIDENCE );
			if ( $item ) {
				$item->confidence = preg_match( '/[?？]$/u', $item->question ) ? self::CONFIDENCE_QUESTION : self::CONFIDENCE;
				$items[] = $item;
			}
		}
		return $items;
	}
}
