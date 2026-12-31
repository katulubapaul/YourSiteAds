<?php
/**
 * Advertisement lifecycle: validation, create, update, duplicate, status, delete.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Ads;

use WP_Error;
use YourWordpressAd\Campaigns\CampaignRepository;
use YourWordpressAd\Advertisers\AdvertiserRepository;
use YourWordpressAd\Placements\PlacementRepository;
use YourWordpressAd\Targeting\TargetingRules;
use YourWordpressAd\Database\Tables;
use YourWordpressAd\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Ad business logic.
 */
class AdService {

	public const STATUS_DRAFT    = 'draft';
	public const STATUS_ACTIVE   = 'active';
	public const STATUS_PAUSED   = 'paused';
	public const STATUS_ARCHIVED = 'archived';

	public function __construct(
		private AdRepository $ads,
		private CampaignRepository $campaigns,
		private AdvertiserRepository $advertisers,
		private PlacementRepository $placements
	) {}

	/**
	 * Valid statuses.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array( self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_PAUSED, self::STATUS_ARCHIVED );
	}

	/**
	 * Registered ad types.
	 *
	 * @return array<string,string> type => label.
	 */
	public static function types(): array {
		/**
		 * Filters available advertisement types. Register a type here and render it via `ywa_render_ad`.
		 *
		 * @param array<string,string> $types Type => label.
		 */
		return (array) apply_filters(
			'ywa_ad_types',
			array(
				'image'      => __( 'Image / banner', 'yourwordpressad' ),
				'text'       => __( 'Text', 'yourwordpressad' ),
				'html'       => __( 'HTML / script', 'yourwordpressad' ),
				'responsive' => __( 'Responsive (per-device creatives)', 'yourwordpressad' ),
			)
		);
	}

	/**
	 * Get an ad with its placement assignments.
	 *
	 * @param int $id Ad ID.
	 * @return array<string,mixed>|null
	 */
	public function get( int $id ): ?array {
		$ad = $this->ads->find( $id );
		if ( ! $ad ) {
			return null;
		}
		$ad['placement_ids'] = $this->placements->placements_for_ad( $id );
		return $ad;
	}

	/**
	 * Create an ad.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function create( array $input ) {
		$data = $this->validate( $input, null );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$placement_ids      = $data['placement_ids'] ?? null;
		$data['created_by'] = get_current_user_id();
		unset( $data['placement_ids'] );

		$id = $this->ads->insert( $data );
		if ( ! $id ) {
			return new WP_Error( 'ywa_db_error', __( 'The advertisement could not be saved.', 'yourwordpressad' ), array( 'status' => 500 ) );
		}
		if ( is_array( $placement_ids ) ) {
			$this->placements->set_placements_for_ad( $id, $placement_ids );
		}
		$ad = $this->get( $id );
		do_action( 'ywa_ad_saved', $ad, true );
		return $ad;
	}

	/**
	 * Update an ad (partial update).
	 *
	 * @param int                 $id    Ad ID.
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update( int $id, array $input ) {
		$existing = $this->ads->find( $id );
		if ( ! $existing ) {
			return new WP_Error( 'ywa_not_found', __( 'Advertisement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$data = $this->validate( $input, $existing );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$placement_ids = $data['placement_ids'] ?? null;
		unset( $data['placement_ids'] );

		$this->ads->update( $id, $data );
		if ( is_array( $placement_ids ) ) {
			$this->placements->set_placements_for_ad( $id, $placement_ids );
		}
		$ad = $this->get( $id );
		do_action( 'ywa_ad_saved', $ad, false );
		return $ad;
	}

	/**
	 * Change status.
	 *
	 * @param int    $id     Ad ID.
	 * @param string $status New status.
	 * @return array<string,mixed>|WP_Error
	 */
	public function set_status( int $id, string $status ) {
		if ( ! in_array( $status, self::statuses(), true ) ) {
			return new WP_Error( 'ywa_invalid_status', __( 'Invalid status.', 'yourwordpressad' ), array( 'status' => 400 ) );
		}
		return $this->update( $id, array( 'status' => $status ) );
	}

	/**
	 * Duplicate an ad as a paused draft copy, including placement assignments.
	 *
	 * @param int $id Ad ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function duplicate( int $id ) {
		$ad = $this->get( $id );
		if ( ! $ad ) {
			return new WP_Error( 'ywa_not_found', __( 'Advertisement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$copy = $ad;
		unset( $copy['id'], $copy['created_at'], $copy['updated_at'] );
		/* translators: %s: original advertisement title. */
		$copy['title']             = sprintf( __( '%s (copy)', 'yourwordpressad' ), $ad['title'] );
		$copy['status']            = self::STATUS_DRAFT;
		$copy['total_impressions'] = 0;
		$copy['total_clicks']      = 0;
		$copy['created_by']        = get_current_user_id();
		$placement_ids             = $copy['placement_ids'];
		unset( $copy['placement_ids'] );

