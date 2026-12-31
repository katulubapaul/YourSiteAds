<?php
/**
 * Plugin bootstrap and service wiring.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Core;

use YourSiteAds\Admin\Menu;
use YourSiteAds\Ads\AdRenderer;
use YourSiteAds\Ads\AdRepository;
use YourSiteAds\Ads\AdService;
use YourSiteAds\Advertisers\AdvertiserRepository;
use YourSiteAds\Advertisers\AdvertiserService;
use YourSiteAds\Analytics\Aggregator;
use YourSiteAds\Analytics\Retention;
use YourSiteAds\Analytics\StatsQuery;
use YourSiteAds\Campaigns\CampaignRepository;
use YourSiteAds\Campaigns\CampaignService;
use YourSiteAds\Delivery\DeliveryIndex;
use YourSiteAds\Delivery\DeliveryService;
use YourSiteAds\Delivery\Engine;
use YourSiteAds\Delivery\StrategyRegistry;
use YourSiteAds\Frontend\Assets;
use YourSiteAds\Optimization\OptimizationLog;
use YourSiteAds\Optimization\Optimizer;
use YourSiteAds\Placements\Block;
use YourSiteAds\Placements\Locations;
use YourSiteAds\Placements\PlacementRepository;
use YourSiteAds\Placements\PlacementService;
use YourSiteAds\Placements\Shortcode;
use YourSiteAds\Placements\SlotRenderer;
use YourSiteAds\Placements\Widget;
use YourSiteAds\Reports\CsvExporter;
use YourSiteAds\Reports\HtmlReport;
use YourSiteAds\Reports\PdfRenderer;
use YourSiteAds\Reports\ReportBuilder;
use YourSiteAds\Reports\ReportController;
use YourSiteAds\Reports\ShareLinks;
use YourSiteAds\Rest;
use YourSiteAds\Settings\Settings;
use YourSiteAds\Tracking\Tracker;
use YourSiteAds\Tracking\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin object. Construct services once and expose typed accessors.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	public readonly Settings $settings;
	public readonly AdRepository $ads;
	public readonly CampaignRepository $campaigns;
	public readonly AdvertiserRepository $advertisers;
	public readonly PlacementRepository $placements;
	public readonly AdService $ad_service;
	public readonly CampaignService $campaign_service;
	public readonly AdvertiserService $advertiser_service;
	public readonly PlacementService $placement_service;
	public readonly StrategyRegistry $strategies;
	public readonly DeliveryIndex $index;
	public readonly Engine $engine;
	public readonly AdRenderer $renderer;
	public readonly DeliveryService $delivery;
	public readonly Assets $assets;
	public readonly SlotRenderer $slot_renderer;
	public readonly Visitor $visitor;
	public readonly Tracker $tracker;
	public readonly Aggregator $aggregator;
	public readonly Retention $retention;
	public readonly StatsQuery $stats;
	public readonly ReportBuilder $reports;
	public readonly ShareLinks $share_links;
	public readonly Optimizer $optimizer;
	public readonly OptimizationLog $optimization_log;
	public readonly Cron $cron;

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot(): void {
		if ( null !== self::$instance ) {
			return;
		}
		self::$instance = new self();
		self::$instance->hooks();
		/**
		 * Fires when YourSiteAds is fully loaded.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'yoursiteads_loaded', self::$instance );
	}

	/**
	 * Instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::boot();
		}
		return self::$instance;
	}

	/**
	 * Wire services.
	 */
	private function __construct() {
		$this->settings           = new Settings();
		$this->ads                = new AdRepository();
		$this->campaigns          = new CampaignRepository();
		$this->advertisers        = new AdvertiserRepository();
		$this->placements         = new PlacementRepository();
		$this->ad_service         = new AdService( $this->ads, $this->campaigns, $this->advertisers, $this->placements );
		$this->campaign_service   = new CampaignService( $this->campaigns, $this->advertisers, $this->ads );
		$this->advertiser_service = new AdvertiserService( $this->advertisers, $this->campaigns, $this->ads );
		$this->strategies         = new StrategyRegistry( $this->settings );
		$this->placement_service  = new PlacementService( $this->placements, $this->ads, $this->strategies, $this->settings );
		$this->index              = new DeliveryIndex( $this->ads, $this->campaigns, $this->placements );
		$this->engine             = new Engine( $this->index, $this->strategies, $this->settings );
		$this->renderer           = new AdRenderer( $this->settings );
		$this->delivery           = new DeliveryService( $this->engine, $this->index, $this->renderer, $this->settings );
		$this->assets             = new Assets( $this->settings );
		$this->slot_renderer      = new SlotRenderer( $this->delivery, $this->placements, $this->assets, $this->settings );
		$this->visitor            = new Visitor( $this->settings );
		$this->tracker            = new Tracker( $this->settings, $this->visitor, $this->ads );
		$this->aggregator         = new Aggregator();
		$this->retention          = new Retention( $this->settings );
		$this->stats              = new StatsQuery();
		$this->reports            = new ReportBuilder( $this->stats, $this->ads, $this->campaigns, $this->advertisers );
		$this->share_links        = new ShareLinks();
		$this->optimizer          = new Optimizer( $this->stats, $this->ads, $this->placements, $this->settings );
		$this->optimization_log   = new OptimizationLog( $this->optimizer, $this->ads, $this->placements );
		$this->cron               = new Cron( $this->aggregator, $this->retention, $this->optimization_log, $this->settings );
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		// Translations and upgrades run on init: since WordPress 6.7 translating
		// strings earlier triggers a "_load_textdomain_just_in_time" notice.
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
		add_action( 'init', array( Installer::class, 'maybe_upgrade' ), 1 );

		add_filter( 'user_has_cap', array( Capabilities::class, 'map_caps' ) );
		add_action( 'wp_initialize_site', array( Installer::class, 'new_site' ), 20 );
		add_action( 'yoursiteads_settings_updated', array( $this->settings, 'flush' ) );

		$this->index->register();
		( new Privacy() )->register();
		( new SiteHealth( $this->settings, $this->aggregator ) )->register();
		$this->cron->register();
		$this->assets->register();
		( new Locations( $this->index, $this->slot_renderer, $this->settings ) )->register();
		( new Shortcode( $this->slot_renderer ) )->register();
		( new Block( $this->slot_renderer ) )->register();
		add_action( 'widgets_init', static fn () => register_widget( Widget::class ) );

		( new ReportController( $this->reports, new CsvExporter(), new PdfRenderer(), new HtmlReport(), $this->share_links, $this->aggregator ) )->register();

		add_action( 'rest_api_init', array( $this, 'rest' ) );
		( new \YourSiteAds\Frontend\AjaxEndpoints( $this->public_controller() ) )->register();

		if ( is_admin() ) {
			( new Menu( $this->settings ) )->register();
		}
		add_filter( 'plugin_action_links_' . plugin_basename( YOURSITEADS_FILE ), array( $this, 'action_links' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'yoursiteads', new \YourSiteAds\Cli\Commands( $this ) );
		}
	}

	/**
	 * Load bundled translations. Translations from translate.wordpress.org in
	 * wp-content/languages are loaded by WordPress automatically and take precedence.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'yoursiteads', false, dirname( plugin_basename( YOURSITEADS_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- needed for installs outside WordPress.org.
	}

	/**
	 * Register REST controllers.
	 */
	public function rest(): void {
		$controllers = array(
			new Rest\AdsController( $this->ad_service, $this->ads, $this->renderer ),
			new Rest\CrudController( 'campaigns', $this->campaign_service, $this->campaigns, 'campaign_id' ),
			new Rest\CrudController( 'advertisers', $this->advertiser_service, $this->advertisers, 'advertiser_id' ),
			new Rest\PlacementsController( $this->placement_service, $this->placements, $this->engine ),
			new Rest\AnalyticsController( $this->stats, $this->aggregator, $this->ads, $this->placements, $this->campaigns, $this->advertisers, $this->optimizer ),
			new Rest\ReportsController( $this->reports, $this->share_links, $this->aggregator, $this->settings ),
			new Rest\OptimizationController( $this->optimizer, $this->optimization_log, $this->aggregator ),
			new Rest\SettingsController( $this->settings, $this->strategies, $this->aggregator, $this->retention, $this->index ),
			$this->public_controller(),
		);
		foreach ( $controllers as $controller ) {
			$controller->routes();
		}
	}

	/**
	 * Public delivery/tracking controller (shared by REST and admin-ajax).
	 */
	public function public_controller(): Rest\PublicController {
		static $controller = null;
		if ( null === $controller ) {
			$controller = new Rest\PublicController( $this->delivery, $this->tracker, $this->settings );
		}
		return $controller;
	}

	/**
	 * Plugin list links.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ): array {
		$links   = (array) $links;
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=yoursiteads-settings' ) ) . '">' . esc_html__( 'Settings', 'yoursiteads' ) . '</a>';
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=yoursiteads-docs' ) ) . '">' . esc_html__( 'Docs', 'yoursiteads' ) . '</a>';
		return $links;
	}

	/**
	 * Slot renderer accessor (template functions, widget).
	 */
	public function slots(): SlotRenderer {
		return $this->slot_renderer;
	}

	/**
	 * Placement repository accessor.
	 */
	public function placement_repository(): PlacementRepository {
		return $this->placements;
	}
}
