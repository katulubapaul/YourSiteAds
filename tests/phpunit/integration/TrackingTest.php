<?php
/**
 * Impression and click tracking.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tests\Integration;

use YourWordpressAd\Core\Clock;
use YourWordpressAd\Tests\TestCase;
use YourWordpressAd\Tracking\BotDetector;
use YourWordpressAd\Tracking\FrequencyCap;
use YourWordpressAd\Tracking\Token;
use YourWordpressAd\Tracking\Tracker;

/**
 * @covers \YourWordpressAd\Tracking\Tracker
 * @covers \YourWordpressAd\Tracking\Token
 * @covers \YourWordpressAd\Tracking\Visitor
 * @covers \YourWordpressAd\Tracking\BotDetector
 */
class TrackingTest extends TestCase {

	private array $ad;
	private array $placement;

	public function set_up(): void {
		parent::set_up();
		$this->ad        = $this->ad();
		$this->placement = $this->placement( array( $this->ad['id'] ) );
	}

	private function token(): string {
		return Token::create( $this->ad['id'], $this->placement['id'] );
	}

	private function record( int $type, string $token, array $server = array() ): string {
		return ywa()->tracker->record( $type, $token, 'desktop', array(), array_merge( $_SERVER, $server ) );
	}

	public function test_tokens_are_signed(): void {
		$token = $this->token();
		$data  = Token::verify( $token );
		$this->assertSame( $this->ad['id'], $data['ad_id'] );
		$this->assertNull( Token::verify( $token . 'a' ) );
		$this->assertNull( Token::verify( 'garbage' ) );

		// Changing the ad ID inside the payload breaks the signature.
		[ $body, $sig ] = explode( '.', $token );
		$payload        = base64_decode( strtr( $body, '-_', '+/' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$forged         = rtrim( strtr( base64_encode( preg_replace( '/^\d+/', '999', $payload ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertNull( Token::verify( $forged . '.' . $sig ) );
	}

	public function test_valid_impression_is_recorded_once(): void {
		$token = $this->token();
		$this->assertSame( Tracker::RECORDED, $this->record( Tracker::TYPE_IMPRESSION, $token ) );
		$this->assertSame( 'duplicate', $this->record( Tracker::TYPE_IMPRESSION, $token ), 'Duplicate requests with the same token are ignored.' );
		$this->assertSame( 1, $this->event_count( Tracker::TYPE_IMPRESSION ) );
	}

	public function test_page_refresh_spam_is_ignored_within_dedupe_window(): void {
		$this->assertSame( Tracker::RECORDED, $this->record( Tracker::TYPE_IMPRESSION, $this->token() ) );
		$this->assertSame( 'duplicate', $this->record( Tracker::TYPE_IMPRESSION, $this->token() ), 'A fresh token from a refresh within 30 s is ignored.' );

		Clock::freeze( gmdate( 'Y-m-d H:i:s', Clock::local_ts() + 31 ) );
		$this->assertSame( Tracker::RECORDED, $this->record( Tracker::TYPE_IMPRESSION, $this->token() ) );
		$this->assertSame( 2, $this->event_count( Tracker::TYPE_IMPRESSION ) );
	}

	public function test_unique_impressions_are_flagged_per_visitor(): void {
		global $wpdb;
		$this->settings( array( 'dedupe_window' => 0 ) );
		$this->record( Tracker::TYPE_IMPRESSION, $this->token() );
		$this->record( Tracker::TYPE_IMPRESSION, $this->token() );
		$this->record( Tracker::TYPE_IMPRESSION, $this->token(), array( 'REMOTE_ADDR' => '198.51.100.7' ) );
		$flags = array_map( 'intval', $wpdb->get_col( 'SELECT is_unique FROM ' . \YourWordpressAd\Database\Tables::events() . ' ORDER BY id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( array( 1, 0, 1 ), $flags );
	}

	public function test_no_ip_or_user_agent_is_stored(): void {
		global $wpdb;
		$this->record( Tracker::TYPE_IMPRESSION, $this->token() );
		$row = $wpdb->get_row( 'SELECT * FROM ' . \YourWordpressAd\Database\Tables::events(), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertStringNotContainsString( '203.0.113.10', implode( '|', $row ) );
		$this->assertStringNotContainsString( 'Mozilla', implode( '|', $row ) );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $row['visitor_hash'] );
	}

	public function test_bots_and_automation_are_filtered(): void {
		$this->assertSame( 'bot', $this->record( Tracker::TYPE_IMPRESSION, $this->token(), array( 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' ) ) );
		$this->assertSame( 'bot', $this->record( Tracker::TYPE_IMPRESSION, $this->token(), array( 'HTTP_USER_AGENT' => '' ) ) );
		$this->assertSame( 'bot', ywa()->tracker->record( Tracker::TYPE_IMPRESSION, $this->token(), 'desktop', array( 'webdriver' => true ) ) );
		$this->assertTrue( BotDetector::is_bot( 'Mozilla/5.0 HeadlessChrome/120.0' ) );
		$this->assertFalse( BotDetector::is_bot( self::UA ) );
		$this->assertSame( 0, $this->event_count() );
	}

	public function test_invalid_and_expired_tokens_are_rejected(): void {
		$this->assertSame( 'invalid_token', $this->record( Tracker::TYPE_IMPRESSION, 'nope.0000000000000000000000' ) );
		$old = Token::create( $this->ad['id'], $this->placement['id'], time() - 3 * HOUR_IN_SECONDS );
		$this->assertSame( 'expired', $this->record( Tracker::TYPE_IMPRESSION, $old ) );
		$this->assertSame( 'unknown_ad', $this->record( Tracker::TYPE_IMPRESSION, Token::create( 999999, 0 ) ) );
	}

	public function test_rate_limit(): void {
		$this->settings(
			array(
				'impression_rate_limit' => 3,
				'dedupe_window'         => 0,
			)
		);
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( Tracker::RECORDED, $this->record( Tracker::TYPE_IMPRESSION, $this->token() ) );
		}
		$this->assertSame( 'rate_limited', $this->record( Tracker::TYPE_IMPRESSION, $this->token() ) );
	}

	public function test_clicks_require_a_prior_impression(): void {
		$token = $this->token();
		$this->assertSame( 'invalid_click', $this->record( Tracker::TYPE_CLICK, $token ), 'Click without impression is audited but not counted.' );
		$this->assertSame( 1, $this->event_count( Tracker::TYPE_INVALID_CLICK ) );

		$token = $this->token();
		Clock::freeze( gmdate( 'Y-m-d H:i:s', Clock::local_ts() + 60 ) );
		$this->record( Tracker::TYPE_IMPRESSION, $token );
		$this->assertSame( Tracker::RECORDED, $this->record( Tracker::TYPE_CLICK, $token ) );
		$this->assertSame( 'duplicate', $this->record( Tracker::TYPE_CLICK, $token ), 'One click per displayed ad.' );
		$this->assertSame( 1, $this->event_count( Tracker::TYPE_CLICK ) );
	}

	public function test_click_destination_is_the_stored_url(): void {
		$this->assertSame( 'https://example.com/landing', ywa()->tracker->destination( $this->token() ) );
		$this->assertNull( ywa()->tracker->destination( 'forged.0000000000000000000000' ) );
	}

	public function test_ad_managers_and_dnt_visitors_are_excluded(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertSame( 'excluded_user', $this->record( Tracker::TYPE_IMPRESSION, $this->token() ) );
		wp_set_current_user( 0 );

		$this->settings( array( 'respect_dnt' => true ) );
		$this->assertSame( 'opted_out', $this->record( Tracker::TYPE_IMPRESSION, $this->token(), array( 'HTTP_SEC_GPC' => '1' ) ) );
		$this->assertSame( Tracker::RECORDED, $this->record( Tracker::TYPE_IMPRESSION, $this->token() ) );
	}

	public function test_frequency_cap_cookie_codec(): void {
		$cookie = FrequencyCap::encode( array( 5 => 2, 9 => 1 ) );
		$this->assertSame( array( 5 => 2, 9 => 1 ), FrequencyCap::parse( $cookie ) );
		$this->assertSame( array(), FrequencyCap::parse( '20000101~5:2' ), 'Old days are ignored.' );
		$this->assertSame( array(), FrequencyCap::parse( '<script>' ) );
	}

	public function test_event_recorded_action_fires(): void {
		$fired = 0;
		$cb    = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'ywa_event_recorded', $cb );
		$this->record( Tracker::TYPE_IMPRESSION, $this->token() );
		remove_action( 'ywa_event_recorded', $cb );
		$this->assertSame( 1, $fired );
	}
}
