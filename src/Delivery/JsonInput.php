<?php
/**
 * Decodes JSON sent in a request and sanitizes every value in it straight away.
 *
 * Used for every JSON body or field the plugin reads (MCP, A2A, WebMCP, the
 * QUERY search), so nothing from a request is used before it is sanitized.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Delivery;

defined( 'ABSPATH' ) || exit;

final class JsonInput {

	/** Deepest nesting read; requests to this plugin are shallow. */
	private const MAX_DEPTH = 32;

	/**
	 * Decode a JSON string and sanitize everything in it.
	 *
	 * @param string $json JSON as sent.
	 * @return mixed The sanitized value; null when the JSON is not valid.
	 */
	public static function decode( string $json ) {
		$value = json_decode( $json, true, self::MAX_DEPTH );
		return null === $value ? null : self::sanitize( $value );
	}

	/**
	 * Sanitize a decoded JSON value.
	 *
	 * - Text: sanitize_textarea_field() (tags and invalid UTF-8 removed, line
	 *   breaks kept for multi-line answers such as a form's message).
	 * - Web addresses and paths ("https://…", "/about/"): esc_url_raw(), which
	 *   keeps percent-encoded characters that sanitize_textarea_field() would
	 *   remove (e.g. "/caf%C3%A9/").
	 * - Keys: sanitize_text_field(). Numbers, true/false and null are kept as they are.
	 *
	 * @param mixed $value Decoded value.
	 * @return mixed
	 */
	public static function sanitize( $value ) {
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$key           = is_string( $key ) ? sanitize_text_field( $key ) : $key;
				$clean[ $key ] = self::sanitize( $item );
			}
			return $clean;
		}
		if ( is_string( $value ) ) {
			return self::is_address( $value ) ? esc_url_raw( $value ) : sanitize_textarea_field( $value );
		}
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return $value;
		}
		return null;
	}

	/**
	 * Whether a string is a web address or a path: "http(s)://…" or "/…", with no spaces.
	 *
	 * @param string $value Text.
	 */
	private static function is_address( string $value ): bool {
		return (bool) preg_match( '#^(https?://|/)\S*$#i', $value );
	}
}
