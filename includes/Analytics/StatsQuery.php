<?php
/**
 * Read models over aggregated daily statistics.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Analytics;

use YourWordpressAd\Database\Tables;
use YourWordpressAd\Targeting\DeviceDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Analytics queries. Never touches the raw events table.
 */
class StatsQuery {

	/**
	 * Build WHERE clause for filters.
	 *
	 * Filters: ad_ids (int[]), placement_id, campaign_id, advertiser_id, device (name).
	 *
	 * @param string              $from    Y-m-d.
	 * @param string              $to      Y-m-d.
	 * @param array<string,mixed> $filters Filters.
	 * @return string Prepared SQL fragment starting with WHERE.
	 */
	private function where( string $from, string $to, array $filters ): string {
		global $wpdb;
		$sql = $wpdb->prepare( 'WHERE s.stat_date BETWEEN %s AND %s', $from, $to );
		if ( isset( $filters['ad_ids'] ) ) {
			$ids  = array_values( array_filter( array_map( 'intval', (array) $filters['ad_ids'] ) ) );
			$sql .= $ids ? ' AND s.ad_id IN (' . implode( ',', $ids ) . ')' : ' AND 1=0';
		}
		if ( ! empty( $filters['placement_id'] ) ) {
			$sql .= $wpdb->prepare( ' AND s.placement_id = %d', $filters['placement_id'] );
		}
		if ( ! empty( $filters['campaign_id'] ) ) {
			$sql .= $wpdb->prepare( ' AND a.campaign_id = %d', $filters['campaign_id'] );
		}
		if ( ! empty( $filters['advertiser_id'] ) ) {
			$sql .= $wpdb->prepare( ' AND a.advertiser_id = %d', $filters['advertiser_id'] );
		}
		if ( ! empty( $filters['device'] ) && isset( DeviceDetector::CODES[ $filters['device'] ] ) ) {
			$sql .= $wpdb->prepare( ' AND s.device = %d', DeviceDetector::CODES[ $filters['device'] ] );
		}
		if ( isset( $filters['include_demo'] ) && ! $filters['include_demo'] ) {
			$sql .= ' AND (a.is_demo = 0 OR a.is_demo IS NULL)';
		}
		return $sql;
	}

	/**
	 * FROM clause with the ads join.
	 */
	private function from(): string {
		global $wpdb;
		return $wpdb->prepare( 'FROM %i s LEFT JOIN %i a ON a.id = s.ad_id', Tables::stats_daily(), Tables::ads() );
	}

	/**
	 * Prepared LEFT JOIN fragment.
	 *
	 * @param string $table       Table.
	 * @param string $alias       Alias.
	 * @param string $outer_alias Alias of the joined-to table.
	 * @param string $outer_col   Column on the joined-to table.
	 */
	private function join( string $table, string $alias, string $outer_alias, string $outer_col ): string {
		global $wpdb;
		return $wpdb->prepare( 'LEFT JOIN %i %i ON %i.id = %i.%i', $table, $alias, $alias, $outer_alias, $outer_col );
	}

	/**
	 * Totals.
	 *
	 * @param string              $from    From.
	 * @param string              $to      To.
	 * @param array<string,mixed> $filters Filters.
	 * @return array{impressions:int,unique_impressions:int,clicks:int,ctr:float}
	 */
	public function totals( string $from, string $to, array $filters = array() ): array {
		global $wpdb;
		$row = $wpdb->get_row( "SELECT SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks {$this->from()} {$this->where( $from, $to, $filters )}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- every fragment is built with $wpdb->prepare() or a whitelist.
		return Metrics::decorate( (array) $row );
	}

	/**
	 * Time series, zero-filled.
	 *
	 * @param string              $from     From.
	 * @param string              $to       To.
	 * @param array<string,mixed> $filters  Filters.
	 * @param string              $interval day|week|month.
	 * @return array<int,array<string,mixed>>
	 */
	public function timeseries( string $from, string $to, array $filters = array(), string $interval = 'day' ): array {
		global $wpdb;
		$rows  = $wpdb->get_results( "SELECT s.stat_date AS d, SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks {$this->from()} {$this->where( $from, $to, $filters )} GROUP BY s.stat_date", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- every fragment is built with $wpdb->prepare() or a whitelist.
		$byday = array();
		foreach ( (array) $rows as $r ) {
			$byday[ $r['d'] ] = $r;
		}

		$buckets = array();
		$cursor  = new \DateTimeImmutable( $from, new \DateTimeZone( 'UTC' ) );
		$end     = new \DateTimeImmutable( $to, new \DateTimeZone( 'UTC' ) );
		while ( $cursor <= $end ) {
			$day = $cursor->format( 'Y-m-d' );
			$key = self::bucket( $day, $interval );
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'period'             => $key,
					'impressions'        => 0,
					'unique_impressions' => 0,
					'clicks'             => 0,
				);
			}
			if ( isset( $byday[ $day ] ) ) {
				$buckets[ $key ]['impressions']        += (int) $byday[ $day ]['impressions'];
				$buckets[ $key ]['unique_impressions'] += (int) $byday[ $day ]['unique_impressions'];
				$buckets[ $key ]['clicks']             += (int) $byday[ $day ]['clicks'];
			}
			$cursor = $cursor->modify( '+1 day' );
		}
		return array_values( array_map( array( Metrics::class, 'decorate' ), $buckets ) );
	}

