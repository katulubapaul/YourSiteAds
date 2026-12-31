<?php
/**
 * Placement business logic.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

use WP_Error;
use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Delivery\StrategyRegistry;
use YourWordpressAd\Support\Sanitize;
use YourWordpressAd\Targeting\DeviceDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Placement service.
 */
class PlacementService {

	public function __construct(
		private PlacementRepository $placements,
		private AdRepository $ads,
		private StrategyRegistry $strategies,
		private ?\YourWordpressAd\Settings\Settings $settings = null
	) {}

	/**
	 * Supported locations.
	 *
	 * @return array<string,string>
	 */
	public static function locations(): array {
		return array(
			'header'          => __( 'Header (top of page)', 'yourwordpressad' ),
			'before_content'  => __( 'Before content', 'yourwordpressad' ),
			'between_content' => __( 'Between content (after paragraph N)', 'yourwordpressad' ),
			'after_content'   => __( 'After content', 'yourwordpressad' ),
			'sidebar'         => __( 'Sidebar', 'yourwordpressad' ),
			'footer'          => __( 'Footer', 'yourwordpressad' ),
			'manual'          => __( 'Manual (shortcode, block, widget or PHP)', 'yourwordpressad' ),
		);
	}

	/**
	 * Get a placement with its pool.
	 *
	 * @param int $id ID.
	 * @return array<string,mixed>|null
	 */
	public function get( int $id ): ?array {
		$placement = $this->placements->find( $id );
		if ( ! $placement ) {
			return null;
		}
		return $this->with_pool( $placement );
	}

	/**
	 * Attach pool info.
	 *
	 * @param array<string,mixed> $placement Placement.
	 * @return array<string,mixed>
	 */
	public function with_pool( array $placement ): array {
		$pool             = $this->placements->pool( (int) $placement['id'] );
		$placement['ads'] = array();
		$ads              = $this->ads->find_many( array_keys( $pool ) );
		foreach ( $pool as $ad_id => $override ) {
			if ( isset( $ads[ $ad_id ] ) ) {
				$placement['ads'][] = array(
					'ad_id'           => $ad_id,
					'weight_override' => $override,
					'title'           => $ads[ $ad_id ]['title'],
					'status'          => $ads[ $ad_id ]['status'],
					'weight'          => $ads[ $ad_id ]['weight'],
					'priority'        => $ads[ $ad_id ]['priority'],
					'type'            => $ads[ $ad_id ]['type'],
				);
			}
		}
		$placement['shortcode'] = sprintf( '[yourwordpressad placement="%s"]', $placement['slug'] );
		$placement['php']       = sprintf( "<?php ywa_placement( '%s' ); ?>", $placement['slug'] );
		return $placement;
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
		$pool = $data['pool'] ?? null;
		unset( $data['pool'] );
		$id = $this->placements->insert( $data );
		if ( ! $id ) {
			return new WP_Error( 'ywa_db_error', __( 'The placement could not be saved.', 'yourwordpressad' ), array( 'status' => 500 ) );
		}
		if ( is_array( $pool ) ) {
			$this->placements->set_pool( $id, $pool );
		}
		$placement = $this->get( $id );
		do_action( 'ywa_placement_saved', $placement, true );
		return $placement;
	}

	/**
	 * Update.
	 *
	 * @param int                 $id    ID.
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update( int $id, array $input ) {
		$existing = $this->placements->find( $id );
		if ( ! $existing ) {
			return new WP_Error( 'ywa_not_found', __( 'Placement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$data = $this->validate( $input, $existing );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$pool = $data['pool'] ?? null;
		unset( $data['pool'] );
		$this->placements->update( $id, $data );
		if ( is_array( $pool ) ) {
			$this->placements->set_pool( $id, $pool );
		}
		$placement = $this->get( $id );
		do_action( 'ywa_placement_saved', $placement, false );
		return $placement;
	}

	/**
	 * Delete.
	 *
	 * @param int $id ID.
	 */
	public function delete( int $id ): bool {
		if ( ! $this->placements->find( $id ) ) {
			return false;
		}
		$this->placements->delete( $id );
		do_action( 'ywa_placement_deleted', $id );
		return true;
	}

