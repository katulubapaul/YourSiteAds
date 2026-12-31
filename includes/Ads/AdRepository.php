<?php
/**
 * Advertisement storage.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Ads;

use YourWordpressAd\Database\Repository;
use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Ads table repository.
 */
class AdRepository extends Repository {

	public function table(): string {
		return Tables::ads();
	}

	protected function columns(): array {
		return array(
			'id'                     => 'int',
			'title'                  => 'string',
			'type'                   => 'string',
			'status'                 => 'string',
			'campaign_id'            => 'int',
			'advertiser_id'          => 'int',
			'description'            => 'string',
			'destination_url'        => 'string',
			'open_new_tab'           => 'bool',
			'headline'               => 'string',
			'body'                   => 'string',
			'cta_text'               => 'string',
			'display_url'            => 'string',
			'html'                   => 'string',
			'image_id'               => 'int',
			'image_url'              => 'string',
			'image_tablet_url'       => 'string',
			'image_mobile_url'       => 'string',
			'alt_text'               => 'string',
			'width'                  => 'int',
			'height'                 => 'int',
			'priority'               => 'int',
			'weight'                 => 'int',
			'start_at'               => 'datetime',
			'end_at'                 => 'datetime',
			'daily_impression_limit' => 'int',
			'total_impression_limit' => 'int',
			'frequency_cap'          => 'int',
			'targeting'              => 'json',
			'notes'                  => 'string',
			'total_impressions'      => 'int',
			'total_clicks'           => 'int',
			'is_demo'                => 'bool',
			'meta'                   => 'json',
			'created_by'             => 'int',
			'created_at'             => 'datetime',
			'updated_at'             => 'datetime',
		);
	}

	protected function sortable(): array {
		return array( 'id', 'title', 'status', 'priority', 'weight', 'created_at', 'updated_at', 'total_impressions', 'total_clicks', 'start_at', 'end_at' );
	}

	protected function searchable(): array {
		return array( 'title', 'headline', 'description', 'destination_url' );
	}

	/**
	 * Active ads (for the delivery index).
	 *
	 * @return array<int,array<string,mixed>> Keyed by ID.
	 */
	public function active(): array {
		$result = $this->query(
			array(
				'where'    => array( 'status' => AdService::STATUS_ACTIVE ),
				'per_page' => 0,
			)
		);
		$out    = array();
		foreach ( $result['items'] as $ad ) {
			$out[ $ad['id'] ] = $ad;
		}
		return $out;
	}

	/**
	 * Count ads by status.
	 *
	 * @return array<string,int>
	 */
	public function status_counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$this->table()} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array_fill_keys( AdService::statuses(), 0 );
		foreach ( (array) $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Set lifetime counters.
	 *
	 * @param int $id          Ad ID.
	 * @param int $impressions Impressions.
	 * @param int $clicks      Clicks.
	 */
	public function set_counters( int $id, int $impressions, int $clicks ): void {
		global $wpdb;
		$wpdb->update(
			$this->table(),
			array(
				'total_impressions' => $impressions,
				'total_clicks'      => $clicks,
			),
			array( 'id' => $id ),
			array( '%d', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Detach ads from a deleted campaign or advertiser.
	 *
	 * @param string $column campaign_id|advertiser_id.
	 * @param int    $id     Parent ID.
	 */
	public function detach( string $column, int $id ): void {
		global $wpdb;
		if ( ! in_array( $column, array( 'campaign_id', 'advertiser_id' ), true ) ) {
			return;
		}
		$wpdb->update( $this->table(), array( $column => 0 ), array( $column => $id ), array( '%d' ), array( '%d' ) );
	}
}
