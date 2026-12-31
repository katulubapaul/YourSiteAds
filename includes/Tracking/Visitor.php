<?php
/**
 * Privacy-preserving visitor identification.
 *
 * The visitor hash is sha256(daily salt | IP | user agent), truncated. The salt
 * is random, rotates every day and the previous salt is discarded, so hashes
 * cannot be reversed to an IP or linked across days. IP addresses and user
 * agents are never stored.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tracking;

use YourSiteAds\Core\Clock;
use YourSiteAds\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Visitor helper.
 */
class Visitor {

	public const SALT_OPTION = 'yoursiteads_daily_salt';

	public function __construct( private Settings $settings ) {}

	/**
	 * Today's salt.
	 */
	public function salt(): string {
		$today  = Clock::today();
		$stored = get_option( self::SALT_OPTION );
		if ( is_array( $stored ) && ( $stored['date'] ?? '' ) === $today && ! empty( $stored['salt'] ) ) {
			return (string) $stored['salt'];
		}
		$salt = bin2hex( random_bytes( 16 ) );
		update_option(
			self::SALT_OPTION,
			array(
				'date' => $today,
				'salt' => $salt,
			),
			true
		);
		return $salt;
	}

	/**
	 * Client IP according to the configured header.
	 *
	 * @param array<string,mixed>|null $server Server vars.
	 */
	public function ip( ?array $server = null ): string {
		$server = $server ?? $_SERVER;
		$header = (string) $this->settings->get( 'ip_header' );
		$raw    = (string) ( $server[ $header ] ?? $server['REMOTE_ADDR'] ?? '' );
		$raw    = trim( explode( ',', sanitize_text_field( wp_unslash( $raw ) ) )[0] );
		$ip     = filter_var( $raw, FILTER_VALIDATE_IP ) ? $raw : (string) ( $server['REMOTE_ADDR'] ?? '' );
		/**
		 * Filters the IP used (only) for computing the anonymous visitor hash.
		 *
		 * @param string $ip IP.
		 */
		return (string) apply_filters( 'yoursiteads_visitor_ip', $ip );
	}

	/**
	 * User agent.
	 *
	 * @param array<string,mixed>|null $server Server vars.
	 */
	public static function user_agent( ?array $server = null ): string {
		$server = $server ?? $_SERVER;
		return substr( sanitize_text_field( wp_unslash( (string) ( $server['HTTP_USER_AGENT'] ?? '' ) ) ), 0, 512 );
	}

	/**
	 * Anonymous daily visitor hash.
	 *
	 * @param array<string,mixed>|null $server Server vars.
	 */
	public function hash( ?array $server = null ): string {
		return substr( hash( 'sha256', $this->salt() . '|' . $this->ip( $server ) . '|' . self::user_agent( $server ) ), 0, 32 );
	}

	/**
	 * Logged-in user ID, also on cookie-authenticated REST requests without a
	 * nonce (where WordPress deliberately resets the current user). Used only for
	 * targeting and for excluding managers from statistics, never to authorize.
	 */
	public static function logged_in_user_id(): int {
		$id = get_current_user_id();
		if ( $id ) {
			return $id;
		}
		if ( ! defined( 'LOGGED_IN_COOKIE' ) || empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			return 0;
		}
		$validated = wp_validate_auth_cookie( '', 'logged_in' );
		return $validated ? (int) $validated : 0;
	}

	/**
	 * Whether the visitor sent Do Not Track or Global Privacy Control.
	 *
	 * @param array<string,mixed>|null $server Server vars.
	 */
	public static function opted_out( ?array $server = null ): bool {
		$server = $server ?? $_SERVER;
		return '1' === (string) ( $server['HTTP_DNT'] ?? '' ) || '1' === (string) ( $server['HTTP_SEC_GPC'] ?? '' );
	}
}
