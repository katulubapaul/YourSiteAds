<?php
/**
 * The ad delivery engine: eligibility filtering + strategy selection.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery;

use YourWordpressAd\Core\Clock;
use YourWordpressAd\Settings\Settings;
use YourWordpressAd\Targeting\Context;
use YourWordpressAd\Targeting\TargetingRules;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which ads fill a placement for a given context.
 */
class Engine {

	/**
	 * Prior strength (in impressions) for CTR smoothing.
	 */
	public const PRIOR_IMPRESSIONS = 100;

	/**
	 * Fallback baseline CTR when a placement has no history (1%).
	 */
	public const DEFAULT_BASELINE_CTR = 0.01;

	private RandomSource $random;

	public function __construct(
		private DeliveryIndex $index,
		private StrategyRegistry $strategies,
		private Settings $settings,
		?RandomSource $random = null
	) {
		$this->random = $random ?? new RandomSource();
	}

	/**
	 * Replace the random source (tests).
	 *
	 * @param RandomSource $random Random.
	 */
	public function set_random( RandomSource $random ): void {
		$this->random = $random;
	}

	/**
	 * Human-readable rejection reasons.
	 *
	 * @return array<string,string>
	 */
	public static function reasons(): array {
		return array(
			'placement_inactive'   => __( 'Placement is inactive.', 'yourwordpressad' ),
			'placement_device'     => __( 'Placement is hidden on this device.', 'yourwordpressad' ),
			'not_active'           => __( 'Ad is not active.', 'yourwordpressad' ),
			'campaign_inactive'    => __( 'Campaign is paused or archived.', 'yourwordpressad' ),
			'not_started'          => __( 'Schedule has not started yet.', 'yourwordpressad' ),
			'ended'                => __( 'Schedule has ended.', 'yourwordpressad' ),
			'campaign_not_started' => __( 'Campaign has not started yet.', 'yourwordpressad' ),
			'campaign_ended'       => __( 'Campaign has ended.', 'yourwordpressad' ),
			'daily_limit'          => __( 'Daily impression limit reached.', 'yourwordpressad' ),
			'total_limit'          => __( 'Total impression limit reached.', 'yourwordpressad' ),
			'campaign_daily_limit' => __( 'Campaign daily impression limit reached.', 'yourwordpressad' ),
			'campaign_total_limit' => __( 'Campaign total impression limit reached.', 'yourwordpressad' ),
			'too_wide'             => __( 'Ad is wider than the placement allows.', 'yourwordpressad' ),
			'too_tall'             => __( 'Ad is taller than the placement allows.', 'yourwordpressad' ),
			'frequency_cap'        => __( 'Visitor reached the frequency cap.', 'yourwordpressad' ),
			'already_on_page'      => __( 'Ad is already shown on this page.', 'yourwordpressad' ),
			'device'               => __( 'Device not targeted.', 'yourwordpressad' ),
			'visitor_logged_out'   => __( 'Targets logged-in visitors only.', 'yourwordpressad' ),
			'visitor_logged_in'    => __( 'Targets logged-out visitors only.', 'yourwordpressad' ),
			'content_excluded'     => __( 'Page is excluded by targeting.', 'yourwordpressad' ),
			'content_not_included' => __( 'Page is not included in targeting.', 'yourwordpressad' ),
			'day_of_week'          => __( 'Day of week not targeted.', 'yourwordpressad' ),
			'hour_of_day'          => __( 'Hour of day not targeted.', 'yourwordpressad' ),
			'country_unknown'      => __( 'Visitor country unknown (geo-targeted ad).', 'yourwordpressad' ),
			'country_not_included' => __( 'Country not targeted.', 'yourwordpressad' ),
			'country_excluded'     => __( 'Country excluded.', 'yourwordpressad' ),
		);
	}

