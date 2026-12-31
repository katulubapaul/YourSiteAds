<?php
/**
 * Incremental aggregation of raw events into daily statistics.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Analytics;

use YourSiteAds\Database\Db;

use YourSiteAds\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregator.
 */
class Aggregator {

	public const CURSOR_OPTION = 'yoursiteads_last_aggregated_event';
	public const LOCK_OPTION   = 'yoursiteads_aggregation_lock';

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
			do_action( 'yoursiteads_aggregated', $total );
		}
		return $total;
	}

	/**
	 * Aggregate one batch.
	 *
	 * @return int Events processed.
	 */
	private function batch(): int {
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
		$settle = max( 0, (int) apply_filters( 'yoursiteads_aggregation_settle_seconds', 10 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', \YourSiteAds\Core\Clock::local_ts() - $settle );

		$max = (int) Db::value( 'SELECT MAX(id) FROM (SELECT id FROM %i WHERE id > %d AND created_at <= %s ORDER BY id LIMIT %d) t', array( $events, $last, $cutoff, self::BATCH ), false );
		if ( $max <= $last ) {
			return 0;
		}
		$count = (int) Db::value( 'SELECT COUNT(*) FROM %i WHERE id > %d AND id <= %d', array( $events, $last, $max ), false );

		/**
		 * Whether to wrap a batch in a database transaction (disable inside test transactions).
		 *
		 * @param bool $use Use a transaction.
		 */
		$use_tx = (bool) apply_filters( 'yoursiteads_aggregation_use_transaction', true );
		if ( $use_tx ) {
			Db::transaction( 'START TRANSACTION' );
		}
		$ok = false !== Db::execute(
			'INSERT INTO %i (stat_date, ad_id, placement_id, device, impressions, unique_impressions, clicks)
				SELECT DATE(created_at), ad_id, placement_id, device, SUM(type = 1), SUM(type = 1 AND is_unique = 1), SUM(type = 2)
				FROM %i WHERE id > %d AND id <= %d AND type IN (1, 2)
				GROUP BY DATE(created_at), ad_id, placement_id, device
				ON DUPLICATE KEY UPDATE impressions = impressions + VALUES(impressions), unique_impressions = unique_impressions + VALUES(unique_impressions), clicks = clicks + VALUES(clicks)',
			array( $stats, $events, $last, $max )
		);
		if ( $ok ) {
			$ok = false !== Db::execute(
				'UPDATE %i a JOIN (SELECT ad_id, SUM(type = 1) AS i, SUM(type = 2) AS c FROM %i WHERE id > %d AND id <= %d GROUP BY ad_id) e ON e.ad_id = a.id
					SET a.total_impressions = a.total_impressions + e.i, a.total_clicks = a.total_clicks + e.c',
				array( $ads, $events, $last, $max )
			);
		}
		// phpcs:enable
		if ( ! $ok ) {
			if ( $use_tx ) {
				Db::transaction( 'ROLLBACK' );
			}
			return 0;
		}
		update_option( self::CURSOR_OPTION, $max, false );
		if ( $use_tx ) {
			Db::transaction( 'COMMIT' );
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
		$events = Tables::events();
		return (int) Db::value( 'SELECT COUNT(*) FROM %i WHERE id > %d', array( $events, (int) get_option( self::CURSOR_OPTION, 0 ) ), false );
	}
}
