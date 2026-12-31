<?php
/**
 * Secure shareable report links.
 *
 * Tokens are 32 random bytes (base64url). Only the SHA-256 hash is stored, so
 * a database leak does not reveal working links. The plain token is returned
 * once at creation time.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Reports;

use WP_Error;
use YourSiteAds\Core\Clock;
use YourSiteAds\Database\Tables;
use YourSiteAds\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Share link store.
 */
class ShareLinks {

	public const QUERY_VAR = 'yoursiteads_report';

	/**
	 * Public URL for a token.
	 *
	 * @param string $token  Token.
	 * @param string $format html|pdf|csv.
	 */
	public static function url( string $token, string $format = 'html' ): string {
		$args = array( self::QUERY_VAR => $token );
		if ( 'html' !== $format ) {
			$args['format'] = $format;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Hash a token.
	 *
	 * @param string $token Token.
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Create a link.
	 *
	 * @param array<string,mixed> $input scope, scope_id, expires_days, range_days, date_from, date_to, label.
	 * @return array<string,mixed>|WP_Error Row plus `token` and `url`.
	 */
	public function create( array $input ) {
		global $wpdb;
		$scope = (string) ( $input['scope'] ?? 'ad' );
		if ( ! in_array( $scope, ReportBuilder::SCOPES, true ) ) {
			return new WP_Error( 'yoursiteads_invalid_scope', __( 'Invalid report scope.', 'yoursiteads' ), array( 'status' => 400 ) );
		}
		$scope_id = absint( $input['scope_id'] ?? 0 );
		if ( ! $scope_id ) {
			return new WP_Error( 'yoursiteads_invalid_id', __( 'Invalid report subject.', 'yoursiteads' ), array( 'status' => 400 ) );
		}
		$expires_days = (int) ( $input['expires_days'] ?? 30 );
		$expires_days = max( 0, min( 3650, $expires_days ) );
		$date_from    = isset( $input['date_from'] ) && '' !== $input['date_from'] ? Sanitize::date( $input['date_from'], '' ) : '';
		$date_to      = isset( $input['date_to'] ) && '' !== $input['date_to'] ? Sanitize::date( $input['date_to'], '' ) : '';
		if ( ( '' === $date_from ) !== ( '' === $date_to ) || ( $date_from && $date_from > $date_to ) ) {
			$date_from = '';
			$date_to   = '';
		}

		$token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$row   = array(
			'token_hash' => self::hash( $token ),
			'token_hint' => substr( $token, 0, 6 ),
			'scope'      => $scope,
			'scope_id'   => $scope_id,
			'range_days' => max( 1, min( 730, (int) ( $input['range_days'] ?? 30 ) ) ),
			'date_from'  => $date_from ?: null,
			'date_to'    => $date_to ?: null,
			'label'      => Sanitize::text( $input['label'] ?? '' ),
			'created_by' => get_current_user_id(),
			'created_at' => Clock::now(),
			'expires_at' => $expires_days > 0 ? gmdate( 'Y-m-d H:i:s', Clock::local_ts() + $expires_days * DAY_IN_SECONDS ) : null,
		);
		$ok    = $wpdb->insert( Tables::share_links(), $row );
		if ( ! $ok ) {
			return new WP_Error( 'yoursiteads_db_error', __( 'The share link could not be created.', 'yoursiteads' ), array( 'status' => 500 ) );
		}
		$link          = $this->find( (int) $wpdb->insert_id );
		$link['token'] = $token;
		$link['url']   = self::url( $token );
		return $link;
	}

	/**
	 * Find by ID.
	 *
	 * @param int $id ID.
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = Tables::share_links();
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		return $row ? $this->format( $row ) : null;
	}

	/**
	 * List links.
	 *
	 * @param string|null $scope    Scope filter.
	 * @param int|null    $scope_id Scope ID filter.
	 * @return array<int,array<string,mixed>>
	 */
	public function all( ?string $scope = null, ?int $scope_id = null ): array {
		global $wpdb;
		$table = Tables::share_links();
		if ( $scope && $scope_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE scope = %s AND scope_id = %d ORDER BY id DESC LIMIT 200', $table, $scope, $scope_id ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 200', $table ), ARRAY_A );
		}
		return array_map( array( $this, 'format' ), (array) $rows );
	}

	/**
	 * Revoke.
	 *
	 * @param int $id ID.
	 */
	public function revoke( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->update( Tables::share_links(), array( 'revoked_at' => Clock::now() ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Delete.
	 *
	 * @param int $id ID.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Tables::share_links(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Resolve a token to a valid link.
	 *
	 * @param string $token Token.
	 * @return array<string,mixed>|WP_Error
	 */
	public function resolve( string $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9_-]{40,64}$/', $token ) ) {
			return new WP_Error( 'yoursiteads_invalid_link', __( 'This report link is invalid.', 'yoursiteads' ), array( 'status' => 404 ) );
		}
		$hash  = self::hash( $token );
		$table = Tables::share_links();
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s', $table, $hash ), ARRAY_A );
		if ( ! $row || ! hash_equals( (string) $row['token_hash'], $hash ) ) {
			return new WP_Error( 'yoursiteads_invalid_link', __( 'This report link is invalid.', 'yoursiteads' ), array( 'status' => 404 ) );
		}
		$link = $this->format( $row );
		if ( 'active' !== $link['state'] ) {
			return new WP_Error( 'yoursiteads_link_' . $link['state'], 'revoked' === $link['state'] ? __( 'This report link has been revoked.', 'yoursiteads' ) : __( 'This report link has expired.', 'yoursiteads' ), array( 'status' => 410 ) );
		}
		return $link;
	}

	/**
	 * Record a view.
	 *
	 * @param int $id ID.
	 */
	public function touch( int $id ): void {
		global $wpdb;
		$table = Tables::share_links();
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET views = views + 1, last_viewed_at = %s WHERE id = %d', $table, Clock::now(), $id ) );
	}

	/**
	 * Report date range for a link.
	 *
	 * @param array<string,mixed> $link Link.
	 * @return array{0:string,1:string}
	 */
	public static function range( array $link ): array {
		if ( ! empty( $link['date_from'] ) && ! empty( $link['date_to'] ) ) {
			return array( $link['date_from'], $link['date_to'] );
		}
		return array( Clock::date_offset( -( (int) $link['range_days'] - 1 ) ), Clock::today() );
	}

	/**
	 * Typed row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private function format( array $row ): array {
		$state = 'active';
		if ( ! empty( $row['revoked_at'] ) ) {
			$state = 'revoked';
		} elseif ( ! empty( $row['expires_at'] ) && Clock::to_ts( $row['expires_at'] ) <= Clock::local_ts() ) {
			$state = 'expired';
		}
		return array(
			'id'             => (int) $row['id'],
			'token_hint'     => (string) $row['token_hint'],
			'scope'          => (string) $row['scope'],
			'scope_id'       => (int) $row['scope_id'],
			'range_days'     => (int) $row['range_days'],
			'date_from'      => $row['date_from'] ?: null,
			'date_to'        => $row['date_to'] ?: null,
			'label'          => (string) $row['label'],
			'created_by'     => (int) $row['created_by'],
			'created_at'     => (string) $row['created_at'],
			'expires_at'     => $row['expires_at'] ?: null,
			'revoked_at'     => $row['revoked_at'] ?: null,
			'last_viewed_at' => $row['last_viewed_at'] ?: null,
			'views'          => (int) $row['views'],
			'state'          => $state,
		);
	}
}
