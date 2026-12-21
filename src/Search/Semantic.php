<?php
/**
 * Semantic scoring: embed the query, compare it with every post's stored vector.
 *
 * Two things protect the admin's API bill:
 *  - Each query's embedding is cached for a day, so repeated questions are free.
 *  - At most "semantic_hourly_limit" new queries per hour go to the provider;
 *    after that, search falls back to full-text until the hour is over.
 *
 * Vectors are compared in PHP (one 512-number vector per post), which is fast
 * enough for sites with up to tens of thousands of posts.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

use AccessibleToAgents\Settings\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Semantic {

	private const CACHE_PREFIX   = 'accessible_to_agents_qv_';
	private const COUNTER_PREFIX = 'accessible_to_agents_semantic_calls_';

	/**
	 * Similarity of each post to the query.
	 *
	 * @param string   $query      Query.
	 * @param int      $limit      Most similar posts to return.
	 * @param string[] $post_types Only these post types; empty for all.
	 * @return array<int,float>|WP_Error Post ID => similarity (-1 to 1), best first.
	 */
	public static function scores( string $query, int $limit, array $post_types = array() ) {
		$embeddings = Embeddings::from_settings();
		$vector     = self::query_vector( $embeddings, $query );
		if ( is_wp_error( $vector ) ) {
			return $vector;
		}

		global $wpdb;
		// Two versions of the query, so each is one prepared statement: all
		// post types, or only some ("IN" gets one %s per post type).
		if ( ! $post_types ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT post_id, vector FROM %i WHERE signature = %s', Index::vectors_table(), $embeddings->signature() )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT post_id, vector FROM %i WHERE signature = %s
					AND post_id IN (SELECT ID FROM %i WHERE post_type IN (' . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . '))',
					array_merge( array( Index::vectors_table(), $embeddings->signature(), $wpdb->posts ), array_values( $post_types ) )
				)
			);
		}
		if ( ! $rows ) {
			return new WP_Error( 'accessible_to_agents_semantic_empty', __( 'The semantic index is still being built, so full-text search was used.', 'dtd-accessible-to-agents' ) );
		}

		$scores = array();
		foreach ( $rows as $row ) {
			$scores[ (int) $row->post_id ] = round( self::dot( $vector, array_values( unpack( 'g*', $row->vector ) ) ), 4 );
		}
		arsort( $scores );
		return array_slice( $scores, 0, $limit, true );
	}

	/**
	 * The query's vector, from the cache or the provider.
	 *
	 * @return float[]|WP_Error
	 */
	private static function query_vector( Embeddings $embeddings, string $query ) {
		$cache_key = self::CACHE_PREFIX . md5( $embeddings->signature() . '|' . mb_strtolower( $query ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( ! self::within_hourly_limit() ) {
			return new WP_Error( 'accessible_to_agents_semantic_limit', __( 'The hourly limit for semantic searches was reached, so full-text search was used.', 'dtd-accessible-to-agents' ) );
		}

		$vectors = $embeddings->embed( array( $query ), 'query' );
		if ( is_wp_error( $vectors ) ) {
			return $vectors;
		}
		set_transient( $cache_key, $vectors[0], DAY_IN_SECONDS );
		return $vectors[0];
	}

	/** Count this call against the hourly limit. False when the limit is already reached. */
	private static function within_hourly_limit(): bool {
		$key   = self::COUNTER_PREFIX . gmdate( 'YmdH' );
		$count = (int) get_transient( $key );
		if ( $count >= (int) Settings::get( 'semantic_hourly_limit' ) ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/** Dot product. Both vectors have length 1, so this is their cosine similarity. */
	private static function dot( array $a, array $b ): float {
		$sum = 0.0;
		$n   = min( count( $a ), count( $b ) );
		for ( $i = 0; $i < $n; $i++ ) {
			$sum += $a[ $i ] * $b[ $i ];
		}
		return $sum;
	}
}
