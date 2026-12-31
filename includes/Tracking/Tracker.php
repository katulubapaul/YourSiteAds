<?php
/**
 * Records impressions and clicks with fraud and duplicate protection.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tracking;

use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Core\Capabilities;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Database\Tables;
use YourWordpressAd\Settings\Settings;
use YourWordpressAd\Targeting\DeviceDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Event recorder.
 */
class Tracker {

	public const TYPE_IMPRESSION    = 1;
	public const TYPE_CLICK         = 2;
	public const TYPE_INVALID_CLICK = 3;

	public const RECORDED = 'recorded';

	/**
	 * Token lifetime for impressions in client mode (seconds).
	 */
	public const IMPRESSION_TTL_CLIENT = 2 * HOUR_IN_SECONDS;

	/**
	 * Token lifetime for impressions in server mode and for clicks.
	 */
	public const LONG_TTL = 7 * DAY_IN_SECONDS;

	/**
	 * Per-request ad lookup memo.
	 *
	 * @var array<int,array<string,mixed>|null>
	 */
	private array $ad_cache = array();

	public function __construct(
		private Settings $settings,
		private Visitor $visitor,
		private AdRepository $ads
	) {}

	/**
	 * Record an event.
	 *
	 * @param int                      $type   TYPE_IMPRESSION or TYPE_CLICK.
	 * @param string                   $token  Signed token.
	 * @param string                   $device Device name.
	 * @param array<string,mixed>      $flags  Client flags (webdriver).
	 * @param array<string,mixed>|null $server Server vars (tests).
	 * @return string 'recorded' or a rejection reason.
	 */
	public function record( int $type, string $token, string $device = 'unknown', array $flags = array(), ?array $server = null ): string {
		$server = $server ?? $_SERVER;
		$data   = Token::verify( $token );
		if ( ! $data ) {
			return 'invalid_token';
		}
		$ttl = self::TYPE_CLICK === $type || 'server' === $this->settings->get( 'delivery_mode' ) ? self::LONG_TTL : self::IMPRESSION_TTL_CLIENT;
		$age = time() - $data['issued'];
		if ( $age > $ttl || $age < -300 ) {
			return 'expired';
		}
		$ad = $this->ad( $data['ad_id'] );
		if ( ! $ad ) {
			return 'unknown_ad';
		}

		$ua = Visitor::user_agent( $server );
		if ( $this->settings->bool( 'bot_filtering' ) && ( BotDetector::is_bot( $ua ) || ! empty( $flags['webdriver'] ) ) ) {
			return 'bot';
		}
		if ( $this->settings->bool( 'respect_dnt' ) && Visitor::opted_out( $server ) ) {
			return 'opted_out';
		}
		if ( $this->settings->bool( 'exclude_managers' ) ) {
			$user_id = Visitor::logged_in_user_id();
			if ( $user_id && user_can( $user_id, Capabilities::MANAGE ) ) {
				return 'excluded_user';
			}
		}

		$visitor = $this->visitor->hash( $server );
		if ( $this->rate_limited( $type, $visitor ) ) {
			return 'rate_limited';
		}

		$is_unique = 0;
		if ( self::TYPE_IMPRESSION === $type ) {
			$window = $this->settings->int( 'dedupe_window' );
			if ( $window > 0 && $this->recent_impression( $visitor, $data['ad_id'], $data['placement_id'], $window ) ) {
				return 'duplicate';
			}
			$is_unique = $this->seen_today( $visitor, $data['ad_id'] ) ? 0 : 1;
		} elseif ( ! $this->impression_exists( $data['id'], $visitor ) ) {
			// A click without a matching impression is suspicious: keep it for audit, exclude from stats.
			$type = self::TYPE_INVALID_CLICK;
		}

		$inserted = $this->insert(
			array(
				'type'         => $type,
				'ad_id'        => $data['ad_id'],
				'placement_id' => $data['placement_id'],
				'campaign_id'  => (int) $ad['campaign_id'],
				'device'       => DeviceDetector::code( $device ),
				'visitor_hash' => $visitor,
				'dedupe_key'   => self::dedupe_key( $type, $data['id'], $visitor ),
				'is_unique'    => $is_unique,
				'created_at'   => Clock::now(),
			)
		);
		if ( ! $inserted ) {
			return 'duplicate';
		}
		if ( self::TYPE_INVALID_CLICK === $type ) {
			return 'invalid_click';
		}

		/**
		 * Fires after a valid event was stored. Use this to mirror events to an
		 * external analytics sink or to implement CPM/CPC billing.
		 *
		 * @param int   $type 1 impression, 2 click.
		 * @param array $data Token data (ad_id, placement_id).
		 * @param array $ad   Ad row.
		 */
		do_action( 'ywa_event_recorded', $type, $data, $ad );
		return self::RECORDED;
	}

