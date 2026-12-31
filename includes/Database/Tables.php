<?php
/**
 * Table name registry.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves prefixed table names.
 */
final class Tables {

	public const ADS           = 'yoursiteads_ads';
	public const CAMPAIGNS     = 'yoursiteads_campaigns';
	public const ADVERTISERS   = 'yoursiteads_advertisers';
	public const PLACEMENTS    = 'yoursiteads_placements';
	public const PLACEMENT_ADS = 'yoursiteads_placement_ads';
	public const EVENTS        = 'yoursiteads_events';
	public const STATS_DAILY   = 'yoursiteads_stats_daily';
	public const SHARE_LINKS   = 'yoursiteads_share_links';
	public const OPT_LOG       = 'yoursiteads_optimization_log';

	/**
	 * All logical table names.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::ADS,
			self::CAMPAIGNS,
			self::ADVERTISERS,
			self::PLACEMENTS,
			self::PLACEMENT_ADS,
			self::EVENTS,
			self::STATS_DAILY,
			self::SHARE_LINKS,
			self::OPT_LOG,
		);
	}

	/**
	 * Prefixed table name.
	 *
	 * @param string $table Logical name.
	 */
	public static function name( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . $table;
	}

	public static function ads(): string {
		return self::name( self::ADS );
	}

	public static function campaigns(): string {
		return self::name( self::CAMPAIGNS );
	}

	public static function advertisers(): string {
		return self::name( self::ADVERTISERS );
	}

	public static function placements(): string {
		return self::name( self::PLACEMENTS );
	}

	public static function placement_ads(): string {
		return self::name( self::PLACEMENT_ADS );
	}

	public static function events(): string {
		return self::name( self::EVENTS );
	}

	public static function stats_daily(): string {
		return self::name( self::STATS_DAILY );
	}

	public static function share_links(): string {
		return self::name( self::SHARE_LINKS );
	}

	public static function opt_log(): string {
		return self::name( self::OPT_LOG );
	}
}
