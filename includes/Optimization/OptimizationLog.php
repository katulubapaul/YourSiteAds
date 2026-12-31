<?php
/**
 * Applies and reverts optimization actions with a full audit trail.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Optimization;

use WP_Error;
use YourWordpressAd\Ads\AdRepository;
use YourWordpressAd\Core\Clock;
use YourWordpressAd\Database\Tables;
use YourWordpressAd\Placements\PlacementRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Optimization log.
 */
class OptimizationLog {

	public function __construct(
		private Optimizer $optimizer,
		private AdRepository $ads,
		private PlacementRepository $placements
	) {}

	/**
	 * Apply a recommendation by ID (recomputed server-side; client values are not trusted).
	 *
	 * @param string $recommendation_id Recommendation ID.
	 * @param bool   $automatic         Applied by the automatic optimizer.
	 * @return array<string,mixed>|WP_Error Log entry.
	 */
	public function apply( string $recommendation_id, bool $automatic = false ) {
		foreach ( $this->optimizer->recommendations() as $rec ) {
			if ( $rec['id'] === $recommendation_id && $rec['action'] ) {
				return $this->execute( $rec, $automatic );
			}
		}
		return new WP_Error( 'ywa_recommendation_gone', __( 'This recommendation is no longer valid. Refresh the list.', 'yourwordpressad' ), array( 'status' => 409 ) );
	}

