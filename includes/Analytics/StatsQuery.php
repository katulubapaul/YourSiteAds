<?php
/**
 * Read models over aggregated daily statistics.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Analytics;

use YourSiteAds\Database\Db;
use YourSiteAds\Database\Tables;
use YourSiteAds\Targeting\DeviceDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Analytics queries. Never touches the raw events table.
 */
class StatsQuery {

	/**
	 * Statistics query over the daily table joined with ads (and optionally one more table).
	 *
	 * Every part of the SQL is a placeholder template; all identifiers and values are
	 * bound by $wpdb->prepare() inside Db.
	 *
	 * Filters: ad_ids (int[]), placement_id, campaign_id, advertiser_id, device (name), include_demo.
	 *
	 * @param string                        $select  SELECT list template (may contain %i).
	 * @param array<int,mixed>              $sargs   Values for the SELECT list.
	 * @param string                        $from    Y-m-d.
	 * @param string                        $to      Y-m-d.
	 * @param array<string,mixed>           $filters Filters.
	 * @param string                        $tail    GROUP BY / ORDER BY template (may contain %i).
	 * @param array<int,mixed>              $targs   Values for the tail.
	 * @param array{0:string,1:string}|null $join Extra LEFT JOIN: [table, column on the joined row "s.x" or "a.x"].
	 * @return array<int,array<string,mixed>>
	 */
	private function select( string $select, array $sargs, string $from, string $to, array $filters, string $tail = '', array $targs = array(), ?array $join = null ): array {
		$sql  = 'SELECT ' . $select . ' FROM %i s LEFT JOIN %i a ON a.id = s.ad_id';
		$args = array_merge( $sargs, array( Tables::stats_daily(), Tables::ads() ) );
		if ( $join ) {
			[ $outer_alias, $outer_col ] = explode( '.', $join[1], 2 );
			$sql                        .= ' LEFT JOIN %i j ON j.id = %i.%i';
			array_push( $args, $join[0], $outer_alias, $outer_col );
		}
		$sql   .= ' WHERE s.stat_date BETWEEN %s AND %s';
		$args[] = $from;
		$args[] = $to;
		if ( isset( $filters['ad_ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'intval', (array) $filters['ad_ids'] ) ) );
			if ( $ids ) {
				$sql .= ' AND s.ad_id IN (' . Db::in( $ids ) . ')';
				$args = array_merge( $args, $ids );
			} else {
				$sql .= ' AND 1=0';
			}
		}
		foreach ( array(
			'placement_id'  => 's.placement_id',
			'campaign_id'   => 'a.campaign_id',
			'advertiser_id' => 'a.advertiser_id',
		) as $key => $column ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$sql   .= ' AND ' . $column . ' = %d';
				$args[] = (int) $filters[ $key ];
			}
		}
		if ( ! empty( $filters['device'] ) && isset( DeviceDetector::CODES[ $filters['device'] ] ) ) {
			$sql   .= ' AND s.device = %d';
			$args[] = DeviceDetector::CODES[ $filters['device'] ];
		}
		if ( isset( $filters['include_demo'] ) && ! $filters['include_demo'] ) {
			$sql .= ' AND (a.is_demo = 0 OR a.is_demo IS NULL)';
		}
		return Db::results( $sql . ( '' !== $tail ? ' ' . $tail : '' ), array_merge( $args, $targs ) );
	}

	private const METRICS = 'SUM(s.impressions) AS impressions, SUM(s.unique_impressions) AS unique_impressions, SUM(s.clicks) AS clicks';

	/**
	 * Totals.
	 *
	 * @param string              $from    From.
	 * @param string              $to      To.
	 * @param array<string,mixed> $filters Filters.
	 * @return array{impressions:int,unique_impressions:int,clicks:int,ctr:float}
	 */
	public function totals( string $from, string $to, array $filters = array() ): array {
		$rows = $this->select( self::METRICS, array(), $from, $to, $filters );
		return Metrics::decorate( $rows[0] ?? array() );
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
		$rows  = $this->select( 's.stat_date AS d, ' . self::METRICS, array(), $from, $to, $filters, 'GROUP BY s.stat_date' );
		$byday = array();
		foreach ( $rows as $r ) {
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
		$rows = $this->select(
			's.ad_id, a.title, a.status, a.type, a.campaign_id, a.advertiser_id, a.weight, a.priority, ' . self::METRICS,
			array(),
			$from,
			$to,
			$filters,
			'GROUP BY s.ad_id, a.title, a.status, a.type, a.campaign_id, a.advertiser_id, a.weight, a.priority ORDER BY impressions DESC'
		);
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
			$rows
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
		$rows = $this->select(
			's.placement_id, j.name, j.location, ' . self::METRICS,
			array(),
			$from,
			$to,
			$filters,
			'GROUP BY s.placement_id, j.name, j.location ORDER BY impressions DESC',
			array(),
			array( Tables::placements(), 's.placement_id' )
		);
		return array_map(
			static function ( $r ) {
				$r                 = Metrics::decorate( $r );
				$r['placement_id'] = (int) $r['placement_id'];
				$r['name']         = $r['name'] ?? ( 0 === $r['placement_id'] ? __( 'Direct (no placement)', 'yoursiteads' ) : sprintf( '#%d', $r['placement_id'] ) );
				return $r;
			},
			$rows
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
		$rows = $this->select( 's.device, ' . self::METRICS, array(), $from, $to, $filters, 'GROUP BY s.device' );
		$out  = array();
		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $d ) {
			$out[ $d ] = Metrics::decorate( array( 'device' => $d ) );
		}
		foreach ( $rows as $r ) {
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
		$col   = 'advertiser' === $group ? 'advertiser_id' : 'campaign_id';
		$table = 'advertiser' === $group ? Tables::advertisers() : Tables::campaigns();
		$rows  = $this->select(
			'a.%i AS id, j.name, ' . self::METRICS . ', COUNT(DISTINCT s.ad_id) AS ads',
			array( $col ),
			$from,
			$to,
			$filters,
			'GROUP BY a.%i, j.name ORDER BY impressions DESC',
			array( $col ),
			array( $table, 'a.' . $col )
		);
		return array_map(
			static function ( $r ) {
				$r         = Metrics::decorate( $r );
				$r['id']   = (int) $r['id'];
				$r['ads']  = (int) $r['ads'];
				$r['name'] = $r['name'] ?? __( '(none)', 'yoursiteads' );
				return $r;
			},
			$rows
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
