<?php
/**
 * The status box at the top of the "Search & MCP" settings tab: index progress,
 * the last provider error, the agent-facing URLs, and buttons to rebuild the
 * index and test the embedding provider.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

use AccessibleToAgents\Admin\SettingsPage;
use AccessibleToAgents\Mcp\Server;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class SearchAdmin {

	public function register(): void {
		add_action( 'accessible_to_agents_settings_tab_before', array( $this, 'render_status' ) );
		add_action( 'admin_post_accessible_to_agents_rebuild_search', array( $this, 'handle_rebuild' ) );
		add_action( 'admin_post_accessible_to_agents_test_embeddings', array( $this, 'handle_test' ) );
	}

	public function render_status( string $tab ): void {
		if ( 'search' !== $tab ) {
			return;
		}
		$engine = (string) Settings::get( 'search_engine' );
		$status = Index::status();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only result after redirect.
		$message = isset( $_GET['accessible-to-agents-message'] ) ? sanitize_text_field( wp_unslash( $_GET['accessible-to-agents-message'] ) ) : '';
		?>
		<div class="accessible-to-agents-presets">
			<?php if ( '' !== $message ) : ?>
				<div class="notice notice-info inline"><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Status', 'dtd-accessible-to-agents' ); ?></h2>
			<ul>
				<?php if ( Settings::enabled( 'agent_search' ) ) : ?>
					<li><?php esc_html_e( 'Search URL:', 'dtd-accessible-to-agents' ); ?> <code><?php echo esc_html( AskEndpoint::url() ); ?>?query=…</code></li>
				<?php endif; ?>
				<?php if ( Settings::enabled( 'mcp_server' ) ) : ?>
					<li><?php esc_html_e( 'MCP server URL:', 'dtd-accessible-to-agents' ); ?> <code><?php echo esc_html( Server::url() ); ?></code></li>
				<?php endif; ?>
				<?php if ( in_array( $engine, array( 'fulltext', 'semantic' ), true ) ) : ?>
					<li>
						<?php
						/* translators: %d: number of pages */
						echo esc_html( sprintf( _n( '%d page indexed', '%d pages indexed', $status['indexed'], 'dtd-accessible-to-agents' ), $status['indexed'] ) );
						if ( 'semantic' === $engine ) {
							/* translators: %d: number of pages */
							echo esc_html( ', ' . sprintf( __( '%d with embeddings', 'dtd-accessible-to-agents' ), $status['vectors'] ) );
						}
						if ( $status['rebuilding'] ) {
							echo ' — ' . esc_html__( 'rebuilding in the background…', 'dtd-accessible-to-agents' );
						}
						?>
					</li>
					<?php if ( ! $status['fulltext'] ) : ?>
						<li><?php esc_html_e( 'Your database does not support full-text search (it needs MySQL 5.6+ or MariaDB 10.0.5+), so WordPress search is used instead.', 'dtd-accessible-to-agents' ); ?></li>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( '' !== $status['error'] ) : ?>
					<li><strong><?php esc_html_e( 'Last provider error:', 'dtd-accessible-to-agents' ); ?></strong> <?php echo esc_html( $status['error'] ); ?></li>
				<?php endif; ?>
			</ul>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="accessible-to-agents-preset-buttons">
				<?php wp_nonce_field( 'accessible_to_agents_search_admin' ); ?>
				<?php if ( in_array( $engine, array( 'fulltext', 'semantic' ), true ) ) : ?>
					<button type="submit" name="action" value="accessible_to_agents_rebuild_search" class="button"><?php esc_html_e( 'Rebuild index', 'dtd-accessible-to-agents' ); ?></button>
				<?php endif; ?>
				<?php if ( 'semantic' === $engine ) : ?>
					<button type="submit" name="action" value="accessible_to_agents_test_embeddings" class="button"><?php esc_html_e( 'Test provider connection', 'dtd-accessible-to-agents' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	public function handle_rebuild(): void {
		$this->check();
		Index::start_rebuild();
		$this->back( __( 'The index is being rebuilt in the background.', 'dtd-accessible-to-agents' ) );
	}

	/** Embed a short test text, so admins know their key works before relying on it. */
	public function handle_test(): void {
		$this->check();
		$result = Embeddings::from_settings()->embed( array( 'Connection test' ), 'query' );
		if ( is_wp_error( $result ) ) {
			/* translators: %s: error message */
			$this->back( sprintf( __( 'The provider test failed: %s', 'dtd-accessible-to-agents' ), $result->get_error_message() ) );
		}
		/* translators: %d: vector size */
		$this->back( sprintf( __( 'The provider works (it returned a vector of %d numbers).', 'dtd-accessible-to-agents' ), count( $result[0] ) ) );
	}

	private function check(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( 'accessible_to_agents_search_admin' );
	}

	private function back( string $message ): void {
		wp_safe_redirect( add_query_arg( 'accessible-to-agents-message', rawurlencode( $message ), SettingsPage::url( 'search' ) ) );
		exit;
	}
}