	/**
	 * Apply all automatic recommendations (daily cron when enabled).
	 * Each placement/ad pair is changed at most once per 7 days.
	 *
	 * @return int Number of changes.
	 */
	public function auto_apply(): int {
		global $wpdb;
		$table = Tables::opt_log();
		$since = gmdate( 'Y-m-d H:i:s', Clock::local_ts() - 7 * DAY_IN_SECONDS );
		$n     = 0;
		foreach ( $this->optimizer->recommendations() as $rec ) {
			if ( ! $rec['auto'] || 'weight_override' !== ( $rec['action']['kind'] ?? '' ) ) {
				continue;
			}
			$recent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ad_id = %d AND placement_id = %d AND created_at >= %s AND reverted_at IS NULL", $rec['action']['ad_id'], $rec['action']['placement_id'], $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $recent ) {
				continue;
			}
			if ( ! is_wp_error( $this->execute( $rec, true ) ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Execute an action and log it.
	 *
	 * @param array<string,mixed> $rec       Recommendation.
	 * @param bool                $automatic Automatic.
	 * @return array<string,mixed>|WP_Error
	 */
	private function execute( array $rec, bool $automatic ) {
		global $wpdb;
		$action = $rec['action'];
		switch ( $action['kind'] ) {
			case 'weight_override':
				$this->placements->set_override( (int) $action['placement_id'], (int) $action['ad_id'], (int) $action['to'] );
				$field = 'weight_override';
				break;
			case 'ad_status':
				$this->ads->update( (int) $action['ad_id'], array( 'status' => (string) $action['to'] ) );
				$field = 'status';
				break;
			case 'placement_strategy':
				$this->placements->update( (int) $action['placement_id'], array( 'strategy' => (string) $action['to'] ) );
				$field = 'strategy';
				break;
			default:
				return new WP_Error( 'ywa_unknown_action', __( 'Unknown optimization action.', 'yourwordpressad' ), array( 'status' => 400 ) );
		}

		$wpdb->insert(
			Tables::opt_log(),
			array(
				'ad_id'        => (int) ( $action['ad_id'] ?? 0 ),
				'placement_id' => (int) ( $action['placement_id'] ?? 0 ),
				'field'        => $field,
				'old_value'    => (string) $action['from'],
				'new_value'    => (string) $action['to'],
				'reason'       => $rec['title'] . ' — ' . $rec['message'],
				'rule'         => $rec['type'],
				'applied_by'   => get_current_user_id(),
				'is_automatic' => $automatic ? 1 : 0,
				'created_at'   => Clock::now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		$entry = $this->find( (int) $wpdb->insert_id );
		do_action( 'ywa_optimization_applied', $entry );
		return $entry;
	}

	/**
	 * Revert a log entry, if the value was not changed since.
	 *
	 * @param int $id Log ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function revert( int $id ) {
		global $wpdb;
		$entry = $this->find( $id );
		if ( ! $entry ) {
			return new WP_Error( 'ywa_not_found', __( 'Log entry not found.', 'yourwordpressad' ), array( 'status' => 404 ) );
		}
		if ( $entry['reverted_at'] ) {
			return new WP_Error( 'ywa_already_reverted', __( 'This change was already reverted.', 'yourwordpressad' ), array( 'status' => 409 ) );
		}
		$current = $this->current_value( $entry );
		if ( null === $current || (string) $current !== $entry['new_value'] ) {
			return new WP_Error( 'ywa_changed_since', __( 'The value was changed after this optimization, so it cannot be reverted automatically.', 'yourwordpressad' ), array( 'status' => 409 ) );
		}
		switch ( $entry['field'] ) {
			case 'weight_override':
				$ad       = $this->ads->find( $entry['ad_id'] );
				$old      = (int) $entry['old_value'];
				$override = $ad && (int) $ad['weight'] === $old ? null : $old;
				$this->placements->set_override( $entry['placement_id'], $entry['ad_id'], $override );
				break;
			case 'status':
				$this->ads->update( $entry['ad_id'], array( 'status' => $entry['old_value'] ) );
				break;
			case 'strategy':
				$this->placements->update( $entry['placement_id'], array( 'strategy' => $entry['old_value'] ) );
				break;
		}
		$wpdb->update(
			Tables::opt_log(),
			array(
				'reverted_at' => Clock::now(),
				'reverted_by' => get_current_user_id(),
			),
			array( 'id' => $id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		$entry = $this->find( $id );
		do_action( 'ywa_optimization_applied', $entry );
		return $entry;
	}

	/**
	 * Current value of the field touched by an entry.
	 *
	 * @param array<string,mixed> $entry Entry.
	 */
	private function current_value( array $entry ): ?string {
		switch ( $entry['field'] ) {
			case 'weight_override':
				$pool = $this->placements->pool( $entry['placement_id'] );
				if ( ! array_key_exists( $entry['ad_id'], $pool ) ) {
					return null;
				}
				if ( null === $pool[ $entry['ad_id'] ] ) {
					$ad = $this->ads->find( $entry['ad_id'] );
					return $ad ? (string) $ad['weight'] : null;
				}
				return (string) $pool[ $entry['ad_id'] ];
			case 'status':
				$ad = $this->ads->find( $entry['ad_id'] );
				return $ad ? $ad['status'] : null;
			case 'strategy':
				$p = $this->placements->find( $entry['placement_id'] );
				return $p ? $p['strategy'] : null;
		}
		return null;
	}

	/**
	 * Find an entry.
	 *
	 * @param int $id ID.
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = Tables::opt_log();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? self::format( $row ) : null;
	}

	/**
	 * Recent entries.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public function recent( int $limit = 50 ): array {
		global $wpdb;
		$table = Tables::opt_log();
		$ads   = Tables::ads();
		$pl    = Tables::placements();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT l.*, a.title AS ad_title, p.name AS placement_name FROM {$table} l LEFT JOIN {$ads} a ON a.id = l.ad_id LEFT JOIN {$pl} p ON p.id = l.placement_id ORDER BY l.id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( array( self::class, 'format' ), (array) $rows );
	}

	/**
	 * Typed entry.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private static function format( array $row ): array {
		$user = (int) $row['applied_by'] ? get_userdata( (int) $row['applied_by'] ) : null;
		return array(
			'id'              => (int) $row['id'],
			'ad_id'           => (int) $row['ad_id'],
			'placement_id'    => (int) $row['placement_id'],
			'ad_title'        => (string) ( $row['ad_title'] ?? '' ),
			'placement_name'  => (string) ( $row['placement_name'] ?? '' ),
			'field'           => (string) $row['field'],
			'old_value'       => (string) $row['old_value'],
			'new_value'       => (string) $row['new_value'],
			'reason'          => (string) $row['reason'],
			'rule'            => (string) $row['rule'],
			'applied_by'      => (int) $row['applied_by'],
			'applied_by_name' => $user ? $user->display_name : ( (int) $row['is_automatic'] ? __( 'Automatic optimizer', 'yourwordpressad' ) : '' ),
			'is_automatic'    => (bool) (int) $row['is_automatic'],
			'created_at'      => (string) $row['created_at'],
			'reverted_at'     => $row['reverted_at'] ?: null,
		);
	}
}
