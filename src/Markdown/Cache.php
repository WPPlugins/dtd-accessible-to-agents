<?php
/**
 * Caches rendered Markdown and generated files (llms.txt, sitemap.md...).
 *
 * Uses transients, which go to the object cache when one is installed.
 * Every entry stores a "fingerprint" of the settings and a generation number;
 * when either changes the entry is ignored, so changing a setting or calling
 * flush_all() invalidates everything without having to find each key.
 *
 * The cache only holds what a visitor who isn't logged in sees: requests from
 * a logged-in user neither read nor write it, so content rendered for one user
 * (membership shortcodes, "logged in only" blocks, editor previews) is never
 * saved under the post's shared key and served to anyone else.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Markdown;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Cache {

	private const GENERATION_OPTION = 'accessible_to_agents_cache_generation';

	/** Changes whenever any post changes. Entries that list other posts check it. */
	private const CONTENT_CHANGED_OPTION = 'accessible_to_agents_content_changed';
	private const TTL               = DAY_IN_SECONDS;

	/** Hook cache busting into WordPress. */
	public static function register(): void {
		add_action( 'save_post', array( self::class, 'on_post_change' ) );
		add_action( 'deleted_post', array( self::class, 'on_post_change' ) );
		add_action( 'updated_post_meta', array( self::class, 'on_meta_change' ), 10, 3 );
		add_action( 'added_post_meta', array( self::class, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( self::class, 'on_meta_change' ), 10, 3 );
		add_action( 'wp_update_comment_count', array( self::class, 'on_post_change' ) );

		/*
		 * For other plugins: clear all cached Markdown, llms.txt and sitemap.md,
		 * e.g. after data they add through a filter changes outside of posts.
		 *
		 *     do_action( 'accessible_to_agents_flush_cache' );
		 */
		add_action( 'accessible_to_agents_flush_cache', array( self::class, 'flush_all' ) );

		/*
		 * For other plugins: clear one post's cached Markdown (and the files that
		 * list it), e.g. after data they add to that post changes without a
		 * save_post, like a product's stock.
		 *
		 *     do_action( 'accessible_to_agents_clear_post_cache', $post_id );
		 */
		add_action( 'accessible_to_agents_clear_post_cache', array( self::class, 'on_post_change' ) );
	}

	/**
	 * Get cached Markdown for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function get_post( int $post_id ): ?string {
		return self::get( 'accessible_to_agents_md_' . $post_id );
	}

	/**
	 * Cache Markdown for a post.
	 *
	 * @param int    $post_id              Post ID.
	 * @param string $markdown             Markdown.
	 * @param bool   $depends_on_all_posts True when the page shows other posts too (a page template
	 *                                     listing posts), so any post change makes it stale.
	 */
	public static function set_post( int $post_id, string $markdown, bool $depends_on_all_posts = false ): void {
		self::set( 'accessible_to_agents_md_' . $post_id, $markdown, $depends_on_all_posts );
	}

	/**
	 * Get a cached generated file, e.g. "llms" or "sitemap".
	 *
	 * @param string $name File name.
	 */
	public static function get_file( string $name ): ?string {
		return self::get( self::file_key( $name ) );
	}

	/**
	 * Cache a generated file. Files list many posts, so a change to any post
	 * makes the copy stale (this also covers variants, which flush_files()
	 * can't name).
	 *
	 * @param string $name     File name.
	 * @param string $contents Contents.
	 */
	public static function set_file( string $name, string $contents ): void {
		self::set( self::file_key( $name ), $contents, true );
	}

	/**
	 * The cache key of a generated file, with its variant if there is one.
	 *
	 * @param string $name File name.
	 */
	private static function file_key( string $name ): string {
		/**
		 * The variant of a generated file being built, e.g. a language code
		 * when a multilingual add-on serves /llms.txt?lang=fr. Each variant is
		 * cached on its own. Empty for the normal file.
		 *
		 * @param string $variant Variant.
		 * @param string $name    File name: llms, llms-full or sitemap.
		 */
		$variant = sanitize_key( (string) apply_filters( 'accessible_to_agents_file_variant', '', $name ) );
		return 'accessible_to_agents_file_' . $name . ( '' !== $variant ? '_' . $variant : '' );
	}

	/** Post saved, deleted or got a new comment: drop its Markdown and all listing files. */
	public static function on_post_change( $post_id ): void {
		delete_transient( 'accessible_to_agents_md_' . (int) $post_id );
		self::flush_files();
		if ( ! wp_is_post_revision( (int) $post_id ) && ! wp_is_post_autosave( (int) $post_id ) ) {
			update_option( self::CONTENT_CHANGED_OPTION, (string) microtime( true ), false );
		}
	}

	/** Meta keys from SEO plugins that decide noindex (see Exclusions). */
	private const SEO_META_KEYS = array( '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots', '_seopress_robots_index' );

	/**
	 * Our own meta (summary, key facts, exclude) and SEO noindex meta can change
	 * without a save_post, e.g. via REST or WP-CLI.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		$meta_key = (string) $meta_key;
		if ( str_starts_with( $meta_key, 'accessible_to_agents_' ) || in_array( $meta_key, self::SEO_META_KEYS, true ) ) {
			self::on_post_change( $post_id );
		}
	}

	/** Drop all generated files (they list many posts, so any change can affect them). */
	public static function flush_files(): void {
		foreach ( array( 'llms', 'llms-full', 'sitemap' ) as $name ) {
			delete_transient( 'accessible_to_agents_file_' . $name );
		}
	}

	/** Invalidate everything at once (used by "regenerate" and after plugin updates). */
	public static function flush_all(): void {
		update_option( self::GENERATION_OPTION, (int) get_option( self::GENERATION_OPTION, 0 ) + 1, false );
	}

	/** Caching is on, and this request is not from a logged-in user (see the class comment). */
	private static function in_use(): bool {
		return Settings::enabled( 'cache_markdown' ) && ! is_user_logged_in();
	}

	private static function get( string $key ): ?string {
		if ( ! self::in_use() ) {
			return null;
		}
		$entry = get_transient( $key );
		if ( ! is_array( $entry ) || ( $entry['fingerprint'] ?? '' ) !== self::fingerprint() ) {
			return null;
		}
		if ( isset( $entry['content_changed'] ) && $entry['content_changed'] !== self::content_changed() ) {
			return null; // Lists other posts, and a post has changed since.
		}
		return (string) $entry['contents'];
	}

	private static function set( string $key, string $contents, bool $depends_on_all_posts = false ): void {
		if ( ! self::in_use() ) {
			return;
		}
		$entry = array(
			'fingerprint' => self::fingerprint(),
			'contents'    => $contents,
		);
		if ( $depends_on_all_posts ) {
			$entry['content_changed'] = self::content_changed();
		}
		set_transient( $key, $entry, self::TTL );
	}

	private static function content_changed(): string {
		return (string) get_option( self::CONTENT_CHANGED_OPTION, '0' );
	}

	/** Changes whenever settings, the plugin version or the generation number change. */
	private static function fingerprint(): string {
		return md5( wp_json_encode( Settings::all() ) . ACCESSIBLE_TO_AGENTS_VERSION . get_option( self::GENERATION_OPTION, 0 ) );
	}
}
