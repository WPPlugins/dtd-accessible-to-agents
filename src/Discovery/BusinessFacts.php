<?php
/**
 * Business facts: name, address, phone, hours... published at /about.md
 * and as schema.org JSON-LD on the home page.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class BusinessFacts {

	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_json_ld' ) );
	}

	/** Saved details with the site name as a fallback. */
	private static function details(): array {
		$details = (array) Settings::get( 'business' );
		if ( empty( $details['name'] ) ) {
			$details['name'] = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		}
		return $details;
	}

	/** Split a textarea into trimmed, non-empty lines. */
	private static function lines( string $text ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $text ) ) ) );
	}

	/** The facts as a Markdown document. */
	public static function markdown(): string {
		$d   = self::details();
		$out = '# ' . $d['name'] . "\n\n";

		if ( ! empty( $d['description'] ) ) {
			$out .= '> ' . str_replace( "\n", "\n> ", $d['description'] ) . "\n\n";
		}

		$facts = array(
			__( 'Website', 'dtd-accessible-to-agents' ) => home_url( '/' ),
			__( 'Phone', 'dtd-accessible-to-agents' )   => $d['phone'] ?? '',
			__( 'Email', 'dtd-accessible-to-agents' )   => $d['email'] ?? '',
			__( 'Address', 'dtd-accessible-to-agents' ) => implode( ', ', self::lines( $d['address'] ?? '' ) ),
		);
		foreach ( $facts as $label => $value ) {
			if ( '' !== $value ) {
				$out .= '- **' . $label . ':** ' . $value . "\n";
			}
		}
		$out .= "\n";

		$hours = self::lines( $d['opening_hours'] ?? '' );
		if ( $hours ) {
			$out .= '## ' . __( 'Opening hours', 'dtd-accessible-to-agents' ) . "\n\n- " . implode( "\n- ", $hours ) . "\n\n";
		}

		$profiles = self::lines( $d['same_as'] ?? '' );
		if ( $profiles ) {
			$out .= '## ' . __( 'Elsewhere', 'dtd-accessible-to-agents' ) . "\n\n- " . implode( "\n- ", $profiles ) . "\n\n";
		}

		return (string) apply_filters( 'accessible_to_agents_business_facts_markdown', $out, $d );
	}

	/** schema.org data for the business. */
	public static function json_ld(): array {
		$d    = self::details();
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => $d['type'] ?? 'Organization',
			'name'     => $d['name'],
			'url'      => home_url( '/' ),
		);

		$optional = array(
			'description' => $d['description'] ?? '',
			'telephone'   => $d['phone'] ?? '',
			'email'       => $d['email'] ?? '',
		);
		$data = array_merge( $data, array_filter( $optional ) );

		$address = self::lines( $d['address'] ?? '' );
		if ( $address ) {
			$data['address'] = array(
				'@type'         => 'PostalAddress',
				'streetAddress' => implode( ', ', $address ),
			);
		}

		// openingHours is only valid on LocalBusiness and its subtypes.
		$hours = self::lines( $d['opening_hours'] ?? '' );
		if ( $hours && 'Organization' !== $data['@type'] ) {
			$data['openingHours'] = $hours;
		}

		$profiles = self::lines( $d['same_as'] ?? '' );
		if ( $profiles ) {
			$data['sameAs'] = $profiles;
		}

		return (array) apply_filters( 'accessible_to_agents_business_json_ld', $data );
	}

	/** Print the JSON-LD on the front page. */
	public function print_json_ld(): void {
		if ( ! is_front_page() || ! Settings::enabled( 'business_facts' ) ) {
			return;
		}
		// JSON_HEX_TAG escapes < and > so the data can never close the <script> tag.
		echo '<script type="application/ld+json">' . wp_json_encode( self::json_ld(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}
}
