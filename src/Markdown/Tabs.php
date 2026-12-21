<?php
/**
 * Tabs are not FAQs: each tab title becomes an "### Title" heading at the top
 * of its own panel, and the row of tab buttons goes.
 *
 * 1. Accessible tabs: role="tab" with aria-controls pointing at its panel.
 *    Works for any builder that follows the ARIA tabs pattern (Elementor,
 *    SiteOrigin...). Some builders print each title twice (desktop + mobile);
 *    the first one is used.
 * 2. Builders that don't link titles to panels: titles and panels are paired
 *    by position (TITLE_LISTS).
 * 3. Builders that already print a title inside each panel: it becomes the
 *    heading and the separate title list is removed (IN_PANEL_TITLES).
 *
 * Runs after FAQ detection, which never treats role="tab" as a question.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use DOMDocument;
use DOMElement;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

final class Tabs {

	/**
	 * Tabs that print all titles in one list, away from their content:
	 * [ tabs widget class, title XPath (inside the widget), panel class ].
	 */
	private const TITLE_LISTS = array(
		array( 'wp-block-kadence-tabs', './/*[contains(concat(" ", normalize-space(@class), " "), " kt-tab-title ")]', 'kt-tab-inner-content' ),
		array( 'wp-block-uagb-tabs', './/*[@role="tab"]', 'uagb-tabs__body-container' ),
		array( 'sow-tabs', './/*[@role="tab"]', 'sow-tabs-panel-content' ),
		array( 'et_pb_tabs', './/*[contains(concat(" ", normalize-space(@class), " "), " et_pb_tabs_controls ")]/li', 'et_pb_tab' ),
	);

	/**
	 * Tabs that print a (mobile) title inside each panel:
	 * [ tabs widget class, title list class to remove, in-panel title class ].
	 */
	private const IN_PANEL_TITLES = array(
		array( 'vc_tta-tabs', 'vc_tta-tabs-list', 'vc_tta-panel-title' ),
	);

	private DOMDocument $dom;
	private DOMXPath $xpath;

	public function __construct( DOMDocument $dom, DOMXPath $xpath ) {
		$this->dom   = $dom;
		$this->xpath = $xpath;
	}

	public function titles_into_panels(): void {
		$this->accessible_tabs();
		$this->title_lists();
		$this->in_panel_titles();
	}

	/** role="tab" + aria-controls="panel-id". */
	private function accessible_tabs(): void {
		$done_panels = array();
		foreach ( iterator_to_array( $this->xpath->query( '//*[@role="tab"][@aria-controls]' ) ) as $tab ) {
			/** @var DOMElement $tab */
			$id    = strtok( trim( $tab->getAttribute( 'aria-controls' ) ), " \t\n" );
			$panel = ( false !== $id && ! str_contains( $id, '"' ) ) ? $this->xpath->query( '//*[@id="' . $id . '"]' )->item( 0 ) : null;
			if ( ! $panel instanceof DOMElement || Faq\Detector::contains( $tab, $panel ) ) {
				continue; // Not a tab we can pair: leave it alone.
			}

			if ( ! isset( $done_panels[ $id ] ) && '' !== Dom::text( $tab ) ) {
				$panel->insertBefore( Dom::heading( $this->dom, Dom::text( $tab ) ), $panel->firstChild );
				$done_panels[ $id ] = true;
			}
			Dom::remove( $tab );
		}
	}

	/** Builders listed in TITLE_LISTS: pair titles and panels by position. */
	private function title_lists(): void {
		foreach ( self::TITLE_LISTS as list( $widget_class, $title_query, $panel_class ) ) {
			foreach ( iterator_to_array( $this->xpath->query( '//*[' . Dom::has_class( $widget_class ) . ']' ) ) as $widget ) {
				$titles = iterator_to_array( $this->xpath->query( $title_query, $widget ) );
				$panels = iterator_to_array( $this->xpath->query( './/*[' . Dom::has_class( $panel_class ) . ']', $widget ) );

				// Different counts means markup we don't know: leave it.
				if ( ! $titles || count( $titles ) !== count( $panels ) ) {
					continue;
				}
				foreach ( $titles as $i => $title ) {
					$panels[ $i ]->insertBefore( Dom::heading( $this->dom, Dom::text( $title ) ), $panels[ $i ]->firstChild );
					Dom::remove( $title );
				}
			}
		}
	}

	/** Builders listed in IN_PANEL_TITLES. */
	private function in_panel_titles(): void {
		foreach ( self::IN_PANEL_TITLES as list( $widget_class, $list_class, $title_class ) ) {
			foreach ( iterator_to_array( $this->xpath->query( '//*[' . Dom::has_class( $widget_class ) . ']' ) ) as $widget ) {
				foreach ( iterator_to_array( $this->xpath->query( './/*[' . Dom::has_class( $list_class ) . ']', $widget ) ) as $list ) {
					Dom::remove( $list );
				}
				foreach ( iterator_to_array( $this->xpath->query( './/*[' . Dom::has_class( $title_class ) . ']', $widget ) ) as $title ) {
					if ( $title->parentNode ) {
						$title->parentNode->replaceChild( Dom::heading( $this->dom, Dom::text( $title ) ), $title );
					}
				}
			}
		}
	}
}
