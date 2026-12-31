<?php
/**
 * Gutenberg block: yourwordpressad/placement.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the dynamic block from build/block/block.json.
 */
class Block {

	public function __construct( private SlotRenderer $slots ) {}

	/**
	 * Register.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Register block type.
	 */
	public function register_block(): void {
		$dir = YWA_PATH . 'build/block';
		if ( ! file_exists( $dir . '/block.json' ) ) {
			return;
		}
		register_block_type(
			$dir,
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Render callback.
	 *
	 * @param array<string,mixed> $attributes Attributes.
	 */
	public function render( $attributes ): string {
		$attributes = (array) $attributes;
		$args       = array( 'class' => (string) ( $attributes['className'] ?? '' ) );
		if ( ! empty( $attributes['align'] ) && in_array( $attributes['align'], array( 'left', 'center', 'right' ), true ) ) {
			$args['align'] = $attributes['align'];
		}
		if ( ! empty( $attributes['adId'] ) ) {
			return $this->slots->ad( (int) $attributes['adId'], $args );
		}
		if ( ! empty( $attributes['placementId'] ) ) {
			return $this->slots->placement( (int) $attributes['placementId'], $args );
		}
		return '';
	}
}
