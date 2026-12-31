<?php
/**
 * Campaign storage.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Campaigns;

use YourWordpressAd\Database\Repository;
use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Campaigns table repository.
 */
class CampaignRepository extends Repository {

	public function table(): string {
		return Tables::campaigns();
	}

	protected function columns(): array {
		return array(
			'id'                     => 'int',
			'name'                   => 'string',
			'advertiser_id'          => 'int',
			'status'                 => 'string',
			'objective'              => 'string',
			'start_at'               => 'datetime',
			'end_at'                 => 'datetime',
			'daily_impression_limit' => 'int',
			'total_impression_limit' => 'int',
			'notes'                  => 'string',
			'is_demo'                => 'bool',
			'meta'                   => 'json',
			'created_at'             => 'datetime',
			'updated_at'             => 'datetime',
		);
	}

	protected function sortable(): array {
		return array( 'id', 'name', 'status', 'start_at', 'end_at', 'created_at', 'updated_at' );
	}

	protected function searchable(): array {
		return array( 'name', 'notes' );
	}

	/**
	 * All campaigns keyed by ID.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all_keyed(): array {
		$out = array();
		foreach ( $this->query( array( 'per_page' => 0 ) )['items'] as $c ) {
			$out[ $c['id'] ] = $c;
		}
		return $out;
	}
}
