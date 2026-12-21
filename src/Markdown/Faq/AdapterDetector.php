<?php
/**
 * Layers 5 and 6: FAQs found with CSS selectors.
 *
 *  - Builder adapters: the list in data/faq-adapters.php (filterable with
 *    accessible_to_agents_faq_adapters), source "builder:<name>".
 *  - Custom selectors from the settings page, source "custom".
 *
 * Both use the same shape: an item selector, and question + answer selectors
 * inside each item.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class AdapterDetector extends Detector {

	public const CONFIDENCE_BUILDER = 0.85;
	public const CONFIDENCE_CUSTOM  = 0.9;

	/** @var array<string,array{item:string,question:string,answer:string}> */
	private array $adapters;

	private string $source_prefix;
	private float $confidence;

	/**
	 * @param array  $adapters      Name => [ item, question, answer ] selectors.
	 * @param string $source_prefix "builder:" for builder adapters, "" for custom selectors.
	 * @param float  $confidence    Confidence for everything this detector finds.
	 */
	public function __construct( array $adapters, string $source_prefix, float $confidence ) {
		$this->adapters      = $adapters;
		$this->source_prefix = $source_prefix;
		$this->confidence    = $confidence;
	}

	/** The built-in builder adapters, after the accessible_to_agents_faq_adapters filter. */
	public static function builders(): self {
		$adapters = require ACCESSIBLE_TO_AGENTS_DIR . 'data/faq-adapters.php';

		/**
		 * Filter the page-builder FAQ adapters.
		 *
		 * @param array $adapters Name => [ 'item' => css, 'question' => css, 'answer' => css ].
		 */
		$adapters = (array) apply_filters( 'accessible_to_agents_faq_adapters', $adapters );

		return new self( $adapters, 'builder:', self::CONFIDENCE_BUILDER );
	}

	/**
	 * The custom selectors from the settings page.
	 *
	 * @param string $item     Item selector.
	 * @param string $question Question selector.
	 * @param string $answer   Answer selector.
	 */
	public static function custom( string $item, string $question, string $answer ): self {
		$adapters = array(
			'custom' => array(
				'item'     => $item,
				'question' => $question,
				'answer'   => $answer,
			),
		);
		return new self( $adapters, '', self::CONFIDENCE_CUSTOM );
	}

	public function detect( DOMXPath $xpath ): array {
		$items = array();
		$root  = $xpath->document->documentElement;

		foreach ( $this->adapters as $name => $selectors ) {
			$item_query     = Selector::to_xpath( (string) ( $selectors['item'] ?? '' ) );
			$question_query = Selector::to_xpath( (string) ( $selectors['question'] ?? '' ) );
			$answer_query   = Selector::to_xpath( (string) ( $selectors['answer'] ?? '' ) );
			if ( null === $item_query || null === $question_query || null === $answer_query ) {
				continue; // Unsupported selector: skip this adapter rather than guess.
			}

			foreach ( $xpath->query( $item_query, $root ) as $wrapper ) {
				$question = $xpath->query( $question_query, $wrapper )->item( 0 );
				$answer   = $xpath->query( $answer_query, $wrapper )->item( 0 );
				if ( ! $question instanceof DOMElement || ! $answer instanceof DOMElement ) {
					continue;
				}
				$item = $this->item( $question, $answer, $this->source_prefix . $name, $this->confidence );
				if ( $item ) {
					$items[] = $item;
				}
			}
		}
		return $items;
	}
}
