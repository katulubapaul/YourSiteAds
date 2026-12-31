<?php
/**
 * Uninstall: removes data only if "Delete data on uninstall" is enabled.
 *
 * @package YourSiteAds
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 */
function yoursiteads_uninstall_site(): void {
	global $wpdb;
	$settings = get_option( 'yoursiteads_settings', array() );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}
	$tables = array( 'yoursiteads_ads', 'yoursiteads_campaigns', 'yoursiteads_advertisers', 'yoursiteads_placements', 'yoursiteads_placement_ads', 'yoursiteads_events', 'yoursiteads_stats_daily', 'yoursiteads_share_links', 'yoursiteads_optimization_log' );
	foreach ( $tables as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	foreach ( array( 'yoursiteads_settings', 'yoursiteads_db_version', 'yoursiteads_secret', 'yoursiteads_daily_salt', 'yoursiteads_last_aggregated_event', 'yoursiteads_aggregation_lock' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'yoursiteads_delivery_index' );
	delete_transient( 'yoursiteads_delivery_counters' );
	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'yoursiteads_manage_ads' );
		$role->remove_cap( 'yoursiteads_view_reports' );
	}
	wp_clear_scheduled_hook( 'yoursiteads_aggregate_events' );
	wp_clear_scheduled_hook( 'yoursiteads_daily_maintenance' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $yoursiteads_site_id ) {
		switch_to_blog( (int) $yoursiteads_site_id );
		yoursiteads_uninstall_site();
		restore_current_blog();
	}
} else {
	yoursiteads_uninstall_site();
}
