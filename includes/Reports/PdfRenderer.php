<?php
/**
 * Branded PDF report.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Reports;

use YourSiteAds\Reports\Pdf\PdfDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Renders report data into a PDF.
 */
class PdfRenderer {

	public const BRAND   = '#1d4ed8';
	public const ACCENT  = '#f59e0b';
	public const DARK    = '#111827';
	public const MUTED   = '#6b7280';
	public const BORDER  = '#e5e7eb';
	public const SURFACE = '#f8fafc';
	public const GOOD    = '#047857';
	public const BAD     = '#b91c1c';

	private const MARGIN = 40;

	private PdfDocument $pdf;
	private float $y = 0;

	/**
	 * Render.
	 *
	 * @param array<string,mixed> $data Report data.
	 */
	public function render( array $data ): string {
		/* translators: %s: report subject. */
		$this->pdf = new PdfDocument( sprintf( __( 'Performance report: %s', 'yoursiteads' ), $data['title'] ) );
		$this->pdf->add_page();
		$this->header( $data );
		$this->details( $data );
		$this->kpis( $data );
		$this->chart( $data );
		$this->breakdowns( $data );
		if ( ! empty( $data['ads'] ) ) {
			$this->table(
				__( 'Advertisements', 'yoursiteads' ),
				array( __( 'Advertisement', 'yoursiteads' ), __( 'Impressions', 'yoursiteads' ), __( 'Unique', 'yoursiteads' ), __( 'Clicks', 'yoursiteads' ), __( 'CTR', 'yoursiteads' ) ),
				array_map( static fn ( $r ) => array( $r['title'], number_format_i18n( $r['impressions'] ), number_format_i18n( $r['unique_impressions'] ), number_format_i18n( $r['clicks'] ), number_format_i18n( $r['ctr'], 2 ) . '%' ), $data['ads'] )
			);
		}
		$this->table(
			__( 'Daily performance', 'yoursiteads' ),
			array( __( 'Date', 'yoursiteads' ), __( 'Impressions', 'yoursiteads' ), __( 'Unique', 'yoursiteads' ), __( 'Clicks', 'yoursiteads' ), __( 'CTR', 'yoursiteads' ) ),
			array_map( static fn ( $r ) => array( mysql2date( get_option( 'date_format', 'Y-m-d' ), $r['period'] ), number_format_i18n( $r['impressions'] ), number_format_i18n( $r['unique_impressions'] ), number_format_i18n( $r['clicks'] ), number_format_i18n( $r['ctr'], 2 ) . '%' ), array_reverse( $data['daily'] ) )
		);
		$this->footers( $data );
		return $this->pdf->output();
	}

	/**
	 * Ensure vertical space, adding a page if needed.
	 *
	 * @param float $needed Points.
	 */
	private function space( float $needed ): void {
		if ( $this->y + $needed > PdfDocument::A4_HEIGHT - 60 ) {
			$this->pdf->add_page();
			$this->y = 50;
		}
	}

