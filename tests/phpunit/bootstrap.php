<?php
/**
 * PHPUnit bootstrap (WordPress integration test suite).
 *
 * Set WP_TESTS_DIR to the WordPress PHPUnit library (see bin/install-wp-tests.sh).
 *
 * @package YourSiteAds
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}
if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$_tests_dir}/includes/functions.php. Run bin/install-wp-tests.sh or set WP_TESTS_DIR." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );

require_once "{$_tests_dir}/includes/functions.php";

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/yoursiteads.php';
	}
);

// Install tables once the plugin is loaded (activation hooks do not run in the test suite).
tests_add_filter(
	'plugins_loaded',
	static function () {
		\YourSiteAds\Core\Installer::install_site();
	},
	5
);

// Tests run inside DB transactions; never let the aggregator open its own.
tests_add_filter( 'yoursiteads_aggregation_use_transaction', '__return_false' );
tests_add_filter( 'yoursiteads_aggregation_settle_seconds', '__return_zero' );

require "{$_tests_dir}/includes/bootstrap.php";
require __DIR__ . '/TestCase.php';
