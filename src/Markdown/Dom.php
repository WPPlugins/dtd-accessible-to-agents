<?php
/**
 * Small DOM helpers shared by the cleanup classes (Cleaner, Widgets, Tabs, Faq).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use DOMDocument;
use DOMElement;
use DOMNode;

defined( 'ABSPATH' ) || exit;

final class Dom {

	/** XPath condition: the element has this CSS class. */
	public static function has_class( string $class ): string {
		return 'contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")';
	}

	/** Visible text: whitespace collapsed, icon-font characters removed. */
	public static function text( DOMNode $node ): string {
		$text = preg_replace( '/[\x{E000}-\x{F8FF}]/u', '', (string) $node->textContent );
		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $text ) );
	}

	/** HTML of everything inside an element. */
	public static function inner_html( DOMNode $node ): string {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $node->ownerDocument->saveHTML( $child );
		}
		return trim( $html );
	}

	/** An <h3> holding the given text. */
	public static function heading( DOMDocument $dom, string $text ): DOMElement {
		$heading = $dom->createElement( 'h3' );
		$heading->appendChild( $dom->createTextNode( $text ) );
		return $heading;
	}

	public static function remove( DOMNode $node ): void {
		if ( $node->parentNode ) {
			$node->parentNode->removeChild( $node );
		}
	}

	/** Is the node still part of the page (not removed during cleanup)? */
	public static function is_attached( DOMNode $node ): bool {
		while ( $node->parentNode ) {
			$node = $node->parentNode;
		}
		return $node instanceof DOMDocument;
	}
}
