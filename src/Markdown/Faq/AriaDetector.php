<?php
/**
 * Layer 4: accessible accordions. A header button points at its panel with
 * aria-controls:
 *
 *   <button aria-expanded="false" aria-controls="faq-1">Question?</button>
 *   <div id="faq-1" role="region">Answer</div>
 *
 * Works for any builder that follows the ARIA accordion pattern (Elementor's
 * accordion and toggle, SiteOrigin, many themes). Tabs use the same attribute
 * but role="tab", and are left to Markdown\Tabs.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class AriaDetector extends Detector {

	public const SOURCE     = 'aria';
	public const CONFIDENCE = 0.75;

	public function detect( DOMXPath $xpath ): array {
		$items    = array();
		$controls = $xpath->query( '//*[@aria-controls][self::button or @role="button" or @aria-expanded]' );

		foreach ( $controls as $control ) {
			/** @var DOMElement $control */
			if ( $this->is_tab( $xpath, $control ) ) {
				continue;
			}
			$panel = $this->controlled_element( $xpath, $control );

			// The panel must be a separate element, not a wrapper round the button
			// (<summary aria-controls="its own details">, which the details layer handles).
			if ( ! $panel || self::contains( $panel, $control ) || self::contains( $control, $panel ) ) {
				continue;
			}

			// A panel that holds other questions is a list, not an answer: e.g. a
			// "Show all 9 questions" button that reveals the rest of an FAQ list.
			if ( $this->holds_other_questions( $xpath, $panel ) ) {
				continue;
			}

			$item = $this->item( $control, $panel, self::SOURCE, self::CONFIDENCE );
			if ( $item ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * Does the panel hold a list of questions rather than one answer? True when
	 * it contains its own accordion buttons or <details>, or two or more headings
	 * (a single answer rarely has more than one heading).
	 */
	private function holds_other_questions( DOMXPath $xpath, DOMElement $panel ): bool {
		if ( $xpath->query( './/*[@aria-controls] | .//details', $panel )->length > 0 ) {
			return true;
		}
		return $xpath->query( './/h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6', $panel )->length >= 2;
	}

	/** The element whose id is the (first) value of aria-controls. */
	private function controlled_element( DOMXPath $xpath, DOMElement $control ): ?DOMElement {
		$id = strtok( trim( $control->getAttribute( 'aria-controls' ) ), " \t\n" );
		if ( false === $id || str_contains( $id, '"' ) ) {
			return null;
		}
		$panel = $xpath->query( '//*[@id="' . $id . '"]' )->item( 0 );
		return $panel instanceof DOMElement ? $panel : null;
	}
}
