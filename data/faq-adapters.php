<?php
/**
 * Page-builder FAQ / accordion markup that the generic layers (JSON-LD,
 * microdata, <details>, aria-controls) can't recognise on their own.
 *
 * This is the ONE place to update when a builder changes its markup or a new
 * one needs support. Each entry, keyed by builder name:
 *  - item:     CSS selector for the element wrapping one question + its answer.
 *  - question: CSS selector for the question, inside the item.
 *  - answer:   CSS selector for the answer, inside the item.
 *
 * Selectors support tag, .class, #id, [attr], [attr="value"], [attr*="value"],
 * descendant ("a b") and child ("a > b"). See Markdown\Faq\Selector.
 *
 * Builders whose accordions use aria-controls (Elementor, SiteOrigin) are
 * found by the ARIA layer first; their entries here are a fallback for
 * older versions that left the attribute out.
 *
 * Filter the list with accessible_to_agents_faq_adapters.
 *
 * @package AccessibleToAgents
 */

defined( 'ABSPATH' ) || exit;

return array(
	'kadence'            => array( 'item' => '.kt-accordion-pane', 'question' => '.kt-blocks-accordion-title', 'answer' => '.kt-accordion-panel' ),
	'spectra'            => array( 'item' => '.uagb-faq-item', 'question' => '.uagb-question', 'answer' => '.uagb-faq-content' ),
	'elementor'          => array( 'item' => '.elementor-accordion-item, .elementor-toggle-item', 'question' => '.elementor-tab-title', 'answer' => '.elementor-tab-content' ),
	'siteorigin'         => array( 'item' => '.sow-accordion-panel', 'question' => '.sow-accordion-title', 'answer' => '.sow-accordion-panel-content' ),
	'beaver-builder'     => array( 'item' => '.fl-accordion-item', 'question' => '.fl-accordion-button-label', 'answer' => '.fl-accordion-content' ),
	'divi'               => array( 'item' => '.et_pb_toggle', 'question' => '.et_pb_toggle_title', 'answer' => '.et_pb_toggle_content' ),
	'wpbakery-toggle'    => array( 'item' => '.vc_toggle', 'question' => '.vc_toggle_title', 'answer' => '.vc_toggle_content' ),
	'wpbakery-accordion' => array( 'item' => '.vc_tta-accordion .vc_tta-panel', 'question' => '.vc_tta-panel-title', 'answer' => '.vc_tta-panel-body' ),
	'yoast'              => array( 'item' => '.schema-faq-section', 'question' => '.schema-faq-question', 'answer' => '.schema-faq-answer' ),
	'rank-math'          => array( 'item' => '.rank-math-list-item', 'question' => '.rank-math-question', 'answer' => '.rank-math-answer' ),
);
