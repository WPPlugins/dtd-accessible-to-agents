<?php
/**
 * Plugin bootstrap: wires each feature into WordPress.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents;

use AccessibleToAgents\Settings\Schema;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Hook everything up. Runs on plugins_loaded. */
	public static function boot(): void {
		// Registered everywhere (not just wp-admin) so every save is sanitised,
		// including saves from WP-CLI and code.
		add_action( 'init', array( Settings::class, 'register' ) );

		Markdown\Cache::register();
		( new Delivery\Router() )->register();
		( new Discovery\BusinessFacts() )->register();
		( new Discovery\Ard() )->register();
		( new Policy\ContentSignal() )->register();
		( new Policy\License() )->register();
		( new Policy\CrawlerManager() )->register();
		( new Policy\RobotsFile() )->register();
		( new Editor\PostMeta() )->register();
		( new Editor\PreviewRoute() )->register();
		( new Editor\EditorPanel() )->register();
		( new Health\SiteHealth() )->register();
		( new Insights\Stats() )->register();
		( new Insights\QueryLog() )->register();
		( new Insights\Tracker() )->register();
		( new Search\Index() )->register();
		( new Search\Credentials() )->register();
		( new Search\AskEndpoint() )->register();
		( new Mcp\Tools() )->register();
		( new Mcp\Server() )->register();
		( new Mcp\WebMcp() )->register();

		if ( is_admin() ) {
			( new Admin\SettingsPage() )->register();
			( new Admin\AddressCheck() )->register();
			( new Admin\WebMcpSetup() )->register();
			( new Discovery\LlmsConflict() )->register();
			( new Insights\Dashboard() )->register();
			( new Search\SearchAdmin() )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'accessible-to-agents', Cli\Commands::class );
		}
	}

	/** Activation: save the Recommended preset on first install. */
	public static function activate(): void {
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Schema::defaults() );
		}
		set_transient( 'accessible_to_agents_activated', 1, DAY_IN_SECONDS );

		Delivery\Router::add_rewrite_rules();
		flush_rewrite_rules();

		Insights\Stats::install();
		Insights\QueryLog::install();
		Search\Index::install();
		Search\Index::start_rebuild();
	}

	/** Deactivation: drop our rewrite rules. Stored data is kept (see uninstall.php). */
	public static function deactivate(): void {
		// Take our block out of a robots.txt file, leaving the file as it was.
		Policy\RobotsFile::remove();

		// WordPress rebuilds the rules on the next request, without ours.
		delete_option( 'rewrite_rules' );

		wp_clear_scheduled_hook( Insights\Stats::CLEANUP_HOOK );
		wp_clear_scheduled_hook( Search\Index::BATCH_HOOK );
		wp_unschedule_hook( Search\Index::POST_HOOK );
	}
}
