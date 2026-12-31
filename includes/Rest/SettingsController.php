<?php
/**
 * /ywa/v1/settings, /ywa/v1/meta, /ywa/v1/tools
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Rest;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YourWordpressAd\Ads\AdService;
use YourWordpressAd\Analytics\Aggregator;
use YourWordpressAd\Analytics\Retention;
use YourWordpressAd\Campaigns\CampaignService;
use YourWordpressAd\Core\Cron;
use YourWordpressAd\Delivery\DeliveryIndex;
use YourWordpressAd\Delivery\Engine;
use YourWordpressAd\Delivery\StrategyRegistry;
use YourWordpressAd\Placements\PlacementService;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, metadata and maintenance tools.
 */
class SettingsController extends BaseController {

	public function __construct(
		private Settings $settings,
		private StrategyRegistry $strategies,
		private Aggregator $aggregator,
		private Retention $retention,
		private DeliveryIndex $index
	) {}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/meta',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'meta' ),
				'permission_callback' => array( $this, 'can_report' ),
			)
		);
		register_rest_route(
			self::NS,
			'/tools/(?P<tool>aggregate|retention|flush-cache)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'tool' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Get settings.
	 */
	public function get(): WP_REST_Response {
		return new WP_REST_Response( $this->settings->all() );
	}

	/**
	 * Update settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response {
		$saved = $this->settings->update( $this->body( $request ) );
		$this->strategies->reset();
		return new WP_REST_Response( $saved );
	}

	/**
	 * Metadata for the admin UI.
	 */
	public function meta(): WP_REST_Response {
		global $wp_registered_sidebars;
		$sidebars = array();
		foreach ( (array) $wp_registered_sidebars as $id => $sidebar ) {
			$sidebars[] = array(
				'id'   => (string) $id,
				'name' => (string) ( $sidebar['name'] ?? $id ),
			);
		}
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			$post_types[] = array(
				'id'   => $pt->name,
				'name' => $pt->labels->singular_name,
			);
		}
		$types = array();
		foreach ( AdService::types() as $id => $label ) {
			$types[] = array(
				'id'   => $id,
				'name' => $label,
			);
		}
		$locations = array();
		foreach ( PlacementService::locations() as $id => $label ) {
			$locations[] = array(
				'id'   => $id,
				'name' => $label,
			);
		}
		$next = wp_next_scheduled( Cron::AGGREGATE_HOOK );
		return new WP_REST_Response(
			array(
				'version'          => YWA_VERSION,
				'default_strategy' => $this->settings->get( 'default_strategy' ),
				'strategies'       => $this->strategies->describe(),
				'types'            => $types,
				'locations'        => $locations,
				'sidebars'         => $sidebars,
				'post_types'       => $post_types,
				'ad_statuses'      => AdService::statuses(),
				'objectives'       => CampaignService::objectives(),
				'reasons'          => Engine::reasons(),
				'can_manage'       => current_user_can( \YourWordpressAd\Core\Capabilities::MANAGE ),
				'unfiltered_html'  => current_user_can( 'unfiltered_html' ),
				'pending_events'   => $this->aggregator->pending(),
				'next_aggregation' => $next ? gmdate( 'c', (int) $next ) : null,
				'cron_disabled'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'object_cache'     => wp_using_ext_object_cache(),
			)
		);
	}

	/**
	 * Run a maintenance tool.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function tool( WP_REST_Request $request ): WP_REST_Response {
		switch ( (string) $request['tool'] ) {
			case 'aggregate':
				$n = $this->aggregator->run();
				/* translators: %d: number of events. */
				return new WP_REST_Response( array( 'message' => sprintf( _n( '%d event aggregated.', '%d events aggregated.', $n, 'yourwordpressad' ), $n ) ) );
			case 'retention':
				$r = $this->retention->run();
				/* translators: 1: events, 2: stats rows. */
				return new WP_REST_Response( array( 'message' => sprintf( __( 'Removed %1$d raw events and %2$d daily statistic rows.', 'yourwordpressad' ), $r['events'], $r['stats'] ) ) );
			default:
				$this->index->invalidate();
				$this->index->invalidate_counters();
				return new WP_REST_Response( array( 'message' => __( 'Delivery cache cleared.', 'yourwordpressad' ) ) );
		}
	}
}
