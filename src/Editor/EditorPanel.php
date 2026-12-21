<?php
/**
 * Editing the agent fields: a block editor sidebar panel and, for the classic
 * editor, a meta box with the same fields.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Editor;

use AccessibleToAgents\Delivery\Router;
use AccessibleToAgents\Policy\Exclusions;
use AccessibleToAgents\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class EditorPanel {

	private const NONCE = 'accessible_to_agents_meta_box';

	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_sidebar' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
	}

	/** Block editor: load the sidebar panel script (no build step, see assets/editor-sidebar.js). */
	public function enqueue_sidebar(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! in_array( $screen->post_type, (array) Settings::get( 'post_types' ), true ) ) {
			return;
		}

		wp_enqueue_script(
			'accessible-to-agents-editor',
			ACCESSIBLE_TO_AGENTS_URL . 'assets/editor-sidebar.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' ),
			ACCESSIBLE_TO_AGENTS_VERSION,
			true
		);
		wp_add_inline_script(
			'accessible-to-agents-editor',
			'window.accessibleToAgentsEditor = ' . wp_json_encode( array(
					'agentFields' => Settings::enabled( 'agent_fields' ),
					'manualFaqs'  => Settings::enabled( 'faq_manual' ),
				) ) . ';',
			'before'
		);
		wp_set_script_translations( 'accessible-to-agents-editor', 'dtd-accessible-to-agents' );
	}

	/**
	 * Classic editor: meta box. "__back_compat_meta_box" hides it in the block
	 * editor, where the sidebar panel is used instead.
	 */
	public function add_meta_box(): void {
		add_meta_box(
			'accessible-to-agents',
			__( 'AI agents', 'dtd-accessible-to-agents' ),
			array( $this, 'render_meta_box' ),
			(array) Settings::get( 'post_types' ),
			'side',
			'default',
			array( '__back_compat_meta_box' => true )
		);
	}

	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );

		if ( Settings::enabled( 'agent_fields' ) ) {
			?>
			<p>
				<label for="accessible-to-agents-summary"><strong><?php esc_html_e( 'Agent summary', 'dtd-accessible-to-agents' ); ?></strong></label>
				<textarea id="accessible-to-agents-summary" name="accessible_to_agents_summary" rows="3" class="widefat"><?php echo esc_textarea( get_post_meta( $post->ID, PostMeta::SUMMARY, true ) ); ?></textarea>
				<span class="description"><?php esc_html_e( 'One or two sentences agents see first.', 'dtd-accessible-to-agents' ); ?></span>
			</p>
			<p>
				<label for="accessible-to-agents-key-facts"><strong><?php esc_html_e( 'Key facts', 'dtd-accessible-to-agents' ); ?></strong></label>
				<textarea id="accessible-to-agents-key-facts" name="accessible_to_agents_key_facts" rows="4" class="widefat"><?php echo esc_textarea( get_post_meta( $post->ID, PostMeta::KEY_FACTS, true ) ); ?></textarea>
				<span class="description"><?php esc_html_e( 'One per line, e.g. prices, dates, opening hours.', 'dtd-accessible-to-agents' ); ?></span>
			</p>
			<?php
		}
		if ( Settings::enabled( 'faq_manual' ) ) {
			?>
			<p>
				<label for="accessible-to-agents-faqs"><strong><?php esc_html_e( 'FAQs for agents', 'dtd-accessible-to-agents' ); ?></strong></label>
				<textarea id="accessible-to-agents-faqs" name="accessible_to_agents_faqs" rows="5" class="widefat"><?php echo esc_textarea( get_post_meta( $post->ID, PostMeta::FAQS, true ) ); ?></textarea>
				<span class="description"><?php esc_html_e( 'Question on the first line, answer below it. Leave a blank line between FAQs.', 'dtd-accessible-to-agents' ); ?></span>
			</p>
			<?php
		}
		?>
		<p>
			<label>
				<input type="checkbox" name="accessible_to_agents_exclude" value="1" <?php checked( (bool) get_post_meta( $post->ID, PostMeta::EXCLUDE, true ) ); ?>>
				<?php esc_html_e( 'Hide from AI agents', 'dtd-accessible-to-agents' ); ?>
			</label>
		</p>
		<?php
		$reason = Exclusions::reason( $post );
		if ( $reason ) {
			echo '<p class="description">' . esc_html( Exclusions::label( $reason ) ) . '</p>';
		} else {
			$url = Router::markdown_url( $post );
			if ( $url ) {
				printf( '<p><a href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url( $url ), esc_html__( 'See what agents see', 'dtd-accessible-to-agents' ) );
			}
		}
	}

	/**
	 * Save the classic editor meta box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta_box( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( Settings::enabled( 'agent_fields' ) ) {
			update_post_meta( $post_id, PostMeta::SUMMARY, sanitize_textarea_field( wp_unslash( $_POST['accessible_to_agents_summary'] ?? '' ) ) );
			update_post_meta( $post_id, PostMeta::KEY_FACTS, sanitize_textarea_field( wp_unslash( $_POST['accessible_to_agents_key_facts'] ?? '' ) ) );
		}

		if ( Settings::enabled( 'faq_manual' ) ) {
			update_post_meta( $post_id, PostMeta::FAQS, sanitize_textarea_field( wp_unslash( $_POST['accessible_to_agents_faqs'] ?? '' ) ) );
		}

		if ( ! empty( $_POST['accessible_to_agents_exclude'] ) ) {
			update_post_meta( $post_id, PostMeta::EXCLUDE, true );
		} else {
			delete_post_meta( $post_id, PostMeta::EXCLUDE );
		}
	}
}
