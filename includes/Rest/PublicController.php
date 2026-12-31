<?php
/**
 * Public endpoints: /serve, /track, /click/{token}.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Delivery\DeliveryService;
use YourWordpressAd\Settings\Settings;
use YourWordpressAd\Targeting\DeviceDetector;
use YourWordpressAd\Tracking\Tracker;

defined( 'ABSPATH' ) || exit;

/**
 * Public delivery and tracking.
 */
class PublicController extends BaseController {

	public const MAX_SLOTS  = 20;
	public const MAX_EVENTS = 50;

	public function __construct(
		private DeliveryService $delivery,
		private Tracker $tracker,
		private Settings $settings
	) {}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/serve',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'serve' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'slots' => array(
						'type'     => 'array',
						'required' => true,
						'maxItems' => self::MAX_SLOTS,
					),
					'width' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/track',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'track' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/click/(?P<token>[A-Za-z0-9_-]+\.[a-f0-9]{22})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'click' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Device from viewport width.
	 *
	 * @param mixed $width Width.
	 */
	private function device( $width ): string {
		$width = (int) $width;
		if ( $width <= 0 ) {
			return DeviceDetector::from_user_agent( \YourWordpressAd\Tracking\Visitor::user_agent() );
		}
		return DeviceDetector::from_width( $width, $this->settings->int( 'mobile_breakpoint' ), $this->settings->int( 'tablet_breakpoint' ) );
	}

	/**
	 * Serve ads for all slots on a page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function serve( WP_REST_Request $request ): WP_REST_Response {
		$slots = array();
		foreach ( array_slice( (array) $request['slots'], 0, self::MAX_SLOTS ) as $i => $slot ) {
			if ( ! is_array( $slot ) ) {
				continue;
			}
			$slots[] = array(
				'key'       => substr( sanitize_key( (string) ( $slot['key'] ?? $i ) ), 0, 20 ),
				'placement' => absint( $slot['placement'] ?? 0 ),
				'ad'        => absint( $slot['ad'] ?? 0 ),
				'ctx'       => is_array( $slot['ctx'] ?? null ) ? $slot['ctx'] : array(),
			);
		}
		$device  = $this->device( $request['width'] );
		$context = $this->delivery->visitor_context( array(), $device )
			->with_excluded( array_slice( \YourWordpressAd\Support\Sanitize::id_list( $request['shown'] ?? array() ), 0, 100 ) );
		$result  = $this->delivery->fill_many( $slots, $context );

		$response = new WP_REST_Response(
			array(
				'device' => $device,
				'slots'  => $result,
			)
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	/**
	 * Record a batch of events.
	 *
	 * Body: { events: [ { type: "impression"|"click", token: "..." } ], width: 1280, webdriver: false }
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function track( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			// sendBeacon may post text/plain.
			$body = json_decode( (string) $request->get_body(), true );
		}
		$body    = is_array( $body ) ? $body : array();
		$device  = $this->device( $body['width'] ?? 0 );
		$flags   = array( 'webdriver' => ! empty( $body['webdriver'] ) );
		$results = array();
		foreach ( array_slice( (array) ( $body['events'] ?? array() ), 0, self::MAX_EVENTS ) as $event ) {
			if ( ! is_array( $event ) || empty( $event['token'] ) || ! is_string( $event['token'] ) ) {
				continue;
			}
			$type      = 'click' === ( $event['type'] ?? '' ) ? Tracker::TYPE_CLICK : Tracker::TYPE_IMPRESSION;
			$results[] = $this->tracker->record( $type, substr( $event['token'], 0, 200 ), $device, $flags );
		}
		$response = new WP_REST_Response( array( 'results' => $results ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Click redirect: records the click and redirects to the ad's stored destination.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function click( WP_REST_Request $request ): WP_REST_Response {
		$token       = (string) $request['token'];
		$destination = $this->tracker->destination( $token );
		if ( ! $destination ) {
			$response = new WP_REST_Response( null, 302 );
			$response->header( 'Location', home_url( '/' ) );
			return $response;
		}
		$this->tracker->record( Tracker::TYPE_CLICK, $token, $this->device( 0 ) );
		/**
		 * Filters the final click destination (e.g. to append UTM parameters).
		 *
		 * @param string $destination URL.
		 * @param string $token       Token.
		 */
		$destination = (string) apply_filters( 'ywa_click_destination', $destination, $token );
		$response    = new WP_REST_Response( null, 302 );
		$response->header( 'Location', esc_url_raw( $destination ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		$response->header( 'Referrer-Policy', 'no-referrer-when-downgrade' );
		return $response;
	}
}
