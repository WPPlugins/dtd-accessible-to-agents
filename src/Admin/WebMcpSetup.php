<?php
/**
 * "Setting up WebMCP" on the Search & MCP tab: whether the site is ready
 * (HTTPS, a working trial token), each token checked, and step by step how
 * to get a token from Chrome and Edge, or to try WebMCP without one.
 *
 * WebMCP is new, and browsers only switch it on for sites in its origin
 * trial, so a description under the field isn't enough help.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Admin;

use AccessibleToAgents\Mcp\OriginTrial;
use AccessibleToAgents\Mcp\WebMcp;

defined( 'ABSPATH' ) || exit;

final class WebMcpSetup {

	public function register(): void {
		add_action( 'accessible_to_agents_settings_tab_before', array( $this, 'render' ) );
	}

	/** Is everything in place: HTTPS and a token that works here? */
	public static function ready(): bool {
		return OriginTrial::site_is_https() && OriginTrial::has_working_token();
	}

	/**
	 * The box, on the Search & MCP tab.
	 *
	 * @param string $tab Settings tab.
	 */
	public function render( string $tab ): void {
		if ( 'search' !== $tab ) {
			return;
		}
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$register = 'https://' . $host;
		$tokens   = OriginTrial::tokens();
		?>
		<div class="accessible-to-agents-presets" id="webmcp-setup">
			<h2><?php esc_html_e( 'Setting up WebMCP', 'dtd-accessible-to-agents' ); ?></h2>
			<p><?php esc_html_e( 'WebMCP lets AI agents built into a browser (such as Gemini in Chrome) use your site\'s tools. It is new: Chrome and Edge only switch it on for sites in its "origin trial", which you join for free with a token for your site\'s address.', 'dtd-accessible-to-agents' ); ?></p>

			<ul class="ata-admin-list">
				<li>
					<?php if ( OriginTrial::site_is_https() ) : ?>
						<span class="ata-admin-yes">&#10003;</span> <?php esc_html_e( 'Your site uses HTTPS.', 'dtd-accessible-to-agents' ); ?>
					<?php else : ?>
						<span class="ata-admin-no">&#10007;</span>
						<?php
						/* translators: %s: the site's address */
						echo esc_html( sprintf( __( 'Your site\'s address is %s. Browsers only offer WebMCP on HTTPS pages: ask your host for an HTTPS certificate (most give one free), then change the address in Settings → General.', 'dtd-accessible-to-agents' ), OriginTrial::site_origin() ) );
						?>
					<?php endif; ?>
				</li>
				<?php if ( ! $tokens ) : ?>
					<li><span class="ata-admin-no">&#10007;</span> <?php esc_html_e( 'No trial token yet: follow the steps below.', 'dtd-accessible-to-agents' ); ?></li>
				<?php endif; ?>
				<?php foreach ( $tokens as $token ) : ?>
					<?php $check = OriginTrial::check( $token ); ?>
					<li>
						<?php if ( ! $check['problems'] ) : ?>
							<span class="ata-admin-yes">&#10003;</span>
							<?php
							/* translators: 1: address, 2: date */
							echo esc_html( sprintf( __( 'Token for %1$s, works until %2$s.', 'dtd-accessible-to-agents' ), $check['token']['origin'], wp_date( get_option( 'date_format' ), $check['token']['expiry'] ) ) );
							?>
						<?php else : ?>
							<span class="ata-admin-no">&#10007;</span>
							<?php echo esc_html( implode( ' ', $check['problems'] ) ); ?>
							<code><?php echo esc_html( substr( $token, 0, 12 ) . '…' ); ?></code>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				<li>
					<?php if ( WebMcp::enabled() ) : ?>
						<span class="ata-admin-yes">&#10003;</span> <?php esc_html_e( 'WebMCP tools for visitors are on (below).', 'dtd-accessible-to-agents' ); ?>
					<?php else : ?>
						<span class="ata-admin-muted">–</span> <?php esc_html_e( 'WebMCP tools for visitors are off (switch them on below). Add-ons that use WebMCP in wp-admin use the same token.', 'dtd-accessible-to-agents' ); ?>
					<?php endif; ?>
				</li>
			</ul>

			<details <?php echo self::ready() ? '' : 'open'; ?>>
				<summary><strong><?php esc_html_e( 'How to get a token', 'dtd-accessible-to-agents' ); ?></strong></summary>

				<h3><?php esc_html_e( 'Chrome', 'dtd-accessible-to-agents' ); ?></h3>
				<ol class="ata-admin-steps">
					<li>
						<?php
						printf(
							/* translators: %s: link to Chrome's origin trials page */
							esc_html__( 'Open %s and sign in with a Google account.', 'dtd-accessible-to-agents' ),
							'<a href="' . esc_url( OriginTrial::CHROME_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Chrome\'s origin trials', 'dtd-accessible-to-agents' ) . '</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Find "WebMCP" in the list of active trials and press Register.', 'dtd-accessible-to-agents' ); ?></li>
					<li>
						<?php
						printf(
							/* translators: %s: the site's address */
							esc_html__( 'For "Web origin", enter exactly %s. Leave the third-party option unticked. Tick "match all subdomains" only if the site also runs on other subdomains, such as www.', 'dtd-accessible-to-agents' ),
							'<code>' . esc_html( $register ) . '</code>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Accept the terms and press Register. Copy the token it shows (a long line of letters and numbers).', 'dtd-accessible-to-agents' ); ?></li>
					<li><?php esc_html_e( 'Paste it into "WebMCP origin trial tokens" below and press Save Changes. The checks above then say whether it works for this site.', 'dtd-accessible-to-agents' ); ?></li>
				</ol>

				<h3><?php esc_html_e( 'Microsoft Edge (optional)', 'dtd-accessible-to-agents' ); ?></h3>
				<p>
					<?php
					printf(
						/* translators: %s: link to Edge's origin trials page */
						esc_html__( 'Edge runs its own trial. Register the same address on %s and paste that token on a new line, under Chrome\'s.', 'dtd-accessible-to-agents' ),
						'<a href="' . esc_url( OriginTrial::EDGE_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Microsoft Edge\'s origin trials', 'dtd-accessible-to-agents' ) . '</a>'
					);
					?>
				</p>

				<h3><?php esc_html_e( 'Trying it without a token', 'dtd-accessible-to-agents' ); ?></h3>
				<p><?php esc_html_e( 'In your own Chrome only: open chrome://flags/#enable-webmcp-testing, set it to Enabled and relaunch Chrome. Then add Chrome\'s "Model Context Tool Inspector" extension to see the tools on any page of your site and run them yourself. The page must still be on HTTPS.', 'dtd-accessible-to-agents' ); ?></p>

				<p class="description"><?php esc_html_e( 'Tokens stop working when the trial ends (the date is shown above once you\'ve added one). When WebMCP becomes a normal browser feature, no token is needed.', 'dtd-accessible-to-agents' ); ?></p>
			</details>
		</div>
		<?php
	}
}
