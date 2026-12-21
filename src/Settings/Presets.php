<?php
/**
 * First-run presets: Minimal / Recommended / Full.
 *
 * A preset only switches feature toggles on or off. It never touches content
 * choices such as post types, pinned pages or business details.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Settings;

defined( 'ABSPATH' ) || exit;

final class Presets {

	/** Preset names and labels. */
	public static function labels(): array {
		return array(
			'minimal'     => __( 'Minimal', 'dtd-accessible-to-agents' ),
			'recommended' => __( 'Recommended', 'dtd-accessible-to-agents' ),
			'full'        => __( 'Full', 'dtd-accessible-to-agents' ),
		);
	}

	/** Short explanation of each preset, shown on the settings page. */
	public static function descriptions(): array {
		return array(
			'minimal'     => __( 'Markdown versions and llms.txt only. No crawler rules, no API catalog, no analytics.', 'dtd-accessible-to-agents' ),
			'recommended' => __( 'Markdown, discovery, crawler rules (search yes, training no) and analytics.', 'dtd-accessible-to-agents' ),
			'full'        => __( 'Everything, including llms-full.txt and business facts.', 'dtd-accessible-to-agents' ),
		);
	}

	/**
	 * The toggle values for a preset.
	 *
	 * @param string $name Preset name.
	 * @return array<string,bool> Empty array for an unknown preset.
	 */
	public static function toggles( string $name ): array {
		$recommended = self::toggles_from_defaults();

		switch ( $name ) {
			case 'recommended':
				return $recommended;

			case 'minimal':
				return array_merge(
					$recommended,
					array(
						'agent_fields'      => false,
						'faq_manual'        => false,
						'markdown_sitemap'  => false,
						'api_catalog'       => false,
						'agent_search'      => false,
						'search_meta_tags'  => false,
						'mcp_server'        => false,
						'a2a_agent'         => false,
						'agent_skills'      => false,
						'ard_manifest'      => false,
						'poppy'             => false,
						'llms_full_txt'     => false,
						'business_facts'    => false,
						'crawler_manager'   => false,
						'content_signal'    => false,
						'rsl_license'       => false,
						'analytics'         => false,
						'referral_tracking' => false,
					)
				);

			case 'full':
				// Every toggle on.
				return array_map( '__return_true', $recommended );
		}

		return array();
	}

	/**
	 * Apply a preset on top of existing settings.
	 *
	 * @param string $name     Preset name.
	 * @param array  $settings Current settings.
	 * @return array Updated settings.
	 */
	public static function apply( string $name, array $settings ): array {
		$toggles = self::toggles( $name );
		if ( ! $toggles ) {
			return $settings;
		}
		$settings           = array_merge( $settings, $toggles );
		$settings['preset'] = $name;
		return $settings;
	}

	/**
	 * Work out which preset the given settings match, or "custom".
	 *
	 * @param array $settings Settings to check.
	 */
	public static function detect( array $settings ): string {
		foreach ( array_keys( self::labels() ) as $name ) {
			$matches = true;
			foreach ( self::toggles( $name ) as $key => $value ) {
				if ( (bool) ( $settings[ $key ] ?? false ) !== $value ) {
					$matches = false;
					break;
				}
			}
			if ( $matches ) {
				return $name;
			}
		}
		return 'custom';
	}

	/** All toggle-type settings with their default (Recommended) values. */
	private static function toggles_from_defaults(): array {
		$defaults = Schema::defaults();
		$toggles  = array();
		foreach ( Schema::fields() as $key => $field ) {
			if ( 'toggle' === $field['type'] ) {
				$toggles[ $key ] = (bool) $defaults[ $key ];
			}
		}
		return $toggles;
	}
}
