<?php
/**
 * Admin-ajax.php fallback for the public serve/track/click endpoints.
 *
 * Some security plugins block the REST API for logged-out visitors. The
 * front-end script falls back to these handlers automatically when a REST
 * request fails, and the "Front-end endpoint" setting can force them. They
 * reuse the REST controller, so behaviour and protections are identical.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Frontend;

use WP_REST_Request;
use YourSiteAds\Ads\AdRenderer;
use YourSiteAds\Rest\PublicController;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX handlers.
 */
class AjaxEndpoints {

	public const SERVE = 'yoursiteads_serve';
	public const TRACK = 'yoursiteads_track';
	public const CLICK = 'yoursiteads_click';

	public function __construct( private PublicController $controller ) {}

	/**
	 * Register handlers for logged-in and logged-out visitors.
	 */
	public function register(): void {
		foreach ( array(
			self::SERVE => 'serve',
			self::TRACK => 'track',
			self::CLICK => 'click',
		) as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( $this, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * URL of a handler.
	 *
	 * @param string $action Action.
	 */
	public static function url( string $action ): string {
		return add_query_arg( 'action', $action, admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Decoded JSON request body (works for fetch and sendBeacon).
	 *
	 * @return array<string,mixed>
	 */
	private function body(): array {
		$raw  = (string) file_get_contents( 'php://input', false, null, 0, 200000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the request body.
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Send a JSON response that must never be cached.
	 *
	 * @param mixed $data Data.
	 */
	private function json( $data ): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		wp_send_json( $data );
	}

	/**
	 * Serve ads.
	 */
	public function serve(): void {
		$body    = $this->body();
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'slots', array_slice( (array) ( $body['slots'] ?? array() ), 0, PublicController::MAX_SLOTS ) );
		$request->set_param( 'width', (int) ( $body['width'] ?? 0 ) );
		$request->set_param( 'shown', (array) ( $body['shown'] ?? array() ) );

		// Ads served through this endpoint link to the AJAX click handler as well.
		AdRenderer::use_ajax_clicks( true );
		$this->json( $this->controller->serve( $request )->get_data() );
	}

	/**
	 * Track events.
	 */
	public function track(): void {
		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $this->body() ) );
		$this->json( $this->controller->track( $request )->get_data() );
	}

	/**
	 * Click redirect.
	 */
	public function click(): void {
		$token   = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed token is the credential.
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'token', $token );
		$response = $this->controller->click( $request );
		$headers  = $response->get_headers();
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		// The destination is the advertiser URL stored for this ad, which is
		// usually another domain, so wp_safe_redirect() cannot be used.
		wp_redirect( (string) ( $headers['Location'] ?? home_url( '/' ) ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}
}
