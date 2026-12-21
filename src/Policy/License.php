<?php
/**
 * A machine-readable licence for the site's content, in the RSL 1.0 format
 * (Really Simple Licensing, https://rslstandard.org/rsl).
 *
 * The terms come from the "Allowed uses" setting (the same one behind the
 * Content-Signal header), so the two never disagree:
 *
 *   search   → search
 *   ai_input → ai-input and ai-index (answering questions, AI search indexes)
 *   ai_train → ai-train
 *
 * Uses that aren't allowed are listed as prohibited. The licence is served
 * at /license.xml and announced the ways RSL describes:
 *
 *   robots.txt      License: https://example.com/license.xml
 *   HTTP header     Link: <https://example.com/license.xml>; rel="license"; type="application/rsl+xml"
 *   HTML <head>     <link rel="license" type="application/rsl+xml" href="...">
 *
 * plus a "license" line in each Markdown file's front matter and a link in llms.txt.
 *
 * Add-ons can add more specific licences (e.g. per category) with the
 * accessible_to_agents_rsl_content filter.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class License {

	public const MEDIA_TYPE = 'application/rsl+xml';

	public const NAMESPACE_URI = 'https://rslstandard.org/rsl';

	/** RSL usage terms, from widest to narrowest. */
	public const USAGES = array( 'search', 'ai-index', 'ai-input', 'ai-train' );

	/** RSL payment types. */
	public const PAYMENT_TYPES = array( 'free', 'attribution', 'purchase', 'subscription', 'training', 'crawl', 'use', 'contribution' );

	/** The Link header is sent once per response, whichever code path gets there first. */
	private static bool $link_sent = false;

	public function register(): void {
		add_action( 'send_headers', array( self::class, 'send_link_header' ) );
		add_action( 'wp_head', array( $this, 'head_link' ) );
		add_filter( 'robots_txt', array( $this, 'add_to_robots_txt' ), 101, 2 ); // After the crawler rules.
		add_filter( 'accessible_to_agents_markdown_front_matter', array( $this, 'add_to_front_matter' ) );
	}

	/** Is the licence published? (Not while the site asks search engines to stay away.) */
	public static function enabled(): bool {
		return Settings::enabled( 'rsl_license' ) && (bool) get_option( 'blog_public' );
	}

	public static function url(): string {
		return home_url( '/license.xml' );
	}

	// ------------------------------------------------------------------
	// The licence itself.
	// ------------------------------------------------------------------

	/**
	 * Usage terms for the whole site, from the "Allowed uses" setting.
	 *
	 * @return array{permits:string[], prohibits:string[]}
	 */
	public static function site_usage(): array {
		$signals = (array) Settings::get( 'content_signals' );
		$allowed = array(
			'search'   => ! empty( $signals['search'] ),
			'ai-index' => ! empty( $signals['ai_input'] ),
			'ai-input' => ! empty( $signals['ai_input'] ),
			'ai-train' => ! empty( $signals['ai_train'] ),
		);
		return array(
			'permits'   => array_keys( array_filter( $allowed ) ),
			'prohibits' => array_keys( array_diff_key( $allowed, array_filter( $allowed ) ) ),
		);
	}

	/**
	 * Every licence in the document. The first covers the whole site; add-ons
	 * add more specific ones after it.
	 *
	 * @return array List of licences, see the filter below.
	 */
	public static function contents(): array {
		$usage    = self::site_usage();
		$contents = array(
			array(
				'url'       => '/',
				'permits'   => $usage['permits'],
				'prohibits' => $usage['prohibits'],
				'payment'   => Settings::enabled( 'rsl_attribution' ) ? 'attribution' : 'free',
			),
		);

		/**
		 * Filter the licences in /license.xml. Each is one RSL <content> element:
		 *
		 *     array(
		 *         'url'       => '/category/news/*',       // Path (RFC 9309 wildcards * and $) or full URL.
		 *         'permits'   => array( 'search' ),        // Usage terms: search, ai-index, ai-input, ai-train, ai-all, all.
		 *         'prohibits' => array( 'ai-train' ),
		 *         'payment'   => 'crawl',                  // free, attribution, purchase, subscription, training, crawl, use, contribution.
		 *         'amount'    => '0.01',                   // Optional, with 'currency' => 'USD'.
		 *         'standard'  => 'https://...',            // Optional: a standard licence's URL.
		 *         'custom'    => 'https://...',            // Optional: where to get a licence.
		 *         'server'    => 'https://...',            // Optional: an RSL licence server.
		 *     )
		 *
		 * RSL applies the most specific licence that matches a URL.
		 *
		 * @param array $contents Licences. The first covers the whole site.
		 */
		return (array) apply_filters( 'accessible_to_agents_rsl_content', $contents );
	}

	/** The RSL document. */
	public static function xml(): string {
		$contact = self::contact();
		$owner   = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );

		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rsl xmlns="' . self::NAMESPACE_URI . '">' . "\n";
		foreach ( self::contents() as $content ) {
			$out .= self::content_xml( (array) $content, $contact, $owner );
		}
		return $out . "</rsl>\n";
	}

	/**
	 * One <content> element.
	 *
	 * @param array  $content Licence, see contents().
	 * @param string $contact Licensing contact (email or URL), or "".
	 * @param string $owner   Rights holder.
	 */
	private static function content_xml( array $content, string $contact, string $owner ): string {
		$attributes = ' url="' . self::esc( (string) ( $content['url'] ?? '/' ) ) . '"';
		if ( ! empty( $content['server'] ) ) {
			$attributes .= ' server="' . self::esc( (string) $content['server'] ) . '"';
		}

		$out  = "\t<content" . $attributes . ">\n\t\t<license>\n";
		$out .= self::terms_xml( 'permits', (array) ( $content['permits'] ?? array() ) );
		$out .= self::terms_xml( 'prohibits', (array) ( $content['prohibits'] ?? array() ) );
		$out .= self::payment_xml( $content );
		if ( '' !== $contact ) {
			$out .= "\t\t\t<legal type=\"contact\">" . self::esc( $contact ) . "</legal>\n";
		}
		$out .= "\t\t</license>\n";
		if ( '' !== $owner ) {
			$out .= "\t\t<copyright>" . self::esc( $owner ) . "</copyright>\n";
		}
		return $out . "\t</content>\n";
	}

	/**
	 * <permits type="usage">search ai-input</permits>, or nothing for no terms.
	 *
	 * @param string   $element "permits" or "prohibits".
	 * @param string[] $terms   Usage terms.
	 */
	private static function terms_xml( string $element, array $terms ): string {
		$terms = array_filter( array_map( 'sanitize_key', $terms ) );
		return $terms ? "\t\t\t<" . $element . ' type="usage">' . implode( ' ', $terms ) . '</' . $element . ">\n" : '';
	}

	/**
	 * <payment>. Left out for a free licence (RSL's default).
	 *
	 * @param array $content Licence.
	 */
	private static function payment_xml( array $content ): string {
		$type = (string) ( $content['payment'] ?? 'free' );
		if ( 'free' === $type || ! in_array( $type, self::PAYMENT_TYPES, true ) ) {
			return '';
		}
		$children = '';
		foreach ( array( 'standard', 'custom' ) as $child ) {
			if ( ! empty( $content[ $child ] ) ) {
				$children .= "\t\t\t\t<" . $child . '>' . self::esc( (string) $content[ $child ] ) . '</' . $child . ">\n";
			}
		}
		if ( isset( $content['amount'] ) && '' !== (string) $content['amount'] ) {
			$currency  = strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', (string) ( $content['currency'] ?? 'USD' ) ) );
			$children .= "\t\t\t\t<amount currency=\"" . self::esc( $currency ) . '">' . self::esc( (string) $content['amount'] ) . "</amount>\n";
		}
		if ( '' === $children ) {
			return "\t\t\t<payment type=\"" . $type . "\"/>\n";
		}
		return "\t\t\t<payment type=\"" . $type . "\">\n" . $children . "\t\t\t</payment>\n";
	}

	/** The licensing contact: a valid email address or web address, else "". */
	public static function contact(): string {
		$contact = trim( (string) Settings::get( 'rsl_contact' ) );
		if ( is_email( $contact ) ) {
			return $contact;
		}
		return wp_http_validate_url( $contact ) ? $contact : '';
	}

	/** Escape text for XML. */
	private static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	// ------------------------------------------------------------------
	// Announcing it.
	// ------------------------------------------------------------------

	/** Link: <…/license.xml>; rel="license"; type="application/rsl+xml" on front-end responses. */
	public static function send_link_header(): void {
		if ( self::$link_sent || is_admin() || headers_sent() || ! self::enabled() ) {
			return;
		}
		self::$link_sent = true;
		header( 'Link: <' . esc_url_raw( self::url() ) . '>; rel="license"; type="' . self::MEDIA_TYPE . '"', false );
	}

	public function head_link(): void {
		if ( self::enabled() ) {
			printf( '<link rel="license" type="%s" href="%s">' . "\n", esc_attr( self::MEDIA_TYPE ), esc_url( self::url() ) );
		}
	}

	/**
	 * "License: …" as the first line of robots.txt, outside any User-agent
	 * group, so it applies to every crawler.
	 *
	 * @param string $output robots.txt.
	 * @param bool   $public Whether the site is visible to search engines.
	 */
	public function add_to_robots_txt( $output, $public ): string {
		if ( ! $public || ! self::enabled() ) {
			return (string) $output;
		}
		return 'License: ' . self::url() . "\n\n" . ltrim( (string) $output );
	}

	/**
	 * A "license" line in each Markdown file's front matter.
	 *
	 * @param array $front_matter Fields.
	 */
	public function add_to_front_matter( $front_matter ): array {
		$front_matter = (array) $front_matter;
		if ( self::enabled() ) {
			$front_matter['license'] = self::url();
		}
		return $front_matter;
	}
}
