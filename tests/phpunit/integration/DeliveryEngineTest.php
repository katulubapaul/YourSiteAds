<?php
/**
 * Delivery engine: eligibility, scheduling, limits and strategies.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Core\Clock;
use YourSiteAds\Delivery\Pacing;
use YourSiteAds\Delivery\RandomSource;
use YourSiteAds\Targeting\Context;
use YourSiteAds\Tests\TestCase;

/**
 * @covers \YourSiteAds\Delivery\Engine
 * @covers \YourSiteAds\Delivery\Strategies\PriorityStrategy
 * @covers \YourSiteAds\Delivery\Strategies\WeightedStrategy
 * @covers \YourSiteAds\Delivery\Strategies\EvenStrategy
 * @covers \YourSiteAds\Delivery\Strategies\RandomStrategy
 * @covers \YourSiteAds\Delivery\Strategies\PerformanceStrategy
 */
class DeliveryEngineTest extends TestCase {

	private function eligible_ids( array $placement, ?Context $ctx = null ): array {
		$p = yoursiteads()->placements->find( $placement['id'] );
		return array_keys( yoursiteads()->engine->evaluate( $p, $ctx ?? new Context() )['eligible'] );
	}

	private function reasons( array $placement, ?Context $ctx = null ): array {
		$p = yoursiteads()->placements->find( $placement['id'] );
		return yoursiteads()->engine->evaluate( $p, $ctx ?? new Context() )['rejected'];
	}

	/**
	 * Count selections over many draws.
	 */
	private function draws( array $placement, int $n = 3000, int $seed = 7 ): array {
		yoursiteads()->engine->set_random( new RandomSource( $seed ) );
		$p      = yoursiteads()->placements->find( $placement['id'] );
		$counts = array();
		for ( $i = 0; $i < $n; $i++ ) {
			foreach ( yoursiteads()->engine->select( $p, new Context() ) as $ad ) {
				$counts[ $ad['id'] ] = ( $counts[ $ad['id'] ] ?? 0 ) + 1;
			}
		}
		yoursiteads()->engine->set_random( new RandomSource() );
		return $counts;
	}

	public function test_only_active_ads_are_eligible(): void {
		$active = $this->ad();
		$paused = $this->ad( array( 'status' => 'paused' ) );
		$draft  = $this->ad( array( 'status' => 'draft' ) );
		$p      = $this->placement( array( $active['id'], $paused['id'], $draft['id'] ) );

		$this->assertSame( array( $active['id'] ), $this->eligible_ids( $p ) );
		$this->assertSame( 'not_active', $this->reasons( $p )[ $paused['id'] ] );
	}

	public function test_campaign_scheduling(): void {
		Clock::freeze( '2030-06-15 12:00:00' );
		$future  = $this->ad( array( 'start_at' => '2030-07-01 00:00:00' ) );
		$ended   = $this->ad( array( 'end_at' => '2030-06-01 00:00:00' ) );
		$running = $this->ad(
			array(
				'start_at' => '2030-06-01 00:00:00',
				'end_at'   => '2030-06-30 00:00:00',
			)
		);
		$campaign = yoursiteads()->campaign_service->create(
			array(
				'name'     => 'Summer',
				'start_at' => '2030-06-20 00:00:00',
			)
		);
		$in_future_campaign = $this->ad( array( 'campaign_id' => $campaign['id'] ) );
		$paused_campaign    = yoursiteads()->campaign_service->create(
			array(
				'name'   => 'Paused',
				'status' => 'paused',
			)
		);
		$in_paused_campaign = $this->ad( array( 'campaign_id' => $paused_campaign['id'] ) );
		$p                  = $this->placement( array( $future['id'], $ended['id'], $running['id'], $in_future_campaign['id'], $in_paused_campaign['id'] ) );

		$this->assertSame( array( $running['id'] ), $this->eligible_ids( $p ) );
		$reasons = $this->reasons( $p );
		$this->assertSame( 'not_started', $reasons[ $future['id'] ] );
		$this->assertSame( 'ended', $reasons[ $ended['id'] ] );
		$this->assertSame( 'campaign_not_started', $reasons[ $in_future_campaign['id'] ] );
		$this->assertSame( 'campaign_inactive', $reasons[ $in_paused_campaign['id'] ] );

		Clock::freeze( '2030-06-25 12:00:00' );
		$this->reset_plugin();
		$this->assertContains( $in_future_campaign['id'], $this->eligible_ids( $p ) );
	}

