<?php
/**
 * Optimization recommendations, apply and revert.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Core\Clock;
use YourSiteAds\Optimization\Statistics;
use YourSiteAds\Tests\TestCase;

/**
 * @covers \YourSiteAds\Optimization\Optimizer
 * @covers \YourSiteAds\Optimization\OptimizationLog
 * @covers \YourSiteAds\Optimization\Statistics
 */
class OptimizationTest extends TestCase {

	private array $good;
	private array $bad;
	private array $placement;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->good      = $this->ad( array( 'title' => 'Good', 'weight' => 20 ) );
		$this->bad       = $this->ad( array( 'title' => 'Bad', 'weight' => 20 ) );
		$this->placement = $this->placement( array( $this->good['id'], $this->bad['id'] ), array( 'strategy' => 'even', 'name' => 'Main' ) );
		$this->stats( $this->good['id'], $this->placement['id'], 4000, 120, Clock::date_offset( -2 ) );
		$this->stats( $this->bad['id'], $this->placement['id'], 4000, 40, Clock::date_offset( -2 ) );
	}

	private function find( string $type, int $ad_id = 0 ): ?array {
		foreach ( yoursiteads()->optimizer->recommendations() as $r ) {
			if ( $r['type'] === $type && ( ! $ad_id || ( $r['evidence']['ad_id'] ?? 0 ) === $ad_id ) ) {
				return $r;
			}
		}
		return null;
	}

	public function test_statistics_helpers(): void {
		$this->assertGreaterThan( 1.96, Statistics::z_score( 120, 4000, 40, 4000 ) );
		$this->assertLessThan( -1.96, Statistics::z_score( 40, 4000, 120, 4000 ) );
		$this->assertSame( 0.0, Statistics::z_score( 1, 0, 1, 10 ) );
		$this->assertEqualsWithDelta( 95.0, Statistics::confidence( 1.96 ), 0.2 );
		[ $lo, $hi ] = Statistics::wilson( 30, 1000 );
		$this->assertLessThan( 0.03, $lo );
		$this->assertGreaterThan( 0.03, $hi );
	}

	public function test_recommends_weight_changes_with_evidence(): void {
		$up = $this->find( 'increase_weight', $this->good['id'] );
		$this->assertNotNull( $up );
		$this->assertSame( 20, $up['action']['from'] );
		$this->assertSame( 25, $up['action']['to'] );
		$this->assertSame( 3.0, $up['evidence']['ctr'] );
		$this->assertGreaterThanOrEqual( 95, $up['evidence']['confidence'] );

		$down = $this->find( 'decrease_weight', $this->bad['id'] );
		$this->assertSame( 15, $down['action']['to'] );

		$this->assertNotNull( $this->find( 'switch_strategy' ), 'Even distribution ignores weights, so a switch is suggested.' );
	}

	public function test_apply_and_revert(): void {
		$up    = $this->find( 'increase_weight', $this->good['id'] );
		$entry = yoursiteads()->optimization_log->apply( $up['id'] );
		$this->assertIsArray( $entry );
		$this->assertSame( 25, yoursiteads()->placements->pool( $this->placement['id'] )[ $this->good['id'] ] );
		$this->assertSame( 20, yoursiteads()->ads->find( $this->good['id'] )['weight'], 'Only the placement override changes.' );
		$this->assertSame( 'weight_override', $entry['field'] );
		$this->assertFalse( $entry['is_automatic'] );

		$this->assertWPError( yoursiteads()->optimization_log->apply( 'ffffffffffff' ) );

		$reverted = yoursiteads()->optimization_log->revert( $entry['id'] );
		$this->assertNotNull( $reverted['reverted_at'] );
		$this->assertNull( yoursiteads()->placements->pool( $this->placement['id'] )[ $this->good['id'] ] );
		$this->assertWPError( yoursiteads()->optimization_log->revert( $entry['id'] ), 'Cannot revert twice.' );
	}

	public function test_revert_refuses_when_value_changed_since(): void {
		$entry = yoursiteads()->optimization_log->apply( $this->find( 'switch_strategy' )['id'] );
		$this->assertSame( 'performance', yoursiteads()->placements->find( $this->placement['id'] )['strategy'] );
		yoursiteads()->placement_service->update( $this->placement['id'], array( 'strategy' => 'random' ) );
		$result = yoursiteads()->optimization_log->revert( $entry['id'] );
		$this->assertWPError( $result );
		$this->assertSame( 'yoursiteads_changed_since', $result->get_error_code() );
	}

	public function test_automatic_optimization_is_rate_limited(): void {
		$changes = yoursiteads()->optimization_log->auto_apply();
		$this->assertSame( 2, $changes, 'Increase and decrease weights; strategy changes are never automatic.' );
		$this->assertSame( 'even', yoursiteads()->placements->find( $this->placement['id'] )['strategy'] );
		$this->assertSame( 0, yoursiteads()->optimization_log->auto_apply(), 'At most one change per ad and placement per week.' );
		$log = yoursiteads()->optimization_log->recent();
		$this->assertTrue( $log[0]['is_automatic'] );
	}

	public function test_informational_recommendations(): void {
		$unassigned = $this->ad( array( 'title' => 'Lonely' ) );
		$this->ad(
			array(
				'title'  => 'Ending',
				'end_at' => gmdate( 'Y-m-d H:i:s', Clock::local_ts() + DAY_IN_SECONDS ),
			)
		);
		$this->placement( array(), array( 'name' => 'Empty' ) );
		$this->assertNotNull( $this->find( 'unassigned', $unassigned['id'] ) );
		$this->assertNotNull( $this->find( 'ending_soon' ) );
		$this->assertNotNull( $this->find( 'no_active_ads' ) );
		$this->assertNull( $this->find( 'unassigned', $unassigned['id'] )['action'], 'Informational notes have no action.' );
	}
}
