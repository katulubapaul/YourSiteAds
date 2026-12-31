<?php
/**
 * Advertiser storage.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Advertisers;

use YourSiteAds\Database\Repository;
use YourSiteAds\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Advertisers table repository.
 */
class AdvertiserRepository extends Repository {

	public function table(): string {
		return Tables::advertisers();
	}

	protected function columns(): array {
		return array(
			'id'           => 'int',
			'name'         => 'string',
			'contact_name' => 'string',
			'email'        => 'string',
			'phone'        => 'string',
			'website'      => 'string',
			'status'       => 'string',
			'notes'        => 'string',
			'user_id'      => 'int',
			'is_demo'      => 'bool',
			'meta'         => 'json',
			'created_at'   => 'datetime',
			'updated_at'   => 'datetime',
		);
	}

	protected function sortable(): array {
		return array( 'id', 'name', 'status', 'created_at', 'updated_at' );
	}

	protected function searchable(): array {
		return array( 'name', 'contact_name', 'email', 'website' );
	}
}