	/**
	 * Bucket key for a day.
	 *
	 * @param string $day      Y-m-d.
	 * @param string $interval day|week|month.
	 */
	public static function bucket( string $day, string $interval ): string {
		$dt = new \DateTimeImmutable( $day, new \DateTimeZone( 'UTC' ) );
		switch ( $interval ) {
			case 'week':
				// ISO week starting Monday, labelled by its Monday.
				return $dt->modify( '-' . ( (int) $dt->format( 'N' ) - 1 ) . ' days' )->format( 'Y-m-d' );
			case 'month':
				return $dt->format( 'Y-m' );
			default:
				return $day;
		}
	}

	/**
	 * Breakdown by ad.
	 *
	 * @param string              $from    From.
	 * @param string              $to      To.
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	public function by_ad( string $from, string $to, array $filters = array() ): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT s.ad_id, a.title, a.status, a.type, a.campaign_id, a.advertiser_id, a.weight, a.priority, SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks {$this->from()} {$this->where( $from, $to, $filters )} GROUP BY s.ad_id, a.title, a.status, a.type, a.campaign_id, a.advertiser_id, a.weight, a.priority ORDER BY impressions DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- every fragment is built with $wpdb->prepare() or a whitelist.
		return array_map(
			static function ( $r ) {
				$r                  = Metrics::decorate( $r );
				$r['ad_id']         = (int) $r['ad_id'];
				$r['campaign_id']   = (int) $r['campaign_id'];
				$r['advertiser_id'] = (int) $r['advertiser_id'];
				$r['weight']        = (int) $r['weight'];
				$r['priority']      = (int) $r['priority'];
				$r['title']         = null === $r['title'] ? sprintf( '#%d', $r['ad_id'] ) : $r['title'];
				return $r;
			},
			(array) $rows
		);
	}

	/**
	 * Breakdown by placement.
	 *
	 * @param string              $from    From.
	 * @param string              $to      To.
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	public function by_placement( string $from, string $to, array $filters = array() ): array {
		global $wpdb;
				$rows = $wpdb->get_results( "SELECT s.placement_id, p.name, p.location, SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks {$this->from()} {$this->join( Tables::placements(), 'p', 's', 'placement_id' )} {$this->where( $from, $to, $filters )} GROUP BY s.placement_id, p.name, p.location ORDER BY impressions DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- every fragment is built with $wpdb->prepare() or a whitelist.
		return array_map(
			static function ( $r ) {
				$r                 = Metrics::decorate( $r );
				$r['placement_id'] = (int) $r['placement_id'];
				$r['name']         = $r['name'] ?? ( 0 === $r['placement_id'] ? __( 'Direct (no placement)', 'yourwordpressad' ) : sprintf( '#%d', $r['placement_id'] ) );
				return $r;
			},
			(array) $rows
		);
	}

	/**
	 * Breakdown by device.
	 *
	 * @param string              $from    From.
	 * @param string              $to      To.
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	public function by_device( string $from, string $to, array $filters = array() ): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT s.device, SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks {$this->from()} {$this->where( $from, $to, $filters )} GROUP BY s.device", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- every fragment is built with $wpdb->prepare() or a whitelist.
		$out  = array();
		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $d ) {
			$out[ $d ] = Metrics::decorate( array( 'device' => $d ) );
		}
		foreach ( (array) $rows as $r ) {
			$name         = DeviceDetector::name( (int) $r['device'] );
			$r['device']  = $name;
			$out[ $name ] = Metrics::decorate( $r );
		}
		return array_values( $out );
	}

	/**
	 * Breakdown by campaign or advertiser.
	 *
	 * @param string              $group   campaign|advertiser.
	 * @param string              $from    From.
	 * @param string              $to      To.
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	public function by_group( string $group, string $from, string $to, array $filters = array() ): array {
		global $wpdb;
		// Both values come from a fixed whitelist.
		$col   = 'advertiser' === $group ? 'advertiser_id' : 'campaign_id';
		$table = 'advertiser' === $group ? Tables::advertisers() : Tables::campaigns();
		$join  = $this->join( $table, 'g', 'a', $col );
		$rows  = $wpdb->get_results( "SELECT a.{$col} AS id, g.name, SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks, COUNT(DISTINCT s.ad_id) AS ads {$this->from()} {$join} {$this->where( $from, $to, $filters )} GROUP BY a.{$col}, g.name ORDER BY impressions DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- every fragment is built with $wpdb->prepare() or a whitelist.
		return array_map(
			static function ( $r ) {
				$r         = Metrics::decorate( $r );
				$r['id']   = (int) $r['id'];
				$r['ads']  = (int) $r['ads'];
				$r['name'] = $r['name'] ?? __( '(none)', 'yourwordpressad' );
				return $r;
			},
			(array) $rows
		);
	}

	/**
	 * Daily rows per ad (for comparisons).
	 *
	 * @param int[]  $ad_ids Ad IDs.
	 * @param string $from   From.
	 * @param string $to     To.
	 * @return array<int,array<int,array<string,mixed>>> ad_id => series.
	 */
	public function compare( array $ad_ids, string $from, string $to ): array {
		$out = array();
		foreach ( array_slice( array_values( array_filter( array_map( 'intval', $ad_ids ) ) ), 0, 6 ) as $id ) {
			$out[ $id ] = $this->timeseries( $from, $to, array( 'ad_ids' => array( $id ) ) );
		}
		return $out;
	}

