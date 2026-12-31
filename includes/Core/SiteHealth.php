<?php
/**
 * Site Health integration (Tools → Site Health).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Core;

use YourWordpressAd\Analytics\Aggregator;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a status test and a debug information section.
 */
class SiteHealth {

	public function __construct(
		private Settings $settings,
		private Aggregator $aggregator
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'tests' ) );
		add_filter( 'debug_information', array( $this, 'info' ) );
	}

	/**
	 * Register the aggregation test.
	 *
	 * @param array<string,mixed> $tests Tests.
	 * @return array<string,mixed>
	 */
	public function tests( $tests ): array {
		$tests                                   = (array) $tests;
		$tests['direct']['yourwordpressad_cron'] = array(
			'label' => __( 'YourWordpressAd statistics are up to date', 'yourwordpressad' ),
			'test'  => array( $this, 'aggregation_test' ),
		);
		return $tests;
	}

	/**
	 * Is the background aggregation keeping up?
	 *
	 * @return array<string,mixed>
	 */
	public function aggregation_test(): array {
		$next    = wp_next_scheduled( Cron::AGGREGATE_HOOK );
		$overdue = $next && $next < time() - HOUR_IN_SECONDS;
		$pending = $this->aggregator->pending();
		$ok      = $next && ! $overdue;
		return array(
			'label'       => $ok ? __( 'YourWordpressAd statistics are up to date', 'yourwordpressad' ) : __( 'YourWordpressAd statistics are not being processed', 'yourwordpressad' ),
			'status'      => $ok ? 'good' : 'recommended',
			'badge'       => array(
				'label' => 'YourWordpressAd',
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html(
				$ok
					/* translators: %d: number of events. */
					? sprintf( __( 'Background aggregation is scheduled. %d events are waiting.', 'yourwordpressad' ), $pending )
					/* translators: %d: number of events. */
					: sprintf( __( 'The scheduled aggregation task is missing or more than an hour late, so dashboards only update when they are opened. %d events are waiting.', 'yourwordpressad' ), $pending )
			) . '</p>',
			'actions'     => $ok ? '' : '<p>' . esc_html__( 'Make sure WP-Cron runs, or schedule "wp ywa aggregate" with a system cron job every five minutes.', 'yourwordpressad' ) . '</p>',
			'test'        => 'yourwordpressad_cron',
		);
	}

	/**
	 * Debug information section.
	 *
	 * @param array<string,mixed> $info Info.
	 * @return array<string,mixed>
	 */
	public function info( $info ): array {
		$info                    = (array) $info;
		$info['yourwordpressad'] = array(
			'label'  => 'YourWordpressAd',
			'fields' => array(
				'version'       => array(
					'label' => __( 'Version', 'yourwordpressad' ),
					'value' => YWA_VERSION,
				),
				'db_version'    => array(
					'label' => __( 'Database version', 'yourwordpressad' ),
					'value' => (string) get_option( Installer::DB_OPTION, '' ),
				),
				'delivery_mode' => array(
					'label' => __( 'Delivery mode', 'yourwordpressad' ),
					'value' => (string) $this->settings->get( 'delivery_mode' ),
				),
				'endpoint'      => array(
					'label' => __( 'Front-end endpoint', 'yourwordpressad' ),
					'value' => (string) $this->settings->get( 'endpoint' ),
				),
				'pending'       => array(
					'label' => __( 'Events waiting for aggregation', 'yourwordpressad' ),
					'value' => $this->aggregator->pending(),
				),
			),
		);
		return $info;
	}
}
