<?php
/**
 * Preflight: versions, table count, uploads estimate, plugins/themes, dest flag.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

use Zunnesco\MigrationStudio\Repositories\ProjectRepository;
use Zunnesco\MigrationStudio\Repositories\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blockers prevent start. Stale fingerprint invalidates approval.
 */
class Preflight {

	/**
	 * @param array<string, mixed> $project
	 * @return array<string, mixed>
	 */
	public static function run( array $project ): array {
		$source = isset( $project['source'] ) && is_array( $project['source'] ) ? $project['source'] : array();
		$dest   = isset( $project['dest'] ) && is_array( $project['dest'] ) ? $project['dest'] : array();
		$intent = isset( $project['intent'] ) ? (string) $project['intent'] : 'package';

		$blockers  = array();
		$warnings  = array();
		$estimates = array();

		$wp  = isset( $source['wp_version'] ) ? (string) $source['wp_version'] : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '0' );
		$php = PHP_VERSION;
		$db  = isset( $source['db_version'] ) ? (string) $source['db_version'] : '';

		if ( version_compare( $php, '7.4', '<' ) ) {
			$blockers[] = 'PHP 7.4 or newer is required.';
		}

		$tables = isset( $source['table_count'] ) ? (int) $source['table_count'] : self::table_count();
		$uploads = isset( $source['uploads_bytes'] ) ? (int) $source['uploads_bytes'] : 0;
		$plugins = isset( $source['plugins'] ) && is_array( $source['plugins'] ) ? $source['plugins'] : array();
		$themes  = isset( $source['themes'] ) && is_array( $source['themes'] ) ? $source['themes'] : array();

		$estimates['table_count']   = $tables;
		$estimates['uploads_bytes'] = $uploads;
		$estimates['plugin_count']  = count( $plugins );
		$estimates['theme_count']   = count( $themes );

		$dest_existing = ! empty( $dest['existing_data'] );
		if ( $dest_existing && in_array( $intent, array( 'clone', 'migrate', 'staging_push' ), true ) ) {
			$warnings[] = 'Destination already has data. A verified destination backup is required before overwrite.';
		}

		$repo = new ProjectRepository();
		if ( $repo->same_target( $project ) && empty( $project['clone_intent'] ) && ! in_array( $intent, array( 'package', 'backup' ), true ) ) {
			$blockers[] = 'Same-target migrate is blocked unless clone intent is set. Package export is allowed.';
		}

		if ( ! empty( $dest['url'] ) && UrlGuard::is_blocked_url( (string) $dest['url'] ) && 'package' !== $intent ) {
			$warnings[] = 'Destination URL looks like a private or loopback host. Confirm this is intentional for local rehearsal.';
		}

		$fingerprint = self::fingerprint(
			array(
				'wp'      => $wp,
				'php'     => $php,
				'db'      => $db,
				'tables'  => $tables,
				'uploads' => $uploads,
				'plugins' => $plugins,
				'themes'  => $themes,
				'intent'  => $intent,
			)
		);

		$stale = ! empty( $project['fingerprint'] ) && $project['fingerprint'] !== $fingerprint && ! empty( $project['preflight']['approved'] );
		if ( $stale ) {
			$blockers[] = 'Stale fingerprint invalidates the previous preflight approval. Run preflight again.';
		}

		$ok = empty( $blockers );

		$report = array(
			'ok'            => $ok,
			'verified'      => false,
			'can_start'     => $ok,
			'blockers'      => $blockers,
			'warnings'      => $warnings,
			'estimates'     => $estimates,
			'wp_version'    => $wp,
			'php_version'   => $php,
			'db_version'    => $db,
			'table_count'   => $tables,
			'uploads_bytes' => $uploads,
			'plugins'       => $plugins,
			'themes'        => $themes,
			'dest_existing' => $dest_existing,
			'fingerprint'   => $fingerprint,
			'stale'         => $stale,
			'source_preserved' => true,
			'message'       => $ok ? 'Preflight passed with warnings/estimates. Success is not claimed until postflight.' : 'Preflight blockers prevent start.',
		);

		$project['preflight']   = $report;
		$project['fingerprint'] = $fingerprint;
		$current                = isset( $project['status'] ) ? (string) $project['status'] : 'draft';
		if ( in_array( $current, array( 'draft', 'preflight', 'ready', 'failed' ), true ) ) {
			$project['status'] = $ok ? 'ready' : 'failed';
		}
		Store::put( 'projects', $project );

		return $report;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	public static function fingerprint( array $payload ): string {
		return Crypto::sha256( (string) json_encode( $payload ) );
	}

	public static function table_count(): int {
		if ( ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
			return 0;
		}
		global $wpdb;
		$n = $wpdb->get_var( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()' );

		return (int) $n;
	}
}
