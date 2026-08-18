<?php
/**
 * Activation: tables, caps, settings, private storage, seed project.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio;

use Zunnesco\MigrationStudio\Seeds\SampleSeeder;
use Zunnesco\MigrationStudio\Storage\PrivateStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs Core schema and the Local clone rehearsal seed.
 */
class Activator {

	public static function activate(): void {
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		self::install_tables();
		self::add_capabilities();
		if ( function_exists( 'add_option' ) ) {
			add_option( 'znms_settings', self::default_settings() );
			add_option( 'znms_db_version', ZNMS_DB_VERSION );
			if ( ! get_option( 'znms_install_uuid' ) ) {
				add_option( 'znms_install_uuid', self::install_uuid() );
			}
		}
		if ( class_exists( PrivateStorage::class ) ) {
			PrivateStorage::ensure_dir();
		}
		self::seed_starter_content();
	}

	public static function seed_starter_content(): void {
		if ( ! function_exists( 'get_option' ) || '1.0.0' === get_option( 'znms_seed' ) ) {
			return;
		}

		SampleSeeder::seed();
		update_option( 'znms_seed', '1.0.0' );
	}

	public static function install_uuid(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		$hex = bin2hex( function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 ) );

		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'sandbox_label'         => defined( 'ZNMS_SANDBOX_LABEL' ) ? ZNMS_SANDBOX_LABEL : 'sandbox — not a live cutover engine / not zero-downtime / not unverified recoverable',
			'control_plane_url'     => '',
			'source_preserve'       => true,
			'mirror_delete'         => false,
			'woo_exclude_commerce'  => true,
			'chunk_bytes'           => defined( 'ZNMS_CHUNK_BYTES' ) ? (int) ZNMS_CHUNK_BYTES : 1048576,
			'max_zip_files'         => defined( 'ZNMS_MAX_ZIP_FILES' ) ? (int) ZNMS_MAX_ZIP_FILES : 10000,
			'max_zip_uncompressed'  => defined( 'ZNMS_MAX_ZIP_UNCOMPRESSED' ) ? (int) ZNMS_MAX_ZIP_UNCOMPRESSED : 2147483648,
			'claim_zero_downtime'   => false,
			'allow_preserve_salts'  => false,
		);
	}

	public static function add_capabilities(): void {
		if ( ! function_exists( 'get_role' ) ) {
			return;
		}

		$caps = array(
			'zunnesco_migration_studio_manage',
			'zunnesco_migration_studio_run',
			'zunnesco_migration_studio_restore',
		);

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( $caps as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * @return array<int, string>
	 */
	public static function table_suffixes(): array {
		return array(
			'zn_ms_projects',
			'zn_ms_workflows',
			'zn_ms_steps',
			'zn_ms_checkpoints',
			'zn_ms_artifacts',
			'zn_ms_connections',
			'zn_ms_backups',
			'zn_ms_packages',
			'zn_ms_tokens',
			'zn_ms_logs',
		);
	}

	public static function install_tables(): void {
		if ( ! isset( $GLOBALS['wpdb'] ) ) {
			return;
		}

		global $wpdb;

		if ( defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			return;
		}

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$p}zn_ms_projects (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				uuid varchar(36) NOT NULL DEFAULT '',
				organization_id varchar(36) NOT NULL DEFAULT '',
				workspace_id varchar(36) NOT NULL DEFAULT '',
				title varchar(191) NOT NULL DEFAULT '',
				slug varchar(191) NOT NULL DEFAULT '',
				status varchar(32) NOT NULL DEFAULT 'draft',
				intent varchar(32) NOT NULL DEFAULT 'package',
				clone_intent tinyint(1) NOT NULL DEFAULT 0,
				source_json longtext NULL,
				dest_json longtext NULL,
				settings_json longtext NULL,
				preflight_json longtext NULL,
				fingerprint varchar(64) NOT NULL DEFAULT '',
				created_at datetime NULL,
				updated_at datetime NULL,
				author_id bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY uuid (uuid),
				KEY org_ws (organization_id, workspace_id),
				KEY status (status)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_workflows (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				uuid varchar(36) NOT NULL DEFAULT '',
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				organization_id varchar(36) NOT NULL DEFAULT '',
				status varchar(32) NOT NULL DEFAULT 'draft',
				current_step varchar(64) NOT NULL DEFAULT '',
				checkpoint_json longtext NULL,
				result_json longtext NULL,
				created_at datetime NULL,
				updated_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY uuid (uuid),
				KEY project_id (project_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_steps (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				workflow_id bigint(20) unsigned NOT NULL DEFAULT 0,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				step_key varchar(64) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'pending',
				idempotency_key varchar(80) NOT NULL DEFAULT '',
				lock_token varchar(64) NOT NULL DEFAULT '',
				result_json longtext NULL,
				attempt int(10) unsigned NOT NULL DEFAULT 0,
				created_at datetime NULL,
				updated_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY idempotency_key (idempotency_key),
				KEY workflow_id (workflow_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_checkpoints (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				workflow_id bigint(20) unsigned NOT NULL DEFAULT 0,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				step_key varchar(64) NOT NULL DEFAULT '',
				cursor_json longtext NULL,
				created_at datetime NULL,
				PRIMARY KEY  (id),
				KEY workflow_step (workflow_id, step_key)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_artifacts (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				workflow_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(32) NOT NULL DEFAULT '',
				path varchar(255) NOT NULL DEFAULT '',
				checksum varchar(64) NOT NULL DEFAULT '',
				bytes bigint(20) unsigned NOT NULL DEFAULT 0,
				encrypted tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NULL,
				PRIMARY KEY  (id),
				KEY project_id (project_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_connections (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				role varchar(16) NOT NULL DEFAULT 'source',
				ciphertext longtext NULL,
				last4 varchar(8) NOT NULL DEFAULT '',
				created_at datetime NULL,
				PRIMARY KEY  (id),
				KEY project_id (project_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_backups (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(20) NOT NULL DEFAULT 'dest',
				status varchar(20) NOT NULL DEFAULT 'created',
				path varchar(255) NOT NULL DEFAULT '',
				checksum varchar(64) NOT NULL DEFAULT '',
				protected tinyint(1) NOT NULL DEFAULT 0,
				bytes bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NULL,
				restore_verified_at datetime NULL,
				PRIMARY KEY  (id),
				KEY project_id (project_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_packages (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				version int(10) unsigned NOT NULL DEFAULT 1,
				manifest_json longtext NULL,
				checksum varchar(64) NOT NULL DEFAULT '',
				path varchar(255) NOT NULL DEFAULT '',
				encrypted tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NULL,
				PRIMARY KEY  (id),
				KEY project_id (project_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_tokens (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				token_hash varchar(64) NOT NULL DEFAULT '',
				nonce varchar(64) NOT NULL DEFAULT '',
				purpose varchar(32) NOT NULL DEFAULT 'connect',
				expires_at datetime NULL,
				used_at datetime NULL,
				created_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY nonce (nonce),
				KEY token_hash (token_hash)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$p}zn_ms_logs (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				project_id bigint(20) unsigned NOT NULL DEFAULT 0,
				level varchar(16) NOT NULL DEFAULT 'info',
				message varchar(255) NOT NULL DEFAULT '',
				context_json longtext NULL,
				created_at datetime NULL,
				PRIMARY KEY  (id),
				KEY project_id (project_id)
			) {$charset};"
		);

		if ( function_exists( 'update_option' ) ) {
			update_option( 'znms_db_version', ZNMS_DB_VERSION );
		}
	}
}
