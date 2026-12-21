<?php
/**
 * Recognises visitors arriving from AI assistants (data/ai-referrers.php).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

defined( 'ABSPATH' ) || exit;

final class Referrers {

	private static ?array $sources = null;

	public static function all(): array {
		if ( null === self::$sources ) {
			$sources       = require ACCESSIBLE_TO_AGENTS_DIR . 'data/ai-referrers.php';
			self::$sources = (array) apply_filters( 'accessible_to_agents_ai_referrers', $sources );
		}
		return self::$sources;
	}

	/**
	 * Which AI assistant sent this visitor, if any.
	 *
	 * @param string $referer    Referer URL.
	 * @param string $utm_source utm_source query value.
	 * @return string|null Assistant name.
	 */
	public static function detect( string $referer, string $utm_source = '' ): ?string {
		$host = strtolower( (string) wp_parse_url( $referer, PHP_URL_HOST ) );
		$utm  = strtolower( $utm_source );

		foreach ( self::all() as $name => $source ) {
			foreach ( $source['hosts'] as $known ) {
				if ( '' !== $host && ( $host === $known || str_ends_with( $host, '.' . $known ) ) ) {
					return $name;
				}
			}
			if ( '' !== $utm && in_array( $utm, $source['utm'], true ) ) {
				return $name;
			}
		}
		return null;
	}
}
