<?php
/**
 * Weighted rotation.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery\Strategies;

defined( 'ABSPATH' ) || exit;

/**
 * P(ad) = weight / Σ weights.
 */
class WeightedStrategy extends AbstractStrategy {

	public function id(): string {
		return 'weighted';
	}

	public function label(): string {
		return __( 'Weighted rotation', 'yourwordpressad' );
	}

	public function description(): string {
		return __( 'Ads rotate in proportion to their weight. An ad with weight 20 is shown twice as often as one with weight 10.', 'yourwordpressad' );
	}

	protected function score( array $candidate ): float {
		return max( 0.0, (float) $candidate['weight'] );
	}
}
