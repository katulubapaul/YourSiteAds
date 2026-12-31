<?php
/**
 * Device classification.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Targeting;

defined( 'ABSPATH' ) || exit;

/**
 * Maps viewport widths or user agents to desktop / tablet / mobile.
 */
final class DeviceDetector {

	public const DEVICES = array( 'desktop', 'tablet', 'mobile' );

	public const CODES = array(
		'unknown' => 0,
		'desktop' => 1,
		'tablet'  => 2,
		'mobile'  => 3,
	);

	/**
	 * Classify by viewport width (client-side delivery).
	 *
	 * @param int $width             Viewport width in CSS pixels.
	 * @param int $mobile_breakpoint Widths below this are mobile.
	 * @param int $tablet_breakpoint Widths below this are tablet.
	 */
	public static function from_width( int $width, int $mobile_breakpoint = 768, int $tablet_breakpoint = 1024 ): string {
		if ( $width <= 0 ) {
			return 'desktop';
		}
		if ( $width < $mobile_breakpoint ) {
			return 'mobile';
		}
		if ( $width < $tablet_breakpoint ) {
			return 'tablet';
		}
		return 'desktop';
	}

	/**
	 * Classify by user agent (server-side delivery).
	 *
	 * @param string $ua User agent.
	 */
	public static function from_user_agent( string $ua ): string {
		$ua = strtolower( $ua );
		if ( '' === $ua ) {
			return 'desktop';
		}
		if ( preg_match( '/ipad|tablet|kindle|silk|playbook|nexus (7|9|10)|sm-t\d|(android(?!.*mobile))/', $ua ) ) {
			return 'tablet';
		}
		if ( preg_match( '/mobi|iphone|ipod|android|blackberry|opera mini|iemobile|windows phone|webos/', $ua ) ) {
			return 'mobile';
		}
		return 'desktop';
	}

	/**
	 * Device name → numeric code.
	 *
	 * @param string $device Device.
	 */
	public static function code( string $device ): int {
		return self::CODES[ $device ] ?? 0;
	}

	/**
	 * Numeric code → device name.
	 *
	 * @param int $code Code.
	 */
	public static function name( int $code ): string {
		$flip = array_flip( self::CODES );
		return $flip[ $code ] ?? 'unknown';
	}
}
