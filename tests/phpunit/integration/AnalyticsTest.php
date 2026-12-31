<?php
/**
 * Aggregation, CTR and analytics queries.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Analytics\Metrics;
use YourSiteAds\Analytics\StatsQuery;
use YourSiteAds\Core\Clock;
use YourSiteAds\Database\Tables;
use YourSiteAds\Tests\TestCase;
use YourSiteAds\Tracking\Token;
use YourSiteAds\Tracking\Tracker;

/**
 * @covers \YourSiteAds\Analytics\Aggregator
 * @covers \YourSiteAds\Analytics\StatsQuery
 * @covers \YourSiteAds\Analytics\Metrics
 * @covers \YourSiteAds\Analytics\Retention
 */
class AnalyticsTest extends TestCase {

	public function test_ctr_formula(): void {
		$this->assertSame( 2.5, Metrics::ctr( 5, 200 ) );
		$this->assertSame( 0.0, Metrics::ctr( 3, 0 ), 'No division by zero.' );
		$this->assertSame( 33.33, Metrics::ctr( 1, 3 ) );
		$this->assertSame( 100.0, Metrics::ctr( 7, 7 ) );
		$this->assertSame( 2.5, yoursiteads_ctr( 5, 200 ) );
		$this->assertSame( 50.0, Metrics::change( 150, 100 ) );
		$this->assertSame( -25.0, Metrics::change( 75, 100 ) );
		$this->assertNull( Metrics::change( 10, 0 ) );
	}

	public function test_aggregation_is_incremental_and_exactly_once(): void {
		$this->settings( array( 'dedupe_window' => 0 ) );
		$ad = $this->ad();
		$p  = $this->placement( array( $ad['id'] ) );

		$tokens = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$tokens[] = Token::create( $ad['id'], $p['id'] );
			yoursiteads()->tracker->record( Tracker::TYPE_IMPRESSION, end( $tokens ), $i < 3 ? 'desktop' : 'mobile' );
		}
		yoursiteads()->tracker->record( Tracker::TYPE_CLICK, $tokens[0], 'desktop' );
		yoursiteads()->tracker->record( Tracker::TYPE_CLICK, Token::create( $ad['id'], $p['id'] ), 'desktop' ); // invalid (no impression).

		$this->assertSame( 7, yoursiteads()->aggregator->pending() );
		$this->assertSame( 7, yoursiteads()->aggregator->run() );
		$this->assertSame( 0, yoursiteads()->aggregator->run(), 'Nothing is counted twice.' );

		$totals = yoursiteads()->stats->totals( Clock::today(), Clock::today(), array( 'ad_ids' => array( $ad['id'] ) ) );
		$this->assertSame( 5, $totals['impressions'] );
		$this->assertSame( 1, $totals['unique_impressions'], 'Same visitor all day: one unique impression.' );
		$this->assertSame( 1, $totals['clicks'], 'Invalid clicks are excluded.' );
		$this->assertSame( 20.0, $totals['ctr'] );

		$ad_row = yoursiteads()->ads->find( $ad['id'] );
		$this->assertSame( 5, $ad_row['total_impressions'] );
		$this->assertSame( 1, $ad_row['total_clicks'] );

		$devices = array_column( yoursiteads()->stats->by_device( Clock::today(), Clock::today() ), null, 'device' );
		$this->assertSame( 3, $devices['desktop']['impressions'] );
		$this->assertSame( 2, $devices['mobile']['impressions'] );

