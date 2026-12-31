<?php
/**
 * Targeting rule sanitization and matching.
 *
 * Rule dimensions combine with AND. Content inclusion rules combine with OR
 * (the page must match at least one of them), and any content exclusion rule
 * that matches rejects the ad.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Targeting;

defined( 'ABSPATH' ) || exit;

/**
 * Targeting rules.
 */
final class TargetingRules {

	/**
	 * Default (match everything) rule set.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'devices'   => array(),
			'visitor'   => 'all',
			'include'   => self::empty_content(),
			'exclude'   => self::empty_content(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- "never show on" targeting rules, not a WP_Query argument.
			'days'      => array(),
			'hours'     => array(
				'from' => null,
				'to'   => null,
			),
			'countries' => array(
				'mode'  => 'off',
				'codes' => array(),
			),
		);
	}

	/**
	 * Empty content rule.
	 *
	 * @return array<string,mixed>
	 */
	private static function empty_content(): array {
		return array(
			'home'       => false,
			'post_ids'   => array(),
			'post_types' => array(),
			'categories' => array(),
			'tags'       => array(),
		);
	}

	/**
	 * Sanitize a rule set.
	 *
	 * @param array<string,mixed> $rules Raw rules.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $rules ): array {
		$out = self::defaults();

		$out['devices'] = array_values( array_intersect( DeviceDetector::DEVICES, (array) ( $rules['devices'] ?? array() ) ) );
		$visitor        = (string) ( $rules['visitor'] ?? 'all' );
		$out['visitor'] = in_array( $visitor, array( 'all', 'logged_in', 'logged_out' ), true ) ? $visitor : 'all';

		foreach ( array( 'include', 'exclude' ) as $group ) {
			$raw           = (array) ( $rules[ $group ] ?? array() );
			$out[ $group ] = array(
				'home'       => ! empty( $raw['home'] ) && rest_sanitize_boolean( $raw['home'] ),
				'post_ids'   => self::ids( $raw['post_ids'] ?? array() ),
				'post_types' => array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $raw['post_types'] ?? array() ) ) ) ) ),
				'categories' => self::ids( $raw['categories'] ?? array() ),
				'tags'       => self::ids( $raw['tags'] ?? array() ),
			);
		}

		$out['days'] = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) ( $rules['days'] ?? array() ) ),
					static fn ( $d ) => $d >= 0 && $d <= 6
				)
			)
		);
		sort( $out['days'] );

		$hours = (array) ( $rules['hours'] ?? array() );
		foreach ( array( 'from', 'to' ) as $k ) {
			$v                  = $hours[ $k ] ?? null;
			$out['hours'][ $k ] = ( null === $v || '' === $v ) ? null : max( 0, min( 23, (int) $v ) );
		}
		if ( null === $out['hours']['from'] || null === $out['hours']['to'] ) {
			$out['hours'] = array(
				'from' => null,
				'to'   => null,
			);
		}

		$countries                 = (array) ( $rules['countries'] ?? array() );
		$mode                      = (string) ( $countries['mode'] ?? 'off' );
		$out['countries']['mode']  = in_array( $mode, array( 'off', 'include', 'exclude' ), true ) ? $mode : 'off';
		$codes                     = is_string( $countries['codes'] ?? null ) ? explode( ',', $countries['codes'] ) : (array) ( $countries['codes'] ?? array() );
		$out['countries']['codes'] = array_values(
			array_unique(
				array_filter(
					array_map( static fn ( $c ) => strtoupper( trim( (string) $c ) ), $codes ),
					static fn ( $c ) => (bool) preg_match( '/^[A-Z]{2}$/', $c )
				)
			)
		);
		if ( ! $out['countries']['codes'] ) {
			$out['countries']['mode'] = 'off';
		}
		return $out;
	}

	/**
	 * Positive int list.
	 *
	 * @param mixed $value Value.
	 * @return int[]
	 */
	private static function ids( $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
	}

