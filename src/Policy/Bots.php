<?php
/**
 * Access to the AI bot list in data/ai-bots.php.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

defined( 'ABSPATH' ) || exit;

final class Bots {

	/** Cached copy of the data file. */
	private static ?array $bots = null;

	/**
	 * All known bots, keyed by id. Filterable so sites can add their own.
	 */
	public static function all(): array {
		if ( null === self::$bots ) {
			$bots       = require ACCESSIBLE_TO_AGENTS_DIR . 'data/ai-bots.php';
			self::$bots = (array) apply_filters( 'accessible_to_agents_bots', $bots );
		}
		return self::$bots;
	}

	/** Category labels in display order. */
	public static function categories(): array {
		return array(
			'training' => __( 'Training', 'dtd-accessible-to-agents' ),
			'search'   => __( 'Search indexing', 'dtd-accessible-to-agents' ),
			'user'     => __( 'User-triggered fetch', 'dtd-accessible-to-agents' ),
		);
	}

	/**
	 * Is a bot allowed or blocked under the given settings?
	 *
	 * @param string $bot_id   Bot id.
	 * @param array  $settings Plugin settings.
	 * @return string "allow" or "block".
	 */
	public static function rule( string $bot_id, array $settings ): string {
		$bot      = self::all()[ $bot_id ] ?? null;
		$category = $bot['category'] ?? 'training';

		switch ( $settings['crawler_preset'] ?? 'search_no_training' ) {
			case 'allow_all':
				return 'allow';
			case 'block_all':
				return 'block';
			case 'custom':
				return $settings['crawler_rules'][ $bot_id ] ?? 'allow';
			default: // search_no_training.
				return 'training' === $category ? 'block' : 'allow';
		}
	}

	/**
	 * Find the bot behind a User-Agent string.
	 *
	 * @param string $user_agent Raw User-Agent header.
	 * @return array|null Bot entry plus its "id", or null when not a known bot.
	 */
	public static function detect( string $user_agent ): ?array {
		if ( '' === $user_agent ) {
			return null;
		}
		foreach ( self::all() as $id => $bot ) {
			if ( ! empty( $bot['ua'] ) && false !== stripos( $user_agent, $bot['ua'] ) ) {
				return $bot + array( 'id' => $id );
			}
		}
		return null;
	}
}
