<?php
/**
 * Generic CRUD controller for campaigns and advertisers.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Database\Repository;
use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD controller.
 */
class CrudController extends BaseController {

	/**
	 * Constructor.
	 *
	 * @param string     $base        Route base (campaigns|advertisers).
	 * @param object     $service     Service with create/update/delete.
	 * @param Repository $repo        Repository.
	 * @param string     $group_col   Column on ads/campaigns that references this entity.
	 * @throws \InvalidArgumentException When the column is not supported.
	 */
	public function __construct(
		private string $base,
		private object $service,
		private Repository $repo,
		private string $group_col
	) {
		if ( ! in_array( $group_col, array( 'campaign_id', 'advertiser_id' ), true ) ) {
			throw new \InvalidArgumentException( 'Invalid group column.' );
		}
	}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/' . $this->base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_report' ),
					'args'                => array_merge( $this->list_args(), array( 'status' => array( 'type' => 'string' ) ) ),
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
			'/' . $this->base . '/(?P<id>\d+)',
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
	}

	/**
	 * Add ad counts and lifetime totals.
	 *
	 * @param array<int,array<string,mixed>> $items Items.
	 * @return array<int,array<string,mixed>>
	 */
	private function enrich( array $items ): array {
		global $wpdb;
		if ( ! $items ) {
			return $items;
		}
		$ids  = array_map( static fn ( $i ) => (int) $i['id'], $items );
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$col  = $this->group_col; // Fixed per controller: campaign_id or advertiser_id.
		$rows = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- replacements are passed as one array.
				"SELECT %i AS gid, COUNT(*) AS ads, SUM(status = 'active') AS active_ads, SUM(total_impressions) AS impressions, SUM(total_clicks) AS clicks FROM %i WHERE %i IN ({$in}) GROUP BY %i", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in only contains %d placeholders.
				array_merge( array( $col, Tables::ads(), $col ), $ids, array( $col ) )
			),
			ARRAY_A
		);
		$map  = array();
		foreach ( (array) $rows as $r ) {
			$map[ (int) $r['gid'] ] = $r;
		}
		$campaign_counts = array();
		if ( 'advertiser_id' === $col ) {
			$camps = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT advertiser_id AS gid, COUNT(*) AS n FROM %i WHERE advertiser_id IN ({$in}) GROUP BY advertiser_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in only contains %d placeholders.
					array_merge( array( Tables::campaigns() ), $ids )
				),
				ARRAY_A
			);
			foreach ( (array) $camps as $r ) {
				$campaign_counts[ (int) $r['gid'] ] = (int) $r['n'];
			}
		}
		foreach ( $items as &$item ) {
			$m                   = $map[ $item['id'] ] ?? array();
			$item['ads']         = (int) ( $m['ads'] ?? 0 );
			$item['active_ads']  = (int) ( $m['active_ads'] ?? 0 );
			$item['impressions'] = (int) ( $m['impressions'] ?? 0 );
			$item['clicks']      = (int) ( $m['clicks'] ?? 0 );
			$item['ctr']         = \YourWordpressAd\Analytics\Metrics::ctr( $item['clicks'], $item['impressions'] );
			if ( 'advertiser_id' === $col ) {
				$item['campaigns'] = $campaign_counts[ $item['id'] ] ?? 0;
			}
		}
		unset( $item );
		return $items;
	}

	/**
	 * List.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response {
		$where  = array();
		$status = (string) $request->get_param( 'status' );
		if ( '' !== $status ) {
			$where['status'] = array_map( 'sanitize_key', explode( ',', $status ) );
		}
		$result          = $this->repo->query(
			array(
				'where'    => $where,
				'search'   => (string) $request->get_param( 'search' ),
				'orderby'  => (string) $request->get_param( 'orderby' ),
				'order'    => (string) $request->get_param( 'order' ),
				'per_page' => (int) $request->get_param( 'per_page' ),
				'page'     => (int) $request->get_param( 'page' ),
			)
		);
		$result['items'] = $this->enrich( $result['items'] );
		return $this->paginated( $result, (int) $request->get_param( 'per_page' ) );
	}

	/**
	 * Show.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item = $this->repo->find( (int) $request['id'] );
		if ( ! $item ) {
			return new WP_Error( 'ywa_not_found', __( 'Not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( $this->enrich( array( $item ) )[0] );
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
			return new WP_Error( 'ywa_not_found', __( 'Not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => (int) $request['id'],
			)
		);
	}
}
