<?php
/**
 * Plugin Name:       YourWordpressAd
 * Plugin URI:        https://github.com/katulubapaul/YourWordpressAds
 * Description:       Your Website. Your Advertisements. Your Analytics. Create, deliver, target, track and optimize your own advertisements without third-party ad networks.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            YourWordpressAd Contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       yourwordpressad
 * Domain Path:       /languages
 *
 * @package YourWordpressAd
 */

defined( 'ABSPATH' ) || exit;

define( 'YWA_VERSION', '1.0.0' );
define( 'YWA_DB_VERSION', '1.0.0' );
define( 'YWA_FILE', __FILE__ );
define( 'YWA_PATH', plugin_dir_path( __FILE__ ) );
define( 'YWA_URL', plugin_dir_url( __FILE__ ) );
define( 'YWA_MIN_PHP', '8.1' );
define( 'YWA_MIN_WP', '6.5' );

if ( version_compare( PHP_VERSION, YWA_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			/* translators: %s: required PHP version. */
			echo esc_html( sprintf( __( 'YourWordpressAd requires PHP %s or newer.', 'yourwordpressad' ), YWA_MIN_PHP ) );
			echo '</p></div>';
		}
	);
	return;
}

require_once YWA_PATH . 'includes/Core/Autoloader.php';
\YourWordpressAd\Core\Autoloader::register( 'YourWordpressAd\\', YWA_PATH . 'includes/' );
require_once YWA_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, array( \YourWordpressAd\Core\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \YourWordpressAd\Core\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \YourWordpressAd\Core\Plugin::class, 'boot' ) );
