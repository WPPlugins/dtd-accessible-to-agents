<?php
/**
 * Agent search: answers a question with the most relevant pages.
 *
 * Three engines, chosen under Accessible to Agents → Settings → Search & MCP:
 *
 *  - "wordpress": WordPress's own search. Matches words in titles and content,
 *                 nothing to set up, weak for questions.
 *  - "fulltext":  The plugin's index of every page's Markdown, ranked by the
 *                 database's full-text relevance. Good for most sites, no
 *                 outside services. (Default.)
 *  - "semantic":  Matches meaning, not just words, using embeddings from a
 *                 provider the admin brings their own key for. Results are
 *                 blended with full-text results, so exact terms still count.
 *                 Falls back to full-text if the provider fails or the hourly
 *                 limit is reached.
 *
 * Every result is a page agents may see (Exclusions are checked again here).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Discovery\ContentIndex;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Settings\Settings;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

final class Search {

	public const MAX_RESULTS = 20;

	/** Longest query accepted. */
	private const MAX_QUERY_LENGTH = 300;

	/** Longest snippet, in characters. */
	private const SNIPPET_LENGTH = 400;

	/** Candidates taken from each engine before blending. */
	private const CANDIDATES = 50;

	/** Reciprocal rank fusion constant: the usual value; higher flattens rank differences. */
	private const RRF_K = 60;

	/**
	 * Words that only make a sentence a question ("what … do you offer?").
	 * Left out of keyword searches so they don't pull in long pages that
	 * happen to use them a lot. Semantic search still gets the whole question.
	 */
	private const FILLER_WORDS = array(
		'a', 'about', 'an', 'and', 'any', 'are', 'can', 'could', 'do', 'does', 'for', 'get', 'have', 'has',
		'how', 'i', 'in', 'is', 'it', 'me', 'my', 'of', 'offer', 'offers', 'on', 'or', 'our', 'please',
		'provide', 'provides', 'sell', 'show', 'tell', 'the', 'there', 'to', 'us', 'we', 'what', 'whats',
		'when', 'where', 'which', 'who', 'why', 'with', 'would', 'you', 'your',
	);

	/** Engine names and labels. */
	public static function engines(): array {
		return array(
			'wordpress' => __( 'WordPress search (basic, nothing to set up)', 'dtd-accessible-to-agents' ),
			'fulltext'  => __( 'Full-text index (recommended, no outside services)', 'dtd-accessible-to-agents' ),
			'semantic'  => __( 'Semantic (understands meaning, needs an embedding provider)', 'dtd-accessible-to-agents' ),
		);
	}

	/**
	 * Search the site.
	 *
	 * @param string   $query      Question or keywords.
	 * @param int      $limit      Results wanted (1–MAX_RESULTS).
	 * @param string[] $post_types Only these post types (e.g. an add-on searching its own
	 *                             help articles). Empty: every type agents can read.
	 * @return array{engine:string,notice:string,results:array[]} The engine actually used,
	 *               a notice when it fell back to another, and the results.
	 */
	public static function run( string $query, int $limit = 10, array $post_types = array() ): array {
		$query  = mb_substr( trim( wp_strip_all_tags( $query ) ), 0, self::MAX_QUERY_LENGTH );
		$limit  = max( 1, min( self::MAX_RESULTS, $limit ) );
		$engine = (string) Settings::get( 'search_engine' );
		$notice = '';

		// Asked for certain types: only those agents can read. Asking only for types
		// agents can't read finds nothing, rather than everything.
		$asked_for_types = (bool) $post_types;
		$post_types      = array_values( array_intersect( array_map( 'strval', $post_types ), (array) Settings::get( 'post_types' ) ) );

		if ( '' === $query || ( $asked_for_types && ! $post_types ) ) {
			return array(
				'engine'  => $engine,
				'notice'  => '',
				'results' => array(),
			);
		}

		// The index is empty until its first build finishes: use WordPress search meanwhile.
		if ( in_array( $engine, array( 'fulltext', 'semantic' ), true ) && Index::is_empty() ) {
			$engine = 'wordpress';
			$notice = __( 'The search index is still being built, so WordPress search was used.', 'dtd-accessible-to-agents' );
		}
		// Very old MySQL (before 5.6 / MariaDB 10.0.5) and SQLite can't do full-text search.
		if ( in_array( $engine, array( 'fulltext', 'semantic' ), true ) && ! Index::has_fulltext() ) {
			$engine = 'wordpress';
			$notice = __( 'This database does not support full-text search, so WordPress search was used.', 'dtd-accessible-to-agents' );
		}

		$scores = array();
		$keywords = self::keywords( $query );
		if ( 'semantic' === $engine ) {
			$semantic = Semantic::scores( $query, self::CANDIDATES, $post_types );
			if ( is_wp_error( $semantic ) ) {
				$engine = 'fulltext';
				$notice = $semantic->get_error_message();
			} else {
				$scores = self::blend( $semantic, self::fulltext( $keywords, $post_types ) );
			}
		}
		if ( 'fulltext' === $engine ) {
			$scores = self::boost_title_matches( self::fulltext( $keywords, $post_types ), $keywords );
		}
		if ( 'wordpress' === $engine || ! in_array( $engine, array( 'fulltext', 'semantic' ), true ) ) {
			$engine = 'wordpress';
			$scores = self::wordpress( $keywords, $post_types );
		}

		$results = array();
		foreach ( $scores as $post_id => $score ) {
			$post = get_post( (int) $post_id );
			if ( $post instanceof WP_Post && Index::should_index( $post ) ) {
				$results[] = self::result( $post, (float) $score, $query );
			}
			if ( count( $results ) >= $limit ) {
				break;
			}
		}

		/**
		 * Filter agent search results.
		 *
		 * @param array[] $results Results (see Search::result()).
		 * @param string  $query   Query.
		 * @param string  $engine  Engine used.
		 */
		$results = (array) apply_filters( 'accessible_to_agents_search_results', $results, $query, $engine );

		return array(
			'engine'  => $engine,
			'notice'  => $notice,
			'results' => $results,
		);
	}

	/**
	 * The query without filler words: "What business solutions do you offer?"
	 * → "business solutions". The whole query when nothing would be left.
	 *
	 * @param string $query Query.
	 */
	public static function keywords( string $query ): string {
		/**
		 * Filter the words left out of keyword searches.
		 *
		 * @param string[] $words Lowercase words.
		 */
		$filler = (array) apply_filters( 'accessible_to_agents_search_filler_words', self::FILLER_WORDS );

		$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $query ), -1, PREG_SPLIT_NO_EMPTY );
		$kept  = array_diff( $words, $filler );
		return $kept ? implode( ' ', $kept ) : $query;
	}

	/**
	 * Raise a post's score by the share of search words found in its title, so
	 * a page called "Leased lines" beats a long page that merely mentions them.
	 * Plurals count: "solution" matches "Solutions".
	 *
	 * @param array<int,float> $scores   Post ID => score, best first.
	 * @param string           $keywords Query without filler words.
	 * @return array<int,float> Post ID => score, best first.
	 */
	public static function boost_title_matches( array $scores, string $keywords ): array {
		$words = array_unique( array_map( array( self::class, 'singular' ), preg_split( '/\s+/u', $keywords, -1, PREG_SPLIT_NO_EMPTY ) ) );
		if ( ! $words ) {
			return $scores;
		}
		foreach ( $scores as $post_id => $score ) {
			$title       = mb_strtolower( wp_strip_all_tags( html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ) ) );
			$title_words = array_map( array( self::class, 'singular' ), preg_split( '/[^\p{L}\p{N}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY ) );
			$share       = count( array_intersect( $words, $title_words ) ) / count( $words );

			$scores[ $post_id ] = round( $score * ( 1 + $share ), 4 ); // All words in the title doubles the score.
		}
		arsort( $scores );
		return $scores;
	}

	/**
	 * Keywords with the other form of each word added: "refund" → "refund refunds",
	 * "refunds" → "refunds refund". Full-text search matches whole words only, so
	 * without this a question about a "refund" misses a section called "Refunds".
	 * Natural-language mode ranks by the words found, so extra forms only widen
	 * what's found. Deliberately simple, like singular().
	 *
	 * @param string $keywords Query without filler words.
	 */
	public static function with_plurals( string $keywords ): string {
		$words = array();
		foreach ( preg_split( '/\s+/u', $keywords, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$words[]  = $word;
			$singular = self::singular( $word );
			$words[]  = $singular !== $word ? $singular : ( mb_strlen( $word ) > 2 && preg_match( '/^\p{L}+$/u', $word ) ? $word . 's' : $word );
		}
		return implode( ' ', array_unique( $words ) );
	}

	/** "solutions" → "solution", so plurals match. Deliberately simple. */
	private static function singular( string $word ): string {
		return mb_strlen( $word ) > 3 && str_ends_with( $word, 's' ) && ! str_ends_with( $word, 'ss' ) ? mb_substr( $word, 0, -1 ) : $word;
	}

	/**
	 * WordPress's own search.
	 *
	 * @return array<int,float> Post ID => score, best first.
	 */
	private static function wordpress( string $query, array $post_types = array() ): array {
		$posts = ( new WP_Query(
			array(
				's'                   => $query,
				'post_type'           => $post_types ? $post_types : (array) Settings::get( 'post_types' ),
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => self::CANDIDATES,
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		) )->posts;

		// WordPress gives no score, only an order: turn the rank into one.
		$scores = array();
		foreach ( array_values( $posts ) as $rank => $post_id ) {
			$scores[ (int) $post_id ] = round( 1 / ( $rank + 1 ), 4 );
		}
		return $scores;
	}

	/**
	 * Full-text search of the index: each post scores by its best-matching section.
	 *
	 * @param string   $query      Keywords.
	 * @param string[] $post_types Only these post types; empty for all.
	 * @return array<int,float> Post ID => score, best first.
	 */
	public static function fulltext( string $query, array $post_types = array() ): array {
		global $wpdb;
		$table = Index::chunks_table();
		$query = self::with_plurals( $query );

		// Two versions of the query, so each is one prepared statement: all
		// post types, or only some ("IN" gets one %s per post type).
		if ( ! $post_types ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table with a FULLTEXT index.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT post_id, MAX(MATCH(heading, content) AGAINST (%s IN NATURAL LANGUAGE MODE)) AS score
					FROM %i WHERE MATCH(heading, content) AGAINST (%s IN NATURAL LANGUAGE MODE)
					GROUP BY post_id ORDER BY score DESC LIMIT %d',
					$query,
					$table,
					$query,
					self::CANDIDATES
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table with a FULLTEXT index.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT post_id, MAX(MATCH(heading, content) AGAINST (%s IN NATURAL LANGUAGE MODE)) AS score
					FROM %i WHERE MATCH(heading, content) AGAINST (%s IN NATURAL LANGUAGE MODE)
					AND post_id IN (SELECT ID FROM %i WHERE post_type IN (' . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . '))
					GROUP BY post_id ORDER BY score DESC LIMIT %d',
					array_merge( array( $query, $table, $query, $wpdb->posts ), array_values( $post_types ), array( self::CANDIDATES ) )
				)
			);
		}

		$scores = array();
		foreach ( (array) $rows as $row ) {
			$scores[ (int) $row->post_id ] = round( (float) $row->score, 4 );
		}
		return $scores;
	}

	/**
	 * " AND post_id IN (posts of these types)", ready to add to a query on an
	 * index table; "" for all types. Not used here any more (each search query
	 * is one prepared statement); kept for add-ons, which check that it exists.
	 *
	 * @param string[] $post_types Post types.
	 */
	public static function post_type_condition( array $post_types ): string {
		global $wpdb;
		if ( ! $post_types ) {
			return '';
		}
		// The posts table, then one %s per post type.
		return $wpdb->prepare(
			' AND post_id IN (SELECT ID FROM %i WHERE post_type IN (' . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . '))',
			array_merge( array( $wpdb->posts ), array_values( $post_types ) )
		);
	}

	/**
	 * Blend two ranked lists with reciprocal rank fusion: a post scores
	 * 1 / (K + rank) in each list it appears in. Simple, and needs no tuning
	 * between scores that aren't on the same scale.
	 *
	 * @param array<int,float> ...$lists Ranked lists, post ID => score, best first.
	 * @return array<int,float> Post ID => blended score, best first.
	 */
	public static function blend( array ...$lists ): array {
		$scores = array();
		foreach ( $lists as $list ) {
			foreach ( array_keys( $list ) as $rank => $post_id ) {
				$scores[ $post_id ] = ( $scores[ $post_id ] ?? 0 ) + 1 / ( self::RRF_K + $rank + 1 );
			}
		}
		arsort( $scores );
		return array_map( static fn( $score ) => round( $score, 5 ), $scores );
	}

	/**
	 * One result, in the shape used by /ask, MCP and the CLI.
	 *
	 * @param WP_Post $post  Post.
	 * @param float   $score Engine score.
	 * @param string  $query Query, used to pick the snippet.
	 */
	private static function result( WP_Post $post, float $score, string $query ): array {
		return array(
			'id'           => $post->ID,
			'name'         => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
			'url'          => get_permalink( $post ),
			'markdown_url' => Router::markdown_url( $post ),
			'type'         => get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type,
			'description'  => ContentIndex::description( $post ),
			'snippet'      => self::snippet( $post->ID, $query ),
			'modified'     => \AccessibleToAgents\Markdown\Renderer::shows( 'date_post_types', $post ) ? get_post_modified_time( 'c', true, $post ) : '',
			'score'        => $score,
		);
	}

	/**
	 * The best-matching indexed section of a post as text, trimmed. Sections
	 * that are only images are skipped. "" when there is none.
	 */
	private static function snippet( int $post_id, string $query ): string {
		global $wpdb;
		if ( ! Index::has_fulltext() ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$sections = (array) $wpdb->get_col(
			$wpdb->prepare(
				'SELECT content FROM %i WHERE post_id = %d AND chunk > 0 ORDER BY MATCH(heading, content) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC, chunk ASC LIMIT 5',
				Index::chunks_table(),
				$post_id,
				self::with_plurals( self::keywords( $query ) )
			)
		);

		$content = '';
		foreach ( $sections as $section ) {
			// Text only: images (and linked images) say nothing in a search result.
			$section = (string) preg_replace( '/\[!\[[^\]]*\]\([^)]*\)\]\([^)]*\)|!\[[^\]]*\]\([^)]*\)/u', '', (string) $section );
			$content = trim( (string) preg_replace( "/\n{3,}/", "\n\n", $section ) );
			if ( '' !== $content ) {
				break;
			}
		}

		// Cut at a space, keeping line breaks so lists and tables stay valid Markdown.
		// (Not wp_trim_words(): it strips tags, and Markdown autolinks like <a@b.com> look like tags.)
		$content = trim( $content );
		if ( mb_strlen( $content ) <= self::SNIPPET_LENGTH ) {
			return $content;
		}
		$cut = mb_substr( $content, 0, self::SNIPPET_LENGTH );
		$end = max( mb_strrpos( $cut, ' ' ) ?: 0, mb_strrpos( $cut, "\n" ) ?: 0 );
		return rtrim( $end > 0 ? mb_substr( $cut, 0, $end ) : $cut ) . '…';
	}
}