	public function test_impression_limits(): void {
		$daily    = $this->ad( array( 'daily_impression_limit' => 100 ) );
		$total    = $this->ad( array( 'total_impression_limit' => 500 ) );
		$campaign = yoursiteads()->campaign_service->create(
			array(
				'name'                   => 'Capped',
				'daily_impression_limit' => 50,
			)
		);
		$c_ad = $this->ad( array( 'campaign_id' => $campaign['id'] ) );
		$p    = $this->placement( array( $daily['id'], $total['id'], $c_ad['id'] ) );
		$this->assertCount( 3, $this->eligible_ids( $p ) );

		$this->stats( $daily['id'], $p['id'], 100, 1 );
		$this->stats( $total['id'], $p['id'], 300, 1, Clock::date_offset( -3 ) );
		$this->stats( $total['id'], $p['id'], 200, 1 );
		$this->stats( $c_ad['id'], $p['id'], 50, 0 );
		$this->reset_plugin();

		$reasons = $this->reasons( $p );
		$this->assertSame( 'daily_limit', $reasons[ $daily['id'] ] );
		$this->assertSame( 'total_limit', $reasons[ $total['id'] ] );
		$this->assertSame( 'campaign_daily_limit', $reasons[ $c_ad['id'] ] );
	}

	public function test_dimensions_devices_frequency_and_page_dedupe(): void {
		$wide       = $this->ad(
			array(
				'width'  => 728,
				'height' => 90,
			)
		);
		$responsive = $this->ad(
			array(
				'type'  => 'responsive',
				'width' => 0,
			)
		);
		$mobile     = $this->ad( array( 'targeting' => array( 'devices' => array( 'mobile' ) ) ) );
		$capped     = $this->ad( array( 'frequency_cap' => 2 ) );
		$p          = $this->placement( array( $wide['id'], $responsive['id'], $mobile['id'], $capped['id'] ), array( 'max_width' => 300 ) );

		$ctx     = new Context( array(), 'desktop', false, null, null, array( $capped['id'] => 2 ), array( $responsive['id'] ) );
		$reasons = $this->reasons( $p, $ctx );
		$this->assertSame( 'too_wide', $reasons[ $wide['id'] ] );
		$this->assertSame( 'already_on_page', $reasons[ $responsive['id'] ] );
		$this->assertSame( 'device', $reasons[ $mobile['id'] ] );
		$this->assertSame( 'frequency_cap', $reasons[ $capped['id'] ] );

		$this->assertEqualsCanonicalizing( array( $responsive['id'], $capped['id'] ), $this->eligible_ids( $p, new Context( array(), 'desktop', false, null, null, array( $capped['id'] => 1 ) ) ) );

		// Placement-level device visibility hides the whole slot.
		$mobile_only = $this->placement( array( $mobile['id'] ), array( 'devices' => array( 'mobile' ) ) );
		$eval        = yoursiteads()->engine->evaluate( yoursiteads()->placements->find( $mobile_only['id'] ), new Context( array(), 'tablet' ) );
		$this->assertSame( 'placement_device', $eval['placement_reason'] );
		$this->assertSame( array( $mobile['id'] ), $this->eligible_ids( $mobile_only, new Context( array(), 'mobile' ) ) );
	}

	public function test_highest_priority_strategy(): void {
		$low  = $this->ad( array( 'priority' => 3 ) );
		$high = $this->ad( array( 'priority' => 9 ) );
		$p    = $this->placement( array( $low['id'], $high['id'] ), array( 'strategy' => 'priority' ) );

		$counts = $this->draws( $p, 200 );
		$this->assertSame( array( $high['id'] => 200 ), $counts );

		// Two slots: the lower tier fills the second one.
		yoursiteads()->placement_service->update( $p['id'], array( 'ads_per_slot' => 2 ) );
		$this->reset_plugin();
		$ads = yoursiteads()->engine->select( yoursiteads()->placements->find( $p['id'] ), new Context() );
		$this->assertSame( array( $high['id'], $low['id'] ), array_column( $ads, 'id' ) );
	}

