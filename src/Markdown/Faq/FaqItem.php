<?php
/**
 * One question and its answer, however it was found.
 *
 * Every detector returns these, so the rest of the plugin (Markdown output,
 * front matter, editor preview, CLI) never needs to know where a FAQ came from.
 *
 * Public shape (see to_array()):
 *   question     Plain-text question.
 *   answer_html  The answer as (cleaned) HTML.
 *   source       Which detector found it, e.g. "json-ld", "details", "builder:kadence", "manual".
 *   confidence   0–1: how sure we are this really is a FAQ.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use DOMElement;

defined( 'ABSPATH' ) || exit;

final class FaqItem {

	public string $question;
	public string $answer_html;
	public string $source;
	public float $confidence;

	/**
	 * The element holding the question on the page, if there is one (JSON-LD and
	 * manual FAQs have none). It is replaced with an <h3> during cleanup.
	 */
	public ?DOMElement $question_element = null;

	/** The element holding the answer, used to read the final, cleaned answer HTML. */
	public ?DOMElement $answer_element = null;

	/**
	 * Replace the question element with an <h3>? False when the question is
	 * already a heading (the "?" heading heuristic).
	 */
	public bool $make_heading = true;

	public function __construct( string $question, string $answer_html, string $source, float $confidence ) {
		$this->question    = $question;
		$this->answer_html = $answer_html;
		$this->source      = $source;
		$this->confidence  = $confidence;
	}

	/** The shared shape, for REST, CLI and filters. */
	public function to_array(): array {
		return array(
			'question'    => $this->question,
			'answer_html' => $this->answer_html,
			'source'      => $this->source,
			'confidence'  => round( $this->confidence, 2 ),
		);
	}

	/**
	 * Key for spotting the same question found twice: lower case, spaces
	 * collapsed, punctuation at the end ignored.
	 */
	public function key(): string {
		$key = mb_strtolower( (string) preg_replace( '/\s+/u', ' ', trim( $this->question ) ) );
		return rtrim( $key, " ?？!.:" );
	}
}
