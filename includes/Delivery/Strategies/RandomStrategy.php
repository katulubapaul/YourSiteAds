<?php
/**
 * Uniform random rotation.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Delivery\Strategies;

defined( 'ABSPATH' ) || exit;

/**
 * Every eligible ad has the same chance.
 */
class RandomStrategy extends AbstractStrategy {

	public function id(): string {
		return 'random';
	}

	public function label(): string {
		return __( 'Random rotation', 'yoursiteads' );
	}

	public function description(): string {
		return __( 'Every eligible ad has the same chance of being shown. Weights and priorities are ignored.', 'yoursiteads' );
	}

	protected function score( array $candidate ): float {
		return 1.0;
	}
}