		// New events after aggregation are added on top.
		yoursiteads()->tracker->record( Tracker::TYPE_IMPRESSION, Token::create( $ad['id'], $p['id'] ), 'tablet' );
		$this->assertSame( 1, yoursiteads()->aggregator->run() );
		$this->assertSame( 6, yoursiteads()->stats->totals( Clock::today(), Clock::today() )['impressions'] );
	}

	public function test_aggregation_lock_prevents_concurrent_runs(): void {
		add_option( 'yoursiteads_aggregation_lock', time() );
		$ad = $this->ad();
		yoursiteads()->tracker->record( Tracker::TYPE_IMPRESSION, Token::create( $ad['id'], 0 ), 'desktop' );
		$this->assertSame( 0, yoursiteads()->aggregator->run() );
		update_option( 'yoursiteads_aggregation_lock', time() - 3600 );
		$this->assertSame( 1, yoursiteads()->aggregator->run(), 'Stale locks expire.' );
	}

	public function test_timeseries_zero_fill_and_intervals(): void {
		$ad = $this->ad();
		$this->stats( $ad['id'], 0, 100, 2, '2030-03-02' ); // Saturday.
		$this->stats( $ad['id'], 0, 50, 1, '2030-03-04' );  // Monday.

		$daily = yoursiteads()->stats->timeseries( '2030-03-01', '2030-03-05' );
		$this->assertCount( 5, $daily );
		$this->assertSame( array( 0, 100, 0, 50, 0 ), array_column( $daily, 'impressions' ) );
		$this->assertSame( 2.0, $daily[1]['ctr'] );

		$weekly = yoursiteads()->stats->timeseries( '2030-03-01', '2030-03-05', array(), 'week' );
		$this->assertSame( array( '2030-02-25', '2030-03-04' ), array_column( $weekly, 'period' ) );
		$this->assertSame( array( 100, 50 ), array_column( $weekly, 'impressions' ) );

		$monthly = yoursiteads()->stats->timeseries( '2030-02-27', '2030-03-05', array(), 'month' );
		$this->assertSame( array( '2030-02', '2030-03' ), array_column( $monthly, 'period' ) );
	}

	public function test_breakdowns_and_filters(): void {
		$campaign = yoursiteads()->campaign_service->create( array( 'name' => 'C' ) );
		$a        = $this->ad(
			array(
				'title'       => 'A',
				'campaign_id' => $campaign['id'],
			)
		);
		$b        = $this->ad( array( 'title' => 'B' ) );
		$p        = $this->placement( array( $a['id'], $b['id'] ), array( 'name' => 'Sidebar' ) );
		$this->stats( $a['id'], $p['id'], 1000, 30 );
		$this->stats( $b['id'], $p['id'], 1000, 5, null, 3 );

		$by_ad = yoursiteads()->stats->by_ad( Clock::today(), Clock::today() );
		$this->assertSame( array( 'A', 'B' ), array_column( $by_ad, 'title' ) );
		$this->assertSame( 3.0, $by_ad[0]['ctr'] );

		$by_campaign = yoursiteads()->stats->by_group( 'campaign', Clock::today(), Clock::today() );
		$this->assertContains( 'C', array_column( $by_campaign, 'name' ) );
		$this->assertSame( 1000, array_column( $by_campaign, 'impressions', 'name' )['C'] );

		$this->assertSame( 1000, yoursiteads()->stats->totals( Clock::today(), Clock::today(), array( 'campaign_id' => $campaign['id'] ) )['impressions'] );
		$this->assertSame( 1000, yoursiteads()->stats->totals( Clock::today(), Clock::today(), array( 'device' => 'mobile' ) )['impressions'] );
		$this->assertSame( 'Sidebar', yoursiteads()->stats->by_placement( Clock::today(), Clock::today() )[0]['name'] );

		$rank = StatsQuery::rank( $by_ad, 100, 1 );
		$this->assertSame( $a['id'], $rank['top'][0]['ad_id'] );
		$this->assertSame( $b['id'], $rank['under'][0]['ad_id'] );
		$this->assertSame( 1.75, $rank['average_ctr'] );
	}

	public function test_ranking_never_lists_an_ad_twice_and_keeps_weak_ads_on_small_sites(): void {
		$rows = array();
		foreach ( array( 1.96, 1.44, 1.04, 0.75, 0.21 ) as $i => $ctr ) {
			$rows[] = array(
				'ad_id'       => $i + 1,
				'impressions' => 10000,
				'clicks'      => (int) round( $ctr * 100 ),
				'ctr'         => $ctr,
			);
		}
		$rank = StatsQuery::rank( $rows, 100, 5 );
		$this->assertSame( array( 1, 2 ), array_column( $rank['top'], 'ad_id' ) );
		$this->assertSame( array( 5, 4, 3 ), array_column( $rank['under'], 'ad_id' ), 'Weakest first.' );
		$this->assertSame( array(), array_intersect( array_column( $rank['top'], 'ad_id' ), array_column( $rank['under'], 'ad_id' ) ) );
	}

	public function test_previous_period(): void {
		$this->assertSame( array( '2030-01-01', '2030-01-30' ), StatsQuery::previous_period( '2030-01-31', '2030-03-01' ) );
		$this->assertSame( array( '2030-01-09', '2030-01-09' ), StatsQuery::previous_period( '2030-01-10', '2030-01-10' ) );
	}

	public function test_retention_prunes_only_aggregated_raw_events(): void {
		global $wpdb;
		$this->settings(
			array(
				'raw_retention_days'   => 7,
				'stats_retention_days' => 30,
				'dedupe_window'        => 0,
			)
		);
		$ad = $this->ad();
		Clock::freeze( Clock::date_offset( -10 ) . ' 12:00:00' );
		yoursiteads()->tracker->record( Tracker::TYPE_IMPRESSION, Token::create( $ad['id'], 0 ), 'desktop' );
		yoursiteads()->tracker->record( Tracker::TYPE_IMPRESSION, Token::create( $ad['id'], 0 ), 'desktop' );
		Clock::freeze( null );

		$this->assertSame( 0, yoursiteads()->retention->run()['events'], 'Unaggregated events are never deleted.' );
		yoursiteads()->aggregator->run();
		$this->assertSame( 2, yoursiteads()->retention->run()['events'] );
		$this->assertSame( 0, $this->event_count() );
		$this->assertSame( 2, yoursiteads()->stats->totals( Clock::date_offset( -30 ), Clock::today() )['impressions'], 'Daily stats survive raw pruning.' );

		$this->stats( $ad['id'], 0, 9, 0, Clock::date_offset( -40 ) );
		$this->assertSame( 1, yoursiteads()->retention->run()['stats'] );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Tables::stats_daily() . ' WHERE stat_date < %s', Clock::date_offset( -30 ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
