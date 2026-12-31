<?php
/**
 * WordPress privacy tools integration.
 *
 * - Suggests privacy-policy text (Settings → Privacy → Policy Guide).
 * - Exports and erases advertiser contact data by email address
 *   (Tools → Export / Erase Personal Data). Visitor events contain no
 *   personal data, so there is nothing to export for visitors.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Core;

use YourWordpressAd\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy integration.
 */
class Privacy {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'YourWordpressAd does not store IP addresses, user agents or other personal data about visitors. Adjust the text below if you enabled "Respect Do Not Track" or geographic targeting.', 'yourwordpressad' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'yourwordpressad' ) . ' </strong>';
		$content .= esc_html__( 'This site shows its own advertisements. To count how often ads are seen and clicked, and to filter automated traffic, a temporary anonymous code is calculated from your IP address and browser. The code changes every day and cannot be used to identify you. Your IP address is not stored. A cookie named ywa_fc may record how many times you have seen each ad today so that the same ad is not shown too often; it expires at midnight and contains no identifier.', 'yourwordpressad' ) . '</p>';
		wp_add_privacy_policy_content( 'YourWordpressAd', wp_kses_post( wpautop( $content, false ) ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array<string,array<string,mixed>> $exporters Exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public function exporters( $exporters ): array {
		$exporters                    = (array) $exporters;
		$exporters['yourwordpressad'] = array(
			'exporter_friendly_name' => __( 'YourWordpressAd advertiser records', 'yourwordpressad' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array<string,array<string,mixed>> $erasers Erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public function erasers( $erasers ): array {
		$erasers                    = (array) $erasers;
		$erasers['yourwordpressad'] = array(
			'eraser_friendly_name' => __( 'YourWordpressAd advertiser records', 'yourwordpressad' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Advertiser rows with this email.
	 *
	 * @param string $email Email.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( string $email ): array {
		global $wpdb;
		if ( ! is_email( $email ) ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Tables::advertisers(), $email ), ARRAY_A );
	}

	/**
	 * Export.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{data: array<int,array<string,mixed>>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		$data = array();
		foreach ( $this->rows( (string) $email ) as $row ) {
			$fields = array();
			foreach ( array(
				'name'         => __( 'Advertiser', 'yourwordpressad' ),
				'contact_name' => __( 'Contact person', 'yourwordpressad' ),
				'email'        => __( 'Email', 'yourwordpressad' ),
				'phone'        => __( 'Phone', 'yourwordpressad' ),
				'website'      => __( 'Website', 'yourwordpressad' ),
				'notes'        => __( 'Notes', 'yourwordpressad' ),
			) as $key => $label ) {
				if ( '' !== (string) $row[ $key ] ) {
					$fields[] = array(
						'name'  => $label,
						'value' => (string) $row[ $key ],
					);
				}
			}
			$data[] = array(
				'group_id'    => 'yourwordpressad-advertisers',
				'group_label' => __( 'Advertiser records', 'yourwordpressad' ),
				'item_id'     => 'ywa-advertiser-' . (int) $row['id'],
				'data'        => $fields,
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase: anonymise contact fields, keep the advertiser and its statistics.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email, $page = 1 ): array {
		global $wpdb;
		$removed = false;
		foreach ( $this->rows( (string) $email ) as $row ) {
			$wpdb->update(
				Tables::advertisers(),
				array(
					'contact_name' => '',
					'email'        => '',
					'phone'        => '',
					'notes'        => '',
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $removed ? array( __( 'Advertiser contact details were removed. The advertiser name and its advertising statistics were kept.', 'yourwordpressad' ) ) : array(),
			'done'           => true,
		);
	}
}
