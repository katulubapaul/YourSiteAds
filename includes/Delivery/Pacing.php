<?php
/**
 * Delivery pacing.
 *
 * Spreads a fixed impression goal evenly over the flight dates by slowing ads
 * that are ahead of schedule and boosting ads that are behind.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery;

use YourWordpressAd\Core\Clock;

defined( 'ABSPATH' ) || exit;

/**
 * Pacing factor calculator.
 */
final class Pacing {

	public const MIN_FACTOR = 0.5;
	public const MAX_FACTOR = 1.5;

	/**
	 * Minimum volume before pacing kicks in (avoids noise right after launch).
	 */
	public const MIN_VOLUME = 50;

	/**
	 * Pacing factor for an entity with a total limit and a flight window.
	 *
	 * @param int         $limit     Total impression limit (0 = none).
	 * @param int         $delivered Impressions delivered so far.
	 * @param string|null $start     Start datetime (local).
	 * @param string|null $end       End datetime (local).
	 * @param int         $now       Local timestamp.
	 */
	public static function factor( int $limit, int $delivered, ?string $start, ?string $end, int $now ): float {
		if ( $limit <= 0 || ! $start || ! $end ) {
			return 1.0;
		}
		$s = Clock::to_ts( $start );
		$e = Clock::to_ts( $end );
		if ( $e <= $s || $now <= $s ) {
			return 1.0;
		}
		$elapsed  = min( 1.0, ( $now - $s ) / ( $e - $s ) );
		$expected = $limit * $elapsed;
		if ( $expected < self::MIN_VOLUME && $delivered < self::MIN_VOLUME ) {
			return 1.0;
		}
		$ratio = $expected / max( 1, $delivered );
		return max( self::MIN_FACTOR, min( self::MAX_FACTOR, $ratio ) );
	}
}
