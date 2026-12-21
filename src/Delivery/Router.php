<?php
/**
 * Decides when to serve Markdown instead of HTML.
 *
 * Three ways in:
 *  1. /some/page.md            (rewrite rule, handled on parse_request)
 *  2. /some/page/?format=md    (handled on template_redirect)
 *  3. Accept: text/markdown    (handled on template_redirect)
 *
 * 2 and 3 also work on list pages: a latest-posts homepage and archives (Discovery\Listing).
 *
 * Plus the generated files /llms.txt, /llms-full.txt, /sitemap.md and
 * /.well-known/api-catalog.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Delivery;

use AccessibleToAgents\Discovery\ApiCatalog;
use AccessibleToAgents\Discovery\BusinessFacts;
use AccessibleToAgents\Discovery\Listing;
use AccessibleToAgents\Discovery\LlmsTxt;
use AccessibleToAgents\Discovery\Sitemap;
use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Policy\License;
use AccessibleToAgents\Settings\Settings;
use WP;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Router {

	/** Query var for /some/path.md requests. */
	public const QV_PATH = 'accessible_to_agents_md';

	/** Query var for generated files (llms, llms-full, sitemap). */
	public const QV_FILE = 'accessible_to_agents_file';

	/**
	 * Bump when add_rewrite_rules() changes, so existing sites pick up the new
	 * rules after an update (activation only flushes on first install).
	 */
	private const RULES_VERSION = '7';

	/** Option remembering which RULES_VERSION was last flushed. */
	public const RULES_VERSION_OPTION = 'accessible_to_agents_rules_version';

	public function register(): void {
		add_action( 'init', array( self::class, 'add_rewrite_rules' ) );
		add_action( 'init', array( self::class, 'flush_rules_after_update' ), 99 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'parse_request', array( $this, 'handle_rewrites' ) );
		add_action( 'template_redirect', array( $this, 'handle_view' ), 1 );
		add_action( 'wp_head', array( $this, 'head_link' ) );
		add_filter( 'betterdocs_markdown_strip_suffix', array( self::class, 'betterdocs_may_strip_md' ) );
	}

	/**
	 * BetterDocs serves its docs as Markdown at /docs/my-doc.md too, and to do
	 * that it removes ".md" from every address on the site before WordPress
	 * reads it, then sends any .md address that isn't a doc back to the page
	 * (so /about.md stopped working). Who answers a .md address:
	 *  - docs included here: this plugin, for every .md address, so all three
	 *    ways of asking (.md, ?format=md, Accept) give the same Markdown
	 *  - docs not included: BetterDocs, for addresses under its docs base
	 *    (/docs/ unless changed); this plugin for the rest.
	 *
	 * @param bool $strip Whether BetterDocs may remove .md from this address.
	 */
	public static function betterdocs_may_strip_md( $strip ): bool {
		if ( ! $strip || ! Settings::enabled( 'markdown_slug_urls' ) ) {
			return (bool) $strip;
		}
		if ( in_array( 'docs', (array) Settings::get( 'post_types' ), true ) ) {
			return false;
		}
		$settings = get_option( 'betterdocs_settings' );
		$base     = trim( (string) ( is_array( $settings ) && ! empty( $settings['docs_slug'] ) ? $settings['docs_slug'] : 'docs' ), '/' );
		$path     = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$home     = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		return str_starts_with( $path, $base . '/' );
	}

	/**
	 * Rewrite rules are always registered; each handler checks its own toggle.
	 * That way switching a feature on or off never needs a rewrite flush.
	 */
	public static function add_rewrite_rules(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::QV_FILE . '=llms', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?' . self::QV_FILE . '=llms-full', 'top' );
		add_rewrite_rule( '^sitemap\.md$', 'index.php?' . self::QV_FILE . '=sitemap', 'top' );
		add_rewrite_rule( '^license\.xml$', 'index.php?' . self::QV_FILE . '=license', 'top' );
		add_rewrite_rule( '^\.well-known/api-catalog/?$', 'index.php?' . self::QV_FILE . '=api-catalog', 'top' );
		add_rewrite_rule( '^\.well-known/ai-catalog\.json$', 'index.php?' . self::QV_FILE . '=ai-catalog', 'top' );
		add_rewrite_rule( '^ask/?$', 'index.php?' . self::QV_FILE . '=ask', 'top' );
		add_rewrite_rule( '^\.well-known/search/?$', 'index.php?' . self::QV_FILE . '=search', 'top' );
		add_rewrite_rule( '^\.well-known/agent-card\.json$', 'index.php?' . self::QV_FILE . '=agent-card', 'top' );
		add_rewrite_rule( '^\.well-known/ard\.json$', 'index.php?' . self::QV_FILE . '=ard', 'top' );
		add_rewrite_rule( '^\.well-known/poppy\.json$', 'index.php?' . self::QV_FILE . '=poppy', 'top' );
		add_rewrite_rule( '^\.well-known/agent-skills/index\.json$', 'index.php?' . self::QV_FILE . '=skill-index', 'top' );
		add_rewrite_rule( '^\.well-known/agent-skills/([a-z0-9-]+)/SKILL\.md$', 'index.php?' . self::QV_FILE . '=skill-$matches[1]', 'top' );
		add_rewrite_rule( '^a2a/?$', 'index.php?' . self::QV_FILE . '=a2a', 'top' );
		add_rewrite_rule( '^mcp/?$', 'index.php?' . self::QV_FILE . '=mcp', 'top' );
		add_rewrite_rule( '^mcp/server-card/?$', 'index.php?' . self::QV_FILE . '=mcp-card', 'top' );
		add_rewrite_rule( '^(.+?)\.md$', 'index.php?' . self::QV_PATH . '=$matches[1]', 'top' );
	}

	/** Flush once when this version of the plugin adds rewrite rules the site doesn't have yet. */
	public static function flush_rules_after_update(): void {
		if ( get_option( self::RULES_VERSION_OPTION ) !== self::RULES_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::RULES_VERSION_OPTION, self::RULES_VERSION );
		}
	}

	public function query_vars( array $vars ): array {
		$vars[] = self::QV_PATH;
		$vars[] = self::QV_FILE;
		return $vars;
	}

	/**
	 * Serve /llms.txt, /sitemap.md and /slug.md. Runs before the main query,
	 * so WordPress never tries (and fails) to find a post called "llms.txt".
	 *
	 * @param WP $wp Current request.
	 */
	public function handle_rewrites( WP $wp ): void {
		$file = $wp->query_vars[ self::QV_FILE ] ?? '';
		$path = $wp->query_vars[ self::QV_PATH ] ?? '';

		if ( 'llms' === $file && Settings::enabled( 'llms_txt' ) ) {
			Response::text( LlmsTxt::build() );
		}
		if ( 'llms-full' === $file && Settings::enabled( 'llms_full_txt' ) ) {
			Response::text( LlmsTxt::build_full() );
		}
		if ( 'sitemap' === $file && Settings::enabled( 'markdown_sitemap' ) ) {
			Response::markdown( Sitemap::build() );
		}
		if ( 'license' === $file && License::enabled() ) {
			Response::document( License::xml(), License::MEDIA_TYPE );
		}
		if ( 'api-catalog' === $file && Settings::enabled( 'api_catalog' ) ) {
			Response::linkset( ApiCatalog::build(), ApiCatalog::url() );
		}
		if ( 'ai-catalog' === $file && Settings::enabled( 'mcp_server' ) ) {
			\AccessibleToAgents\Mcp\ServerCard::serve_ai_catalog();
		}
		if ( 'agent-card' === $file && \AccessibleToAgents\Agents\A2a::available() ) {
			\AccessibleToAgents\Agents\A2a::serve_card();
		}
		if ( 'a2a' === $file && \AccessibleToAgents\Agents\A2a::available() ) {
			\AccessibleToAgents\Agents\A2a::serve_endpoint();
		}
		if ( 'ard' === $file && \AccessibleToAgents\Discovery\Ard::enabled() ) {
			\AccessibleToAgents\Discovery\Ard::serve();
		}
		if ( 'poppy' === $file && Settings::enabled( 'poppy' ) ) {
			\AccessibleToAgents\Discovery\Poppy::serve();
		}
		if ( str_starts_with( $file, 'skill-' ) && Settings::enabled( 'agent_skills' ) ) {
			\AccessibleToAgents\Discovery\AgentSkills::serve( substr( $file, strlen( 'skill-' ) ) ); // "index", or a skill's name.
		}
		if ( 'search' === $file && Settings::enabled( 'agent_search' ) ) {
			\AccessibleToAgents\Search\AskEndpoint::serve( true );
		}
		if ( in_array( $file, array( 'ask', 'mcp', 'mcp-card', 'a2a' ), true ) ) {
			// The site has its own page at /ask, /mcp or /a2a: show that instead.
			$existing = self::post_from_path( 'mcp-card' === $file ? 'mcp' : $file );
			if ( $existing && 'mcp-card' !== $file ) {
				$wp->query_vars = 'page' === $existing->post_type
					? array( 'page_id' => $existing->ID )
					: array(
						'p'         => $existing->ID,
						'post_type' => $existing->post_type,
					);
				return;
			}
			if ( 'ask' === $file && Settings::enabled( 'agent_search' ) ) {
				\AccessibleToAgents\Search\AskEndpoint::serve();
			}
			if ( 'mcp' === $file && Settings::enabled( 'mcp_server' ) ) {
				( new \AccessibleToAgents\Mcp\Server() )->handle_current_request();
			}
			if ( 'mcp-card' === $file && Settings::enabled( 'mcp_server' ) && ! $existing ) {
				\AccessibleToAgents\Mcp\ServerCard::serve_card();
			}
		}
		if ( '' !== $path && Settings::enabled( 'markdown_slug_urls' ) ) {
			$this->serve_path( trim( $path, '/' ) );
		}

		// The feature is switched off: make WordPress return its normal 404.
		if ( $file || $path ) {
			$wp->query_vars = array( 'error' => '404' );
		}
	}

	/**
	 * Serve the Markdown for /some/path.md, or a 404.
	 *
	 * @param string $path Path without ".md".
	 */
	private function serve_path( string $path ): void {
		$post = self::post_from_path( $path );

		// /about.md is the business facts page, with the About page appended if there is one.
		if ( 'about' === $path && Settings::enabled( 'business_facts' ) ) {
			$markdown = BusinessFacts::markdown();
			if ( $post && Exclusions::is_allowed( $post ) ) {
				$markdown .= "\n" . ( new Renderer() )->render( $post );
			}
			Response::markdown( $markdown, $post ? get_permalink( $post ) : home_url( '/' ), $post );
		}

		if ( ! $post || ! Exclusions::is_allowed( $post ) ) {
			Response::not_found();
		}

		Response::markdown( ( new Renderer() )->render( $post ), get_permalink( $post ), $post );
	}

	/**
	 * Posts, pages and list pages (homepage, archives): serve Markdown for
	 * ?format=md or Accept: text/markdown, otherwise add discovery headers to
	 * the HTML response.
	 */
	public function handle_view(): void {
		if ( is_preview() ) {
			return;
		}
		if ( is_front_page() && Settings::enabled( 'api_catalog' ) ) {
			header( 'Link: <' . esc_url_raw( ApiCatalog::url() ) . '>; rel="api-catalog"', false );
		}

		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof WP_Post ) {
			if ( ! Exclusions::is_allowed( $post ) ) {
				return; // Excluded content always gets normal HTML.
			}
			if ( self::markdown_requested() ) {
				Response::markdown( ( new Renderer() )->render( $post ), get_permalink( $post ), $post );
			}
		} elseif ( Listing::is_supported() ) {
			if ( self::markdown_requested() ) {
				Response::markdown( Listing::markdown(), remove_query_arg( 'format', get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ), false ) ) );
			}
		} else {
			return; // Search results, 404s...: HTML only.
		}

		// HTML response. If the same URL can also return Markdown, caches must know.
		if ( Settings::enabled( 'markdown_accept' ) ) {
			header( 'Vary: Accept', false );
		}
		$markdown_url = self::current_markdown_url();
		if ( $markdown_url && Settings::enabled( 'alternate_links' ) ) {
			header( 'Link: <' . esc_url_raw( $markdown_url ) . '>; rel="alternate"; type="text/markdown"', false );
		}
	}

	/** <link rel="alternate" type="text/markdown"> in the page head. */
	public function head_link(): void {
		if ( ! Settings::enabled( 'alternate_links' ) ) {
			return;
		}
		$url = self::current_markdown_url();
		if ( $url ) {
			printf( '<link rel="alternate" type="text/markdown" title="%s" href="%s">' . "\n", esc_attr__( 'Markdown', 'dtd-accessible-to-agents' ), esc_url( $url ) );
		}
	}

	/** Markdown URL of the page being viewed, or null if it has none. */
	private static function current_markdown_url(): ?string {
		if ( is_preview() ) {
			return null;
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			return $post instanceof WP_Post && Exclusions::is_allowed( $post ) ? self::markdown_url( $post ) : null;
		}
		return Listing::is_supported() ? Listing::markdown_url() : null;
	}

	/**
	 * The best Markdown URL for a post: /slug.md when possible, else ?format=md.
	 *
	 * @param WP_Post $post Post.
	 * @return string|null Null when no Markdown URL is switched on.
	 */
	public static function markdown_url( WP_Post $post ): ?string {
		$permalink = (string) get_permalink( $post );
		$pretty    = (bool) get_option( 'permalink_structure' );

		if ( $pretty && Settings::enabled( 'markdown_slug_urls' ) && ! str_contains( $permalink, '?' ) ) {
			if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
				return home_url( '/index.md' );
			}
			return untrailingslashit( $permalink ) . '.md';
		}

		if ( Settings::enabled( 'markdown_query_fallback' ) ) {
			return add_query_arg( 'format', 'md', $permalink );
		}

		return null;
	}

	/**
	 * Find the post for a URL path such as "about" or "services/web-design".
	 *
	 * @param string $path Path without leading/trailing slashes or ".md".
	 */
	public static function post_from_path( string $path ): ?WP_Post {
		if ( 'index' === $path ) {
			$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			return $front ? get_post( $front ) : null;
		}
		$url     = home_url( user_trailingslashit( $path ) );
		$post_id = url_to_postid( $url );
		if ( $post_id ) {
			return get_post( $post_id );
		}

		// url_to_postid() only knows WordPress's own rewrite rules. Some plugins give a
		// post type custom URLs (e.g. landing pages at the site root with no type slug),
		// so also look the path up in each included type and keep it only if that
		// post's real permalink is the URL that was asked for.
		foreach ( Settings::get( 'post_types' ) as $post_type ) {
			$post = get_page_by_path( $path, OBJECT, $post_type );
			if ( $post && untrailingslashit( get_permalink( $post ) ) === untrailingslashit( $url ) ) {
				return $post;
			}
		}
		return null;
	}

	/** Did this request ask for Markdown via ?format=md or the Accept header? */
	public static function markdown_requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only format switch.
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		if ( 'md' === $format && Settings::enabled( 'markdown_query_fallback' ) ) {
			return true;
		}

		if ( Settings::enabled( 'markdown_accept' ) ) {
			$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
			return self::accept_prefers_markdown( $accept );
		}

		return false;
	}

	/**
	 * Does an Accept header ask for Markdown at least as much as HTML?
	 *
	 * "text/markdown"                     → yes
	 * "text/markdown, text/html;q=0.9"    → yes
	 * "text/html, text/markdown;q=0.5"    → no (prefers HTML)
	 * "text/html,application/xhtml+xml"   → no (a normal browser)
	 *
	 * @param string $accept Accept header value.
	 */
	public static function accept_prefers_markdown( string $accept ): bool {
		$quality = array();
		foreach ( explode( ',', strtolower( $accept ) ) as $part ) {
			$pieces = array_map( 'trim', explode( ';', $part ) );
			$type   = array_shift( $pieces );
			$q      = 1.0;
			foreach ( $pieces as $param ) {
				if ( str_starts_with( $param, 'q=' ) ) {
					$q = (float) substr( $param, 2 );
				}
			}
			$quality[ $type ] = $q;
		}

		$markdown = $quality['text/markdown'] ?? 0.0;
		$html     = $quality['text/html'] ?? 0.0;

		return $markdown > 0 && $markdown >= $html;
	}
}
