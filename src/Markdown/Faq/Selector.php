<?php
/**
 * Turns a simple CSS selector into XPath, so FAQ adapters and the custom
 * selector settings can be written the way people know: ".faq-item .question".
 *
 * Supported (enough for builder markup, deliberately nothing more):
 *   tag   .class   #id   [attr]   [attr="value"]   [attr*="value"]
 *   combined:  div.faq-item[data-open]
 *   descendant "a b" and child "a > b"
 *   groups:    ".a, .b"
 *
 * Anything else returns null, and the selector is ignored.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use AccessibleToAgents\Markdown\Dom;

defined( 'ABSPATH' ) || exit;

final class Selector {

	/**
	 * XPath that finds matches *inside* a context node (".//…"),
	 * or null when the selector uses syntax we don't support.
	 *
	 * @param string $css CSS selector.
	 */
	public static function to_xpath( string $css ): ?string {
		$css = trim( $css );
		if ( '' === $css ) {
			return null;
		}

		$groups = array();
		foreach ( explode( ',', $css ) as $group ) {
			$xpath = self::group_to_xpath( trim( $group ) );
			if ( null === $xpath ) {
				return null;
			}
			$groups[] = $xpath;
		}
		return implode( ' | ', $groups );
	}

	/** One selector without commas, e.g. ".faq > .question". */
	private static function group_to_xpath( string $css ): ?string {
		if ( '' === $css ) {
			return null;
		}
		// Put spaces round ">" so it splits as its own part.
		$parts = preg_split( '/\s+/', trim( (string) preg_replace( '/\s*>\s*/', ' > ', $css ) ) );

		$xpath = '.';
		$axis  = '//';
		foreach ( $parts as $part ) {
			if ( '>' === $part ) {
				$axis = '/';
				continue;
			}
			$step = self::compound_to_xpath( $part );
			if ( null === $step ) {
				return null;
			}
			$xpath .= $axis . $step;
			$axis   = '//';
		}
		return $xpath;
	}

	/** One compound selector, e.g. "div.faq-item#first[data-open]". */
	private static function compound_to_xpath( string $css ): ?string {
		$pattern = '/^([a-z][a-z0-9-]*|\*)?((?:[.#][a-z0-9_-]+|\[[a-z0-9_:-]+(?:\*?=(?:"[^"]*"|\'[^\']*\'|[a-z0-9_-]+))?\])*)$/i';
		if ( ! preg_match( $pattern, $css, $match ) || ( '' === ( $match[1] ?? '' ) && '' === ( $match[2] ?? '' ) ) ) {
			return null;
		}

		$tag        = '' !== ( $match[1] ?? '' ) ? strtolower( $match[1] ) : '*';
		$conditions = array();

		preg_match_all( '/[.#][a-z0-9_-]+|\[[^\]]+\]/i', $match[2] ?? '', $pieces );
		foreach ( $pieces[0] as $piece ) {
			if ( '.' === $piece[0] ) {
				$conditions[] = Dom::has_class( substr( $piece, 1 ) );
			} elseif ( '#' === $piece[0] ) {
				$conditions[] = '@id="' . substr( $piece, 1 ) . '"';
			} else {
				$conditions[] = self::attribute_condition( substr( $piece, 1, -1 ) );
			}
		}

		return $tag . ( $conditions ? '[' . implode( ' and ', $conditions ) . ']' : '' );
	}

	/** [attr], [attr="value"] or [attr*="value"] → XPath condition. */
	private static function attribute_condition( string $inside ): string {
		if ( ! preg_match( '/^([a-z0-9_:-]+)(\*?=)?(.*)$/i', $inside, $match ) ) {
			return 'false()';
		}
		$name  = $match[1];
		$value = trim( $match[3], '"\'' );
		if ( empty( $match[2] ) ) {
			return '@' . $name;
		}
		// Values are limited to quote-free text by the pattern above, so this is safe to embed.
		$value = str_replace( '"', '', $value );
		return '*=' === $match[2] ? 'contains(@' . $name . ', "' . $value . '")' : '@' . $name . '="' . $value . '"';
	}
}
