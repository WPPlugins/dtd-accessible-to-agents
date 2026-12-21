<?php
/**
 * Checks that the addresses agents look for (/.well-known/…, /a2a) really
 * reach WordPress, and when they don't, says why and how to fix it: for the
 * site's own web server, or as a message to send to the host.
 *
 * Used by Site Health and by the "Check agent addresses" button on the
 * Discovery tab.
 *
 * The usual problem: many servers block every path that starts with a dot
 * (to hide files like .env and .git), and /.well-known/ starts with one.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Health;

use AccessibleToAgents\Agents\A2a;
use AccessibleToAgents\Discovery\AgentSkills;
use AccessibleToAgents\Discovery\ApiCatalog;
use AccessibleToAgents\Discovery\Ard;
use AccessibleToAgents\Discovery\Poppy;
use AccessibleToAgents\Markdown\FullPage;
use AccessibleToAgents\Mcp\ServerCard;
use AccessibleToAgents\Search\AskEndpoint;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class AgentAddresses {

	/** The nginx rule that fixes it. */
	public const NGINX_RULE = "location ^~ /.well-known/ {\n    try_files \$uri /index.php?\$args;\n}";

	/**
	 * The addresses to check: path => URL to request. Only features that are on.
	 *
	 * @return array<string, string>
	 */
	public static function addresses(): array {
		$addresses = array();
		if ( Settings::enabled( 'api_catalog' ) ) {
			$addresses['/.well-known/api-catalog'] = ApiCatalog::url();
		}
		$search = AskEndpoint::well_known_url();
		if ( Settings::enabled( 'agent_search' ) && $search ) {
			$addresses['/.well-known/search'] = $search . '?q=test';
		}
		if ( Settings::enabled( 'mcp_server' ) ) {
			$addresses['/.well-known/ai-catalog.json'] = ServerCard::ai_catalog_url();
		}
		if ( A2a::available() ) {
			$addresses['/.well-known/agent-card.json'] = A2a::card_url();
			$addresses['/a2a']                         = A2a::url();
		}
		if ( Settings::enabled( 'agent_skills' ) && get_option( 'permalink_structure' ) ) {
			$addresses['/.well-known/agent-skills/index.json'] = AgentSkills::index_url();
		}
		if ( Ard::enabled() ) {
			$addresses['/.well-known/ard.json'] = Ard::url();
		}
		if ( Settings::enabled( 'poppy' ) && get_option( 'permalink_structure' ) ) {
			$addresses['/.well-known/poppy.json'] = Poppy::url();
		}
		return $addresses;
	}

	/**
	 * Request each address from the site itself.
	 *
	 * @return array{results: array<string, array{url: string, code: int, ok: bool, problem: string}>, error: string}
	 *         "problem" is one of: "", "blocked", "not_wordpress", "file", "other_answer", "cloudflare", "error".
	 *         "error" is set when the site couldn't request itself at all.
	 */
	public static function run(): array {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$root    = trailingslashit( get_home_path() ); // Where the site's address points.
		$results = array();
		foreach ( self::addresses() as $path => $url ) {
			if ( file_exists( $root . ltrim( $path, '/' ) ) ) {
				$results[ $path ] = self::row( $url, 200, 'file' );
				continue;
			}
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
					'headers'     => array( FullPage::CHECK_HEADER => '1' ),
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
				)
			);
			if ( is_wp_error( $response ) ) {
				return array(
					'results' => $results,
					'error'   => $response->get_error_message(),
				);
			}
			$code    = (int) wp_remote_retrieve_response_code( $response );
			$ours    = '' !== (string) wp_remote_retrieve_header( $response, 'x-accessible-to-agents' );
			$problem = '';
			if ( '/a2a' === $path ) {
				$ours = $ours && 405 === $code; // A GET to /a2a gets our "use POST" answer.
				$code = $ours ? 200 : $code;
			}
			if ( ! $ours || 200 !== $code ) {
				$problem = self::diagnose( $path, $code, $response );
			}
			$results[ $path ] = self::row( $url, $code, $problem );
		}
		return array(
			'results' => $results,
			'error'   => '',
		);
	}

	/**
	 * Why an address didn't reach the plugin.
	 *
	 * @param string $path     Path.
	 * @param int    $code     HTTP status.
	 * @param array  $response wp_remote_get() response.
	 */
	private static function diagnose( string $path, int $code, array $response ): string {
		$server = strtolower( (string) wp_remote_retrieve_header( $response, 'server' ) );
		if ( '/.well-known/search' === $path && 200 === $code && str_contains( $server, 'cloudflare' ) ) {
			return 'cloudflare'; // Cloudflare's own Search for Agents answers this address.
		}
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return 'blocked';
		}
		if ( 404 === $code || 405 === $code ) {
			return 'not_wordpress';
		}
		if ( $code >= 500 || 0 === $code ) {
			return 'error';
		}
		return 'other_answer'; // 200 from something else, or a redirect.
	}

	private static function row( string $url, int $code, string $problem ): array {
		return array(
			'url'     => $url,
			'code'    => $code,
			'ok'      => '' === $problem || 'cloudflare' === $problem,
			'problem' => $problem,
		);
	}

	/** Does every address work? */
	public static function all_ok( array $run ): bool {
		return '' === $run['error'] && ! array_filter( $run['results'], static fn( $row ) => ! $row['ok'] );
	}

	/**
	 * What's wrong and how to fix it, as HTML (already escaped).
	 *
	 * @param array $run Result of run().
	 */
	public static function advice( array $run ): string {
		$failing = array_filter( $run['results'], static fn( $row ) => ! $row['ok'] );
		$html    = '';

		$by_problem = array();
		foreach ( $failing as $path => $row ) {
			$by_problem[ $row['problem'] ][] = $path . ' (' . ( $row['code'] ? 'HTTP ' . $row['code'] : __( 'no answer', 'dtd-accessible-to-agents' ) ) . ')';
		}

		if ( isset( $by_problem['file'] ) ) {
			/* translators: %s: list of paths */
			$html .= '<p>' . esc_html( sprintf( __( 'A real file in your WordPress folder is in the way: %s. The web server sends that file instead of asking WordPress. Delete it (or switch the feature off here, if you made that file on purpose).', 'dtd-accessible-to-agents' ), implode( ', ', $by_problem['file'] ) ) ) . '</p>';
		}
		if ( isset( $by_problem['other_answer'] ) ) {
			/* translators: %s: list of paths */
			$html .= '<p>' . esc_html( sprintf( __( 'Something other than this plugin answers: %s. Usually a caching or security plugin, a redirect rule, or your CDN. Clear caches, and check for rules that redirect or rewrite these addresses.', 'dtd-accessible-to-agents' ), implode( ', ', $by_problem['other_answer'] ) ) ) . '</p>';
		}
		if ( isset( $by_problem['error'] ) ) {
			/* translators: %s: list of paths */
			$html .= '<p>' . esc_html( sprintf( __( 'The server had an error: %s. Your PHP error log will say why.', 'dtd-accessible-to-agents' ), implode( ', ', $by_problem['error'] ) ) ) . '</p>';
		}

		$server_problems = array_merge( $by_problem['blocked'] ?? array(), $by_problem['not_wordpress'] ?? array() );
		if ( $server_problems ) {
			$html .= self::server_advice( $server_problems, isset( $by_problem['blocked'] ) );
		}
		return $html;
	}

	/**
	 * Advice for the usual case: the web server stops these addresses before
	 * WordPress sees them. Steps for the server the site runs on, and a
	 * message to send to the host.
	 *
	 * @param string[] $paths   Failing paths with their status codes.
	 * @param bool     $blocked Whether any was refused (401/403) rather than not found.
	 */
	private static function server_advice( array $paths, bool $blocked ): string {
		$host   = self::host();
		$server = self::server();

		$html = '<p>' . esc_html(
			sprintf(
				$blocked
					/* translators: %s: list of paths with status codes */
					? __( 'Your web server refuses these addresses before WordPress sees them: %s. Servers often block every path that starts with a dot (to hide files such as .env and .git), and /.well-known/ starts with one.', 'dtd-accessible-to-agents' )
					/* translators: %s: list of paths */
					: __( 'Your web server doesn\'t pass these addresses to WordPress: %s. Its rules treat them as files that don\'t exist, often because they start with a dot.', 'dtd-accessible-to-agents' ),
				implode( ', ', $paths )
			)
		) . '</p>';
		$html .= '<p>' . esc_html__( 'The fix: let /.well-known/ through to WordPress, the same way normal pages are, while still serving real files there first (such as the files that renew your SSL certificate).', 'dtd-accessible-to-agents' ) . '</p>';

		if ( $host ) {
			/* translators: %s: hosting company name */
			$html .= '<p><strong>' . esc_html( sprintf( __( 'Your site is hosted by %s, which manages the web server for you.', 'dtd-accessible-to-agents' ), $host ) ) . '</strong> ' . esc_html__( 'Send their support team the message below.', 'dtd-accessible-to-agents' ) . '</p>';
		} elseif ( 'nginx' === $server ) {
			$html .= '<p><strong>' . esc_html__( 'Your server runs nginx.', 'dtd-accessible-to-agents' ) . '</strong> ' . esc_html__( 'Add this to the site\'s server block, then reload nginx (test first with: nginx -t). "^~" makes it win over rules that block dot paths, wherever it sits:', 'dtd-accessible-to-agents' ) . '</p>';
			$html .= '<pre>' . esc_html( self::NGINX_RULE ) . '</pre>';
			$html .= '<p>' . esc_html__( 'If you can\'t edit the server configuration, send your host the message below.', 'dtd-accessible-to-agents' ) . '</p>';
		} elseif ( in_array( $server, array( 'apache', 'litespeed' ), true ) ) {
			$html .= '<p><strong>' . esc_html( 'litespeed' === $server ? __( 'Your server runs LiteSpeed, which reads Apache\'s .htaccess rules.', 'dtd-accessible-to-agents' ) : __( 'Your server runs Apache.', 'dtd-accessible-to-agents' ) ) . '</strong> ' . esc_html__( 'Look in the .htaccess file in your WordPress folder (and any security plugin\'s settings) for a rule that blocks paths starting with a dot, and change it to leave /.well-known/ alone. For example:', 'dtd-accessible-to-agents' ) . '</p>';
			$html .= '<pre>' . esc_html( "RewriteRule (^|/)\\. - [F]\n→ RewriteRule (^|/)\\.(?!well-known/) - [F]\n\nRedirectMatch 403 /\\..*$\n→ RedirectMatch 403 /\\.(?!well-known/).*$" ) . '</pre>';
			$html .= '<p>' . esc_html__( 'If there is no such rule in .htaccess, it is in the server\'s own configuration: send your host the message below.', 'dtd-accessible-to-agents' ) . '</p>';
		} else {
			$html .= '<p>' . esc_html__( 'Send your host the message below, or pass it to whoever looks after your server.', 'dtd-accessible-to-agents' ) . '</p>';
		}

		$html .= '<p><label for="accessible-to-agents-host-message"><strong>' . esc_html__( 'Message for your host', 'dtd-accessible-to-agents' ) . '</strong></label></p>';
		$html .= '<textarea id="accessible-to-agents-host-message" class="large-text" rows="9" readonly onclick="this.select()">' . esc_textarea( self::host_message( $paths ) ) . '</textarea>';
		$html .= '<p>' . esc_html__( 'This check runs from your own server. After fixing it, also check from outside, because a CDN or firewall (such as Cloudflare) can block these addresses for visitors too. In a terminal:', 'dtd-accessible-to-agents' ) . '</p>';
		$first = array_keys( self::addresses() )[0] ?? '/.well-known/api-catalog';
		$html .= '<pre>' . esc_html( 'curl -I ' . home_url( $first ) ) . '</pre>';
		return $html;
	}

	/**
	 * The message to send to the host, in plain text.
	 *
	 * @param string[] $paths Failing paths with their status codes.
	 */
	public static function host_message( array $paths ): string {
		$lines = array(
			__( 'Hello,', 'dtd-accessible-to-agents' ),
			'',
			/* translators: %s: site address */
			sprintf( __( 'On my WordPress site %s, these addresses need to reach WordPress (index.php), the same way normal pages do:', 'dtd-accessible-to-agents' ), home_url( '/' ) ),
			'',
		);
		foreach ( $paths as $path ) {
			$lines[] = '- ' . $path;
		}
		$lines[] = '';
		$lines[] = __( 'At the moment the web server answers them itself, before WordPress sees them, probably because of a rule that blocks paths starting with a dot. Could you let /.well-known/ through to WordPress, while still serving real files in /.well-known/ first (such as SSL certificate checks)? They are public, read-only files for AI agents, made by the Accessible to Agents plugin.', 'dtd-accessible-to-agents' );
		$lines[] = '';
		$lines[] = __( 'On nginx, this rule in the server block does it:', 'dtd-accessible-to-agents' );
		$lines[] = '';
		$lines[] = self::NGINX_RULE;
		$lines[] = '';
		$lines[] = __( 'Thank you!', 'dtd-accessible-to-agents' );
		return implode( "\n", $lines );
	}

	/** A managed host we can recognise, or "" (they manage the web server, so the fix is a support ticket). */
	public static function host(): string {
		$hosts = array(
			'WP Engine'                => defined( 'WPE_APIKEY' ) || class_exists( 'WpeCommon' ),
			'Kinsta'                   => defined( 'KINSTAMU_VERSION' ),
			'Pantheon'                 => false !== getenv( 'PANTHEON_ENVIRONMENT' ) || isset( $_ENV['PANTHEON_ENVIRONMENT'] ),
			'Pressable'                => defined( 'IS_PRESSABLE' ),
			'WordPress.com'            => defined( 'ATOMIC_SITE_ID' ) || defined( 'WPCOMSH_VERSION' ),
			'GoDaddy Managed WordPress' => defined( 'GD_SYSTEM_PLUGIN_DIR' ),
		);
		return (string) ( array_search( true, $hosts, true ) ?: '' );
	}

	/** "nginx", "apache", "litespeed" or "" from the server's own name. */
	public static function server(): string {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		foreach ( array( 'nginx', 'litespeed', 'apache' ) as $name ) {
			if ( str_contains( $software, $name ) ) {
				return $name;
			}
		}
		return '';
	}
}
