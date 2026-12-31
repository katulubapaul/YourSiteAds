<?php
/**
 * Admin menu and React app loader.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Admin;

use YourWordpressAd\Core\Capabilities;
use YourWordpressAd\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu.
 */
class Menu {

	public const SLUG = 'ywa';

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
			'overview'     => array( __( 'Overview', 'yourwordpressad' ), Capabilities::REPORTS ),
			'ads'          => array( __( 'Advertisements', 'yourwordpressad' ), Capabilities::REPORTS ),
			'campaigns'    => array( __( 'Campaigns', 'yourwordpressad' ), Capabilities::REPORTS ),
			'advertisers'  => array( __( 'Advertisers', 'yourwordpressad' ), Capabilities::REPORTS ),
			'placements'   => array( __( 'Placements', 'yourwordpressad' ), Capabilities::REPORTS ),
			'analytics'    => array( __( 'Analytics', 'yourwordpressad' ), Capabilities::REPORTS ),
			'reports'      => array( __( 'Reports', 'yourwordpressad' ), Capabilities::REPORTS ),
			'optimization' => array( __( 'Optimization', 'yourwordpressad' ), Capabilities::REPORTS ),
			'settings'     => array( __( 'Settings', 'yourwordpressad' ), Capabilities::MANAGE ),
			'docs'         => array( __( 'Documentation', 'yourwordpressad' ), Capabilities::REPORTS ),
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
		$icon          = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M3 3h14a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-5l-4 3v-3H3a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm2 3v5h2V6H5zm4 2v3h2V8H9zm4-1v4h2V7h-2z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->hooks[] = (string) add_menu_page( 'YourWordpressAd', 'YourWordpressAd', Capabilities::REPORTS, self::SLUG, array( $this, 'render' ), $icon, 58 );
		foreach ( self::pages() as $key => [ $title, $cap ] ) {
			$this->hooks[] = (string) add_submenu_page( self::SLUG, $title . ' ‹ YourWordpressAd', $title, $cap, self::slug( $key ), array( $this, 'render' ) );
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
			$classes .= ' ywa-admin-screen';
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
		$asset_file = YWA_PATH . 'build/admin.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-url' ),
			'version'      => YWA_VERSION,
		);
		wp_enqueue_media();
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( 'ywa-front-preview', YWA_URL . 'assets/css/front.css', array(), YWA_VERSION );
		wp_enqueue_style( 'ywa-admin', YWA_URL . 'build/admin.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'ywa-admin', 'rtl', 'replace' ); // Loads build/admin-rtl.css for right-to-left languages.
		wp_enqueue_script( 'ywa-admin', YWA_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'ywa-admin', 'yourwordpressad', YWA_PATH . 'languages' );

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
			'ywa-admin',
			'window.ywaAdmin=' . wp_json_encode(
				array(
					'page'       => $this->current(),
					'pages'      => $pages,
					'adminUrl'   => admin_url( 'admin.php' ),
					'siteUrl'    => home_url( '/' ),
					'version'    => YWA_VERSION,
					'canManage'  => current_user_can( Capabilities::MANAGE ),
					'mode'       => $this->settings->get( 'delivery_mode' ),
					'dateFormat' => get_option( 'date_format' ),
					'locale'     => str_replace( '_', '-', get_user_locale() ),
					'today'      => \YourWordpressAd\Core\Clock::today(),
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
			'<div class="wrap ywa-wrap"><div id="ywa-admin-root" data-page="%s"><div class="ywa-boot"><span class="spinner is-active"></span> %s</div></div><noscript>%s</noscript></div>',
			esc_attr( $this->current() ),
			esc_html__( 'Loading YourWordpressAd…', 'yourwordpressad' ),
			esc_html__( 'The YourWordpressAd dashboard requires JavaScript.', 'yourwordpressad' )
		);
	}
}
