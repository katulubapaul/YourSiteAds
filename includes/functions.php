<?php
/**
 * Public template functions for themes and developers.
 *
 * @package YourWordpressAd
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'ywa' ) ) {
	/**
	 * The plugin instance.
	 */
	function ywa(): \YourWordpressAd\Core\Plugin {
		return \YourWordpressAd\Core\Plugin::instance();
	}
}

if ( ! function_exists( 'ywa_get_placement' ) ) {
	/**
	 * Markup for a placement.
	 *
	 * @param int|string           $placement Placement ID or slug.
	 * @param array<string,string> $args      Optional: class, align (left|center|right|none).
	 */
	function ywa_get_placement( $placement, array $args = array() ): string {
		return ywa()->slots()->placement( $placement, $args );
	}
}

if ( ! function_exists( 'ywa_placement' ) ) {
	/**
	 * Echo a placement.
	 *
	 * @param int|string           $placement Placement ID or slug.
	 * @param array<string,string> $args      Optional: class, align.
	 */
	function ywa_placement( $placement, array $args = array() ): void {
		echo ywa_get_placement( $placement, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'ywa_get_ad' ) ) {
	/**
	 * Markup for a single advertisement (eligibility rules still apply).
	 *
	 * @param int                  $ad_id Ad ID.
	 * @param array<string,string> $args  Optional: class, align.
	 */
	function ywa_get_ad( int $ad_id, array $args = array() ): string {
		return ywa()->slots()->ad( $ad_id, $args );
	}
}

if ( ! function_exists( 'ywa_ad' ) ) {
	/**
	 * Echo a single advertisement.
	 *
	 * @param int                  $ad_id Ad ID.
	 * @param array<string,string> $args  Optional: class, align.
	 */
	function ywa_ad( int $ad_id, array $args = array() ): void {
		echo ywa_get_ad( $ad_id, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}

if ( ! function_exists( 'ywa_ctr' ) ) {
	/**
	 * CTR helper: (clicks / impressions) × 100.
	 *
	 * @param int $clicks      Clicks.
	 * @param int $impressions Impressions.
	 */
	function ywa_ctr( int $clicks, int $impressions ): float {
		return \YourWordpressAd\Analytics\Metrics::ctr( $clicks, $impressions );
	}
}
