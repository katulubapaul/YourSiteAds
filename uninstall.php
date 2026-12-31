<?php
/**
 * Uninstall: removes data only if "Delete data on uninstall" is enabled.
 *
 * @package YourWordpressAd
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 */
function ywa_uninstall_site(): void {
	global $wpdb;
	$settings = get_option( 'ywa_settings', array() );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}
	$tables = array( 'ywa_ads', 'ywa_campaigns', 'ywa_advertisers', 'ywa_placements', 'ywa_placement_ads', 'ywa_events', 'ywa_stats_daily', 'ywa_share_links', 'ywa_optimization_log' );
	foreach ( $tables as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	foreach ( array( 'ywa_settings', 'ywa_db_version', 'ywa_secret', 'ywa_daily_salt', 'ywa_last_aggregated_event', 'ywa_aggregation_lock' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'ywa_delivery_index' );
	delete_transient( 'ywa_delivery_counters' );
	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'ywa_manage_ads' );
		$role->remove_cap( 'ywa_view_reports' );
	}
	wp_clear_scheduled_hook( 'ywa_aggregate_events' );
	wp_clear_scheduled_hook( 'ywa_daily_maintenance' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $ywa_site_id ) {
		switch_to_blog( (int) $ywa_site_id );
		ywa_uninstall_site();
		restore_current_blog();
	}
} else {
	ywa_uninstall_site();
}