		$new_id = $this->ads->insert( $copy );
		if ( ! $new_id ) {
			return new WP_Error( 'ywa_db_error', __( 'The advertisement could not be duplicated.', 'yourwordpressad' ), array( 'status' => 500 ) );
		}
		$this->placements->set_placements_for_ad( $new_id, $placement_ids );
		$new = $this->get( $new_id );
		do_action( 'ywa_ad_saved', $new, true );
		return $new;
	}

	/**
	 * Permanently delete an ad and all of its data.
	 *
	 * @param int $id Ad ID.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		$ad = $this->ads->find( $id );
		if ( ! $ad ) {
			return false;
		}
		$this->placements->remove_ad( $id );
		$wpdb->delete( Tables::events(), array( 'ad_id' => $id ), array( '%d' ) );
		$wpdb->delete( Tables::stats_daily(), array( 'ad_id' => $id ), array( '%d' ) );
		$wpdb->delete( Tables::opt_log(), array( 'ad_id' => $id ), array( '%d' ) );
		$wpdb->delete(
			Tables::share_links(),
			array(
				'scope'    => 'ad',
				'scope_id' => $id,
			),
			array( '%s', '%d' )
		);
		$this->ads->delete( $id );
		do_action( 'ywa_ad_deleted', $id, $ad );
		return true;
	}

	/**
	 * Validate and sanitize input. Returns only the columns present in input
	 * (merged with defaults on create).
	 *
	 * @param array<string,mixed>      $input    Raw input.
	 * @param array<string,mixed>|null $existing Existing ad or null when creating.
	 * @return array<string,mixed>|WP_Error
	 */
	public function validate( array $input, ?array $existing ) {
		$errors = new WP_Error();
		$data   = array();

		$defaults = array(
			'title'                  => '',
			'type'                   => 'image',
			'status'                 => self::STATUS_DRAFT,
			'campaign_id'            => 0,
			'advertiser_id'          => 0,
			'description'            => '',
			'destination_url'        => '',
			'open_new_tab'           => true,
			'headline'               => '',
			'body'                   => '',
			'cta_text'               => '',
			'display_url'            => '',
			'html'                   => '',
			'image_id'               => 0,
			'image_url'              => '',
			'image_tablet_url'       => '',
			'image_mobile_url'       => '',
			'alt_text'               => '',
			'width'                  => 0,
			'height'                 => 0,
			'priority'               => 5,
			'weight'                 => 10,
			'start_at'               => null,
			'end_at'                 => null,
			'daily_impression_limit' => 0,
			'total_impression_limit' => 0,
			'frequency_cap'          => 0,
			'targeting'              => TargetingRules::defaults(),
			'notes'                  => '',
			'is_demo'                => false,
			'meta'                   => array(),
		);

		$source = null === $existing ? array_merge( $defaults, $input ) : $input;

		foreach ( $source as $key => $value ) {
			switch ( $key ) {
				case 'title':
				case 'headline':
				case 'cta_text':
				case 'display_url':
				case 'alt_text':
					$data[ $key ] = Sanitize::text( $value, 'title' === $key || 'headline' === $key ? 255 : 100 );
					break;
				case 'description':
				case 'body':
				case 'notes':
					$data[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'type':
					$data['type'] = (string) $value;
					if ( ! array_key_exists( $data['type'], self::types() ) ) {
						$errors->add( 'type', __( 'Unknown advertisement type.', 'yourwordpressad' ) );
					}
					break;
				case 'status':
					$data['status'] = (string) $value;
					if ( ! in_array( $data['status'], self::statuses(), true ) ) {
						$errors->add( 'status', __( 'Invalid status.', 'yourwordpressad' ) );
					}
					break;
				case 'destination_url':
				case 'image_url':
				case 'image_tablet_url':
				case 'image_mobile_url':
					$data[ $key ] = Sanitize::url( $value );
					if ( '' !== trim( (string) $value ) && '' === $data[ $key ] ) {
						$errors->add( $key, __( 'Please enter a valid http(s) URL.', 'yourwordpressad' ) );
					}
					break;
				case 'html':
					$html         = (string) $value;
					$data['html'] = current_user_can( 'unfiltered_html' ) ? $html : wp_kses_post( $html );
					break;
				case 'open_new_tab':
				case 'is_demo':
					$data[ $key ] = rest_sanitize_boolean( $value );
					break;
				case 'campaign_id':
				case 'advertiser_id':
				case 'image_id':
				case 'daily_impression_limit':
				case 'total_impression_limit':
					$data[ $key ] = max( 0, (int) $value );
					break;
				case 'width':
				case 'height':
					$data[ $key ] = max( 0, min( 5000, (int) $value ) );
					break;
				case 'frequency_cap':
					$data[ $key ] = max( 0, min( 1000, (int) $value ) );
					break;
				case 'priority':
					$data['priority'] = max( 1, min( 10, (int) $value ) );
					break;
				case 'weight':
					$data['weight'] = max( 1, min( 100, (int) $value ) );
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
				case 'targeting':
					$data['targeting'] = TargetingRules::sanitize( is_array( $value ) ? $value : array() );
					break;
				case 'meta':
					$data['meta'] = is_array( $value ) ? $value : array();
					break;
				case 'placement_ids':
					$data['placement_ids'] = array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
					break;
			}
		}

		$merged = array_merge( $existing ?? $defaults, $data );

		if ( '' === $merged['title'] ) {
			$errors->add( 'title', __( 'A title is required.', 'yourwordpressad' ) );
		}
		if ( ! empty( $merged['campaign_id'] ) ) {
			$campaign = $this->campaigns->find( (int) $merged['campaign_id'] );
			if ( ! $campaign ) {
				$errors->add( 'campaign_id', __( 'The selected campaign does not exist.', 'yourwordpressad' ) );
			} elseif ( empty( $merged['advertiser_id'] ) && $campaign['advertiser_id'] ) {
				$data['advertiser_id'] = $campaign['advertiser_id'];
			}
		}
		if ( ! empty( $merged['advertiser_id'] ) && ! $this->advertisers->find( (int) $merged['advertiser_id'] ) ) {
			$errors->add( 'advertiser_id', __( 'The selected advertiser does not exist.', 'yourwordpressad' ) );
		}
		if ( $merged['start_at'] && $merged['end_at'] && strtotime( $merged['end_at'] ) <= strtotime( $merged['start_at'] ) ) {
			$errors->add( 'end_at', __( 'The end date must be after the start date.', 'yourwordpressad' ) );
		}
		if ( $merged['daily_impression_limit'] && $merged['total_impression_limit'] && $merged['daily_impression_limit'] > $merged['total_impression_limit'] ) {
			$errors->add( 'daily_impression_limit', __( 'The daily limit cannot exceed the total limit.', 'yourwordpressad' ) );
		}

		// Creative requirements only block activation; drafts may be incomplete.
		if ( self::STATUS_ACTIVE === $merged['status'] ) {
			foreach ( $this->creative_errors( $merged ) as $field => $message ) {
				$errors->add( $field, $message );
			}
		}

		if ( $errors->has_errors() ) {
			$errors->add_data( array( 'status' => 400 ) );
			return $errors;
		}

		/**
		 * Filters sanitized ad data before it is saved.
		 *
		 * @param array      $data     Sanitized changes.
		 * @param array|null $existing Existing ad.
		 */
		return (array) apply_filters( 'ywa_validate_ad', $data, $existing );
	}

	/**
	 * Creative completeness checks for active ads.
	 *
	 * @param array<string,mixed> $ad Ad data.
	 * @return array<string,string> field => message.
	 */
	public function creative_errors( array $ad ): array {
		$errors = array();
		switch ( $ad['type'] ) {
			case 'image':
			case 'responsive':
				if ( '' === $ad['image_url'] ) {
					$errors['image_url'] = __( 'An image is required before the ad can be activated.', 'yourwordpressad' );
				}
				if ( '' === $ad['destination_url'] ) {
					$errors['destination_url'] = __( 'A destination URL is required before the ad can be activated.', 'yourwordpressad' );
				}
				break;
			case 'text':
				if ( '' === $ad['headline'] ) {
					$errors['headline'] = __( 'A headline is required before the ad can be activated.', 'yourwordpressad' );
				}
				if ( '' === $ad['destination_url'] ) {
					$errors['destination_url'] = __( 'A destination URL is required before the ad can be activated.', 'yourwordpressad' );
				}
				break;
			case 'html':
				if ( '' === trim( (string) $ad['html'] ) ) {
					$errors['html'] = __( 'HTML code is required before the ad can be activated.', 'yourwordpressad' );
				}
				break;
		}
		return $errors;
	}
}
