<?php
/**
 * Privacy tools and Site Health.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tests\Integration;

use YourWordpressAd\Core\Privacy;
use YourWordpressAd\Tests\TestCase;

/**
 * @covers \YourWordpressAd\Core\Privacy
 * @covers \YourWordpressAd\Core\SiteHealth
 */
class PrivacyTest extends TestCase {

	public function test_exporter_and_eraser_are_registered(): void {
		$this->assertArrayHasKey( 'yourwordpressad', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'yourwordpressad', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_export_and_erase_advertiser_contact_data(): void {
		$adv = ywa()->advertiser_service->create(
			array(
				'name'         => 'Acme',
				'contact_name' => 'Jane Doe',
				'email'        => 'jane@example.com',
				'phone'        => '555-0100',
			)
		);
		$privacy = new Privacy();
		$export  = $privacy->export( 'jane@example.com' );
		$this->assertCount( 1, $export['data'] );
		$this->assertContains( 'Jane Doe', array_column( $export['data'][0]['data'], 'value' ) );
		$this->assertSame( array(), $privacy->export( 'nobody@example.com' )['data'] );

		$erase = $privacy->erase( 'jane@example.com' );
		$this->assertTrue( $erase['items_removed'] );
		$row = ywa()->advertisers->find( $adv['id'] );
		$this->assertSame( '', $row['email'] );
		$this->assertSame( '', $row['contact_name'] );
		$this->assertSame( 'Acme', $row['name'], 'The business name and statistics are kept.' );
	}

	public function test_site_health_section_and_test(): void {
		$info = apply_filters( 'debug_information', array() );
		$this->assertSame( YWA_VERSION, $info['yourwordpressad']['fields']['version']['value'] );
		$tests = apply_filters( 'site_status_tests', array( 'direct' => array() ) );
		$this->assertArrayHasKey( 'yourwordpressad_cron', $tests['direct'] );
		$result = call_user_func( $tests['direct']['yourwordpressad_cron']['test'] );
		$this->assertContains( $result['status'], array( 'good', 'recommended' ) );
	}
}