	/**
	 * Unique slug.
	 *
	 * @param string   $base       Base.
	 * @param int|null $exclude_id ID to ignore.
	 */
	private function unique_slug( string $base, ?int $exclude_id ): string {
		$base = sanitize_title( $base );
		$base = '' === $base ? 'placement' : substr( $base, 0, 90 );
		$slug = $base;
		$i    = 2;
		while ( true ) {
			$found = $this->placements->find_by_slug( $slug );
			if ( ! $found || ( $exclude_id && $found['id'] === $exclude_id ) ) {
				return $slug;
			}
			$slug = $base . '-' . $i;
			++$i;
		}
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
			'location'     => 'manual',
			'status'       => 'active',
			'strategy'     => $this->settings ? (string) $this->settings->get( 'default_strategy' ) : 'weighted',
			'ads_per_slot' => 1,
			'paragraph'    => 3,
			'max_width'    => 0,
			'max_height'   => 0,
			'devices'      => array(),
			'alignment'    => 'center',
			'settings'     => array(),
			'is_demo'      => false,
		);
		$source   = null === $existing ? array_merge( $defaults, $input ) : $input;
		$data     = array();

		foreach ( $source as $key => $value ) {
			switch ( $key ) {
				case 'name':
					$data['name'] = Sanitize::text( $value );
					break;
				case 'slug':
					$data['slug'] = sanitize_title( (string) $value );
					break;
				case 'location':
					$data['location'] = (string) $value;
					if ( ! array_key_exists( $data['location'], self::locations() ) ) {
						$errors->add( 'location', __( 'Invalid location.', 'yourwordpressad' ) );
					}
					break;
				case 'status':
					$data['status'] = in_array( $value, array( 'active', 'inactive' ), true ) ? $value : 'active';
					break;
				case 'strategy':
					$data['strategy'] = (string) $value;
					if ( ! $this->strategies->has( $data['strategy'] ) ) {
						$errors->add( 'strategy', __( 'Unknown delivery strategy.', 'yourwordpressad' ) );
					}
					break;
				case 'ads_per_slot':
					$data['ads_per_slot'] = max( 1, min( 10, (int) $value ) );
					break;
				case 'paragraph':
					$data['paragraph'] = max( 1, min( 100, (int) $value ) );
					break;
				case 'max_width':
				case 'max_height':
					$data[ $key ] = max( 0, min( 5000, (int) $value ) );
					break;
				case 'devices':
					$data['devices'] = array_values( array_intersect( DeviceDetector::DEVICES, (array) $value ) );
					break;
				case 'alignment':
					$data['alignment'] = in_array( $value, array( 'left', 'center', 'right', 'none' ), true ) ? $value : 'center';
					break;
				case 'settings':
					$value            = is_array( $value ) ? $value : array();
					$data['settings'] = array(
						'post_types'  => array_values( array_filter( array_map( 'sanitize_key', (array) ( $value['post_types'] ?? array() ) ) ) ),
						'sidebar_id'  => sanitize_key( (string) ( $value['sidebar_id'] ?? '' ) ),
						'sidebar_pos' => in_array( $value['sidebar_pos'] ?? '', array( 'before', 'after' ), true ) ? $value['sidebar_pos'] : 'before',
						'css_class'   => implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) ( $value['css_class'] ?? '' ) ) ?: array() ) ),
						'singular'    => isset( $value['singular'] ) ? rest_sanitize_boolean( $value['singular'] ) : true,
					);
					break;
				case 'pool':
					$pool = array();
					foreach ( (array) $value as $entry ) {
						$ad_id = (int) ( is_array( $entry ) ? ( $entry['ad_id'] ?? 0 ) : $entry );
						if ( $ad_id > 0 ) {
							$override       = is_array( $entry ) && isset( $entry['weight_override'] ) && '' !== $entry['weight_override'] && null !== $entry['weight_override'] ? (int) $entry['weight_override'] : null;
							$pool[ $ad_id ] = $override;
						}
					}
					$valid        = array_keys( $this->ads->find_many( array_keys( $pool ) ) );
					$data['pool'] = array_intersect_key( $pool, array_flip( $valid ) );
					break;
				case 'is_demo':
					$data['is_demo'] = rest_sanitize_boolean( $value );
					break;
			}
		}

		$merged = array_merge( $existing ?? $defaults, $data );
		if ( '' === $merged['name'] ) {
			$errors->add( 'name', __( 'A placement name is required.', 'yourwordpressad' ) );
		}
		if ( $errors->has_errors() ) {
			$errors->add_data( array( 'status' => 400 ) );
			return $errors;
		}

		if ( null === $existing || isset( $data['slug'] ) ) {
			$data['slug'] = $this->unique_slug( ( $data['slug'] ?? '' ) !== '' ? $data['slug'] : $merged['name'], $existing['id'] ?? null );
		}
		if ( null === $existing && ! isset( $input['settings'] ) ) {
			$data['settings'] = array(
				'post_types'  => array(),
				'sidebar_id'  => '',
				'sidebar_pos' => 'before',
				'css_class'   => '',
				'singular'    => true,
			);
		}
		return $data;
	}
}
