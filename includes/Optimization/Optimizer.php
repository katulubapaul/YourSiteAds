<?php
/**
 * Optimization engine: analyses performance and produces transparent,
 * reversible recommendations.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Optimization;

use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Analytics\Metrics;
use YourWordpressAd\Analytics\StatsQuery;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Placements\PlacementRepository;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Optimizer.
 */
class Optimizer {

	/**
	 * Z-score needed to call a difference significant (95% two-sided).
	 */
	public const Z_THRESHOLD = 1.96;

	/**
	 * Analysis window in days.
	 */
	public const WINDOW_DAYS = 30;

	public function __construct(
		private StatsQuery $stats,
		private AdRepository $ads,
		private PlacementRepository $placements,
		private Settings $settings
	) {}

	/**
	 * Build recommendations.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recommendations(): array {
		$from    = Clock::date_offset( -( self::WINDOW_DAYS - 1 ) );
		$to      = Clock::today();
		$min     = max( 50, $this->settings->int( 'optimization_min_impr' ) );
		$step    = max( 1, $this->settings->int( 'optimization_step' ) );
		$all_ads = $this->ads->query( array( 'per_page' => 0 ) )['items'];
		$ads     = array();
		foreach ( $all_ads as $ad ) {
			$ads[ $ad['id'] ] = $ad;
		}
		$pools    = $this->placements->all_pools();
		$out      = array();
		$assigned = array();

		foreach ( $this->placements->query( array( 'per_page' => 0 ) )['items'] as $placement ) {
			if ( 'active' !== $placement['status'] ) {
				continue;
			}
			$pid    = (int) $placement['id'];
			$pool   = $pools[ $pid ] ?? array();
			$active = array_filter( array_keys( $pool ), static fn ( $id ) => isset( $ads[ $id ] ) && 'active' === $ads[ $id ]['status'] );
			foreach ( array_keys( $pool ) as $id ) {
				$assigned[ $id ] = true;
			}
			if ( ! $active ) {
				$out[] = $this->rec(
					'no_active_ads',
					'warning',
					/* translators: %s: placement name. */
					sprintf( __( '"%s" has no active ads', 'yourwordpressad' ), $placement['name'] ),
					__( 'This placement is published but nothing can be shown in it. Assign or activate at least one advertisement.', 'yourwordpressad' ),
					array( 'placement_id' => $pid ),
					null
				);
				continue;
			}

			$rows = array();
			foreach ( $this->stats->by_ad( $from, $to, array( 'placement_id' => $pid ) ) as $r ) {
				$rows[ $r['ad_id'] ] = $r;
			}
			$tot_i  = array_sum( array_map( static fn ( $r ) => $r['impressions'], $rows ) );
			$tot_c  = array_sum( array_map( static fn ( $r ) => $r['clicks'], $rows ) );
			$avg    = Metrics::ctr( $tot_c, $tot_i );
			$winner = false;

			foreach ( $active as $ad_id ) {
				$ad     = $ads[ $ad_id ];
				$r      = $rows[ $ad_id ] ?? Metrics::decorate( array( 'ad_id' => $ad_id ) );
				$weight = null !== $pool[ $ad_id ] ? (int) $pool[ $ad_id ] : (int) $ad['weight'];

				if ( $r['impressions'] < $min ) {
					$out[] = $this->rec(
						'collecting',
						'info',
						/* translators: 1: ad title, 2: placement name. */
						sprintf( __( 'Collecting data for "%1$s" in "%2$s"', 'yourwordpressad' ), $ad['title'], $placement['name'] ),
						/* translators: 1: impressions, 2: minimum. */
						sprintf( __( '%1$s of %2$s impressions needed before performance can be judged.', 'yourwordpressad' ), number_format_i18n( $r['impressions'] ), number_format_i18n( $min ) ),
						array(
							'placement_id' => $pid,
							'ad_id'        => $ad_id,
							'impressions'  => $r['impressions'],
						),
						null
					);
					continue;
				}

				$rest_i = $tot_i - $r['impressions'];
				$rest_c = $tot_c - $r['clicks'];
				if ( $rest_i < $min ) {
					continue; // Nothing to compare against.
				}
				$z        = Statistics::z_score( $r['clicks'], $r['impressions'], $rest_c, $rest_i );
				$rest_ctr = Metrics::ctr( $rest_c, $rest_i );
				$evidence = array(
					'placement_id'  => $pid,
					'ad_id'         => $ad_id,
					'impressions'   => $r['impressions'],
					'clicks'        => $r['clicks'],
					'ctr'           => $r['ctr'],
					'placement_ctr' => $avg,
					'others_ctr'    => $rest_ctr,
					'z'             => round( $z, 2 ),
					'confidence'    => Statistics::confidence( $z ),
					'window_days'   => self::WINDOW_DAYS,
				);

				if ( $z >= self::Z_THRESHOLD && $weight < 100 ) {
					$winner = true;
					$new    = min( 100, (int) ceil( $weight * ( 1 + $step / 100 ) ) );
					$out[]  = $this->rec(
						'increase_weight',
						'success',
						/* translators: 1: ad title, 2: placement. */
						sprintf( __( 'Give "%1$s" more delivery in "%2$s"', 'yourwordpressad' ), $ad['title'], $placement['name'] ),
						/* translators: 1: ad CTR, 2: others CTR, 3: confidence, 4: old weight, 5: new weight. */
						sprintf( __( 'CTR %1$s%% vs %2$s%% for the other ads in this placement (%3$s%% confidence). Raise its weight here from %4$d to %5$d.', 'yourwordpressad' ), number_format_i18n( $r['ctr'], 2 ), number_format_i18n( $rest_ctr, 2 ), number_format_i18n( $evidence['confidence'], 1 ), $weight, $new ),
						$evidence,
						array(
							'kind'         => 'weight_override',
							'placement_id' => $pid,
							'ad_id'        => $ad_id,
							'from'         => $weight,
							'to'           => $new,
						),
						true
					);
				} elseif ( $z <= -self::Z_THRESHOLD ) {
					if ( 0 === $r['clicks'] && $r['impressions'] >= 4 * $min ) {
						$out[] = $this->rec(
							'pause_ad',
							'warning',
							/* translators: %s: ad title. */
							sprintf( __( 'Consider pausing "%s"', 'yourwordpressad' ), $ad['title'] ),
							/* translators: 1: impressions, 2: placement. */
							sprintf( __( 'No clicks after %1$s impressions in "%2$s". Try a new creative or pause it.', 'yourwordpressad' ), number_format_i18n( $r['impressions'] ), $placement['name'] ),
							$evidence,
							array(
								'kind'  => 'ad_status',
								'ad_id' => $ad_id,
								'from'  => $ad['status'],
								'to'    => 'paused',
							),
							false
						);
					} elseif ( $weight > 1 ) {
						$new   = max( 1, (int) floor( $weight * ( 1 - $step / 100 ) ) );
						$out[] = $this->rec(
							'decrease_weight',
							'warning',
							/* translators: 1: ad title, 2: placement. */
							sprintf( __( '"%1$s" underperforms in "%2$s"', 'yourwordpressad' ), $ad['title'], $placement['name'] ),
							/* translators: 1: ad CTR, 2: others CTR, 3: confidence, 4: old weight, 5: new weight. */
							sprintf( __( 'CTR %1$s%% vs %2$s%% for the other ads (%3$s%% confidence). Lower its weight here from %4$d to %5$d.', 'yourwordpressad' ), number_format_i18n( $r['ctr'], 2 ), number_format_i18n( $rest_ctr, 2 ), number_format_i18n( $evidence['confidence'], 1 ), $weight, $new ),
							$evidence,
							array(
								'kind'         => 'weight_override',
								'placement_id' => $pid,
								'ad_id'        => $ad_id,
								'from'         => $weight,
								'to'           => $new,
							),
							true
						);
					}
				}
			}

			if ( $winner && ! in_array( $placement['strategy'], array( 'performance', 'weighted' ), true ) ) {
				$out[] = $this->rec(
					'switch_strategy',
					'info',
					/* translators: %s: placement name. */
					sprintf( __( 'Let "%s" favour better ads automatically', 'yourwordpressad' ), $placement['name'] ),
					__( 'This placement has a statistically clear winner, but its strategy ignores weights. Switch to "Performance optimized" so better-performing ads are shown more often.', 'yourwordpressad' ),
					array( 'placement_id' => $pid ),
					array(
						'kind'         => 'placement_strategy',
						'placement_id' => $pid,
						'from'         => $placement['strategy'],
						'to'           => 'performance',
					),
					false
				);
			}
		}

		$now = Clock::local_ts();
		foreach ( $ads as $ad ) {
			if ( 'active' !== $ad['status'] ) {
				continue;
			}
			if ( empty( $assigned[ $ad['id'] ] ) ) {
				$out[] = $this->rec(
					'unassigned',
					'warning',
					/* translators: %s: ad title. */
					sprintf( __( '"%s" is active but not in any placement', 'yourwordpressad' ), $ad['title'] ),
					__( 'Assign it to a placement, or embed it with its shortcode, so it can be shown.', 'yourwordpressad' ),
					array( 'ad_id' => $ad['id'] ),
					null
				);
			}
			if ( $ad['end_at'] && Clock::to_ts( $ad['end_at'] ) > $now && Clock::to_ts( $ad['end_at'] ) - $now < 3 * DAY_IN_SECONDS ) {
				$out[] = $this->rec(
					'ending_soon',
					'info',
					/* translators: %s: ad title. */
					sprintf( __( '"%s" ends soon', 'yourwordpressad' ), $ad['title'] ),
					/* translators: %s: end date. */
					sprintf( __( 'The schedule ends on %s. Extend it or prepare a replacement.', 'yourwordpressad' ), mysql2date( get_option( 'date_format', 'Y-m-d' ), $ad['end_at'] ) ),
					array( 'ad_id' => $ad['id'] ),
					null
				);
			}
			if ( $ad['total_impression_limit'] && $ad['total_impressions'] >= 0.9 * $ad['total_impression_limit'] ) {
				$out[] = $this->rec(
					'limit_nearly_reached',
					'info',
					/* translators: %s: ad title. */
					sprintf( __( '"%s" has nearly reached its impression limit', 'yourwordpressad' ), $ad['title'] ),
					/* translators: 1: delivered, 2: limit. */
					sprintf( __( '%1$s of %2$s impressions delivered.', 'yourwordpressad' ), number_format_i18n( $ad['total_impressions'] ), number_format_i18n( $ad['total_impression_limit'] ) ),
					array( 'ad_id' => $ad['id'] ),
					null
				);
			}
		}

		/**
		 * Filters optimization recommendations. Add your own rules (e.g. an AI provider) here.
		 *
		 * @param array $out Recommendations.
		 */
		$out   = (array) apply_filters( 'ywa_optimization_rules', $out );
		$order = array(
			'success' => 0,
			'warning' => 1,
			'info'    => 2,
		);
		usort( $out, static fn ( $a, $b ) => ( $order[ $a['severity'] ] ?? 3 ) <=> ( $order[ $b['severity'] ] ?? 3 ) );
		return $out;
	}

	/**
	 * Recommendation record.
	 *
	 * @param string                   $type     Type.
	 * @param string                   $severity success|warning|info.
	 * @param string                   $title    Title.
	 * @param string                   $message  Message.
	 * @param array<string,mixed>      $evidence Evidence.
	 * @param array<string,mixed>|null $action   Action.
	 * @param bool                     $auto     Eligible for automatic optimization.
	 * @return array<string,mixed>
	 */
	private function rec( string $type, string $severity, string $title, string $message, array $evidence, ?array $action, bool $auto = false ): array {
		return array(
			'id'       => substr( md5( $type . '|' . wp_json_encode( $action ?? $evidence ) ), 0, 12 ),
			'type'     => $type,
			'severity' => $severity,
			'title'    => $title,
			'message'  => $message,
			'evidence' => $evidence,
			'action'   => $action,
			'auto'     => $auto && null !== $action,
		);
	}
}