	public function test_weighted_rotation_is_proportional(): void {
		$a = $this->ad( array( 'weight' => 10 ) );
		$b = $this->ad( array( 'weight' => 30 ) );
		$p = $this->placement( array( $a['id'], $b['id'] ), array( 'strategy' => 'weighted' ) );

		$counts = $this->draws( $p, 4000 );
		$share  = $counts[ $b['id'] ] / 4000;
		$this->assertEqualsWithDelta( 0.75, $share, 0.04 );

		// A placement weight override changes the share in that placement only.
		yoursiteads()->placement_service->update(
			$p['id'],
			array(
				'pool' => array(
					array(
						'ad_id'           => $a['id'],
						'weight_override' => 30,
					),
					array( 'ad_id' => $b['id'] ),
				),
			)
		);
		$this->reset_plugin();
		$counts = $this->draws( $p, 4000 );
		$this->assertEqualsWithDelta( 0.5, $counts[ $a['id'] ] / 4000, 0.04 );
	}

	public function test_even_distribution_prefers_least_served(): void {
		$a = $this->ad();
		$b = $this->ad();
		$p = $this->placement( array( $a['id'], $b['id'] ), array( 'strategy' => 'even' ) );
		$this->stats( $a['id'], $p['id'], 40, 0 );
		$this->stats( $b['id'], $p['id'], 10, 0 );
		$this->reset_plugin();

		$this->assertSame( array( $b['id'] => 50 ), $this->draws( $p, 50 ) );
	}

	public function test_random_rotation_is_uniform(): void {
		$a = $this->ad( array( 'weight' => 1 ) );
		$b = $this->ad( array( 'weight' => 100 ) );
		$p = $this->placement( array( $a['id'], $b['id'] ), array( 'strategy' => 'random' ) );

		$counts = $this->draws( $p, 4000 );
		$this->assertEqualsWithDelta( 0.5, $counts[ $a['id'] ] / 4000, 0.04 );
	}

	public function test_performance_strategy_favours_higher_ctr(): void {
		$good = $this->ad();
		$bad  = $this->ad();
		$p    = $this->placement( array( $good['id'], $bad['id'] ), array( 'strategy' => 'performance' ) );
		$this->stats( $good['id'], $p['id'], 5000, 150, Clock::date_offset( -1 ) );
		$this->stats( $bad['id'], $p['id'], 5000, 25, Clock::date_offset( -1 ) );
		$this->reset_plugin();

		$counts = $this->draws( $p, 4000 );
		$this->assertGreaterThan( 0.7, $counts[ $good['id'] ] / 4000 );
		$this->assertGreaterThan( 0.03, $counts[ $bad['id'] ] / 4000, 'Exploration keeps testing the weaker ad.' );

		$explain = yoursiteads()->engine->explain( yoursiteads()->placements->find( $p['id'] ), new Context() );
		$this->assertSame( 'performance', $explain['strategy'] );
		$this->assertSame( $good['id'], $explain['candidates'][0]['ad_id'] );
		$this->assertEqualsWithDelta( 100, array_sum( array_column( $explain['candidates'], 'probability' ) ), 0.1 );
	}

	public function test_pacing_factor(): void {
		$now = Clock::to_ts( '2030-01-11 00:00:00' );
		// 10 of 20 days elapsed, goal 10,000: expected 5,000.
		$this->assertEqualsWithDelta( 1.0, Pacing::factor( 10000, 5000, '2030-01-01 00:00:00', '2030-01-21 00:00:00', $now ), 0.001 );
		$this->assertSame( Pacing::MIN_FACTOR, Pacing::factor( 10000, 20000, '2030-01-01 00:00:00', '2030-01-21 00:00:00', $now ) );
		$this->assertSame( Pacing::MAX_FACTOR, Pacing::factor( 10000, 1000, '2030-01-01 00:00:00', '2030-01-21 00:00:00', $now ) );
		$this->assertSame( 1.0, Pacing::factor( 0, 1000, '2030-01-01 00:00:00', '2030-01-21 00:00:00', $now ) );
		$this->assertSame( 1.0, Pacing::factor( 10000, 10, null, null, $now ) );
	}

	public function test_inactive_placement_selects_nothing(): void {
		$ad = $this->ad();
		$p  = $this->placement( array( $ad['id'] ), array( 'status' => 'inactive' ) );
		$this->assertSame( array(), yoursiteads()->engine->select( yoursiteads()->placements->find( $p['id'] ), new Context() ) );
	}
}
