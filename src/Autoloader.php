<?php
/**
 * PSR-4 autoloader for Zunnesco\MigrationStudio.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps Zunnesco\MigrationStudio\* to src/.
 */
class Autoloader {

	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * @param string $class Fully qualified class name.
	 */
	public static function load( string $class ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$base     = defined( 'ZNMS_PLUGIN_DIR' ) ? ZNMS_PLUGIN_DIR : dirname( __DIR__ ) . '/';
		$path     = $base . 'src/' . $relative . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
