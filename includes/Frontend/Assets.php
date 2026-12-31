<?php
/**
 * Front-end assets. Enqueued lazily, only when a slot is rendered.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Frontend;

use YourSiteAds\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end script and style.
 */
class Assets {

	public const HANDLE = 'yoursiteads-front';

	private bool $enqueued = false;

	public function __construct( private Settings $settings ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
	}

	/**
	 * Register (not enqueue) assets.
	 */
	public function register_assets(): void {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_register_style( self::HANDLE, YOURSITEADS_URL . 'assets/css/front.css', array(), YOURSITEADS_VERSION );
		wp_register_script(
			self::HANDLE,
			YOURSITEADS_URL . 'assets/js/front.js',
			array(),
			YOURSITEADS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$config = array(
			'serve'     => rest_url( 'yoursiteads/v1/serve' ),
			'track'     => rest_url( 'yoursiteads/v1/track' ),
			'ajaxServe' => AjaxEndpoints::url( AjaxEndpoints::SERVE ),
			'ajaxTrack' => AjaxEndpoints::url( AjaxEndpoints::TRACK ),
			'ajax'      => 'ajax' === $this->settings->get( 'endpoint' ),
			'mode'      => $this->settings->get( 'delivery_mode' ),
			'viewable'  => $this->settings->bool( 'viewable_impressions' ),
			'mobile'    => $this->settings->int( 'mobile_breakpoint' ),
			'tablet'    => $this->settings->int( 'tablet_breakpoint' ),
			'fc'        => $this->settings->bool( 'frequency_capping' ),
		);
		wp_add_inline_script( self::HANDLE, 'window.yourSiteAdsConfig=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Enqueue (called by the slot renderer).
	 */
	public function enqueue(): void {
		if ( $this->enqueued ) {
			return;
		}
		$this->enqueued = true;
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			$this->register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}
}
