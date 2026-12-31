<?php
/**
 * Privacy tools and Site Health.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Core\Privacy;
use YourSiteAds\Tests\TestCase;

/**
 * @covers \YourSiteAds\Core\Privacy
 * @covers \YourSiteAds\Core\SiteHealth
 */
class PrivacyTest extends TestCase {

	public function test_exporter_and_eraser_are_registered(): void {
		$this->assertArrayHasKey( 'yoursiteads', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'yoursiteads', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_export_and_erase_advertiser_contact_data(): void {
		$adv = yoursiteads()->advertiser_service->create(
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
		$row = yoursiteads()->advertisers->find( $adv['id'] );
		$this->assertSame( '', $row['email'] );
		$this->assertSame( '', $row['contact_name'] );
		$this->assertSame( 'Acme', $row['name'], 'The business name and statistics are kept.' );
	}

	public function test_site_health_section_and_test(): void {
		$info = apply_filters( 'debug_information', array() );
		$this->assertSame( YOURSITEADS_VERSION, $info['yoursiteads']['fields']['version']['value'] );
		$tests = apply_filters( 'site_status_tests', array( 'direct' => array() ) );
		$this->assertArrayHasKey( 'yoursiteads_cron', $tests['direct'] );
		$result = call_user_func( $tests['direct']['yoursiteads_cron']['test'] );
		$this->assertContains( $result['status'], array( 'good', 'recommended' ) );
	}
}
