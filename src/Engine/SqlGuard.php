<?php
/**
 * No arbitrary SQL. Batched table copies only.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reject user-supplied SQL.
 */
class SqlGuard {

	/**
	 * @return array{ok:bool,error:string}
	 */
	public static function allow( string $sql ): array {
		$sql = trim( $sql );
		if ( '' !== $sql ) {
			return array(
				'ok'    => false,
				'error' => 'Arbitrary SQL is not allowed. Use selected tables and batched rows.',
			);
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	public static function table_name( string $table ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_]/', '', $table );
	}

	/**
	 * @param array<int, string> $tables
	 * @return array<int, string>
	 */
	public static function selected_tables( array $tables ): array {
		$out = array();
		foreach ( $tables as $table ) {
			$clean = self::table_name( (string) $table );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}

		return array_values( array_unique( $out ) );
	}
}
