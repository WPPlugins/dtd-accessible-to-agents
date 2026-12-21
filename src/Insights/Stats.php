<?php
/**
 * The stats table: one row per day + agent + path + format, with a hit count.
 * No IP addresses or full user agents are ever stored.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Stats {

	private const DB_VERSION        = '1';
	private const DB_VERSION_OPTION = 'accessible_to_agents_db_version';
	public const CLEANUP_HOOK       = 'accessible_to_agents_cleanup_stats';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'accessible_to_agents_stats';
	}

	/**
	 * Is the table in the database? (Creating it can fail, e.g. without permission.)
	 *
	 * @param string $table Full table name.
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check, run only when installing.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public function register(): void {
		add_action( 'plugins_loaded', array( self::class, 'maybe_install' ), 20 );
		add_action( 'init', array( self::class, 'schedule_cleanup' ) );
		add_action( self::CLEANUP_HOOK, array( self::class, 'cleanup' ) );
	}

	/** Create or update the table when the schema version changes. */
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
				agent varchar(32) NOT NULL,
				category varchar(20) NOT NULL,
				path varchar(140) NOT NULL,
				format varchar(10) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_agent_path_format (day,agent,path,format),
				KEY day (day)
			) {$charset};"
		);

		// Only marked as installed once the table is there, so a failed attempt is tried again.
		if ( self::table_exists( $table ) ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}
	}

	public static function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	/** Delete rows older than the retention setting. */
	public static function cleanup(): void {
		global $wpdb;
		$days   = max( 1, (int) Settings::get( 'retention_days' ) );
		$cutoff = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . $days . ' days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), $cutoff ) );
	}

	/**
	 * Count one hit. Rows are per day, so this is an "upsert".
	 *
	 * @param string $agent    Agent / bot / referrer name.
	 * @param string $category training | search | user | agent | referral.
	 * @param string $path     URL path, no query string.
	 * @param string $format   md | html | txt.
	 */
	public static function record( string $agent, string $category, string $path, string $format ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, cheap upsert.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, agent, category, path, format, hits) VALUES (%s, %s, %s, %s, %s, 1)
				ON DUPLICATE KEY UPDATE hits = hits + 1',
				self::table(),
				current_time( 'Y-m-d' ),
				mb_substr( $agent, 0, 32 ),
				mb_substr( $category, 0, 20 ),
				mb_substr( $path, 0, 140 ),
				mb_substr( $format, 0, 10 )
			)
		);
	}

	// ------------------------------------------------------------------
	// Reports. All take the number of days to look back over.
	// ------------------------------------------------------------------

	/** First day included in a report covering the last $days days. */
	public static function since( int $days ): string {
		return gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $days - 1 ) . ' days' ) );
	}

	/**
	 * Headline totals for one period: the last $days days, or (with
	 * $previous) the $days days before that, to compare against.
	 *
	 * @param int  $days     Days in the period.
	 * @param bool $previous The period before instead.
	 * @return array{requests:int, md:int, html:int, txt:int, agents:int, referrals:int}
	 */
	public static function summary( int $days, bool $previous = false ): array {
		global $wpdb;
		$from = self::since( $previous ? 2 * $days : $days );
		$to   = $previous ? self::since( $days ) : gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(CASE WHEN category <> 'referral' THEN hits ELSE 0 END) AS requests,
					SUM(CASE WHEN category <> 'referral' AND format = 'md' THEN hits ELSE 0 END) AS md,
					SUM(CASE WHEN category <> 'referral' AND format = 'html' THEN hits ELSE 0 END) AS html,
					SUM(CASE WHEN category <> 'referral' AND format = 'txt' THEN hits ELSE 0 END) AS txt,
					COUNT(DISTINCT CASE WHEN category <> 'referral' THEN agent END) AS agents,
					SUM(CASE WHEN category = 'referral' THEN hits ELSE 0 END) AS referrals
				FROM %i WHERE day >= %s AND day < %s",
				self::table(),
				$from,
				$to
			)
		);
		$out = array();
		foreach ( array( 'requests', 'md', 'html', 'txt', 'agents', 'referrals' ) as $key ) {
			$out[ $key ] = (int) ( $row->$key ?? 0 );
		}
		return $out;
	}

	/**
	 * Is there data for the whole previous period, so a comparison with it is fair?
	 * (Not on a new site, nor past the retention setting.)
	 *
	 * @param int $days Days in the period.
	 */
	public static function has_previous_period( int $days ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, one value.
		$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', self::table() ) );
		return null !== $first && $first <= self::since( 2 * $days );
	}

	/**
	 * Agent requests per day and category, every day present:
	 * [ 'Y-m-d' => [ 'user' => n, 'search' => n, 'training' => n, 'agent' => n ] ].
	 *
	 * @param int $days Days.
	 */
	public static function requests_by_day_and_category( int $days ): array {
		global $wpdb;
		$since = self::since( $days );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT day, category, SUM(hits) AS hits FROM %i WHERE day >= %s AND category <> 'referral' GROUP BY day, category", self::table(), $since ) );

		$empty = array_fill_keys( array( 'user', 'search', 'training', 'agent' ), 0 );
		$out   = array_fill_keys( array_keys( self::empty_days( $days ) ), $empty );
		foreach ( $rows as $row ) {
			if ( isset( $out[ $row->day ] ) ) {
				$category                      = isset( $empty[ $row->category ] ) ? $row->category : 'agent';
				$out[ $row->day ][ $category ] += (int) $row->hits;
			}
		}
		return $out;
	}

	/**
	 * Every day of the period, oldest first, set to 0: [ 'Y-m-d' => 0 ].
	 *
	 * @param int $days Days.
	 */
	public static function empty_days( int $days ): array {
		$since = self::since( $days );
		$out   = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$out[ gmdate( 'Y-m-d', strtotime( $since . ' +' . $i . ' days' ) ) ] = 0;
		}
		return $out;
	}

	/**
	 * Agent requests by format: [ 'md' => n, 'html' => n, 'txt' => n ].
	 *
	 * @param int $days Days.
	 */
	public static function totals_by_format( int $days ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT format, SUM(hits) AS hits FROM %i WHERE day >= %s AND category <> 'referral' GROUP BY format", self::table(), self::since( $days ) ) );
		$out  = array(
			'md'   => 0,
			'html' => 0,
			'txt'  => 0,
		);
		foreach ( $rows as $row ) {
			$out[ $row->format ] = (int) $row->hits;
		}
		return $out;
	}

	/**
	 * Top agents: list of { agent, category, hits }.
	 *
	 * @param int $days  Days.
	 * @param int $limit Rows.
	 */
	public static function top_agents( int $days, int $limit = 10 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		return $wpdb->get_results( $wpdb->prepare( "SELECT agent, category, SUM(hits) AS hits FROM %i WHERE day >= %s AND category <> 'referral' GROUP BY agent, category ORDER BY hits DESC LIMIT %d", self::table(), self::since( $days ), $limit ) );
	}

	/**
	 * Top pages requested by agents: list of { path, hits, md }.
	 *
	 * @param int $days  Days.
	 * @param int $limit Rows.
	 */
	public static function top_pages( int $days, int $limit = 10 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		return $wpdb->get_results( $wpdb->prepare( "SELECT path, SUM(hits) AS hits, SUM(CASE WHEN format = 'md' THEN hits ELSE 0 END) AS md FROM %i WHERE day >= %s AND category <> 'referral' GROUP BY path ORDER BY hits DESC LIMIT %d", self::table(), self::since( $days ), $limit ) );
	}

	/**
	 * AI referral visits by source: list of { agent, hits }.
	 *
	 * @param int $days Days.
	 */
	public static function referrals_by_source( int $days ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		return $wpdb->get_results( $wpdb->prepare( "SELECT agent, SUM(hits) AS hits FROM %i WHERE day >= %s AND category = 'referral' GROUP BY agent ORDER BY hits DESC", self::table(), self::since( $days ) ) );
	}

	/**
	 * AI referral visits per day, every day present (0 when none): [ 'Y-m-d' => n ].
	 *
	 * @param int $days Days.
	 */
	public static function referrals_by_day( int $days ): array {
		global $wpdb;
		$since = self::since( $days );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, aggregated report.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(hits) AS hits FROM %i WHERE day >= %s AND category = 'referral' GROUP BY day", self::table(), $since ) );

		$out = self::empty_days( $days );
		foreach ( $rows as $row ) {
			$out[ $row->day ] = (int) $row->hits;
		}
		return $out;
	}
}
