<?php
/**
 * WP-CLI commands: wp accessible-to-agents <command>
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Cli;

use AccessibleToAgents\Markdown\Cache;
use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Settings\Presets;
use AccessibleToAgents\Settings\Settings;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Accessible to Agents.
 */
final class Commands {

	/**
	 * Show the Markdown agents get for a post.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Post ID.
	 *
	 * [--fresh]
	 * : Render fresh instead of using the cache.
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents preview 2
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function preview( array $args, array $assoc_args ): void {
		$post = get_post( (int) $args[0] );
		if ( ! $post ) {
			WP_CLI::error( 'Post not found.' );
		}

		$reason = Exclusions::reason( $post );
		if ( $reason ) {
			WP_CLI::warning( 'This post is hidden from agents: ' . Exclusions::label( $reason ) );
		}

		$use_cache = ! WP_CLI\Utils\get_flag_value( $assoc_args, 'fresh', false );
		$markdown  = ( new Renderer() )->render( $post, $use_cache );

		WP_CLI::line( $markdown );
		WP_CLI::log( sprintf( '~%d tokens', Renderer::estimate_tokens( $markdown ) ) );
	}

	/**
	 * Check a page for agent accessibility problems: missing alt text, skipped
	 * headings, vague links, unlabelled buttons and fields, hover-only menus.
	 *
	 * ## OPTIONS
	 *
	 * <page>
	 * : Post ID or URL.
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents accessibility 42
	 *     wp accessible-to-agents accessibility https://example.com/
	 *
	 * @param array $args Positional args.
	 */
	public function accessibility( array $args ): void {
		$url = is_numeric( $args[0] ) ? get_permalink( (int) $args[0] ) : $args[0];
		if ( ! $url ) {
			WP_CLI::error( 'Post not found.' );
		}
		$findings = \AccessibleToAgents\Health\AccessibilityAudit::audit_url( (string) $url );
		if ( is_wp_error( $findings ) ) {
			WP_CLI::error( $findings->get_error_message() );
		}
		if ( ! $findings ) {
			WP_CLI::success( 'No agent accessibility problems found on ' . $url );
			return;
		}
		$rows = array_map(
			static fn( $f ) => array(
				'check'    => $f['check'],
				'count'    => $f['count'],
				'problem'  => $f['label'],
				'examples' => implode( ' · ', $f['examples'] ),
			),
			$findings
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'check', 'count', 'problem', 'examples' ) );
	}

	/**
	 * Save an embedding provider's API key, encrypted. Reads the key from
	 * standard input, so it doesn't end up in your shell history.
	 *
	 * ## OPTIONS
	 *
	 * <provider>
	 * : openai, gemini, cloudflare, mistral, voyage, jina or custom.
	 *
	 * [--remove]
	 * : Delete the saved key instead.
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents set-api-key openai < key.txt
	 *     wp accessible-to-agents set-api-key openai --remove
	 *
	 * @subcommand set-api-key
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function set_api_key( array $args, array $assoc_args ): void {
		$provider = $args[0];
		if ( ! isset( \AccessibleToAgents\Search\Embeddings::providers()[ $provider ] ) ) {
			WP_CLI::error( 'Unknown provider: ' . $provider );
		}
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'remove', false ) ) {
			\AccessibleToAgents\Search\Credentials::delete( $provider );
			WP_CLI::success( 'Saved key removed.' );
			return;
		}
		$key = trim( (string) stream_get_contents( STDIN ) );
		if ( '' === $key ) {
			WP_CLI::error( 'No key given. Pipe it in: wp accessible-to-agents set-api-key ' . $provider . ' < key.txt' );
		}
		\AccessibleToAgents\Search\Credentials::save( $provider, $key );
		if ( ! \AccessibleToAgents\Search\Credentials::can_protect() ) {
			WP_CLI::warning( 'wp-config.php has no security keys, so the stored key is not protected from database leaks.' );
		}
		$status = \AccessibleToAgents\Search\Credentials::status( $provider );
		WP_CLI::success( sprintf( 'Key saved encrypted. In use: %s (from %s).', $status['masked'], $status['source'] ) );
	}

	/**
	 * Build the agent search index now, instead of waiting for the background rebuild.
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents search-index
	 *
	 * @subcommand search-index
	 */
	public function search_index(): void {
		\AccessibleToAgents\Search\Index::start_rebuild();
		// Guard against looping forever: stop if the rebuild makes no progress for a minute.
		$last_cursor   = null;
		$last_progress = time();
		while ( \AccessibleToAgents\Search\Index::index_next_batch() ) {
			$cursor = \AccessibleToAgents\Search\Index::read_cursor();
			if ( $cursor !== $last_cursor ) {
				$last_cursor   = $cursor;
				$last_progress = time();
				WP_CLI::log( sprintf( 'Indexed up to post %d…', (int) $cursor ) );
			} elseif ( time() - $last_progress > MINUTE_IN_SECONDS ) {
				WP_CLI::error( 'The index rebuild has made no progress for a minute. Check the embedding provider, or whether another process keeps restarting the rebuild.' );
			}
			usleep( 200000 ); // When a background batch holds the lock, wait for it rather than spin.
		}
		$status = \AccessibleToAgents\Search\Index::status();
		if ( '' !== $status['error'] ) {
			WP_CLI::warning( 'Embedding provider: ' . $status['error'] );
		}
		WP_CLI::success( sprintf( '%d pages indexed, %d with embeddings.', $status['indexed'], $status['vectors'] ) );
	}

	/**
	 * Search the site the way agents do.
	 *
	 * ## OPTIONS
	 *
	 * <query>
	 * : Question or keywords.
	 *
	 * [--limit=<limit>]
	 * : Number of results.
	 * ---
	 * default: 5
	 * ---
	 *
	 * [--engine=<engine>]
	 * : Try another engine without changing the setting: wordpress, fulltext or semantic.
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents search "is there a contract"
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function search( array $args, array $assoc_args ): void {
		$engine = WP_CLI\Utils\get_flag_value( $assoc_args, 'engine', '' );
		if ( $engine ) {
			add_filter( 'option_' . Settings::OPTION, static fn( $settings ) => array_merge( (array) $settings, array( 'search_engine' => $engine ) ) );
		}
		$found = \AccessibleToAgents\Search\Search::run( $args[0], (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'limit', 5 ) );
		WP_CLI::log( 'Engine: ' . $found['engine'] . ( $found['notice'] ? ' (' . $found['notice'] . ')' : '' ) );
		$rows = array_map(
			static fn( $result ) => array(
				'score'   => $result['score'],
				'name'    => $result['name'],
				'url'     => $result['url'],
				'snippet' => mb_strimwidth( (string) preg_replace( '/\s+/', ' ', $result['snippet'] ?: $result['description'] ), 0, 70, '…' ),
			),
			$found['results']
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'score', 'name', 'url', 'snippet' ) );
	}

	/**
	 * List the FAQs found on a post, and how each was found.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Post ID.
	 *
	 * [--format=<format>]
	 * : table, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents faqs 736
	 *     wp accessible-to-agents faqs 736 --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function faqs( array $args, array $assoc_args ): void {
		$post = get_post( (int) $args[0] );
		if ( ! $post ) {
			WP_CLI::error( 'Post not found.' );
		}

		$renderer = new Renderer();
		$renderer->render( $post, false ); // FAQs are only collected by a fresh render.

		$rows   = array_map( static fn( $item ) => $item->to_array(), $renderer->faqs() );
		$format = WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		if ( 'table' === $format ) {
			// Plain-text answers keep the table readable.
			foreach ( $rows as &$row ) {
				$row['answer_html'] = mb_strimwidth( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $row['answer_html'] ) ) ), 0, 60, '…' );
			}
			unset( $row );
		}
		WP_CLI\Utils\format_items( $format, $rows, array( 'question', 'answer_html', 'source', 'confidence' ) );
	}

	/**
	 * Clear all cached Markdown and generated files, then re-render every included post.
	 *
	 * ## EXAMPLES
	 *
	 *     wp accessible-to-agents regenerate
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function regenerate( array $args, array $assoc_args ): void {
		Cache::flush_all();

		$ids = get_posts(
			array(
				'post_type'      => (array) Settings::get( 'post_types' ),
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$renderer = new Renderer();
		$count    = 0;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && ! Exclusions::reason( $post ) ) {
				$renderer->render( $post, false );
				++$count;
			}
		}

		WP_CLI::success( sprintf( 'Cache cleared and %d posts rendered.', $count ) );
	}

	/**
	 * Apply a settings preset.
	 *
	 * ## OPTIONS
	 *
	 * <preset>
	 * : Preset name.
	 * ---
	 * options:
	 *   - minimal
	 *   - recommended
	 *   - full
	 * ---
	 *
	 * @param array $args Positional args.
	 */
	public function preset( array $args ): void {
		Settings::update( Presets::apply( $args[0], Settings::all() ) );
		WP_CLI::success( 'Preset applied: ' . Settings::get( 'preset' ) );
	}
}
