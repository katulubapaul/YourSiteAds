<?php
/**
 * PSR-4 autoloader. The plugin ships without a Composer runtime dependency so
 * it can be installed through the standard WordPress plugin uploader.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal PSR-4 autoloader.
 */
final class Autoloader {

	/**
	 * Register the autoloader for a namespace prefix.
	 *
	 * @param string $prefix   Namespace prefix with trailing backslash.
	 * @param string $base_dir Base directory with trailing slash.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class_name ) use ( $prefix, $base_dir ): void {
				$len = strlen( $prefix );
				if ( 0 !== strncmp( $prefix, $class_name, $len ) ) {
					return;
				}
				$relative = substr( $class_name, $len );
				$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		);
	}
}
