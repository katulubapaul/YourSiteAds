<?php
/**
 * Public template functions for themes and developers.
 *
 * @package YourSiteAds
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'yoursiteads' ) ) {
	/**
	 * The plugin instance.
	 */
	function yoursiteads(): \YourSiteAds\Core\Plugin {
		return \YourSiteAds\Core\Plugin::instance();
	}
}

if ( ! function_exists( 'yoursiteads_get_placement' ) ) {
	/**
	 * Markup for a placement.
	 *
	 * @param int|string           $placement Placement ID or slug.
	 * @param array<string,string> $args      Optional: class, align (left|center|right|none).
	 */
	function yoursiteads_get_placement( $placement, array $args = array() ): string {
		return yoursiteads()->slots()->placement( $placement, $args );
	}
}

if ( ! function_exists( 'yoursiteads_placement' ) ) {
	/**
	 * Echo a placement.
	 *
	 * @param int|string           $placement Placement ID or slug.
	 * @param array<string,string> $args      Optional: class, align.
	 */
	function yoursiteads_placement( $placement, array $args = array() ): void {
		echo yoursiteads_get_placement( $placement, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'yoursiteads_get_ad' ) ) {
	/**
	 * Markup for a single advertisement (eligibility rules still apply).
	 *
	 * @param int                  $ad_id Ad ID.
	 * @param array<string,string> $args  Optional: class, align.
	 */
	function yoursiteads_get_ad( int $ad_id, array $args = array() ): string {
		return yoursiteads()->slots()->ad( $ad_id, $args );
	}
}

if ( ! function_exists( 'yoursiteads_ad' ) ) {
	/**
	 * Echo a single advertisement.
	 *
	 * @param int                  $ad_id Ad ID.
	 * @param array<string,string> $args  Optional: class, align.
	 */
	function yoursiteads_ad( int $ad_id, array $args = array() ): void {
		echo yoursiteads_get_ad( $ad_id, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'yoursiteads_ctr' ) ) {
	/**
	 * CTR helper: (clicks / impressions) × 100.
	 *
	 * @param int $clicks      Clicks.
	 * @param int $impressions Impressions.
	 */
	function yoursiteads_ctr( int $clicks, int $impressions ): float {
		return \YourSiteAds\Analytics\Metrics::ctr( $clicks, $impressions );
	}
}
