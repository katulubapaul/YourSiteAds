<?php
/**
 * Custom capabilities.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Capability names and role setup.
 */
final class Capabilities {

	/**
	 * Create/edit/delete ads, campaigns, advertisers, placements and settings.
	 */
	public const MANAGE = 'ywa_manage_ads';

	/**
	 * View analytics and reports, create share links.
	 */
	public const REPORTS = 'ywa_view_reports';

	/**
	 * Grant capabilities to administrators.
	 */
	public static function grant(): void {
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::MANAGE );
			$role->add_cap( self::REPORTS );
		}
		/**
		 * Fires after default capabilities are granted, to grant them to other roles.
		 */
		do_action( 'ywa_grant_capabilities' );
	}

	/**
	 * Remove capabilities from all roles.
	 */
	public static function revoke(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( self::MANAGE );
			$role->remove_cap( self::REPORTS );
		}
	}

	/**
	 * Users who can manage ads may always view reports.
	 *
	 * @param array<string,bool> $allcaps All caps.
	 * @return array<string,bool>
	 */
	public static function map_caps( array $allcaps ): array {
		if ( ! empty( $allcaps[ self::MANAGE ] ) ) {
			$allcaps[ self::REPORTS ] = true;
		}
		return $allcaps;
	}
}
