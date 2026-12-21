<?php
/**
 * Agent accessibility checks: problems in a page's HTML that stop AI agents
 * (and screen readers, which read pages the same way) from understanding or
 * using it. Run on the page as it is actually served, theme included.
 *
 * Each finding has the same shape:
 *   check    Machine name, e.g. "img-alt".
 *   label    One line for people: what is wrong.
 *   count    How many times it occurs.
 *   examples Up to three short examples, so it can be found on the page.
 *   fix      What to do about it.
 *
 * Used by Site Health, the editor preview and `wp accessible-to-agents accessibility`.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Health;

use DOMDocument;
use DOMElement;
use DOMXPath;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class AccessibilityAudit {

	/** Link texts that say nothing about where the link goes. */
	private const VAGUE_LINK_TEXT = array( 'click here', 'here', 'read more', 'more', 'learn more', 'find out more', 'link', 'this', 'continue', 'details', 'go' );

	/** Examples listed per finding. */
	private const MAX_EXAMPLES = 3;

	/**
	 * Fetch a page on this site and audit it.
	 *
	 * @param string $url Page URL.
	 * @return array[]|WP_Error Findings (empty when all is well).
	 */
	public static function audit_url( string $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'headers'     => array(
					'Accept'                                       => 'text/html',
					\AccessibleToAgents\Markdown\FullPage::CHECK_HEADER => '1',
				),
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: 1: URL, 2: HTTP status */
			return new WP_Error( 'accessible_to_agents_audit_http', sprintf( __( '%1$s returned HTTP %2$d.', 'dtd-accessible-to-agents' ), $url, $code ) );
		}
		return self::audit( (string) wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Audit a full HTML page.
	 *
	 * @param string $html Page HTML.
	 * @return array[] Findings, most important first.
	 */
	public static function audit( string $html ): array {
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath = new DOMXPath( $dom );

		$findings = array_merge(
			self::page_basics( $xpath ),
			self::headings( $xpath ),
			self::images( $xpath ),
			self::links( $xpath ),
			self::buttons( $xpath ),
			self::form_fields( $xpath ),
			self::hover_menus( $xpath )
		);

		/**
		 * Filter agent accessibility findings for a page.
		 *
		 * @param array[] $findings Findings.
		 * @param string  $html     Page HTML.
		 */
		return (array) apply_filters( 'accessible_to_agents_accessibility_findings', $findings, $html );
	}

	// ------------------------------------------------------------------
	// The checks.
	// ------------------------------------------------------------------

	/** The page says what language it is in and has a title. */
	private static function page_basics( DOMXPath $xpath ): array {
		$findings = array();
		$html     = $xpath->query( '/html' )->item( 0 );
		if ( $html instanceof DOMElement && '' === trim( $html->getAttribute( 'lang' ) ) ) {
			$findings[] = self::finding( 'lang', __( 'The page doesn’t say what language it’s in.', 'dtd-accessible-to-agents' ), 1, array(), __( 'Your theme should print language_attributes() in its <html> tag.', 'dtd-accessible-to-agents' ) );
		}
		$title = $xpath->query( '//head/title' )->item( 0 );
		if ( ! $title || '' === trim( $title->textContent ) ) {
			$findings[] = self::finding( 'title', __( 'The page has no title.', 'dtd-accessible-to-agents' ), 1, array(), __( 'Your theme should support the "title-tag" feature.', 'dtd-accessible-to-agents' ) );
		}
		return $findings;
	}

	/** One main heading, and no skipped levels (an h2 followed by an h4). */
	private static function headings( DOMXPath $xpath ): array {
		$findings = array();
		$levels   = array();
		foreach ( $xpath->query( '//body//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' ) as $heading ) {
			$levels[] = array( (int) substr( $heading->nodeName, 1 ), self::text( $heading ) );
		}

		$h1 = count( array_filter( $levels, static fn( $level ) => 1 === $level[0] ) );
		if ( 0 === $h1 ) {
			$findings[] = self::finding( 'h1', __( 'The page has no main heading (h1).', 'dtd-accessible-to-agents' ), 1, array(), __( 'Give each page one h1, usually its title.', 'dtd-accessible-to-agents' ) );
		} elseif ( $h1 > 1 ) {
			$examples   = array_map( static fn( $level ) => $level[1], array_values( array_filter( $levels, static fn( $level ) => 1 === $level[0] ) ) );
			$findings[] = self::finding( 'h1', __( 'The page has more than one main heading (h1).', 'dtd-accessible-to-agents' ), $h1, $examples, __( 'Keep one h1 for the page title and use h2 for sections. Page builders often set a heading level per widget.', 'dtd-accessible-to-agents' ) );
		}

		$skips    = 0;
		$examples = array();
		for ( $i = 1, $n = count( $levels ); $i < $n; $i++ ) {
			if ( $levels[ $i ][0] > $levels[ $i - 1 ][0] + 1 ) {
				++$skips;
				$examples[] = 'h' . $levels[ $i - 1 ][0] . ' → h' . $levels[ $i ][0] . ': ' . $levels[ $i ][1];
			}
		}
		if ( $skips ) {
			$findings[] = self::finding( 'heading-order', __( 'Heading levels are skipped.', 'dtd-accessible-to-agents' ), $skips, $examples, __( 'Go down one level at a time (h2, then h3). Agents use headings to understand how a page is organised.', 'dtd-accessible-to-agents' ) );
		}
		return $findings;
	}

	/** Images need alt text (alt="" is fine for decoration). */
	private static function images( DOMXPath $xpath ): array {
		$missing = array();
		foreach ( $xpath->query( '//body//img[not(@alt)]' ) as $img ) {
			/** @var DOMElement $img */
			if ( '1' === $img->getAttribute( 'width' ) || 'presentation' === $img->getAttribute( 'role' ) || 'true' === $img->getAttribute( 'aria-hidden' ) ) {
				continue; // Tracking pixels and images marked as decoration.
			}
			$missing[] = basename( (string) wp_parse_url( $img->getAttribute( 'src' ), PHP_URL_PATH ) );
		}
		if ( ! $missing ) {
			return array();
		}
		return array( self::finding( 'img-alt', __( 'Images have no alt text.', 'dtd-accessible-to-agents' ), count( $missing ), $missing, __( 'Describe each image in its Alt text field in the Media Library or the image block. Use an empty alt only for decoration.', 'dtd-accessible-to-agents' ) ) );
	}

	/** Links must say where they go. */
	private static function links( DOMXPath $xpath ): array {
		$empty = 0;
		$vague = array();
		foreach ( $xpath->query( '//body//a[@href]' ) as $link ) {
			/** @var DOMElement $link */
			$name = self::accessible_name( $xpath, $link );
			if ( '' === $name ) {
				++$empty;
			} elseif ( in_array( strtolower( rtrim( $name, '.…!→›» ' ) ), self::VAGUE_LINK_TEXT, true ) ) {
				$vague[] = $name;
			}
		}
		$findings = array();
		if ( $empty ) {
			$findings[] = self::finding( 'link-empty', __( 'Links have no text at all.', 'dtd-accessible-to-agents' ), $empty, array(), __( 'Usually icon-only links (social icons, logos) or theme links with nothing inside, such as an empty author link. Add text, image alt text or an aria-label.', 'dtd-accessible-to-agents' ) );
		}
		if ( $vague ) {
			$findings[] = self::finding( 'link-vague', __( 'Links say nothing about where they go.', 'dtd-accessible-to-agents' ), count( $vague ), array_unique( $vague ), __( 'Replace "Read more" or "Click here" with what the link is about, e.g. "Read our pricing".', 'dtd-accessible-to-agents' ) );
		}
		return $findings;
	}

	/** Buttons need a name. */
	private static function buttons( DOMXPath $xpath ): array {
		$count = 0;
		foreach ( $xpath->query( '//body//*[self::button or @role="button"]' ) as $button ) {
			if ( '' === self::accessible_name( $xpath, $button ) ) {
				++$count;
			}
		}
		return $count ? array( self::finding( 'button-name', __( 'Buttons have no label.', 'dtd-accessible-to-agents' ), $count, array(), __( 'Icon-only buttons (menu, search, close) need an aria-label saying what they do.', 'dtd-accessible-to-agents' ) ) ) : array();
	}

	/** Form fields need a label (a placeholder isn't one). */
	private static function form_fields( DOMXPath $xpath ): array {
		$missing = array();
		$fields  = $xpath->query( '//body//input[not(@type="hidden" or @type="submit" or @type="button" or @type="reset" or @type="image")] | //body//select | //body//textarea' );
		foreach ( $fields as $field ) {
			/** @var DOMElement $field */
			$id       = $field->getAttribute( 'id' );
			$labelled = '' !== trim( $field->getAttribute( 'aria-label' ) . $field->getAttribute( 'aria-labelledby' ) . $field->getAttribute( 'title' ) )
				|| $xpath->query( 'ancestor::label', $field )->length > 0
				|| ( '' !== $id && ! str_contains( $id, '"' ) && $xpath->query( '//label[@for="' . $id . '"]' )->length > 0 );
			if ( ! $labelled ) {
				$missing[] = $field->getAttribute( 'name' ) ? $field->getAttribute( 'name' ) : $field->nodeName;
			}
		}
		if ( ! $missing ) {
			return array();
		}
		return array( self::finding( 'field-label', __( 'Form fields have no label.', 'dtd-accessible-to-agents' ), count( $missing ), $missing, __( 'Give each field a visible label. Agents filling in a form (and screen readers) can’t rely on placeholder text.', 'dtd-accessible-to-agents' ) ) );
	}

	/**
	 * Submenus that may only open on hover. A menu with nested lists but no
	 * toggle anywhere (no aria-expanded) usually opens its submenus only when
	 * a mouse hovers, which agents and keyboards can't do.
	 */
	private static function hover_menus( DOMXPath $xpath ): array {
		$count = 0;
		foreach ( $xpath->query( '//body//nav | //body//*[@role="navigation"]' ) as $nav ) {
			$has_submenus = $xpath->query( './/li//ul', $nav )->length > 0;
			$has_toggles  = $xpath->query( './/*[@aria-expanded]', $nav )->length > 0;
			if ( $has_submenus && ! $has_toggles ) {
				++$count;
			}
		}
		return $count ? array( self::finding( 'hover-menu', __( 'Submenus may only open on hover.', 'dtd-accessible-to-agents' ), $count, array(), __( 'Agents and keyboard users can’t hover. Use a theme or menu block whose submenus open with a button (one that sets aria-expanded).', 'dtd-accessible-to-agents' ) ) ) : array();
	}

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	/** What an agent or screen reader would call this element. */
	private static function accessible_name( DOMXPath $xpath, DOMElement $element ): string {
		$name = trim( $element->getAttribute( 'aria-label' ) );
		if ( '' === $name && '' !== $element->getAttribute( 'aria-labelledby' ) ) {
			foreach ( preg_split( '/\s+/', trim( $element->getAttribute( 'aria-labelledby' ) ) ) as $id ) {
				$target = str_contains( $id, '"' ) ? null : $xpath->query( '//*[@id="' . $id . '"]' )->item( 0 );
				$name  .= $target ? ' ' . self::text( $target ) : '';
			}
			$name = trim( $name );
		}
		if ( '' === $name ) {
			$name = self::text( $element );
		}
		if ( '' === $name ) {
			foreach ( $xpath->query( './/img[@alt]', $element ) as $img ) {
				$name .= ' ' . trim( $img->getAttribute( 'alt' ) );
			}
			$name = trim( $name . ' ' . $element->getAttribute( 'title' ) );
		}
		return $name;
	}

	/** Visible text: whitespace collapsed, icon-font characters removed. */
	private static function text( \DOMNode $node ): string {
		$text = preg_replace( '/[\x{E000}-\x{F8FF}]/u', '', (string) $node->textContent );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	private static function finding( string $check, string $label, int $count, array $examples, string $fix ): array {
		$examples = array_slice( array_values( array_filter( array_map( static fn( $e ) => mb_strimwidth( (string) $e, 0, 80, '…' ), $examples ) ) ), 0, self::MAX_EXAMPLES );
		return array(
			'check'    => $check,
			'label'    => $label,
			'count'    => $count,
			'examples' => $examples,
			'fix'      => $fix,
		);
	}
}
