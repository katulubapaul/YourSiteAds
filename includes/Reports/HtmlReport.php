<?php
/**
 * Standalone, print-friendly HTML report.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * HTML report renderer.
 */
class HtmlReport {

	/**
	 * Inline brand icon (bundled file, no user input).
	 */
	public static function logo_svg(): string {
		$file = YOURSITEADS_PATH . 'assets/images/icon.svg';
		return is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	}

	/**
	 * Render a full HTML document.
	 *
	 * @param array<string,mixed>  $data  Report data.
	 * @param array<string,string> $links Download links: pdf, csv.
	 * @param string               $note  Optional notice (e.g. share-link expiry).
	 */
	public function render( array $data, array $links = array(), string $note = '' ): string {
		$fmt   = get_option( 'date_format', 'Y-m-d' );
		$range = static fn ( string $f, string $t ) => mysql2date( $fmt, $f ) . ' – ' . mysql2date( $fmt, $t );
		$kpi   = static function ( string $label, string $value, ?float $change, string $unit ) {
			if ( null === $change ) {
				$delta = '<span class="d">' . esc_html__( 'No previous data', 'yoursiteads' ) . '</span>';
			} else {
				$delta = sprintf( '<span class="d %s">%s%s%s %s</span>', $change >= 0 ? 'up' : 'down', $change > 0 ? '+' : '', esc_html( number_format_i18n( $change, ' pts' === $unit ? 2 : 1 ) ), esc_html( $unit ), esc_html__( 'vs previous period', 'yoursiteads' ) );
			}
			return sprintf( '<div class="kpi"><span class="l">%s</span><strong>%s</strong>%s</div>', esc_html( $label ), esc_html( $value ), $delta );
		};
		$rows  = static function ( array $items, string $label_key ) {
			$html = '';
			foreach ( $items as $r ) {
				$html .= sprintf(
					'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s%%</td></tr>',
					esc_html( (string) $r[ $label_key ] ),
					esc_html( number_format_i18n( $r['impressions'] ) ),
					esc_html( number_format_i18n( $r['unique_impressions'] ) ),
					esc_html( number_format_i18n( $r['clicks'] ) ),
					esc_html( number_format_i18n( $r['ctr'], 2 ) )
				);
			}
			return $html ?: '<tr><td colspan="5" class="empty">' . esc_html__( 'No data in this period.', 'yoursiteads' ) . '</td></tr>';
		};
		$thead = '<thead><tr><th>%s</th><th>' . esc_html__( 'Impressions', 'yoursiteads' ) . '</th><th>' . esc_html__( 'Unique', 'yoursiteads' ) . '</th><th>' . esc_html__( 'Clicks', 'yoursiteads' ) . '</th><th>' . esc_html__( 'CTR', 'yoursiteads' ) . '</th></tr></thead>';

		$daily = array_map(
			static function ( $r ) use ( $fmt ) {
				$r['label'] = mysql2date( $fmt, $r['period'] );
				return $r;
			},
			array_reverse( (array) $data['daily'] )
		);

		$details = '';
		foreach ( (array) $data['details'] as $k => $v ) {
			$is_url   = is_string( $v ) && str_starts_with( $v, 'http' );
			$details .= sprintf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( (string) $k ), $is_url ? '<a href="' . esc_url( $v ) . '" rel="nofollow noopener">' . esc_html( $v ) . '</a>' : esc_html( (string) $v ) );
		}
		$details .= sprintf( '<div><dt>%s</dt><dd>%s (%d %s)</dd></div>', esc_html__( 'Reporting period', 'yoursiteads' ), esc_html( $range( $data['period']['from'], $data['period']['to'] ) ), (int) $data['period']['days'], esc_html__( 'days', 'yoursiteads' ) );
		$details .= sprintf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html__( 'Compared with', 'yoursiteads' ), esc_html( $range( $data['previous']['from'], $data['previous']['to'] ) ) );

		$devices = array_map(
			static function ( $d ) {
				$d['label'] = ucfirst( $d['device'] );
				return $d;
			},
			(array) $data['devices']
		);

		$actions = '';
		if ( ! empty( $links['pdf'] ) ) {
			$actions .= '<a class="btn" href="' . esc_url( $links['pdf'] ) . '">' . esc_html__( 'Download PDF', 'yoursiteads' ) . '</a>';
		}
		if ( ! empty( $links['csv'] ) ) {
			$actions .= '<a class="btn" href="' . esc_url( $links['csv'] ) . '">' . esc_html__( 'Download CSV', 'yoursiteads' ) . '</a>';
		}
		$actions .= '<button class="btn" type="button" onclick="window.print()">' . esc_html__( 'Print', 'yoursiteads' ) . '</button>';

		$scope_label = array(
			'ad'         => __( 'Advertisement', 'yoursiteads' ),
			'campaign'   => __( 'Campaign', 'yoursiteads' ),
			'advertiser' => __( 'Advertiser', 'yoursiteads' ),
		)[ $data['scope'] ] ?? '';

		ob_start();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( sprintf( /* translators: %s: subject */ __( 'Performance report: %s', 'yoursiteads' ), $data['title'] ) ); ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f5f9;color:#111827;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.wrap{max-width:900px;margin:24px auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.08)}
