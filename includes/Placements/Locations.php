<?php
/**
 * Automatic placement locations (header, content, sidebar, footer).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Placements;

use YourWordpressAd\Delivery\DeliveryIndex;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks placements into theme output.
 */
class Locations {

	/**
	 * Sidebars that already received their placements in this request.
	 *
	 * @var array<string,bool>
	 */
	private array $sidebar_done = array();

	public function __construct(
		private DeliveryIndex $index,
		private SlotRenderer $slots,
		private Settings $settings
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_body_open', array( $this, 'header' ), 5 );
		add_action( 'wp_footer', array( $this, 'footer' ), 5 );
		add_filter( 'the_content', array( $this, 'content' ), 20 );
		add_action( 'dynamic_sidebar_before', array( $this, 'sidebar_before' ), 10, 2 );
		add_action( 'dynamic_sidebar_after', array( $this, 'sidebar_after' ), 10, 2 );
	}

	/**
	 * Active placements at a location.
	 *
	 * @param string $location Location.
	 * @return array<int,array<string,mixed>>
	 */
	public function at( string $location ): array {
		return array_values(
			array_filter(
				$this->index->index()['placements'],
				static fn ( $p ) => $p['location'] === $location && 'active' === $p['status']
			)
		);
	}

	/**
	 * Header.
	 */
	public function header(): void {
		foreach ( $this->at( 'header' ) as $p ) {
			echo $this->slots->placement( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Footer.
	 */
	public function footer(): void {
		foreach ( $this->at( 'footer' ) as $p ) {
			echo $this->slots->placement( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Whether a content placement applies to the current main-loop post.
	 *
	 * @param array<string,mixed> $placement Placement.
	 */
	private function content_applies( array $placement ): bool {
		$types = (array) ( $placement['settings']['post_types'] ?? array() );
		if ( ! $types ) {
			$types = (array) $this->settings->get( 'content_post_types' );
		}
		$singular_only = $placement['settings']['singular'] ?? true;
		if ( $singular_only ) {
			return is_singular( $types );
		}
		return in_array( get_post_type(), $types, true );
	}

	/**
	 * Content filter.
	 *
	 * @param string $content Content.
	 */
	public function content( $content ) {
		if ( ! is_string( $content ) || ! in_the_loop() || ! is_main_query() || doing_filter( 'get_the_excerpt' ) || post_password_required() ) {
			return $content;
		}
		foreach ( $this->at( 'before_content' ) as $p ) {
			if ( $this->content_applies( $p ) ) {
				$content = $this->slots->placement( $p ) . $content;
			}
		}
		foreach ( $this->at( 'between_content' ) as $p ) {
			if ( $this->content_applies( $p ) ) {
				$content = self::insert_after_paragraph( $content, $this->slots->placement( $p ), (int) $p['paragraph'] );
			}
		}
		foreach ( $this->at( 'after_content' ) as $p ) {
			if ( $this->content_applies( $p ) ) {
				$content .= $this->slots->placement( $p );
			}
		}
		return $content;
	}

	/**
	 * Insert markup after the Nth closing paragraph tag. If the content has fewer
	 * paragraphs the markup is not inserted (no ads glued to short posts).
	 *
	 * @param string $content   Content.
	 * @param string $insert    Markup.
	 * @param int    $paragraph Paragraph number (1-based).
	 */
	public static function insert_after_paragraph( string $content, string $insert, int $paragraph ): string {
		if ( '' === $insert ) {
			return $content;
		}
		$parts = preg_split( '#(</p>)#i', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $content;
		}
		$count = 0;
		$out   = '';
		$done  = false;
		foreach ( $parts as $part ) {
			$out .= $part;
			if ( ! $done && 0 === strcasecmp( $part, '</p>' ) ) {
				++$count;
				if ( $count === $paragraph ) {
					$out .= $insert;
					$done = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Placements for a sidebar.
	 *
	 * @param string $index    Sidebar ID.
	 * @param string $position before|after.
	 * @return array<int,array<string,mixed>>
	 */
	private function sidebar_placements( string $index, string $position ): array {
		$key = $index . ':' . $position;
		if ( isset( $this->sidebar_done[ $key ] ) ) {
			return array();
		}
		$this->sidebar_done[ $key ] = true;
		$unbound_used               = ! empty( $this->sidebar_done[ '*:' . $position ] );
		$list                       = array();
		foreach ( $this->at( 'sidebar' ) as $p ) {
			$sidebar = (string) ( $p['settings']['sidebar_id'] ?? '' );
			$pos     = (string) ( $p['settings']['sidebar_pos'] ?? 'before' );
			if ( $pos !== $position ) {
				continue;
			}
			// A placement without a chosen sidebar appears in the first sidebar rendered on the page.
			if ( $sidebar === $index || ( '' === $sidebar && ! $unbound_used ) ) {
				$list[] = $p;
				if ( '' === $sidebar ) {
					$this->sidebar_done[ '*:' . $position ] = true;
				}
			}
		}
		return $list;
	}

	/**
	 * Before sidebar.
	 *
	 * @param string $index      Sidebar ID.
	 * @param bool   $has_widgets Whether the sidebar has widgets.
	 */
	public function sidebar_before( $index, $has_widgets = true ): void {
		if ( is_admin() ) {
			return;
		}
		foreach ( $this->sidebar_placements( (string) $index, 'before' ) as $p ) {
			echo $this->slots->placement( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * After sidebar.
	 *
	 * @param string $index       Sidebar ID.
	 * @param bool   $has_widgets Whether the sidebar has widgets.
	 */
	public function sidebar_after( $index, $has_widgets = true ): void {
		if ( is_admin() ) {
			return;
		}
		foreach ( $this->sidebar_placements( (string) $index, 'after' ) as $p ) {
			echo $this->slots->placement( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