	/**
	 * Select ads for a placement.
	 *
	 * @param array<string,mixed> $placement Placement row.
	 * @param Context             $context   Context.
	 * @return array<int,array<string,mixed>> Selected ad rows, in display order.
	 */
	public function select( array $placement, Context $context ): array {
		$evaluation = $this->evaluate( $placement, $context );
		if ( ! $evaluation['eligible'] ) {
			return array();
		}
		$strategy = $this->strategies->get( (string) $placement['strategy'] );
		$k        = max( 1, (int) $placement['ads_per_slot'] );
		$ids      = $strategy->select( $evaluation['eligible'], $k, $this->random );
		$ads      = $this->index->index()['ads'];
		$selected = array();
		foreach ( $ids as $id ) {
			if ( isset( $ads[ $id ] ) ) {
				$selected[] = $ads[ $id ];
			}
		}
		/**
		 * Filters the final selection for a placement.
		 *
		 * @param array   $selected  Ad rows.
		 * @param array   $placement Placement.
		 * @param Context $context   Context.
		 */
		return (array) apply_filters( 'ywa_selected_ads', $selected, $placement, $context );
	}

	/**
	 * Explain a decision: each candidate with rejection reason or score/probability.
	 *
	 * @param array<string,mixed> $placement Placement.
	 * @param Context             $context   Context.
	 * @return array<string,mixed>
	 */
	public function explain( array $placement, Context $context ): array {
		$evaluation    = $this->evaluate( $placement, $context );
		$strategy      = $this->strategies->get( (string) $placement['strategy'] );
		$probabilities = $evaluation['eligible'] ? $strategy->probabilities( $evaluation['eligible'] ) : array();
		$ads           = $this->index->index()['ads'];
		$reasons       = self::reasons();
		$rows          = array();

		foreach ( $evaluation['eligible'] as $id => $c ) {
			$rows[] = array(
				'ad_id'        => $id,
				'title'        => $ads[ $id ]['title'] ?? '',
				'eligible'     => true,
				'reason'       => null,
				'priority'     => $c['priority'],
				'weight'       => round( $c['weight'], 3 ),
				'pacing'       => round( $c['pacing'], 3 ),
				'served_today' => $c['served_today'],
				'ctr_smoothed' => round( $c['ctr_smoothed'] * 100, 3 ),
				'probability'  => round( ( $probabilities[ $id ] ?? 0 ) * 100, 2 ),
			);
		}
		foreach ( $evaluation['rejected'] as $id => $reason ) {
			$rows[] = array(
				'ad_id'       => $id,
				'title'       => $evaluation['titles'][ $id ] ?? ( $ads[ $id ]['title'] ?? '' ),
				'eligible'    => false,
				'reason'      => $reason,
				'reason_text' => $reasons[ $reason ] ?? $reason,
				'probability' => 0,
			);
		}
		usort( $rows, static fn ( $a, $b ) => $b['probability'] <=> $a['probability'] );

		return array(
			'placement_id'     => (int) $placement['id'],
			'strategy'         => $strategy->id(),
			'strategy_label'   => $strategy->label(),
			'ads_per_slot'     => (int) $placement['ads_per_slot'],
			'placement_reason' => $evaluation['placement_reason'],
			'candidates'       => $rows,
		);
	}

