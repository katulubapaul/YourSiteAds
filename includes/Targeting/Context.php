<?php
/**
 * Delivery context: what page is being viewed and by what kind of visitor.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Targeting;

use YourWordpressAd\Core\Clock;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable-ish value object describing a delivery request.
 */
final class Context {

	/**
	 * Page part (cache-safe, identical for all visitors of the page).
	 *
	 * @var array{post_id:int,post_type:string,term_ids:int[],is_home:bool,is_singular:bool}
	 */
	public array $page;

	public string $device;
	public bool $logged_in;
	public ?string $country;
	public int $now;

	/**
	 * Impressions per ad already seen by this visitor today (frequency capping).
	 *
	 * @var array<int,int>
	 */
	public array $frequency;

	/**
	 * Ads already shown on this page view (no duplicates across slots).
	 *
	 * @var int[]
	 */
	public array $exclude_ads;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $page        Page context.
	 * @param string              $device      desktop|tablet|mobile.
	 * @param bool                $logged_in   Logged in.
	 * @param string|null         $country     ISO 3166-1 alpha-2 or null when unknown.
	 * @param int|null            $now         Local timestamp.
	 * @param array<int,int>      $frequency   Frequency map.
	 * @param int[]               $exclude_ads Excluded ads.
	 */
	public function __construct( array $page = array(), string $device = 'desktop', bool $logged_in = false, ?string $country = null, ?int $now = null, array $frequency = array(), array $exclude_ads = array() ) {
		$this->page        = self::sanitize_page( $page );
		$this->device      = in_array( $device, DeviceDetector::DEVICES, true ) ? $device : 'desktop';
		$this->logged_in   = $logged_in;
		$this->country     = $country ? strtoupper( substr( $country, 0, 2 ) ) : null;
		$this->now         = $now ?? Clock::local_ts();
		$this->frequency   = $frequency;
		$this->exclude_ads = array_map( 'intval', $exclude_ads );
	}

	/**
	 * Normalize page context (it may come from an untrusted client payload).
	 *
	 * @param array<string,mixed> $page Raw.
	 * @return array{post_id:int,post_type:string,term_ids:int[],is_home:bool,is_singular:bool}
	 */
	public static function sanitize_page( array $page ): array {
		return array(
			'post_id'     => max( 0, (int) ( $page['post_id'] ?? 0 ) ),
			'post_type'   => sanitize_key( (string) ( $page['post_type'] ?? '' ) ),
			'term_ids'    => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $page['term_ids'] ?? array() ) ) ) ) ),
			'is_home'     => ! empty( $page['is_home'] ),
			'is_singular' => ! empty( $page['is_singular'] ),
		);
	}

	/**
	 * Build the page context for the current WordPress query.
	 *
	 * @return array{post_id:int,post_type:string,term_ids:int[],is_home:bool,is_singular:bool}
	 */
	public static function current_page(): array {
		$page = array(
			'post_id'     => 0,
			'post_type'   => '',
			'term_ids'    => array(),
			'is_home'     => is_front_page() || is_home(),
			'is_singular' => is_singular(),
		);
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$page['post_id']   = (int) $post->ID;
				$page['post_type'] = $post->post_type;
				$taxonomies        = get_object_taxonomies( $post->post_type );
				if ( $taxonomies ) {
					$terms = wp_get_object_terms( $post->ID, $taxonomies, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $terms ) ) {
						$page['term_ids'] = array_map( 'intval', $terms );
					}
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$page['term_ids'] = array( (int) $term->term_id );
			}
		} elseif ( is_post_type_archive() ) {
			$type              = get_query_var( 'post_type' );
			$page['post_type'] = is_array( $type ) ? (string) reset( $type ) : (string) $type;
		}
		/**
		 * Filters the cache-safe page context used for targeting.
		 *
		 * @param array $page Page context.
		 */
		return self::sanitize_page( (array) apply_filters( 'ywa_page_context', $page ) );
	}

	/**
	 * Copy with additional excluded ads.
	 *
	 * @param int[] $ad_ids Ad IDs.
	 */
	public function with_excluded( array $ad_ids ): self {
		$clone              = clone $this;
		$clone->exclude_ads = array_values( array_unique( array_merge( $this->exclude_ads, array_map( 'intval', $ad_ids ) ) ) );
		return $clone;
	}

	/**
	 * Copy with a different page.
	 *
	 * @param array<string,mixed> $page Page context.
	 */
	public function with_page( array $page ): self {
		$clone       = clone $this;
		$clone->page = self::sanitize_page( $page );
		return $clone;
	}
}
