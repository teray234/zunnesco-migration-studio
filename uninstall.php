<?php
/**
 * Uninstall cleanup. Revokes connector identity and private artifacts.
 *
 * @package Zunnesco\MigrationStudio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$tables = array(
	'zn_ms_logs',
	'zn_ms_tokens',
	'zn_ms_packages',
	'zn_ms_backups',
	'zn_ms_connections',
	'zn_ms_artifacts',
	'zn_ms_checkpoints',
	'zn_ms_steps',
	'zn_ms_workflows',
	'zn_ms_projects',
);

foreach ( $tables as $suffix ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$suffix}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
}

delete_option( 'znms_settings' );
delete_option( 'znms_db_version' );
delete_option( 'znms_seed' );
delete_option( 'znms_install_uuid' );
delete_option( 'znms_connector_secret' );
delete_site_option( 'znms_settings' );
delete_site_option( 'znms_db_version' );
delete_site_option( 'znms_install_uuid' );
delete_site_option( 'znms_connector_secret' );

$role = get_role( 'administrator' );
if ( $role ) {
	$role->remove_cap( 'zunnesco_migration_studio_manage' );
	$role->remove_cap( 'zunnesco_migration_studio_run' );
	$role->remove_cap( 'zunnesco_migration_studio_restore' );
}

if ( function_exists( 'wp_upload_dir' ) ) {
	$uploads = wp_upload_dir();
	$base    = isset( $uploads['basedir'] ) ? $uploads['basedir'] : '';
	$dir     = $base ? rtrim( $base, '/\\' ) . DIRECTORY_SEPARATOR . 'zun-migration-studio' : '';
	if ( $dir && is_dir( $dir ) ) {
		$files = glob( $dir . DIRECTORY_SEPARATOR . '*' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}
		}
	}
}