	/**
	 * Header band.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private function header( array $data ): void {
		$w = PdfDocument::A4_WIDTH;
		$this->pdf->rect( 0, 0, $w, 92, self::BRAND );
		$this->logo( self::MARGIN, 24, 34 );
		$this->pdf->text(
			self::MARGIN + 48,
			40,
			'YourSiteAds',
			16,
			array(
				'bold'  => true,
				'color' => '#ffffff',
			)
		);
		$this->pdf->text( self::MARGIN + 48, 56, __( 'Your Website. Your Advertisements. Your Analytics.', 'yoursiteads' ), 8.5, array( 'color' => '#dbeafe' ) );
		$this->pdf->text(
			$w - self::MARGIN,
			40,
			__( 'Performance report', 'yoursiteads' ),
			12,
			array(
				'bold'  => true,
				'color' => '#ffffff',
				'align' => 'right',
			)
		);
		$this->pdf->text(
			$w - self::MARGIN,
			56,
			$this->range_label( $data['period']['from'], $data['period']['to'] ),
			9,
			array(
				'color' => '#dbeafe',
				'align' => 'right',
			)
		);
		$this->pdf->text(
			$w - self::MARGIN,
			70,
			(string) $data['site'],
			8.5,
			array(
				'color' => '#dbeafe',
				'align' => 'right',
			)
		);

		$scope_labels = array(
			'ad'         => __( 'Advertisement', 'yoursiteads' ),
			'campaign'   => __( 'Campaign', 'yoursiteads' ),
			'advertiser' => __( 'Advertiser', 'yoursiteads' ),
		);
		$this->pdf->text(
			self::MARGIN,
			122,
			strtoupper( $scope_labels[ $data['scope'] ] ?? '' ),
			8,
			array(
				'bold'  => true,
				'color' => self::MUTED,
			)
		);
		$this->pdf->text(
			self::MARGIN,
			142,
			$this->pdf->fit( (string) $data['title'], $w - 2 * self::MARGIN, 18, true ),
			18,
			array(
				'bold'  => true,
				'color' => self::DARK,
			)
		);
		$this->y = 158;
	}

	/**
	 * Draw the YourSiteAds icon (vector, mirrors assets/images/icon.svg).
	 *
	 * @param float $x    Left.
	 * @param float $y    Top.
	 * @param float $size Size in points.
	 */
	private function logo( float $x, float $y, float $size ): void {
		$s = $size / 64;
		$r = function ( float $rx, float $ry, float $rw, float $rh, float $rad, string $c ) use ( $x, $y, $s ): void {
			$this->pdf->round_rect( $x + $rx * $s, $y + $ry * $s, $rw * $s, $rh * $s, $rad * $s, $c );
		};
		$this->pdf->round_rect( $x - 2, $y - 2, $size + 4, $size + 4, 16 * $s, '#ffffff' );
		$r( 0, 0, 64, 64, 14, '#2563eb' );
		$r( 9, 14, 46, 37, 5, '#ffffff' );
		$r( 9, 14, 46, 8, 5, '#dbeafe' );
		$r( 9, 19, 46, 3, 0, '#dbeafe' );
		foreach ( array( 14.5, 19.5, 24.5 ) as $cx ) {
			$this->pdf->dot( $x + $cx * $s, $y + 18 * $s, 1.7 * $s, '#2563eb' );
		}
		$r( 16, 37, 6, 9, 1.5, '#1d4ed8' );
		$r( 25, 32, 6, 14, 1.5, '#1d4ed8' );
		$r( 34, 27, 6, 19, 1.5, '#1d4ed8' );
		$this->pdf->dot( $x + 47 * $s, $y + 31 * $s, 5 * $s, '#f59e0b' );
	}