	/**
	 * Evaluate rules. Returns null when matched, or a machine-readable reason.
	 *
	 * @param array<string,mixed> $rules       Rules (sanitized).
	 * @param Context             $context     Context.
	 * @param bool                $geo_enabled Whether geo targeting is enabled in settings.
	 */
	public static function mismatch( array $rules, Context $context, bool $geo_enabled = true ): ?string {
		$rules = array_replace_recursive( self::defaults(), $rules );

		if ( $rules['devices'] && ! in_array( $context->device, $rules['devices'], true ) ) {
			return 'device';
		}
		if ( 'logged_in' === $rules['visitor'] && ! $context->logged_in ) {
			return 'visitor_logged_out';
		}
		if ( 'logged_out' === $rules['visitor'] && $context->logged_in ) {
			return 'visitor_logged_in';
		}
		if ( self::content_matches( $rules['exclude'], $context->page ) ) {
			return 'content_excluded';
		}
		if ( self::has_content_rules( $rules['include'] ) && ! self::content_matches( $rules['include'], $context->page ) ) {
			return 'content_not_included';
		}
		if ( $rules['days'] ) {
			$dow = (int) gmdate( 'w', $context->now );
			if ( ! in_array( $dow, $rules['days'], true ) ) {
				return 'day_of_week';
			}
		}
		if ( null !== $rules['hours']['from'] && null !== $rules['hours']['to'] ) {
			$hour = (int) gmdate( 'G', $context->now );
			$from = (int) $rules['hours']['from'];
			$to   = (int) $rules['hours']['to'];
			$in   = $from <= $to ? ( $hour >= $from && $hour <= $to ) : ( $hour >= $from || $hour <= $to );
			if ( ! $in ) {
				return 'hour_of_day';
			}
		}
		if ( 'off' !== $rules['countries']['mode'] && $rules['countries']['codes'] && $geo_enabled ) {
			if ( null === $context->country ) {
				return 'country_unknown';
			}
			$listed = in_array( $context->country, $rules['countries']['codes'], true );
			if ( 'include' === $rules['countries']['mode'] && ! $listed ) {
				return 'country_not_included';
			}
			if ( 'exclude' === $rules['countries']['mode'] && $listed ) {
				return 'country_excluded';
			}
		}

		/**
		 * Filters a targeting decision. Return a string reason to reject, or null to accept.
		 * Use this to add custom targeting dimensions stored in the rule set.
		 *
		 * @param string|null $reason  Current result (null = match).
		 * @param array       $rules   Rules.
		 * @param Context     $context Context.
		 */
		$reason = apply_filters( 'yoursiteads_targeting_match', null, $rules, $context );
		return is_string( $reason ) && '' !== $reason ? $reason : null;
	}

	/**
	 * Whether a rule set matches.
	 *
	 * @param array<string,mixed> $rules   Rules.
	 * @param Context             $context Context.
	 */
	public static function matches( array $rules, Context $context ): bool {
		return null === self::mismatch( $rules, $context );
	}

	/**
	 * Whether any content rule is set.
	 *
	 * @param array<string,mixed> $content Content rules.
	 */
	public static function has_content_rules( array $content ): bool {
		return ! empty( $content['home'] ) || ! empty( $content['post_ids'] ) || ! empty( $content['post_types'] ) || ! empty( $content['categories'] ) || ! empty( $content['tags'] );
	}

	/**
	 * Whether the page matches any of the content rules (OR).
	 *
	 * @param array<string,mixed> $content Content rules.
	 * @param array<string,mixed> $page    Page context.
	 */
	private static function content_matches( array $content, array $page ): bool {
		if ( ! empty( $content['home'] ) && ! empty( $page['is_home'] ) ) {
			return true;
		}
		if ( $page['post_id'] && in_array( (int) $page['post_id'], (array) $content['post_ids'], true ) ) {
			return true;
		}
		if ( '' !== $page['post_type'] && in_array( $page['post_type'], (array) $content['post_types'], true ) ) {
			return true;
		}
		$terms = array_merge( (array) $content['categories'], (array) $content['tags'] );
		if ( $terms && array_intersect( $terms, (array) $page['term_ids'] ) ) {
			return true;
		}
		return false;
	}
}
