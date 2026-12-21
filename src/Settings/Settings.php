<?php
/**
 * Read and write the plugin's single settings option.
 *
 * Every feature reads its toggle from here, e.g. Settings::enabled( 'llms_txt' ).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Settings;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'accessible_to_agents_settings';

	/** All settings, with defaults filled in for anything not saved yet. */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_replace( Schema::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Is a toggle switched on?
	 *
	 * @param string $key Setting key.
	 */
	public static function enabled( string $key ): bool {
		return ! empty( self::get( $key ) );
	}

	/**
	 * Save the full settings array. Runs through sanitize() via register_setting.
	 *
	 * @param array $settings Settings to save.
	 */
	public static function update( array $settings ): void {
		update_option( self::OPTION, $settings );
	}

	/** Register the option with WordPress so it is sanitised on every save. */
	public static function register(): void {
		register_setting(
			'accessible_to_agents',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => Schema::defaults(),
			)
		);
	}

	/**
	 * Sanitise settings before they are saved.
	 *
	 * Two kinds of input arrive here:
	 *  - The settings form, which posts one tab at a time plus a "_tab" key.
	 *    Only that tab's fields are updated; an unticked checkbox means "off".
	 *  - A full or partial array from code (presets, WP-CLI). Only the keys
	 *    present are updated.
	 *
	 * @param mixed $input Raw input.
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$clean   = $current;
		$tab     = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : null;

		foreach ( Schema::fields() as $key => $field ) {
			if ( 'secret' === $field['type'] ) {
				continue; // Not stored in the settings: handled below.
			}
			if ( null !== $tab ) {
				if ( $field['tab'] !== $tab ) {
					continue;
				}
				$value = $input[ $key ] ?? null;
			} else {
				if ( ! array_key_exists( $key, $input ) ) {
					continue;
				}
				$value = $input[ $key ];
			}
			$clean[ $key ] = Schema::sanitize_field( $field, $value, $current[ $key ] ?? null );
		}

		// The API key box: encrypted and stored separately, never in the settings array.
		if ( isset( $input['embedding_api_key'] ) ) {
			\AccessibleToAgents\Search\Credentials::save_from_form( (string) $clean['embedding_provider'], $input['embedding_api_key'] );
		}

		// Per-bot rules only matter for the "custom" crawler policy.
		if ( 'custom' !== $clean['crawler_preset'] ) {
			$clean['crawler_rules'] = array();
		}

		$clean['preset'] = Presets::detect( $clean );

		// Drop any keys that are not part of the schema.
		return array_intersect_key( $clean, Schema::defaults() );
	}
}
