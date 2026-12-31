<?php
/**
 * Server-side SVG charts for HTML / print reports (work without JavaScript).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * SVG chart helpers.
 */
final class SvgChart {

	/**
	 * Impressions bars + clicks line.
	 *
	 * @param array<int,array<string,mixed>> $series   Series rows (period, impressions, clicks).
	 * @param string                         $interval day|week|month.
	 */
	public static function combo( array $series, string $interval = 'day' ): string {
		$w      = 760;
		$h      = 260;
		$left   = 48;
		$right  = 44;
		$top    = 14;
		$bottom = 36;
		$cw     = $w - $left - $right;
		$ch     = $h - $top - $bottom;
		$n      = max( 1, count( $series ) );
		$max_i  = PdfRenderer::nice( (float) max( 1, ...array_map( static fn ( $r ) => (int) $r['impressions'], $series ?: array( array( 'impressions' => 0 ) ) ) ) );
		$max_c  = PdfRenderer::nice( (float) max( 1, ...array_map( static fn ( $r ) => (int) $r['clicks'], $series ?: array( array( 'clicks' => 0 ) ) ) ) );
		$slot   = $cw / $n;
		$bar_w  = max( 1.5, $slot * 0.62 );

		$svg = sprintf( '<svg class="ywa-chart" viewBox="0 0 %d %d" role="img" aria-label="%s" xmlns="http://www.w3.org/2000/svg">', $w, $h, esc_attr__( 'Impressions and clicks over time', 'yourwordpressad' ) );
		for ( $g = 0; $g <= 4; $g++ ) {
			$y    = $top + $ch - $ch * $g / 4;
			$svg .= sprintf( '<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#e5e7eb"/>', $left, $y, $left + $cw, $y );
			$svg .= sprintf( '<text x="%d" y="%.1f" font-size="10" fill="#6b7280" text-anchor="end">%s</text>', $left - 6, $y + 3, esc_html( PdfRenderer::short( $max_i * $g / 4 ) ) );
			$svg .= sprintf( '<text x="%d" y="%.1f" font-size="10" fill="#b45309">%s</text>', $left + $cw + 6, $y + 3, esc_html( PdfRenderer::short( $max_c * $g / 4 ) ) );
		}
		$points = array();
		$step   = max( 1, (int) ceil( $n / 10 ) );
		foreach ( array_values( $series ) as $i => $r ) {
			$bh       = $ch * $r['impressions'] / $max_i;
			$x        = $left + $i * $slot + ( $slot - $bar_w ) / 2;
			$svg     .= sprintf( '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="#93c5fd"><title>%s: %s impressions, %s clicks</title></rect>', $x, $top + $ch - $bh, $bar_w, $bh, esc_html( $r['period'] ), esc_html( number_format_i18n( $r['impressions'] ) ), esc_html( number_format_i18n( $r['clicks'] ) ) );
			$cx       = $left + $i * $slot + $slot / 2;
			$points[] = sprintf( '%.1f,%.1f', $cx, $top + $ch - $ch * $r['clicks'] / $max_c );
			if ( 0 === $i % $step ) {
				$label = 'month' === $interval ? date_i18n( 'M Y', strtotime( $r['period'] . '-01' ) ) : date_i18n( 'M j', strtotime( $r['period'] ) );
				$svg  .= sprintf( '<text x="%.1f" y="%d" font-size="10" fill="#6b7280" text-anchor="middle">%s</text>', $cx, $h - 18, esc_html( $label ) );
			}
		}
		if ( count( $points ) > 1 ) {
			$svg .= '<polyline fill="none" stroke="#f59e0b" stroke-width="2" stroke-linejoin="round" points="' . esc_attr( implode( ' ', $points ) ) . '"/>';
		}
		$svg .= sprintf( '<rect x="%d" y="%d" width="9" height="9" fill="#93c5fd"/><text x="%d" y="%d" font-size="10" fill="#374151">%s</text>', $left, $h - 9, $left + 13, $h - 1, esc_html__( 'Impressions (left axis)', 'yourwordpressad' ) );
		$svg .= sprintf( '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#f59e0b" stroke-width="2"/><text x="%d" y="%d" font-size="10" fill="#374151">%s</text>', $left + 150, $h - 4, $left + 165, $h - 4, $left + 170, $h - 1, esc_html__( 'Clicks (right axis)', 'yourwordpressad' ) );
		return $svg . '</svg>';
	}
}
