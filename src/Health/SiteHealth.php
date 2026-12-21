<?php
/**
 * Tools → Site Health checks for problems that silently break agent access.
 *
 * Tests that make HTTP requests to the site run "async" (Site Health calls
 * our REST route) so they don't slow down the Site Health page.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Health;

use AccessibleToAgents\Admin\SettingsPage;
use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Discovery\ContentIndex;
use AccessibleToAgents\Policy\CrawlerManager;
use AccessibleToAgents\Settings\Settings;
use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class SiteHealth {

	/** Async tests: name => [label, method]. Each is also reachable at /wp-json/accessible-to-agents/v1/health/<name>. */
	private const ASYNC_TESTS = array(
		'md_reachable' => 'test_md_reachable',
		'vary_cache'   => 'test_vary_cache',
		'cloudflare'   => 'test_cloudflare',
		'llms_txt'     => 'test_llms_txt',
		'robots_txt'   => 'test_robots_txt',
		'api_catalog'  => 'test_api_catalog',
		'agent_accessibility' => 'test_agent_accessibility',
	);

	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( 'admin_post_accessible_to_agents_flush_rewrites', array( $this, 'handle_flush' ) );
	}

	/**
	 * Add our tests to Site Health.
	 *
	 * @param array $tests Tests.
	 */
	public function add_tests( array $tests ): array {
		if ( ! Settings::enabled( 'site_health' ) ) {
			return $tests;
		}

		$tests['direct']['accessible_to_agents_rewrite_rules'] = array(
			'label' => __( 'Accessible to Agents URLs are registered', 'dtd-accessible-to-agents' ),
			'test'  => array( $this, 'test_rewrite_rules' ),
		);

		foreach ( self::ASYNC_TESTS as $name => $method ) {
			$tests['async'][ 'accessible_to_agents_' . $name ] = array(
				'label'             => __( 'Accessible to Agents check', 'dtd-accessible-to-agents' ),
				'test'              => rest_url( 'accessible-to-agents/v1/health/' . $name ),
				'has_rest'          => true,
				'async_direct_test' => array( $this, $method ),
			);
		}
		return $tests;
	}

	public function register_route(): void {
		register_rest_route(
			'accessible-to-agents/v1',
			'/health/(?P<test>[a-z_]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'run_rest_test' ),
				'permission_callback' => static fn() => current_user_can( 'view_site_health_checks' ),
			)
		);
	}

	/**
	 * Run one async test for the REST route.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function run_rest_test( WP_REST_Request $request ): array {
		$method = self::ASYNC_TESTS[ $request['test'] ] ?? null;
		if ( ! $method ) {
			return $this->result( 'unknown', 'recommended', __( 'Unknown test', 'dtd-accessible-to-agents' ), '' );
		}
		return $this->$method();
	}

	/** "Flush rewrite rules" button on the rewrite test. */
	public function handle_flush(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( 'accessible_to_agents_flush_rewrites' );
		Router::add_rewrite_rules();
		flush_rewrite_rules();
		wp_safe_redirect( admin_url( 'site-health.php' ) );
		exit;
	}

	// ------------------------------------------------------------------
	// Tests
	// ------------------------------------------------------------------

	/** Are our rewrite rules in the saved rules? */
	public function test_rewrite_rules(): array {
		$rules   = (array) get_option( 'rewrite_rules', array() );
		$missing = ! isset( $rules['^llms\.txt$'], $rules['^(.+?)\.md$'] );

		if ( ! get_option( 'permalink_structure' ) ) {
			return $this->result(
				'rewrite_rules',
				'recommended',
				__( 'Plain permalinks: .md URLs and llms.txt are unavailable', 'dtd-accessible-to-agents' ),
				__( 'Your site uses plain permalinks, so /page.md, /llms.txt and /sitemap.md cannot work. Agents can still use ?format=md and the Accept header. Choose any other permalink structure under Settings → Permalinks to enable them.', 'dtd-accessible-to-agents' )
			);
		}

		if ( $missing ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=accessible_to_agents_flush_rewrites' ), 'accessible_to_agents_flush_rewrites' );
			return $this->result(
				'rewrite_rules',
				'critical',
				__( 'Accessible to Agents URLs are not registered', 'dtd-accessible-to-agents' ),
				__( 'The rewrite rules for /page.md, /llms.txt and /sitemap.md are missing, so those URLs return 404. This usually happens after a migration or when another plugin rebuilds the rules.', 'dtd-accessible-to-agents' ),
				sprintf( '<a class="button" href="%s">%s</a>', esc_url( $url ), esc_html__( 'Flush rewrite rules', 'dtd-accessible-to-agents' ) )
			);
		}

		return $this->result( 'rewrite_rules', 'good', __( 'Accessible to Agents URLs are registered', 'dtd-accessible-to-agents' ), __( 'The rewrite rules for .md URLs, llms.txt and sitemap.md are in place.', 'dtd-accessible-to-agents' ) );
	}

	/**
	 * Does /page.md reach WordPress? A common nginx config serves unknown
	 * file extensions as static files and returns 404 before WordPress runs.
	 */
	public function test_md_reachable(): array {
		$post = $this->sample_post();
		if ( ! Settings::enabled( 'markdown_slug_urls' ) || ! $post || ! get_option( 'permalink_structure' ) ) {
			return $this->result( 'md_reachable', 'good', __( '.md URLs: nothing to check', 'dtd-accessible-to-agents' ), __( '.md URLs are switched off, or there is no published content to test with yet.', 'dtd-accessible-to-agents' ) );
		}

		$url      = (string) Router::markdown_url( $post );
		$response = $this->fetch( $url );

		if ( is_wp_error( $response ) ) {
			return $this->loopback_failed( 'md_reachable', $response->get_error_message() );
		}
		if ( 200 === $response['code'] && 'md' === $response['marker'] ) {
			/* translators: %s: URL */
			return $this->result( 'md_reachable', 'good', __( '.md URLs are reachable', 'dtd-accessible-to-agents' ), sprintf( __( 'Fetched %s and received Markdown.', 'dtd-accessible-to-agents' ), '<code>' . esc_html( $url ) . '</code>' ) );
		}

		$description = sprintf(
			/* translators: 1: URL, 2: HTTP status code */
			__( 'Requesting %1$s returned HTTP %2$d without reaching WordPress. Your web server is probably treating .md as a static file.', 'dtd-accessible-to-agents' ),
			'<code>' . esc_html( $url ) . '</code>',
			(int) $response['code']
		);
		$description .= '</p><p>' . __( 'For nginx, add this inside your server block, before other location rules:', 'dtd-accessible-to-agents' ) . '</p>';
		$description .= '<pre>location ~ \.md$ {' . "\n" . '    try_files $uri /index.php?$args;' . "\n" . '}</pre><p>';
		$description .= __( 'Until then agents can still use ?format=md and the Accept header.', 'dtd-accessible-to-agents' );

		return $this->result( 'md_reachable', 'critical', __( '.md URLs are blocked by the web server', 'dtd-accessible-to-agents' ), $description );
	}

	/**
	 * Does a page cache mix up HTML and Markdown? Fetch HTML, then Markdown,
	 * then HTML again from the same URL and check each answer.
	 */
	public function test_vary_cache(): array {
		$post = $this->sample_post();
		if ( ! Settings::enabled( 'markdown_accept' ) || ! $post ) {
			return $this->result( 'vary_cache', 'good', __( 'Accept header negotiation: nothing to check', 'dtd-accessible-to-agents' ), __( 'Markdown via the Accept header is switched off, or there is no published content to test with yet.', 'dtd-accessible-to-agents' ) );
		}

		$url    = (string) get_permalink( $post );
		$html_1 = $this->fetch( $url, 'text/html' );
		$md     = $this->fetch( $url, 'text/markdown' );
		$html_2 = $this->fetch( $url, 'text/html' );

		foreach ( array( $html_1, $md, $html_2 ) as $response ) {
			if ( is_wp_error( $response ) ) {
				return $this->loopback_failed( 'vary_cache', $response->get_error_message() );
			}
		}

		if ( $this->is_markdown( $html_2 ) ) {
			return $this->result(
				'vary_cache',
				'critical',
				__( 'Your page cache is serving Markdown to browsers', 'dtd-accessible-to-agents' ),
				__( 'After an agent requested Markdown, a normal browser request for the same URL also got Markdown. Your page cache or CDN ignores the "Vary: Accept" header. Configure it to vary on Accept (or bypass the cache when Accept contains text/markdown), or switch off "Markdown via Accept header" and rely on .md URLs.', 'dtd-accessible-to-agents' )
			);
		}

		if ( ! $this->is_markdown( $md ) ) {
			return $this->result(
				'vary_cache',
				'recommended',
				__( 'Agents asking for Markdown get cached HTML', 'dtd-accessible-to-agents' ),
				__( 'A request with "Accept: text/markdown" returned HTML. A page cache or CDN is probably answering before WordPress runs and ignores the "Vary: Accept" header. Agents can still use .md URLs; to fix negotiation, make the cache vary on Accept.', 'dtd-accessible-to-agents' )
			);
		}

		return $this->result( 'vary_cache', 'good', __( 'HTML and Markdown are cached separately', 'dtd-accessible-to-agents' ), __( 'The same URL returned HTML to browsers and Markdown to agents, in both orders.', 'dtd-accessible-to-agents' ) );
	}

	/** Is Cloudflare's own "Markdown for Agents" converting pages before they reach us? */
	public function test_cloudflare(): array {
		$post     = $this->sample_post();
		$url      = $post ? (string) get_permalink( $post ) : home_url( '/' );
		$response = $this->fetch( $url, 'text/markdown' );

		if ( is_wp_error( $response ) ) {
			return $this->loopback_failed( 'cloudflare', $response->get_error_message() );
		}

		$headers = $response['headers'];
		$behind  = ! empty( $headers['cf-ray'] ) || false !== stripos( (string) ( $headers['server'] ?? '' ), 'cloudflare' );

		if ( ! $behind ) {
			return $this->result( 'cloudflare', 'good', __( 'No Cloudflare Markdown conversion detected', 'dtd-accessible-to-agents' ), __( 'Your site does not appear to be behind Cloudflare, so nothing else is converting pages to Markdown.', 'dtd-accessible-to-agents' ) );
		}

		if ( $this->is_markdown( $response ) && 'md' !== $response['marker'] ) {
			return $this->result(
				'cloudflare',
				'recommended',
				__( 'Cloudflare Markdown for Agents is active', 'dtd-accessible-to-agents' ),
				__( 'Cloudflare is converting your pages to Markdown itself, so agents get Cloudflare’s version instead of Accessible to Agents’s. That version ignores your exclusions, summaries, key facts and redaction rules. Turn off "Markdown for Agents" in the Cloudflare dashboard, or switch off "Markdown via Accept header" here.', 'dtd-accessible-to-agents' )
			);
		}

		return $this->result( 'cloudflare', 'good', __( 'Behind Cloudflare, Accessible to Agents serves the Markdown', 'dtd-accessible-to-agents' ), __( 'Your site is behind Cloudflare and Markdown requests reach Accessible to Agents. Leave Cloudflare’s "Markdown for Agents" switched off to keep it that way.', 'dtd-accessible-to-agents' ) );
	}

	/** Is /llms.txt ours, or is a physical file / SEO plugin serving another one? */
	public function test_llms_txt(): array {
		if ( ! Settings::enabled( 'llms_txt' ) ) {
			return $this->result( 'llms_txt', 'good', __( 'llms.txt: nothing to check', 'dtd-accessible-to-agents' ), __( 'llms.txt is switched off in Accessible to Agents.', 'dtd-accessible-to-agents' ) );
		}

		$conflicts = array_values( \AccessibleToAgents\Discovery\LlmsConflict::conflicts() );

		// Finally, check who actually answers.
		$response = $this->fetch( home_url( '/llms.txt' ) );
		if ( ! is_wp_error( $response ) && 'txt' !== $response['marker'] && ! $conflicts ) {
			/* translators: %d: HTTP status code */
			$conflicts[] = sprintf( __( '/llms.txt returned HTTP %d but was not generated by Accessible to Agents. Another plugin or the web server is answering first.', 'dtd-accessible-to-agents' ), (int) $response['code'] );
		}

		if ( $conflicts ) {
			$conflicts[] = __( 'Fix it with one click under Accessible to Agents → Settings → Discovery.', 'dtd-accessible-to-agents' );
			return $this->result( 'llms_txt', 'recommended', __( 'Another llms.txt is in the way', 'dtd-accessible-to-agents' ), implode( '</p><p>', array_map( 'esc_html', $conflicts ) ) );
		}
		return $this->result( 'llms_txt', 'good', __( 'llms.txt is served by Accessible to Agents', 'dtd-accessible-to-agents' ), __( 'No physical llms.txt file or SEO plugin conflict found.', 'dtd-accessible-to-agents' ) );
	}

	/** Does robots.txt reach WordPress, so the crawler rules and Content-Signal appear? */
	public function test_robots_txt(): array {
		if ( ! Settings::enabled( 'crawler_manager' ) && ! Settings::enabled( 'content_signal' ) ) {
			return $this->result( 'robots_txt', 'good', __( 'robots.txt: nothing to check', 'dtd-accessible-to-agents' ), __( 'The AI crawler manager and Content-Signal are switched off.', 'dtd-accessible-to-agents' ) );
		}
		if ( ! get_option( 'blog_public' ) ) {
			return $this->result( 'robots_txt', 'recommended', __( 'Search engines are discouraged', 'dtd-accessible-to-agents' ), __( '"Discourage search engines" is on (Settings → Reading), so robots.txt blocks every crawler and the AI crawler rules are not added.', 'dtd-accessible-to-agents' ) );
		}
		if ( '' !== \AccessibleToAgents\Policy\RobotsFile::path() && ! \AccessibleToAgents\Policy\RobotsFile::has_block() ) {
			return $this->result( 'robots_txt', 'critical', __( 'A robots.txt file hides the AI crawler rules', 'dtd-accessible-to-agents' ), __( 'Your site has a robots.txt file on the server, which the web server sends instead of WordPress\'s robots.txt, so the AI crawler rules are not published. Use "Add our rules to robots.txt" in the notice at the top of the admin area to add them to the file.', 'dtd-accessible-to-agents' ) );
		}
		// A file with our block in it is checked below like WordPress's own robots.txt.

		$response = $this->fetch( home_url( '/robots.txt' ) );
		if ( is_wp_error( $response ) ) {
			return $this->loopback_failed( 'robots_txt', $response->get_error_message() );
		}

		$expected = Settings::enabled( 'crawler_manager' ) ? CrawlerManager::MARKER : 'Content-Signal:';
		if ( 200 === $response['code'] && str_contains( $response['body'], $expected ) ) {
			return $this->result( 'robots_txt', 'good', __( 'AI crawler rules are published in robots.txt', 'dtd-accessible-to-agents' ), __( 'robots.txt is generated by WordPress and includes the Accessible to Agents rules.', 'dtd-accessible-to-agents' ) );
		}

		if ( 404 === $response['code'] ) {
			$description  = __( '/robots.txt returns 404: the web server is not passing it to WordPress. For nginx, make sure the robots.txt location falls back to WordPress:', 'dtd-accessible-to-agents' );
			$description .= '</p><pre>location = /robots.txt {' . "\n" . '    try_files $uri /index.php?$args;' . "\n" . '}</pre><p>';
			return $this->result( 'robots_txt', 'critical', __( 'robots.txt does not reach WordPress', 'dtd-accessible-to-agents' ), $description );
		}

		return $this->result( 'robots_txt', 'recommended', __( 'robots.txt does not include the AI crawler rules', 'dtd-accessible-to-agents' ), __( 'robots.txt loads, but without the Accessible to Agents rules. Another plugin may be replacing it.', 'dtd-accessible-to-agents' ) );
	}

	/**
	 * Do the addresses agents look for (/.well-known/…, /a2a) reach WordPress?
	 * Many servers block every path starting with a dot. AgentAddresses does
	 * the checking and writes the advice (also used on the Discovery tab).
	 */
	public function test_api_catalog(): array {
		if ( ! AgentAddresses::addresses() ) {
			return $this->result( 'api_catalog', 'good', __( 'Agent addresses: nothing to check', 'dtd-accessible-to-agents' ), __( 'The features that publish files in /.well-known/ are switched off.', 'dtd-accessible-to-agents' ) );
		}
		$run = AgentAddresses::run();
		if ( '' !== $run['error'] ) {
			return $this->loopback_failed( 'api_catalog', $run['error'] );
		}
		if ( AgentAddresses::all_ok( $run ) ) {
			return $this->result( 'api_catalog', 'good', __( 'Agents can reach the addresses they look for', 'dtd-accessible-to-agents' ), esc_html( implode( ', ', array_keys( $run['results'] ) ) ) );
		}
		return $this->result( 'api_catalog', 'recommended', __( 'Some addresses agents look for do not reach WordPress', 'dtd-accessible-to-agents' ), '</p>' . AgentAddresses::advice( $run ) . '<p>' );
	}

	/**
	 * Agent accessibility: audit the homepage and a sample page as served
	 * (theme included) for problems that stop agents understanding them.
	 */
	public function test_agent_accessibility(): array {
		if ( ! Settings::enabled( 'accessibility_checks' ) ) {
			return $this->result( 'agent_accessibility', 'good', __( 'Agent accessibility: nothing to check', 'dtd-accessible-to-agents' ), __( 'Agent accessibility checks are switched off.', 'dtd-accessible-to-agents' ) );
		}

		$pages = array( __( 'Homepage', 'dtd-accessible-to-agents' ) => home_url( '/' ) );
		$post  = $this->sample_post();
		if ( $post && get_permalink( $post ) !== home_url( '/' ) ) {
			$pages[ get_the_title( $post ) ] = get_permalink( $post );
		}

		$report = '';
		$issues = 0;
		foreach ( $pages as $name => $url ) {
			$findings = AccessibilityAudit::audit_url( $url );
			if ( is_wp_error( $findings ) ) {
				return $this->loopback_failed( 'agent_accessibility', $findings->get_error_message() );
			}
			if ( ! $findings ) {
				continue;
			}
			$issues += count( $findings );
			$report .= '<h4>' . esc_html( $name ) . '</h4><ul>';
			foreach ( $findings as $finding ) {
				$report .= '<li><strong>' . esc_html( $finding['label'] ) . '</strong> (' . (int) $finding['count'] . ') ' . esc_html( $finding['fix'] );
				if ( $finding['examples'] ) {
					$report .= ' <em>' . esc_html( implode( ' · ', $finding['examples'] ) ) . '</em>';
				}
				$report .= '</li>';
			}
			$report .= '</ul>';
		}

		if ( ! $issues ) {
			return $this->result( 'agent_accessibility', 'good', __( 'Your pages are accessible to agents', 'dtd-accessible-to-agents' ), __( 'The homepage and a sample page have alt text, a clear heading structure, descriptive links and labelled buttons and fields.', 'dtd-accessible-to-agents' ) );
		}
		$intro = __( 'AI agents read pages much like screen readers do. These problems make your pages harder for both to understand or use. Use the editor’s "See what agents see" preview to check single pages.', 'dtd-accessible-to-agents' );
		return $this->result( 'agent_accessibility', 'recommended', __( 'Some pages are hard for agents to understand', 'dtd-accessible-to-agents' ), esc_html( $intro ) . '</p>' . $report . '<p>' );
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	/** A published, non-excluded post to test with. */
	private function sample_post(): ?WP_Post {
		foreach ( array_keys( ContentIndex::post_types() ) as $type ) {
			$posts = ContentIndex::posts( $type, 1 );
			if ( $posts ) {
				return $posts[0];
			}
		}
		return null;
	}

	/**
	 * GET a URL on this site.
	 *
	 * @param string $url    URL.
	 * @param string $accept Accept header.
	 * @return array|\WP_Error { code, headers, body, marker, type }
	 */
	private function fetch( string $url, string $accept = '*/*' ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array(
					'Accept'                                       => $accept,
					\AccessibleToAgents\Markdown\FullPage::CHECK_HEADER => '1',
				),
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$headers = wp_remote_retrieve_headers( $response );
		$headers = is_object( $headers ) ? $headers->getAll() : (array) $headers;
		$headers = array_change_key_case( array_map( static fn( $value ) => is_array( $value ) ? implode( ', ', $value ) : (string) $value, $headers ) );

		return array(
			'code'    => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $headers,
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'marker'  => $headers['x-accessible-to-agents'] ?? '',
			'type'    => $headers['content-type'] ?? '',
		);
	}

	private function is_markdown( array $response ): bool {
		return str_starts_with( strtolower( $response['type'] ), 'text/markdown' );
	}

	private function loopback_failed( string $test, string $error ): array {
		$checks = array(
			'md_reachable'        => __( '.md URLs', 'dtd-accessible-to-agents' ),
			'vary_cache'          => __( 'page cache and Markdown', 'dtd-accessible-to-agents' ),
			'cloudflare'          => __( 'Cloudflare Markdown for Agents', 'dtd-accessible-to-agents' ),
			'llms_txt'            => __( 'llms.txt', 'dtd-accessible-to-agents' ),
			'robots_txt'          => __( 'robots.txt', 'dtd-accessible-to-agents' ),
			'api_catalog'         => __( 'agent addresses', 'dtd-accessible-to-agents' ),
			'agent_accessibility' => __( 'agent accessibility', 'dtd-accessible-to-agents' ),
		);
		$description = sprintf(
			/* translators: %s: error message */
			__( 'The site could not request its own pages (a "loopback request"), so this check was skipped. Error: %s', 'dtd-accessible-to-agents' ),
			esc_html( $error )
		);
		if ( str_contains( $error, 'timed out' ) ) {
			$description .= '</p><p>' . esc_html__( 'A timeout here usually means the server is busy or has few PHP workers (common on staging sites and small hosting plans), or a firewall slows requests from the server to itself. If WordPress\'s own "loopback request" check also fails, ask your host about it. Running Site Health again often succeeds.', 'dtd-accessible-to-agents' );
		}
		return $this->result(
			$test,
			'recommended',
			/* translators: %s: name of the check, e.g. "llms.txt" */
			sprintf( __( 'Accessible to Agents could not check %s', 'dtd-accessible-to-agents' ), $checks[ $test ] ?? $test ),
			$description
		);
	}

	/**
	 * A Site Health result array.
	 *
	 * @param string $test        Test name.
	 * @param string $status      good | recommended | critical.
	 * @param string $label       Heading.
	 * @param string $description HTML description (without outer <p>).
	 * @param string $actions     HTML actions.
	 */
	private function result( string $test, string $status, string $label, string $description, string $actions = '' ): array {
		if ( 'good' !== $status && '' === $actions ) {
			$actions = sprintf( '<a href="%s">%s</a>', esc_url( SettingsPage::url() ), esc_html__( 'Accessible to Agents settings', 'dtd-accessible-to-agents' ) );
		}
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'AI agents', 'dtd-accessible-to-agents' ),
				'color' => 'blue',
			),
			'description' => '<p>' . wp_kses_post( $description ) . '</p>',
			'actions'     => $actions,
			'test'        => 'accessible_to_agents_' . $test,
		);
	}
}