	/**
	 * Clear the per-request ad memo (long-running processes and tests).
	 */
	public function flush_cache(): void {
		$this->ad_cache = array();
	}

	/**
	 * Destination URL for a click token (always the ad's stored URL).
	 *
	 * @param string $token Token.
	 */
	public function destination( string $token ): ?string {
		$data = Token::verify( $token );
		if ( ! $data ) {
			return null;
		}
		$ad = $this->ad( $data['ad_id'] );
		return $ad && '' !== $ad['destination_url'] ? $ad['destination_url'] : null;
	}

	/**
	 * Dedupe key.
	 *
	 * @param int    $type     Event type.
	 * @param string $token_id Token ID.
	 * @param string $visitor  Visitor hash.
	 */
	public static function dedupe_key( int $type, string $token_id, string $visitor ): string {
		return md5( $type . '|' . $token_id . '|' . $visitor );
	}

	/**
	 * Lookup ad.
	 *
	 * @param int $id Ad ID.
	 * @return array<string,mixed>|null
	 */
	private function ad( int $id ): ?array {
		if ( ! array_key_exists( $id, $this->ad_cache ) ) {
			$this->ad_cache[ $id ] = $this->ads->find( $id );
		}
		return $this->ad_cache[ $id ];
	}

	/**
	 * Rate limit check.
	 *
	 * @param int    $type    Event type.
	 * @param string $visitor Visitor hash.
	 */
	private function rate_limited( int $type, string $visitor ): bool {
		global $wpdb;
		$table = Tables::events();
		if ( self::TYPE_CLICK === $type ) {
			$limit  = $this->settings->int( 'click_rate_limit' );
			$window = HOUR_IN_SECONDS;
			$types  = '2,3';
		} else {
			$limit  = $this->settings->int( 'impression_rate_limit' );
			$window = MINUTE_IN_SECONDS;
			$types  = '1';
		}
		$since = gmdate( 'Y-m-d H:i:s', Clock::local_ts() - $window );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE visitor_hash = %s AND created_at >= %s AND type IN ({$types})", $visitor, $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $count >= $limit;
	}

	/**
	 * Whether this visitor had an impression of the ad in the placement within the window.
	 *
	 * @param string $visitor      Visitor.
	 * @param int    $ad_id        Ad.
	 * @param int    $placement_id Placement.
	 * @param int    $window       Seconds.
	 */
	private function recent_impression( string $visitor, int $ad_id, int $placement_id, int $window ): bool {
		global $wpdb;
		$table = Tables::events();
		$since = gmdate( 'Y-m-d H:i:s', Clock::local_ts() - $window );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE visitor_hash = %s AND ad_id = %d AND created_at >= %s AND placement_id = %d AND type = 1 LIMIT 1", $visitor, $ad_id, $since, $placement_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Whether this visitor saw the ad today (visitor hashes are daily).
	 *
	 * @param string $visitor Visitor.
	 * @param int    $ad_id   Ad.
	 */
	private function seen_today( string $visitor, int $ad_id ): bool {
		global $wpdb;
		$table = Tables::events();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE visitor_hash = %s AND ad_id = %d AND created_at >= %s AND type = 1 LIMIT 1", $visitor, $ad_id, Clock::today() . ' 00:00:00' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Whether the impression for this token and visitor exists.
	 *
	 * @param string $token_id Token ID.
	 * @param string $visitor  Visitor.
	 */
	private function impression_exists( string $token_id, string $visitor ): bool {
		global $wpdb;
		$table = Tables::events();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE dedupe_key = %s LIMIT 1", self::dedupe_key( self::TYPE_IMPRESSION, $token_id, $visitor ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * INSERT IGNORE an event.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	private function insert( array $row ): bool {
		global $wpdb;
		$table = Tables::events();
		$sql   = $wpdb->prepare(
			"INSERT IGNORE INTO {$table} (type, ad_id, placement_id, campaign_id, device, visitor_hash, dedupe_key, is_unique, created_at) VALUES (%d, %d, %d, %d, %d, %s, %s, %d, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row['type'],
			$row['ad_id'],
			$row['placement_id'],
			$row['campaign_id'],
			$row['device'],
			$row['visitor_hash'],
			$row['dedupe_key'],
			$row['is_unique'],
			$row['created_at']
		);
		return 1 === (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
