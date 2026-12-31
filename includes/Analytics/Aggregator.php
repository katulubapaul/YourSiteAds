<?php
/**
 * Incremental aggregation of raw events into daily statistics.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Analytics;

use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregator.
 */
class Aggregator {

	public const CURSOR_OPTION = 'ywa_last_aggregated_event';
	public const LOCK_OPTION   = 'ywa_aggregation_lock';

	/**
	 * Max events per batch, to keep each run short.
	 */
	public const BATCH = 50000;

	/**
	 * Run aggregation until caught up (bounded number of batches).
	 *
	 * @param int $max_batches Max batches.
	 * @return int Number of events aggregated.
	 */
	public function run( int $max_batches = 20 ): int {
		if ( ! $this->lock() ) {
			return 0;
		}
		$total = 0;
		try {
			for ( $i = 0; $i < $max_batches; $i++ ) {
				$n      = $this->batch();
				$total += $n;
				if ( $n < self::BATCH ) {
					break;
				}
			}
		} finally {
			$this->unlock();
		}
		if ( $total > 0 ) {
			/**
			 * Fires after new events were aggregated.
			 *
			 * @param int $total Number of events.
			 */
			do_action( 'ywa_aggregated', $total );
		}
		return $total;
	}

	/**
	 * Aggregate one batch.
	 *
	 * @return int Events processed.
	 */
	private function batch(): int {
		global $wpdb;
		$events = Tables::events();
		$stats  = Tables::stats_daily();
		$ads    = Tables::ads();
		$last   = (int) get_option( self::CURSOR_OPTION, 0 );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		/**
		 * Seconds an event must be old before it is aggregated. This guarantees
		 * that rows with lower auto-increment IDs are committed before the cursor moves past them.
		 *
		 * @param int $seconds Seconds.
		 */
		$settle = max( 0, (int) apply_filters( 'ywa_aggregation_settle_seconds', 10 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', \YourWordpressAd\Core\Clock::local_ts() - $settle );

		$max = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM (SELECT id FROM {$events} WHERE id > %d AND created_at <= %s ORDER BY id LIMIT %d) t", $last, $cutoff, self::BATCH ) );
		if ( $max <= $last ) {
			return 0;
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$events} WHERE id > %d AND id <= %d", $last, $max ) );

		/**
		 * Whether to wrap a batch in a database transaction (disable inside test transactions).
		 *
		 * @param bool $use Use a transaction.
		 */
		$use_tx = (bool) apply_filters( 'ywa_aggregation_use_transaction', true );
		if ( $use_tx ) {
			$wpdb->query( 'START TRANSACTION' );
		}
		$ok = false !== $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$stats} (stat_date, ad_id, placement_id, device, impressions, unique_impressions, clicks)
				SELECT DATE(created_at), ad_id, placement_id, device, SUM(type = 1), SUM(type = 1 AND is_unique = 1), SUM(type = 2)
				FROM {$events} WHERE id > %d AND id <= %d AND type IN (1, 2)
				GROUP BY DATE(created_at), ad_id, placement_id, device
				ON DUPLICATE KEY UPDATE impressions = impressions + VALUES(impressions), unique_impressions = unique_impressions + VALUES(unique_impressions), clicks = clicks + VALUES(clicks)",
				$last,
				$max
			)
		);
		if ( $ok ) {
			$ok = false !== $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$ads} a JOIN (SELECT ad_id, SUM(type = 1) AS i, SUM(type = 2) AS c FROM {$events} WHERE id > %d AND id <= %d GROUP BY ad_id) e ON e.ad_id = a.id
					SET a.total_impressions = a.total_impressions + e.i, a.total_clicks = a.total_clicks + e.c",
					$last,
					$max
				)
			);
		}
		// phpcs:enable
		if ( ! $ok ) {
			if ( $use_tx ) {
				$wpdb->query( 'ROLLBACK' );
			}
			return 0;
		}
		update_option( self::CURSOR_OPTION, $max, false );
		if ( $use_tx ) {
			$wpdb->query( 'COMMIT' );
		}
		return $count;
	}

	/**
	 * Acquire a lock (expires after 10 minutes in case a run dies).
	 */
	private function lock(): bool {
		$now = time();
		if ( add_option( self::LOCK_OPTION, $now, '', false ) ) {
			return true;
		}
		$held = (int) get_option( self::LOCK_OPTION );
		if ( $held && $now - $held > 10 * MINUTE_IN_SECONDS ) {
			update_option( self::LOCK_OPTION, $now, false );
			return true;
		}
		return false;
	}

	/**
	 * Release the lock.
	 */
	private function unlock(): void {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Number of events waiting for aggregation.
	 */
	public function pending(): int {
		global $wpdb;
		$events = Tables::events();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$events} WHERE id > %d", (int) get_option( self::CURSOR_OPTION, 0 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
