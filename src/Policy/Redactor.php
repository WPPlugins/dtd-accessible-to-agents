<?php
/**
 * Redaction rules applied to all Markdown sent to agents.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Redactor {

	/**
	 * Apply the redaction settings to a piece of Markdown.
	 *
	 * @param string $markdown Markdown.
	 */
	public static function apply( string $markdown ): string {
		if ( Settings::enabled( 'redact_emails' ) ) {
			$markdown = preg_replace(
				'/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
				'[' . __( 'email redacted', 'dtd-accessible-to-agents' ) . ']',
				$markdown
			);
		}

		// Plain words / phrases, one per line, matched case-insensitively.
		$phrases = array_filter( array_map( 'trim', preg_split( '/\R/', (string) Settings::get( 'redact_phrases' ) ) ) );
		foreach ( $phrases as $phrase ) {
			$markdown = str_ireplace( $phrase, '[' . __( 'redacted', 'dtd-accessible-to-agents' ) . ']', $markdown );
		}

		/**
		 * Filter Markdown after redaction, to add your own rules.
		 *
		 * @param string $markdown Markdown.
		 */
		return (string) apply_filters( 'accessible_to_agents_redact', $markdown );
	}
}
