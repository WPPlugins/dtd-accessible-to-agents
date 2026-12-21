<?php
/**
 * Plugin Name:       DTD: Accessible to Agents
 * Plugin URI:        https://accessibletoagents.com
 * Description:       Make your site easy and safe for AI agents to read, and see how AI uses your content.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Danny The Dev
 * License:           GPL-2.0-or-later
 * Text Domain:       dtd-accessible-to-agents
 *
 * @package AccessibleToAgents
 */

defined( 'ABSPATH' ) || exit;

define( 'ACCESSIBLE_TO_AGENTS_VERSION', '0.1.0' );
define( 'ACCESSIBLE_TO_AGENTS_FILE', __FILE__ );
define( 'ACCESSIBLE_TO_AGENTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACCESSIBLE_TO_AGENTS_URL', plugin_dir_url( __FILE__ ) );

// Where people can support development. Shown as a "Donate" link on the
// Plugins screen and one line on the settings page; empty hides both.
define( 'ACCESSIBLE_TO_AGENTS_DONATE_URL', 'https://ko-fi.com/dannythedev' );

// Composer autoloader. Without it nothing works, so tell the admin and stop.
if ( ! file_exists( ACCESSIBLE_TO_AGENTS_DIR . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			esc_html_e( 'Accessible to Agents is missing its dependencies. Run "composer install" in the plugin folder.', 'dtd-accessible-to-agents' );
			echo '</p></div>';
		}
	);
	return;
}

require_once ACCESSIBLE_TO_AGENTS_DIR . 'vendor/autoload.php';

register_activation_hook( __FILE__, array( \AccessibleToAgents\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \AccessibleToAgents\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \AccessibleToAgents\Plugin::class, 'boot' ) );
