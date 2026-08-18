<?php
/**
 * Allowlisted WP-CLI only. No arbitrary shell.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core does not execute shell. Future workers may call these verbs only.
 */
class CliAllowlist {

	/**
	 * @return array<int, string>
	 */
	public static function allowed(): array {
		return array(
			'db export',
			'db import',
			'search-replace',
		);
	}

	/**
	 * @return array{ok:bool,error:string}
	 */
	public static function allow( string $command ): array {
		$command = trim( preg_replace( '/\s+/', ' ', $command ) );
		if ( ! in_array( $command, self::allowed(), true ) ) {
			return array(
				'ok'    => false,
				'error' => 'Arbitrary shell is not allowed. WP-CLI is allowlisted only.',
			);
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * Core never execs. This is the hard deny used by tests and REST.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function exec( string $command ): array {
		unset( $command );

		return array(
			'ok'    => false,
			'error' => 'Core does not execute shell or WP-CLI. Allowlisted verbs are documented only.',
		);
	}
}
