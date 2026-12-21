<?php
/**
 * /.well-known/api-catalog (RFC 9727): a machine-readable list of the site's
 * APIs, so agents can find them without guessing.
 *
 * It's a linkset (RFC 9264) with one entry per API. By default that is the
 * WordPress REST API (its index at /wp-json/ describes every route, and the
 * handbook documents it), plus the agent search and MCP server when they are
 * on. Other plugins can add theirs (e.g. a shop API) with the
 * accessible_to_agents_api_catalog filter.
 *
 * The homepage advertises the catalog with: Link: <…/.well-known/api-catalog>; rel="api-catalog".
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

defined( 'ABSPATH' ) || exit;

final class ApiCatalog {

	/** Where the catalog lives. */
	public static function url(): string {
		return home_url( '/.well-known/api-catalog' );
	}

	/** The catalog, ready to encode as JSON. */
	public static function build(): array {
		$apis = array(
			array(
				'anchor'       => rest_url(),
				'service-desc' => array(
					array(
						'href' => rest_url(),
						'type' => 'application/json',
					),
				),
				'service-doc'  => array(
					array(
						'href' => 'https://developer.wordpress.org/rest-api/',
						'type' => 'text/html',
					),
				),
			),
		);

		if ( \AccessibleToAgents\Settings\Settings::enabled( 'agent_search' ) ) {
			$apis[] = array(
				'anchor'      => \AccessibleToAgents\Search\AskEndpoint::url(),
				'service-doc' => array(
					array(
						'href' => home_url( '/llms.txt' ),
						'type' => 'text/plain',
					),
				),
			);
		}
		if ( \AccessibleToAgents\Agents\A2a::available() ) {
			$apis[] = array(
				'anchor'       => \AccessibleToAgents\Agents\A2a::url(),
				'service-desc' => array(
					array(
						'href' => \AccessibleToAgents\Agents\A2a::card_url(),
						'type' => 'application/a2a-agent-card+json',
					),
				),
			);
		}
		if ( \AccessibleToAgents\Settings\Settings::enabled( 'mcp_server' ) ) {
			$apis[] = array(
				'anchor'       => \AccessibleToAgents\Mcp\Server::url(),
				'service-desc' => array(
					array(
						'href' => \AccessibleToAgents\Mcp\ServerCard::url(),
						'type' => 'application/mcp-server-card+json',
					),
				),
			);
		}

		/**
		 * Filter the APIs listed in /.well-known/api-catalog.
		 *
		 * Each entry is a linkset context object: "anchor" is the API's base URL,
		 * plus link relations such as "service-desc" (machine-readable description,
		 * e.g. OpenAPI), "service-doc" (human docs) and "status".
		 *
		 * @param array[] $apis Entries.
		 */
		$apis = (array) apply_filters( 'accessible_to_agents_api_catalog', $apis );

		return array( 'linkset' => array_values( $apis ) );
	}
}
