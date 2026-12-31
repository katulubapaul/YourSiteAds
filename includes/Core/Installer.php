<?php
/**
 * Activation, deactivation and upgrades.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Core;

use YourSiteAds\Database\Schema;
use YourSiteAds\Settings\Settings;
use YourSiteAds\Tracking\Token;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	public const DB_OPTION = 'yoursiteads_db_version';

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Install for the current site.
	 */
	public static function install_site(): void {
		Schema::install();
		Capabilities::grant();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
		if ( ! get_option( Token::SECRET_OPTION ) ) {
			add_option( Token::SECRET_OPTION, bin2hex( random_bytes( 32 ) ), '', false );
		}
		update_option( self::DB_OPTION, YOURSITEADS_DB_VERSION, true );
		add_filter( 'cron_schedules', array( Cron::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		Cron::ensure_scheduled();
		delete_transient( \YourSiteAds\Delivery\DeliveryIndex::INDEX_KEY );
	}

	/**
	 * Run upgrades when the stored DB version is older.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_OPTION ) !== YOURSITEADS_DB_VERSION ) {
			self::install_site();
			do_action( 'yoursiteads_upgraded', YOURSITEADS_DB_VERSION );
		}
	}

	/**
	 * Deactivation hook: stop background jobs; keep data.
	 */
	public static function deactivate(): void {
		Cron::clear();
	}

	/**
	 * New multisite site.
	 *
	 * @param \WP_Site $site Site.
	 */
	public static function new_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( YOURSITEADS_FILE ) ) ) {
			switch_to_blog( (int) $site->blog_id );
			self::install_site();
			restore_current_blog();
		}
	}
}
