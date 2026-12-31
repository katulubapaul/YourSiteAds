<?php
/**
 * Signed tracking tokens.
 *
 * A token proves that the server served a specific ad in a specific
 * placement. Tracking requests without a valid token are rejected, so
 * impressions and clicks cannot be forged for arbitrary ads.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * HMAC-signed token codec.
 */
final class Token {

	public const SECRET_OPTION = 'yoursiteads_secret';

	/**
	 * Signing key.
	 */
	private static function key(): string {
		$secret = get_option( self::SECRET_OPTION );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_option( self::SECRET_OPTION, $secret, false );
		}
		return $secret . wp_salt( 'auth' );
	}

	/**
	 * Base64url encode.
	 *
	 * @param string $data Data.
	 */
	private static function b64( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Base64url decode.
	 *
	 * @param string $data Data.
	 */
	private static function unb64( string $data ): string {
		$decoded = base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return false === $decoded ? '' : $decoded;
	}

	/**
	 * Create a token.
	 *
	 * @param int      $ad_id        Ad ID.
	 * @param int      $placement_id Placement ID.
	 * @param int|null $issued       Issue time (UTC timestamp).
	 */
	public static function create( int $ad_id, int $placement_id, ?int $issued = null ): string {
		$payload = implode( '.', array( $ad_id, $placement_id, $issued ?? time(), bin2hex( random_bytes( 6 ) ) ) );
		$body    = self::b64( $payload );
		return $body . '.' . substr( hash_hmac( 'sha256', $body, self::key() ), 0, 22 );
	}

	/**
	 * Verify a token.
	 *
	 * @param string $token Token.
	 * @return array{ad_id:int, placement_id:int, issued:int, id:string}|null
	 */
	public static function verify( string $token ): ?array {
		if ( strlen( $token ) > 200 || ! preg_match( '/^([A-Za-z0-9_-]+)\.([a-f0-9]{22})$/', $token, $m ) ) {
			return null;
		}
		$expected = substr( hash_hmac( 'sha256', $m[1], self::key() ), 0, 22 );
		if ( ! hash_equals( $expected, $m[2] ) ) {
			return null;
		}
		$parts = explode( '.', self::unb64( $m[1] ) );
		if ( 4 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! ctype_digit( $parts[1] ) || ! ctype_digit( $parts[2] ) ) {
			return null;
		}
		return array(
			'ad_id'        => (int) $parts[0],
			'placement_id' => (int) $parts[1],
			'issued'       => (int) $parts[2],
			'id'           => md5( $m[1] ),
		);
	}
}
