<?php
/**
 * "Agent addresses" box at the top of the Discovery tab: a button that checks
 * every address agents look for (Health\AgentAddresses) and shows the result,
 * with the fix when something doesn't work.
 *
 * The result is kept for an hour per user, so it survives the redirect back.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Admin;

use AccessibleToAgents\Health\AgentAddresses;

defined( 'ABSPATH' ) || exit;

final class AddressCheck {

	private const ACTION = 'accessible_to_agents_check_addresses';

	public function register(): void {
		add_action( 'accessible_to_agents_settings_tab_before', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	private static function transient(): string {
		return 'accessible_to_agents_address_check_' . get_current_user_id();
	}

	public function render( string $tab ): void {
		if ( 'discovery' !== $tab || ! AgentAddresses::addresses() ) {
			return;
		}
		$run = get_transient( self::transient() );
		?>
		<div class="accessible-to-agents-presets">
			<h2><?php esc_html_e( 'Agent addresses', 'dtd-accessible-to-agents' ); ?></h2>
			<p><?php esc_html_e( 'Agents look for files at fixed addresses such as /.well-known/agent-card.json. Check that your web server lets them through to WordPress.', 'dtd-accessible-to-agents' ); ?></p>

			<?php if ( is_array( $run ) ) : ?>
				<?php if ( '' !== $run['error'] ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php
						/* translators: %s: error message */
						echo esc_html( sprintf( __( 'Your site could not request its own pages, so the check couldn\'t run. Error: %s', 'dtd-accessible-to-agents' ), $run['error'] ) );
						?>
					</p></div>
				<?php else : ?>
					<table class="widefat striped" style="max-width: 48rem">
						<thead><tr><th scope="col"><?php esc_html_e( 'Address', 'dtd-accessible-to-agents' ); ?></th><th scope="col"><?php esc_html_e( 'Result', 'dtd-accessible-to-agents' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $run['results'] as $path => $row ) : ?>
								<tr>
									<td><a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $path ); ?></code></a></td>
									<td><?php echo esc_html( self::label( $row ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( ! AgentAddresses::all_ok( $run ) ) : ?>
						<div class="notice notice-warning inline accessible-to-agents-advice">
							<?php echo wp_kses_post( AgentAddresses::advice( $run ) ); ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="accessible-to-agents-preset-buttons">
				<?php wp_nonce_field( self::ACTION ); ?>
				<button type="submit" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" class="button"><?php echo esc_html( is_array( $run ) ? __( 'Check again', 'dtd-accessible-to-agents' ) : __( 'Check agent addresses', 'dtd-accessible-to-agents' ) ); ?></button>
			</form>
		</div>
		<?php
	}

	/** "Works", or what went wrong, for one row. */
	private static function label( array $row ): string {
		$labels = array(
			''              => __( '✓ Works', 'dtd-accessible-to-agents' ),
			'cloudflare'    => __( '✓ Answered by Cloudflare\'s Search for Agents', 'dtd-accessible-to-agents' ),
			'file'          => __( '✗ A real file is in the way', 'dtd-accessible-to-agents' ),
			'blocked'       => __( '✗ Blocked by the web server', 'dtd-accessible-to-agents' ),
			'not_wordpress' => __( '✗ Not passed to WordPress', 'dtd-accessible-to-agents' ),
			'other_answer'  => __( '✗ Something else answers', 'dtd-accessible-to-agents' ),
			'error'         => __( '✗ Server error', 'dtd-accessible-to-agents' ),
		);
		$label = $labels[ $row['problem'] ] ?? $row['problem'];
		return $row['ok'] || ! $row['code'] ? $label : $label . ' (HTTP ' . $row['code'] . ')';
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( self::ACTION );
		set_transient( self::transient(), AgentAddresses::run(), HOUR_IN_SECONDS );
		wp_safe_redirect( SettingsPage::url( 'discovery' ) );
		exit;
	}
}
