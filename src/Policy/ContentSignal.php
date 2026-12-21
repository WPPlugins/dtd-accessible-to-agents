<?php
/**
 * Content-Signal: tells crawlers how content may be used
 * (search / ai-input / ai-train). See https://contentsignals.org/
 *
 * Sent as an HTTP header on front-end responses and as a robots.txt line.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class ContentSignal {

	public function register(): void {
		add_action( 'send_headers', array( $this, 'send_header' ) );
	}

	/** Add the header to normal front-end (HTML) responses. */
	public function send_header(): void {
		$value = self::header_value();
		if ( $value && ! is_admin() ) {
			header( 'Content-Signal: ' . $value );
		}
	}

	/**
	 * The header value, e.g. "search=yes, ai-input=yes, ai-train=no",
	 * or an empty string when the feature is off.
	 */
	public static function header_value(): string {
		if ( ! Settings::enabled( 'content_signal' ) ) {
			return '';
		}
		$signals = (array) Settings::get( 'content_signals' );
		$parts   = array(
			'search'   => ! empty( $signals['search'] ),
			'ai-input' => ! empty( $signals['ai_input'] ),
			'ai-train' => ! empty( $signals['ai_train'] ),
		);
		$out = array();
		foreach ( $parts as $name => $allowed ) {
			$out[] = $name . '=' . ( $allowed ? 'yes' : 'no' );
		}
		return implode( ', ', $out );
	}
}
