<?php
/**
 * Plugin settings.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Typed access to the `yoursiteads_settings` option.
 */
final class Settings {

	public const OPTION = 'yoursiteads_settings';

	/**
	 * Cached values.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $values = null;

	/**
	 * Default values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'delivery_mode'            => 'client',
			'endpoint'                 => 'rest',
			'default_strategy'         => 'weighted',
			'pacing'                   => true,
			'show_label'               => true,
			'label_text'               => __( 'Advertisement', 'yoursiteads' ),
			'tablet_breakpoint'        => 1024,
			'mobile_breakpoint'        => 768,
			'viewable_impressions'     => true,
			'dedupe_window'            => 30,
			'impression_rate_limit'    => 120,
			'click_rate_limit'         => 20,
			'bot_filtering'            => true,
			'exclude_managers'         => true,
			'respect_dnt'              => false,
			'frequency_capping'        => true,
			'geo_targeting'            => false,
			'raw_retention_days'       => 90,
			'stats_retention_days'     => 0,
			'share_link_days'          => 30,
			'optimization_auto'        => false,
			'optimization_min_impr'    => 500,
			'optimization_step'        => 25,
			'optimization_exploration' => 10,
			'ip_header'                => 'REMOTE_ADDR',
			'content_post_types'       => array( 'post', 'page' ),
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Allowed enum values.
	 *
	 * @return array<string,string[]>
	 */
	public static function enums(): array {
		return array(
			'delivery_mode'    => array( 'client', 'server' ),
			'endpoint'         => array( 'rest', 'ajax' ),
			'default_strategy' => array( 'priority', 'weighted', 'even', 'random', 'performance' ),
			'ip_header'        => array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_TRUE_CLIENT_IP' ),
		);
	}

	/**
	 * Integer ranges.
	 *
	 * @return array<string,int[]>
	 */
	public static function ranges(): array {
		return array(
			'tablet_breakpoint'        => array( 320, 4000 ),
			'mobile_breakpoint'        => array( 240, 4000 ),
			'dedupe_window'            => array( 0, 86400 ),
			'impression_rate_limit'    => array( 1, 100000 ),
			'click_rate_limit'         => array( 1, 10000 ),
			'raw_retention_days'       => array( 1, 3650 ),
			'stats_retention_days'     => array( 0, 36500 ),
			'share_link_days'          => array( 1, 3650 ),
			'optimization_min_impr'    => array( 50, 10000000 ),
			'optimization_step'        => array( 1, 100 ),
			'optimization_exploration' => array( 0, 50 ),
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if ( null === $this->values ) {
			$stored       = get_option( self::OPTION, array() );
			$this->values = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->values;
	}

	/**
	 * Get a value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( string $key ) {
		$all = $this->all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Get an integer value.
	 *
	 * @param string $key Key.
	 */
	public function int( string $key ): int {
		return (int) $this->get( $key );
	}

	/**
	 * Get a boolean value.
	 *
	 * @param string $key Key.
	 */
	public function bool( string $key ): bool {
		return (bool) $this->get( $key );
	}

	/**
	 * Sanitize and persist a partial update.
	 *
	 * @param array<string,mixed> $input Raw values.
	 * @return array<string,mixed> Saved settings.
	 */
	public function update( array $input ): array {
		$clean = $this->sanitize( $input, $this->all() );
		update_option( self::OPTION, $clean, true );
		$this->values = null;
		do_action( 'yoursiteads_settings_updated', $clean );
		return $this->all();
	}

	/**
	 * Reset cached values (for tests and option changes).
	 */
	public function flush(): void {
		$this->values = null;
	}

	/**
	 * Sanitize input against defaults.
	 *
	 * @param array<string,mixed> $input   Raw values.
	 * @param array<string,mixed> $current Current values.
	 * @return array<string,mixed>
	 */
	public function sanitize( array $input, array $current ): array {
		$defaults = self::defaults();
		$enums    = self::enums();
		$ranges   = self::ranges();
		$out      = array_merge( $defaults, $current );

		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			$default = $defaults[ $key ];
			if ( isset( $enums[ $key ] ) ) {
				$value = is_string( $value ) ? $value : '';
				if ( in_array( $value, $enums[ $key ], true ) ) {
					$out[ $key ] = $value;
				}
			} elseif ( is_bool( $default ) ) {
				$out[ $key ] = rest_sanitize_boolean( $value );
			} elseif ( is_int( $default ) ) {
				[ $min, $max ] = $ranges[ $key ] ?? array( PHP_INT_MIN, PHP_INT_MAX );
				$out[ $key ]   = max( $min, min( $max, (int) $value ) );
			} elseif ( is_array( $default ) ) {
				$out[ $key ] = array_values( array_filter( array_map( 'sanitize_key', (array) $value ) ) );
			} else {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		if ( $out['mobile_breakpoint'] >= $out['tablet_breakpoint'] ) {
			$out['mobile_breakpoint'] = max( 240, $out['tablet_breakpoint'] - 1 );
		}
		return $out;
	}
}