	/**
	 * Evaluate eligibility.
	 *
	 * @param array<string,mixed> $placement Placement.
	 * @param Context             $context   Context.
	 * @return array{eligible: array<int,array<string,mixed>>, rejected: array<int,string>, titles: array<int,string>, placement_reason: ?string}
	 */
	public function evaluate( array $placement, Context $context ): array {
		$index    = $this->index->index();
		$counters = $this->index->counters();
		$pid      = (int) $placement['id'];
		$pool     = isset( $placement['pool_override'] ) ? (array) $placement['pool_override'] : ( $index['pools'][ $pid ] ?? array() );
		$result   = array(
			'eligible'         => array(),
			'rejected'         => array(),
			'titles'           => array(),
			'placement_reason' => null,
		);

		if ( 'active' !== ( $placement['status'] ?? 'active' ) ) {
			$result['placement_reason'] = 'placement_inactive';
			return $result;
		}
		$devices = (array) ( $placement['devices'] ?? array() );
		if ( $devices && ! in_array( $context->device, $devices, true ) ) {
			$result['placement_reason'] = 'placement_device';
			return $result;
		}

		$now          = $context->now;
		$pacing_on    = $this->settings->bool( 'pacing' );
		$freq_on      = $this->settings->bool( 'frequency_capping' );
		$geo_on       = $this->settings->bool( 'geo_targeting' );
		$baseline     = (float) ( $counters['baseline'][ $pid ] ?? 0 );
		$baseline     = $baseline > 0 ? $baseline : self::DEFAULT_BASELINE_CTR;
		$inactive_ads = null;

		foreach ( $pool as $ad_id => $override ) {
			$ad = $index['ads'][ $ad_id ] ?? null;
			if ( ! $ad ) {
				$result['rejected'][ $ad_id ] = 'not_active';
				if ( null === $inactive_ads ) {
					$inactive_ads = $this->inactive_titles( array_keys( $pool ), $index['ads'] );
				}
				$result['titles'][ $ad_id ] = $inactive_ads[ $ad_id ] ?? '';
				continue;
			}
			$campaign = $ad['campaign_id'] ? ( $index['campaigns'][ $ad['campaign_id'] ] ?? null ) : null;
			$reason   = $this->reject_reason( $ad, $campaign, $placement, $context, $counters, $freq_on, $geo_on );
			if ( null !== $reason ) {
				$result['rejected'][ $ad_id ] = $reason;
				continue;
			}

			$weight = (float) ( null !== $override ? $override : $ad['weight'] );
			$pacing = 1.0;
			if ( $pacing_on ) {
				$pacing *= Pacing::factor( (int) $ad['total_impression_limit'], (int) ( $counters['ad_total'][ $ad_id ] ?? 0 ), $ad['start_at'], $ad['end_at'], $now );
				if ( $campaign ) {
					$pacing *= Pacing::factor( (int) $campaign['total_impression_limit'], (int) ( $counters['campaign_total'][ $campaign['id'] ] ?? 0 ), $campaign['start_at'], $campaign['end_at'], $now );
				}
			}
			[ $impr, $clk ] = $counters['perf'][ $pid ][ $ad_id ] ?? array( 0, 0 );
			$smoothed       = ( $clk + self::PRIOR_IMPRESSIONS * $baseline ) / ( $impr + self::PRIOR_IMPRESSIONS );

			$candidate = array(
				'ad_id'           => (int) $ad_id,
				'priority'        => (int) $ad['priority'],
				'base_weight'     => $weight,
				'pacing'          => $pacing,
				'weight'          => $weight * $pacing,
				'served_today'    => (int) ( $counters['placement_ad_today'][ $pid ][ $ad_id ] ?? 0 ),
				'impressions_30d' => (int) $impr,
				'clicks_30d'      => (int) $clk,
				'ctr_smoothed'    => $smoothed,
				'baseline_ctr'    => $baseline,
				'objective'       => $campaign['objective'] ?? 'balanced',
			);
			/**
			 * Filters a delivery candidate (e.g. to adjust its weight).
			 *
			 * @param array   $candidate Candidate.
			 * @param array   $ad        Ad.
			 * @param array   $placement Placement.
			 * @param Context $context   Context.
			 */
			$result['eligible'][ (int) $ad_id ] = (array) apply_filters( 'ywa_candidate_weight', $candidate, $ad, $placement, $context );
		}

		/**
		 * Filters eligible candidates for a placement.
		 *
		 * @param array   $eligible  Candidates keyed by ad ID.
		 * @param array   $placement Placement.
		 * @param Context $context   Context.
		 */
		$result['eligible'] = (array) apply_filters( 'ywa_eligible_ads', $result['eligible'], $placement, $context );
		return $result;
	}

