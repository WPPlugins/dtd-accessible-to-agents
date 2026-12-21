<?php
/**
 * REST route behind "See what agents see":
 * GET /wp-json/accessible-to-agents/v1/preview/<post id>
 *
 * Returns the Markdown, a token estimate, whether the post is excluded and
 * (when "Detected FAQs in preview" is on) the FAQs found on it.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Editor;

use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Markdown\Faq\FaqItem;
use AccessibleToAgents\Markdown\Renderer;
use AccessibleToAgents\Settings\Settings;
use AccessibleToAgents\Policy\Exclusions;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class PreviewRoute {

	public const NAMESPACE = 'accessible-to-agents/v1';

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	public function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/preview/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'respond' ),
				'permission_callback' => static fn( WP_REST_Request $request ) => current_user_can( 'edit_post', (int) $request['id'] ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Build the preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function respond( WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return new WP_Error( 'accessible_to_agents_not_found', __( 'Post not found.', 'dtd-accessible-to-agents' ), array( 'status' => 404 ) );
		}

		// Always render fresh so the preview reflects the last save.
		$renderer = new Renderer();
		$markdown = $renderer->render( $post, false );
		$reason   = Exclusions::reason( $post );

		$response = array(
			'markdown'        => $markdown,
			'tokens'          => Renderer::estimate_tokens( $markdown ),
			'excluded'        => null !== $reason,
			'excluded_reason' => $reason ? Exclusions::label( $reason ) : '',
			'markdown_url'    => 'publish' === $post->post_status ? Router::markdown_url( $post ) : null,
		);
		// Accessibility is checked on the published page, theme included.
		if ( Settings::enabled( 'accessibility_checks' ) ) {
			$findings                  = 'publish' === $post->post_status ? \AccessibleToAgents\Health\AccessibilityAudit::audit_url( (string) get_permalink( $post ) ) : array();
			$response['accessibility'] = array(
				'checked'  => 'publish' === $post->post_status && ! is_wp_error( $findings ),
				'error'    => is_wp_error( $findings ) ? $findings->get_error_message() : '',
				'findings' => is_wp_error( $findings ) ? array() : $findings,
			);
		}
		if ( Settings::enabled( 'faq_preview_list' ) ) {
			$response['faqs'] = array_map( static fn( FaqItem $item ) => $item->to_array(), $renderer->faqs() );
		}

		return new WP_REST_Response( $response );
	}
}
