<?php
/**
 * An Agent Skill that teaches AI agents how to use this site, published the
 * way the Agent Skills Discovery draft (v0.2.0) describes:
 *
 *   /.well-known/agent-skills/index.json          the list of skills, with a sha256 digest of each
 *   /.well-known/agent-skills/{name}/SKILL.md     the skill (https://agentskills.io/specification)
 *
 * The skill only mentions what is switched on (search, .md pages, llms.txt,
 * MCP, A2A), so it never sends agents to an address that doesn't work.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Agents\A2a;
use AccessibleToAgents\Delivery\Response;
use AccessibleToAgents\Mcp\Server;
use AccessibleToAgents\Search\AskEndpoint;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class AgentSkills {

	public const SCHEMA = 'https://schemas.agentskills.io/discovery/0.2.0/schema.json';

	public static function index_url(): string {
		return home_url( '/.well-known/agent-skills/index.json' );
	}

	public static function skill_url(): string {
		return home_url( '/.well-known/agent-skills/' . self::name() . '/SKILL.md' );
	}

	/**
	 * The skill's name: the site's host as the spec allows it ("example-com"):
	 * lowercase letters, digits and single hyphens, at most 64 characters.
	 */
	public static function name(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$name = trim( (string) preg_replace( '/-+/', '-', (string) preg_replace( '/[^a-z0-9]+/', '-', $host ) ), '-' );
		$name = trim( substr( $name, 0, 64 ), '-' );
		return '' !== $name ? $name : 'website';
	}

	/** The skill's one-line description (front matter and index). */
	public static function description(): string {
		/* translators: 1: site name, 2: site host */
		$description = sprintf( __( 'Find and read information on %1$s (%2$s): search the site, read any page as clean Markdown, and follow its rules for AI. Use when a task needs facts, prices, contact details or other content from this website.', 'dtd-accessible-to-agents' ), self::site_name(), wp_parse_url( home_url(), PHP_URL_HOST ) );
		return mb_strimwidth( $description, 0, 1024, '…' );
	}

	/** The SKILL.md text. */
	public static function skill(): string {
		$site    = self::site_name();
		$tagline = html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' );

		$out  = "---\n";
		$out .= 'name: ' . self::name() . "\n";
		$out .= 'description: ' . wp_json_encode( self::description(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"; // A JSON string is valid YAML.
		$out .= "---\n\n";
		$out .= '# ' . $site . "\n\n";
		$out .= ( '' !== $tagline ? $tagline . ' ' : '' ) . home_url( '/' ) . "\n\n";

		$out .= '## ' . __( 'Find information', 'dtd-accessible-to-agents' ) . "\n\n";
		if ( Settings::enabled( 'agent_search' ) ) {
			$search = AskEndpoint::well_known_url() ?? AskEndpoint::url();
			/* translators: %s: search URL */
			$out .= '- ' . sprintf( __( 'Search the site: `GET %s?q=your+question` returns the most relevant pages with links to their Markdown. Search before reading pages one by one.', 'dtd-accessible-to-agents' ), $search ) . "\n";
		}
		if ( Settings::enabled( 'llms_txt' ) ) {
			/* translators: %s: llms.txt URL */
			$out .= '- ' . sprintf( __( 'Overview of the site and its main pages: %s', 'dtd-accessible-to-agents' ), home_url( '/llms.txt' ) ) . "\n";
		}
		if ( Settings::enabled( 'markdown_sitemap' ) ) {
			/* translators: %s: sitemap URL */
			$out .= '- ' . sprintf( __( 'Every page, as a list: %s', 'dtd-accessible-to-agents' ), home_url( '/sitemap.md' ) ) . "\n";
		}
		if ( Settings::enabled( 'mcp_server' ) ) {
			/* translators: %s: MCP URL */
			$out .= '- ' . sprintf( __( 'MCP server (read-only, Streamable HTTP): %s', 'dtd-accessible-to-agents' ), Server::url() ) . "\n";
		}
		if ( A2a::available() ) {
			/* translators: %s: Agent Card URL */
			$out .= '- ' . sprintf( __( 'A2A agent: %s', 'dtd-accessible-to-agents' ), A2a::card_url() ) . "\n";
		}

		$out .= "\n## " . __( 'Read a page', 'dtd-accessible-to-agents' ) . "\n\n";
		$ways = array();
		if ( Settings::enabled( 'markdown_slug_urls' ) && get_option( 'permalink_structure' ) ) {
			$ways[] = __( 'add `.md` to its address (for example /about/ → /about.md)', 'dtd-accessible-to-agents' );
		}
		if ( Settings::enabled( 'markdown_accept' ) ) {
			$ways[] = __( 'send the header `Accept: text/markdown`', 'dtd-accessible-to-agents' );
		}
		if ( Settings::enabled( 'markdown_query_fallback' ) ) {
			$ways[] = __( 'add `?format=md`', 'dtd-accessible-to-agents' );
		}
		$out .= $ways
			/* translators: %s: list of ways, e.g. "add .md to its address, or send the header ..." */
			? sprintf( __( 'To get any page as Markdown, %s.', 'dtd-accessible-to-agents' ), implode( __( ', or ', 'dtd-accessible-to-agents' ), $ways ) ) . ' ' . __( 'Markdown is shorter and cleaner than the HTML page.', 'dtd-accessible-to-agents' ) . "\n"
			: __( 'Read pages at their normal addresses.', 'dtd-accessible-to-agents' ) . "\n";

		$out .= "\n## " . __( 'Rules', 'dtd-accessible-to-agents' ) . "\n\n";
		/* translators: %s: robots.txt URL */
		$out .= '- ' . sprintf( __( 'Follow %s.', 'dtd-accessible-to-agents' ), home_url( '/robots.txt' ) ) . "\n";
		if ( \AccessibleToAgents\Policy\License::enabled() ) {
			/* translators: %s: licence URL */
			$out .= '- ' . sprintf( __( 'How the content may be used: %s', 'dtd-accessible-to-agents' ), \AccessibleToAgents\Policy\License::url() ) . "\n";
		}
		$out .= '- ' . __( 'Quote the page you got information from, with its address.', 'dtd-accessible-to-agents' ) . "\n";

		return $out;
	}

	/** The index of skills: one, for this site. */
	public static function index(): array {
		return array(
			'$schema' => self::SCHEMA,
			'skills'  => array(
				array(
					'name'        => self::name(),
					'type'        => 'skill-md',
					'description' => self::description(),
					'url'         => self::skill_url(),
					'digest'      => 'sha256:' . hash( 'sha256', self::skill() ),
				),
			),
		);
	}

	/**
	 * Serve the index or the skill (called by Router). Sends and exits, or
	 * returns for a name that isn't ours (then WordPress 404s).
	 *
	 * @param string $file "index" or a skill name.
	 */
	public static function serve( string $file ): void {
		$headers = array(
			'Access-Control-Allow-Origin' => '*',
			'Cache-Control'               => 'public, max-age=3600',
		);
		if ( 'index' === $file ) {
			Response::json( self::index(), 'application/json', 200, $headers );
		}
		if ( self::name() === $file ) {
			Response::markdown( self::skill() );
		}
	}

	private static function site_name(): string {
		$name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		return '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}
}