	/**
	 * Details grid.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private function details( array $data ): void {
		$details = (array) $data['details'];
		$details[ __( 'Reporting period', 'yoursiteads' ) ] = $this->range_label( $data['period']['from'], $data['period']['to'] ) . ' (' . $data['period']['days'] . ' ' . __( 'days', 'yoursiteads' ) . ')';
		$details[ __( 'Compared with', 'yoursiteads' ) ]    = $this->range_label( $data['previous']['from'], $data['previous']['to'] );
		$col_w  = ( PdfDocument::A4_WIDTH - 2 * self::MARGIN ) / 2;
		$rows   = (int) ceil( count( $details ) / 2 );
		$height = $rows * 26 + 12;
		$this->pdf->rect( self::MARGIN, $this->y, PdfDocument::A4_WIDTH - 2 * self::MARGIN, $height, self::SURFACE, self::BORDER );
		$i = 0;
		foreach ( $details as $label => $value ) {
			$x  = self::MARGIN + 12 + ( $i % 2 ) * $col_w;
			$yy = $this->y + 18 + (int) floor( $i / 2 ) * 26;
			$this->pdf->text( $x, $yy, (string) $label, 7.5, array( 'color' => self::MUTED ) );
			$this->pdf->text( $x, $yy + 11, $this->pdf->fit( (string) $value, $col_w - 24, 9.5 ), 9.5, array( 'color' => self::DARK ) );
			++$i;
		}
		$this->y += $height + 18;
	}

	/**
	 * KPI cards.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private function kpis( array $data ): void {
		$cards = array(
			array( __( 'Impressions', 'yoursiteads' ), number_format_i18n( $data['totals']['impressions'] ), $data['changes']['impressions'], '%' ),
			array( __( 'Unique impressions', 'yoursiteads' ), number_format_i18n( $data['totals']['unique_impressions'] ), $data['changes']['unique_impressions'], '%' ),
			array( __( 'Clicks', 'yoursiteads' ), number_format_i18n( $data['totals']['clicks'] ), $data['changes']['clicks'], '%' ),
			array( __( 'CTR', 'yoursiteads' ), number_format_i18n( $data['totals']['ctr'], 2 ) . '%', $data['prev_totals']['impressions'] > 0 ? $data['changes']['ctr'] : null, ' pts' ),
		);
		$gap   = 10;
		$w     = ( PdfDocument::A4_WIDTH - 2 * self::MARGIN - 3 * $gap ) / 4;
		foreach ( $cards as $i => [ $label, $value, $change, $unit ] ) {
			$x = self::MARGIN + $i * ( $w + $gap );
			$this->pdf->rect( $x, $this->y, $w, 66, '#ffffff', self::BORDER );
			$this->pdf->rect( $x, $this->y, 3, 66, 3 === $i ? self::ACCENT : self::BRAND );
			$this->pdf->text( $x + 12, $this->y + 18, $label, 8, array( 'color' => self::MUTED ) );
			$this->pdf->text(
				$x + 12,
				$this->y + 40,
				$value,
				16,
				array(
					'bold'  => true,
					'color' => self::DARK,
				)
			);
			if ( null === $change ) {
				$this->pdf->text( $x + 12, $this->y + 56, __( 'No previous data', 'yoursiteads' ), 7.5, array( 'color' => self::MUTED ) );
			} else {
				$sign = $change > 0 ? '+' : '';
				$this->pdf->text( $x + 12, $this->y + 56, $sign . number_format_i18n( $change, ' pts' === $unit ? 2 : 1 ) . $unit . ' ' . __( 'vs previous', 'yoursiteads' ), 7.5, array( 'color' => $change >= 0 ? self::GOOD : self::BAD ) );
			}
		}
		$this->y += 86;
	}

	/**
	 * Impressions (bars) and clicks (line) chart.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private function chart( array $data ): void {
		$series = (array) $data['series'];
		$this->space( 210 );
		$this->section_title( __( 'Impressions and clicks', 'yoursiteads' ) );

		$x0 = self::MARGIN + 34;
		$w  = PdfDocument::A4_WIDTH - self::MARGIN - $x0 - 30;
		$h  = 140;
		$y0 = $this->y + 6;

		$max_i = max( 1, ...array_map( static fn ( $r ) => (int) $r['impressions'], $series ?: array( array( 'impressions' => 0 ) ) ) );
		$max_c = max( 1, ...array_map( static fn ( $r ) => (int) $r['clicks'], $series ?: array( array( 'clicks' => 0 ) ) ) );
		$max_i = self::nice( $max_i );
		$max_c = self::nice( $max_c );

		for ( $g = 0; $g <= 4; $g++ ) {
			$gy = $y0 + $h - $h * $g / 4;
			$this->pdf->line( $x0, $gy, $x0 + $w, $gy, self::BORDER );
			$this->pdf->text(
				$x0 - 6,
				$gy + 3,
				self::short( $max_i * $g / 4 ),
				7,
				array(
					'color' => self::MUTED,
					'align' => 'right',
				)
			);
			$this->pdf->text( $x0 + $w + 6, $gy + 3, self::short( $max_c * $g / 4 ), 7, array( 'color' => self::ACCENT ) );
		}

		$n     = max( 1, count( $series ) );
		$slot  = $w / $n;
		$bar_w = max( 1.5, $slot * 0.62 );
		$pts   = array();
		foreach ( array_values( $series ) as $i => $r ) {
			$bh = $h * $r['impressions'] / $max_i;
			$bx = $x0 + $i * $slot + ( $slot - $bar_w ) / 2;
			if ( $bh > 0 ) {
				$this->pdf->rect( $bx, $y0 + $h - $bh, $bar_w, $bh, '#93c5fd' );
			}
			$pts[] = array( $x0 + $i * $slot + $slot / 2, $y0 + $h - $h * $r['clicks'] / $max_c );
		}
		$this->pdf->polyline( $pts, self::ACCENT, 1.6 );
		if ( count( $pts ) <= 31 ) {
			foreach ( $pts as [ $px, $py ] ) {
				$this->pdf->dot( $px, $py, 1.8, self::ACCENT );
			}
		}

		// X labels (at most ~8).
		$step = max( 1, (int) ceil( $n / 8 ) );
		foreach ( array_values( $series ) as $i => $r ) {
			if ( 0 === $i % $step ) {
				$this->pdf->text(
					$x0 + $i * $slot + $slot / 2,
					$y0 + $h + 12,
					self::period_short( (string) $r['period'], (string) $data['interval'] ),
					7,
					array(
						'color' => self::MUTED,
						'align' => 'center',
					)
				);
			}
		}

		// Legend.
		$ly = $y0 + $h + 28;
		$this->pdf->rect( $x0, $ly - 7, 8, 8, '#93c5fd' );
		$this->pdf->text( $x0 + 12, $ly, __( 'Impressions (left axis)', 'yoursiteads' ), 7.5, array( 'color' => self::MUTED ) );
		$this->pdf->line( $x0 + 130, $ly - 3, $x0 + 142, $ly - 3, self::ACCENT, 1.6 );
		$this->pdf->text( $x0 + 146, $ly, __( 'Clicks (right axis)', 'yoursiteads' ), 7.5, array( 'color' => self::MUTED ) );
		$this->y = $ly + 22;
	}

	/**
	 * Device and placement breakdowns side by side.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private function breakdowns( array $data ): void {
		$placements = array_slice( (array) $data['placements'], 0, 8 );
		$rows       = max( 3, count( $placements ) );
		$this->space( 60 + $rows * 18 );
		$col = ( PdfDocument::A4_WIDTH - 2 * self::MARGIN - 20 ) / 2;

		$top = $this->y;
		$this->pdf->text(
			self::MARGIN,
			$top,
			__( 'Devices', 'yoursiteads' ),
			11,
			array(
				'bold'  => true,
				'color' => self::DARK,
			)
		);
		$this->pdf->text(
			self::MARGIN + $col + 20,
			$top,
			__( 'Placements', 'yoursiteads' ),
			11,
			array(
				'bold'  => true,
				'color' => self::DARK,
			)
		);

		$total = max( 1, array_sum( array_map( static fn ( $d ) => $d['impressions'], (array) $data['devices'] ) ) );
		$y     = $top + 20;
		$names = array(
			'desktop' => __( 'Desktop', 'yoursiteads' ),
			'tablet'  => __( 'Tablet', 'yoursiteads' ),
			'mobile'  => __( 'Mobile', 'yoursiteads' ),
			'unknown' => __( 'Unknown', 'yoursiteads' ),
		);
		foreach ( (array) $data['devices'] as $d ) {
			$share = $d['impressions'] / $total;
			$this->pdf->text( self::MARGIN, $y + 8, $names[ $d['device'] ] ?? $d['device'], 8.5, array( 'color' => self::DARK ) );
			$this->pdf->rect( self::MARGIN + 60, $y, $col - 160, 10, '#eef2ff' );
			if ( $share > 0 ) {
				$this->pdf->rect( self::MARGIN + 60, $y, ( $col - 160 ) * $share, 10, self::BRAND );
			}
			$this->pdf->text(
				self::MARGIN + $col,
				$y + 8,
				number_format_i18n( $d['impressions'] ) . ' · ' . number_format_i18n( $d['clicks'] ) . ' clk · ' . number_format_i18n( $d['ctr'], 2 ) . '%',
				7.5,
				array(
					'color' => self::MUTED,
					'align' => 'right',
				)
			);
			$y += 18;
		}

		$x = self::MARGIN + $col + 20;
		$y = $top + 20;
		if ( ! $placements ) {
			$this->pdf->text( $x, $y + 8, __( 'No placement data in this period.', 'yoursiteads' ), 8.5, array( 'color' => self::MUTED ) );
		}
		foreach ( $placements as $p ) {
			$this->pdf->text( $x, $y + 8, $this->pdf->fit( (string) $p['name'], $col - 110, 8.5 ), 8.5, array( 'color' => self::DARK ) );
			$this->pdf->text(
				$x + $col,
				$y + 8,
				number_format_i18n( $p['impressions'] ) . ' · ' . number_format_i18n( $p['clicks'] ) . ' clk · ' . number_format_i18n( $p['ctr'], 2 ) . '%',
				7.5,
				array(
					'color' => self::MUTED,
					'align' => 'right',
				)
			);
			$this->pdf->line( $x, $y + 13, $x + $col, $y + 13, self::BORDER );
			$y += 18;
		}
		$this->y = $top + 30 + $rows * 18;
	}

	/**
	 * Generic table with page breaks.
	 *
	 * @param string              $title   Title.
	 * @param string[]            $headers Headers.
	 * @param array<int,string[]> $rows    Rows.
	 */
	private function table( string $title, array $headers, array $rows ): void {
		$this->space( 60 );
		$this->section_title( $title );
		$width = PdfDocument::A4_WIDTH - 2 * self::MARGIN;
		$cols  = array( 0.36, 0.16, 0.16, 0.16, 0.16 );
		$head  = function () use ( $headers, $cols, $width ): void {
			$this->pdf->rect( self::MARGIN, $this->y, $width, 18, '#eff6ff' );
			$x = self::MARGIN;
			foreach ( $headers as $i => $h ) {
				$cw = $cols[ $i ] * $width;
				$this->pdf->text(
					0 === $i ? $x + 8 : $x + $cw - 8,
					$this->y + 12,
					$h,
					8,
					array(
						'bold'  => true,
						'color' => self::BRAND,
						'align' => 0 === $i ? 'left' : 'right',
					)
				);
				$x += $cw;
			}
			$this->y += 18;
		};
		$head();
		if ( ! $rows ) {
			$this->pdf->text( self::MARGIN + 8, $this->y + 14, __( 'No data in this period.', 'yoursiteads' ), 8.5, array( 'color' => self::MUTED ) );
			$this->y += 26;
			return;
		}
		foreach ( $rows as $n => $row ) {
			if ( $this->y + 16 > PdfDocument::A4_HEIGHT - 60 ) {
				$this->pdf->add_page();
				$this->y = 50;
				$head();
			}
			if ( 1 === $n % 2 ) {
				$this->pdf->rect( self::MARGIN, $this->y, $width, 16, self::SURFACE );
			}
			$x = self::MARGIN;
			foreach ( $row as $i => $cell ) {
				$cw   = $cols[ $i ] * $width;
				$cell = 0 === $i ? $this->pdf->fit( (string) $cell, $cw - 12, 8.5 ) : (string) $cell;
				$this->pdf->text(
					0 === $i ? $x + 8 : $x + $cw - 8,
					$this->y + 11,
					$cell,
					8.5,
					array(
						'color' => self::DARK,
						'align' => 0 === $i ? 'left' : 'right',
					)
				);
				$x += $cw;
			}
			$this->y += 16;
		}
		$this->y += 18;
	}

