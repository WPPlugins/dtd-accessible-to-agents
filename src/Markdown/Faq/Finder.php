<?php
/**
 * Finds the FAQs on a page by running the detector layers in order of trust:
 *
 *   1. FAQPage JSON-LD           (JsonLdDetector)
 *   2. schema.org microdata      (MicrodataDetector)
 *   3. <details><summary>        (DetailsDetector)
 *   4. ARIA accordions           (AriaDetector)
 *   5. Page-builder adapters     (AdapterDetector::builders(), data/faq-adapters.php)
 *   6. Custom selectors          (setting, off by default)
 *   7. "?" headings              (setting, off by default)
 *
 * The same question found by several layers is kept once: the first (most
 * trusted) layer names the source, the highest confidence wins, and the page
 * element comes from whichever layer found one.
 *
 * Used by Cleaner in three steps:
 *   find()          Detect. Doesn't change the page.
 *   make_headings() Replace each question (and its accordion button) with an <h3>.
 *   finalise()      After the rest of the cleanup: read the cleaned answer HTML.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use AccessibleToAgents\Markdown\Dom;
use AccessibleToAgents\Settings\Settings;
use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class Finder {

	private DOMXPath $xpath;

	/** @var array{heading_heuristic:bool,custom_selectors:?array} */
	private array $options;

	/**
	 * @param DOMXPath   $xpath   XPath for the page being cleaned.
	 * @param array|null $options Detection options. Null reads them from the settings.
	 */
	public function __construct( DOMXPath $xpath, ?array $options = null ) {
		$this->xpath   = $xpath;
		$this->options = $options ?? self::options_from_settings();
	}

	/** Detection options from the plugin settings. */
	public static function options_from_settings(): array {
		$custom = null;
		if ( Settings::enabled( 'faq_custom_selectors' ) ) {
			$custom = array(
				'item'     => (string) Settings::get( 'faq_selector_item' ),
				'question' => (string) Settings::get( 'faq_selector_question' ),
				'answer'   => (string) Settings::get( 'faq_selector_answer' ),
			);
		}
		return array(
			'heading_heuristic' => Settings::enabled( 'faq_heading_heuristic' ),
			'custom_selectors'  => $custom,
		);
	}

	/**
	 * The detector layers, most trusted first.
	 *
	 * @return Detector[]
	 */
	public function detectors(): array {
		$detectors = array(
			new JsonLdDetector(),
			new MicrodataDetector(),
			new DetailsDetector(),
			new AriaDetector(),
			AdapterDetector::builders(),
		);

		$custom = $this->options['custom_selectors'] ?? null;
		if ( is_array( $custom ) ) {
			$detectors[] = AdapterDetector::custom( $custom['item'] ?? '', $custom['question'] ?? '', $custom['answer'] ?? '' );
		}
		if ( ! empty( $this->options['heading_heuristic'] ) ) {
			$detectors[] = new HeadingDetector();
		}

		/**
		 * Filter the FAQ detector layers. Earlier layers win when two find the same question.
		 *
		 * @param Detector[] $detectors Detectors, most trusted first.
		 */
		return array_filter(
			(array) apply_filters( 'accessible_to_agents_faq_detectors', $detectors ),
			static fn( $detector ) => $detector instanceof Detector
		);
	}

	/**
	 * Run every layer and merge the results.
	 *
	 * @return FaqItem[]
	 */
	public function find(): array {
		$found = array();
		foreach ( $this->detectors() as $detector ) {
			foreach ( $detector->detect( $this->xpath ) as $item ) {
				$key = $item->key();
				if ( '' === $key ) {
					continue;
				}
				if ( ! isset( $found[ $key ] ) ) {
					$found[ $key ] = $item;
				} else {
					self::merge( $found[ $key ], $item );
				}
			}
		}
		return $this->in_page_order( array_values( $found ) );
	}

	/**
	 * Sort items the way they appear on the page. Items with no element on the
	 * page (JSON-LD only) go last, in the order they were found.
	 *
	 * @param FaqItem[] $items Items.
	 * @return FaqItem[]
	 */
	private function in_page_order( array $items ): array {
		$positions = array();
		foreach ( $items as $i => $item ) {
			$positions[ $i ] = $item->question_element
				? (int) $this->xpath->evaluate( 'count(preceding::*) + count(ancestor::*)', $item->question_element )
				: PHP_INT_MAX;
		}
		asort( $positions ); // Stable since PHP 8.0, so ties keep their order.
		return array_map( static fn( $i ) => $items[ $i ], array_keys( $positions ) );
	}

	/**
	 * The same question, found again by a less trusted layer.
	 *
	 * @param FaqItem $kept  Item found first.
	 * @param FaqItem $again Same question from a later layer.
	 */
	private static function merge( FaqItem $kept, FaqItem $again ): void {
		$kept->confidence = max( $kept->confidence, $again->confidence );

		// JSON-LD has no element on the page. Take the visible one, so it still gets a heading.
		if ( ! $kept->question_element && $again->question_element ) {
			$kept->question_element = $again->question_element;
			$kept->answer_element   = $again->answer_element;
			$kept->make_heading     = $again->make_heading;
		}
	}

	/**
	 * Replace each question with an <h3>, so agents see "### Question" above the
	 * answer. When the question sits in an accordion button, the whole button
	 * goes (it also holds the open/close icon).
	 *
	 * @param FaqItem[] $items Items from find().
	 */
	public function make_headings( array $items ): void {
		foreach ( $items as $item ) {
			$question = $item->question_element;
			if ( ! $item->make_heading || ! $question || ! $question->parentNode ) {
				continue;
			}

			$target  = $question;
			$buttons = $this->xpath->query( 'ancestor-or-self::*[self::button or @role="button" or @role="tab"]', $question );
			$button  = $buttons->item( $buttons->length - 1 ); // Nearest one.
			if ( $button instanceof DOMElement && ! ( $item->answer_element && Detector::contains( $button, $item->answer_element ) ) ) {
				$target = $button;
			}
			if ( ! $target->parentNode ) {
				continue;
			}

			$heading = Dom::heading( $question->ownerDocument, $item->question );
			$target->parentNode->replaceChild( $heading, $target );
			$item->question_element = $heading;
		}
	}

	/**
	 * Content tags an answer can keep, with only the attributes that carry
	 * meaning. Builder wrappers (<div class="elementor-…" data-…>) are unwrapped.
	 */
	private const ANSWER_TAGS = array(
		'p'          => array(),
		'br'         => array(),
		'strong'     => array(),
		'b'          => array(),
		'em'         => array(),
		'i'          => array(),
		'code'       => array(),
		'pre'        => array(),
		'blockquote' => array(),
		'ul'         => array(),
		'ol'         => array(),
		'li'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'h5'         => array(),
		'h6'         => array(),
		'table'      => array(),
		'thead'      => array(),
		'tbody'      => array(),
		'tr'         => array(),
		'th'         => array(),
		'td'         => array(),
		'a'          => array( 'href' => true ),
		'img'        => array(
			'src' => true,
			'alt' => true,
		),
	);

	/**
	 * Answer HTML for the FAQ list: content tags only, no builder wrappers,
	 * no indentation between tags.
	 *
	 * @param string $html Answer HTML.
	 */
	private static function tidy_answer_html( string $html ): string {
		$html = wp_kses( $html, self::ANSWER_TAGS );
		return trim( (string) preg_replace( '/>\s+</', '><', $html ) );
	}

	/**
	 * After cleanup: read each answer's cleaned HTML, and drop items whose
	 * question was removed by the cleanup (e.g. it was hidden).
	 *
	 * @param FaqItem[] $items Items.
	 * @return FaqItem[]
	 */
	public function finalise( array $items ): array {
		$kept = array();
		foreach ( $items as $item ) {
			if ( $item->question_element && ! Dom::is_attached( $item->question_element ) ) {
				continue;
			}
			if ( $item->answer_element && Dom::is_attached( $item->answer_element ) ) {
				$item->answer_html = Detector::answer_html( $item );
			}
			$item->answer_html = self::tidy_answer_html( $item->answer_html );
			$kept[]            = $item;
		}
		return $kept;
	}
}
