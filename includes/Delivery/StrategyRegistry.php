<?php
/**
 * Strategy registry.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery;

use YourWordpressAd\Delivery\Strategies\EvenStrategy;
use YourWordpressAd\Delivery\Strategies\PerformanceStrategy;
use YourWordpressAd\Delivery\Strategies\PriorityStrategy;
use YourWordpressAd\Delivery\Strategies\RandomStrategy;
use YourWordpressAd\Delivery\Strategies\StrategyInterface;
use YourWordpressAd\Delivery\Strategies\WeightedStrategy;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Holds available delivery strategies.
 */
class StrategyRegistry {

	/**
	 * Strategies by ID.
	 *
	 * @var array<string,StrategyInterface>|null
	 */
	private ?array $strategies = null;

	public function __construct( private Settings $settings ) {}

	/**
	 * All strategies.
	 *
	 * @return array<string,StrategyInterface>
	 */
	public function all(): array {
		if ( null === $this->strategies ) {
			$list = array(
				new PriorityStrategy(),
				new WeightedStrategy(),
				new EvenStrategy(),
				new RandomStrategy(),
				new PerformanceStrategy( $this->settings->int( 'optimization_exploration' ) / 100 ),
			);
			/**
			 * Filters available delivery strategies. Add instances of StrategyInterface.
			 *
			 * @param StrategyInterface[] $list Strategies.
			 */
			$list             = (array) apply_filters( 'ywa_delivery_strategies', $list );
			$this->strategies = array();
			foreach ( $list as $strategy ) {
				if ( $strategy instanceof StrategyInterface ) {
					$this->strategies[ $strategy->id() ] = $strategy;
				}
			}
		}
		return $this->strategies;
	}

	/**
	 * Whether a strategy exists.
	 *
	 * @param string $id ID.
	 */
	public function has( string $id ): bool {
		return isset( $this->all()[ $id ] );
	}

	/**
	 * Get a strategy, falling back to weighted.
	 *
	 * @param string $id ID.
	 */
	public function get( string $id ): StrategyInterface {
		$all = $this->all();
		return $all[ $id ] ?? $all['weighted'] ?? new WeightedStrategy();
	}

	/**
	 * Reset (for setting changes / tests).
	 */
	public function reset(): void {
		$this->strategies = null;
	}

	/**
	 * Strategy descriptions for the UI.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function describe(): array {
		$out = array();
		foreach ( $this->all() as $s ) {
			$out[] = array(
				'id'          => $s->id(),
				'label'       => $s->label(),
				'description' => $s->description(),
			);
		}
		return $out;
	}
}
