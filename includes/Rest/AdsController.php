<?php
/**
 * /ywa/v1/ads
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Ads\AdRenderer;
use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Ads\AdService;

defined( 'ABSPATH' ) || exit;

/**
 * Ads REST controller.
 */
class AdsController extends BaseController {

	public function __construct(
		private AdService $service,
		private AdRepository $repo,
		private AdRenderer $renderer
	) {}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/ads',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_report' ),
					'args'                => array_merge(
						$this->list_args(),
						array(
							'status'        => array( 'type' => 'string' ),
							'type'          => array( 'type' => 'string' ),
							'campaign_id'   => array( 'type' => 'integer' ),
							'advertiser_id' => array( 'type' => 'integer' ),
						)
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ads/bulk',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'ids'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
					'action' => array(
						'type'     => 'string',
						'enum'     => array( 'activate', 'pause', 'archive', 'delete', 'duplicate' ),
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ads/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_report' ),
					'args'                => $this->id_arg(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->id_arg(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'destroy' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $this->id_arg(),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ads/(?P<id>\d+)/duplicate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/ads/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array_merge(
					$this->id_arg(),
					array(
						'status' => array(
							'type'     => 'string',
							'enum'     => AdService::statuses(),
							'required' => true,
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ads/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * List.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response {
		$where = array();
		foreach ( array( 'status', 'type' ) as $key ) {
			$value = (string) $request->get_param( $key );
			if ( '' !== $value ) {
				$where[ $key ] = array_map( 'sanitize_key', explode( ',', $value ) );
			}
		}
		foreach ( array( 'campaign_id', 'advertiser_id' ) as $key ) {
			if ( null !== $request->get_param( $key ) && '' !== $request->get_param( $key ) ) {
				$where[ $key ] = absint( $request->get_param( $key ) );
			}
		}
		$args   = array(
			'where'    => $where,
			'search'   => (string) $request->get_param( 'search' ),
			'orderby'  => (string) $request->get_param( 'orderby' ),
			'order'    => (string) $request->get_param( 'order' ),
			'per_page' => (int) $request->get_param( 'per_page' ),
			'page'     => (int) $request->get_param( 'page' ),
		);
		$result = $this->repo->query( $args );
		foreach ( $result['items'] as &$ad ) {
			$ad['ctr'] = \YourWordpressAd\Analytics\Metrics::ctr( $ad['total_clicks'], $ad['total_impressions'] );
			unset( $ad['html'] );
		}
		unset( $ad );
		return $this->paginated( $result, (int) $request->get_param( 'per_page' ) );
	}

	/**
	 * Show.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ad = $this->service->get( (int) $request['id'] );
		if ( ! $ad ) {
			return new WP_Error( 'ywa_not_found', __( 'Advertisement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$ad['ctr'] = \YourWordpressAd\Analytics\Metrics::ctr( $ad['total_clicks'], $ad['total_impressions'] );
		return new WP_REST_Response( $ad );
	}

	/**
	 * Create.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->service->create( $this->body( $request ) ), 201 );
	}

	/**
	 * Update.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = $this->body( $request );
		unset( $body['id'] );
		return $this->respond( $this->service->update( (int) $request['id'], $body ) );
	}

	/**
	 * Delete.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function destroy( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->service->delete( (int) $request['id'] ) ) {
			return new WP_Error( 'ywa_not_found', __( 'Advertisement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => (int) $request['id'],
			)
		);
	}

	/**
	 * Duplicate.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function duplicate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->service->duplicate( (int) $request['id'] ), 201 );
	}

	/**
	 * Status.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->service->set_status( (int) $request['id'], (string) $request['status'] ) );
	}

	/**
	 * Bulk actions.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function bulk( WP_REST_Request $request ): WP_REST_Response {
		$map     = array(
			'activate' => AdService::STATUS_ACTIVE,
			'pause'    => AdService::STATUS_PAUSED,
			'archive'  => AdService::STATUS_ARCHIVED,
		);
		$action  = (string) $request['action'];
		$results = array();
		foreach ( array_slice( array_map( 'absint', (array) $request['ids'] ), 0, 200 ) as $id ) {
			if ( 'delete' === $action ) {
				$ok        = $this->service->delete( $id );
				$results[] = array(
					'id'      => $id,
					'success' => $ok,
				);
				continue;
			}
			$result    = 'duplicate' === $action ? $this->service->duplicate( $id ) : $this->service->set_status( $id, $map[ $action ] );
			$results[] = array(
				'id'      => $id,
				'success' => ! is_wp_error( $result ),
				'message' => is_wp_error( $result ) ? $result->get_error_message() : '',
			);
		}
		return new WP_REST_Response( array( 'results' => $results ) );
	}

	/**
	 * Render a preview of unsaved ad data (no tracking).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function preview( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body           = $this->body( $request );
		$body['status'] = 'draft';
		$body['title']  = '' !== trim( (string) ( $body['title'] ?? '' ) ) ? $body['title'] : __( 'Preview', 'yourwordpressad' );
		unset( $body['campaign_id'], $body['advertiser_id'], $body['placement_ids'] );
		$data = $this->service->validate( $body, null );
		if ( is_wp_error( $data ) ) {
			return $this->error( $data );
		}
		$data['id'] = (int) ( $body['id'] ?? 0 );
		return new WP_REST_Response( array( 'html' => $this->renderer->label() . $this->renderer->render( $data, null ) ) );
	}
}
