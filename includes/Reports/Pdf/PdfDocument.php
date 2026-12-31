<?php
/**
 * A small dependency-free PDF 1.4 writer (vector shapes + standard Helvetica fonts).
 *
 * Coordinates use points with the origin at the TOP-LEFT of the page, which
 * is converted to PDF's bottom-left origin internally.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Reports\Pdf;

defined( 'ABSPATH' ) || exit;

/**
 * PDF document builder.
 */
class PdfDocument {

	public const A4_WIDTH  = 595.28;
	public const A4_HEIGHT = 841.89;

	/**
	 * Page content streams.
	 *
	 * @var string[]
	 */
	private array $pages = array();

	private int $current = -1;

	/**
	 * Document info.
	 *
	 * @var array<string,string>
	 */
	private array $info;

	/**
	 * Helvetica widths for chars 32–126 (1/1000 em).
	 */
	private const W_REGULAR = array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584 );

	/**
	 * Helvetica-Bold widths for chars 32–126.
	 */
	private const W_BOLD = array( 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584 );

	/**
	 * Constructor.
	 *
	 * @param string $title  Title.
	 * @param string $author Author.
	 */
	public function __construct( string $title = '', string $author = 'YourSiteAds' ) {
		$this->info = array(
			'Title'    => $title,
			'Author'   => $author,
			'Creator'  => 'YourSiteAds',
			'Producer' => 'YourSiteAds PDF',
		);
	}

	/**
	 * Start a new page.
	 */
	public function add_page(): void {
		$this->pages[] = '';
		$this->current = count( $this->pages ) - 1;
	}

	/**
	 * Page count.
	 */
	public function page_count(): int {
		return count( $this->pages );
	}

	/**
	 * Switch the drawing target to a page (0-based).
	 *
	 * @param int $index Page index.
	 */
	public function set_page( int $index ): void {
		if ( isset( $this->pages[ $index ] ) ) {
			$this->current = $index;
		}
	}

	/**
	 * Append raw operators.
	 *
	 * @param string $ops Operators.
	 */
	private function out( string $ops ): void {
		if ( $this->current < 0 ) {
			$this->add_page();
		}
		$this->pages[ $this->current ] .= $ops . "\n";
	}

	/**
	 * Format a number.
	 *
	 * @param float $n Number.
	 */
	private static function n( float $n ): string {
		$s = number_format( $n, 2, '.', '' );
		return rtrim( rtrim( $s, '0' ), '.' ) ?: '0';
	}

	/**
	 * Hex color → "r g b".
	 *
	 * @param string $hex #rrggbb.
	 */
	private static function rgb( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r = hexdec( substr( $hex, 0, 2 ) ) / 255;
		$g = hexdec( substr( $hex, 2, 2 ) ) / 255;
		$b = hexdec( substr( $hex, 4, 2 ) ) / 255;
		return self::n( $r ) . ' ' . self::n( $g ) . ' ' . self::n( $b );
	}

	/**
	 * Convert UTF-8 to WinAnsi (CP1252).
	 *
	 * @param string $text Text.
	 */
	public static function encode( string $text ): string {
		$converted = false;
		if ( function_exists( 'iconv' ) ) {
			$converted = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( false === $converted && function_exists( 'mb_convert_encoding' ) ) {
			$converted = mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		}
		if ( false === $converted ) {
			$converted = preg_replace( '/[^\x20-\x7E]/', '?', $text );
		}
		return (string) $converted;
	}

	/**
	 * Escape a PDF string literal.
	 *
	 * @param string $text Encoded text.
	 */
	private static function escape( string $text ): string {
		return str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', ' ', ' ' ), $text );
	}

	/**
	 * Text width in points.
	 *
	 * @param string $text UTF-8 text.
	 * @param float  $size Font size.
	 * @param bool   $bold Bold.
	 */
	public function text_width( string $text, float $size, bool $bold = false ): float {
		$table = $bold ? self::W_BOLD : self::W_REGULAR;
		$w     = 0;
		$enc   = self::encode( $text );
		$len   = strlen( $enc );
		for ( $i = 0; $i < $len; $i++ ) {
			$c  = ord( $enc[ $i ] );
			$w += ( $c >= 32 && $c <= 126 ) ? $table[ $c - 32 ] : 556;
		}
		return $w * $size / 1000;
	}

	/**
	 * Truncate text to fit a width (adds an ellipsis).
	 *
	 * @param string $text  Text.
	 * @param float  $width Max width.
	 * @param float  $size  Size.
	 * @param bool   $bold  Bold.
	 */
	public function fit( string $text, float $width, float $size, bool $bold = false ): string {
		if ( $this->text_width( $text, $size, $bold ) <= $width ) {
			return $text;
		}
		$chars = function_exists( 'mb_str_split' ) ? mb_str_split( $text ) : str_split( $text );
		while ( $chars && $this->text_width( implode( '', $chars ) . '...', $size, $bold ) > $width ) {
			array_pop( $chars );
		}
		return implode( '', $chars ) . '...';
	}

	/**
	 * Draw text. $y is the baseline measured from the top.
	 *
	 * @param float                                         $x     X.
	 * @param float                                         $y     Baseline Y from top.
	 * @param string                                        $text  UTF-8 text.
	 * @param float                                         $size  Font size.
	 * @param array{bold?:bool,color?:string,align?:string} $opts Options.
	 */
	public function text( float $x, float $y, string $text, float $size = 10, array $opts = array() ): void {
		$bold  = ! empty( $opts['bold'] );
		$color = $opts['color'] ?? '#1f2937';
		$align = $opts['align'] ?? 'left';
		if ( 'right' === $align ) {
			$x -= $this->text_width( $text, $size, $bold );
		} elseif ( 'center' === $align ) {
			$x -= $this->text_width( $text, $size, $bold ) / 2;
		}
		$this->out(
			sprintf(
				'BT /%s %s Tf %s rg %s %s Td (%s) Tj ET',
				$bold ? 'F2' : 'F1',
				self::n( $size ),
				self::rgb( $color ),
				self::n( $x ),
				self::n( self::A4_HEIGHT - $y ),
				self::escape( self::encode( $text ) )
			)
		);
	}

	/**
	 * Draw wrapped text; returns the Y after the last line.
	 *
	 * @param float                           $x       X.
	 * @param float                           $y       First baseline.
	 * @param float                           $width   Max width.
	 * @param string                          $text    Text.
	 * @param float                           $size    Size.
	 * @param float                           $leading Line height.
	 * @param array{bold?:bool,color?:string} $opts Options.
	 */
	public function paragraph( float $x, float $y, float $width, string $text, float $size = 10, float $leading = 14, array $opts = array() ): float {
		$words = preg_split( '/\s+/', trim( $text ) ) ?: array();
		$line  = '';
		foreach ( $words as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			if ( '' !== $line && $this->text_width( $try, $size, ! empty( $opts['bold'] ) ) > $width ) {
				$this->text( $x, $y, $line, $size, $opts );
				$y   += $leading;
				$line = $word;
			} else {
				$line = $try;
			}
		}
		if ( '' !== $line ) {
			$this->text( $x, $y, $line, $size, $opts );
			$y += $leading;
		}
		return $y;
	}

	/**
	 * Rectangle; $y is the top edge.
	 *
	 * @param float       $x      X.
	 * @param float       $y      Top.
	 * @param float       $w      Width.
	 * @param float       $h      Height.
	 * @param string|null $fill   Fill color.
	 * @param string|null $stroke Stroke color.
	 * @param float       $lw     Line width.
	 */
	public function rect( float $x, float $y, float $w, float $h, ?string $fill = '#f3f4f6', ?string $stroke = null, float $lw = 0.5 ): void {
		$ops = sprintf( '%s %s %s %s re', self::n( $x ), self::n( self::A4_HEIGHT - $y - $h ), self::n( $w ), self::n( $h ) );
		if ( $fill && $stroke ) {
			$this->out( sprintf( 'q %s rg %s RG %s w %s B Q', self::rgb( $fill ), self::rgb( $stroke ), self::n( $lw ), $ops ) );
		} elseif ( $fill ) {
			$this->out( sprintf( 'q %s rg %s f Q', self::rgb( $fill ), $ops ) );
		} elseif ( $stroke ) {
			$this->out( sprintf( 'q %s RG %s w %s S Q', self::rgb( $stroke ), self::n( $lw ), $ops ) );
		}
	}

	/**
	 * Filled rounded rectangle; $y is the top edge.
	 *
	 * @param float  $x     X.
	 * @param float  $y     Top.
	 * @param float  $w     Width.
	 * @param float  $h     Height.
	 * @param float  $r     Corner radius.
	 * @param string $fill  Fill color.
	 */
	public function round_rect( float $x, float $y, float $w, float $h, float $r, string $fill ): void {
		$r  = min( $r, $w / 2, $h / 2 );
		$k  = 0.5523 * $r;
		$x0 = $x;
		$x1 = $x + $w;
		$y0 = self::A4_HEIGHT - $y;       // Top (PDF coordinates).
		$y1 = self::A4_HEIGHT - $y - $h;  // Bottom.
		$n  = array( self::class, 'n' );
		$p  = array(
			sprintf( '%s %s m', $n( $x0 + $r ), $n( $y0 ) ),
			sprintf( '%s %s l', $n( $x1 - $r ), $n( $y0 ) ),
			sprintf( '%s %s %s %s %s %s c', $n( $x1 - $r + $k ), $n( $y0 ), $n( $x1 ), $n( $y0 - $r + $k ), $n( $x1 ), $n( $y0 - $r ) ),
			sprintf( '%s %s l', $n( $x1 ), $n( $y1 + $r ) ),
			sprintf( '%s %s %s %s %s %s c', $n( $x1 ), $n( $y1 + $r - $k ), $n( $x1 - $r + $k ), $n( $y1 ), $n( $x1 - $r ), $n( $y1 ) ),
			sprintf( '%s %s l', $n( $x0 + $r ), $n( $y1 ) ),
			sprintf( '%s %s %s %s %s %s c', $n( $x0 + $r - $k ), $n( $y1 ), $n( $x0 ), $n( $y1 + $r - $k ), $n( $x0 ), $n( $y1 + $r ) ),
			sprintf( '%s %s l', $n( $x0 ), $n( $y0 - $r ) ),
			sprintf( '%s %s %s %s %s %s c', $n( $x0 ), $n( $y0 - $r + $k ), $n( $x0 + $r - $k ), $n( $y0 ), $n( $x0 + $r ), $n( $y0 ) ),
		);
		$this->out( sprintf( 'q %s rg %s h f Q', self::rgb( $fill ), implode( ' ', $p ) ) );
	}

	/**
	 * Line.
	 *
	 * @param float  $x1    X1.
	 * @param float  $y1    Y1.
	 * @param float  $x2    X2.
	 * @param float  $y2    Y2.
	 * @param string $color Color.
	 * @param float  $width Width.
	 */
	public function line( float $x1, float $y1, float $x2, float $y2, string $color = '#e5e7eb', float $width = 0.5 ): void {
		$this->out( sprintf( 'q %s RG %s w %s %s m %s %s l S Q', self::rgb( $color ), self::n( $width ), self::n( $x1 ), self::n( self::A4_HEIGHT - $y1 ), self::n( $x2 ), self::n( self::A4_HEIGHT - $y2 ) ) );
	}

	/**
	 * Polyline.
	 *
	 * @param array<int,array{0:float,1:float}> $points Points.
	 * @param string                            $color  Color.
	 * @param float                             $width  Width.
	 */
	public function polyline( array $points, string $color, float $width = 1.5 ): void {
		if ( count( $points ) < 2 ) {
			return;
		}
		$ops = '';
		foreach ( array_values( $points ) as $i => [ $x, $y ] ) {
			$ops .= self::n( $x ) . ' ' . self::n( self::A4_HEIGHT - $y ) . ( 0 === $i ? ' m ' : ' l ' );
		}
		$this->out( sprintf( 'q %s RG %s w 1 J 1 j %sS Q', self::rgb( $color ), self::n( $width ), $ops ) );
	}

	/**
	 * Small filled circle (approximated with Bézier curves).
	 *
	 * @param float  $cx    Center X.
	 * @param float  $cy    Center Y.
	 * @param float  $r     Radius.
	 * @param string $color Color.
	 */
	public function dot( float $cx, float $cy, float $r, string $color ): void {
		$k  = 0.5523 * $r;
		$y  = self::A4_HEIGHT - $cy;
		$op = sprintf(
			'q %1$s rg %2$s %3$s m %4$s %5$s %6$s %7$s %8$s %9$s c %10$s %11$s %12$s %13$s %14$s %15$s c %16$s %17$s %18$s %19$s %20$s %21$s c %22$s %23$s %24$s %25$s %2$s %3$s c f Q',
			self::rgb( $color ),
			self::n( $cx + $r ),
			self::n( $y ),
			self::n( $cx + $r ),
			self::n( $y + $k ),
			self::n( $cx + $k ),
			self::n( $y + $r ),
			self::n( $cx ),
			self::n( $y + $r ),
			self::n( $cx - $k ),
			self::n( $y + $r ),
			self::n( $cx - $r ),
			self::n( $y + $k ),
			self::n( $cx - $r ),
			self::n( $y ),
			self::n( $cx - $r ),
			self::n( $y - $k ),
			self::n( $cx - $k ),
			self::n( $y - $r ),
			self::n( $cx ),
			self::n( $y - $r ),
			self::n( $cx + $k ),
			self::n( $y - $r ),
			self::n( $cx + $r ),
			self::n( $y - $k )
		);
		$this->out( $op );
	}

	/**
	 * PDF date string.
	 */
	private static function pdf_date(): string {
		return 'D:' . gmdate( 'YmdHis' ) . 'Z';
	}

	/**
	 * Render the document.
	 */
	public function output(): string {
		if ( ! $this->pages ) {
			$this->add_page();
		}
		$objects   = array();
		$objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[] = ''; // Pages, filled below.
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

		$info = '<< ';
		foreach ( $this->info as $k => $v ) {
			$info .= '/' . $k . ' (' . self::escape( self::encode( $v ) ) . ') ';
		}
		$info     .= '/CreationDate (' . self::pdf_date() . ') >>';
		$objects[] = $info;
		$info_id   = count( $objects );

		$kids     = array();
		$compress = function_exists( 'gzcompress' );
		foreach ( $this->pages as $content ) {
			$stream     = $compress ? gzcompress( $content ) : $content;
			$filter     = $compress ? ' /Filter /FlateDecode' : '';
			$objects[]  = '<< /Length ' . strlen( $stream ) . $filter . " >>\nstream\n" . $stream . "\nendstream";
			$content_id = count( $objects );
			$objects[]  = sprintf(
				'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
				self::n( self::A4_WIDTH ),
				self::n( self::A4_HEIGHT ),
				$content_id
			);
			$kids[]     = count( $objects ) . ' 0 R';
		}
		$objects[1] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objects as $i => $body ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= ( $i + 1 ) . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $off ) {
			$pdf .= sprintf( "%010d 00000 n \n", $off );
		}
		$pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . ' /Root 1 0 R /Info ' . $info_id . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $pdf;
	}
}
