<?php
/**
 * Deactivation.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tables and private artifacts stay until uninstall.
 */
class Deactivator {

	public static function deactivate(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'znms_backup_schedule' );
		}
	}
}
