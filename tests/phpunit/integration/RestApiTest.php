<?php
/**
 * REST API: permissions, validation and public endpoints.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tests\Integration;

use WP_REST_Request;
use WP_REST_Server;
use YourWordpressAd\Core\Capabilities;
use YourWordpressAd\Tests\TestCase;
use YourWordpressAd\Tracking\Token;

/**
 * @covers \YourWordpressAd\Rest\AdsController
 * @covers \YourWordpressAd\Rest\PublicController
 * @covers \YourWordpressAd\Rest\BaseController
 */
class RestApiTest extends TestCase {

	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $this->server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	private function request( string $method, string $route, array $body = array(), array $query = array() ) {
		$request = new WP_REST_Request( $method, '/ywa/v1' . $route );
		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		if ( $query ) {
			$request->set_query_params( $query );
		}
		return $this->server->dispatch( $request );
	}

	private function as_role( string $role ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function admin_routes(): array {
		return array(
			array( 'GET', '/ads' ),
			array( 'POST', '/ads' ),
			array( 'GET', '/campaigns' ),
			array( 'POST', '/advertisers' ),
			array( 'GET', '/placements' ),
			array( 'GET', '/analytics' ),
			array( 'GET', '/dashboard' ),
			array( 'GET', '/settings' ),
			array( 'PUT', '/settings' ),
			array( 'GET', '/share-links' ),
			array( 'GET', '/optimization' ),
			array( 'POST', '/tools/aggregate' ),
			array( 'GET', '/meta' ),
		);
	}

	/**
	 * @dataProvider admin_routes
	 */
	public function test_admin_routes_reject_anonymous_users( string $method, string $route ): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( $method, $route )->get_status() );
	}

	/**
	 * @dataProvider admin_routes
	 */
	public function test_admin_routes_reject_subscribers( string $method, string $route ): void {
		$this->as_role( 'subscriber' );
		$this->assertSame( 403, $this->request( $method, $route )->get_status() );
	}

	public function test_report_viewers_can_read_but_not_write(): void {
		$this->as_role( 'editor' );
		wp_get_current_user()->add_cap( Capabilities::REPORTS );
		$this->assertSame( 200, $this->request( 'GET', '/ads' )->get_status() );
		$this->assertSame( 200, $this->request( 'GET', '/analytics' )->get_status() );
		$this->assertSame( 403, $this->request( 'POST', '/ads', array( 'title' => 'X' ) )->get_status() );
		$this->assertSame( 403, $this->request( 'GET', '/settings' )->get_status() );
	}

	public function test_admin_crud_flow(): void {
		$this->as_role( 'administrator' );

		$bad = $this->request( 'POST', '/ads', array( 'title' => '', 'status' => 'active' ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertArrayHasKey( 'title', $bad->get_data()['data']['fields'] );

		$created = $this->request(
			'POST',
			'/ads',
			array(
				'title'           => 'REST ad',
				'type'            => 'text',
				'headline'        => 'Hello',
				'destination_url' => 'https://example.com',
				'status'          => 'active',
			)
		);
		$this->assertSame( 201, $created->get_status() );
		$id = $created->get_data()['id'];

		$list = $this->request( 'GET', '/ads', array(), array( 'search' => 'REST' ) );
		$this->assertSame( '1', $list->get_headers()['X-WP-Total'] );

		$updated = $this->request( 'PUT', '/ads/' . $id, array( 'weight' => 55 ) );
		$this->assertSame( 55, $updated->get_data()['weight'] );

		$status = $this->request( 'POST', '/ads/' . $id . '/status', array( 'status' => 'paused' ) );
		$this->assertSame( 'paused', $status->get_data()['status'] );

		$dup = $this->request( 'POST', '/ads/' . $id . '/duplicate' );
		$this->assertSame( 201, $dup->get_status() );

		$bulk = $this->request(
			'POST',
			'/ads/bulk',
			array(
				'ids'    => array( $id, $dup->get_data()['id'] ),
				'action' => 'archive',
			)
		);
		$this->assertSame( array( true, true ), array_column( $bulk->get_data()['results'], 'success' ) );

		$preview = $this->request( 'POST', '/ads/preview', array( 'type' => 'text', 'headline' => 'Preview "me" & <b>you</b>' ) );
		$this->assertStringContainsString( 'Preview &quot;me&quot; &amp; you', $preview->get_data()['html'] );

		$this->assertSame( 200, $this->request( 'DELETE', '/ads/' . $id )->get_status() );
		$this->assertSame( 404, $this->request( 'GET', '/ads/' . $id )->get_status() );
	}

	public function test_placement_simulation_and_reports_endpoints(): void {
		$this->as_role( 'administrator' );
		$ad = $this->ad( array( 'targeting' => array( 'devices' => array( 'mobile' ) ) ) );
		$p  = $this->placement( array( $ad['id'] ) );

		$sim = $this->request( 'POST', '/placements/' . $p['id'] . '/simulate', array( 'device' => 'desktop' ) );
		$this->assertSame( 200, $sim->get_status() );
		$this->assertSame( 'device', $sim->get_data()['candidates'][0]['reason'] );

		$sim = $this->request( 'POST', '/placements/' . $p['id'] . '/simulate', array( 'device' => 'mobile' ) );
		$this->assertSame( 100.0, (float) $sim->get_data()['candidates'][0]['probability'] );

		$report = $this->request( 'GET', '/reports/ad/' . $ad['id'] );
		$this->assertSame( 200, $report->get_status() );
		$this->assertStringContainsString( 'admin-post.php', $report->get_data()['downloads']['pdf'] );
		$this->assertStringContainsString( '_wpnonce=', $report->get_data()['downloads']['pdf'] );

		$link = $this->request( 'POST', '/share-links', array( 'scope' => 'ad', 'scope_id' => $ad['id'], 'expires_days' => 3 ) );
		$this->assertSame( 201, $link->get_status() );
		$this->assertArrayHasKey( 'url', $link->get_data() );
		$this->assertSame( 404, $this->request( 'POST', '/share-links', array( 'scope' => 'ad', 'scope_id' => 999999 ) )->get_status() );

		$settings = $this->request( 'PUT', '/settings', array( 'delivery_mode' => 'nonsense', 'dedupe_window' => -5, 'label_text' => '<b>Sponsored</b>' ) );
		$this->assertSame( 'client', $settings->get_data()['delivery_mode'] );
		$this->assertSame( 0, $settings->get_data()['dedupe_window'] );
		$this->assertSame( 'Sponsored', $settings->get_data()['label_text'] );
	}

	public function test_public_serve_and_track_work_anonymously(): void {
		$ad = $this->ad();
		$p  = $this->placement( array( $ad['id'] ) );
		wp_set_current_user( 0 );

		$serve = $this->request(
			'POST',
			'/serve',
			array(
				'slots' => array(
					array(
						'key'       => 'a',
						'placement' => $p['id'],
						'ctx'       => array( 'post_id' => 1 ),
					),
					array(
						'key'       => 'b',
						'placement' => 999999,
					),
				),
				'width' => 1280,
			)
		);
		$this->assertSame( 200, $serve->get_status() );
		$data = $serve->get_data();
		$this->assertSame( 'desktop', $data['device'] );
		$this->assertSame( array( $ad['id'] ), $data['slots']['a']['ads'] );
		$this->assertSame( '', $data['slots']['b']['html'] );
		$this->assertSame( 'no-store, private', $serve->get_headers()['Cache-Control'] );

		preg_match( '/data-ywa-token="([^"]+)"/', $data['slots']['a']['html'], $m );
		$track = $this->request(
			'POST',
			'/track',
			array(
				'events' => array(
					array(
						'type'  => 'impression',
						'token' => $m[1],
					),
					array(
						'type'  => 'impression',
						'token' => 'forged.0000000000000000000000',
					),
				),
			)
		);
		$this->assertSame( array( 'recorded', 'invalid_token' ), $track->get_data()['results'] );
	}

	public function test_click_redirects_only_to_stored_destination(): void {
		$ad    = $this->ad( array( 'destination_url' => 'https://advertiser.example/offer' ) );
		$token = Token::create( $ad['id'], 0 );
		$res   = $this->request( 'GET', '/click/' . $token );
		$this->assertSame( 302, $res->get_status() );
		$this->assertSame( 'https://advertiser.example/offer', $res->get_headers()['Location'] );

		$forged = $this->request( 'GET', '/click/AAAA.0000000000000000000000' );
		$this->assertSame( 302, $forged->get_status() );
		$this->assertSame( home_url( '/' ), $forged->get_headers()['Location'], 'Forged tokens never become open redirects.' );
	}

	public function test_serve_limits_slot_count(): void {
		$slots = array_fill( 0, 50, array( 'placement' => 1 ) );
		$res   = $this->request( 'POST', '/serve', array( 'slots' => $slots ) );
		$this->assertSame( 400, $res->get_status() );
	}
}
