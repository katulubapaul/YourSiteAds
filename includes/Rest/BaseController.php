<?php
/**
 * Shared REST helpers.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use YourSiteAds\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Base controller.
 */
abstract class BaseController {

	public const NS = 'yoursiteads/v1';

	/**
	 * Register routes.
	 */
	abstract public function routes(): void;

	/**
	 * Permission: manage ads.
	 */
	public function can_manage(): bool|WP_Error {
		if ( current_user_can( Capabilities::MANAGE ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage advertisements.', 'yoursiteads' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Permission: view reports.
	 */
	public function can_report(): bool|WP_Error {
		if ( current_user_can( Capabilities::REPORTS ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'You are not allowed to view reports.', 'yoursiteads' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Convert service results to responses.
	 *
	 * @param mixed $result Result or WP_Error.
	 * @param int   $status Success status.
	 */
	protected function respond( $result, int $status = 200 ): WP_REST_Response|WP_Error {
		if ( is_wp_error( $result ) ) {
			return $this->error( $result );
		}
		return new WP_REST_Response( $result, $status );
	}

	/**
	 * Normalize WP_Error for REST (adds field errors map).
	 *
	 * @param WP_Error $error Error.
	 */
	protected function error( WP_Error $error ): WP_Error {
		$fields = array();
		foreach ( $error->get_error_codes() as $code ) {
			$fields[ $code ] = $error->get_error_message( $code );
		}
		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : array();
		return new WP_Error(
			'yoursiteads_validation_failed' === $error->get_error_code() ? 'yoursiteads_validation_failed' : $error->get_error_code(),
			implode( ' ', array_unique( $error->get_error_messages() ) ),
			array_merge(
				array( 'status' => 400 ),
				$data,
				array( 'fields' => $fields )
			)
		);
	}

	/**
	 * Request body params (JSON or form).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	protected function body( WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		if ( is_array( $json ) && $json ) {
			return $json;
		}
		return (array) $request->get_body_params();
	}

	/**
	 * Common list args.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	protected function list_args(): array {
		return array(
			'page'     => array(
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'type'              => 'integer',
				'default'           => 20,
				'minimum'           => 0,
				'maximum'           => 500,
				'sanitize_callback' => 'absint',
			),
			'search'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'  => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'order'    => array(
				'type' => 'string',
				'enum' => array( 'asc', 'desc', 'ASC', 'DESC' ),
			),
		);
	}

	/**
	 * Paginated list response with headers.
	 *
	 * @param array{items: array<int,mixed>, total: int} $result   Result.
	 * @param int                                        $per_page Per page.
	 */
	protected function paginated( array $result, int $per_page ): WP_REST_Response {
		$response = new WP_REST_Response( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) ( $per_page > 0 ? (int) ceil( $result['total'] / $per_page ) : 1 ) );
		return $response;
	}

	/**
	 * ID route arg.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	protected function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}
}
