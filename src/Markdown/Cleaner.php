<?php
/**
 * Cleans rendered post HTML before it is turned into Markdown.
 *
 * Removes things agents don't need (scripts, styles, forms, icons, hidden
 * elements), leftover page-builder shortcodes and empty wrapper elements left
 * behind by Elementor, Divi, WPBakery and friends. Collapsed tab and accordion
 * panels are kept: they are hidden, but hold real content.
 *
 * Tested with Elementor, Beaver Builder, SiteOrigin, Kadence Blocks, Spectra and
 * GenerateBlocks, plus leftover Divi / WPBakery shortcodes.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class Cleaner {

	/** @var Faq\FaqItem[] FAQs found by the last clean(). */
	private array $faqs = array();

	/** FAQ detection options (see Faq\Finder), or null to use the settings. */
	private ?array $faq_options;

	/**
	 * @param array|null $faq_options FAQ detection options. Null reads them from the settings.
	 */
	public function __construct( ?array $faq_options = null ) {
		$this->faq_options = $faq_options;
	}

	/** Elements that are always removed, with their contents. */
	private const REMOVE_TAGS = array( 'style', 'noscript', 'template', 'svg', 'canvas', 'form', 'input', 'select', 'textarea', 'nav', 'link', 'meta' );

	/** Link labels that only make sense on a clickable card. */
	private const READ_MORE = '/^(read|learn|find out|view|see) more\W*$|^continue reading\W*$/iu';

	/** Elements that may be empty on purpose and must not be removed as "empty wrappers". */
	private const KEEP_WHEN_EMPTY = array( 'img', 'br', 'hr', 'td', 'th', 'tr', 'iframe', 'video', 'audio', 'source' );

	/** Inline elements. Whitespace next to anything else is just markup indentation. */
	private const INLINE_TAGS = array( 'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'i', 'img', 'ins', 'kbd', 'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var' );

	/**
	 * Shortcode prefixes used by page builders. If these survive rendering
	 * (e.g. the builder plugin was deactivated) they are stripped as text.
	 */
	private const BUILDER_SHORTCODE_PREFIXES = array( 'vc_', 'et_pb_', 'fusion_', 'av_', 'cs_', 'x_', 'themify_', 'su_', 'tm_', 'mk_', 'ux_', 'elementor', 'fl_builder', 'tatsu_', 'oxygen', 'ct_' );

	/**
	 * Clean an HTML fragment.
	 *
	 * @param string $html Rendered post content.
	 */
	public function clean( string $html ): string {
		$html = $this->strip_leftover_shortcodes( $html );

		if ( '' === trim( $html ) ) {
			return '';
		}

		$dom = $this->load( $html );
		if ( ! $dom ) {
			return $html;
		}
		$xpath = new DOMXPath( $dom );

		$widgets = new Widgets( $dom, $xpath );
		$widgets->icon_lists_to_lists(); // Needs the icons, so before they are removed.
		$this->remove_unwanted( $xpath );
		$this->remove_hidden( $xpath ); // Needs aria-controls, so before accordions are rebuilt.

		// FAQs before tabs: some accordions (Beaver Builder) use role="tab".
		$faq        = new Faq\Finder( $xpath, $this->faq_options );
		$this->faqs = $faq->find();
		$faq->make_headings( $this->faqs );
		$this->remove_json_ld( $xpath ); // Kept until now for the FAQ JSON-LD layer.
		( new Tabs( $dom, $xpath ) )->titles_into_panels();
		$widgets->counters_to_text();

		$this->remove_controls( $xpath );
		$this->unwrap_card_links( $dom, $xpath );
		$this->fix_lazy_images( $xpath );
		$this->fix_elementor_videos( $dom, $xpath );
		$this->replace_embeds_with_links( $dom, $xpath );
		$this->remove_icon_glyphs( $xpath );
		$this->remove_empty_wrappers( $xpath );
		$this->separate_standalone_media_and_links( $dom, $xpath );
		$this->trim_block_whitespace( $xpath );

		$this->faqs = $faq->finalise( $this->faqs ); // Read the answers now they are cleaned.

		return $this->save( $dom );
	}

	/**
	 * Cards that are one big link (<a> around an image, date, heading and
	 * "Read more") can't be written as a Markdown link. Unwrap the outer link
	 * and link the card's heading instead (or its first paragraph if it has
	 * no heading), and drop the "Read more" label, which then means nothing.
	 *
	 * @param DOMDocument $dom   Document.
	 * @param DOMXPath    $xpath XPath.
	 */
	private function unwrap_card_links( DOMDocument $dom, DOMXPath $xpath ): void {
		foreach ( iterator_to_array( $xpath->query( '//a[@href][.//h1 or .//h2 or .//h3 or .//h4 or .//h5 or .//h6 or .//p]' ) ) as $card ) {
			if ( ! Dom::is_attached( $card ) ) {
				continue;
			}
			$href   = $card->getAttribute( 'href' );
			$target = $xpath->query( './/h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6', $card )->item( 0 );
			foreach ( $target ? array() : $xpath->query( './/p[normalize-space()]', $card ) as $paragraph ) {
				if ( ! preg_match( self::READ_MORE, Dom::text( $paragraph ) ) ) {
					$target = $paragraph;
					break;
				}
			}
			if ( ! $target ) {
				continue; // Nothing to move the link onto: leave it as it is.
			}

			foreach ( iterator_to_array( $xpath->query( './/*', $card ) ) as $element ) {
				if ( Dom::is_attached( $element ) && 0 === $xpath->query( './*', $element )->length && preg_match( self::READ_MORE, Dom::text( $element ) ) ) {
					Dom::remove( $element );
				}
			}

			$link = $dom->createElement( 'a' );
			$link->setAttribute( 'href', $href );
			while ( $target->firstChild ) {
				$link->appendChild( $target->firstChild );
			}
			$target->appendChild( $link );

			// Replace the card link with its contents.
			while ( $card->firstChild ) {
				$card->parentNode->insertBefore( $card->firstChild, $card );
			}
			Dom::remove( $card );
		}
	}

	/**
	 * FAQs found by the last clean().
	 *
	 * @return Faq\FaqItem[]
	 */
	public function faqs(): array {
		return $this->faqs;
	}

	/**
	 * Remove leftover page-builder shortcodes such as [vc_row] or [et_pb_text admin_label="x"].
	 * The text between opening and closing tags is kept.
	 *
	 * @param string $html HTML.
	 */
	public function strip_leftover_shortcodes( string $html ): string {
		/**
		 * Filter the list of page-builder shortcode prefixes to strip.
		 *
		 * @param string[] $prefixes Shortcode name prefixes.
		 */
		$prefixes = (array) apply_filters( 'accessible_to_agents_markdown_shortcode_prefixes', self::BUILDER_SHORTCODE_PREFIXES );
		$prefixes = implode( '|', array_map( 'preg_quote', $prefixes ) );

		// [prefix_anything ...] and [/prefix_anything].
		$html = preg_replace( '/\[\/?(?:' . $prefixes . ')[a-z0-9_\-]*(?:\s[^\]]*)?\]/i', '', $html );

		// Any other unregistered shortcode that has attributes, e.g. [gallery_pro id="3"].
		// Remember each name we strip, so its closing tag can go too.
		$stripped_names = array();
		$html           = preg_replace_callback(
			'/\[([a-z][a-z0-9_\-]*)(\s+[a-z0-9_\-]+=[^\]]*)\]/i',
			static function ( $match ) use ( &$stripped_names ) {
				if ( shortcode_exists( $match[1] ) ) {
					return $match[0];
				}
				$stripped_names[] = strtolower( $match[1] );
				return '';
			},
			$html
		);

		// Closing tags have no attributes, e.g. [/gallery_pro]. Only remove the
		// ones whose opening tag was removed above, so plain "[/note]" text is kept.
		foreach ( array_unique( $stripped_names ) as $name ) {
			$html = preg_replace( '/\[\/' . preg_quote( $name, '/' ) . '\]/i', '', $html );
		}

		return $html;
	}

	/**
	 * Remove all media: images, video, audio, embeds, and the figures and
	 * links that only existed to hold them. Used when "Include media" is off.
	 *
	 * @param string $html HTML.
	 */
	public function remove_media( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}
		$dom = $this->load( $html );
		if ( ! $dom ) {
			return $html;
		}
		$xpath = new DOMXPath( $dom );
		$media = 'self::img or self::picture or self::video or self::audio or self::iframe or self::embed or self::object'; // Not svg: inline svgs are icons, removed later by the cleanup.

		$queries = array(
			// Figures around media go with their caption, but not figures holding tables or quotes.
			'//figure[.//*[' . $media . ']][not(.//table or .//blockquote)]',
			'//*[' . $media . ']',
			// Embed blocks whose oEmbed failed are just a bare URL inside a wrapper.
			'//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-embed ")]',
			// Elementor's video widget (its player is built with JavaScript).
			'//*[@data-widget_type="video.default"]',
		);
		foreach ( $queries as $query ) {
			foreach ( iterator_to_array( $xpath->query( $query ) ) as $node ) {
				if ( $node->parentNode ) {
					$node->parentNode->removeChild( $node );
				}
			}
		}

		// Links that only wrapped an image (e.g. gallery "open full size" links) are now empty.
		foreach ( iterator_to_array( $xpath->query( '//a' ) ) as $link ) {
			if ( '' === trim( $link->textContent ) && $link->parentNode ) {
				$link->parentNode->removeChild( $link );
			}
		}

		return $this->save( $dom );
	}

	/** Parse an HTML fragment into a DOMDocument (UTF-8 safe). */
	private function load( string $html ): ?DOMDocument {
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML(
			'<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>',
			LIBXML_NOERROR | LIBXML_NOWARNING
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return $loaded ? $dom : null;
	}

	/** Return the inner HTML of <body>. */
	private function save( DOMDocument $dom ): string {
		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return '';
		}
		$html = '';
		foreach ( $body->childNodes as $child ) {
			$html .= $dom->saveHTML( $child );
		}
		return $html;
	}

	/** Remove unwanted tags, comments and builder duplicates. */
	private function remove_unwanted( DOMXPath $xpath ): void {
		$queries = array(
			// Unwanted tags.
			'//' . implode( ' | //', self::REMOVE_TAGS ),
			// Scripts, except JSON-LD: the FAQ detector reads it, then remove_json_ld() removes it.
			'//script[not(@type="application/ld+json")]',
			// HTML comments (builders leave lots of these).
			'//comment()',
			// Anything a theme or block marks as not for agents.
			'//*[@data-agents-skip]',
		);
		// Note: empty font-icon elements (<i class="fa fa-star"></i>) are removed
		// later by remove_empty_wrappers().

		/**
		 * Filter the XPath queries for elements removed during cleanup.
		 *
		 * @param string[] $queries XPath queries.
		 */
		$queries = (array) apply_filters( 'accessible_to_agents_markdown_remove_queries', $queries );

		foreach ( $queries as $query ) {
			$nodes = $xpath->query( $query );
			if ( ! $nodes ) {
				continue;
			}
			// Copy to an array first: removing while iterating a live list skips nodes.
			foreach ( iterator_to_array( $nodes ) as $node ) {
				if ( $node->parentNode ) {
					$node->parentNode->removeChild( $node );
				}
			}
		}
	}

	/** Remove JSON-LD scripts (structured data, not page content). */
	private function remove_json_ld( DOMXPath $xpath ): void {
		foreach ( iterator_to_array( $xpath->query( '//script' ) ) as $script ) {
			Dom::remove( $script );
		}
	}

	/**
	 * Remove hidden and decorative elements, but keep collapsed tab and accordion
	 * panels: they are only hidden until clicked and hold real content (FAQs etc.).
	 * A panel is recognised the accessible way: role="tabpanel"/"region", or another
	 * element (its tab or accordion header) points at it with aria-controls.
	 */
	private function remove_hidden( DOMXPath $xpath ): void {
		$controlled_ids = array();
		foreach ( $xpath->query( '//@aria-controls' ) as $attribute ) {
			foreach ( preg_split( '/\s+/', trim( $attribute->value ) ) as $id ) {
				$controlled_ids[ $id ] = true;
			}
		}

		$hidden = $xpath->query( '//*[@hidden] | //*[@aria-hidden="true"] | //*[contains(translate(@style, " ", ""), "display:none")]' );
		foreach ( iterator_to_array( $hidden ) as $element ) {
			/** @var DOMElement $element */
			$is_panel = in_array( $element->getAttribute( 'role' ), array( 'tabpanel', 'region' ), true )
				|| isset( $controlled_ids[ $element->getAttribute( 'id' ) ] );
			if ( ! $is_panel && $element->parentNode ) {
				$element->parentNode->removeChild( $element );
			}
		}
	}

	/**
	 * Buttons and same-page links (href="#…" or "javascript:") only do something on
	 * the page itself: open a form, play a video, scroll. A call-to-action that stands
	 * alone ("Help me choose") is dropped; one inside a sentence keeps its text.
	 */
	private function remove_controls( DOMXPath $xpath ): void {
		$is_control = 'self::button or self::a[starts-with(@href, "#") or starts-with(@href, "javascript:")]';

		foreach ( iterator_to_array( $xpath->query( '//*[' . $is_control . ']' ) ) as $control ) {
			$parent = $control->parentNode;
			if ( ! $parent ) {
				continue;
			}

			// Find the block it sits in, and check for any text there that isn't a control.
			$block = $parent;
			while ( $block instanceof DOMElement && $this->is_inline( $block ) ) {
				$block = $block->parentNode;
			}
			$other_text = $xpath->query( './/text()[normalize-space()][not(ancestor::*[' . $is_control . '])]', $block )->length;

			if ( 0 === $other_text ) {
				$parent->removeChild( $control );
				continue;
			}
			while ( $control->firstChild ) {
				$parent->insertBefore( $control->firstChild, $control );
			}
			$parent->removeChild( $control );
		}
	}

	/** Lazy-load plugins put the real image in data-src. Use it. */
	private function fix_lazy_images( DOMXPath $xpath ): void {
		foreach ( $xpath->query( '//img' ) as $img ) {
			/** @var DOMElement $img */
			$src = $img->getAttribute( 'src' );
			foreach ( array( 'data-src', 'data-lazy-src', 'data-original' ) as $attribute ) {
				$lazy = $img->getAttribute( $attribute );
				if ( $lazy && ( '' === $src || str_starts_with( $src, 'data:' ) ) ) {
					$img->setAttribute( 'src', $lazy );
					break;
				}
			}
		}
	}

	/**
	 * Elementor's video widget builds its player with JavaScript, so the page only
	 * has the video URL in data-settings. Add a link to it.
	 */
	private function fix_elementor_videos( DOMDocument $dom, DOMXPath $xpath ): void {
		foreach ( $xpath->query( '//*[@data-widget_type="video.default"]' ) as $widget ) {
			/** @var DOMElement $widget */
			$settings = json_decode( $widget->getAttribute( 'data-settings' ), true );
			$url      = '';
			foreach ( array( 'youtube_url', 'vimeo_url', 'dailymotion_url', 'videopress_url' ) as $key ) {
				if ( ! empty( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
					$url = $settings[ $key ];
					break;
				}
			}
			if ( '' === $url && ! empty( $settings['hosted_url']['url'] ) ) {
				$url = (string) $settings['hosted_url']['url'];
			}
			if ( '' === $url || $xpath->query( './/iframe | .//video', $widget )->length > 0 ) {
				continue;
			}
			$link = $dom->createElement( 'a' );
			$link->setAttribute( 'href', $url );
			$link->appendChild( $dom->createTextNode( __( 'Embedded media', 'dtd-accessible-to-agents' ) ) );
			$paragraph = $dom->createElement( 'p' );
			$paragraph->appendChild( $link );
			$widget->appendChild( $paragraph );
		}
	}

	/**
	 * Icon fonts (Divi, Font Awesome...) put icons in the text as Unicode "private use"
	 * characters. Without the font they are meaningless, so remove them.
	 */
	private function remove_icon_glyphs( DOMXPath $xpath ): void {
		foreach ( iterator_to_array( $xpath->query( '//body//text()' ) ) as $text ) {
			$value = preg_replace( '/[\x{E000}-\x{F8FF}]/u', '', $text->nodeValue );
			if ( null !== $value && $value !== $text->nodeValue ) {
				$text->nodeValue = $value;
			}
		}
	}

	/** Turn iframes / video / audio into plain links, which agents can follow. */
	private function replace_embeds_with_links( DOMDocument $dom, DOMXPath $xpath ): void {
		foreach ( iterator_to_array( $xpath->query( '//iframe | //video | //audio' ) ) as $embed ) {
			/** @var DOMElement $embed */
			$src = $embed->getAttribute( 'src' );
			if ( '' === $src ) {
				$source = $xpath->query( './/source', $embed )->item( 0 );
				$src    = $source instanceof DOMElement ? $source->getAttribute( 'src' ) : '';
			}
			if ( '' === $src || ! $embed->parentNode ) {
				if ( $embed->parentNode ) {
					$embed->parentNode->removeChild( $embed );
				}
				continue;
			}
			$title = $embed->getAttribute( 'title' );
			$link  = $dom->createElement( 'a' );
			$link->setAttribute( 'href', $src );
			$link->appendChild( $dom->createTextNode( $title ? $title : __( 'Embedded media', 'dtd-accessible-to-agents' ) ) );
			$paragraph = $dom->createElement( 'p' );
			$paragraph->appendChild( $link );
			$embed->parentNode->replaceChild( $paragraph, $embed );
		}
	}

	/**
	 * Remove elements with no text and no meaningful children (images, tables...).
	 * Repeats until nothing changes, because removing one empty <div> can make its parent empty.
	 */
	private function remove_empty_wrappers( DOMXPath $xpath ): void {
		$keep = implode( ' or ', array_map( static fn( $tag ) => 'self::' . $tag, self::KEEP_WHEN_EMPTY ) );
		$keep_inside = implode( ' | ', array_map( static fn( $tag ) => './/' . $tag, self::KEEP_WHEN_EMPTY ) );

		do {
			$removed = 0;
			foreach ( iterator_to_array( $xpath->query( '//body//*[not(' . $keep . ')]' ) ) as $element ) {
				if ( ! $element->parentNode ) {
					continue;
				}
				$has_text    = '' !== trim( str_replace( "\xC2\xA0", ' ', $element->textContent ) );
				$has_content = $xpath->query( $keep_inside, $element )->length > 0;
				if ( ! $has_text && ! $has_content ) {
					$element->parentNode->removeChild( $element );
					++$removed;
				}
			}
		} while ( $removed > 0 );
	}

	/**
	 * Some builders (GenerateBlocks, for one) output an image and a button link
	 * as bare siblings in a layout container, with no paragraph around them:
	 *
	 *   <div><h2>Title</h2><img src="photo.jpg"><a href="/contact/">Get a quote</a></div>
	 *
	 * Markdown would join them on one line. Put each one in its own paragraph,
	 * but only when nothing else in the container is running text, so links
	 * inside a sentence ("<div>Call <a>us</a> today</div>") are left alone.
	 *
	 * @param DOMDocument $dom   Document.
	 * @param DOMXPath    $xpath XPath.
	 */
	private function separate_standalone_media_and_links( DOMDocument $dom, DOMXPath $xpath ): void {
		$containers = '//body | //div | //section | //article | //main | //aside | //header | //footer';
		foreach ( iterator_to_array( $xpath->query( $containers ) ) as $container ) {
			$children = iterator_to_array( $container->childNodes );
			$targets  = array();

			foreach ( $children as $child ) {
				if ( $this->is_blank_text( $child ) || XML_COMMENT_NODE === $child->nodeType ) {
					continue;
				}
				if ( ! $child instanceof DOMElement ) {
					continue 2; // Running text: this container is a sentence, leave it.
				}
				$tag = strtolower( $child->tagName );
				if ( 'img' === $tag || 'a' === $tag ) {
					$targets[] = $child;
				} elseif ( $this->is_inline( $child ) ) {
					continue 2; // Other inline elements (<strong>, <span>...): also running text.
				}
			}

			// An image or link that is the container's only element already gets its own line.
			if ( ! $targets || $xpath->query( './*', $container )->length < 2 ) {
				continue;
			}
			foreach ( $targets as $target ) {
				$paragraph = $dom->createElement( 'p' );
				$container->replaceChild( $paragraph, $target );
				$paragraph->appendChild( $target );
			}
		}
	}

	/**
	 * Builders indent their markup heavily. Trim whitespace at the edges of block
	 * elements, so it doesn't turn into stray spaces in the Markdown, or worse, an
	 * accidental code block (4+ leading spaces). Whitespace between inline elements
	 * ("<b>a</b> <i>b</i>") is kept.
	 */
	private function trim_block_whitespace( DOMXPath $xpath ): void {
		foreach ( iterator_to_array( $xpath->query( '//body//text()[not(ancestor::pre or ancestor::code)]' ) ) as $text ) {
			// Includes non-breaking spaces, which builders use for spacing.
			$value = $text->nodeValue;
			if ( $this->starts_block( $text ) ) {
				$value = preg_replace( '/^[\s\x{00A0}]+/u', '', $value );
			}
			if ( $this->ends_block( $text ) ) {
				$value = preg_replace( '/[\s\x{00A0}]+$/u', '', $value );
			}
			if ( '' === $value ) {
				$text->parentNode->removeChild( $text );
			} else {
				$text->nodeValue = $value;
			}
		}
	}

	/** Is nothing visible between this node and the start of its block (or a block before it)? */
	private function starts_block( DOMNode $node ): bool {
		$previous = $node->previousSibling;
		while ( $previous && $this->is_blank_text( $previous ) ) {
			$previous = $previous->previousSibling;
		}
		if ( $previous ) {
			return $previous instanceof DOMElement && ! $this->is_inline( $previous );
		}
		$parent = $node->parentNode;
		return ! ( $parent instanceof DOMElement && $this->is_inline( $parent ) ) || $this->starts_block( $parent );
	}

	/** Is nothing visible between this node and the end of its block (or a block after it)? */
	private function ends_block( DOMNode $node ): bool {
		$next = $node->nextSibling;
		while ( $next && $this->is_blank_text( $next ) ) {
			$next = $next->nextSibling;
		}
		if ( $next ) {
			return $next instanceof DOMElement && ! $this->is_inline( $next );
		}
		$parent = $node->parentNode;
		return ! ( $parent instanceof DOMElement && $this->is_inline( $parent ) ) || $this->ends_block( $parent );
	}

	private function is_blank_text( DOMNode $node ): bool {
		return XML_TEXT_NODE === $node->nodeType && '' === trim( $node->nodeValue, " \t\n\r" );
	}

	private function is_inline( DOMElement $element ): bool {
		if ( 'br' === strtolower( $element->tagName ) ) {
			return false; // Starts a new line, so whitespace next to it is never visible.
		}
		return in_array( strtolower( $element->tagName ), self::INLINE_TAGS, true );
	}
}
