<?php
/**
 * WP-CLI commands: `wp ywa <command>`.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Cli;

use WP_CLI;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Core\Plugin;
use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Manage YourWordpressAd from the command line.
 */
class Commands {

	public function __construct( private Plugin $plugin ) {}

	/**
	 * Aggregate pending raw events into daily statistics.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ywa aggregate
	 *
	 * @param array<int,string>    $args  Args.
	 * @param array<string,string> $assoc Assoc args.
	 */
	public function aggregate( $args, $assoc ): void {
		add_filter( 'ywa_aggregation_settle_seconds', '__return_zero' );
		$n = $this->plugin->aggregator->run( 1000 );
		WP_CLI::success( sprintf( '%d events aggregated.', $n ) );
	}

	/**
	 * Apply the data retention policy now.
	 *
	 * @param array<int,string>    $args  Args.
	 * @param array<string,string> $assoc Assoc args.
	 */
	public function prune( $args, $assoc ): void {
		$r = $this->plugin->retention->run();
		WP_CLI::success( sprintf( 'Removed %d raw events, %d daily rows, %d expired share links.', $r['events'], $r['stats'], $r['share_links'] ) );
	}

	/**
	 * Show performance totals.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Number of days. Default 30.
	 *
	 * [--format=<format>]
	 * : table, csv, json. Default table.
	 *
	 * @param array<int,string>    $args  Args.
	 * @param array<string,string> $assoc Assoc args.
	 */
	public function stats( $args, $assoc ): void {
		$days = max( 1, (int) ( $assoc['days'] ?? 30 ) );
		$rows = $this->plugin->stats->by_ad( Clock::date_offset( -( $days - 1 ) ), Clock::today() );
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'ad_id', 'title', 'status', 'impressions', 'unique_impressions', 'clicks', 'ctr' ) );
	}

	/**
	 * Create clearly labelled demo data for local development and testing.
	 *
	 * Demo ads, campaigns, advertisers and placements are flagged `is_demo` and
	 * titled "[Demo] …". Their simulated statistics belong only to those demo
	 * records and are deleted with `wp ywa unseed`. Never run this on a
	 * production site whose analytics you rely on.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Days of simulated history. Default 45.
	 *
	 * [--yes]
	 * : Skip confirmation.
	 *
	 * @param array<int,string>    $args  Args.
	 * @param array<string,string> $assoc Assoc args.
	 */
	public function seed( $args, $assoc ): void {
		global $wpdb;
		WP_CLI::confirm( 'This creates [Demo] records with simulated statistics. Continue?', $assoc );
		$days = max( 1, min( 365, (int) ( $assoc['days'] ?? 45 ) ) );
		$p    = $this->plugin;
		$img  = YWA_URL . 'assets/images/';

		$adv   = $p->advertiser_service->create(
			array(
				'name'         => '[Demo] Northwind Outdoor',
				'contact_name' => 'Demo Contact',
				'email'        => 'demo@example.com',
				'website'      => 'https://example.com/',
				'is_demo'      => true,
			)
		);
		$adv2  = $p->advertiser_service->create(
			array(
				'name'    => '[Demo] Bluebird Coffee',
				'website' => 'https://example.org/',
				'is_demo' => true,
			)
		);
		$camp  = $p->campaign_service->create(
			array(
				'name'          => '[Demo] Spring Sale',
				'advertiser_id' => $adv['id'],
				'objective'     => 'clicks',
				'start_at'      => Clock::date_offset( -$days ) . ' 00:00:00',
				'end_at'        => Clock::date_offset( 30 ) . ' 23:59:00',
				'is_demo'       => true,
			)
		);
		$camp2 = $p->campaign_service->create(
			array(
				'name'          => '[Demo] Morning Brew',
				'advertiser_id' => $adv2['id'],
				'objective'     => 'balanced',
				'is_demo'       => true,
			)
		);

		$specs = array(
			array( 'image', '[Demo] Leaderboard: Spring Sale', $camp['id'], 'demo-leaderboard.svg', 728, 90, 0.012 ),
			array( 'image', '[Demo] Rectangle: Hiking Gear', $camp['id'], 'demo-rectangle.svg', 300, 250, 0.021 ),
			array( 'responsive', '[Demo] Responsive: Tents', $camp['id'], 'demo-leaderboard.svg', 0, 0, 0.009 ),
			array( 'text', '[Demo] Text: Fresh Coffee', $camp2['id'], '', 0, 0, 0.016 ),
			array( 'text', '[Demo] Text: Coffee Subscription', $camp2['id'], '', 0, 0, 0.004 ),
		);
		$ads   = array();
		foreach ( $specs as [ $type, $title, $cid, $file, $w, $h, $ctr ] ) {
			$ad = $p->ad_service->create(
				array(
					'title'            => $title,
					'type'             => $type,
					'status'           => 'active',
					'campaign_id'      => $cid,
					'destination_url'  => 'https://example.com/?utm_source=ywa-demo',
					'image_url'        => $file ? $img . $file : '',
					'image_mobile_url' => 'responsive' === $type ? $img . 'demo-mobile.svg' : '',
					'width'            => $w,
					'height'           => $h,
					'headline'         => 'text' === $type ? str_replace( '[Demo] Text: ', '', $title ) : '',
					'body'             => 'text' === $type ? 'Roasted this week. Free delivery on your first order.' : '',
					'cta_text'         => 'text' === $type ? 'Order now' : '',
					'weight'           => 10,
					'priority'         => 5,
					'is_demo'          => true,
				)
			);
			if ( is_wp_error( $ad ) ) {
				WP_CLI::error( $ad->get_error_message() );
			}
			$ad['sim_ctr'] = $ctr;
			$ads[]         = $ad;
		}

		$after  = $p->placement_service->create(
			array(
				'name'     => '[Demo] After content',
				'location' => 'after_content',
				'strategy' => 'performance',
				'pool'     => array_map( static fn ( $a ) => array( 'ad_id' => $a['id'] ), array( $ads[0], $ads[2], $ads[3], $ads[4] ) ),
				'is_demo'  => true,
			)
		);
		$side   = $p->placement_service->create(
			array(
				'name'      => '[Demo] Sidebar',
				'location'  => 'sidebar',
				'strategy'  => 'weighted',
				'max_width' => 300,
				'pool'      => array_map( static fn ( $a ) => array( 'ad_id' => $a['id'] ), array( $ads[1], $ads[3] ) ),
				'is_demo'   => true,
			)
		);
		$manual = $p->placement_service->create(
			array(
				'name'     => '[Demo] Manual banner',
				'slug'     => 'demo-banner',
				'location' => 'manual',
				'strategy' => 'even',
				'pool'     => array_map( static fn ( $a ) => array( 'ad_id' => $a['id'] ), $ads ),
				'is_demo'  => true,
			)
		);

		// Simulated daily statistics for demo ads only.
		// phpcs:disable WordPress.WP.AlternativeFunctions -- seeded, reproducible demo data.
		mt_srand( 42 );
		$stats   = Tables::stats_daily();
		$devices = array(
			1 => 0.55,
			2 => 0.12,
			3 => 0.33,
		);
		$pools   = array(
			$after['id']  => array( $ads[0], $ads[2], $ads[3], $ads[4] ),
			$side['id']   => array( $ads[1], $ads[3] ),
			$manual['id'] => $ads,
		);
		$totals  = array();
		for ( $d = $days; $d >= 1; $d-- ) {
			$date    = Clock::date_offset( -$d );
			$weekday = (int) gmdate( 'N', strtotime( $date ) );
			$season  = ( $weekday >= 6 ? 0.7 : 1.0 ) * ( 1 + ( $days - $d ) / ( 3 * $days ) );
			foreach ( $pools as $pid => $pool_ads ) {
				foreach ( $pool_ads as $ad ) {
					foreach ( $devices as $dev => $share ) {
						$impr   = (int) round( ( 120 + mt_rand( 0, 80 ) ) * $season * $share * ( $pid === $manual['id'] ? 0.4 : 1 ) );
						$ctr    = $ad['sim_ctr'] * ( 3 === $dev ? 0.8 : 1.0 ) * ( 0.7 + mt_rand( 0, 60 ) / 100 );
						$clicks = 0;
						for ( $i = 0; $i < $impr; $i++ ) {
							if ( mt_rand() / mt_getrandmax() < $ctr ) {
								++$clicks;
							}
						}
						$unique = (int) round( $impr * ( 0.62 + mt_rand( 0, 20 ) / 100 ) );
						$wpdb->query( $wpdb->prepare( "INSERT INTO {$stats} (stat_date, ad_id, placement_id, device, impressions, unique_impressions, clicks) VALUES (%s, %d, %d, %d, %d, %d, %d) ON DUPLICATE KEY UPDATE impressions = VALUES(impressions), unique_impressions = VALUES(unique_impressions), clicks = VALUES(clicks)", $date, $ad['id'], $pid, $dev, $impr, $unique, $clicks ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$totals[ $ad['id'] ][0] = ( $totals[ $ad['id'] ][0] ?? 0 ) + $impr;
						$totals[ $ad['id'] ][1] = ( $totals[ $ad['id'] ][1] ?? 0 ) + $clicks;
					}
				}
			}
		}
		// phpcs:enable
		foreach ( $totals as $id => [ $i, $c ] ) {
			$p->ads->set_counters( $id, $i, $c );
		}
		$p->index->invalidate();
		$p->index->invalidate_counters();
		WP_CLI::success( sprintf( 'Created 2 advertisers, 2 campaigns, %d ads, 3 placements and %d days of simulated statistics (all marked [Demo]).', count( $ads ), $days ) );
	}

	/**
	 * Delete all demo data created by `wp ywa seed`.
	 *
	 * @param array<int,string>    $args  Args.
	 * @param array<string,string> $assoc Assoc args.
	 */
	public function unseed( $args, $assoc ): void {
		$p = $this->plugin;
		$n = 0;
		foreach ( $p->ads->query(
			array(
				'where'    => array( 'is_demo' => 1 ),
				'per_page' => 0,
			)
		)['items'] as $ad ) {
			$p->ad_service->delete( $ad['id'] );
			++$n;
		}
		foreach ( $p->placements->query(
			array(
				'where'    => array( 'is_demo' => 1 ),
				'per_page' => 0,
			)
		)['items'] as $pl ) {
			$p->placement_service->delete( $pl['id'] );
		}
		foreach ( $p->campaigns->query(
			array(
				'where'    => array( 'is_demo' => 1 ),
				'per_page' => 0,
			)
		)['items'] as $c ) {
			$p->campaign_service->delete( $c['id'] );
		}
		foreach ( $p->advertisers->query(
			array(
				'where'    => array( 'is_demo' => 1 ),
				'per_page' => 0,
			)
		)['items'] as $a ) {
			$p->advertiser_service->delete( $a['id'] );
		}
		$p->index->invalidate_counters();
		WP_CLI::success( sprintf( 'Removed %d demo ads and related demo records.', $n ) );
	}
}