	/**
	 * Titles of ads that are in a pool but not active.
	 *
	 * @param int[]                          $ids    Pool IDs.
	 * @param array<int,array<string,mixed>> $active Active ads.
	 * @return array<int,string>
	 */
	private function inactive_titles( array $ids, array $active ): array {
		global $wpdb;
		$missing = array_values( array_diff( $ids, array_keys( $active ) ) );
		if ( ! $missing ) {
			return array();
		}
		$table        = \YourWordpressAd\Database\Tables::ads();
		$placeholders = implode( ',', array_fill( 0, count( $missing ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM %i WHERE id IN ({$placeholders})", array_merge( array( $table ), $missing ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders are generated.
		$out          = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['id'] ] = (string) $r['title'];
		}
		return $out;
	}

	/**
	 * First failing eligibility check, or null.
	 *
	 * @param array<string,mixed>      $ad        Ad.
	 * @param array<string,mixed>|null $campaign  Campaign.
	 * @param array<string,mixed>      $placement Placement.
	 * @param Context                  $context   Context.
	 * @param array<string,mixed>      $counters  Counters.
	 * @param bool                     $freq_on   Frequency capping enabled.
	 * @param bool                     $geo_on    Geo targeting enabled.
	 */
	private function reject_reason( array $ad, ?array $campaign, array $placement, Context $context, array $counters, bool $freq_on, bool $geo_on ): ?string {
		$id  = (int) $ad['id'];
		$now = $context->now;

		if ( 'active' !== $ad['status'] ) {
			return 'not_active';
		}
		if ( in_array( $id, $context->exclude_ads, true ) ) {
			return 'already_on_page';
		}
		if ( $ad['start_at'] && Clock::to_ts( $ad['start_at'] ) > $now ) {
			return 'not_started';
		}
		if ( $ad['end_at'] && Clock::to_ts( $ad['end_at'] ) <= $now ) {
			return 'ended';
		}
		if ( $campaign ) {
			if ( 'active' !== $campaign['status'] ) {
				return 'campaign_inactive';
			}
			if ( $campaign['start_at'] && Clock::to_ts( $campaign['start_at'] ) > $now ) {
				return 'campaign_not_started';
			}
			if ( $campaign['end_at'] && Clock::to_ts( $campaign['end_at'] ) <= $now ) {
				return 'campaign_ended';
			}
			$cid = (int) $campaign['id'];
			if ( $campaign['daily_impression_limit'] && ( $counters['campaign_today'][ $cid ] ?? 0 ) >= $campaign['daily_impression_limit'] ) {
				return 'campaign_daily_limit';
			}
			if ( $campaign['total_impression_limit'] && ( $counters['campaign_total'][ $cid ] ?? 0 ) >= $campaign['total_impression_limit'] ) {
				return 'campaign_total_limit';
			}
		}
		if ( $ad['daily_impression_limit'] && ( $counters['ad_today'][ $id ] ?? 0 ) >= $ad['daily_impression_limit'] ) {
			return 'daily_limit';
		}
		if ( $ad['total_impression_limit'] && ( $counters['ad_total'][ $id ] ?? 0 ) >= $ad['total_impression_limit'] ) {
			return 'total_limit';
		}
		if ( 'responsive' !== $ad['type'] ) {
			if ( $placement['max_width'] && $ad['width'] > $placement['max_width'] ) {
				return 'too_wide';
			}
			if ( $placement['max_height'] && $ad['height'] > $placement['max_height'] ) {
				return 'too_tall';
			}
		}
		if ( $freq_on && $ad['frequency_cap'] && ( $context->frequency[ $id ] ?? 0 ) >= $ad['frequency_cap'] ) {
			return 'frequency_cap';
		}
		return TargetingRules::mismatch( (array) $ad['targeting'], $context, $geo_on );
	}
}
