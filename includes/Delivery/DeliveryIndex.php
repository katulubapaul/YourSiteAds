<?php
/**
 * Cached delivery data: active ads, campaigns, placements, pools and counters.
 *
 * Serving an ad must not run heavy queries, so everything the engine needs is
 * loaded in a few queries and cached (persistent object cache if available,
 * otherwise transients). Writes invalidate the cache; counters are refreshed
 * after each aggregation run and at least once per day.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Delivery;

use YourSiteAds\Ads\AdRepository;
use YourSiteAds\Campaigns\CampaignRepository;
use YourSiteAds\Core\Clock;
use YourSiteAds\Database\Tables;
use YourSiteAds\Placements\PlacementRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery index.
 */
class DeliveryIndex {

	public const INDEX_KEY    = 'yoursiteads_delivery_index';
	public const COUNTERS_KEY = 'yoursiteads_delivery_counters';

	/**
	 * Per-request memo.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $index = null;

	/**
	 * Per-request memo.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $counters = null;

	public function __construct(
		private AdRepository $ads,
		private CampaignRepository $campaigns,
		private PlacementRepository $placements
	) {}

	/**
	 * Register invalidation hooks.
	 */
	public function register(): void {
		foreach ( array( 'yoursiteads_ad_saved', 'yoursiteads_ad_deleted', 'yoursiteads_campaign_saved', 'yoursiteads_campaign_deleted', 'yoursiteads_placement_saved', 'yoursiteads_placement_deleted', 'yoursiteads_settings_updated', 'yoursiteads_optimization_applied' ) as $hook ) {
			add_action( $hook, array( $this, 'invalidate' ) );
		}
		add_action( 'yoursiteads_aggregated', array( $this, 'invalidate_counters' ) );
	}

	/**
	 * Drop cached index.
	 */
	public function invalidate(): void {
		$this->index = null;
		delete_transient( self::INDEX_KEY );
	}

	/**
	 * Drop cached counters.
	 */
	public function invalidate_counters(): void {
		$this->counters = null;
		delete_transient( self::COUNTERS_KEY );
	}

	/**
	 * Index data.
	 *
	 * @return array{ads: array<int,array<string,mixed>>, campaigns: array<int,array<string,mixed>>, placements: array<int,array<string,mixed>>, pools: array<int,array<int,int|null>>}
	 */
	public function index(): array {
		if ( null !== $this->index ) {
			return $this->index;
		}
		$cached = get_transient( self::INDEX_KEY );
		if ( is_array( $cached ) && isset( $cached['ads'], $cached['pools'] ) ) {
			$this->index = $cached;
			return $cached;
		}
		$ads = $this->ads->active();
		// Strip heavy fields that the engine does not need.
		foreach ( $ads as &$ad ) {
			unset( $ad['notes'], $ad['description'], $ad['meta'] );
		}
		unset( $ad );
		$this->index = array(
			'ads'        => $ads,
			'campaigns'  => $this->campaigns->all_keyed(),
			'placements' => $this->placements->active(),
			'pools'      => $this->placements->all_pools(),
		);
		set_transient( self::INDEX_KEY, $this->index, DAY_IN_SECONDS );
		return $this->index;
	}

	/**
	 * Counters used for limits, even distribution and performance.
	 *
	 * @return array<string,mixed>
	 */
	public function counters(): array {
		if ( null !== $this->counters && ( $this->counters['date'] ?? '' ) === Clock::today() ) {
			return $this->counters;
		}
		$cached = get_transient( self::COUNTERS_KEY );
		if ( is_array( $cached ) && ( $cached['date'] ?? '' ) === Clock::today() ) {
			$this->counters = $cached;
			return $cached;
		}
		$this->counters = $this->compute_counters();
		set_transient( self::COUNTERS_KEY, $this->counters, HOUR_IN_SECONDS );
		return $this->counters;
	}

	/**
	 * Compute counters from aggregated stats.
	 *
	 * @return array<string,mixed>
	 */
	public function compute_counters(): array {
		global $wpdb;
		$stats = Tables::stats_daily();
		$ads   = Tables::ads();
		$today = Clock::today();
		$from  = Clock::date_offset( -29 );

		$out = array(
			'date'               => $today,
			'ad_today'           => array(),
			'ad_total'           => array(),
			'campaign_today'     => array(),
			'campaign_total'     => array(),
			'placement_ad_today' => array(),
			'perf'               => array(),
			'baseline'           => array(),
		);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT s.ad_id, s.placement_id, SUM(s.impressions) AS impr, a.campaign_id FROM %i s LEFT JOIN %i a ON a.id = s.ad_id WHERE s.stat_date = %s GROUP BY s.ad_id, s.placement_id, a.campaign_id', $stats, $ads, $today ),
			ARRAY_A
		);
		foreach ( (array) $rows as $r ) {
			$ad_id = (int) $r['ad_id'];
			$impr  = (int) $r['impr'];
			$cid   = (int) $r['campaign_id'];

			$out['ad_today'][ $ad_id ]                                       = ( $out['ad_today'][ $ad_id ] ?? 0 ) + $impr;
			$out['placement_ad_today'][ (int) $r['placement_id'] ][ $ad_id ] = $impr;
			if ( $cid ) {
				$out['campaign_today'][ $cid ] = ( $out['campaign_today'][ $cid ] ?? 0 ) + $impr;
			}
		}

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, campaign_id, total_impressions FROM %i', $ads ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$out['ad_total'][ (int) $r['id'] ] = (int) $r['total_impressions'];
			if ( (int) $r['campaign_id'] ) {
				$out['campaign_total'][ (int) $r['campaign_id'] ] = ( $out['campaign_total'][ (int) $r['campaign_id'] ] ?? 0 ) + (int) $r['total_impressions'];
			}
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT placement_id, ad_id, SUM(impressions) AS impr, SUM(clicks) AS clk FROM %i WHERE stat_date >= %s GROUP BY placement_id, ad_id', $stats, $from ),
			ARRAY_A
		);
		// phpcs:enable
		$totals = array();
		foreach ( (array) $rows as $r ) {
			$pid                                      = (int) $r['placement_id'];
			$out['perf'][ $pid ][ (int) $r['ad_id'] ] = array( (int) $r['impr'], (int) $r['clk'] );
			$totals[ $pid ]                           = array(
				( $totals[ $pid ][0] ?? 0 ) + (int) $r['impr'],
				( $totals[ $pid ][1] ?? 0 ) + (int) $r['clk'],
			);
		}
		foreach ( $totals as $pid => [ $impr, $clk ] ) {
			$out['baseline'][ $pid ] = $impr > 0 ? $clk / $impr : 0.0;
		}
		return $out;
	}
}
