<?php
/**
 * Finds anything that stops our /llms.txt being seen, and fixes it when the
 * admin asks:
 *
 *   - Yoast SEO's llms.txt feature: writes a real llms.txt file to the site
 *     root, which the web server sends without running WordPress, so no
 *     plugin can take priority over it.
 *   - Rank Math's llms.txt module.
 *   - Any other llms.txt file in the site root (hand-made, or left behind).
 *
 * Shown as a notice on every admin screen (admins only), because most sites
 * run Yoast and won't otherwise know. Each admin can dismiss it; it comes back
 * if the conflict changes (say Yoast's llms.txt is switched on again).
 *
 * "Fix" switches the other plugin's feature off through its own setting (Yoast
 * then removes its own file), and moves any file that's left to
 * uploads/accessible-to-agents/.
 * Nothing happens without the admin clicking the button.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Discovery;

use AccessibleToAgents\Admin\SettingsPage;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class LlmsConflict {

	private const ACTION         = 'accessible_to_agents_fix_llms_txt';
	private const DISMISS_ACTION = 'accessible_to_agents_dismiss_llms_txt';

	/** User meta: which set of conflicts this admin dismissed. */
	private const DISMISSED_META = 'accessible_to_agents_llms_notice_dismissed';

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_fix' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
	}

	/**
	 * What is in the way, as a list of human-readable reasons. Empty when nothing is.
	 *
	 * @return array<string,string> Conflict id ("yoast", "rank_math", "file") => description.
	 */
	public static function conflicts(): array {
		$conflicts = array();
		if ( self::yoast_enabled() ) {
			$conflicts['yoast'] = __( 'Yoast SEO is generating llms.txt. It writes a real file to your site\'s root folder, which the web server sends instead of this plugin\'s llms.txt.', 'dtd-accessible-to-agents' );
		}
		if ( self::rank_math_enabled() ) {
			$conflicts['rank_math'] = __( 'Rank Math\'s llms.txt module is active, and answers /llms.txt instead of this plugin.', 'dtd-accessible-to-agents' );
		}
		if ( ! isset( $conflicts['yoast'] ) && self::root_files() ) {
			$conflicts['file'] = __( 'There is an llms.txt file in your site\'s root folder. The web server sends it instead of this plugin\'s llms.txt.', 'dtd-accessible-to-agents' );
		}
		return $conflicts;
	}

	/**
	 * Switch the other llms.txt off. Returns what was done, for the admin notice.
	 *
	 * @return string[] Steps taken.
	 */
	public static function fix(): array {
		$done = array();

		if ( self::yoast_enabled() ) {
			// Yoast watches its own option: switching it off stops its weekly
			// rebuild and deletes its file (if nobody has edited it).
			$yoast                    = (array) get_option( 'wpseo' );
			$yoast['enable_llms_txt'] = false;
			update_option( 'wpseo', $yoast );
			$done[] = __( 'Switched off Yoast SEO\'s llms.txt.', 'dtd-accessible-to-agents' );
		}

		if ( self::rank_math_enabled() ) {
			$modules = array_values( array_diff( (array) get_option( 'rank_math_modules' ), array( 'llms-txt' ) ) );
			update_option( 'rank_math_modules', $modules );
			$done[] = __( 'Switched off Rank Math\'s llms.txt module.', 'dtd-accessible-to-agents' );
		}

		// Anything still in the root folder (hand-made, or edited so Yoast left it):
		// moved out of the way, into this plugin's folder in uploads, so nothing is lost.
		foreach ( self::root_files() as $file ) {
			$backup = self::backup_path();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- A plain move, no WP_Filesystem credentials needed.
			if ( '' !== $backup && @rename( $file, $backup ) ) {
				/* translators: %s: where the file is now, e.g. wp-content/uploads/accessible-to-agents/llms-20261205-101500.txt */
				$done[] = sprintf( __( 'Moved the llms.txt file in your root folder to %s.', 'dtd-accessible-to-agents' ), self::relative( $backup ) );
			} else {
				$done[] = __( 'Could not move the llms.txt file in your root folder (no permission). Delete or rename it with your host\'s file manager or FTP.', 'dtd-accessible-to-agents' );
			}
		}

		return $done;
	}

	/** Admin notice, on every admin screen, while our llms.txt is hidden. */
	public function render_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! Settings::enabled( 'llms_txt' ) ) {
			return;
		}

		// What the fix button did (shown once, after the redirect).
		$fixed = get_transient( 'accessible_to_agents_llms_fix_' . get_current_user_id() );
		if ( is_array( $fixed ) && $fixed ) {
			delete_transient( 'accessible_to_agents_llms_fix_' . get_current_user_id() );
			echo '<div class="notice notice-success is-dismissible"><p>' . implode( '<br>', array_map( 'esc_html', $fixed ) ) . '</p></div>';
		}

		$conflicts = self::conflicts();
		if ( ! $conflicts || get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) === self::signature( $conflicts ) ) {
			return;
		}
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'Accessible to Agents: AI agents can\'t see your llms.txt', 'dtd-accessible-to-agents' ); ?></strong></p>
			<?php foreach ( $conflicts as $reason ) : ?>
				<p><?php echo esc_html( $reason ); ?></p>
			<?php endforeach; ?>
			<p><?php esc_html_e( 'This plugin\'s llms.txt lists all your included content and points agents to your Markdown pages, search and MCP server.', 'dtd-accessible-to-agents' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php submit_button( __( 'Use Accessible to Agents\' llms.txt', 'dtd-accessible-to-agents' ), 'secondary', 'submit', false ); ?>
			</form>
			<p class="description">
				<?php esc_html_e( 'Switches the other llms.txt off in that plugin\'s own settings, and moves any leftover llms.txt file into your uploads folder. You can switch it back on there at any time.', 'dtd-accessible-to-agents' ); ?>
				<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'dtd-accessible-to-agents' ); ?></a>
			</p>
		</div>
		<?php
	}

	/** The "Use Accessible to Agents' llms.txt" button. */
	public function handle_fix(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( self::ACTION );

		set_transient( 'accessible_to_agents_llms_fix_' . get_current_user_id(), self::fix(), MINUTE_IN_SECONDS * 5 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : SettingsPage::url( 'discovery' ) );
		exit;
	}

	/** "Dismiss": hide the notice for this admin until the conflict changes. */
	public function handle_dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( self::DISMISS_ACTION );

		update_user_meta( get_current_user_id(), self::DISMISSED_META, self::signature( self::conflicts() ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Identifies a set of conflicts, so a dismissal only lasts while nothing changes.
	 *
	 * @param array<string,string> $conflicts From conflicts().
	 */
	private static function signature( array $conflicts ): string {
		return implode( ',', array_keys( $conflicts ) );
	}

	/** Yoast is active and its llms.txt setting is on (the setting stays saved after Yoast is deactivated). */
	private static function yoast_enabled(): bool {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return false;
		}
		$yoast = get_option( 'wpseo' );
		return is_array( $yoast ) && ! empty( $yoast['enable_llms_txt'] );
	}

	private static function rank_math_enabled(): bool {
		if ( ! class_exists( '\\RankMath' ) ) {
			return false;
		}
		$modules = get_option( 'rank_math_modules' );
		return is_array( $modules ) && in_array( 'llms-txt', $modules, true );
	}

	/**
	 * Where to keep a copy of a moved llms.txt: a new file in
	 * uploads/accessible-to-agents/, or "" when that folder can't be made.
	 */
	private static function backup_path(): string {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$folder = trailingslashit( $uploads['basedir'] ) . 'accessible-to-agents';
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}
		return $folder . '/' . wp_unique_filename( $folder, 'llms-' . gmdate( 'Ymd-His' ) . '.txt' );
	}

	/**
	 * A path inside the site, shown from the site's root folder (for messages).
	 *
	 * @param string $path Full path.
	 */
	private static function relative( string $path ): string {
		$root = trailingslashit( wp_normalize_path( self::home_path() ) );
		$path = wp_normalize_path( $path );
		return str_starts_with( $path, $root ) ? substr( $path, strlen( $root ) ) : $path;
	}

	/** The folder the site's address points at (where /llms.txt would be served from). */
	private static function home_path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return get_home_path();
	}

	/**
	 * A real llms.txt file the web server would serve instead of ours: in the
	 * folder the site's address points at (WordPress's own folder, or the one
	 * above it when WordPress lives in a subfolder).
	 *
	 * @return string[] Paths.
	 */
	private static function root_files(): array {
		$file = trailingslashit( self::home_path() ) . 'llms.txt';
		return is_file( $file ) ? array( $file ) : array();
	}
}
