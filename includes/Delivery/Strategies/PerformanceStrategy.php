<?php
/**
 * Performance-based optimization (auction-inspired scoring).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery\Strategies;

use YourWordpressAd\Delivery\RandomSource;

defined( 'ABSPATH' ) || exit;

/**
 * Score = weight × quality × (priority / 5), where quality is the ad's
 * smoothed CTR relative to the placement baseline. A share of traffic
 * (exploration) is spread uniformly so new ads can prove themselves.
 */
class PerformanceStrategy extends AbstractStrategy {

	/**
	 * Constructor.
	 *
	 * @param float $exploration Share of uniform exploration (0–0.5).
	 */
	public function __construct( private float $exploration = 0.1 ) {
		$this->exploration = max( 0.0, min( 0.5, $exploration ) );
	}

	public function id(): string {
		return 'performance';
	}

	public function label(): string {
		return __( 'Performance optimized', 'yourwordpressad' );
	}

	public function description(): string {
		return __( 'Ranks ads by weight × expected click-through rate × priority, similar to an auction score. Ads with better CTR win more often; a small share of traffic keeps testing every ad.', 'yourwordpressad' );
	}

	/**
	 * Quality factor relative to the placement baseline.
	 *
	 * @param array<string,mixed> $candidate Candidate.
	 */
	public static function quality( array $candidate ): float {
		if ( 'impressions' === ( $candidate['objective'] ?? 'balanced' ) ) {
			return 1.0;
		}
		$baseline = (float) ( $candidate['baseline_ctr'] ?? 0 );
		$ctr      = (float) ( $candidate['ctr_smoothed'] ?? 0 );
		if ( $baseline <= 0 ) {
			return 1.0;
		}
		return max( 0.05, min( 20.0, $ctr / $baseline ) );
	}

	protected function score( array $candidate ): float {
		return max( 0.0, (float) $candidate['weight'] ) * self::quality( $candidate ) * ( max( 1, (int) $candidate['priority'] ) / 5 );
	}

	public function select( array $candidates, int $k, RandomSource $random ): array {
		if ( $this->exploration > 0 && $random->next() < $this->exploration ) {
			$uniform = array_fill_keys( array_keys( $candidates ), 1.0 );
			return self::sample( $uniform, $k, $random );
		}
		return parent::select( $candidates, $k, $random );
	}

	public function probabilities( array $candidates ): array {
		$n   = count( $candidates );
		$exp = parent::probabilities( $candidates );
		$out = array();
		foreach ( $exp as $id => $p ) {
			$out[ $id ] = $this->exploration / max( 1, $n ) + ( 1 - $this->exploration ) * $p;
		}
		return $out;
	}
}
