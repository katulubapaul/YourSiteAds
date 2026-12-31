<?php
/**
 * The admin-ajax fallback endpoints behave like the REST endpoints.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Ads\AdRenderer;
use YourSiteAds\Frontend\AjaxEndpoints;
use YourSiteAds\Tests\TestCase;
use YourSiteAds\Tracking\Token;

/**
 * @covers \YourSiteAds\Frontend\AjaxEndpoints
 * @covers \YourSiteAds\Ads\AdRenderer::click_url
 */
class AjaxFallbackTest extends TestCase {

	public function tear_down(): void {
		AdRenderer::use_ajax_clicks( false );
		parent::tear_down();
	}

	public function test_handlers_are_registered_for_visitors(): void {
		foreach ( array( AjaxEndpoints::SERVE, AjaxEndpoints::TRACK, AjaxEndpoints::CLICK ) as $action ) {
			$this->assertNotFalse( has_action( 'wp_ajax_nopriv_' . $action ), $action );
			$this->assertNotFalse( has_action( 'wp_ajax_' . $action ), $action );
		}
	}

	public function test_click_urls_follow_the_endpoint_setting(): void {
		$ad    = $this->ad();
		$token = Token::create( $ad['id'], 0 );
		$this->assertStringContainsString( 'yoursiteads/v1/click/', yoursiteads()->renderer->render( $ad, $token ) );

		$this->settings( array( 'endpoint' => 'ajax' ) );
		$html = yoursiteads()->renderer->render( $ad, $token );
		$this->assertStringContainsString( 'admin-ajax.php?action=yoursiteads_click', $html );
		$this->assertStringContainsString( 't=' . rawurlencode( $token ), html_entity_decode( $html ) );
	}

	public function test_front_end_config_includes_fallback_urls(): void {
		yoursiteads()->assets->register_assets();
		$data = wp_scripts()->get_inline_script_data( 'yoursiteads-front', 'before' );
		$this->assertStringContainsString( 'admin-ajax.php?action=yoursiteads_serve', stripslashes( $data ) );
		$this->assertStringContainsString( 'admin-ajax.php?action=yoursiteads_track', stripslashes( $data ) );
	}

	public function test_serve_through_the_shared_controller_uses_ajax_click_links(): void {
		$ad = $this->ad();
		$p  = $this->placement( array( $ad['id'] ) );
		AdRenderer::use_ajax_clicks( true );
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param( 'slots', array( array( 'key' => 'a', 'placement' => $p['id'] ) ) );
		$request->set_param( 'width', 1200 );
		$data = yoursiteads()->public_controller()->serve( $request )->get_data();
		$this->assertSame( array( $ad['id'] ), $data['slots']['a']['ads'] );
		$this->assertStringContainsString( 'action=yoursiteads_click', $data['slots']['a']['html'] );
	}
}
