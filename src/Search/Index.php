<?php
/**
 * The search index, built from the same Markdown agents get.
 *
 * Two tables:
 *  - accessible_to_agents_search:  each post's Markdown split into sections ("chunks"),
 *                           with a FULLTEXT index for the "Full-text" search.
 *  - accessible_to_agents_vectors: one embedding per post, for "Semantic" search only.
 *
 * Kept up to date in the background (WP-Cron), so saving a post stays fast:
 *  - Saving / deleting a post re-indexes just that post.
 *  - A full rebuild (first run, settings change, "Rebuild" button, WP-CLI)
 *    works through all posts in batches.
 *
 * Only content agents may see is indexed (included post types, Exclusions).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

use AccessibleToAgents\Discovery\ContentIndex;
use AccessibleToAgents\Insights\Stats;
use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Index {

	private const DB_VERSION        = '1';
	private const DB_VERSION_OPTION = 'accessible_to_agents_search_db_version';

	/** Rebuild progress: the last post ID done, or absent when no rebuild is running. */
	public const CURSOR_OPTION = 'accessible_to_agents_search_cursor';

	/** Last embedding error, shown on the settings page. */
	public const ERROR_OPTION = 'accessible_to_agents_search_error';

	/** Held while a batch runs, so two workers (cron and WP-CLI, or two cron runners) never overlap. */
	private const LOCK_OPTION = 'accessible_to_agents_search_lock';

	/** A lock older than this is from a worker that died: take it over. */
	private const LOCK_TIMEOUT = 300;

	public const POST_HOOK  = 'accessible_to_agents_index_post';
	public const BATCH_HOOK = 'accessible_to_agents_index_batch';

	/** Posts per batch. */
	private const BATCH_SIZE = 20;

	/**
	 * Seconds one cron run keeps working through batches. WP-Cron runs at most
	 * about once a minute, so doing one batch per run would be far too slow.
	 */
	private const CRON_TIME_BUDGET = 20;

	/** Longest chunk, in characters. Longer sections are split at paragraphs. */
	private const CHUNK_LENGTH = 1500;

	/** Characters of a post used for its embedding (title, summary and the start of the page). */
	private const EMBED_LENGTH = 2000;

	public static function chunks_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'accessible_to_agents_search';
	}

	public static function vectors_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'accessible_to_agents_vectors';
	}

	public function register(): void {
		add_action( 'plugins_loaded', array( self::class, 'maybe_install' ), 20 );
		add_action( 'save_post', array( self::class, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( self::class, 'remove_post' ) );
		add_action( 'trashed_post', array( self::class, 'remove_post' ) );
		add_action( self::POST_HOOK, array( self::class, 'index_post_by_id' ) );
		add_action( self::BATCH_HOOK, array( self::class, 'run_batch' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'on_settings_change' ), 10, 2 );
	}

	// ------------------------------------------------------------------
	// Tables.
	// ------------------------------------------------------------------

	/** Create the tables on first run (and start the first build). */
	public static function maybe_install(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
			self::start_rebuild();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		// dbDelta needs two spaces after PRIMARY KEY.
		dbDelta(
			'CREATE TABLE ' . self::chunks_table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				chunk smallint(5) unsigned NOT NULL,
				heading varchar(255) NOT NULL DEFAULT '',
				content text NOT NULL,
				PRIMARY KEY  (id),
				KEY post_id (post_id),
				FULLTEXT KEY search (heading,content)
			) {$charset};"
		);
		dbDelta(
			'CREATE TABLE ' . self::vectors_table() . " (
				post_id bigint(20) unsigned NOT NULL,
				signature varchar(100) NOT NULL,
				vector mediumblob NOT NULL,
				PRIMARY KEY  (post_id),
				KEY signature (signature)
			) {$charset};"
		);

		// Only marked as installed once both tables are there, so a failed attempt is tried again.
		if ( Stats::table_exists( self::chunks_table() ) && Stats::table_exists( self::vectors_table() ) ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}
	}

	/**
	 * Can the database run full-text searches on the index? Very old MySQL may
	 * not have accepted the FULLTEXT index, and SQLite (WordPress Playground, the
	 * SQLite Database Integration plugin) accepts it but cannot run MATCH … AGAINST.
	 * When not, search uses WordPress's own search instead.
	 */
	public static function has_fulltext(): bool {
		static $has = null; // Asked on every search: check the database once per request.
		if ( null === $has ) {
			global $wpdb;
			// Errors are expected on databases without full-text search: keep them out of the page.
			$suppressed = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check on our own table.
			$has = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', self::chunks_table(), 'search' ) );
			if ( $has ) {
				// A tiny test search: the index being there doesn't mean the database can use it.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Capability check on our own table.
				$wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE MATCH(heading, content) AGAINST (%s IN NATURAL LANGUAGE MODE) LIMIT 1', self::chunks_table(), 'test' ) );
				$has = '' === $wpdb->last_error;
			}
			$wpdb->suppress_errors( $suppressed );
		}
		return $has;
	}

	// ------------------------------------------------------------------
	// Keeping it up to date.
	// ------------------------------------------------------------------

	/** Re-index a post shortly after it is saved (in the background). */
	public static function on_save_post( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! self::wanted() ) {
			return;
		}
		if ( ! self::should_index( $post ) ) {
			self::remove_post( $post_id );
			return;
		}
		wp_schedule_single_event( time(), self::POST_HOOK, array( $post_id ) );
	}

	/** Rebuild when a setting that changes what is indexed (or how) changes. */
	public static function on_settings_change( $old, $new ): void {
		$keys = array( 'agent_search', 'search_engine', 'post_types', 'excluded_terms', 'respect_noindex', 'embedding_provider', 'embedding_model', 'embedding_url', 'embedding_account_id' );
		foreach ( $keys as $key ) {
			if ( ( $old[ $key ] ?? null ) !== ( $new[ $key ] ?? null ) ) {
				self::start_rebuild();
				return;
			}
		}
	}

	/** Start (or restart) a full rebuild in the background. */
	public static function start_rebuild(): void {
		wp_cache_delete( self::CURSOR_OPTION, 'options' );
		update_option( self::CURSOR_OPTION, 0, false );
		delete_option( self::ERROR_OPTION );
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_single_event( time(), self::BATCH_HOOK );
		}
	}

	/** Cron: work through batches for up to CRON_TIME_BUDGET seconds, then schedule the rest. */
	public static function run_batch(): void {
		$stop = time() + self::CRON_TIME_BUDGET;
		do {
			$more = self::index_next_batch();
		} while ( $more && time() < $stop );

		if ( $more ) {
			wp_schedule_single_event( time(), self::BATCH_HOOK );
		}
	}

	/**
	 * Index the next batch of the rebuild, unless another worker is busy with one.
	 *
	 * @return bool True when there is more to do.
	 */
	public static function index_next_batch(): bool {
		if ( ! self::lock() ) {
			return null !== self::read_cursor(); // Someone else is on it; there may still be more.
		}
		try {
			return self::index_batch();
		} finally {
			self::unlock();
		}
	}

	/**
	 * Take the lock. INSERT IGNORE succeeds for exactly one process (add_option()
	 * can't be used: it overwrites an existing row, so two processes could both "win").
	 */
	private static function lock(): bool {
		global $wpdb;
		$since = (int) self::read_uncached( self::LOCK_OPTION );
		if ( $since && $since < time() - self::LOCK_TIMEOUT ) {
			self::unlock(); // Left behind by a worker that died.
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic lock; the options API has no "insert if absent".
		return 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, (string) time() ) );
	}

	private static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pairs with lock().
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION ) );
	}

	/** The rebuild cursor (last post ID done, null when no rebuild is running), straight from the database. */
	public static function read_cursor(): ?int {
		$cursor = self::read_uncached( self::CURSOR_OPTION );
		return null === $cursor ? null : (int) $cursor;
	}

	/** An option's value from the database, bypassing this request's cache. */
	private static function read_uncached( string $name ): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must see other processes' writes.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		return null === $value ? null : (string) $value;
	}

	/** One batch (call with the lock held). */
	private static function index_batch(): bool {
		$cursor = self::read_cursor();
		if ( null === $cursor || ! self::wanted() ) {
			return false;
		}
		wp_cache_delete( self::CURSOR_OPTION, 'options' ); // Our update_option() below must compare against the real value.

		global $wpdb;
		$types = (array) Settings::get( 'post_types' );
		if ( ! $types ) {
			delete_option( self::CURSOR_OPTION );
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Walks post IDs in order; WP_Query can't page by "ID greater than".
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY ID ASC LIMIT %d',
				array_merge( array( $cursor ), $types, array( self::BATCH_SIZE ) )
			)
		);

		if ( 0 === $cursor ) {
			self::clear(); // First batch of a rebuild: start from an empty index.
		}
		if ( ! $ids ) {
			delete_option( self::CURSOR_OPTION );
			return false;
		}

		self::index_posts( array_map( 'get_post', $ids ) );
		update_option( self::CURSOR_OPTION, (int) end( $ids ), false );
		return true;
	}

	/** Cron: re-index one post. */
	public static function index_post_by_id( int $post_id ): void {
		$post = get_post( $post_id );
		if ( $post ) {
			self::index_posts( array( $post ) );
		}
	}

	/**
	 * Index posts: chunks for full-text, plus vectors when semantic search is on.
	 *
	 * @param WP_Post[] $posts Posts.
	 */
	public static function index_posts( array $posts ): void {
		$posts = array_filter( $posts, static fn( $post ) => $post instanceof WP_Post );
		foreach ( $posts as $post ) {
			self::remove_post( $post->ID );
		}
		$posts = array_values( array_filter( $posts, array( self::class, 'should_index' ) ) );

		$texts = array();
		foreach ( $posts as $post ) {
			$markdown = self::body( ( new Renderer() )->render( $post ) );
			/**
			 * Filter the Markdown a post is searched by: its Markdown body (no front
			 * matter). Leave out what isn't the post's own content, such as links to
			 * other pages an add-on appended, so it doesn't match other pages' searches.
			 *
			 * @param string  $markdown Markdown body.
			 * @param WP_Post $post     Post.
			 */
			$markdown = (string) apply_filters( 'accessible_to_agents_search_index_markdown', $markdown, $post );
			self::save_chunks( $post, $markdown );
			$texts[ $post->ID ] = self::embedding_text( $post, $markdown );
		}

		if ( 'semantic' === Settings::get( 'search_engine' ) && $texts ) {
			self::save_vectors( $texts );
		}
	}

	public static function remove_post( int $post_id ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.
		$wpdb->delete( self::chunks_table(), array( 'post_id' => $post_id ), array( '%d' ) );
		$wpdb->delete( self::vectors_table(), array( 'post_id' => $post_id ), array( '%d' ) );
		// phpcs:enable
	}

	private static function clear(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::chunks_table() ) );
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::vectors_table() ) );
		// phpcs:enable
	}

	/** Is an index needed at all? (WordPress search uses none.) */
	private static function wanted(): bool {
		return Settings::enabled( 'agent_search' ) && in_array( Settings::get( 'search_engine' ), array( 'fulltext', 'semantic' ), true );
	}

	public static function should_index( WP_Post $post ): bool {
		return 'publish' === $post->post_status
			&& in_array( $post->post_type, (array) Settings::get( 'post_types' ), true )
			&& Exclusions::is_allowed( $post );
	}

	// ------------------------------------------------------------------
	// Chunks and vectors.
	// ------------------------------------------------------------------

	/** Markdown without the front matter and the "# Title" line. */
	private static function body( string $markdown ): string {
		$markdown = (string) preg_replace( '/\A---\n.*?\n---\n/s', '', $markdown );
		return trim( (string) preg_replace( '/\A\s*# [^\n]*\n/', '', $markdown ) );
	}

	/**
	 * Split Markdown into sections at its headings, and long sections at paragraphs.
	 *
	 * @param string $markdown Markdown body.
	 * @return array<int,array{heading:string,content:string}>
	 */
	public static function chunk( string $markdown ): array {
		$chunks  = array();
		$heading = '';
		$buffer  = '';

		$flush = static function () use ( &$chunks, &$heading, &$buffer ) {
			if ( '' !== trim( $buffer ) ) {
				$chunks[] = array(
					'heading' => $heading,
					'content' => trim( $buffer ),
				);
			}
			$buffer = '';
		};

		foreach ( preg_split( "/\n{2,}/", $markdown ) as $block ) {
			if ( preg_match( '/^#{1,6} (.+)$/', trim( $block ), $match ) ) {
				$flush();
				$heading = trim( $match[1] );
				continue;
			}
			if ( '' !== $buffer && mb_strlen( $buffer ) + mb_strlen( $block ) > self::CHUNK_LENGTH ) {
				$flush();
			}
			$buffer .= $block . "\n\n";
		}
		$flush();

		return $chunks;
	}

	private static function save_chunks( WP_Post $post, string $markdown ): void {
		global $wpdb;
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );

		// The first row is the title + summary, so a post can be found by its title alone.
		$rows = array_merge(
			array(
				array(
					'heading' => '',
					'content' => ContentIndex::description( $post ),
				),
			),
			self::chunk( $markdown )
		);
		foreach ( $rows as $i => $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$wpdb->insert(
				self::chunks_table(),
				array(
					'post_id' => $post->ID,
					'chunk'   => $i,
					'heading' => mb_substr( '' !== $row['heading'] ? $title . ' — ' . $row['heading'] : $title, 0, 255 ),
					'content' => $row['content'],
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
	}

	/** What a post's embedding is made from: title, summary, key facts and the start of the page. */
	private static function embedding_text( WP_Post $post, string $markdown ): string {
		$parts = array(
			html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
			ContentIndex::description( $post ),
			implode( "\n", Renderer::key_facts( $post->ID ) ),
			$markdown,
		);
		return mb_substr( trim( implode( "\n\n", array_filter( $parts ) ) ), 0, self::EMBED_LENGTH );
	}

	/**
	 * Embed posts in batches and store the vectors. On a provider error the
	 * error is saved for the settings page and these posts are left without
	 * vectors (search still finds them through full-text).
	 *
	 * @param array<int,string> $texts Post ID => text.
	 */
	private static function save_vectors( array $texts ): void {
		global $wpdb;
		$embeddings = Embeddings::from_settings();

		foreach ( array_chunk( $texts, Embeddings::BATCH_SIZE, true ) as $batch ) {
			$vectors = $embeddings->embed( array_values( $batch ), 'document' );
			if ( is_wp_error( $vectors ) ) {
				update_option( self::ERROR_OPTION, $vectors->get_error_message(), false );
				return;
			}
			foreach ( array_keys( $batch ) as $i => $post_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
				$wpdb->replace(
					self::vectors_table(),
					array(
						'post_id'   => $post_id,
						'signature' => $embeddings->signature(),
						'vector'    => pack( 'g*', ...$vectors[ $i ] ), // 32-bit floats: 2 KB for 512 numbers.
					),
					array( '%d', '%s', '%s' )
				);
			}
		}
		delete_option( self::ERROR_OPTION );
	}

	// ------------------------------------------------------------------
	// Status, for the settings page and CLI.
	// ------------------------------------------------------------------

	/** Has nothing been indexed yet? */
	public static function is_empty(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		return ! $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', self::chunks_table() ) );
	}

	/** Counts and state of the index. */
	public static function status(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Counting rows in custom tables.
		$indexed = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i', self::chunks_table() ) );
		$vectors = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE signature = %s', self::vectors_table(), Embeddings::from_settings()->signature() ) );
		// phpcs:enable

		return array(
			'indexed'    => $indexed,
			'vectors'    => $vectors,
			'rebuilding' => null !== self::read_cursor(),
			'fulltext'   => self::has_fulltext(),
			'error'      => (string) get_option( self::ERROR_OPTION, '' ),
		);
	}
}
