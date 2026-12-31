<?php
/**
 * /ywa/v1/analytics and /ywa/v1/dashboard
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Analytics\Aggregator;
use YourWordpressAd\Analytics\Metrics;
use YourWordpressAd\Analytics\StatsQuery;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Optimization\Optimizer;
use YourWordpressAd\Placements\PlacementRepository;
use YourWordpressAd\Campaigns\CampaignRepository;
use YourWordpressAd\Advertisers\AdvertiserRepository;
use YourWordpressAd\Reports\ReportBuilder;
use YourWordpressAd\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Analytics REST controller.
 */
class AnalyticsController extends BaseController {

	public function __construct(
		private StatsQuery $stats,
		private Aggregator $aggregator,
		private AdRepository $ads,
		private PlacementRepository $placements,
		private CampaignRepository $campaigns,
		private AdvertiserRepository $advertisers,
		private Optimizer $optimizer
	) {}

	public function routes(): void {
		$filters = array(
			'from'          => array( 'type' => 'string' ),
			'to'            => array( 'type' => 'string' ),
			'ad_id'         => array( 'type' => 'integer' ),
			'placement_id'  => array( 'type' => 'integer' ),
			'campaign_id'   => array( 'type' => 'integer' ),
			'advertiser_id' => array( 'type' => 'integer' ),
			'device'        => array(
				'type' => 'string',
				'enum' => array( '', 'desktop', 'tablet', 'mobile' ),
			),
			'interval'      => array(
				'type'    => 'string',
				'enum'    => array( 'day', 'week', 'month' ),
				'default' => 'day',
			),
		);
		register_rest_route(
			self::NS,
			'/analytics',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'analytics' ),
				'permission_callback' => array( $this, 'can_report' ),
				'args'                => $filters,
			)
		);
		register_rest_route(
			self::NS,
			'/analytics/compare',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'compare' ),
				'permission_callback' => array( $this, 'can_report' ),
				'args'                => array_merge( $filters, array( 'ids' => array( 'type' => 'string' ) ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/dashboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'dashboard' ),
				'permission_callback' => array( $this, 'can_report' ),
			)
		);
	}

	/**
	 * Filters from request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private function filters( WP_REST_Request $request ): array {
		$f = array();
		if ( $request->get_param( 'ad_id' ) ) {
			$f['ad_ids'] = array( absint( $request->get_param( 'ad_id' ) ) );
		}
		foreach ( array( 'placement_id', 'campaign_id', 'advertiser_id' ) as $k ) {
			if ( $request->get_param( $k ) ) {
				$f[ $k ] = absint( $request->get_param( $k ) );
			}
		}
		if ( $request->get_param( 'device' ) ) {
			$f['device'] = (string) $request->get_param( 'device' );
		}
		return $f;
	}

	/**
	 * Full analytics payload for a range.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function analytics( WP_REST_Request $request ): WP_REST_Response {
		$this->aggregator->run( 2 );
		[ $from, $to ]   = ReportBuilder::range( $request->get_param( 'from' ), $request->get_param( 'to' ) );
		[ $pfrom, $pto ] = StatsQuery::previous_period( $from, $to );
		$f               = $this->filters( $request );
		$totals          = $this->stats->totals( $from, $to, $f );
		$prev            = $this->stats->totals( $pfrom, $pto, $f );
		$by_ad           = $this->stats->by_ad( $from, $to, $f );
		$min             = max( 50, (int) ( $totals['impressions'] / max( 1, count( $by_ad ) ) / 10 ) );
		$min             = min( $min, 500 );

		return new WP_REST_Response(
			array(
				'range'       => array(
					'from' => $from,
					'to'   => $to,
				),
				'previous'    => array(
					'from' => $pfrom,
					'to'   => $pto,
				),
				'totals'      => $totals,
				'prev_totals' => $prev,
				'changes'     => array(
					'impressions'        => Metrics::change( $totals['impressions'], $prev['impressions'] ),
					'unique_impressions' => Metrics::change( $totals['unique_impressions'], $prev['unique_impressions'] ),
					'clicks'             => Metrics::change( $totals['clicks'], $prev['clicks'] ),
					'ctr'                => $prev['impressions'] > 0 ? round( $totals['ctr'] - $prev['ctr'], 2 ) : null,
				),
				'series'      => $this->stats->timeseries( $from, $to, $f, (string) $request->get_param( 'interval' ) ),
				'ads'         => $by_ad,
				'ranking'     => StatsQuery::rank( $by_ad, $min ) + array( 'min_impressions' => $min ),
				'placements'  => $this->stats->by_placement( $from, $to, $f ),
				'devices'     => $this->stats->by_device( $from, $to, $f ),
				'campaigns'   => $this->stats->by_group( 'campaign', $from, $to, $f ),
				'advertisers' => $this->stats->by_group( 'advertiser', $from, $to, $f ),
				'pending'     => $this->aggregator->pending(),
			)
		);
	}

	/**
	 * Compare up to 6 ads.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function compare( WP_REST_Request $request ): WP_REST_Response {
		$this->aggregator->run( 2 );
		[ $from, $to ] = ReportBuilder::range( $request->get_param( 'from' ), $request->get_param( 'to' ) );
		$ids           = array_slice( Sanitize::id_list( (string) $request->get_param( 'ids' ) ), 0, 6 );
		$ads           = $this->ads->find_many( $ids );
		$out           = array();
		foreach ( $this->stats->compare( $ids, $from, $to ) as $id => $series ) {
			$out[] = array(
				'ad_id'  => $id,
				'title'  => $ads[ $id ]['title'] ?? '#' . $id,
				'totals' => $this->stats->totals( $from, $to, array( 'ad_ids' => array( $id ) ) ),
				'series' => $series,
			);
		}
		return new WP_REST_Response(
			array(
				'range' => array(
					'from' => $from,
					'to'   => $to,
				),
				'ads'   => $out,
			)
		);
	}

	/**
	 * Overview dashboard.
	 */
	public function dashboard(): WP_REST_Response {
		$this->aggregator->run( 2 );
		$today = Clock::today();
		$from  = Clock::date_offset( -29 );
		$by_ad = $this->stats->by_ad( $from, $today );
		$recs  = $this->optimizer->recommendations();

		return new WP_REST_Response(
			array(
				'counts'          => array(
					'ads'         => $this->ads->status_counts(),
					'placements'  => $this->placements->count(),
					'campaigns'   => $this->campaigns->count(),
					'advertisers' => $this->advertisers->count(),
				),
				'today'           => $this->stats->totals( $today, $today ),
				'yesterday'       => $this->stats->totals( Clock::date_offset( -1 ), Clock::date_offset( -1 ) ),
				'last30'          => $this->stats->totals( $from, $today ),
				'prev30'          => $this->stats->totals( Clock::date_offset( -59 ), Clock::date_offset( -30 ) ),
				'series'          => $this->stats->timeseries( $from, $today ),
				'top_ads'         => array_slice( $by_ad, 0, 5 ),
				'ranking'         => StatsQuery::rank( $by_ad, 100, 5 ),
				'devices'         => $this->stats->by_device( $from, $today ),
				'recommendations' => array_slice( array_values( array_filter( $recs, static fn ( $r ) => 'info' !== $r['severity'] || 'collecting' !== $r['type'] ) ), 0, 5 ),
				'pending'         => $this->aggregator->pending(),
			)
		);
	}
}
