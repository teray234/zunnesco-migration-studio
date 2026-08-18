<?php
/**
 * Capability helpers. Restore is stronger than run.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Caps: manage, run, restore.
 */
class Authz {

	const MANAGE  = 'zunnesco_migration_studio_manage';
	const RUN     = 'zunnesco_migration_studio_run';
	const RESTORE = 'zunnesco_migration_studio_restore';

	public static function can_manage(): bool {
		return self::can( self::MANAGE );
	}

	public static function can_run(): bool {
		return self::can( self::RUN ) || self::can( self::MANAGE );
	}

	public static function can_restore(): bool {
		return self::can( self::RESTORE );
	}

	public static function can( string $cap ): bool {
		if ( ! function_exists( 'current_user_can' ) ) {
			return defined( 'ZNMS_FORCE_MEMORY_STORE' ) && ZNMS_FORCE_MEMORY_STORE;
		}

		return (bool) current_user_can( $cap );
	}

	/**
	 * Destructive dest/source actions need restore + explicit confirm.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function confirm_destructive( string $action, string $confirm, bool $has_restore_cap ): array {
		$strong = array( 'restore', 'overwrite', 'cutover', 'source_cleanup' );
		if ( ! in_array( $action, $strong, true ) ) {
			return array(
				'ok'    => true,
				'error' => '',
			);
		}
		if ( ! $has_restore_cap ) {
			return array(
				'ok'    => false,
				'error' => 'Restore capability is required for ' . $action . '.',
			);
		}
		if ( 'I_UNDERSTAND' !== $confirm ) {
			return array(
				'ok'    => false,
				'error' => 'Destructive action requires explicit confirmation.',
			);
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}
}
