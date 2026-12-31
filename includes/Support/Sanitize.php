<?php
/**
 * Shared sanitization helpers.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizers.
 */
final class Sanitize {

	/**
	 * Single-line text with a maximum length.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Max characters.
	 */
	public static function text( $value, int $max = 255 ): string {
		$text = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * An http(s) URL or ''.
	 *
	 * @param mixed $value Value.
	 */
	public static function url( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		$url   = esc_url_raw( $value, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		if ( ! $parts || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Parse a datetime into Y-m-d H:i:s. Empty → null. Invalid → false.
	 *
	 * @param mixed $value Value such as "2025-01-31", "2025-01-31T10:00" or "2025-01-31 10:00:00".
	 * @return string|null|false
	 */
	public static function datetime( $value ) {
		if ( null === $value || '' === $value || false === $value ) {
			return null;
		}
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = trim( str_replace( 'T', ' ', $value ) );
		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d' ) as $format ) {
			$dt = \DateTimeImmutable::createFromFormat( '!' . $format, $value, new \DateTimeZone( 'UTC' ) );
			if ( $dt && $dt->format( $format ) === $value ) {
				return $dt->format( 'Y-m-d H:i:s' );
			}
		}
		// Accept trailing timezone markers like "Z" or milliseconds from JS.
		$value = preg_replace( '/(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', '', $value );
		$dt    = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $value, new \DateTimeZone( 'UTC' ) );
		return $dt ? $dt->format( 'Y-m-d H:i:s' ) : false;
	}

	/**
	 * A Y-m-d date or the fallback.
	 *
	 * @param mixed  $value    Value.
	 * @param string $fallback Fallback.
	 */
	public static function date( $value, string $fallback ): string {
		if ( is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			[ $y, $m, $d ] = array_map( 'intval', explode( '-', $value ) );
			if ( checkdate( $m, $d, $y ) ) {
				return $value;
			}
		}
		return $fallback;
	}

	/**
	 * A list of positive integers.
	 *
	 * @param mixed $value Value (array or comma-separated string).
	 * @return int[]
	 */
	public static function id_list( $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
	}
}
