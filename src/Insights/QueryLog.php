<?php
/**
 * What agents search for: every query sent to /ask (and its REST route) or the
 * MCP "search" tool, counted per day, with how many results it found. Queries
 * with no results show where content is missing.
 *
 * Privacy: no IP addresses or user agents. Email addresses and long numbers
 * (phone, order and card numbers) are masked before saving, queries are cut to
 * 175 characters, and rows are deleted after the stats retention period.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class QueryLog {

	private const DB_VERSION        = '1';
	private const DB_VERSION_OPTION = 'accessible_to_agents_queries_db_version';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'accessible_to_agents_queries';
	}

	public function register(): void {
		add_action( 'plugins_loaded', array( self::class, 'maybe_install' ), 20 );
		add_action( Stats::CLEANUP_HOOK, array( self::class, 'cleanup' ) ); // Same daily cleanup as the stats.
	}

	public static function maybe_install(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta needs two spaces after PRIMARY KEY. Column sizes keep the unique
		// key under 767 bytes in utf8mb4, the limit on older MySQL (5.6).
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				query varchar(175) NOT NULL,
				source varchar(10) NOT NULL,
				results smallint(5) unsigned NOT NULL DEFAULT 0,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_query_source (day,query,source),
				KEY day (day)
			) {$charset};"
		);

		// Only marked as installed once the table is there, so a failed attempt is tried again.
		if ( Stats::table_exists( $table ) ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}
	}

	/**
	 * Count one search.
	 *
	 * @param string $query   What was searched for.
	 * @param string $source  "ask" (the /ask URL or REST route), "mcp", or an add-on's
	 *                        own short name (at most 10 characters), e.g. "recipes".
	 * @param int    $results How many results it found.
	 */
	public static function record( string $query, string $source, int $results ): void {
		if ( ! Settings::enabled( 'log_search_queries' ) || is_user_logged_in() ) {
			return; // Off, or an admin trying out their own search.
		}
		$query = self::tidy( $query );
		if ( '' === $query ) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, cheap upsert.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, query, source, results, hits) VALUES (%s, %s, %s, %d, 1)
				ON DUPLICATE KEY UPDATE hits = hits + 1, results = VALUES(results)',
				self::table(),
				current_time( 'Y-m-d' ),
				$query,
				$source,
				min( $results, 65535 )
			)
		);
	}

	/**
	 * Lowercase, single spaces, personal details masked, at most 175 characters.
	 * "Email ME at Jo@Example.com or 07700 900123" → "email me at [email] or [number]".
	 *
	 * @param string $query Query as sent.
	 */
	public static function tidy( string $query ): string {
		$query = mb_strtolower( sanitize_text_field( $query ) ); // Also folds runs of spaces into one.
		$query = (string) preg_replace( '/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[email]', $query );
		// Six or more digits, allowing spaces, dashes and dots between them.
		$query = (string) preg_replace( '/\+?\d(?:[\s.\-]?\d){5,}/u', '[number]', $query );
		return mb_substr( $query, 0, 175 );
	}

	/** Delete rows older than the stats retention setting. */
	public static function cleanup(): void {
		global $wpdb;
		$days   = max( 1, (int) Settings::get( 'retention_days' ) );
		$cutoff = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . $days . ' days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), $cutoff ) );
	}

	/**
	 * Number of searches in the last $days days, or (with $previous) the $days days before.
	 *
	 * @param int  $days     Days in the period.
	 * @param bool $previous The period before instead.
	 */
	public static function count( int $days, bool $previous = false ): int {
		global $wpdb;
		$from = Stats::since( $previous ? 2 * $days : $days );
		$to   = $previous ? Stats::since( $days ) : gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, one value.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(hits) FROM %i WHERE day >= %s AND day < %s', self::table(), $from, $to ) );
	}

	/**
	 * Most searched queries: list of { query, hits, results }.
	 *
	 * @param int    $days       Days to look back.
	 * @param int    $limit      Rows.
	 * @param bool   $no_results Only queries that found nothing.
	 * @param string $source     Only searches from this source (see record()); '' for all.
	 */
	public static function top( int $days, int $limit = 10, bool $no_results = false, string $source = '' ): array {
		global $wpdb;
		$since = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $days - 1 ) . ' days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query, SUM(hits) AS hits, MIN(results) AS results FROM %i
				WHERE day >= %s AND ( %d = 0 OR results = 0 ) AND ( %s = \'\' OR source = %s )
				GROUP BY query ORDER BY hits DESC, query ASC LIMIT %d',
				self::table(),
				$since,
				$no_results ? 1 : 0,
				$source,
				$source,
				$limit
			)
		);
	}
}
