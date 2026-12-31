<?php
/**
 * Advertisement markup.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Ads;

use YourSiteAds\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a single ad. When no token is given the ad renders in preview mode:
 * links go straight to the destination and nothing is tracked.
 */
class AdRenderer {

	/**
	 * Force admin-ajax click URLs for the current request (set by the AJAX fallback).
	 *
	 * @var bool
	 */
	private static bool $ajax_clicks = false;

	public function __construct( private Settings $settings ) {}

	/**
	 * Use admin-ajax click URLs for the rest of this request.
	 *
	 * @param bool $on On.
	 */
	public static function use_ajax_clicks( bool $on ): void {
		self::$ajax_clicks = $on;
	}

	/**
	 * Tracking click URL for a token.
	 *
	 * @param string $token Token.
	 * @param bool   $ajax  Use admin-ajax.php instead of the REST API.
	 */
	public static function click_url( string $token, bool $ajax = false ): string {
		if ( $ajax || self::$ajax_clicks ) {
			return add_query_arg( 't', rawurlencode( $token ), \YourSiteAds\Frontend\AjaxEndpoints::url( \YourSiteAds\Frontend\AjaxEndpoints::CLICK ) );
		}
		return rest_url( 'yoursiteads/v1/click/' . rawurlencode( $token ) );
	}

	/**
	 * Render an ad.
	 *
	 * @param array<string,mixed> $ad    Ad row.
	 * @param string|null         $token Tracking token, or null for preview.
	 */
	public function render( array $ad, ?string $token = null ): string {
		$href   = $token ? self::click_url( $token, 'ajax' === $this->settings->get( 'endpoint' ) ) : (string) $ad['destination_url'];
		$target = ! empty( $ad['open_new_tab'] ) ? ' target="_blank"' : '';
		$rel    = ' rel="sponsored noopener' . ( $target ? ' noreferrer' : '' ) . '"';
		$style  = '';
		if ( 'responsive' !== $ad['type'] && (int) $ad['width'] > 0 ) {
			$style = sprintf( ' style="max-width:%dpx"', (int) $ad['width'] );
		}

		switch ( $ad['type'] ) {
			case 'image':
				$inner = sprintf(
					'<a class="ysa-ad__link" href="%1$s"%2$s%3$s><img class="ysa-ad__img" src="%4$s" alt="%5$s"%6$s loading="lazy" decoding="async"></a>',
					esc_url( $href ),
					$target,
					$rel,
					esc_url( $ad['image_url'] ),
					esc_attr( '' !== $ad['alt_text'] ? $ad['alt_text'] : $ad['title'] ),
					$this->dimensions( $ad )
				);
				break;

			case 'responsive':
				$sources = '';
				$mobile  = (int) $this->settings->get( 'mobile_breakpoint' ) - 1;
				$tablet  = (int) $this->settings->get( 'tablet_breakpoint' ) - 1;
				if ( '' !== $ad['image_mobile_url'] ) {
					$sources .= sprintf( '<source media="(max-width: %dpx)" srcset="%s">', $mobile, esc_url( $ad['image_mobile_url'] ) );
				}
				if ( '' !== $ad['image_tablet_url'] ) {
					$sources .= sprintf( '<source media="(max-width: %dpx)" srcset="%s">', $tablet, esc_url( $ad['image_tablet_url'] ) );
				}
				$inner = sprintf(
					'<a class="ysa-ad__link" href="%1$s"%2$s%3$s><picture>%4$s<img class="ysa-ad__img" src="%5$s" alt="%6$s" loading="lazy" decoding="async"></picture></a>',
					esc_url( $href ),
					$target,
					$rel,
					$sources,
					esc_url( $ad['image_url'] ),
					esc_attr( '' !== $ad['alt_text'] ? $ad['alt_text'] : $ad['title'] )
				);
				break;

			case 'text':
				$display = '' !== $ad['display_url'] ? $ad['display_url'] : (string) wp_parse_url( (string) $ad['destination_url'], PHP_URL_HOST );
				$inner   = sprintf(
					'<a class="ysa-ad__text" href="%1$s"%2$s%3$s><span class="ysa-ad__headline">%4$s</span>%5$s%6$s%7$s</a>',
					esc_url( $href ),
					$target,
					$rel,
					esc_html( $ad['headline'] ),
					'' !== $ad['body'] ? '<span class="ysa-ad__body">' . esc_html( $ad['body'] ) . '</span>' : '',
					'' !== $display ? '<span class="ysa-ad__url">' . esc_html( $display ) . '</span>' : '',
					'' !== $ad['cta_text'] ? '<span class="ysa-ad__cta">' . esc_html( $ad['cta_text'] ) . '</span>' : ''
				);
				break;

			case 'html':
				// HTML creatives are stored either unfiltered (authored by users with unfiltered_html) or kses-filtered.
				$inner = '<div class="ysa-ad__html">' . str_replace( array( '{{click_url}}', '%%CLICK_URL%%' ), esc_url( $href ), (string) $ad['html'] ) . '</div>';
				break;

			default:
				/**
				 * Render a custom ad type registered via `yoursiteads_ad_types`.
				 *
				 * @param string      $html  Markup.
				 * @param array       $ad    Ad.
				 * @param string      $href  Click URL.
				 * @param string|null $token Token.
				 */
				$inner = (string) apply_filters( 'yoursiteads_render_ad_type_' . sanitize_key( $ad['type'] ), '', $ad, $href, $token );
		}

		$html = sprintf(
			'<div class="ysa-ad ysa-ad--%1$s" data-ysa-ad="%2$d"%3$s%4$s>%5$s</div>',
			esc_attr( sanitize_html_class( $ad['type'] ) ),
			(int) $ad['id'],
			$token ? ' data-ysa-token="' . esc_attr( $token ) . '"' : '',
			$style,
			$inner
		);

		/**
		 * Filters the final markup of an ad.
		 *
		 * @param string      $html  Markup.
		 * @param array       $ad    Ad.
		 * @param string|null $token Token (null in preview).
		 */
		return (string) apply_filters( 'yoursiteads_render_ad', $html, $ad, $token );
	}

	/**
	 * Width/height attributes.
	 *
	 * @param array<string,mixed> $ad Ad.
	 */
	private function dimensions( array $ad ): string {
		$out = '';
		if ( (int) $ad['width'] > 0 ) {
			$out .= sprintf( ' width="%d"', (int) $ad['width'] );
		}
		if ( (int) $ad['height'] > 0 ) {
			$out .= sprintf( ' height="%d"', (int) $ad['height'] );
		}
		return $out;
	}

	/**
	 * Label markup.
	 */
	public function label(): string {
		if ( ! $this->settings->bool( 'show_label' ) ) {
			return '';
		}
		$text = (string) $this->settings->get( 'label_text' );
		return '' === $text ? '' : '<div class="ysa-label">' . esc_html( $text ) . '</div>';
	}
}
