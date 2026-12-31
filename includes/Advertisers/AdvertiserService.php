<?php
/**
 * Advertiser business logic.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Advertisers;

use YourSiteAds\Database\Db;

use WP_Error;
use YourSiteAds\Ads\AdRepository;
use YourSiteAds\Campaigns\CampaignRepository;
use YourSiteAds\Database\Tables;
use YourSiteAds\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Advertiser service.
 */
class AdvertiserService {

	public function __construct(
		private AdvertiserRepository $advertisers,
		private CampaignRepository $campaigns,
		private AdRepository $ads
	) {}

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
		$id = $this->advertisers->insert( $data );
		if ( ! $id ) {
			return new WP_Error( 'yoursiteads_db_error', __( 'The advertiser could not be saved.', 'yoursiteads' ), array( 'status' => 500 ) );
		}
		$advertiser = $this->advertisers->find( $id );
		do_action( 'yoursiteads_advertiser_saved', $advertiser, true );
		return $advertiser;
	}

	/**
	 * Update.
	 *
	 * @param int                 $id    ID.
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update( int $id, array $input ) {
		$existing = $this->advertisers->find( $id );
		if ( ! $existing ) {
			return new WP_Error( 'yoursiteads_not_found', __( 'Advertiser not found.', 'yoursiteads' ), array( 'status' => 404 ) );
		}
		$data = $this->validate( $input, $existing );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$this->advertisers->update( $id, $data );
		$advertiser = $this->advertisers->find( $id );
		do_action( 'yoursiteads_advertiser_saved', $advertiser, false );
		return $advertiser;
	}

	/**
	 * Delete; campaigns and ads are kept and detached.
	 *
	 * @param int $id ID.
	 */
	public function delete( int $id ): bool {
		if ( ! $this->advertisers->find( $id ) ) {
			return false;
		}
		$this->ads->detach( 'advertiser_id', $id );
		Db::update( Tables::campaigns(), array( 'advertiser_id' => 0 ), array( 'advertiser_id' => $id ), array( '%d' ), array( '%d' ) );
		$this->advertisers->delete( $id );
		do_action( 'yoursiteads_advertiser_deleted', $id );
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
			'name'         => '',
			'contact_name' => '',
			'email'        => '',
			'phone'        => '',
			'website'      => '',
			'status'       => 'active',
			'notes'        => '',
			'user_id'      => 0,
			'is_demo'      => false,
		);
		$source   = null === $existing ? array_merge( $defaults, $input ) : $input;
		$data     = array();

		foreach ( $source as $key => $value ) {
			switch ( $key ) {
				case 'name':
				case 'contact_name':
					$data[ $key ] = Sanitize::text( $value );
					break;
				case 'phone':
					$data['phone'] = Sanitize::text( $value, 50 );
					break;
				case 'email':
					$email         = sanitize_email( (string) $value );
					$data['email'] = $email;
					if ( '' !== trim( (string) $value ) && ! is_email( $email ) ) {
						$errors->add( 'email', __( 'Please enter a valid email address.', 'yoursiteads' ) );
					}
					break;
				case 'website':
					$data['website'] = Sanitize::url( $value );
					if ( '' !== trim( (string) $value ) && '' === $data['website'] ) {
						$errors->add( 'website', __( 'Please enter a valid http(s) URL.', 'yoursiteads' ) );
					}
					break;
				case 'status':
					$data['status'] = in_array( $value, array( 'active', 'inactive' ), true ) ? $value : 'active';
					break;
				case 'notes':
					$data['notes'] = sanitize_textarea_field( (string) $value );
					break;
				case 'user_id':
					$data['user_id'] = max( 0, (int) $value );
					if ( $data['user_id'] && ! get_userdata( $data['user_id'] ) ) {
						$errors->add( 'user_id', __( 'The linked user does not exist.', 'yoursiteads' ) );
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
			$errors->add( 'name', __( 'An advertiser name is required.', 'yoursiteads' ) );
		}
		if ( $errors->has_errors() ) {
			$errors->add_data( array( 'status' => 400 ) );
			return $errors;
		}
		return $data;
	}
}
