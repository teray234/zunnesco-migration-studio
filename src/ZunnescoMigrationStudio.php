<?php
/**
 * Global facade for themes and sibling plugins.
 *
 * @package Zunnesco\MigrationStudio
 */

use Zunnesco\MigrationStudio\Engine\BackupEngine;
use Zunnesco\MigrationStudio\Engine\PackageEngine;
use Zunnesco\MigrationStudio\Engine\Preflight;
use Zunnesco\MigrationStudio\Engine\SearchReplace;
use Zunnesco\MigrationStudio\Engine\WorkflowEngine;
use Zunnesco\MigrationStudio\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ZunnescoMigrationStudio::preflight( $project_id )
 */
class ZunnescoMigrationStudio {

	/**
	 * @param int|string $id_or_slug
	 * @return array<string, mixed>|null
	 */
	public static function project( $id_or_slug ) {
		return Plugin::instance()->projects()->find( $id_or_slug );
	}

	/**
	 * @param int|string $id_or_slug
	 * @return array<string, mixed>
	 */
	public static function preflight( $id_or_slug ): array {
		$row = self::project( $id_or_slug );
		if ( ! $row ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'errors'   => array( 'Project not found.' ),
			);
		}

		return Preflight::run( $row );
	}

	/**
	 * @param int|string $id_or_slug
	 * @return array<string, mixed>
	 */
	public static function export_package( $id_or_slug ): array {
		$row = self::project( $id_or_slug );
		if ( ! $row ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'errors'   => array( 'Project not found.' ),
			);
		}

		return PackageEngine::export_from_project( $row );
	}

	/**
	 * @param int|string $id_or_slug
	 * @return array<string, mixed>
	 */
	public static function dry_run_replace( $id_or_slug, string $search = '', string $replace = '' ): array {
		$row = self::project( $id_or_slug );
		if ( ! $row ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'errors'   => array( 'Project not found.' ),
			);
		}

		return SearchReplace::dry_run_project( $row, $search, $replace );
	}

	/**
	 * @param int|string $backup_id
	 * @return array<string, mixed>
	 */
	public static function restore_verify( $backup_id ): array {
		return BackupEngine::restore_verify( (int) $backup_id );
	}

	public static function plugin() {
		return Plugin::instance();
	}

	public static function workflows() {
		return new WorkflowEngine();
	}
}
