<?php
/**
 * Delivery strategy contract.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery\Strategies;

use YourWordpressAd\Delivery\RandomSource;

defined( 'ABSPATH' ) || exit;

/**
 * A strategy chooses k ads from eligible candidates.
 *
 * Each candidate is an array with:
 *  - ad_id (int), priority (int 1–10), weight (float, after overrides and pacing)
 *  - served_today (int, impressions in this placement today)
 *  - impressions_30d (int), clicks_30d (int), ctr_smoothed (float 0–1), baseline_ctr (float)
 *  - objective (string: balanced|clicks|impressions)
 */
interface StrategyInterface {

	/**
	 * Machine name.
	 */
	public function id(): string;

	/**
	 * Human label.
	 */
	public function label(): string;

	/**
	 * Short explanation shown in the admin UI.
	 */
	public function description(): string;

	/**
	 * Select up to $k ad IDs, best first.
	 *
	 * @param array<int,array<string,mixed>> $candidates Candidates keyed by ad ID.
	 * @param int                            $k          Number of ads.
	 * @param RandomSource                   $random     Random source.
	 * @return int[]
	 */
	public function select( array $candidates, int $k, RandomSource $random ): array;

	/**
	 * Probability that each candidate is chosen first (for explanations).
	 *
	 * @param array<int,array<string,mixed>> $candidates Candidates keyed by ad ID.
	 * @return array<int,float>
	 */
	public function probabilities( array $candidates ): array;
}
