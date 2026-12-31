<?php
/**
 * Campaign business logic.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Campaigns;

use WP_Error;
use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Advertisers\AdvertiserRepository;
use YourWordpressAd\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Campaign service.
 */
class CampaignService {

	public function __construct(
		private CampaignRepository $campaigns,
		private AdvertiserRepository $advertisers,
		private AdRepository $ads
	) {}

	/**
	 * Valid statuses.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array( 'active', 'paused', 'archived' );
	}

	/**
	 * Valid objectives.
	 *
	 * @return string[]
	 */
	public static function objectives(): array {
		return array( 'balanced', 'clicks', 'impressions' );
	}

	/**
	 * Create.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function create( array $input ) {
		$data = $this->validate( $input, null );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$id = $this->campaigns->insert( $data );
		if ( ! $id ) {
			return new WP_Error( 'ywa_db_error', __( 'The campaign could not be saved.', 'yourwordpressad' ), array( 'status' => 500 ) );
		}
		$campaign = $this->campaigns->find( $id );
		do_action( 'ywa_campaign_saved', $campaign, true );
		return $campaign;
	}

	/**
	 * Update.
	 *
	 * @param int                 $id    ID.
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update( int $id, array $input ) {
		$existing = $this->campaigns->find( $id );
		if ( ! $existing ) {
			return new WP_Error( 'ywa_not_found', __( 'Campaign not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$data = $this->validate( $input, $existing );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$this->campaigns->update( $id, $data );
		$campaign = $this->campaigns->find( $id );
		do_action( 'ywa_campaign_saved', $campaign, false );
		return $campaign;
	}

	/**
	 * Delete; ads are kept and detached.
	 *
	 * @param int $id ID.
	 */
	public function delete( int $id ): bool {
		if ( ! $this->campaigns->find( $id ) ) {
			return false;
		}
		$this->ads->detach( 'campaign_id', $id );
		$this->campaigns->delete( $id );
		do_action( 'ywa_campaign_deleted', $id );
		return true;
	}

	/**
	 * Validate.
	 *
	 * @param array<string,mixed>      $input    Input.
	 * @param array<string,mixed>|null $existing Existing.
	 * @return array<string,mixed>|WP_Error
	 */
	public function validate( array $input, ?array $existing ) {
		$errors   = new WP_Error();
		$defaults = array(
			'name'                   => '',
			'advertiser_id'          => 0,
			'status'                 => 'active',
			'objective'              => 'balanced',
			'start_at'               => null,
			'end_at'                 => null,
			'daily_impression_limit' => 0,
			'total_impression_limit' => 0,
			'notes'                  => '',
			'is_demo'                => false,
		);
		$source   = null === $existing ? array_merge( $defaults, $input ) : $input;
		$data     = array();

		foreach ( $source as $key => $value ) {
			switch ( $key ) {
				case 'name':
					$data['name'] = Sanitize::text( $value );
					break;
				case 'notes':
					$data['notes'] = sanitize_textarea_field( (string) $value );
					break;
				case 'advertiser_id':
				case 'daily_impression_limit':
				case 'total_impression_limit':
					$data[ $key ] = max( 0, (int) $value );
					break;
				case 'status':
					$data['status'] = (string) $value;
					if ( ! in_array( $data['status'], self::statuses(), true ) ) {
						$errors->add( 'status', __( 'Invalid status.', 'yourwordpressad' ) );
					}
					break;
				case 'objective':
					$data['objective'] = (string) $value;
					if ( ! in_array( $data['objective'], self::objectives(), true ) ) {
						$errors->add( 'objective', __( 'Invalid objective.', 'yourwordpressad' ) );
					}
					break;
				case 'start_at':
				case 'end_at':
					$parsed = Sanitize::datetime( $value );
					if ( false === $parsed ) {
						$errors->add( $key, __( 'Invalid date.', 'yourwordpressad' ) );
					} else {
						$data[ $key ] = $parsed;
					}
					break;
				case 'is_demo':
					$data['is_demo'] = rest_sanitize_boolean( $value );
					break;
				case 'meta':
					$data['meta'] = is_array( $value ) ? $value : array();
					break;
			}
		}

		$merged = array_merge( $existing ?? $defaults, $data );
		if ( '' === $merged['name'] ) {
			$errors->add( 'name', __( 'A campaign name is required.', 'yourwordpressad' ) );
		}
		if ( $merged['advertiser_id'] && ! $this->advertisers->find( (int) $merged['advertiser_id'] ) ) {
			$errors->add( 'advertiser_id', __( 'The selected advertiser does not exist.', 'yourwordpressad' ) );
		}
		if ( $merged['start_at'] && $merged['end_at'] && strtotime( $merged['end_at'] ) <= strtotime( $merged['start_at'] ) ) {
			$errors->add( 'end_at', __( 'The end date must be after the start date.', 'yourwordpressad' ) );
		}
		if ( $errors->has_errors() ) {
			$errors->add_data( array( 'status' => 400 ) );
			return $errors;
		}
		return $data;
	}
}
