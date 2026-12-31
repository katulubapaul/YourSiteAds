<?php
/**
 * Reports: data, CSV, PDF, HTML and share links.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Core\Clock;
use YourSiteAds\Database\Tables;
use YourSiteAds\Reports\CsvExporter;
use YourSiteAds\Reports\HtmlReport;
use YourSiteAds\Reports\PdfRenderer;
use YourSiteAds\Reports\ReportBuilder;
use YourSiteAds\Reports\ShareLinks;
use YourSiteAds\Tests\TestCase;

/**
 * @covers \YourSiteAds\Reports\ReportBuilder
 * @covers \YourSiteAds\Reports\CsvExporter
 * @covers \YourSiteAds\Reports\PdfRenderer
 * @covers \YourSiteAds\Reports\Pdf\PdfDocument
 * @covers \YourSiteAds\Reports\HtmlReport
 * @covers \YourSiteAds\Reports\ShareLinks
 */
class ReportsTest extends TestCase {

	private array $ad;

	public function set_up(): void {
		parent::set_up();
		$this->ad = $this->ad( array( 'title' => '=HYPERLINK("evil") Café <Banner>' ) );
		$p        = $this->placement( array( $this->ad['id'] ), array( 'name' => 'After content' ) );
		for ( $d = 0; $d < 14; $d++ ) {
			$this->stats( $this->ad['id'], $p['id'], 100 + $d, $d % 3, Clock::date_offset( -$d ), 1 + ( $d % 3 ) );
		}
	}

	private function report( ?string $from = null, ?string $to = null ): array {
		$data = yoursiteads()->reports->build( 'ad', $this->ad['id'], $from ?? Clock::date_offset( -6 ), $to ?? Clock::today() );
		$this->assertIsArray( $data );
		return $data;
	}

	public function test_report_data_includes_comparison(): void {
		$data = $this->report();
		$this->assertSame( 7, $data['period']['days'] );
		$this->assertSame( Clock::date_offset( -13 ), $data['previous']['from'] );
		$this->assertSame( array_sum( range( 100, 106 ) ), $data['totals']['impressions'] );
		$this->assertSame( array_sum( range( 107, 113 ) ), $data['prev_totals']['impressions'] );
		$this->assertLessThan( 0, $data['changes']['impressions'] );
		$this->assertCount( 7, $data['daily'] );
		$this->assertSame( 'After content', $data['placements'][0]['name'] );
		$this->assertCount( 3, $data['devices'] );
		$this->assertArrayHasKey( 'Campaign period', $data['details'] );
	}

	public function test_invalid_subjects(): void {
		$this->assertWPError( yoursiteads()->reports->build( 'ad', 999999, '', '' ) );
		$this->assertWPError( yoursiteads()->reports->build( 'users', 1, '', '' ) );
		[ $from, $to ] = ReportBuilder::range( 'garbage', '2030-01-10' );
		$this->assertSame( array( '2029-12-12', '2030-01-10' ), array( $from, $to ) );
	}

	public function test_campaign_and_advertiser_reports(): void {
		$adv      = yoursiteads()->advertiser_service->create( array( 'name' => 'Acme' ) );
		$campaign = yoursiteads()->campaign_service->create(
			array(
				'name'          => 'Spring',
				'advertiser_id' => $adv['id'],
			)
		);
		yoursiteads()->ad_service->update( $this->ad['id'], array( 'campaign_id' => $campaign['id'] ) );
		$c = yoursiteads()->reports->build( 'campaign', $campaign['id'], Clock::date_offset( -6 ), Clock::today() );
		$this->assertSame( 'Spring', $c['title'] );
		$this->assertCount( 1, $c['ads'] );
		$a = yoursiteads()->reports->build( 'advertiser', $adv['id'], Clock::date_offset( -6 ), Clock::today() );
		$this->assertSame( $c['totals'], $a['totals'] );
	}

