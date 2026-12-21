<?php
/**
 * Writes AI crawler allow / block rules into the virtual robots.txt.
 *
 * Only works when WordPress generates robots.txt (no physical robots.txt file
 * and the web server passes /robots.txt to WordPress). Site Health checks this.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class CrawlerManager {

	/** Marker comment, also used by Site Health to confirm our rules are live. */
	public const MARKER = '# Accessible to Agents: AI crawler rules';

	public function register(): void {
		// Late priority so our block comes after rules added by SEO plugins.
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 100, 2 );
	}

	/**
	 * Append our rules to robots.txt.
	 *
	 * @param string $output Current robots.txt.
	 * @param bool   $public Whether the site is visible to search engines.
	 */
	public function filter_robots_txt( $output, $public ): string {
		$output = (string) $output;

		// "Discourage search engines" is on: WordPress already blocks everything.
		if ( ! $public ) {
			return $output;
		}

		$output = $this->add_content_signal( $output );

		if ( Settings::enabled( 'crawler_manager' ) ) {
			$output = rtrim( $output ) . "\n\n" . self::rules_block( Settings::all() );
		}

		return $output;
	}

	/**
	 * The robots.txt block for the given settings.
	 * Bots in $skip_tokens are left out entirely.
	 *
	 * @param array    $settings    Plugin settings.
	 * @param string[] $skip_tokens User-agent tokens to leave out.
	 */
	public static function rules_block( array $settings, array $skip_tokens = array() ): string {
		$skip    = array_map( 'strtolower', $skip_tokens );
		$blocked = array();
		$allowed = array();
		foreach ( Bots::all() as $bot_id => $bot ) {
			if ( in_array( strtolower( $bot['token'] ), $skip, true ) ) {
				continue; // A robots.txt file already has its own rules for this bot (see RobotsFile).
			}
			if ( 'block' === Bots::rule( $bot_id, $settings ) ) {
				$blocked[ $bot['category'] ][] = $bot['token'];
			} else {
				$allowed[] = $bot['token'];
			}
		}

		$out = self::MARKER . "\n";

		// Allowed bots get NO group of their own. A bot only reads the most specific
		// group that names it, so "User-agent: X / Allow: /" would drop the site's
		// normal "User-agent: *" rules (e.g. Disallow: /wp-admin/) for that bot.
		if ( $allowed ) {
			$out .= '# ' . __( 'Allowed (follow the rules for all user agents):', 'dtd-accessible-to-agents' ) . ' ' . implode( ', ', $allowed ) . "\n";
		}

		foreach ( Bots::categories() as $category => $label ) {
			if ( empty( $blocked[ $category ] ) ) {
				continue;
			}
			/* translators: %s: crawler category, e.g. "Training" */
			$out .= "\n# " . sprintf( __( 'Blocked: %s', 'dtd-accessible-to-agents' ), $label ) . "\n";
			foreach ( $blocked[ $category ] as $token ) {
				$out .= 'User-agent: ' . $token . "\n";
			}
			$out .= "Disallow: /\n";
		}

		return $out;
	}

	/**
	 * Add "Content-Signal: ..." to the "User-agent: *" group, as described at
	 * https://contentsignals.org/. Adds a group if there isn't one.
	 *
	 * @param string $output robots.txt.
	 */
	private function add_content_signal( string $output ): string {
		$signal = ContentSignal::header_value();
		if ( ! $signal ) {
			return $output;
		}
		$line = 'Content-Signal: ' . $signal;

		if ( preg_match( '/^User-agent:[ \t]*\*[ \t]*$/mi', $output ) ) {
			return preg_replace( '/^(User-agent:[ \t]*\*[ \t]*)$/mi', "$1\n" . $line, $output, 1 );
		}
		return "User-agent: *\n" . $line . "\n\n" . $output;
	}
}
