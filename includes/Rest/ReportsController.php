<?php
/**
 * /ywa/v1/reports and /ywa/v1/share-links
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Analytics\Aggregator;
use YourWordpressAd\Reports\ReportBuilder;
use YourWordpressAd\Reports\ReportController;
use YourWordpressAd\Reports\ShareLinks;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reports REST controller.
 */
class ReportsController extends BaseController {

	public function __construct(
		private ReportBuilder $builder,
		private ShareLinks $links,
		private Aggregator $aggregator,
		private Settings $settings
	) {}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/reports/(?P<scope>ad|campaign|advertiser)/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'report' ),
				'permission_callback' => array( $this, 'can_report' ),
				'args'                => array(
					'from' => array( 'type' => 'string' ),
					'to'   => array( 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/share-links',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_links' ),
					'permission_callback' => array( $this, 'can_report' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_link' ),
					'permission_callback' => array( $this, 'can_report' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/share-links/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_link' ),
				'permission_callback' => array( $this, 'can_report' ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/share-links/(?P<id>\d+)/revoke',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'revoke_link' ),
				'permission_callback' => array( $this, 'can_report' ),
				'args'                => $this->id_arg(),
			)
		);
	}

	/**
	 * Report JSON + download links.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function report( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$this->aggregator->run( 2 );
		$data = $this->builder->build( (string) $request['scope'], (int) $request['id'], (string) $request->get_param( 'from' ), (string) $request->get_param( 'to' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data['downloads'] = array();
		foreach ( array( 'html', 'pdf', 'csv' ) as $format ) {
			$data['downloads'][ $format ] = ReportController::admin_url( $data['scope'], $data['id'], $format, $data['period']['from'], $data['period']['to'] );
		}
		return new WP_REST_Response( $data );
	}

	/**
	 * List links.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function list_links( WP_REST_Request $request ): WP_REST_Response {
		$scope = sanitize_key( (string) $request->get_param( 'scope' ) );
		$id    = absint( $request->get_param( 'scope_id' ) );
		return new WP_REST_Response( $this->links->all( $scope ?: null, $id ?: null ) );
	}

	/**
	 * Create link.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create_link( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = $this->body( $request );
		if ( ! isset( $body['expires_days'] ) ) {
			$body['expires_days'] = $this->settings->int( 'share_link_days' );
		}
		$scope = (string) ( $body['scope'] ?? '' );
		$check = $this->builder->build( $scope, absint( $body['scope_id'] ?? 0 ), '', '' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return $this->respond( $this->links->create( $body ), 201 );
	}

	/**
	 * Delete link.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_link( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->links->delete( (int) $request['id'] ) ) {
			return new WP_Error( 'ywa_not_found', __( 'Share link not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Revoke link.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function revoke_link( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->links->find( (int) $request['id'] ) ) {
			return new WP_Error( 'ywa_not_found', __( 'Share link not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$this->links->revoke( (int) $request['id'] );
		return new WP_REST_Response( $this->links->find( (int) $request['id'] ) );
	}
}
