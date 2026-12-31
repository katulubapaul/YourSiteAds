<?php
/**
 * Base test case with factories and state resets.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests;

use WP_UnitTestCase;
use YourSiteAds\Core\Clock;
use YourSiteAds\Database\Tables;
use YourSiteAds\Settings\Settings;

/**
 * Base class.
 */
abstract class TestCase extends WP_UnitTestCase {

	public const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

	public function set_up(): void {
		parent::set_up();
		Clock::freeze( null );
		delete_option( Settings::OPTION );
		delete_option( 'yoursiteads_last_aggregated_event' );
		delete_option( 'yoursiteads_aggregation_lock' );
		$this->reset_plugin();
		$_SERVER['HTTP_USER_AGENT'] = self::UA;
		$_SERVER['REMOTE_ADDR']     = '203.0.113.10';
		unset( $_COOKIE['yoursiteads_fc'] );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Clear memoized plugin state.
	 */
	protected function reset_plugin(): void {
		$p = yoursiteads();
		$p->settings->flush();
		$p->strategies->reset();
		$p->index->invalidate();
		$p->index->invalidate_counters();
		$p->slots()->reset();
		$p->tracker->flush_cache();
	}

	/**
	 * Update settings.
	 *
	 * @param array<string,mixed> $values Values.
	 */
	protected function settings( array $values ): void {
		yoursiteads()->settings->update( $values );
		$this->reset_plugin();
	}

	/**
	 * Create an active image ad.
	 *
	 * @param array<string,mixed> $overrides Overrides.
	 * @return array<string,mixed>
	 */
	protected function ad( array $overrides = array() ): array {
		$ad = yoursiteads()->ad_service->create(
			array_merge(
				array(
					'title'           => 'Test ad ' . wp_generate_password( 6, false ),
					'type'            => 'image',
					'status'          => 'active',
					'destination_url' => 'https://example.com/landing',
					'image_url'       => 'https://example.com/banner.png',
					'width'           => 300,
					'height'          => 250,
				),
				$overrides
			)
		);
		$this->assertIsArray( $ad, is_wp_error( $ad ) ? $ad->get_error_message() : '' );
		$this->reset_plugin();
		return $ad;
	}

	/**
	 * Create a placement with the given ads.
	 *
	 * @param int[]               $ad_ids    Ads.
	 * @param array<string,mixed> $overrides Overrides.
	 * @return array<string,mixed>
	 */
	protected function placement( array $ad_ids = array(), array $overrides = array() ): array {
		$p = yoursiteads()->placement_service->create(
			array_merge(
				array(
					'name'     => 'Placement ' . wp_generate_password( 6, false ),
					'location' => 'manual',
					'strategy' => 'weighted',
					'pool'     => array_map( static fn ( $id ) => array( 'ad_id' => $id ), $ad_ids ),
				),
				$overrides
			)
		);
		$this->assertIsArray( $p, is_wp_error( $p ) ? $p->get_error_message() : '' );
		$this->reset_plugin();
		return $p;
	}

	/**
	 * Insert daily stats directly.
	 *
	 * @param int    $ad_id        Ad.
	 * @param int    $placement_id Placement.
	 * @param int    $impressions  Impressions.
	 * @param int    $clicks       Clicks.
	 * @param string $date         Date.
	 * @param int    $device       Device code.
	 */
	protected function stats( int $ad_id, int $placement_id, int $impressions, int $clicks, ?string $date = null, int $device = 1 ): void {
		global $wpdb;
		$wpdb->insert(
			Tables::stats_daily(),
			array(
				'stat_date'          => $date ?? Clock::today(),
				'ad_id'              => $ad_id,
				'placement_id'       => $placement_id,
				'device'             => $device,
				'impressions'        => $impressions,
				'unique_impressions' => (int) round( $impressions * 0.7 ),
				'clicks'             => $clicks,
			)
		);
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Tables::ads() . ' SET total_impressions = total_impressions + %d, total_clicks = total_clicks + %d WHERE id = %d', $impressions, $clicks, $ad_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		yoursiteads()->index->invalidate_counters();
	}

	/**
	 * Count events.
	 *
	 * @param int|null $type Type filter.
	 */
	protected function event_count( ?int $type = null ): int {
		global $wpdb;
		$sql = 'SELECT COUNT(*) FROM ' . Tables::events();
		if ( null !== $type ) {
			$sql .= $wpdb->prepare( ' WHERE type = %d', $type );
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
