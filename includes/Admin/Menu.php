<?php
/**
 * Admin menu and React app loader.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Admin;

use YourSiteAds\Core\Capabilities;
use YourSiteAds\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu.
 */
class Menu {

	public const SLUG = 'yoursiteads';

	/**
	 * Page hook suffixes.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	public function __construct( private Settings $settings ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Pages: slug => [title, capability].
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function pages(): array {
		return array(
			'overview'     => array( __( 'Overview', 'yoursiteads' ), Capabilities::REPORTS ),
			'ads'          => array( __( 'Advertisements', 'yoursiteads' ), Capabilities::REPORTS ),
			'campaigns'    => array( __( 'Campaigns', 'yoursiteads' ), Capabilities::REPORTS ),
			'advertisers'  => array( __( 'Advertisers', 'yoursiteads' ), Capabilities::REPORTS ),
			'placements'   => array( __( 'Placements', 'yoursiteads' ), Capabilities::REPORTS ),
			'analytics'    => array( __( 'Analytics', 'yoursiteads' ), Capabilities::REPORTS ),
			'reports'      => array( __( 'Reports', 'yoursiteads' ), Capabilities::REPORTS ),
			'optimization' => array( __( 'Optimization', 'yoursiteads' ), Capabilities::REPORTS ),
			'settings'     => array( __( 'Settings', 'yoursiteads' ), Capabilities::MANAGE ),
			'docs'         => array( __( 'Documentation', 'yoursiteads' ), Capabilities::REPORTS ),
		);
	}

	/**
	 * Admin page slug for a page key.
	 *
	 * @param string $page Page key.
	 */
	public static function slug( string $page ): string {
		return 'overview' === $page ? self::SLUG : self::SLUG . '-' . $page;
	}

	/**
	 * Register menu.
	 */
	public function menu(): void {
		$icon          = 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( YOURSITEADS_PATH . 'assets/images/menu-icon.svg' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, required format for menu icons.
		$this->hooks[] = (string) add_menu_page( 'YourSiteAds', 'YourSiteAds', Capabilities::REPORTS, self::SLUG, array( $this, 'render' ), $icon, 58 );
		foreach ( self::pages() as $key => [ $title, $cap ] ) {
			$this->hooks[] = (string) add_submenu_page( self::SLUG, $title . ' ‹ YourSiteAds', $title, $cap, self::slug( $key ), array( $this, 'render' ) );
		}
	}

	/**
	 * Current page key.
	 */
	private function current(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( array_keys( self::pages() ) as $key ) {
			if ( self::slug( $key ) === $page ) {
				return $key;
			}
		}
		return 'overview';
	}

	/**
	 * Whether this is a plugin screen.
	 *
	 * @param string $hook Hook suffix.
	 */
	private function is_plugin_screen( string $hook ): bool {
		return in_array( $hook, $this->hooks, true );
	}

	/**
	 * Body class.
	 *
	 * @param string $classes Classes.
	 */
	public function body_class( $classes ): string {
		$screen = get_current_screen();
		if ( $screen && $this->is_plugin_screen( (string) $screen->id ) ) {
			$classes .= ' ysa-admin-screen';
		}
		return (string) $classes;
	}

	/**
	 * Enqueue the React app on plugin screens only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ): void {
		if ( ! $this->is_plugin_screen( (string) $hook ) ) {
			return;
		}
		$asset_file = YOURSITEADS_PATH . 'build/admin.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-url' ),
			'version'      => YOURSITEADS_VERSION,
		);
		wp_enqueue_media();
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( 'yoursiteads-front-preview', YOURSITEADS_URL . 'assets/css/front.css', array(), YOURSITEADS_VERSION );
		wp_enqueue_style( 'yoursiteads-admin', YOURSITEADS_URL . 'build/admin.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'yoursiteads-admin', 'rtl', 'replace' ); // Loads build/admin-rtl.css for right-to-left languages.
		wp_enqueue_script( 'yoursiteads-admin', YOURSITEADS_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'yoursiteads-admin', 'yoursiteads', YOURSITEADS_PATH . 'languages' );

		$pages = array();
		foreach ( self::pages() as $key => [ $title, $cap ] ) {
			if ( current_user_can( $cap ) ) {
				$pages[] = array(
					'key'   => $key,
					'title' => $title,
					'url'   => admin_url( 'admin.php?page=' . self::slug( $key ) ),
				);
			}
		}
		wp_add_inline_script(
			'yoursiteads-admin',
			'window.yourSiteAdsAdmin=' . wp_json_encode(
				array(
					'page'       => $this->current(),
					'pages'      => $pages,
					'adminUrl'   => admin_url( 'admin.php' ),
					'siteUrl'    => home_url( '/' ),
					'version'    => YOURSITEADS_VERSION,
					'logo'       => YOURSITEADS_URL . 'assets/images/icon.svg',
					'canManage'  => current_user_can( Capabilities::MANAGE ),
					'mode'       => $this->settings->get( 'delivery_mode' ),
					'dateFormat' => get_option( 'date_format' ),
					'locale'     => str_replace( '_', '-', get_user_locale() ),
					'today'      => \YourSiteAds\Core\Clock::today(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Render the app root.
	 */
	public function render(): void {
		printf(
			'<div class="wrap ysa-wrap"><div id="ysa-admin-root" data-page="%s"><div class="ysa-boot"><span class="spinner is-active"></span> %s</div></div><noscript>%s</noscript></div>',
			esc_attr( $this->current() ),
			esc_html__( 'Loading YourSiteAds…', 'yoursiteads' ),
			esc_html__( 'The YourSiteAds dashboard requires JavaScript.', 'yoursiteads' )
		);
	}
}
