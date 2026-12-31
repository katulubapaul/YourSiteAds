<?php
/**
 * /ywa/v1/placements
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Delivery\Engine;
use YourWordpressAd\Placements\PlacementRepository;
use YourWordpressAd\Placements\PlacementService;
use YourWordpressAd\Support\Sanitize;
use YourWordpressAd\Targeting\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Placements REST controller.
 */
class PlacementsController extends BaseController {

	public function __construct(
		private PlacementService $service,
		private PlacementRepository $repo,
		private Engine $engine
	) {}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/placements',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_report' ),
					'args'                => $this->list_args(),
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
			'/placements/(?P<id>\d+)',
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
			'/placements/(?P<id>\d+)/simulate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'simulate' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $this->id_arg(),
			)
		);
	}

	/**
	 * List.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response {
		$result          = $this->repo->query(
			array(
				'search'   => (string) $request->get_param( 'search' ),
				'orderby'  => (string) $request->get_param( 'orderby' ) ?: 'name',
				'order'    => (string) $request->get_param( 'order' ) ?: 'ASC',
				'per_page' => (int) $request->get_param( 'per_page' ),
				'page'     => (int) $request->get_param( 'page' ),
			)
		);
		$result['items'] = array_map( array( $this->service, 'with_pool' ), $result['items'] );
		return $this->paginated( $result, (int) $request->get_param( 'per_page' ) );
	}

	/**
	 * Show.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p = $this->service->get( (int) $request['id'] );
		return $p ? new WP_REST_Response( $p ) : new WP_Error( 'ywa_not_found', __( 'Placement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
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
		return $this->respond( $this->service->update( (int) $request['id'], $this->body( $request ) ) );
	}

	/**
	 * Delete.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function destroy( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->service->delete( (int) $request['id'] ) ) {
			return new WP_Error( 'ywa_not_found', __( 'Placement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => (int) $request['id'],
			)
		);
	}

	/**
	 * Delivery simulator: explain which ads would be eligible for a context.
	 *
	 * Body: device, logged_in, is_home, post_id, post_type, term_ids, country, datetime.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function simulate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$placement = $this->repo->find( (int) $request['id'] );
		if ( ! $placement ) {
			return new WP_Error( 'ywa_not_found', __( 'Placement not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		$b       = $this->body( $request );
		$post_id = absint( $b['post_id'] ?? 0 );
		$page    = array(
			'post_id'     => $post_id,
			'post_type'   => sanitize_key( (string) ( $b['post_type'] ?? '' ) ),
			'term_ids'    => Sanitize::id_list( $b['term_ids'] ?? array() ),
			'is_home'     => ! empty( $b['is_home'] ),
			'is_singular' => $post_id > 0,
		);
		if ( $post_id && get_post( $post_id ) ) {
			$post              = get_post( $post_id );
			$page['post_type'] = $post->post_type;
			$terms             = wp_get_object_terms( $post_id, get_object_taxonomies( $post->post_type ), array( 'fields' => 'ids' ) );
			$page['term_ids']  = array_values( array_unique( array_merge( $page['term_ids'], is_wp_error( $terms ) ? array() : array_map( 'intval', $terms ) ) ) );
		}
		$when              = Sanitize::datetime( $b['datetime'] ?? '' );
		$country           = strtoupper( sanitize_text_field( (string) ( $b['country'] ?? '' ) ) );
		$context           = new Context(
			$page,
			sanitize_key( (string) ( $b['device'] ?? 'desktop' ) ),
			! empty( $b['logged_in'] ),
			preg_match( '/^[A-Z]{2}$/', $country ) ? $country : null,
			$when ? Clock::to_ts( $when ) : null
		);
		$result            = $this->engine->explain( $placement, $context );
		$result['reasons'] = Engine::reasons();
		return new WP_REST_Response( $result );
	}
}
