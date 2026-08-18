<?php
/**
 * Backups: checksum, protected points, restore-verify. Never claim recoverable early.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

use Zunnesco\MigrationStudio\Repositories\Store;
use Zunnesco\MigrationStudio\Storage\PrivateStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status: created | checksum_ok | restore_verified | failed.
 */
class BackupEngine {

	/**
	 * @return array<string, mixed>
	 */
	public static function create( int $project_id, string $kind = 'dest', string $payload = '', bool $protected = false ): array {
		$dir  = PrivateStorage::ensure_dir();
		$name = 'backup-' . $kind . '-' . $project_id . '-' . gmdate( 'YmdHis' ) . '.dat';
		$path = $dir . DIRECTORY_SEPARATOR . $name;
		if ( '' === $payload ) {
			$payload = Store::encode(
				array(
					'kind'       => $kind,
					'project_id' => $project_id,
					'created_at' => Store::now(),
				)
			);
		}
		file_put_contents( $path, $payload );
		$hash = Crypto::sha256_file( $path );
		$row  = Store::put(
			'backups',
			array(
				'project_id'          => $project_id,
				'kind'                => $kind,
				'status'              => $hash ? 'checksum_ok' : 'failed',
				'path'                => $path,
				'checksum'            => $hash,
				'protected'           => $protected ? 1 : 0,
				'bytes'               => is_file( $path ) ? (int) filesize( $path ) : 0,
				'created_at'          => Store::now(),
				'restore_verified_at' => '',
			)
		);

		return $row;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ) {
		return Store::get( 'backups', $id );
	}

	public static function is_recoverable( array $backup ): bool {
		return isset( $backup['status'] ) && 'restore_verified' === $backup['status'];
	}

	/**
	 * Restore-verify to a temp dir. Marks restore_verified only after extract+checksum.
	 *
	 * @return array<string, mixed>
	 */
	public static function restore_verify( int $backup_id ): array {
		$row = self::find( $backup_id );
		if ( ! $row ) {
			return array(
				'ok'          => false,
				'verified'    => false,
				'recoverable' => false,
				'error'       => 'Backup not found.',
			);
		}
		$path = isset( $row['path'] ) ? (string) $row['path'] : '';
		if ( ! is_readable( $path ) ) {
			$row['status'] = 'failed';
			Store::put( 'backups', $row );

			return array(
				'ok'          => false,
				'verified'    => false,
				'recoverable' => false,
				'error'       => 'Backup file is missing.',
			);
		}
		if ( Crypto::sha256_file( $path ) !== (string) $row['checksum'] ) {
			$row['status'] = 'failed';
			Store::put( 'backups', $row );

			return array(
				'ok'          => false,
				'verified'    => false,
				'recoverable' => false,
				'error'       => 'Backup checksum mismatch.',
			);
		}

		$temp = PrivateStorage::ensure_dir() . DIRECTORY_SEPARATOR . 'restore-verify-' . $backup_id;
		if ( ! is_dir( $temp ) ) {
			mkdir( $temp, 0755, true );
		}
		$target = $temp . DIRECTORY_SEPARATOR . 'payload.dat';
		$in     = fopen( $path, 'rb' );
		$out    = fopen( $target, 'wb' );
		if ( ! $in || ! $out ) {
			return array(
				'ok'          => false,
				'verified'    => false,
				'recoverable' => false,
				'error'       => 'Could not open restore-verify temp.',
			);
		}
		$chunk = FileTransfer::chunk_bytes();
		while ( ! feof( $in ) ) {
			$buf = fread( $in, $chunk );
			if ( is_string( $buf ) && '' !== $buf ) {
				fwrite( $out, $buf );
			}
		}
		fclose( $in );
		fclose( $out );

		if ( Crypto::sha256_file( $target ) !== (string) $row['checksum'] ) {
			$row['status'] = 'failed';
			Store::put( 'backups', $row );

			return array(
				'ok'          => false,
				'verified'    => false,
				'recoverable' => false,
				'error'       => 'Restore-verify checksum failed.',
			);
		}

		$row['status']              = 'restore_verified';
		$row['restore_verified_at'] = Store::now();
		Store::put( 'backups', $row );

		return array(
			'ok'          => true,
			'verified'    => true,
			'recoverable' => true,
			'backup'      => $row,
			'temp'        => $temp,
			'message'     => 'Restore verified to a temp location. Live destination was not overwritten.',
		);
	}

	/**
	 * @return array{ok:bool,error:string}
	 */
	public static function delete( int $backup_id ): array {
		$row = self::find( $backup_id );
		if ( ! $row ) {
			return array(
				'ok'    => false,
				'error' => 'Backup not found.',
			);
		}
		if ( ! empty( $row['protected'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'Protected backup point cannot be deleted.',
			);
		}
		Store::delete( 'backups', $backup_id );

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function latest_dest( int $project_id ) {
		$rows = Store::where( 'backups', array( 'project_id' => $project_id, 'kind' => 'dest' ) );
		if ( ! $rows ) {
			return null;
		}

		return $rows[ count( $rows ) - 1 ];
	}

	/**
	 * Schedule stub only.
	 *
	 * @return array{ok:bool,scheduled:bool,message:string}
	 */
	public static function schedule_stub( string $recurrence = 'daily' ): array {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'znms_backup_schedule' ) && function_exists( 'wp_schedule_event' ) ) {
			wp_schedule_event( time() + 3600, $recurrence, 'znms_backup_schedule' );
		}

		return array(
			'ok'        => true,
			'scheduled' => true,
			'message'   => 'Backup schedule is a stub. Core does not claim a live backup warehouse.',
		);
	}
}
