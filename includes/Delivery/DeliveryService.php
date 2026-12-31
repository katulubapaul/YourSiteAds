<?php
/**
 * Fills slots with ads: runs the engine and renders tokens + markup.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery;

use YourWordpressAd\Ads\AdRenderer;
use YourWordpressAd\Settings\Settings;
use YourWordpressAd\Targeting\Context;
use YourWordpressAd\Targeting\DeviceDetector;
use YourWordpressAd\Targeting\GeoResolver;
use YourWordpressAd\Tracking\FrequencyCap;
use YourWordpressAd\Tracking\Token;
use YourWordpressAd\Tracking\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery service.
 */
class DeliveryService {

	public function __construct(
		private Engine $engine,
		private DeliveryIndex $index,
		private AdRenderer $renderer,
		private Settings $settings
	) {}

	/**
	 * Visitor context for the current request.
	 *
	 * @param array<string,mixed> $page   Page context.
	 * @param string|null         $device Device (null = detect from user agent).
	 */
	public function visitor_context( array $page, ?string $device = null ): Context {
		return new Context(
			$page,
			$device ?? DeviceDetector::from_user_agent( Visitor::user_agent() ),
			Visitor::logged_in_user_id() > 0,
			$this->settings->bool( 'geo_targeting' ) ? GeoResolver::country() : null,
			null,
			$this->settings->bool( 'frequency_capping' ) ? FrequencyCap::parse() : array()
		);
	}

	/**
	 * Virtual placement for a single directly embedded ad.
	 *
	 * @param int $ad_id Ad ID.
	 * @return array<string,mixed>
	 */
	public static function direct_placement( int $ad_id ): array {
		return array(
			'id'            => 0,
			'name'          => '',
			'status'        => 'active',
			'strategy'      => 'weighted',
			'ads_per_slot'  => 1,
			'max_width'     => 0,
			'max_height'    => 0,
			'devices'       => array(),
			'alignment'     => 'none',
			'pool_override' => array( $ad_id => null ),
		);
	}

	/**
	 * Resolve a placement from the cached index.
	 *
	 * @param int $id Placement ID.
	 * @return array<string,mixed>|null
	 */
	public function placement( int $id ): ?array {
		return $this->index->index()['placements'][ $id ] ?? null;
	}

	/**
	 * Fill one slot.
	 *
	 * @param array<string,mixed> $placement Placement (or direct placement).
	 * @param Context             $context   Context.
	 * @return array{html:string, ads:int[]}
	 */
	public function fill( array $placement, Context $context ): array {
		$ads = $this->engine->select( $placement, $context );
		if ( ! $ads ) {
			return array(
				'html' => '',
				'ads'  => array(),
			);
		}
		$html = $this->renderer->label();
		$ids  = array();
		foreach ( $ads as $ad ) {
			$token = Token::create( (int) $ad['id'], (int) $placement['id'] );
			$html .= $this->renderer->render( $ad, $token );
			$ids[] = (int) $ad['id'];
		}
		return array(
			'html' => $html,
			'ads'  => $ids,
		);
	}

	/**
	 * Fill many slots for one page view, never repeating an ad across slots.
	 *
	 * @param array<int,array<string,mixed>> $slots   Each: key, placement (int) or ad (int), ctx (page).
	 * @param Context                        $context Visitor context.
	 * @return array<string,array{html:string, ads:int[]}>
	 */
	public function fill_many( array $slots, Context $context ): array {
		$out = array();
		foreach ( $slots as $slot ) {
			$key = (string) ( $slot['key'] ?? count( $out ) );
			if ( ! empty( $slot['ad'] ) ) {
				$placement = self::direct_placement( (int) $slot['ad'] );
			} else {
				$placement = $this->placement( (int) ( $slot['placement'] ?? 0 ) );
			}
			if ( ! $placement ) {
				$out[ $key ] = array(
					'html' => '',
					'ads'  => array(),
				);
				continue;
			}
			$ctx         = $context->with_page( (array) ( $slot['ctx'] ?? array() ) );
			$result      = $this->fill( $placement, $ctx );
			$out[ $key ] = $result;
			$context     = $context->with_excluded( $result['ads'] );
		}
		return $out;
	}
}
