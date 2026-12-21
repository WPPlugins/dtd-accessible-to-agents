<?php
/**
 * Layer 2: schema.org Question microdata in the markup:
 *
 *   <div itemscope itemtype="https://schema.org/Question">
 *     <h3 itemprop="name">Question?</h3>
 *     <div itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
 *       <div itemprop="text">Answer</div>
 *     </div>
 *   </div>
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown\Faq;

use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class MicrodataDetector extends Detector {

	public const SOURCE     = 'microdata';
	public const CONFIDENCE = 0.95;

	public function detect( DOMXPath $xpath ): array {
		$items = array();
		foreach ( $xpath->query( '//*[@itemscope][contains(@itemtype, "schema.org/Question")]' ) as $scope ) {
			$question = $xpath->query( './/*[@itemprop="name"]', $scope )->item( 0 );
			$answer   = $xpath->query( './/*[@itemprop="acceptedAnswer"]//*[@itemprop="text"]', $scope )->item( 0 )
				?? $xpath->query( './/*[@itemprop="acceptedAnswer"]', $scope )->item( 0 );

			if ( $question instanceof DOMElement && $answer instanceof DOMElement ) {
				$item = $this->item( $question, $answer, self::SOURCE, self::CONFIDENCE );
				if ( $item ) {
					$items[] = $item;
				}
			}
		}
		return $items;
	}
}
