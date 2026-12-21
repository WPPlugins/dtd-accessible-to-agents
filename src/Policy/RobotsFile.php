<?php
/**
 * A real robots.txt file on the server (made by Yoast's file editor, the host
 * or a developer) is sent by the web server before WordPress runs, so the AI
 * crawler rules added to WordPress's own robots.txt never reach crawlers.
 *
 * With the admin's go-ahead, this adds the rules to that file inside a marked
 * block, using WordPress's insert_with_markers() (as caching plugins do for
 * .htaccess):
 *
 *   # BEGIN Accessible to Agents
 *   ...
 *   # END Accessible to Agents
 *
 * Nothing outside the markers is ever changed. Once added, the block is kept
 * up to date when settings change, and removed when the plugin is deactivated
 * or the crawler manager is switched off. Bots the file already has its own
 * rules for are left alone. When the file can't be written, the notice shows
 * the block to copy in by hand.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Policy;

use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class RobotsFile {

	/** Marker name: the block is "# BEGIN Accessible to Agents" ... "# END Accessible to Agents". */
	private const MARKER = 'Accessible to Agents';

	private const ACTION         = 'accessible_to_agents_add_robots_rules';
	private const DISMISS_ACTION = 'accessible_to_agents_dismiss_robots_notice';
	private const DISMISSED_META = 'accessible_to_agents_robots_notice_dismissed';

	/** Option: our block was added once, so if it disappears (a deploy, an editor) we say so. */
	private const ADDED_OPTION = 'accessible_to_agents_robots_block_added';

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_add' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
		// Keep an existing block in step with the settings (and with new bots after updates).
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'refresh' ) );
		add_action( 'add_option_' . Settings::OPTION, array( self::class, 'refresh' ) );
		add_action( 'accessible_to_agents_cleanup_stats', array( self::class, 'refresh' ) ); // Daily.
	}

	/** Full path of a robots.txt file at the site root ("" when there is none). */
	public static function path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$path = trailingslashit( get_home_path() ) . 'robots.txt';
		return is_file( $path ) ? $path : '';
	}

	/** Does the file already contain our block? */
	public static function has_block(): bool {
		$path = self::path();
		return '' !== $path && str_contains( (string) file_get_contents( $path ), '# BEGIN ' . self::MARKER ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
	}

	/**
	 * Bots the file already names outside our block. Crawlers merge every group
	 * that names them, and an "Allow" there could cancel our "Disallow", so these
	 * are left out of our block and listed for the admin instead.
	 *
	 * @return string[] User-agent tokens as written in our bot list.
	 */
	public static function bots_already_in_file(): array {
		$path = self::path();
		if ( '' === $path ) {
			return array();
		}
		$content = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$content = (string) preg_replace( '/# BEGIN ' . preg_quote( self::MARKER, '/' ) . '.*?# END ' . preg_quote( self::MARKER, '/' ) . '/s', '', $content );

		preg_match_all( '/^\s*User-agent:\s*(\S+)/mi', $content, $matches );
		$named = array_map( 'strtolower', $matches[1] );

		$found = array();
		foreach ( Bots::all() as $bot ) {
			if ( in_array( strtolower( $bot['token'] ), $named, true ) ) {
				$found[] = $bot['token'];
			}
		}
		return $found;
	}

	/**
	 * The lines that go between the markers: Content-Signal and the licence
	 * for all crawlers, then the AI crawler rules. A second "User-agent: *"
	 * group is fine: crawlers combine groups for the same user agent (RFC 9309).
	 * (The block is added at the end of the file, so the licence goes in that
	 * group rather than on a line of its own, which would join the group above it.)
	 *
	 * @return string[] Lines.
	 */
	public static function block_lines(): array {
		$for_all = array();
		$signal  = ContentSignal::header_value();
		if ( $signal ) {
			$for_all[] = 'Content-Signal: ' . $signal;
		}
		if ( License::enabled() ) {
			$for_all[] = 'License: ' . License::url();
		}
		$block = $for_all ? "User-agent: *\n" . implode( "\n", $for_all ) . "\n\n" : '';
		$block .= CrawlerManager::rules_block( Settings::all(), self::bots_already_in_file() );
		return explode( "\n", rtrim( $block ) );
	}

	/** Can WordPress write to the file? */
	public static function writable(): bool {
		$path = self::path();
		return '' !== $path && wp_is_writable( $path );
	}

	/** Add (or update) our block. Returns false if the file couldn't be written. */
	public static function write(): bool {
		$path = self::path();
		if ( '' === $path || ! self::writable() ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/misc.php';

		// WordPress's standard note says to change the lines "via WordPress filters":
		// tell site owners where they actually change them.
		$note = static fn() => array(
			__( '# Added by the Accessible to Agents plugin. Change these rules under', 'dtd-accessible-to-agents' ),
			__( '# Accessible to Agents → Settings → Policy: edits made here are overwritten.', 'dtd-accessible-to-agents' ),
		);
		add_filter( 'insert_with_markers_inline_instructions', $note );
		$written = (bool) insert_with_markers( $path, self::MARKER, self::block_lines() );
		remove_filter( 'insert_with_markers_inline_instructions', $note );
		if ( $written ) {
			update_option( self::ADDED_OPTION, 1, false );
		}
		return $written;
	}

	/** Take our block out of the file, markers included, leaving everything else as it was. */
	public static function remove(): void {
		delete_option( self::ADDED_OPTION );
		if ( ! self::has_block() || ! self::writable() ) {
			return;
		}
		$path    = self::path();
		$content = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$content = (string) preg_replace( '/\n*# BEGIN ' . preg_quote( self::MARKER, '/' ) . '.*?# END ' . preg_quote( self::MARKER, '/' ) . '\n?/s', "\n", $content );
		file_put_contents( $path, rtrim( $content ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Same file insert_with_markers() wrote.
	}

	/**
	 * Settings changed (or the daily check): update a block that's already
	 * there, or remove it when the crawler manager is off. Never adds one
	 * without the admin's go-ahead.
	 */
	public static function refresh(): void {
		if ( ! self::has_block() ) {
			return;
		}
		Settings::enabled( 'crawler_manager' ) && get_option( 'blog_public' ) ? self::write() : self::remove();
	}

	/** Is there a file our rules aren't in, while they should be? */
	public static function needs_rules(): bool {
		return Settings::enabled( 'crawler_manager' ) && (bool) get_option( 'blog_public' ) && '' !== self::path() && ! self::has_block();
	}

	/** Admin notice on every admin screen while a robots.txt file is hiding our rules. */
	public function render_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$result = get_transient( 'accessible_to_agents_robots_result_' . get_current_user_id() );
		if ( is_string( $result ) && '' !== $result ) {
			delete_transient( 'accessible_to_agents_robots_result_' . get_current_user_id() );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $result ) . '</p></div>';
		}

		if ( ! self::needs_rules() || get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) === self::notice_signature() ) {
			return;
		}
		$was_removed = (bool) get_option( self::ADDED_OPTION );
		$already     = self::bots_already_in_file();
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'Accessible to Agents: your AI crawler rules aren\'t reaching crawlers', 'dtd-accessible-to-agents' ); ?></strong></p>
			<?php if ( $was_removed ) : ?>
				<p><?php esc_html_e( 'The AI crawler rules this plugin added to your robots.txt file are no longer there. The file was probably replaced by a deploy, a backup restore or an editor.', 'dtd-accessible-to-agents' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Your site has a robots.txt file on the server (made by an SEO plugin\'s file editor, your host or a developer). The web server sends that file instead of WordPress\'s robots.txt, so the AI crawler rules and Content-Signal from this plugin are never seen.', 'dtd-accessible-to-agents' ); ?></p>
			<?php endif; ?>
			<?php if ( $already ) : ?>
				<p>
					<?php
					/* translators: %s: list of crawler names */
					echo esc_html( sprintf( __( 'Your file already has its own rules for: %s. Those are left as they are.', 'dtd-accessible-to-agents' ), implode( ', ', $already ) ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( self::writable() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<?php submit_button( __( 'Add our rules to robots.txt', 'dtd-accessible-to-agents' ), 'secondary', 'submit', false ); ?>
				</form>
				<p class="description">
					<?php esc_html_e( 'Adds a marked block ("# BEGIN Accessible to Agents" … "# END Accessible to Agents") to the end of the file. Nothing else in the file changes. The block is kept up to date with your settings and removed if you deactivate the plugin.', 'dtd-accessible-to-agents' ); ?>
					<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'dtd-accessible-to-agents' ); ?></a>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'WordPress can\'t write to the file, so add these lines to the end of it yourself (with your host\'s file manager or FTP):', 'dtd-accessible-to-agents' ); ?></p>
				<textarea class="large-text code" rows="8" readonly onclick="this.select()"><?php echo esc_textarea( implode( "\n", array_merge( array( '# BEGIN ' . self::MARKER ), self::block_lines(), array( '# END ' . self::MARKER ) ) ) ); ?></textarea>
				<p class="description">
					<?php esc_html_e( 'Pasted lines don\'t update themselves: copy them again after changing the crawler settings.', 'dtd-accessible-to-agents' ); ?>
					<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'dtd-accessible-to-agents' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The "Add our rules to robots.txt" button. */
	public function handle_add(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$message = self::write()
			? __( 'The AI crawler rules were added to your robots.txt file.', 'dtd-accessible-to-agents' )
			: __( 'Your robots.txt file could not be written. Add the lines shown in the notice by hand.', 'dtd-accessible-to-agents' );
		set_transient( 'accessible_to_agents_robots_result_' . get_current_user_id(), $message, MINUTE_IN_SECONDS * 5 );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * What a dismissal applies to. It changes when our block, once added, goes
	 * missing, so a dismissed notice comes back to report that.
	 */
	private static function notice_signature(): string {
		return md5( self::path() . ( get_option( self::ADDED_OPTION ) ? '|removed' : '' ) );
	}

	/** "Dismiss": hide the notice for this admin (until the situation changes). */
	public function handle_dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( self::DISMISS_ACTION );

		update_user_meta( get_current_user_id(), self::DISMISSED_META, self::notice_signature() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