	public function test_csv_export_escapes_formulas(): void {
		$csv = ( new CsvExporter() )->export( $this->report() );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv );
		$this->assertStringContainsString( 'YourSiteAds performance report', $csv );
		$this->assertStringContainsString( "'=HYPERLINK", $csv, 'Spreadsheet formula injection is neutralised.' );
		$this->assertStringContainsString( 'Date,Impressions,"Unique impressions",Clicks,"CTR %"', $csv );
		$lines = array_filter( explode( "\n", $csv ), static fn ( $l ) => preg_match( '/^\d{4}-\d{2}-\d{2},/', $l ) );
		$this->assertCount( 7, $lines );
		$this->assertSame( "'-5x", CsvExporter::cell( '-5x' ), 'Cell helper prefixes risky values.' );
		$this->assertSame( "'@SUM(A1)", CsvExporter::cell( '@SUM(A1)' ) );
		$this->assertSame( '-5', CsvExporter::cell( '-5' ), 'Negative numbers stay numeric.' );
	}

	public function test_pdf_is_a_valid_document(): void {
		$pdf = ( new PdfRenderer() )->render( $this->report( Clock::date_offset( -60 ), Clock::today() ) );
		$this->assertStringStartsWith( '%PDF-1.4', $pdf );
		$this->assertStringEndsWith( "%%EOF\n", $pdf );
		$this->assertMatchesRegularExpression( '/\/Type \/Pages \/Kids \[[^\]]+\] \/Count (\d+)/', $pdf );
		preg_match( '/\/Count (\d+)/', $pdf, $m );
		$this->assertGreaterThanOrEqual( 2, (int) $m[1], '61 daily rows need a second page.' );

		// The xref offset must point at the xref table.
		preg_match( '/startxref\n(\d+)\n/', $pdf, $x );
		$this->assertSame( 'xref', substr( $pdf, (int) $x[1], 4 ) );
		// Every object offset in the xref is correct.
		preg_match_all( '/^(\d{10}) 00000 n $/m', $pdf, $offsets );
		foreach ( $offsets[1] as $i => $off ) {
			$this->assertSame( ( $i + 1 ) . ' 0 obj', substr( $pdf, (int) $off, strlen( ( $i + 1 ) . ' 0 obj' ) ) );
		}
		$this->assertStringContainsString( '/Title (Performance report: =HYPERLINK\\("evil"\\) Caf', $pdf );
	}

	public function test_html_report_escapes_output(): void {
		$html = ( new HtmlReport() )->render( $this->report(), array( 'pdf' => 'https://example.com/x.pdf' ), 'Expires soon' );
		$this->assertStringContainsString( '=HYPERLINK(&quot;evil&quot;) Café', $html, 'Titles are escaped.' );
		$this->assertStringNotContainsString( '("evil")', $html );
		$this->assertStringContainsString( '<svg class="ysa-chart"', $html );
		$this->assertStringContainsString( 'noindex', $html );
		$this->assertStringContainsString( 'YourSiteAds', $html );
		$this->assertStringContainsString( 'Expires soon', $html );
	}

	public function test_share_links_store_only_hashes_and_expire(): void {
		global $wpdb;
		$links = yoursiteads()->share_links;
		$link  = $links->create(
			array(
				'scope'        => 'ad',
				'scope_id'     => $this->ad['id'],
				'expires_days' => 7,
				'label'        => 'For Acme',
			)
		);
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $link['token'] );
		$this->assertStringContainsString( 'yoursiteads_report=' . $link['token'], $link['url'] );
		$raw = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Tables::share_links() . ' WHERE id = %d', $link['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertStringNotContainsString( $link['token'], implode( '|', $raw ), 'Plain tokens are never stored.' );
		$this->assertSame( hash( 'sha256', $link['token'] ), $raw['token_hash'] );

		$resolved = $links->resolve( $link['token'] );
		$this->assertSame( $link['id'], $resolved['id'] );
		$this->assertWPError( $links->resolve( $link['token'] . 'x' ) );
		$this->assertWPError( $links->resolve( str_repeat( 'a', 43 ) ) );

		Clock::freeze( gmdate( 'Y-m-d H:i:s', Clock::local_ts() + 8 * DAY_IN_SECONDS ) );
		$expired = $links->resolve( $link['token'] );
		$this->assertWPError( $expired );
		$this->assertSame( 'yoursiteads_link_expired', $expired->get_error_code() );
		Clock::freeze( null );

		$links->revoke( $link['id'] );
		$this->assertSame( 'yoursiteads_link_revoked', $links->resolve( $link['token'] )->get_error_code() );
	}

	public function test_share_link_ranges(): void {
		$fixed = ShareLinks::range(
			array(
				'date_from'  => '2030-01-01',
				'date_to'    => '2030-01-31',
				'range_days' => 30,
			)
		);
		$this->assertSame( array( '2030-01-01', '2030-01-31' ), $fixed );
		$rolling = ShareLinks::range(
			array(
				'date_from'  => null,
				'date_to'    => null,
				'range_days' => 7,
			)
		);
		$this->assertSame( array( Clock::date_offset( -6 ), Clock::today() ), $rolling );
	}

	public function test_public_share_link_serves_all_formats_and_counts_views(): void {
		$link       = yoursiteads()->share_links->create(
			array(
				'scope'    => 'ad',
				'scope_id' => $this->ad['id'],
			)
		);
		$controller = new \YourSiteAds\Reports\ReportController( yoursiteads()->reports, new CsvExporter(), new PdfRenderer(), new HtmlReport(), yoursiteads()->share_links, yoursiteads()->aggregator );

		$html = $controller->share_response( $link['token'], 'html' );
		$this->assertStringContainsString( 'text/html', $html['headers']['Content-Type'] );
		$this->assertStringContainsString( 'format=pdf', $html['body'], 'The shared page links to its own PDF.' );
		$this->assertStringContainsString( 'This shared report link expires', $html['body'] );

		$pdf = $controller->share_response( $link['token'], 'pdf' );
		$this->assertSame( 'application/pdf', $pdf['headers']['Content-Type'] );
		$this->assertStringStartsWith( '%PDF', $pdf['body'] );
		$this->assertStringContainsString( 'attachment; filename="yoursiteads-ad-', $pdf['headers']['Content-Disposition'] );

		$csv = $controller->share_response( $link['token'], 'csv' );
		$this->assertStringContainsString( 'YourSiteAds performance report', $csv['body'] );
		$this->assertSame( 3, yoursiteads()->share_links->find( $link['id'] )['views'] );

		yoursiteads()->share_links->revoke( $link['id'] );
		$this->assertWPError( $controller->share_response( $link['token'], 'html' ) );
	}
}
