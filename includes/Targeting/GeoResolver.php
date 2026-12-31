<?php
/**
 * Optional country detection from trusted hosting headers.
 *
 * YourWordpressAd never performs IP geolocation lookups and never stores the
 * country. It only reads a country code that the hosting stack or CDN has
 * already attached to the request.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Targeting;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the visitor country when reliable data is available.
 */
final class GeoResolver {

	/**
	 * Headers checked in order.
	 */
	private const HEADERS = array(
		'HTTP_CF_IPCOUNTRY',               // Cloudflare.
		'HTTP_CLOUDFRONT_VIEWER_COUNTRY',  // Amazon CloudFront.
		'HTTP_X_COUNTRY_CODE',             // Generic reverse proxies.
		'HTTP_X_APPENGINE_COUNTRY',        // Google App Engine.
		'HTTP_FASTLY_GEO_COUNTRY_CODE',    // Fastly (custom VCL).
		'GEOIP_COUNTRY_CODE',              // mod_geoip / nginx geoip.
		'HTTP_X_GEO_COUNTRY',              // Kinsta, WP Engine style.
	);

	/**
	 * Visitor country code or null.
	 *
	 * @param array<string,mixed>|null $server Server vars (defaults to $_SERVER).
	 */
	public static function country( ?array $server = null ): ?string {
		$server  = $server ?? $_SERVER;
		$country = null;
		foreach ( self::HEADERS as $header ) {
			if ( ! empty( $server[ $header ] ) ) {
				$value = strtoupper( sanitize_text_field( wp_unslash( (string) $server[ $header ] ) ) );
				if ( preg_match( '/^[A-Z]{2}$/', $value ) && ! in_array( $value, array( 'XX', 'T1', 'A1', 'A2', 'O1' ), true ) ) {
					$country = $value;
					break;
				}
			}
		}
		/**
		 * Filters the detected visitor country (ISO 3166-1 alpha-2), or null when unknown.
		 * Use this to plug in your own geolocation provider.
		 *
		 * @param string|null $country Country.
		 */
		$country = apply_filters( 'ywa_visitor_country', $country );
		return is_string( $country ) && preg_match( '/^[A-Z]{2}$/', $country ) ? $country : null;
	}
}
