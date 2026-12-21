<?php
/**
 * "Full page" mode: build the Markdown from the whole page as visitors see
 * it, not just the_content(). For themes whose templates add content of their
 * own, such as a "Resource hub" template that lists posts in PHP.
 *
 * How: fetch the page from our own site (a "loopback" request) and keep
 * everything inside <body> except:
 *   - <header> and <footer> elements
 *   - anything marked data-agents-skip (see Cleaner, which applies it in every mode)
 *   - the comments area (user-generated; "Exclude comments" decides about comments)
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use AccessibleToAgents\Settings\Settings;
use DOMDocument;
use DOMXPath;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class FullPage {

	/** Request header marking our own loopback request (it is not counted in Insights). */
	public const REQUEST_HEADER = 'X-Accessible-To-Agents-Render';

	/** Request header marking the plugin's Site Health checks. */
	public const CHECK_HEADER = 'X-Accessible-To-Agents-Check';

	/** Is full-page mode on? */
	public static function enabled(): bool {
		return Settings::enabled( 'full_page_content' );
	}

	/**
	 * Is the current request one the plugin made to its own site (a full-page
	 * fetch or a Site Health check)? Such requests must not start another
	 * request to the site: on hosts with only a couple of PHP workers the chain
	 * would wait for a worker that never frees up. They aren't counted in Insights.
	 */
	public static function is_internal_request(): bool {
		return isset( $_SERVER['HTTP_X_ACCESSIBLE_TO_AGENTS_RENDER'] ) || isset( $_SERVER['HTTP_X_ACCESSIBLE_TO_AGENTS_CHECK'] );
	}

	/**
	 * The page's body HTML as the theme renders it, or null if the page
	 * couldn't be fetched (the caller then falls back to the_content()).
	 *
	 * @param WP_Post $post Post.
	 */
	public static function fetch( WP_Post $post ): ?string {
		$response = wp_remote_get(
			get_permalink( $post ),
			array(
				'timeout'     => 15,
				'redirection' => 2,
				'user-agent'  => 'Accessible to Agents (page render)',
				'headers'     => array(
					'Accept'             => 'text/html',
					self::REQUEST_HEADER => '1',
				),
				// Same setting WordPress uses for its own loopback requests.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		return self::body_content( (string) wp_remote_retrieve_body( $response ), get_the_title( $post ) );
	}

	/**
	 * Everything inside <body>, minus headers, footers and comments.
	 * Null when nothing is left.
	 *
	 * @param string $html  Full page HTML.
	 * @param string $title Page title: a matching <h1> is removed, the Markdown adds its own.
	 */
	public static function body_content( string $html, string $title = '' ): ?string {
		if ( '' === trim( $html ) ) {
			return null;
		}
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		// The XML encoding hint makes libxml read the page as UTF-8.
		$loaded = $dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$body = $loaded ? $dom->getElementsByTagName( 'body' )->item( 0 ) : null;
		if ( ! $body ) {
			return null;
		}
		$xpath = new DOMXPath( $dom );

		$queries = array(
			'.//header | .//footer',
			'.//*[@id="comments" or @id="respond" or ' . Dom::has_class( 'comments-area' ) . ']',
		);

		/**
		 * Filter the XPath queries for parts of the page left out in full-page mode.
		 * Queries are relative to <body>, so start them with ".//".
		 *
		 * @param string[] $queries XPath queries.
		 */
		$queries = (array) apply_filters( 'accessible_to_agents_full_page_remove_queries', $queries );

		foreach ( $queries as $query ) {
			$nodes = $xpath->query( $query, $body );
			foreach ( $nodes ? iterator_to_array( $nodes ) : array() as $node ) {
				Dom::remove( $node );
			}
		}

		// The Markdown starts with "# Title", so drop the theme's copy of it.
		$title = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) ) );
		foreach ( iterator_to_array( $xpath->query( './/h1', $body ) ) as $h1 ) {
			if ( '' !== $title && 0 === strcasecmp( Dom::text( $h1 ), $title ) ) {
				Dom::remove( $h1 );
				break;
			}
		}

		$content = Dom::inner_html( $body );
		return '' !== trim( wp_strip_all_tags( $content ) ) ? $content : null;
	}
}
