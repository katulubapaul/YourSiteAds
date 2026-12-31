<?php
/**
 * Advertisement, campaign and advertiser management.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Database\Tables;
use YourSiteAds\Tests\TestCase;

/**
 * @covers \YourSiteAds\Ads\AdService
 * @covers \YourSiteAds\Campaigns\CampaignService
 * @covers \YourSiteAds\Advertisers\AdvertiserService
 */
class AdManagementTest extends TestCase {

	public function test_create_ad_with_defaults(): void {
		$ad = yoursiteads()->ad_service->create( array( 'title' => 'Draft banner' ) );
		$this->assertIsArray( $ad );
		$this->assertSame( 'draft', $ad['status'] );
		$this->assertSame( 'image', $ad['type'] );
		$this->assertSame( 5, $ad['priority'] );
		$this->assertSame( 10, $ad['weight'] );
		$this->assertSame( array(), $ad['placement_ids'] );
		$this->assertSame( 'all', $ad['targeting']['visitor'] );
	}

	public function test_title_is_required(): void {
		$result = yoursiteads()->ad_service->create( array( 'title' => '' ) );
		$this->assertWPError( $result );
		$this->assertContains( 'title', $result->get_error_codes() );
	}

	public function test_active_ads_require_a_complete_creative(): void {
		$result = yoursiteads()->ad_service->create(
			array(
				'title'  => 'Incomplete',
				'status' => 'active',
			)
		);
		$this->assertWPError( $result );
		$this->assertContains( 'image_url', $result->get_error_codes() );
		$this->assertContains( 'destination_url', $result->get_error_codes() );

		$text = yoursiteads()->ad_service->create(
			array(
				'title'           => 'Text',
				'type'            => 'text',
				'status'          => 'active',
				'destination_url' => 'https://example.com',
			)
		);
		$this->assertWPError( $text );
		$this->assertContains( 'headline', $text->get_error_codes() );
	}

	public function test_invalid_urls_and_ranges_are_rejected_or_clamped(): void {
		$result = yoursiteads()->ad_service->create(
			array(
				'title'           => 'Bad URL',
				'destination_url' => 'javascript:alert(1)',
			)
		);
		$this->assertWPError( $result );
		$this->assertContains( 'destination_url', $result->get_error_codes() );

		$ad = yoursiteads()->ad_service->create(
			array(
				'title'    => 'Clamped',
				'priority' => 99,
				'weight'   => -5,
				'width'    => 999999,
			)
		);
		$this->assertSame( 10, $ad['priority'] );
		$this->assertSame( 1, $ad['weight'] );
		$this->assertSame( 5000, $ad['width'] );
	}

	public function test_schedule_must_end_after_start(): void {
		$result = yoursiteads()->ad_service->create(
			array(
				'title'    => 'Schedule',
				'start_at' => '2030-02-01T10:00',
				'end_at'   => '2030-01-01T10:00',
			)
		);
		$this->assertWPError( $result );
		$this->assertContains( 'end_at', $result->get_error_codes() );

		$ok = yoursiteads()->ad_service->create(
			array(
				'title'    => 'Schedule',
				'start_at' => '2030-01-01T10:00',
				'end_at'   => '2030-02-01',
			)
		);
		$this->assertSame( '2030-01-01 10:00:00', $ok['start_at'] );
		$this->assertSame( '2030-02-01 00:00:00', $ok['end_at'] );
	}

	public function test_daily_limit_cannot_exceed_total_limit(): void {
		$result = yoursiteads()->ad_service->create(
			array(
				'title'                  => 'Limits',
				'daily_impression_limit' => 500,
				'total_impression_limit' => 100,
			)
		);
		$this->assertWPError( $result );
	}

	public function test_html_is_filtered_for_users_without_unfiltered_html(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$ad = yoursiteads()->ad_service->create(
			array(
				'title' => 'HTML',
				'type'  => 'html',
				'html'  => '<p>Hi</p><script>alert(1)</script>',
			)
		);
		$this->assertStringNotContainsString( '<script>', $ad['html'] );
		$this->assertStringContainsString( '<p>Hi</p>', $ad['html'] );
	}

