<?php
/**
 * Data retention.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Analytics;

use YourWordpressAd\Core\Clock;
use YourWordpressAd\Database\Tables;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prunes raw events and (optionally) old daily stats.
 */
class Retention {

	public function __construct( private Settings $settings ) {}

	/**
	 * Run pruning.
	 *
	 * @return array{events:int, stats:int, share_links:int}
	 */
	public function run(): array {
		global $wpdb;
		$events = Tables::events();
		$stats  = Tables::stats_daily();
		$share  = Tables::share_links();
		$cursor = (int) get_option( Aggregator::CURSOR_OPTION, 0 );

		$days   = max( 1, $this->settings->int( 'raw_retention_days' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', Clock::local_ts() - $days * DAY_IN_SECONDS );
		$pruned = array(
			'events'      => 0,
			'stats'       => 0,
			'share_links' => 0,
		);

		// Only delete events that were already aggregated, in chunks to avoid long locks.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		do {
			$n                 = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s AND id <= %d LIMIT 10000', $events, $cutoff, $cursor ) );
			$pruned['events'] += $n;
		} while ( 10000 === $n );

		$stats_days = $this->settings->int( 'stats_retention_days' );
		if ( $stats_days > 0 ) {
			$pruned['stats'] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE stat_date < %s', $stats, Clock::date_offset( -$stats_days ) ) );
		}

		// Remove share links that expired more than 30 days ago.
		$pruned['share_links'] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at IS NOT NULL AND expires_at < %s', $share, gmdate( 'Y-m-d H:i:s', Clock::local_ts() - 30 * DAY_IN_SECONDS ) ) );
		// phpcs:enable

		do_action( 'ywa_retention_completed', $pruned );
		return $pruned;
	}
}
