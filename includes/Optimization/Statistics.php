<?php
/**
 * Statistical helpers for optimization.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Optimization;

defined( 'ABSPATH' ) || exit;

/**
 * Pure statistics.
 */
final class Statistics {

	/**
	 * Two-proportion z-score: positive when proportion 1 is higher.
	 *
	 * @param int $c1 Successes 1.
	 * @param int $n1 Trials 1.
	 * @param int $c2 Successes 2.
	 * @param int $n2 Trials 2.
	 */
	public static function z_score( int $c1, int $n1, int $c2, int $n2 ): float {
		if ( $n1 <= 0 || $n2 <= 0 ) {
			return 0.0;
		}
		$p1 = $c1 / $n1;
		$p2 = $c2 / $n2;
		$p  = ( $c1 + $c2 ) / ( $n1 + $n2 );
		$se = sqrt( $p * ( 1 - $p ) * ( 1 / $n1 + 1 / $n2 ) );
		return $se > 0 ? ( $p1 - $p2 ) / $se : 0.0;
	}

	/**
	 * Approximate two-sided confidence (0–100) from a z-score.
	 *
	 * @param float $z Z.
	 */
	public static function confidence( float $z ): float {
		return round( ( 1 - 2 * ( 1 - self::normal_cdf( abs( $z ) ) ) ) * 100, 1 );
	}

	/**
	 * Standard normal CDF (Abramowitz–Stegun approximation).
	 *
	 * @param float $x X.
	 */
	public static function normal_cdf( float $x ): float {
		$t    = 1 / ( 1 + 0.2316419 * abs( $x ) );
		$d    = 0.3989423 * exp( -$x * $x / 2 );
		$prob = $d * $t * ( 0.3193815 + $t * ( -0.3565638 + $t * ( 1.781478 + $t * ( -1.821256 + $t * 1.330274 ) ) ) );
		return $x > 0 ? 1 - $prob : $prob;
	}

	/**
	 * Wilson score interval for a proportion (95%).
	 *
	 * @param int $successes Successes.
	 * @param int $trials    Trials.
	 * @return array{0:float,1:float}
	 */
	public static function wilson( int $successes, int $trials ): array {
		if ( $trials <= 0 ) {
			return array( 0.0, 0.0 );
		}
		$z      = 1.96;
		$p      = $successes / $trials;
		$den    = 1 + $z * $z / $trials;
		$center = $p + $z * $z / ( 2 * $trials );
		$margin = $z * sqrt( ( $p * ( 1 - $p ) + $z * $z / ( 4 * $trials ) ) / $trials );
		return array( max( 0.0, ( $center - $margin ) / $den ), min( 1.0, ( $center + $margin ) / $den ) );
	}
}
