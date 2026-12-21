<?php
/**
 * Personal Agent Protocol ("Poppy", version 1.0): /.well-known/poppy.json
 * tells personal AI agents (acting for one person) what they may do here.
 *
 * This plugin offers the simplest honest answer:
 *  - "web": agents may browse the site, as a visitor would;
 *  - "apis": the read-only MCP server, when it's on.
 * No sign-in ("auth"), conversational agent or tasks endpoint is offered,
 * because each of those must be a live service (OAuth, a conversation API):
 * a shop or members' site that has them can add them with the
 * accessible_to_agents_poppy filter.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Delivery\Response;
use AccessibleToAgents\Mcp\Server;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Poppy {

	public const PROTOCOL_VERSION = '1.0';

	public static function url(): string {
		return home_url( '/.well-known/poppy.json' );
	}

	/** The document. */
	public static function document(): array {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$port = wp_parse_url( home_url(), PHP_URL_PORT );
		$name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );

		$organization = array(
			'name'   => '' !== $name ? $name : $host,
			'domain' => $host . ( $port && 443 !== $port ? ':' . $port : '' ), // The spec wants the port unless it's 443.
		);
		$icon = get_site_icon_url( 512 );
		if ( $icon && str_starts_with( $icon, 'https://' ) ) {
			$organization['logo_uri'] = $icon;
		}

		$document = array(
			'protocol_version' => self::PROTOCOL_VERSION,
			'organization'     => $organization,
		);
		if ( Settings::enabled( 'mcp_server' ) ) {
			$document['apis'] = array(
				array(
					'type'        => 'mcp',
					'url'         => Server::url(),
					'description' => __( 'Read-only: search the site, read pages as Markdown, list pages and FAQs. No sign-in.', 'dtd-accessible-to-agents' ),
				),
			);
		}
		$document['web'] = new \stdClass(); // Browsing allowed, with the defaults (an empty object).

		/**
		 * Filter /.well-known/poppy.json, e.g. to add "auth" or an "agent"
		 * when the site runs those services.
		 *
		 * @param array $document The document.
		 */
		return (array) apply_filters( 'accessible_to_agents_poppy', $document );
	}

	/** /.well-known/poppy.json (called by Router). Sends and exits. */
	public static function serve(): void {
		Response::json(
			self::document(),
			'application/json',
			200,
			array(
				'Access-Control-Allow-Origin' => '*',
				'Cache-Control'               => 'public, max-age=3600',
			)
		);
	}
}
