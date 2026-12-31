<?php
/**
 * Placement storage and ad pool assignments.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

use YourWordpressAd\Database\Repository;
use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Placements repository.
 */
class PlacementRepository extends Repository {

	public function table(): string {
		return Tables::placements();
	}

	protected function columns(): array {
		return array(
			'id'           => 'int',
			'name'         => 'string',
			'slug'         => 'string',
			'location'     => 'string',
			'status'       => 'string',
			'strategy'     => 'string',
			'ads_per_slot' => 'int',
			'paragraph'    => 'int',
			'max_width'    => 'int',
			'max_height'   => 'int',
			'devices'      => 'string',
			'alignment'    => 'string',
			'settings'     => 'json',
			'is_demo'      => 'bool',
			'created_at'   => 'datetime',
			'updated_at'   => 'datetime',
		);
	}

	protected function sortable(): array {
		return array( 'id', 'name', 'slug', 'location', 'status', 'created_at', 'updated_at' );
	}

	protected function searchable(): array {
		return array( 'name', 'slug' );
	}

	/**
	 * Hydrate with devices as an array.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public function hydrate( array $row ): array {
		$item            = parent::hydrate( $row );
		$item['devices'] = '' === $item['devices'] ? array() : array_values( array_filter( explode( ',', $item['devices'] ) ) );
		return $item;
	}

	/**
	 * Store devices as a comma list.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return array{0:array<string,mixed>,1:string[]}
	 */
	protected function dehydrate( array $data ): array {
		if ( isset( $data['devices'] ) && is_array( $data['devices'] ) ) {
			$data['devices'] = implode( ',', $data['devices'] );
		}
		return parent::dehydrate( $data );
	}

	/**
	 * Find by slug.
	 *
	 * @param string $slug Slug.
	 * @return array<string,mixed>|null
	 */
	public function find_by_slug( string $slug ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE slug = %s", $slug ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Find by ID or slug.
	 *
	 * @param int|string $ref ID or slug.
	 * @return array<string,mixed>|null
	 */
	public function resolve( $ref ): ?array {
		if ( is_numeric( $ref ) ) {
			return $this->find( (int) $ref );
		}
		return $this->find_by_slug( sanitize_title( (string) $ref ) );
	}

	/**
	 * Active placements.
	 *
	 * @return array<int,array<string,mixed>> Keyed by ID.
	 */
	public function active(): array {
		$out = array();
		foreach ( $this->query(
			array(
				'where'    => array( 'status' => 'active' ),
				'per_page' => 0,
				'orderby'  => 'id',
				'order'    => 'ASC',
			)
		)['items'] as $p ) {
			$out[ $p['id'] ] = $p;
		}
		return $out;
	}

	/**
	 * Ad pool for a placement.
	 *
	 * @param int $placement_id Placement ID.
	 * @return array<int,int|null> ad_id => weight override.
	 */
	public function pool( int $placement_id ): array {
		global $wpdb;
		$table = Tables::placement_ads();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ad_id, weight_override FROM {$table} WHERE placement_id = %d ORDER BY ad_id", $placement_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['ad_id'] ] = null === $row['weight_override'] ? null : (int) $row['weight_override'];
		}
		return $out;
	}

	/**
	 * All pools.
	 *
	 * @return array<int,array<int,int|null>> placement_id => (ad_id => override).
	 */
	public function all_pools(): array {
		global $wpdb;
		$table = Tables::placement_ads();
		$rows  = $wpdb->get_results( "SELECT placement_id, ad_id, weight_override FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['placement_id'] ][ (int) $row['ad_id'] ] = null === $row['weight_override'] ? null : (int) $row['weight_override'];
		}
		return $out;
	}

	/**
	 * Replace a placement's pool.
	 *
	 * @param int                 $placement_id Placement ID.
	 * @param array<int,int|null> $pool         ad_id => override (null for none).
	 */
	public function set_pool( int $placement_id, array $pool ): void {
		global $wpdb;
		$table = Tables::placement_ads();
		$wpdb->delete( $table, array( 'placement_id' => $placement_id ), array( '%d' ) );
		foreach ( $pool as $ad_id => $override ) {
			$ad_id = (int) $ad_id;
			if ( $ad_id <= 0 ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'placement_id'    => $placement_id,
					'ad_id'           => $ad_id,
					'weight_override' => null === $override ? null : max( 1, min( 100, (int) $override ) ),
				),
				array( '%d', '%d', '%d' )
			);
		}
	}

	/**
	 * Set an individual weight override.
	 *
	 * @param int      $placement_id Placement ID.
	 * @param int      $ad_id        Ad ID.
	 * @param int|null $override     Weight override or null.
	 */
	public function set_override( int $placement_id, int $ad_id, ?int $override ): void {
		global $wpdb;
		$wpdb->update(
			Tables::placement_ads(),
			array( 'weight_override' => $override ),
			array(
				'placement_id' => $placement_id,
				'ad_id'        => $ad_id,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * Placement IDs an ad is assigned to.
	 *
	 * @param int $ad_id Ad ID.
	 * @return int[]
	 */
	public function placements_for_ad( int $ad_id ): array {
		global $wpdb;
		$table = Tables::placement_ads();
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT placement_id FROM {$table} WHERE ad_id = %d ORDER BY placement_id", $ad_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Set placements for an ad, keeping existing overrides.
	 *
	 * @param int   $ad_id         Ad ID.
	 * @param int[] $placement_ids Placement IDs.
	 */
	public function set_placements_for_ad( int $ad_id, array $placement_ids ): void {
		global $wpdb;
		$table    = Tables::placement_ads();
		$current  = $this->placements_for_ad( $ad_id );
		$wanted   = array_values( array_unique( array_filter( array_map( 'intval', $placement_ids ) ) ) );
		$existing = $wanted ? array_keys( $this->find_many( $wanted ) ) : array();

		foreach ( array_diff( $current, $wanted ) as $pid ) {
			$wpdb->delete(
				$table,
				array(
					'placement_id' => $pid,
					'ad_id'        => $ad_id,
				),
				array( '%d', '%d' )
			);
		}
		foreach ( array_diff( $existing, $current ) as $pid ) {
			$wpdb->insert(
				$table,
				array(
					'placement_id' => $pid,
					'ad_id'        => $ad_id,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Remove an ad from all pools.
	 *
	 * @param int $ad_id Ad ID.
	 */
	public function remove_ad( int $ad_id ): void {
		global $wpdb;
		$wpdb->delete( Tables::placement_ads(), array( 'ad_id' => $ad_id ), array( '%d' ) );
	}

	/**
	 * Delete a placement and its pool.
	 *
	 * @param int $id Placement ID.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		$wpdb->delete( Tables::placement_ads(), array( 'placement_id' => $id ), array( '%d' ) );
		return parent::delete( $id );
	}

	/**
	 * Ad counts per placement.
	 *
	 * @return array<int,int>
	 */
	public function pool_counts(): array {
		global $wpdb;
		$table = Tables::placement_ads();
		$rows  = $wpdb->get_results( "SELECT placement_id, COUNT(*) AS n FROM {$table} GROUP BY placement_id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['placement_id'] ] = (int) $row['n'];
		}
		return $out;
	}
}
