<?php
/**
 * Treats HTML5 block elements (figure, section, details...) as blocks.
 *
 * The Markdown converter only knows div, p, headings and lists as blocks, so
 * without this two figures in a row (an image and a button) end up on one line.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\ElementInterface;

defined( 'ABSPATH' ) || exit;

final class BlockConverter implements ConverterInterface {

	public function convert( ElementInterface $element ): string {
		$value = trim( $element->getValue() );
		return '' === $value ? '' : "\n\n" . $value . "\n\n";
	}

	/** @return string[] */
	public function getSupportedTags(): array {
		return array( 'address', 'article', 'aside', 'details', 'dd', 'dl', 'dt', 'figcaption', 'figure', 'footer', 'header', 'main', 'section', 'summary' );
	}
}
