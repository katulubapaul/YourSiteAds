<?php
/**
 * Classic widget that displays a placement.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

use WP_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Placement widget.
 */
class Widget extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'ywa_placement',
			__( 'YourWordpressAd Placement', 'yourwordpressad' ),
			array(
				'description'                 => __( 'Displays advertisements from a YourWordpressAd placement.', 'yourwordpressad' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array<string,mixed> $args     Sidebar args.
	 * @param array<string,mixed> $instance Settings.
	 */
	public function widget( $args, $instance ): void {
		$placement = absint( $instance['placement'] ?? 0 );
		if ( ! $placement || ! function_exists( 'ywa' ) ) {
			return;
		}
		$html = ywa()->slots()->placement( $placement );
		if ( '' === $html ) {
			return;
		}
		echo $args['before_widget'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! empty( $instance['title'] ) ) {
			echo ( $args['before_title'] ?? '' ) . esc_html( apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ) ) . ( $args['after_title'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $args['after_widget'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Settings form.
	 *
	 * @param array<string,mixed> $instance Settings.
	 */
	public function form( $instance ): string {
		$title      = (string) ( $instance['title'] ?? '' );
		$selected   = absint( $instance['placement'] ?? 0 );
		$placements = function_exists( 'ywa' ) ? ywa()->placement_repository()->query(
			array(
				'per_page' => 0,
				'orderby'  => 'name',
				'order'    => 'ASC',
			)
		)['items'] : array();
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title (optional):', 'yourwordpressad' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'placement' ) ); ?>"><?php esc_html_e( 'Placement:', 'yourwordpressad' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'placement' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'placement' ) ); ?>">
				<option value="0"><?php esc_html_e( '— Select —', 'yourwordpressad' ); ?></option>
				<?php foreach ( $placements as $p ) : ?>
					<option value="<?php echo esc_attr( (string) $p['id'] ); ?>" <?php selected( $selected, $p['id'] ); ?>><?php echo esc_html( $p['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php if ( ! $placements ) : ?>
			<p><?php esc_html_e( 'No placements yet. Create one under YourWordpressAd → Placements (choose the "Manual" location).', 'yourwordpressad' ); ?></p>
		<?php endif; ?>
		<?php
		return '';
	}

	/**
	 * Save.
	 *
	 * @param array<string,mixed> $new_instance New.
	 * @param array<string,mixed> $old_instance Old.
	 * @return array<string,mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		return array(
			'title'     => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
			'placement' => absint( $new_instance['placement'] ?? 0 ),
		);
	}
}
