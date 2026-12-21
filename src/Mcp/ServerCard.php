<?php
/**
 * How agents discover the MCP server (MCP Server Cards, SEP-2127):
 *
 *  - The Server Card, at <MCP URL>/server-card: name, description and where to connect.
 *  - The AI Catalog, at /.well-known/ai-catalog.json: lists the card's URL.
 *
 * Both are public JSON with open CORS and a one-hour cache, as the spec asks.
 * The MCP server is also listed in /.well-known/api-catalog (Discovery\ApiCatalog).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Mcp;

use AccessibleToAgents\Delivery\Response;

defined( 'ABSPATH' ) || exit;

final class ServerCard {

	/** Names the card's format (the $schema field). Written into the card, never fetched. */
	public const SCHEMA = 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json';

	/** Longest description the schema allows. */
	private const DESCRIPTION_LENGTH = 100;

	public static function url(): string {
		return Server::pretty_urls() ? home_url( '/mcp/server-card' ) : rest_url( 'accessible-to-agents/v1/mcp/server-card' );
	}

	public static function ai_catalog_url(): string {
		return home_url( '/.well-known/ai-catalog.json' );
	}

	/** The Server Card. */
	public static function card(): array {
		$site = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		/* translators: %s: site name */
		$description = sprintf( __( 'Read-only access to %s: search, read pages, list content, FAQs.', 'dtd-accessible-to-agents' ), $site );

		return array(
			'$schema'     => self::SCHEMA,
			'name'        => self::reverse_dns_name(),
			'version'     => ACCESSIBLE_TO_AGENTS_VERSION,
			'title'       => '' !== $site ? $site : home_url(),
			'description' => mb_strimwidth( $description, 0, self::DESCRIPTION_LENGTH, '…' ),
			'websiteUrl'  => home_url( '/' ),
			'remotes'     => array(
				array(
					'type'                      => 'streamable-http',
					'url'                       => Server::url(),
					'supportedProtocolVersions' => Server::PROTOCOL_VERSIONS,
				),
			),
		);
	}

	/** The AI Catalog: one entry, pointing at the Server Card. */
	public static function ai_catalog(): array {
		return array(
			'specVersion' => '1.0',
			'entries'     => array(
				array(
					'identifier' => 'urn:air:' . self::host() . ':mcp:site',
					'type'       => 'application/mcp-server-card+json',
					'url'        => self::url(),
				),
			),
		);
	}

	/** REST callback for the card. Sends and exits. */
	public static function serve_card(): void {
		$card = self::card();
		Response::json( $card, 'application/mcp-server-card+json', 200, self::discovery_headers( $card ) );
	}

	/** /.well-known/ai-catalog.json (called by Router). Sends and exits. */
	public static function serve_ai_catalog(): void {
		$catalog = self::ai_catalog();
		Response::json( $catalog, 'application/ai-catalog+json', 200, self::discovery_headers( $catalog ) );
	}

	/** CORS and caching headers the discovery spec asks for, plus an ETag of the content. */
	private static function discovery_headers( array $data ): array {
		return array(
			'ETag'                          => '"' . md5( (string) wp_json_encode( $data ) ) . '"',
			'Access-Control-Allow-Origin'   => '*',
			'Access-Control-Allow-Methods'  => 'GET',
			'Access-Control-Allow-Headers'  => 'Content-Type, If-None-Match',
			'Access-Control-Expose-Headers' => 'ETag',
			'Cache-Control'                 => 'public, max-age=3600',
		);
	}

	/** "example.com" → "com.example/site", the reverse-DNS name format the schema requires. */
	private static function reverse_dns_name(): string {
		return implode( '.', array_reverse( explode( '.', self::host() ) ) ) . '/site';
	}

	private static function host(): string {
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}
}