	/**
	 * Section title.
	 *
	 * @param string $title Title.
	 */
	private function section_title( string $title ): void {
		$this->pdf->text(
			self::MARGIN,
			$this->y,
			$title,
			11,
			array(
				'bold'  => true,
				'color' => self::DARK,
			)
		);
		$this->y += 12;
	}

	/**
	 * Footers on all pages.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private function footers( array $data ): void {
		$count = $this->pdf->page_count();
		for ( $i = 0; $i < $count; $i++ ) {
			$this->pdf->set_page( $i );
			$y = PdfDocument::A4_HEIGHT - 28;
			$this->pdf->line( self::MARGIN, $y - 12, PdfDocument::A4_WIDTH - self::MARGIN, $y - 12, self::BORDER );
			/* translators: 1: site name, 2: date. */
			$this->pdf->text( self::MARGIN, $y, sprintf( __( 'Generated by YourSiteAds for %1$s on %2$s', 'yoursiteads' ), $data['site'], mysql2date( get_option( 'date_format', 'Y-m-d' ) . ' H:i', $data['generated_at'] ) ), 7.5, array( 'color' => self::MUTED ) );
			$this->pdf->text(
				PdfDocument::A4_WIDTH - self::MARGIN,
				$y,
				/* translators: 1: page number, 2: page count. */
				sprintf( __( 'Page %1$d of %2$d', 'yoursiteads' ), $i + 1, $count ),
				7.5,
				array(
					'color' => self::MUTED,
					'align' => 'right',
				)
			);
		}
	}

	/**
	 * Human range label.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 */
	private function range_label( string $from, string $to ): string {
		$f = get_option( 'date_format', 'Y-m-d' );
		return mysql2date( $f, $from ) . ' – ' . mysql2date( $f, $to );
	}

	/**
	 * Round up to a "nice" axis maximum.
	 *
	 * @param float $v Value.
	 */
	public static function nice( float $v ): float {
		if ( $v <= 4 ) {
			return 4;
		}
		$exp  = 10 ** floor( log10( $v ) );
		$frac = $v / $exp;
		foreach ( array( 1, 2, 2.5, 4, 5, 10 ) as $n ) {
			if ( $frac <= $n ) {
				return $n * $exp;
			}
		}
		return 10 * $exp;
	}

	/**
	 * Short number (1.2k, 3.4M).
	 *
	 * @param float $v Value.
	 */
	public static function short( float $v ): string {
		if ( $v >= 1000000 ) {
			return round( $v / 1000000, 1 ) . 'M';
		}
		if ( $v >= 1000 ) {
			return round( $v / 1000, 1 ) . 'k';
		}
		return (string) round( $v );
	}

	/**
	 * Short period label.
	 *
	 * @param string $period   Period key.
	 * @param string $interval Interval.
	 */
	private static function period_short( string $period, string $interval ): string {
		if ( 'month' === $interval ) {
			return date_i18n( 'M Y', strtotime( $period . '-01' ) );
		}
		return date_i18n( 'M j', strtotime( $period ) );
	}
}
