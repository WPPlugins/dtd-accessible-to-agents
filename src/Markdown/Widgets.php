<?php
/**
 * Turns interactive page-builder widgets into plain document structure,
 * so the Markdown reads the way the page looks:
 *
 * - Animated counters become "Title: 1,250"
 * - Rows of icon + text ("icon lists") become real lists
 *
 * Accordions / FAQs are handled by Markdown\Faq\Finder, tabs by Markdown\Tabs.
 * Builders mark counters up differently, so each one is listed below by its
 * CSS classes. To support another builder, add a line.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use DOMDocument;
use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class Widgets {

	/** Animated counters: [ counter class, number class, title class ]. */
	private const COUNTERS = array(
		array( 'elementor-counter', 'elementor-counter-number-wrapper', 'elementor-counter-title' ),
		array( 'et_pb_number_counter', 'percent', 'title' ),
		array( 'et_pb_circle_counter', 'percent', 'et_pb_module_header' ),
	);

	/** Longest text an icon-list item can have. Longer than this, it's a feature card, not a list item. */
	private const ICON_LIST_ITEM_MAX_LENGTH = 150;

	private DOMDocument $dom;
	private DOMXPath $xpath;

	public function __construct( DOMDocument $dom, DOMXPath $xpath ) {
		$this->dom   = $dom;
		$this->xpath = $xpath;
	}

	/** Counters count up with JavaScript from 0 or empty. Show "Title: number" using the real value. */
	public function counters_to_text(): void {
		// Divi: <div data-number-value="87">…<span class="percent-value"></span>.
		foreach ( $this->xpath->query( '//*[@data-number-value]//*[' . Dom::has_class( 'percent-value' ) . ']' ) as $value ) {
			$counter = $this->xpath->query( 'ancestor::*[@data-number-value][1]', $value )->item( 0 );
			if ( $counter instanceof DOMElement && '' === Dom::text( $value ) ) {
				$value->textContent = $counter->getAttribute( 'data-number-value' );
			}
		}
		// Elementor: <span class="elementor-counter-number" data-to-value="1250" data-delimiter=",">0</span>.
		foreach ( $this->xpath->query( '//*[@data-to-value]' ) as $number ) {
			/** @var DOMElement $number */
			$value     = $number->getAttribute( 'data-to-value' );
			$delimiter = $number->getAttribute( 'data-delimiter' );
			if ( '' !== $delimiter && ctype_digit( $value ) ) {
				$value = number_format( (float) $value, 0, '.', $delimiter );
			}
			$number->textContent = $value;
		}

		foreach ( self::COUNTERS as list( $counter_class, $number_class, $title_class ) ) {
			foreach ( iterator_to_array( $this->xpath->query( '//*[' . Dom::has_class( $counter_class ) . ']' ) ) as $counter ) {
				$number = $this->xpath->query( './/*[' . Dom::has_class( $number_class ) . ']', $counter )->item( 0 );
				$title  = $this->xpath->query( './/*[' . Dom::has_class( $title_class ) . ']', $counter )->item( 0 );
				if ( ! $number || ! $counter->parentNode ) {
					continue;
				}
				$text = $title && '' !== Dom::text( $title ) ? Dom::text( $title ) . ': ' . Dom::text( $number ) : Dom::text( $number );
				$paragraph = $this->dom->createElement( 'p' );
				$paragraph->appendChild( $this->dom->createTextNode( $text ) );
				$counter->parentNode->replaceChild( $paragraph, $counter );
			}
		}
	}

	// ------------------------------------------------------------------
	// Icon lists. Run first, before icons (svg) are removed.
	// ------------------------------------------------------------------

	/**
	 * Rows of "icon + short text" are lists on screen, but many builders mark them
	 * up as plain divs or paragraphs. Turn them into <ul> lists.
	 */
	public function icon_lists_to_lists(): void {
		$candidates = $this->xpath->query( '//body//*[count(*) >= 2][not(self::ul or self::ol or self::table or self::thead or self::tbody or self::tr or self::svg or ancestor::svg)]' );
		foreach ( iterator_to_array( $candidates ) as $parent ) {
			$items = array();
			foreach ( $parent->childNodes as $child ) {
				if ( $child instanceof DOMElement ) {
					$items[] = $child;
				} elseif ( '' !== trim( $child->textContent ) ) {
					continue 2; // Loose text between the items: not a list.
				}
			}
			foreach ( $items as $item ) {
				if ( ! $this->is_icon_list_item( $item ) ) {
					continue 2;
				}
			}

			$list = $this->dom->createElement( 'ul' );
			foreach ( $items as $item ) {
				$list_item = $this->dom->createElement( 'li' );
				while ( $item->firstChild ) {
					$list_item->appendChild( $item->firstChild );
				}
				$list->appendChild( $list_item );
				$parent->removeChild( $item );
			}
			$parent->appendChild( $list );
		}
	}

	/** An icon (svg, or an empty <i> icon-font element) plus a short line of text, and nothing bigger. */
	private function is_icon_list_item( DOMElement $item ): bool {
		$has_icon = $this->xpath->query( './/svg | .//i[not(normalize-space())]', $item )->length > 0;
		$text     = Dom::text( $item );
		$is_short = '' !== $text && mb_strlen( $text ) <= self::ICON_LIST_ITEM_MAX_LENGTH;
		$is_plain = 0 === $this->xpath->query( './/h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6 | .//p | .//ul | .//ol | .//table | .//img', $item )->length;
		return $has_icon && $is_short && $is_plain;
	}
}
