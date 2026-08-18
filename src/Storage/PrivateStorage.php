<?php
/**
 * Private artifacts in wp-content/uploads/zun-migration-studio/.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Packages and backups stay off public listing when possible.
 */
class PrivateStorage {

	public static function dir(): string {
		if ( defined( 'ZNMS_TEST_STORAGE' ) && ZNMS_TEST_STORAGE ) {
			return rtrim( (string) ZNMS_TEST_STORAGE, '/\\' );
		}
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir();
			$base    = isset( $uploads['basedir'] ) ? $uploads['basedir'] : sys_get_temp_dir();
		} else {
			$base = sys_get_temp_dir();
		}

		$folder = defined( 'ZNMS_UPLOAD_DIR' ) ? ZNMS_UPLOAD_DIR : 'zun-migration-studio';

		return rtrim( $base, '/\\' ) . DIRECTORY_SEPARATOR . $folder;
	}

	public static function ensure_dir(): string {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			if ( function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $dir );
			} else {
				mkdir( $dir, 0755, true );
			}
		}

		$ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
		if ( ! file_exists( $ht ) ) {
			file_put_contents( $ht, "Deny from all\n" );
		}
		$idx = $dir . DIRECTORY_SEPARATOR . 'index.php';
		if ( ! file_exists( $idx ) ) {
			file_put_contents( $idx, "<?php\n// Silence is golden.\n" );
		}

		return $dir;
	}

	public static function is_owned( string $path ): bool {
		$root = realpath( self::dir() );
		$real = realpath( $path );

		return $root && $real && 0 === strpos( str_replace( '\\', '/', $real ), str_replace( '\\', '/', $root ) );
	}
}
