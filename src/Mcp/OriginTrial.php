<?php
/**
 * WebMCP origin trial tokens: browsers (Chrome, Edge) only switch WebMCP on
 * for sites that print a token, while it is a trial.
 *
 * Tokens are saved one per line (e.g. Chrome's and Edge's) and printed as
 * <meta http-equiv="origin-trial"> tags. A token isn't secret: it is base64
 * of a signature followed by JSON saying which site and feature it is for
 * and when it expires. check() reads that to catch the usual mistakes (a
 * token for another address, http instead of https, another trial, expired)
 * before the site owner wonders why nothing happens.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Mcp;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class OriginTrial {

	/** Where to register: Chrome's and Microsoft Edge's origin trial pages. */
	public const CHROME_URL = 'https://developer.chrome.com/origintrials/#/trials/active';
	public const EDGE_URL   = 'https://developer.microsoft.com/en-us/microsoft-edge/origin-trials/trials';

	/** The saved tokens. */
	public static function tokens(): array {
		$tokens = preg_split( '/\s+/', trim( (string) Settings::get( 'webmcp_origin_trial' ) ) );
		return array_values( array_filter( (array) $tokens ) );
	}

	/** The site's origin as browsers see it, e.g. https://example.com. */
	public static function site_origin(): string {
		$parts = wp_parse_url( home_url() );
		return ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/** Is the site on HTTPS? WebMCP only works on secure pages. */
	public static function site_is_https(): bool {
		return str_starts_with( self::site_origin(), 'https://' );
	}

	/**
	 * What a token says about itself.
	 *
	 * @param string $token Token.
	 * @return array{origin:string, feature:string, expiry:int, subdomains:bool}|null Null when it isn't a token.
	 */
	public static function decode( string $token ): ?array {
		$bytes = base64_decode( $token, true );
		// A version byte, a 64-byte signature, the payload's length (4 bytes), then the payload.
		if ( false === $bytes || strlen( $bytes ) < 70 ) {
			return null;
		}
		$length  = unpack( 'N', substr( $bytes, 65, 4 ) )[1];
		$payload = json_decode( substr( $bytes, 69, $length ), true );
		if ( ! is_array( $payload ) || ! isset( $payload['origin'], $payload['feature'], $payload['expiry'] ) ) {
			return null;
		}
		return array(
			'origin'     => (string) $payload['origin'],
			'feature'    => (string) $payload['feature'],
			'expiry'     => (int) $payload['expiry'],
			'subdomains' => ! empty( $payload['isSubdomain'] ),
		);
	}

	/**
	 * A token, checked against this site: what it is for and what's wrong.
	 *
	 * @param string $token Token.
	 * @return array{token:?array, problems:string[]}
	 */
	public static function check( string $token ): array {
		$decoded = self::decode( $token );
		if ( ! $decoded ) {
			return array(
				'token'    => null,
				'problems' => array( __( 'This isn\'t an origin trial token. Copy the whole token from the trial page, with nothing before or after it.', 'dtd-accessible-to-agents' ) ),
			);
		}
		$problems = array();
		if ( 0 !== strcasecmp( $decoded['feature'], 'WebMCP' ) ) {
			/* translators: %s: name of another origin trial */
			$problems[] = sprintf( __( 'This token is for the "%s" trial, not WebMCP.', 'dtd-accessible-to-agents' ), $decoded['feature'] );
		}
		if ( ! self::origin_matches( $decoded ) ) {
			/* translators: 1: address the token is for, 2: the site's address */
			$problems[] = sprintf( __( 'This token is for %1$s, but your site is %2$s. Register your site\'s exact address, starting https://.', 'dtd-accessible-to-agents' ), $decoded['origin'], self::site_origin() );
		}
		if ( $decoded['expiry'] < time() ) {
			/* translators: %s: date */
			$problems[] = sprintf( __( 'This token expired on %s. Get a new one from the trial page.', 'dtd-accessible-to-agents' ), wp_date( get_option( 'date_format' ), $decoded['expiry'] ) );
		}
		return array(
			'token'    => $decoded,
			'problems' => $problems,
		);
	}

	/** Does at least one saved token work for this site? */
	public static function has_working_token(): bool {
		foreach ( self::tokens() as $token ) {
			if ( ! self::check( $token )['problems'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is the token for this site's address (or, when it covers subdomains, a parent of it)?
	 *
	 * @param array $decoded From decode().
	 */
	private static function origin_matches( array $decoded ): bool {
		$token = wp_parse_url( $decoded['origin'] );
		$site  = wp_parse_url( self::site_origin() );
		$port  = static fn( $parts ) => (int) ( $parts['port'] ?? ( 'https' === ( $parts['scheme'] ?? '' ) ? 443 : 80 ) );
		if ( ( $token['scheme'] ?? '' ) !== ( $site['scheme'] ?? '' ) || $port( $token ) !== $port( $site ) ) {
			return false;
		}
		$token_host = strtolower( $token['host'] ?? '' );
		$site_host  = strtolower( $site['host'] ?? '' );
		return $token_host === $site_host || ( $decoded['subdomains'] && str_ends_with( $site_host, '.' . $token_host ) );
	}

	/** Print every token as a meta tag. */
	public static function print_meta_tags(): void {
		foreach ( self::tokens() as $token ) {
			printf( '<meta http-equiv="origin-trial" content="%s">' . "\n", esc_attr( $token ) );
		}
	}
}
