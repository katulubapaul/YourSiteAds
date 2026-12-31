<?php
/**
 * Plugin Name:       YourSiteAds
 * Plugin URI:        https://github.com/katulubapaul/YourWordpressAds
 * Description:       Sell and run your own advertisements: banners, text and HTML ads with smart rotation, targeting, privacy-friendly analytics, PDF/CSV reports and secure share links for advertisers. No ad network required.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Katuluba Paul
 * Author URI:        https://github.com/katulubapaul
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       yoursiteads
 * Domain Path:       /languages
 *
 * YourSiteAds is free software: you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation, either version 2 of the License, or (at your option) any later
 * version. It is distributed WITHOUT ANY WARRANTY; see the GNU General Public
 * License for more details.
 *
 * Copyright (C) 2026 Katuluba Paul
 *
 * @package YourSiteAds
 */

defined( 'ABSPATH' ) || exit;

define( 'YOURSITEADS_VERSION', '1.0.0' );
define( 'YOURSITEADS_DB_VERSION', '1.0.0' );
define( 'YOURSITEADS_FILE', __FILE__ );
define( 'YOURSITEADS_PATH', plugin_dir_path( __FILE__ ) );
define( 'YOURSITEADS_URL', plugin_dir_url( __FILE__ ) );
define( 'YOURSITEADS_MIN_PHP', '8.1' );
define( 'YOURSITEADS_MIN_WP', '6.5' );

if ( version_compare( PHP_VERSION, YOURSITEADS_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			/* translators: %s: required PHP version. */
			echo esc_html( sprintf( __( 'YourSiteAds requires PHP %s or newer.', 'yoursiteads' ), YOURSITEADS_MIN_PHP ) );
			echo '</p></div>';
		}
	);
	return;
}

require_once YOURSITEADS_PATH . 'includes/Core/Autoloader.php';
\YourSiteAds\Core\Autoloader::register( 'YourSiteAds\\', YOURSITEADS_PATH . 'includes/' );
require_once YOURSITEADS_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, array( \YourSiteAds\Core\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \YourSiteAds\Core\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \YourSiteAds\Core\Plugin::class, 'boot' ) );
