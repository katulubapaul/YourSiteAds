<?php
/**
 * Frequency-cap cookie codec.
 *
 * The cookie `yoursiteads_fc` stores "YYYYMMDD~adId:count,adId:count" for the current
 * day only. It contains no identifier and is maintained by the front-end
 * script after each recorded impression.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tracking;

use YourSiteAds\Core\Clock;

defined( 'ABSPATH' ) || exit;

/**
 * Frequency cap parser.
 */
final class FrequencyCap {

	public const COOKIE = 'yoursiteads_fc';

	/**
	 * Parse the cookie value into ad_id => count for today.
	 *
	 * @param string|null $value Cookie value (defaults to the request cookie).
	 * @return array<int,int>
	 */
	public static function parse( ?string $value = null ): array {
		if ( null === $value ) {
			$value = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE ] ) ) : '';
		}
		$value = substr( (string) $value, 0, 4000 );
		if ( ! preg_match( '/^(\d{8})~([\d:,]*)$/', $value, $m ) ) {
			return array();
		}
		if ( gmdate( 'Ymd', Clock::local_ts() ) !== $m[1] ) {
			return array();
		}
		$out = array();
		foreach ( explode( ',', $m[2] ) as $pair ) {
			if ( preg_match( '/^(\d+):(\d+)$/', $pair, $p ) ) {
				$out[ (int) $p[1] ] = min( 100000, (int) $p[2] );
			}
		}
		return $out;
	}

	/**
	 * Encode a map (used by tests and server-side helpers).
	 *
	 * @param array<int,int> $map Map.
	 */
	public static function encode( array $map ): string {
		$pairs = array();
		foreach ( $map as $id => $n ) {
			$pairs[] = (int) $id . ':' . (int) $n;
		}
		return gmdate( 'Ymd', Clock::local_ts() ) . '~' . implode( ',', $pairs );
	}
}
