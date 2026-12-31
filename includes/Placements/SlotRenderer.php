<?php
/**
 * Renders placement slots (client-side or server-side delivery).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

use YourWordpressAd\Delivery\DeliveryService;
use YourWordpressAd\Frontend\Assets;
use YourWordpressAd\Settings\Settings;
use YourWordpressAd\Targeting\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Slot renderer.
 */
class SlotRenderer {

	/**
	 * Ads already rendered server-side in this request.
	 *
	 * @var int[]
	 */
	private array $rendered_ads = array();

	/**
	 * Memoized page context.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $page = null;

	public function __construct(
		private DeliveryService $delivery,
		private PlacementRepository $placements,
		private Assets $assets,
		private Settings $settings
	) {}

	/**
	 * Whether slots should render on this request.
	 */
	public static function can_render(): bool {
		$can = ! is_admin() && ! is_feed() && ! is_embed() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! wp_doing_ajax() && ! is_robots();
		// AMP pages do not allow custom JavaScript, so client-side slots cannot work there.
		if ( $can && function_exists( 'amp_is_request' ) && amp_is_request() ) {
			$can = false;
		}
		/**
		 * Filters whether ad slots render for this request.
		 *
		 * @param bool $can Whether to render.
		 */
		return (bool) apply_filters( 'ywa_can_render', $can );
	}

	/**
	 * Page context for the current request.
	 *
	 * @return array<string,mixed>
	 */
	private function page(): array {
		if ( null === $this->page ) {
			$this->page = Context::current_page();
		}
		return $this->page;
	}

	/**
	 * Reset per-request state (tests).
	 */
	public function reset(): void {
		$this->rendered_ads = array();
		$this->page         = null;
	}

	/**
	 * Render a placement by ID, slug or row.
	 *
	 * @param int|string|array<string,mixed> $placement Placement reference.
	 * @param array<string,mixed>            $args      class, align.
	 */
	public function placement( $placement, array $args = array() ): string {
		if ( ! is_array( $placement ) ) {
			$placement = $this->placements->resolve( $placement );
		}
		if ( ! $placement || 'active' !== $placement['status'] ) {
			return '';
		}
		$align   = $args['align'] ?? $placement['alignment'];
		$classes = array( 'ywa-slot', 'ywa-slot--' . sanitize_html_class( $placement['location'] ), 'ywa-align-' . sanitize_html_class( $align ) );
		if ( ! empty( $placement['settings']['css_class'] ) ) {
			$classes[] = $placement['settings']['css_class'];
		}
		if ( ! empty( $args['class'] ) ) {
			$classes[] = implode( ' ', array_map( 'sanitize_html_class', explode( ' ', (string) $args['class'] ) ) );
		}
		return $this->slot( $placement, array( 'placement' => (int) $placement['id'] ), $classes );
	}

	/**
	 * Render a single ad directly (no placement).
	 *
	 * @param int                 $ad_id Ad ID.
	 * @param array<string,mixed> $args  class, align.
	 */
	public function ad( int $ad_id, array $args = array() ): string {
		if ( $ad_id <= 0 ) {
			return '';
		}
		$classes = array( 'ywa-slot', 'ywa-slot--direct', 'ywa-align-' . sanitize_html_class( $args['align'] ?? 'none' ) );
		if ( ! empty( $args['class'] ) ) {
			$classes[] = implode( ' ', array_map( 'sanitize_html_class', explode( ' ', (string) $args['class'] ) ) );
		}
		return $this->slot( DeliveryService::direct_placement( $ad_id ), array( 'ad' => $ad_id ), $classes );
	}

	/**
	 * Output the slot.
	 *
	 * @param array<string,mixed> $placement Placement.
	 * @param array<string,int>   $ref       placement => id or ad => id.
	 * @param string[]            $classes   Classes.
	 */
	private function slot( array $placement, array $ref, array $classes ): string {
		if ( ! self::can_render() ) {
			return '';
		}
		$this->assets->enqueue();
		$page  = $this->page();
		$attrs = '';
		foreach ( $ref as $k => $v ) {
			$attrs .= sprintf( ' data-ywa-%s="%d"', esc_attr( $k ), (int) $v );
		}

		if ( 'server' === $this->settings->get( 'delivery_mode' ) ) {
			$context = $this->delivery->visitor_context( $page )->with_excluded( $this->rendered_ads );
			$result  = $this->delivery->fill( $placement, $context );
			if ( ! $result['ads'] ) {
				return '';
			}
			$this->rendered_ads = array_merge( $this->rendered_ads, $result['ads'] );
			$classes[]          = 'ywa-slot--filled';
			return sprintf( '<div class="%s"%s data-ywa-mode="server">%s</div>', esc_attr( implode( ' ', $classes ) ), $attrs, $result['html'] );
		}

		return sprintf(
			'<div class="%s"%s data-ywa-ctx="%s"></div>',
			esc_attr( implode( ' ', $classes ) ),
			$attrs,
			esc_attr( (string) wp_json_encode( $page ) )
		);
	}
}
