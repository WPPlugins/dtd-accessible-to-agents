<?php
/**
 * Agentic Resource Discovery (ARD, draft v0.91): /.well-known/ard.json lists
 * the agent resources this site offers, so AI tools searching for "what can
 * help with this task?" can find them. Each entry points to the resource's own
 * description:
 *
 *  - the MCP server         → its Server Card (application/mcp-server-card+json)
 *  - the A2A agent          → its Agent Card  (application/a2a-agent-card+json)
 *  - the Agent Skill        → its SKILL.md    (application/agent-skills+md)
 *
 * Pages also point to the file with <link rel="ard">.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Agents\A2a;
use AccessibleToAgents\Delivery\Response;
use AccessibleToAgents\Mcp\ServerCard;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Ard {

	public function register(): void {
		add_action( 'wp_head', array( $this, 'head_link' ) );
	}

	public static function url(): string {
		return home_url( '/.well-known/ard.json' );
	}

	/** On when switched on and there is at least one resource to list. */
	public static function enabled(): bool {
		return Settings::enabled( 'ard_manifest' ) && get_option( 'permalink_structure' ) && self::entries();
	}

	/** The entries, one per resource that's switched on. */
	public static function entries(): array {
		$host    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$site    = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$site    = '' !== $site ? $site : $host;
		$queries = self::representative_queries( $site, $host );
		$entries = array();

		if ( Settings::enabled( 'mcp_server' ) ) {
			$entries[] = array(
				'identifier'            => 'urn:air:' . $host . ':mcp:site', // The same identifier as in ai-catalog.json.
				/* translators: %s: site name */
				'displayName'           => sprintf( __( '%s MCP server', 'dtd-accessible-to-agents' ), $site ),
				'type'                  => 'application/mcp-server-card+json',
				'url'                   => ServerCard::url(),
				/* translators: %s: site name */
				'description'           => sprintf( __( 'Read-only MCP server for %s: search the site, read pages as Markdown, list pages and FAQs.', 'dtd-accessible-to-agents' ), $site ),
				'representativeQueries' => $queries,
			);
		}
		if ( A2a::available() ) {
			$entries[] = array(
				'identifier'            => 'urn:air:' . $host . ':a2a:site',
				/* translators: %s: site name */
				'displayName'           => sprintf( __( '%s agent', 'dtd-accessible-to-agents' ), $site ),
				'type'                  => 'application/a2a-agent-card+json',
				'url'                   => A2a::card_url(),
				/* translators: %s: site name */
				'description'           => sprintf( __( 'A2A agent that answers questions about %s from its published content.', 'dtd-accessible-to-agents' ), $site ),
				'representativeQueries' => $queries,
			);
		}
		if ( Settings::enabled( 'agent_skills' ) ) {
			$entries[] = array(
				'identifier'            => 'urn:air:' . $host . ':skill:' . AgentSkills::name(),
				/* translators: %s: site name */
				'displayName'           => sprintf( __( 'Using %s', 'dtd-accessible-to-agents' ), $site ),
				'type'                  => 'application/agent-skills+md',
				'url'                   => AgentSkills::skill_url(),
				'description'           => AgentSkills::description(),
				'representativeQueries' => $queries,
			);
		}
		return $entries;
	}

	/**
	 * Two or three plain questions this site's resources answer, as the spec
	 * asks (2–5): built from the site's name and tagline.
	 *
	 * @param string $site Site name.
	 * @param string $host Site host.
	 */
	private static function representative_queries( string $site, string $host ): array {
		/* translators: %s: site name */
		$queries = array( sprintf( __( 'search %s', 'dtd-accessible-to-agents' ), $site ) );
		/* translators: %s: site host */
		$queries[] = sprintf( __( 'read pages from %s', 'dtd-accessible-to-agents' ), $host );
		$tagline   = trim( html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' !== $tagline ) {
			$queries[] = mb_strtolower( $tagline );
		}
		return $queries;
	}

	/** /.well-known/ard.json (called by Router). Sends and exits. */
	public static function serve(): void {
		Response::json(
			array( 'entries' => self::entries() ),
			'application/json',
			200,
			array(
				'Access-Control-Allow-Origin' => '*',
				'Cache-Control'               => 'public, max-age=3600',
			)
		);
	}

	public function head_link(): void {
		if ( self::enabled() ) {
			printf( '<link rel="ard" type="application/json" href="%s">' . "\n", esc_url( self::url() ) );
		}
	}
}