	/**
	 * Top and underperforming ads by CTR among ads with enough impressions.
	 *
	 * Ads are split at the pooled average CTR of the qualifying ads: ads at or
	 * above it are "top", ads below it are "under". An ad can therefore never be
	 * in both lists, and a small site with few ads still sees its weak ones.
	 *
	 * @param array<int,array<string,mixed>> $rows            by_ad() rows.
	 * @param int                            $min_impressions Minimum impressions.
	 * @param int                            $limit           Limit.
	 * @return array{top: array<int,array<string,mixed>>, under: array<int,array<string,mixed>>}
	 */
	public static function rank( array $rows, int $min_impressions = 100, int $limit = 5 ): array {
		$qualified = array_values( array_filter( $rows, static fn ( $r ) => $r['impressions'] >= $min_impressions ) );
		$impr      = array_sum( array_column( $qualified, 'impressions' ) );
		$clicks    = array_sum( array_column( $qualified, 'clicks' ) );
		$average   = Metrics::ctr( (int) $clicks, (int) $impr );

		$top   = array_values( array_filter( $qualified, static fn ( $r ) => $r['ctr'] >= $average ) );
		$under = array_values( array_filter( $qualified, static fn ( $r ) => $r['ctr'] < $average ) );
		usort( $top, static fn ( $a, $b ) => array( $b['ctr'], $b['clicks'] ) <=> array( $a['ctr'], $a['clicks'] ) );
		usort( $under, static fn ( $a, $b ) => array( $a['ctr'], -$a['impressions'] ) <=> array( $b['ctr'], -$b['impressions'] ) );
		return array(
			'top'         => array_slice( $top, 0, $limit ),
			'under'       => array_slice( $under, 0, $limit ),
			'average_ctr' => $average,
		);
	}

	/**
	 * The previous period of the same length.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @return array{0:string,1:string}
	 */
	public static function previous_period( string $from, string $to ): array {
		$f    = new \DateTimeImmutable( $from, new \DateTimeZone( 'UTC' ) );
		$t    = new \DateTimeImmutable( $to, new \DateTimeZone( 'UTC' ) );
		$days = (int) $f->diff( $t )->days + 1;
		return array( $f->modify( "-{$days} days" )->format( 'Y-m-d' ), $f->modify( '-1 day' )->format( 'Y-m-d' ) );
	}
}
