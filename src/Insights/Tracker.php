<?php
/**
 * Counts visits from AI agents and visitors referred by AI assistants.
 *
 * Stored per day as aggregated counts. Nothing personal is kept: no IP
 * addresses, no full user agents, no cookies.
 *
 * Note: visits answered by a page cache never reach WordPress and can't be
 * counted. Markdown, llms.txt and robots.txt requests usually aren't cached.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

use AccessibleToAgents\Markdown\FullPage;
use AccessibleToAgents\Policy\Bots;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Tracker {

	public function register(): void {
		add_action( 'accessible_to_agents_served', array( $this, 'on_served' ) );
		add_action( 'template_redirect', array( $this, 'on_html_view' ), 100 );
		add_action( 'do_robotstxt', array( $this, 'on_robots_txt' ) );
	}

	/**
	 * Markdown or a text file (llms.txt...) was served.
	 *
	 * @param string $format "md" or "txt".
	 */
	public function on_served( string $format ): void {
		if ( ! Settings::enabled( 'analytics' ) || is_user_logged_in() || FullPage::is_internal_request() ) {
			return;
		}
		$bot = Bots::detect( self::user_agent() );
		Stats::record(
			$bot ? $bot['name'] : self::unknown_agent_name(),
			$bot ? $bot['category'] : 'agent',
			self::path(),
			$format
		);
	}

	/** A normal HTML page view: count known bots, and humans arriving from AI assistants. */
	public function on_html_view(): void {
		if ( is_404() || is_feed() || is_robots() || is_user_logged_in() || FullPage::is_internal_request() ) {
			return;
		}

		$bot = Bots::detect( self::user_agent() );
		if ( $bot ) {
			if ( Settings::enabled( 'analytics' ) ) {
				Stats::record( $bot['name'], $bot['category'], self::path(), 'html' );
			}
			return;
		}

		if ( Settings::enabled( 'referral_tracking' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only.
			$utm    = isset( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : '';
			$source = Referrers::detect( wp_get_raw_referer() ? wp_get_raw_referer() : '', $utm );
			if ( $source ) {
				Stats::record( $source, 'referral', self::path(), 'html' );
			}
		}
	}

	public function on_robots_txt(): void {
		if ( ! Settings::enabled( 'analytics' ) ) {
			return;
		}
		$bot = Bots::detect( self::user_agent() );
		if ( $bot ) {
			Stats::record( $bot['name'], $bot['category'], '/robots.txt', 'txt' );
		}
	}

	/**
	 * Name for a client that isn't a known AI bot: the first word of its user
	 * agent ("curl/8.5.0" → "curl", "python-requests/2.31" → "python-requests"),
	 * so scripts and tools are told apart. Never the full user agent. Browser-style
	 * user agents ("Mozilla/5.0 ...") say nothing useful, so they are "Other agent".
	 */
	private static function unknown_agent_name(): string {
		if ( preg_match( '/^([A-Za-z][A-Za-z0-9._-]{1,30})\//', self::user_agent(), $match ) && 'Mozilla' !== $match[1] ) {
			return $match[1];
		}
		return __( 'Other agent', 'dtd-accessible-to-agents' );
	}

	private static function user_agent(): string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/** Request path without the query string. */
	private static function path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		return '' !== $path ? $path : '/';
	}
}
