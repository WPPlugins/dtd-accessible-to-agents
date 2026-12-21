<?php
/**
 * Remove everything Accessible to Agents stored when the plugin is deleted.
 *
 * @package AccessibleToAgents
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Options.
delete_option( 'accessible_to_agents_settings' );
delete_option( 'accessible_to_agents_db_version' );
delete_option( 'accessible_to_agents_cache_generation' );
delete_option( 'accessible_to_agents_rules_version' );
delete_option( 'accessible_to_agents_search_db_version' );
delete_option( 'accessible_to_agents_search_cursor' );
delete_option( 'accessible_to_agents_search_lock' );
delete_option( 'accessible_to_agents_search_error' );
delete_option( 'accessible_to_agents_secrets' ); // Encrypted API keys.
delete_option( 'accessible_to_agents_queries_db_version' );
delete_option( 'accessible_to_agents_content_changed' );
delete_option( 'accessible_to_agents_robots_block_added' );
delete_transient( 'accessible_to_agents_activated' );

// Cached Markdown and listings (transients all start with "accessible_to_agents_").
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off cleanup on uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_accessible_to_agents_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_accessible_to_agents_' ) . '%'
	)
);

// Post meta written by the editor fields.
foreach ( array( 'accessible_to_agents_summary', 'accessible_to_agents_key_facts', 'accessible_to_agents_faqs', 'accessible_to_agents_exclude' ) as $accessible_to_agents_meta_key ) {
	delete_post_meta_by_key( $accessible_to_agents_meta_key );
}

// Insights table.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is not user input.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}accessible_to_agents_stats, {$wpdb->prefix}accessible_to_agents_queries" );

// Per-admin dismissal of the "another llms.txt is in the way" notice.
delete_metadata( 'user', 0, 'accessible_to_agents_llms_notice_dismissed', '', true );
delete_metadata( 'user', 0, 'accessible_to_agents_robots_notice_dismissed', '', true );

// Search index tables.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are not user input.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}accessible_to_agents_search, {$wpdb->prefix}accessible_to_agents_vectors" );

// Scheduled cleanup.
wp_clear_scheduled_hook( 'accessible_to_agents_cleanup_stats' );
wp_clear_scheduled_hook( 'accessible_to_agents_index_batch' );
wp_unschedule_hook( 'accessible_to_agents_index_post' );

// Our rewrite rules are gone once the plugin files are, so rebuild them.
delete_option( 'rewrite_rules' );
