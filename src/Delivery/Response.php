<?php
/**
 * Sends Markdown and text responses, then stops WordPress.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Delivery;

use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Policy\ContentSignal;
use AccessibleToAgents\Policy\License;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Response {

	/**
	 * Send a Markdown document.
	 *
	 * @param string       $markdown  Markdown body.
	 * @param string       $canonical URL of the HTML version.
	 * @param WP_Post|null $post      Post it was made from, if any.
	 */
	public static function markdown( string $markdown, string $canonical = '', ?WP_Post $post = null ): void {
		$headers = array(
			'Content-Type'      => 'text/markdown; charset=utf-8',
			'X-Markdown-Tokens' => (string) Renderer::estimate_tokens( $markdown ),
		);
		if ( $post ) {
			$headers['Last-Modified'] = gmdate( 'D, d M Y H:i:s', (int) get_post_modified_time( 'U', true, $post ) ) . ' GMT';
		}

		self::send( $markdown, $headers, 'md', $canonical );
	}

	/**
	 * Send a plain text file such as llms.txt.
	 *
	 * @param string $text Body.
	 */
	public static function text( string $text ): void {
		self::send( $text, array( 'Content-Type' => 'text/plain; charset=utf-8' ), 'txt' );
	}

	/**
	 * Send another text document, e.g. the RSL licence.
	 *
	 * @param string $body         Body.
	 * @param string $content_type Media type, without charset.
	 */
	public static function document( string $body, string $content_type ): void {
		self::send( $body, array( 'Content-Type' => $content_type . '; charset=utf-8' ), 'txt' );
	}

	/**
	 * Send a linkset (RFC 9264), e.g. the API catalog (RFC 9727).
	 *
	 * @param array  $linkset Data to encode as JSON.
	 * @param string $self    URL of this document, advertised with rel="api-catalog".
	 */
	public static function linkset( array $linkset, string $self ): void {
		self::json( $linkset, 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"', 200, array( 'Link' => '<' . esc_url_raw( $self ) . '>; rel="api-catalog"' ) );
	}

	/**
	 * Send JSON.
	 *
	 * @param array  $data         Data to encode.
	 * @param string $content_type Content-Type header.
	 * @param int    $status       HTTP status.
	 * @param array  $headers      Extra headers.
	 */
	public static function json( array $data, string $content_type = 'application/json', int $status = 200, array $headers = array() ): void {
		$headers['Content-Type'] = $content_type . ( str_contains( $content_type, 'charset' ) ? '' : '; charset=utf-8' );
		self::send( (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $headers, 'txt', '', $status );
	}

	/** Send a short plain-text 404 (agents don't need the theme's 404 page). */
	public static function not_found(): void {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Accessible-To-Agents: 404' );
		echo esc_html__( 'Not found', 'dtd-accessible-to-agents' ) . "\n";
		exit;
	}

	/**
	 * Common sending logic.
	 *
	 * @param string $body      Body.
	 * @param array  $headers   Extra headers.
	 * @param string $format    "md" or "txt", passed to analytics.
	 * @param string $canonical Canonical HTML URL.
	 * @param int    $status    HTTP status.
	 */
	private static function send( string $body, array $headers, string $format, string $canonical = '', int $status = 200 ): void {
		status_header( $status );

		// Vary: Accept tells caches that the same URL can return HTML or Markdown.
		$headers['Vary']           = 'Accept';
		$headers['X-Accessible-To-Agents'] = $format; // Lets Site Health spot who produced the response.

		$signal = ContentSignal::header_value();
		if ( $signal ) {
			$headers['Content-Signal'] = $signal;
		}

		/**
		 * Filter headers sent with Markdown / text responses.
		 *
		 * @param array  $headers Header name => value.
		 * @param string $format  "md" or "txt".
		 */
		$headers = (array) apply_filters( 'accessible_to_agents_response_headers', $headers, $format );

		foreach ( $headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( $canonical ) {
			header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"', false );
		}
		License::send_link_header();

		/**
		 * Fires when a Markdown or text file is served (used by Insights).
		 *
		 * @param string $format "md" or "txt".
		 */
		do_action( 'accessible_to_agents_served', $format );

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		if ( 'head' !== $method ) {
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown / plain text, not HTML.
		}
		exit;
	}
}
