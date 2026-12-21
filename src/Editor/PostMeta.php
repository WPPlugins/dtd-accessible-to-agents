<?php
/**
 * Per-post fields for agents:
 *  - accessible_to_agents_summary   One or two sentences, used as the "description" in the Markdown front matter.
 *  - accessible_to_agents_key_facts One fact per line, shown as a bullet list.
 *  - accessible_to_agents_faqs      Manual FAQs: question line, answer lines, blank line between (see Markdown\Faq\ManualFaqs).
 *  - accessible_to_agents_exclude   Hide this post from agents.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Editor;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class PostMeta {

	public const SUMMARY   = 'accessible_to_agents_summary';
	public const KEY_FACTS = 'accessible_to_agents_key_facts';
	public const FAQS      = 'accessible_to_agents_faqs';
	public const EXCLUDE   = 'accessible_to_agents_exclude';

	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	public function register_meta(): void {
		foreach ( (array) Settings::get( 'post_types' ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}

			// Meta is only available in the block editor (REST API) when the
			// post type supports custom fields.
			add_post_type_support( $post_type, 'custom-fields' );

			if ( Settings::enabled( 'agent_fields' ) ) {
				$this->register_one( $post_type, self::SUMMARY, 'string', 'sanitize_textarea_field' );
				$this->register_one( $post_type, self::KEY_FACTS, 'string', 'sanitize_textarea_field' );
			}
			if ( Settings::enabled( 'faq_manual' ) ) {
				$this->register_one( $post_type, self::FAQS, 'string', 'sanitize_textarea_field' );
			}
			$this->register_one( $post_type, self::EXCLUDE, 'boolean', 'rest_sanitize_boolean' );
		}
	}

	/**
	 * Register one meta key for one post type.
	 *
	 * @param string   $post_type Post type.
	 * @param string   $key       Meta key.
	 * @param string   $type      "string" or "boolean".
	 * @param callable $sanitize  Sanitise callback.
	 */
	private function register_one( string $post_type, string $key, string $type, callable $sanitize ): void {
		register_post_meta(
			$post_type,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'show_in_rest'      => true,
				'default'           => 'boolean' === $type ? false : '',
				'sanitize_callback' => $sanitize,
				'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
			)
		);
	}
}
