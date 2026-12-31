<?php
/**
 * Report downloads for admins (admin-post.php) and public share links.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Reports;

use WP_Error;
use YourSiteAds\Analytics\Aggregator;
use YourSiteAds\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Report output controller.
 */
class ReportController {

	public const ACTION = 'yoursiteads_report';

	public function __construct(
		private ReportBuilder $builder,
		private CsvExporter $csv,
		private PdfRenderer $pdf,
		private HtmlReport $html,
		private ShareLinks $links,
		private Aggregator $aggregator
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'admin_download' ) );
		add_action( 'template_redirect', array( $this, 'public_share' ), 0 );
		add_filter( 'query_vars', static fn ( $vars ) => array_merge( $vars, array( ShareLinks::QUERY_VAR ) ) );
	}

	/**
	 * Admin download URL (with nonce).
	 *
	 * @param string $scope  Scope.
	 * @param int    $id     ID.
	 * @param string $format html|pdf|csv.
	 * @param string $from   From.
	 * @param string $to     To.
	 */
	public static function admin_url( string $scope, int $id, string $format, string $from, string $to ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'scope'  => $scope,
					'id'     => $id,
					'format' => $format,
					'from'   => $from,
					'to'     => $to,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * Admin download handler.
	 */
	public function admin_download(): void {
		if ( ! current_user_can( Capabilities::REPORTS ) ) {
			wp_die( esc_html__( 'You are not allowed to view reports.', 'yoursiteads' ), 403 );
		}
		check_admin_referer( self::ACTION );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified above.
		$scope  = sanitize_key( wp_unslash( $_GET['scope'] ?? 'ad' ) );
		$id     = absint( $_GET['id'] ?? 0 );
		$format = sanitize_key( wp_unslash( $_GET['format'] ?? 'html' ) );
		$from   = sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) );
		$to     = sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) );
		// phpcs:enable
		$this->aggregator->run( 2 );
		$data = $this->builder->build( $scope, $id, $from, $to );
		if ( is_wp_error( $data ) ) {
			wp_die( esc_html( $data->get_error_message() ), 404 );
		}
		$links = array(
			'pdf' => self::admin_url( $scope, $id, 'pdf', $data['period']['from'], $data['period']['to'] ),
			'csv' => self::admin_url( $scope, $id, 'csv', $data['period']['from'], $data['period']['to'] ),
		);
		$this->send( $data, $format, $links );
	}

	/**
	 * Public share-link handler (?yoursiteads_report=TOKEN).
	 */
	public function public_share(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the credential.
		if ( empty( $_GET[ ShareLinks::QUERY_VAR ] ) ) {
			return;
		}
		$token  = sanitize_text_field( wp_unslash( $_GET[ ShareLinks::QUERY_VAR ] ) );
		$format = sanitize_key( wp_unslash( $_GET['format'] ?? 'html' ) );
		// phpcs:enable

		$this->no_cache_headers();
		$response = $this->share_response( $token, $format );
		if ( is_wp_error( $response ) ) {
			$this->error_page( $response );
		}
		$this->emit( $response );
	}

	/**
	 * Build the response for a share token (no output, testable).
	 *
	 * @param string $token  Token.
	 * @param string $format html|pdf|csv.
	 * @return array{body:string, headers:array<string,string>}|WP_Error
	 */
	public function share_response( string $token, string $format ) {
		$link = $this->links->resolve( $token );
		if ( is_wp_error( $link ) ) {
			return $link;
		}
		$this->aggregator->run( 2 );
		[ $from, $to ] = ShareLinks::range( $link );
		$data          = $this->builder->build( $link['scope'], $link['scope_id'], $from, $to );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$this->links->touch( $link['id'] );
		$note = '';
		if ( $link['expires_at'] ) {
			/* translators: %s: expiry date. */
			$note = sprintf( __( 'This shared report link expires on %s.', 'yoursiteads' ), mysql2date( get_option( 'date_format', 'Y-m-d' ), $link['expires_at'] ) );
		}
		return $this->response(
			$data,
			$format,
			array(
				'pdf' => ShareLinks::url( $token, 'pdf' ),
				'csv' => ShareLinks::url( $token, 'csv' ),
			),
			$note
		);
	}

	/**
	 * Headers that keep shared reports private.
	 */
	private function no_cache_headers(): void {
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		header( 'X-Content-Type-Options: nosniff', true );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page-cache plugins.
		}
	}

	/**
	 * Error page and exit.
	 *
	 * @param WP_Error $error Error.
	 */
	private function error_page( WP_Error $error ): void {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 404;
		wp_die( esc_html( $error->get_error_message() ), esc_html__( 'Report unavailable', 'yoursiteads' ), array( 'response' => absint( $status ) ) );
	}

	/**
	 * Build a document response in the requested format.
	 *
	 * @param array<string,mixed>  $data   Data.
	 * @param string               $format Format.
	 * @param array<string,string> $links  Links.
	 * @param string               $note   Note.
	 * @return array{body:string, headers:array<string,string>}
	 */
	public function response( array $data, string $format, array $links, string $note = '' ): array {
		switch ( $format ) {
			case 'csv':
				$body    = $this->csv->export( $data );
				$headers = array(
					'Content-Type'        => 'text/csv; charset=utf-8',
					'Content-Disposition' => 'attachment; filename="' . ReportBuilder::filename( $data, 'csv' ) . '"',
				);
				break;
			case 'pdf':
				$body    = $this->pdf->render( $data );
				$headers = array(
					'Content-Type'        => 'application/pdf',
					'Content-Disposition' => 'attachment; filename="' . ReportBuilder::filename( $data, 'pdf' ) . '"',
				);
				break;
			default:
				$body    = $this->html->render( $data, $links, $note );
				$headers = array( 'Content-Type' => 'text/html; charset=utf-8' );
		}
		$headers['Content-Length'] = (string) strlen( $body );
		return array(
			'body'    => $body,
			'headers' => $headers,
		);
	}

	/**
	 * Output in the requested format and exit.
	 *
	 * @param array<string,mixed>  $data   Data.
	 * @param string               $format Format.
	 * @param array<string,string> $links  Links.
	 * @param string               $note   Note.
	 */
	private function send( array $data, string $format, array $links, string $note = '' ): void {
		$this->no_cache_headers();
		$this->emit( $this->response( $data, $format, $links, $note ) );
	}

	/**
	 * Emit a response and exit.
	 *
	 * @param array{body:string, headers:array<string,string>} $response Response.
	 */
	private function emit( array $response ): void {
		if ( ! headers_sent() ) {
			foreach ( $response['headers'] as $name => $value ) {
				header( $name . ': ' . $value, true );
			}
		}
		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary/escaped document.
		exit;
	}
}
