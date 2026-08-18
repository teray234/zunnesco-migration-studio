<?php
/**
 * Seed: Local clone rehearsal — this site as source, destination = package export.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Seeds;

use Zunnesco\MigrationStudio\Repositories\ProjectRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Does not overwrite the live site.
 */
class SampleSeeder {

	public static function seed(): void {
		$repo = new ProjectRepository();
		if ( $repo->find( 'local-clone-rehearsal' ) ) {
			return;
		}

		$url = function_exists( 'home_url' ) ? home_url( '/' ) : 'http://wp-dev.test/';
		$abs = defined( 'ABSPATH' ) ? (string) ABSPATH : '';

		$repo->save(
			array(
				'title'           => 'Local clone rehearsal',
				'slug'            => 'local-clone-rehearsal',
				'status'          => 'draft',
				'intent'          => 'package',
				'clone_intent'    => 1,
				'organization_id' => 'local',
				'workspace_id'    => 'local',
				'source'          => array(
					'url'           => $url,
					'path'          => $abs,
					'label'         => 'This WordPress site',
					'wp_version'    => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '',
					'php_version'   => PHP_VERSION,
					'table_count'   => 0,
					'uploads_bytes' => 0,
					'plugins'       => array( 'zunnesco-migration-studio' ),
					'themes'        => array(),
				),
				'dest'            => array(
					'kind'          => 'package_export',
					'url'           => '',
					'path'          => '',
					'existing_data' => false,
					'label'         => 'Package export (not overwrite live)',
				),
				'settings'        => array(
					'source_preserve' => true,
					'mirror_delete'   => false,
				),
			)
		);
	}
}
