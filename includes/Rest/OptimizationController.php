<?php
/**
 * /ywa/v1/optimization
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Analytics\Aggregator;
use YourWordpressAd\Optimization\OptimizationLog;
use YourWordpressAd\Optimization\Optimizer;

defined( 'ABSPATH' ) || exit;

/**
 * Optimization REST controller.
 */
class OptimizationController extends BaseController {

	public function __construct(
		private Optimizer $optimizer,
		private OptimizationLog $log,
		private Aggregator $aggregator
	) {}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/optimization',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => array( $this, 'can_report' ),
			)
		);
		register_rest_route(
			self::NS,
			'/optimization/apply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'apply' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-f0-9]{12}$',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/optimization/revert/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'revert' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $this->id_arg(),
			)
		);
	}

	/**
	 * Recommendations + log.
	 */
	public function index(): WP_REST_Response {
		$this->aggregator->run( 2 );
		return new WP_REST_Response(
			array(
				'recommendations' => $this->optimizer->recommendations(),
				'log'             => $this->log->recent( 50 ),
			)
		);
	}

	/**
	 * Apply.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function apply( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		return $this->respond( $this->log->apply( (string) $request['id'] ) );
	}

	/**
	 * Revert.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function revert( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		return $this->respond( $this->log->revert( (int) $request['id'] ) );
	}
}
