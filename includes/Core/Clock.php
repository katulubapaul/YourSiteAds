<?php
/**
 * Site-local clock with an override for tests.
 *
 * All plugin datetimes are stored in the site's timezone (like post_date), so
 * daily statistics line up with the days the site owner sees.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Clock.
 */
final class Clock {

	/**
	 * Frozen local timestamp (seconds, site timezone as if UTC), for tests.
	 *
	 * @var int|null
	 */
	private static ?int $frozen = null;

	/**
	 * Freeze the clock at a local MySQL datetime. Pass null to unfreeze.
	 *
	 * @param string|null $local_datetime Y-m-d H:i:s in site timezone.
	 */
	public static function freeze( ?string $local_datetime ): void {
		self::$frozen = null === $local_datetime ? null : (int) strtotime( $local_datetime . ' UTC' );
	}

	/**
	 * Local "timestamp": seconds since epoch of the local wall-clock time.
	 */
	public static function local_ts(): int {
		if ( null !== self::$frozen ) {
			return self::$frozen;
		}
		return (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
	}

	/**
	 * Local datetime string.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s', self::local_ts() );
	}

	/**
	 * Local date string.
	 */
	public static function today(): string {
		return gmdate( 'Y-m-d', self::local_ts() );
	}

	/**
	 * Local date N days relative to today.
	 *
	 * @param int $days Offset in days (negative for the past).
	 */
	public static function date_offset( int $days ): string {
		return gmdate( 'Y-m-d', self::local_ts() + $days * DAY_IN_SECONDS );
	}

	/**
	 * Convert a local datetime string into a local timestamp.
	 *
	 * @param string $local_datetime Datetime.
	 */
	public static function to_ts( string $local_datetime ): int {
		return (int) strtotime( $local_datetime . ' UTC' );
	}
}
