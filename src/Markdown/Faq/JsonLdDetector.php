<?php
/**
 * Layer 1: FAQPage structured data in a <script type="application/ld+json">.
 *
 * The site owner has explicitly said "these are my FAQs", so this is the most
 * trusted layer. There is no visible element to restructure: if the same
 * question is also found in the page markup by a later layer, the two are merged.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class JsonLdDetector extends Detector {

	public const SOURCE     = 'json-ld';
	public const CONFIDENCE = 1.0;

	public function detect( DOMXPath $xpath ): array {
		$items = array();
		foreach ( $xpath->query( '//script[@type="application/ld+json"]' ) as $script ) {
			$data = json_decode( (string) $script->textContent, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			foreach ( self::faq_pages( $data ) as $page ) {
				foreach ( self::as_list( $page['mainEntity'] ?? array() ) as $question ) {
					$item = $this->question_to_item( $question );
					if ( $item ) {
						$items[] = $item;
					}
				}
			}
		}
		return $items;
	}

	/**
	 * Every FAQPage object anywhere in the data (top level, in @graph, in a list...).
	 *
	 * @param array $data Decoded JSON-LD.
	 * @return array[]
	 */
	private static function faq_pages( array $data ): array {
		$pages = array();
		if ( in_array( 'FAQPage', self::as_list( $data['@type'] ?? '' ), true ) ) {
			$pages[] = $data;
		}
		foreach ( $data as $value ) {
			if ( is_array( $value ) ) {
				$pages = array_merge( $pages, self::faq_pages( $value ) );
			}
		}
		return $pages;
	}

	/**
	 * One schema.org Question → item.
	 *
	 * @param mixed $question Decoded Question object.
	 */
	private function question_to_item( $question ): ?FaqItem {
		if ( ! is_array( $question ) || ! in_array( 'Question', self::as_list( $question['@type'] ?? '' ), true ) ) {
			return null;
		}
		$answer = self::as_list( $question['acceptedAnswer'] ?? array() )[0] ?? array();

		$text        = trim( html_entity_decode( wp_strip_all_tags( (string) ( $question['name'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) );
		// Balance tags: libxml drops a raw "</b>" inside <script> (WordPress escapes it as "<\/b>", others may not).
		$answer_html = trim( force_balance_tags( wp_kses_post( (string) ( is_array( $answer ) ? ( $answer['text'] ?? '' ) : '' ) ) ) );
		if ( '' === $text || '' === $answer_html || mb_strlen( $text ) > self::MAX_QUESTION_LENGTH ) {
			return null;
		}
		return new FaqItem( $text, $answer_html, self::SOURCE, self::CONFIDENCE );
	}

	/**
	 * JSON-LD allows one value or a list of them. Always give a list.
	 *
	 * @param mixed $value Value.
	 */
	private static function as_list( $value ): array {
		if ( is_array( $value ) && array_is_list( $value ) ) {
			return $value;
		}
		return array( $value );
	}
}