	public function test_update_status_duplicate_and_delete(): void {
		$ad        = $this->ad( array( 'title' => 'Original' ) );
		$placement = $this->placement( array( $ad['id'] ) );

		$paused = yoursiteads()->ad_service->set_status( $ad['id'], 'paused' );
		$this->assertSame( 'paused', $paused['status'] );
		$this->assertWPError( yoursiteads()->ad_service->set_status( $ad['id'], 'bogus' ) );

		$updated = yoursiteads()->ad_service->update( $ad['id'], array( 'weight' => 40 ) );
		$this->assertSame( 40, $updated['weight'] );
		$this->assertSame( 'Original', $updated['title'], 'Partial updates keep other fields.' );

		$copy = yoursiteads()->ad_service->duplicate( $ad['id'] );
		$this->assertSame( 'Original (copy)', $copy['title'] );
		$this->assertSame( 'draft', $copy['status'] );
		$this->assertSame( 0, $copy['total_impressions'] );
		$this->assertSame( array( $placement['id'] ), $copy['placement_ids'] );

		$this->stats( $ad['id'], $placement['id'], 100, 3 );
		$this->assertTrue( yoursiteads()->ad_service->delete( $ad['id'] ) );
		$this->assertNull( yoursiteads()->ads->find( $ad['id'] ) );

		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Tables::stats_daily() . ' WHERE ad_id = %d', $ad['id'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertArrayNotHasKey( $ad['id'], yoursiteads()->placements->pool( $placement['id'] ) );
		$this->assertFalse( yoursiteads()->ad_service->delete( $ad['id'] ) );
	}

	public function test_placement_assignment_from_ad(): void {
		$p1 = $this->placement();
		$p2 = $this->placement();
		$ad = $this->ad( array( 'placement_ids' => array( $p1['id'], $p2['id'], 999999 ) ) );
		$this->assertSame( array( $p1['id'], $p2['id'] ), $ad['placement_ids'], 'Unknown placements are ignored.' );

		$ad = yoursiteads()->ad_service->update( $ad['id'], array( 'placement_ids' => array( $p2['id'] ) ) );
		$this->assertSame( array( $p2['id'] ), $ad['placement_ids'] );
	}

	public function test_campaign_and_advertiser_relationships(): void {
		$adv = yoursiteads()->advertiser_service->create(
			array(
				'name'    => 'Acme',
				'email'   => 'ads@example.com',
				'website' => 'https://acme.example',
			)
		);
		$this->assertIsArray( $adv );
		$this->assertWPError( yoursiteads()->advertiser_service->create( array( 'name' => 'X', 'email' => 'not-an-email' ) ) );

		$campaign = yoursiteads()->campaign_service->create(
			array(
				'name'          => 'Launch',
				'advertiser_id' => $adv['id'],
				'objective'     => 'clicks',
			)
		);
		$this->assertSame( 'clicks', $campaign['objective'] );
		$this->assertWPError( yoursiteads()->campaign_service->create( array( 'name' => 'Bad', 'advertiser_id' => 999999 ) ) );

		$ad = $this->ad( array( 'campaign_id' => $campaign['id'] ) );
		$this->assertSame( $adv['id'], $ad['advertiser_id'], 'Ads inherit the campaign advertiser.' );

		$this->assertTrue( yoursiteads()->campaign_service->delete( $campaign['id'] ) );
		$this->assertSame( 0, yoursiteads()->ads->find( $ad['id'] )['campaign_id'], 'Ads are detached, not deleted.' );

		$this->assertTrue( yoursiteads()->advertiser_service->delete( $adv['id'] ) );
		$this->assertSame( 0, yoursiteads()->ads->find( $ad['id'] )['advertiser_id'] );
	}

	public function test_repository_query_ignores_unsafe_sort_and_filters(): void {
		$this->ad( array( 'title' => 'Alpha' ) );
		$this->ad( array( 'title' => 'Beta' ) );
		$result = yoursiteads()->ads->query(
			array(
				'orderby' => 'title; DROP TABLE wp_users',
				'order'   => 'sideways',
				'search'  => "Al'pha%",
				'where'   => array( 'nonexistent' => 1 ),
			)
		);
		$this->assertSame( 0, $result['total'] );

		$result = yoursiteads()->ads->query(
			array(
				'orderby' => 'title',
				'order'   => 'asc',
				'search'  => 'a',
			)
		);
		$this->assertSame( array( 'Alpha', 'Beta' ), array_column( $result['items'], 'title' ) );
	}

	public function test_tables_and_indexes_exist(): void {
		global $wpdb;
		foreach ( Tables::all() as $table ) {
			$name = Tables::name( $table );
			$this->assertSame( $name, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) );
		}
		$indexes = $wpdb->get_col( 'SHOW INDEX FROM ' . Tables::events(), 2 ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertContains( 'dedupe_key', $indexes );
		$this->assertContains( 'visitor_ad', $indexes );
	}
}
