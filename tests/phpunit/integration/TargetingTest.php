<?php
/**
 * Targeting rules.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tests\Integration;

use YourWordpressAd\Core\Clock;
use YourWordpressAd\Targeting\Context;
use YourWordpressAd\Targeting\DeviceDetector;
use YourWordpressAd\Targeting\GeoResolver;
use YourWordpressAd\Targeting\TargetingRules;
use YourWordpressAd\Tests\TestCase;

/**
 * @covers \YourWordpressAd\Targeting\TargetingRules
 * @covers \YourWordpressAd\Targeting\DeviceDetector
 * @covers \YourWordpressAd\Targeting\GeoResolver
 */
class TargetingTest extends TestCase {

	private function page( array $page ): Context {
		return new Context( $page );
	}

	public function test_empty_rules_match_everything(): void {
		$rules = TargetingRules::sanitize( array() );
		$this->assertTrue( TargetingRules::matches( $rules, new Context() ) );
		$this->assertTrue( TargetingRules::matches( $rules, new Context( array( 'post_id' => 5 ), 'mobile', true, 'DE' ) ) );
	}

	public function test_sanitize_drops_invalid_values(): void {
		$rules = TargetingRules::sanitize(
			array(
				'devices'   => array( 'mobile', 'toaster' ),
				'visitor'   => 'robots',
				'include'   => array(
					'post_ids'   => '3, 4, x, -2',
					'post_types' => array( 'Post', '<script>' ),
				),
				'days'      => array( 1, 9, '3' ),
				'hours'     => array(
					'from' => 25,
					'to'   => '',
				),
				'countries' => array(
					'mode'  => 'include',
					'codes' => 'us, gb, xyz',
				),
			)
		);
		$this->assertSame( array( 'mobile' ), $rules['devices'] );
		$this->assertSame( 'all', $rules['visitor'] );
		$this->assertSame( array( 3, 4, 2 ), $rules['include']['post_ids'] );
		$this->assertSame( array( 'post', 'script' ), $rules['include']['post_types'] );
		$this->assertSame( array( 1, 3 ), $rules['days'] );
		$this->assertNull( $rules['hours']['from'], 'Incomplete hour ranges are cleared.' );
		$this->assertSame( array( 'US', 'GB' ), $rules['countries']['codes'] );
	}

	public function test_content_inclusion_is_or_and_exclusion_wins(): void {
		$cat   = self::factory()->category->create();
		$tag   = self::factory()->tag->create();
		$rules = TargetingRules::sanitize(
			array(
				'include' => array(
					'home'       => true,
					'categories' => array( $cat ),
					'post_ids'   => array( 42 ),
				),
				'exclude' => array( 'tags' => array( $tag ) ),
			)
		);
		$this->assertTrue( TargetingRules::matches( $rules, $this->page( array( 'is_home' => true ) ) ) );
		$this->assertTrue( TargetingRules::matches( $rules, $this->page( array( 'post_id' => 42 ) ) ) );
		$this->assertTrue( TargetingRules::matches( $rules, $this->page( array( 'post_id' => 7, 'term_ids' => array( $cat ) ) ) ) );
		$this->assertSame( 'content_not_included', TargetingRules::mismatch( $rules, $this->page( array( 'post_id' => 7 ) ) ) );
		$this->assertSame( 'content_excluded', TargetingRules::mismatch( $rules, $this->page( array( 'post_id' => 42, 'term_ids' => array( $tag ) ) ) ) );
	}

	public function test_post_type_targeting(): void {
		$rules = TargetingRules::sanitize( array( 'include' => array( 'post_types' => array( 'page' ) ) ) );
		$this->assertTrue( TargetingRules::matches( $rules, $this->page( array( 'post_type' => 'page' ) ) ) );
		$this->assertFalse( TargetingRules::matches( $rules, $this->page( array( 'post_type' => 'post' ) ) ) );
	}

	public function test_device_and_visitor_targeting(): void {
		$rules = TargetingRules::sanitize(
			array(
				'devices' => array( 'tablet', 'mobile' ),
				'visitor' => 'logged_out',
			)
		);
		$this->assertTrue( TargetingRules::matches( $rules, new Context( array(), 'mobile', false ) ) );
		$this->assertSame( 'device', TargetingRules::mismatch( $rules, new Context( array(), 'desktop', false ) ) );
		$this->assertSame( 'visitor_logged_in', TargetingRules::mismatch( $rules, new Context( array(), 'tablet', true ) ) );

		$members = TargetingRules::sanitize( array( 'visitor' => 'logged_in' ) );
		$this->assertSame( 'visitor_logged_out', TargetingRules::mismatch( $members, new Context() ) );
	}

