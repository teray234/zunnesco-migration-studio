<?php
/**
 * Plugin Name: Zunnesco WordPress Migration & Clone Studio
 * Plugin URI:  https://github.com/teray234/zunnesco-migration-studio
 * Description: Standalone migration, clone, backup, and staging studio. Every job is a durable, resumable workflow. Core 1.0.0 is the first sellable project → preflight → package / clone rehearsal slice.
 * Version:     1.0.0
 * Author:      zunnesco-dev
 * Author URI:  https://github.com/zunnesco-dev
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: zunnesco-migration-studio
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 *
 * Never delete or modify the source unless the user explicitly
 * requests an authorized source-side action. Default = source preserved.
 *
 * Serialized-safe replace only. Never blind-replace serialized PHP.
 * Do not claim unverified success. Do not run arbitrary shell or SQL.
 *
 * AI is 501 unless zunnesco_ai() exists. AI cannot execute or approve
 * destructive ops. No credentials in prompts.
 *
 * Hosting Manager is a separate product. This plugin reuses its ideas
 * (allowlisted ops, checksums, restore-verified) and does not rebuild it.
 *
 * Label: sandbox — not a live cutover engine / not zero-downtime / not unverified recoverable
 *
 * @package Zunnesco\MigrationStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZNMS_VERSION', '1.0.0' );
define( 'ZNMS_DB_VERSION', '1.0.0' );
define( 'ZNMS_EDITION', 'core' );
define( 'ZNMS_SCHEMA_VERSION', 1 );
define( 'ZNMS_PLUGIN_FILE', __FILE__ );
define( 'ZNMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZNMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ZNMS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'ZNMS_SANDBOX_LABEL', 'sandbox — not a live cutover engine / not zero-downtime / not unverified recoverable' );
define( 'ZNMS_UPLOAD_DIR', 'zun-migration-studio' );
define( 'ZNMS_REST_NAMESPACE', 'zunnesco-migration-studio/v1' );
define( 'ZNMS_CHUNK_BYTES', 1048576 );
define( 'ZNMS_MAX_ZIP_FILES', 10000 );
define( 'ZNMS_MAX_ZIP_UNCOMPRESSED', 2147483648 );

if ( ! defined( 'ZNMS_CONTROL_PLANE_URL' ) ) {
	define( 'ZNMS_CONTROL_PLANE_URL', '' );
}

if ( ! defined( 'ZNMS_CONTROL_PLANE_KEY' ) ) {
	define( 'ZNMS_CONTROL_PLANE_KEY', '' );
}

require_once ZNMS_PLUGIN_DIR . 'src/Autoloader.php';
require_once ZNMS_PLUGIN_DIR . 'src/ZunnescoMigrationStudio.php';

\Zunnesco\MigrationStudio\Autoloader::register();

register_activation_hook( ZNMS_PLUGIN_FILE, array( \Zunnesco\MigrationStudio\Activator::class, 'activate' ) );
register_deactivation_hook( ZNMS_PLUGIN_FILE, array( \Zunnesco\MigrationStudio\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\Zunnesco\MigrationStudio\Plugin::instance()->register();
	}
);

/**
 * Migration Studio facade for themes and sibling products.
 *
 * @return \Zunnesco\MigrationStudio\Plugin
 */
function zunnesco_migration_studio() {
	return \Zunnesco\MigrationStudio\Plugin::instance();
}
