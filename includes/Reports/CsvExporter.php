<?php
/**
 * CSV export.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Writes report data as CSV (UTF-8 with BOM for spreadsheet compatibility).
 */
class CsvExporter {

	/**
	 * Escape a cell against CSV/formula injection.
	 *
	 * @param mixed $value Value.
	 */
	public static function cell( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Export.
	 *
	 * @param array<string,mixed> $data Report data.
	 */
	public function export( array $data ): string {
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$w  = static function ( array $row ) use ( $fh ): void {
			fputcsv( $fh, array_map( array( self::class, 'cell' ), $row ), ',', '"', '\\' );
		};

		$w( array( 'YourWordpressAd performance report' ) );
		$w( array( 'Subject', $data['title'] ) );
		$w( array( 'Scope', $data['scope'] ) );
		$w( array( 'Site', $data['site'] ) );
		$w( array( 'Period', $data['period']['from'], $data['period']['to'] ) );
		$w( array( 'Previous period', $data['previous']['from'], $data['previous']['to'] ) );
		$w( array( 'Generated', $data['generated_at'] ) );
		foreach ( (array) $data['details'] as $k => $v ) {
			$w( array( $k, $v ) );
		}
		$w( array() );

		$w( array( 'Summary', 'Current', 'Previous', 'Change %' ) );
		foreach ( array(
			'impressions'        => 'Impressions',
			'unique_impressions' => 'Unique impressions',
			'clicks'             => 'Clicks',
		) as $key => $label ) {
			$change = $data['changes'][ $key ];
			$w( array( $label, $data['totals'][ $key ], $data['prev_totals'][ $key ], null === $change ? '' : $change ) );
		}
		$w( array( 'CTR % (change in percentage points)', $data['totals']['ctr'], $data['prev_totals']['ctr'], $data['changes']['ctr'] ) );
		$w( array() );

		$w( array( 'Date', 'Impressions', 'Unique impressions', 'Clicks', 'CTR %' ) );
		foreach ( (array) $data['daily'] as $row ) {
			$w( array( $row['period'], $row['impressions'], $row['unique_impressions'], $row['clicks'], $row['ctr'] ) );
		}
		$w( array() );

		$w( array( 'Device', 'Impressions', 'Unique impressions', 'Clicks', 'CTR %' ) );
		foreach ( (array) $data['devices'] as $row ) {
			$w( array( $row['device'], $row['impressions'], $row['unique_impressions'], $row['clicks'], $row['ctr'] ) );
		}
		$w( array() );

		$w( array( 'Placement', 'Impressions', 'Unique impressions', 'Clicks', 'CTR %' ) );
		foreach ( (array) $data['placements'] as $row ) {
			$w( array( $row['name'], $row['impressions'], $row['unique_impressions'], $row['clicks'], $row['ctr'] ) );
		}

		if ( ! empty( $data['ads'] ) ) {
			$w( array() );
			$w( array( 'Advertisement', 'Impressions', 'Unique impressions', 'Clicks', 'CTR %' ) );
			foreach ( (array) $data['ads'] as $row ) {
				$w( array( $row['title'], $row['impressions'], $row['unique_impressions'], $row['clicks'], $row['ctr'] ) );
			}
		}

		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return "\xEF\xBB\xBF" . $csv;
	}
}