	public function test_day_and_hour_targeting_with_overnight_range(): void {
		$rules = TargetingRules::sanitize(
			array(
				'days'  => array( 6, 0 ),
				'hours' => array(
					'from' => 22,
					'to'   => 5,
				),
			)
		);
		$sat_night = Clock::to_ts( '2030-06-15 23:30:00' ); // Saturday.
		$sun_early = Clock::to_ts( '2030-06-16 04:10:00' ); // Sunday.
		$sun_noon  = Clock::to_ts( '2030-06-16 12:00:00' );
		$monday    = Clock::to_ts( '2030-06-17 23:00:00' );
		$this->assertTrue( TargetingRules::matches( $rules, new Context( array(), 'desktop', false, null, $sat_night ) ) );
		$this->assertTrue( TargetingRules::matches( $rules, new Context( array(), 'desktop', false, null, $sun_early ) ) );
		$this->assertSame( 'hour_of_day', TargetingRules::mismatch( $rules, new Context( array(), 'desktop', false, null, $sun_noon ) ) );
		$this->assertSame( 'day_of_week', TargetingRules::mismatch( $rules, new Context( array(), 'desktop', false, null, $monday ) ) );
	}

	public function test_country_targeting_requires_known_country(): void {
		$rules = TargetingRules::sanitize(
			array(
				'countries' => array(
					'mode'  => 'include',
					'codes' => array( 'US', 'CA' ),
				),
			)
		);
		$this->assertTrue( TargetingRules::matches( $rules, new Context( array(), 'desktop', false, 'us' ) ) );
		$this->assertSame( 'country_not_included', TargetingRules::mismatch( $rules, new Context( array(), 'desktop', false, 'FR' ) ) );
		$this->assertSame( 'country_unknown', TargetingRules::mismatch( $rules, new Context() ) );
		$this->assertNull( TargetingRules::mismatch( $rules, new Context(), false ), 'Ignored when geo targeting is disabled.' );

		$exclude = TargetingRules::sanitize( array( 'countries' => array( 'mode' => 'exclude', 'codes' => array( 'FR' ) ) ) );
		$this->assertSame( 'country_excluded', TargetingRules::mismatch( $exclude, new Context( array(), 'desktop', false, 'FR' ) ) );
	}

	public function test_custom_targeting_filter(): void {
		$cb = static fn ( $reason, $rules ) => ! empty( $rules['vip'] ) ? 'not_vip' : $reason;
		add_filter( 'ywa_targeting_match', $cb, 10, 2 );
		$this->assertSame( 'not_vip', TargetingRules::mismatch( array( 'vip' => true ), new Context() ) );
		remove_filter( 'ywa_targeting_match', $cb, 10 );
	}

	public function test_device_detection(): void {
		$this->assertSame( 'mobile', DeviceDetector::from_width( 375 ) );
		$this->assertSame( 'tablet', DeviceDetector::from_width( 800 ) );
		$this->assertSame( 'desktop', DeviceDetector::from_width( 1440 ) );
		$this->assertSame( 'mobile', DeviceDetector::from_user_agent( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148' ) );
		$this->assertSame( 'tablet', DeviceDetector::from_user_agent( 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)' ) );
		$this->assertSame( 'tablet', DeviceDetector::from_user_agent( 'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 Safari/537.36' ) );
		$this->assertSame( 'mobile', DeviceDetector::from_user_agent( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Mobile Safari/537.36' ) );
		$this->assertSame( 'desktop', DeviceDetector::from_user_agent( self::UA ) );
	}

	public function test_geo_resolver_reads_trusted_headers_only(): void {
		$this->assertSame( 'DE', GeoResolver::country( array( 'HTTP_CF_IPCOUNTRY' => 'de' ) ) );
		$this->assertNull( GeoResolver::country( array( 'HTTP_CF_IPCOUNTRY' => 'XX' ) ) );
		$this->assertNull( GeoResolver::country( array( 'HTTP_CF_IPCOUNTRY' => 'Germany' ) ) );
		$this->assertNull( GeoResolver::country( array() ) );
	}
}
