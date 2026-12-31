<?php
/**
 * Metric helpers.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Analytics;

defined( 'ABSPATH' ) || exit;

/**
 * Pure metric functions.
 */
final class Metrics {

	/**
	 * CTR = (clicks / impressions) × 100, rounded to 2 decimals. 0 when there are no impressions.
	 *
	 * @param int $clicks      Clicks.
	 * @param int $impressions Impressions.
	 * @param int $precision   Decimals.
	 */
	public static function ctr( int $clicks, int $impressions, int $precision = 2 ): float {
		if ( $impressions <= 0 ) {
			return 0.0;
		}
		return round( ( $clicks / $impressions ) * 100, $precision );
	}

	/**
	 * Percentage change from previous to current. Null when previous is 0.
	 *
	 * @param float $current  Current.
	 * @param float $previous Previous.
	 */
	public static function change( float $current, float $previous ): ?float {
		if ( 0.0 === $previous ) {
			return null;
		}
		return round( ( ( $current - $previous ) / $previous ) * 100, 1 );
	}

	/**
	 * Add derived metrics to a row with impressions and clicks.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public static function decorate( array $row ): array {
		$row['impressions']        = (int) ( $row['impressions'] ?? 0 );
		$row['unique_impressions'] = (int) ( $row['unique_impressions'] ?? 0 );
		$row['clicks']             = (int) ( $row['clicks'] ?? 0 );
		$row['ctr']                = self::ctr( $row['clicks'], $row['impressions'] );
		return $row;
	}
}
