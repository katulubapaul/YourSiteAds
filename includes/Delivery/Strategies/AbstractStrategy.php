<?php
/**
 * Shared strategy helpers.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery\Strategies;

use YourWordpressAd\Delivery\RandomSource;

defined( 'ABSPATH' ) || exit;

/**
 * Base strategy: weighted sampling without replacement over a score function.
 */
abstract class AbstractStrategy implements StrategyInterface {

	/**
	 * Score used for proportional selection.
	 *
	 * @param array<string,mixed> $candidate Candidate.
	 */
	abstract protected function score( array $candidate ): float;

	public function select( array $candidates, int $k, RandomSource $random ): array {
		$scores = array();
		foreach ( $candidates as $id => $c ) {
			$scores[ $id ] = $this->score( $c );
		}
		return self::sample( $scores, $k, $random );
	}

	public function probabilities( array $candidates ): array {
		$scores = array();
		foreach ( $candidates as $id => $c ) {
			$scores[ $id ] = max( 0.0, $this->score( $c ) );
		}
		return self::normalize( $scores );
	}

	/**
	 * Weighted sampling without replacement.
	 *
	 * @param array<int,float> $scores Scores.
	 * @param int              $k      Count.
	 * @param RandomSource     $random Random.
	 * @return int[]
	 */
	public static function sample( array $scores, int $k, RandomSource $random ): array {
		$picked = array();
		$taken  = 0;
		while ( $scores && $taken < $k ) {
			$id = $random->pick_weighted( $scores );
			if ( null === $id ) {
				break;
			}
			$picked[] = (int) $id;
			++$taken;
			unset( $scores[ $id ] );
		}
		return $picked;
	}

	/**
	 * Normalize scores to probabilities.
	 *
	 * @param array<int,float> $scores Scores.
	 * @return array<int,float>
	 */
	public static function normalize( array $scores ): array {
		$total = array_sum( $scores );
		$n     = count( $scores );
		$out   = array();
		foreach ( $scores as $id => $s ) {
			$out[ $id ] = $total > 0 ? $s / $total : ( $n ? 1 / $n : 0.0 );
		}
		return $out;
	}
}
