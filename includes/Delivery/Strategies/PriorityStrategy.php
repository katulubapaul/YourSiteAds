<?php
/**
 * Highest priority first.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery\Strategies;

use YourWordpressAd\Delivery\RandomSource;

defined( 'ABSPATH' ) || exit;

/**
 * Only the highest priority tier is shown; weights break ties within the tier.
 */
class PriorityStrategy extends AbstractStrategy {

	public function id(): string {
		return 'priority';
	}

	public function label(): string {
		return __( 'Highest priority', 'yourwordpressad' );
	}

	public function description(): string {
		return __( 'Ads with the highest priority are always shown first. Within the same priority, ads rotate by weight. Lower priorities fill remaining slots or take over when higher ones reach their limits.', 'yourwordpressad' );
	}

	protected function score( array $candidate ): float {
		return max( 0.0, (float) $candidate['weight'] );
	}

	/**
	 * Group candidates by priority, descending.
	 *
	 * @param array<int,array<string,mixed>> $candidates Candidates.
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	private function tiers( array $candidates ): array {
		$tiers = array();
		foreach ( $candidates as $id => $c ) {
			$tiers[ (int) $c['priority'] ][ $id ] = $c;
		}
		krsort( $tiers );
		return $tiers;
	}

	public function select( array $candidates, int $k, RandomSource $random ): array {
		$picked = array();
		foreach ( $this->tiers( $candidates ) as $tier ) {
			if ( count( $picked ) >= $k ) {
				break;
			}
			$picked = array_merge( $picked, parent::select( $tier, $k - count( $picked ), $random ) );
		}
		return $picked;
	}

	public function probabilities( array $candidates ): array {
		$out = array_fill_keys( array_keys( $candidates ), 0.0 );
		$top = $this->tiers( $candidates );
		if ( $top ) {
			$first = reset( $top );
			foreach ( parent::probabilities( $first ) as $id => $p ) {
				$out[ $id ] = $p;
			}
		}
		return $out;
	}
}
