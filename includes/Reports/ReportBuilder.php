<?php
/**
 * Builds report data for an ad, campaign or advertiser.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Reports;

use WP_Error;
use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Advertisers\AdvertiserRepository;
use YourWordpressAd\Analytics\Metrics;
use YourWordpressAd\Analytics\StatsQuery;
use YourWordpressAd\Campaigns\CampaignRepository;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Report data builder.
 */
class ReportBuilder {

	public const SCOPES = array( 'ad', 'campaign', 'advertiser' );

	public function __construct(
		private StatsQuery $stats,
		private AdRepository $ads,
		private CampaignRepository $campaigns,
		private AdvertiserRepository $advertisers
	) {}

	/**
	 * Normalize a date range (defaults to the last 30 days, max 2 years).
	 *
	 * @param mixed $from From.
	 * @param mixed $to   To.
	 * @return array{0:string,1:string}
	 */
	public static function range( $from, $to ): array {
		$to   = Sanitize::date( $to, Clock::today() );
		$from = Sanitize::date( $from, gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) ) );
		if ( $from > $to ) {
			[ $from, $to ] = array( $to, $from );
		}
		$min = gmdate( 'Y-m-d', strtotime( $to . ' -730 days' ) );
		return array( max( $from, $min ), $to );
	}

	/**
	 * Build report data.
	 *
	 * @param string $scope ad|campaign|advertiser.
	 * @param int    $id    Entity ID.
	 * @param string $from  Y-m-d.
	 * @param string $to    Y-m-d.
	 * @return array<string,mixed>|WP_Error
	 */
	public function build( string $scope, int $id, string $from, string $to ) {
		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			return new WP_Error( 'ywa_invalid_scope', __( 'Invalid report scope.', 'yourwordpressad' ), array( 'status' => 400 ) );
		}
		[ $from, $to ] = self::range( $from, $to );

		$entity  = null;
		$filters = array();
		$details = array();
		switch ( $scope ) {
			case 'ad':
				$entity = $this->ads->find( $id );
				if ( $entity ) {
					$filters  = array( 'ad_ids' => array( $id ) );
					$campaign = $entity['campaign_id'] ? $this->campaigns->find( $entity['campaign_id'] ) : null;
					$adv      = $entity['advertiser_id'] ? $this->advertisers->find( $entity['advertiser_id'] ) : null;
					$details  = array(
						__( 'Type', 'yourwordpressad' )   => ucfirst( $entity['type'] ),
						__( 'Status', 'yourwordpressad' ) => ucfirst( $entity['status'] ),
						__( 'Advertiser', 'yourwordpressad' ) => $adv['name'] ?? '—',
						__( 'Campaign', 'yourwordpressad' ) => $campaign['name'] ?? '—',
						__( 'Destination', 'yourwordpressad' ) => $entity['destination_url'] ?: '—',
						__( 'Campaign period', 'yourwordpressad' ) => self::period_label( $entity['start_at'] ?? ( $campaign['start_at'] ?? null ), $entity['end_at'] ?? ( $campaign['end_at'] ?? null ) ),
						__( 'Size', 'yourwordpressad' )   => $entity['width'] && $entity['height'] ? $entity['width'] . ' × ' . $entity['height'] : __( 'Responsive', 'yourwordpressad' ),
					);
				}
				break;
			case 'campaign':
				$entity = $this->campaigns->find( $id );
				if ( $entity ) {
					$filters = array( 'campaign_id' => $id );
					$adv     = $entity['advertiser_id'] ? $this->advertisers->find( $entity['advertiser_id'] ) : null;
					$details = array(
						__( 'Status', 'yourwordpressad' ) => ucfirst( $entity['status'] ),
						__( 'Objective', 'yourwordpressad' ) => ucfirst( $entity['objective'] ),
						__( 'Advertiser', 'yourwordpressad' ) => $adv['name'] ?? '—',
						__( 'Campaign period', 'yourwordpressad' ) => self::period_label( $entity['start_at'], $entity['end_at'] ),
						__( 'Advertisements', 'yourwordpressad' ) => (string) $this->ads->count( array( 'campaign_id' => $id ) ),
					);
				}
				break;
			case 'advertiser':
				$entity = $this->advertisers->find( $id );
				if ( $entity ) {
					$filters = array( 'advertiser_id' => $id );
					$details = array(
						__( 'Contact', 'yourwordpressad' ) => $entity['contact_name'] ?: '—',
						__( 'Website', 'yourwordpressad' ) => $entity['website'] ?: '—',
						__( 'Campaigns', 'yourwordpressad' ) => (string) $this->campaigns->count( array( 'advertiser_id' => $id ) ),
						__( 'Advertisements', 'yourwordpressad' ) => (string) $this->ads->count( array( 'advertiser_id' => $id ) ),
					);
				}
				break;
		}
		if ( ! $entity ) {
			return new WP_Error( 'ywa_not_found', __( 'The report subject was not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}

		[ $pfrom, $pto ] = StatsQuery::previous_period( $from, $to );
		$totals          = $this->stats->totals( $from, $to, $filters );
		$previous        = $this->stats->totals( $pfrom, $pto, $filters );
		$days            = (int) ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		$interval        = $days > 120 ? 'month' : ( $days > 62 ? 'week' : 'day' );

		$data = array(
			'scope'        => $scope,
			'id'           => $id,
			'title'        => $entity['title'] ?? $entity['name'],
			'details'      => $details,
			'period'       => array(
				'from' => $from,
				'to'   => $to,
				'days' => $days,
			),
			'previous'     => array(
				'from' => $pfrom,
				'to'   => $pto,
			),
			'totals'       => $totals,
			'prev_totals'  => $previous,
			'changes'      => array(
				'impressions'        => Metrics::change( $totals['impressions'], $previous['impressions'] ),
				'unique_impressions' => Metrics::change( $totals['unique_impressions'], $previous['unique_impressions'] ),
				'clicks'             => Metrics::change( $totals['clicks'], $previous['clicks'] ),
				'ctr'                => round( $totals['ctr'] - $previous['ctr'], 2 ),
			),
			'interval'     => $interval,
			'series'       => $this->stats->timeseries( $from, $to, $filters, $interval ),
			'daily'        => $this->stats->timeseries( $from, $to, $filters, 'day' ),
			'devices'      => $this->stats->by_device( $from, $to, $filters ),
			'placements'   => $this->stats->by_placement( $from, $to, $filters ),
			'ads'          => 'ad' === $scope ? array() : $this->stats->by_ad( $from, $to, $filters ),
			'site'         => get_bloginfo( 'name' ),
			'generated_at' => Clock::now(),
		);

		/**
		 * Filters report data (add custom sections here).
		 *
		 * @param array  $data  Report data.
		 * @param string $scope Scope.
		 * @param int    $id    ID.
		 */
		return (array) apply_filters( 'ywa_report_data', $data, $scope, $id );
	}

	/**
	 * Period label.
	 *
	 * @param string|null $start Start.
	 * @param string|null $end   End.
	 */
	public static function period_label( ?string $start, ?string $end ): string {
		$fmt = static fn ( ?string $d ) => $d ? mysql2date( get_option( 'date_format', 'Y-m-d' ), $d ) : null;
		$s   = $fmt( $start );
		$e   = $fmt( $end );
		if ( ! $s && ! $e ) {
			return __( 'Always on', 'yourwordpressad' );
		}
		return ( $s ?? __( 'Start', 'yourwordpressad' ) ) . ' – ' . ( $e ?? __( 'Ongoing', 'yourwordpressad' ) );
	}

	/**
	 * File-name friendly slug for a report.
	 *
	 * @param array<string,mixed> $data Data.
	 * @param string              $ext  File extension.
	 */
	public static function filename( array $data, string $ext ): string {
		$slug = sanitize_title( (string) $data['title'] );
		return sprintf( 'yourwordpressad-%s-%d-%s-%s-to-%s.%s', $data['scope'], $data['id'], $slug ?: 'report', $data['period']['from'], $data['period']['to'], $ext );
	}
}
