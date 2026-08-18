<?php
/**
 * This plugin is the connector: token, install UUID, signed REST, path jail, streams.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

use Zunnesco\MigrationStudio\Activator;
use Zunnesco\MigrationStudio\Repositories\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local connector identity. New identity after clone unless preserve-salts (not in Core).
 */
class Connector {

	public static function ensure_identity(): void {
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		if ( ! get_option( 'znms_install_uuid' ) ) {
			update_option( 'znms_install_uuid', Activator::install_uuid() );
		}
		if ( ! get_option( 'znms_connector_secret' ) ) {
			update_option( 'znms_connector_secret', Crypto::random_token( 32 ) );
		}
	}

	public static function install_uuid(): string {
		if ( function_exists( 'get_option' ) ) {
			$saved = (string) get_option( 'znms_install_uuid', '' );
			if ( '' !== $saved ) {
				return $saved;
			}
		}
		if ( defined( 'ZNMS_TEST_INSTALL_UUID' ) ) {
			return (string) ZNMS_TEST_INSTALL_UUID;
		}

		return Activator::install_uuid();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function issue_token( int $project_id ): array {
		$token = ReplayGuard::issue( $project_id, 'connect', 600 );

		return array(
			'install_uuid' => self::install_uuid(),
			'token'        => $token['token'],
			'nonce'        => $token['nonce'],
			'expires_at'   => $token['expires_at'],
			'one_time'     => true,
		);
	}

	public static function revoke( string $token, string $nonce ): array {
		return ReplayGuard::consume( $token, $nonce, 'connect' );
	}

	/**
	 * Stream selected files in chunks. Relative paths only.
	 *
	 * @param array<int, string> $relatives
	 * @param array<string, array<int, int>> $completed
	 * @return array<string, mixed>
	 */
	public static function export_files( array $relatives, string $root, array $completed = array() ): array {
		$out = array();
		foreach ( $relatives as $rel ) {
			if ( FileTransfer::is_excluded( $rel ) ) {
				continue;
			}
			$resolved = PathJail::resolve( $rel, $root );
			if ( ! $resolved['ok'] ) {
				return array(
					'ok'     => false,
					'error'  => $resolved['error'],
					'files'  => $out,
				);
			}
			$done   = isset( $completed[ $rel ] ) ? $completed[ $rel ] : array();
			$chunks = FileTransfer::chunk_file( $resolved['path'], $root, $done );
			if ( ! $chunks['ok'] ) {
				return array(
					'ok'    => false,
					'error' => $chunks['error'],
					'files' => $out,
				);
			}
			$out[] = array(
				'path'   => $rel,
				'chunks' => $chunks['chunks'],
			);
		}

		return array(
			'ok'    => true,
			'error' => '',
			'files' => $out,
		);
	}

	/**
	 * @param array<int, string> $tables
	 * @param array<string, array<int, array<string, mixed>>> $rows
	 * @return array<string, mixed>
	 */
	public static function export_db( array $tables, array $rows, array $checkpoint = array() ): array {
		return DbMigrate::export_tables( $tables, $rows, $checkpoint );
	}

	/**
	 * @param array<string, mixed> $context
	 * @return array<string, mixed>
	 */
	public static function log( int $project_id, string $level, string $message, array $context = array() ): array {
		return Store::put(
			'logs',
			array(
				'project_id' => $project_id,
				'level'      => $level,
				'message'    => Redactor::redact_string( $message ),
				'context'    => Redactor::redact( $context ),
				'created_at' => Store::now(),
			)
		);
	}

	public static function cleanup( int $project_id ): void {
		foreach ( Store::for_project( 'tokens', $project_id ) as $token ) {
			$token['used_at'] = Store::now();
			Store::put( 'tokens', $token );
		}
	}
}