header{background:#1d4ed8;color:#fff;padding:22px 32px;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
.brand{display:flex;gap:12px;align-items:center}.logo{width:40px;height:40px;border-radius:10px;background:#fff;padding:2px}.logo svg{display:block;width:100%;height:100%}
.brand b{font-size:18px;display:block}.brand small,.meta small{color:#dbeafe}.meta{text-align:right}.meta b{display:block}
main{padding:24px 32px 32px}.scope{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;font-weight:700}
h1{margin:2px 0 16px;font-size:24px}h2{font-size:16px;margin:28px 0 10px}
dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px 24px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;margin:0}
dt{font-size:11px;color:#6b7280}dd{margin:0;word-break:break-word}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:18px}.kpi{border:1px solid #e5e7eb;border-left:3px solid #1d4ed8;border-radius:8px;padding:12px}
.kpi:last-child{border-left-color:#f59e0b}.kpi .l{font-size:12px;color:#6b7280;display:block}.kpi strong{font-size:24px;display:block}.kpi .d{font-size:12px;color:#6b7280}.kpi .up{color:#047857}.kpi .down{color:#b91c1c}
.ysa-chart{width:100%;height:auto}.grid2{display:grid;grid-template-columns:1fr 1fr;gap:20px}
table{width:100%;border-collapse:collapse;font-size:13px}th{background:#eff6ff;color:#1d4ed8;text-align:right;padding:7px 10px;font-weight:600}td{padding:6px 10px;text-align:right;border-bottom:1px solid #f1f5f9}
th:first-child,td:first-child{text-align:left}tr:nth-child(even) td{background:#f8fafc}.empty{text-align:center!important;color:#6b7280}
.actions{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}.btn{background:#1d4ed8;color:#fff;border:0;border-radius:6px;padding:8px 14px;font:inherit;cursor:pointer;text-decoration:none}
.note{background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:8px 12px;font-size:13px;margin-bottom:14px}
footer{padding:14px 32px;border-top:1px solid #e5e7eb;color:#6b7280;font-size:12px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px}
@media (max-width:700px){.kpis{grid-template-columns:1fr 1fr}.grid2{grid-template-columns:1fr}header,main{padding:18px}}
@media print{body{background:#fff}.wrap{box-shadow:none;margin:0;max-width:none}.actions,.note{display:none}header{-webkit-print-color-adjust:exact;print-color-adjust:exact}.kpi,table,svg{break-inside:avoid}}
</style>
</head>
<body>
<div class="wrap">
	<header>
		<div class="brand"><div class="logo"><?php echo self::logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bundled static SVG. ?></div><div><b>YourSiteAds</b><small><?php esc_html_e( 'Your Website. Your Advertisements. Your Analytics.', 'yoursiteads' ); ?></small></div></div>
		<div class="meta"><b><?php esc_html_e( 'Performance report', 'yoursiteads' ); ?></b><small><?php echo esc_html( $range( $data['period']['from'], $data['period']['to'] ) ); ?><br><?php echo esc_html( (string) $data['site'] ); ?></small></div>
	</header>
	<main>
		<div class="actions"><?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php
		if ( '' !== $note ) :
			?>
			<div class="note"><?php echo esc_html( $note ); ?></div><?php endif; ?>
		<div class="scope"><?php echo esc_html( $scope_label ); ?></div>
		<h1><?php echo esc_html( (string) $data['title'] ); ?></h1>
		<dl><?php echo $details; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dl>
		<div class="kpis">
			<?php
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $kpi( __( 'Impressions', 'yoursiteads' ), number_format_i18n( $data['totals']['impressions'] ), $data['changes']['impressions'], '%' );
			echo $kpi( __( 'Unique impressions', 'yoursiteads' ), number_format_i18n( $data['totals']['unique_impressions'] ), $data['changes']['unique_impressions'], '%' );
			echo $kpi( __( 'Clicks', 'yoursiteads' ), number_format_i18n( $data['totals']['clicks'] ), $data['changes']['clicks'], '%' );
			echo $kpi( __( 'CTR', 'yoursiteads' ), number_format_i18n( $data['totals']['ctr'], 2 ) . '%', $data['prev_totals']['impressions'] > 0 ? (float) $data['changes']['ctr'] : null, ' pts' );
			// phpcs:enable
			?>
		</div>
		<h2><?php esc_html_e( 'Impressions and clicks', 'yoursiteads' ); ?></h2>
		<?php echo SvgChart::combo( (array) $data['series'], (string) $data['interval'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="grid2">
			<div><h2><?php esc_html_e( 'Devices', 'yoursiteads' ); ?></h2><table><?php printf( $thead, esc_html__( 'Device', 'yoursiteads' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><tbody><?php echo $rows( $devices, 'label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tbody></table></div>
			<div><h2><?php esc_html_e( 'Placements', 'yoursiteads' ); ?></h2><table><?php printf( $thead, esc_html__( 'Placement', 'yoursiteads' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><tbody><?php echo $rows( (array) $data['placements'], 'name' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tbody></table></div>
		</div>
		<?php if ( ! empty( $data['ads'] ) ) : ?>
			<h2><?php esc_html_e( 'Advertisements', 'yoursiteads' ); ?></h2>
			<table><?php printf( $thead, esc_html__( 'Advertisement', 'yoursiteads' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><tbody><?php echo $rows( (array) $data['ads'], 'title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tbody></table>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Daily performance', 'yoursiteads' ); ?></h2>
		<table><?php printf( $thead, esc_html__( 'Date', 'yoursiteads' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><tbody><?php echo $rows( $daily, 'label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tbody></table>
	</main>
	<footer><span><?php echo esc_html( sprintf( /* translators: 1: site, 2: date */ __( 'Generated by YourSiteAds for %1$s on %2$s', 'yoursiteads' ), $data['site'], mysql2date( $fmt . ' H:i', $data['generated_at'] ) ) ); ?></span><span><?php esc_html_e( 'CTR = clicks ÷ impressions × 100', 'yoursiteads' ); ?></span></footer>
</div>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}
}
