<?php
/**
 * [yourwordpressad] shortcode.
 *
 * Usage:
 *   [yourwordpressad placement="sidebar-banner"]
 *   [yourwordpressad placement="12" align="left" class="my-ad"]
 *   [yourwordpressad ad="34"]
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode handler.
 */
class Shortcode {

	public const TAG = 'yourwordpressad';

	public function __construct( private SlotRenderer $slots ) {}

	/**
	 * Register.
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Render.
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'placement' => '',
				'ad'        => '',
				'align'     => '',
				'class'     => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);
		$args = array( 'class' => sanitize_text_field( $atts['class'] ) );
		if ( in_array( $atts['align'], array( 'left', 'center', 'right', 'none' ), true ) ) {
			$args['align'] = $atts['align'];
		}
		if ( '' !== $atts['ad'] ) {
			return $this->slots->ad( absint( $atts['ad'] ), $args );
		}
		if ( '' !== $atts['placement'] ) {
			return $this->slots->placement( sanitize_text_field( $atts['placement'] ), $args );
		}
		return '';
	}
}
