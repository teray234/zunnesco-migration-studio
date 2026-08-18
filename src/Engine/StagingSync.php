<?php
/**
 * Staging sync: conflict list stub, Woo exclusions, prod backup, rollback route.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staging → prod push. Commerce data excluded unless explicitly acknowledged.
 */
class StagingSync {

	/**
	 * @param array<string, mixed> $project
	 * @param array<int, string> $tables
	 * @return array<string, mixed>
	 */
	public static function plan( array $project, array $tables, $prod_backup = null, bool $overwrite_commerce = false, string $ack = '' ): array {
		$guard = DbMigrate::may_overwrite( is_array( $prod_backup ) ? $prod_backup : null );
		if ( ! $guard['ok'] ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'error'    => $guard['error'],
			);
		}

		if ( $overwrite_commerce && 'OVERWRITE_COMMERCE' !== $ack ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'error'    => 'Overwriting orders/customers/carts/sessions/stock requires explicit acknowledgement.',
			);
		}

		$included = WooExclusions::filter( $tables, $overwrite_commerce );
		$excluded = array_values( array_diff( $tables, $included ) );

		return array(
			'ok'                 => true,
			'verified'           => false,
			'conflicts'          => self::conflict_stub( $project ),
			'tables_included'    => $included,
			'tables_excluded'    => $excluded,
			'woo_excluded'       => ! $overwrite_commerce,
			'overwrite_commerce' => $overwrite_commerce,
			'rollback'           => array(
				'route'          => 'restore_dest_backup',
				'prod_backup_id' => is_array( $prod_backup ) && isset( $prod_backup['id'] ) ? (int) $prod_backup['id'] : 0,
			),
			'message'            => 'Staging push plan. Woo commerce tables excluded by default. Not a live cutover.',
		);
	}

	/**
	 * Conflict list stub for Core.
	 *
	 * @param array<string, mixed> $project
	 * @return array<int, array<string, string>>
	 */
	public static function conflict_stub( array $project ): array {
		unset( $project );

		return array(
			array(
				'path'   => 'wp-content/uploads/',
				'reason' => 'Both sides may have newer files. Core lists this as a stub conflict.',
			),
		);
	}
}
