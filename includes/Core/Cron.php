<?php
/**
 * Background jobs via WP-Cron.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Core;

use YourSiteAds\Analytics\Aggregator;
use YourSiteAds\Analytics\Retention;
use YourSiteAds\Optimization\OptimizationLog;
use YourSiteAds\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Cron scheduling.
 */
class Cron {

	public const AGGREGATE_HOOK   = 'yoursiteads_aggregate_events';
	public const MAINTENANCE_HOOK = 'yoursiteads_daily_maintenance';
	public const SCHEDULE         = 'yoursiteads_five_minutes';

	public function __construct(
		private Aggregator $aggregator,
		private Retention $retention,
		private OptimizationLog $log,
		private Settings $settings
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::AGGREGATE_HOOK, array( $this, 'aggregate' ) );
		add_action( self::MAINTENANCE_HOOK, array( $this, 'maintenance' ) );
		add_action( 'init', array( self::class, 'ensure_scheduled' ) );
	}

	/**
	 * Custom schedule.
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ): array {
		$schedules                   = (array) $schedules;
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (YourSiteAds)', 'yoursiteads' ),
		);
		return $schedules;
	}

	/**
	 * Schedule events if missing.
	 */
	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::AGGREGATE_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::AGGREGATE_HOOK );
		}
		if ( ! wp_next_scheduled( self::MAINTENANCE_HOOK ) ) {
			wp_schedule_event( strtotime( 'tomorrow 03:17 UTC' ), 'daily', self::MAINTENANCE_HOOK );
		}
	}

	/**
	 * Unschedule.
	 */
	public static function clear(): void {
		wp_clear_scheduled_hook( self::AGGREGATE_HOOK );
		wp_clear_scheduled_hook( self::MAINTENANCE_HOOK );
	}

	/**
	 * Aggregation job.
	 */
	public function aggregate(): void {
		$this->aggregator->run();
	}

	/**
	 * Daily maintenance: aggregate, prune, optional auto-optimization.
	 */
	public function maintenance(): void {
		$this->aggregator->run();
		$this->retention->run();
		if ( $this->settings->bool( 'optimization_auto' ) ) {
			$this->log->auto_apply();
		}
	}
}
