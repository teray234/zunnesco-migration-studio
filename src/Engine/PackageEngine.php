<?php
/**
 * Versioned packages: manifest, SHA-256, no credentials, signed download.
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
 * Customer-owned exports without lock-in.
 */
class PackageEngine {

	/**
	 * @param array<string, mixed> $project
	 * @param array<string, string> $parts name => file contents (chunked writes)
	 * @return array<string, mixed>
	 */
	public static function export_from_project( array $project, array $parts = array(), bool $encrypt = false ): array {
		$dir = PrivateStorage::ensure_dir();
		$id  = isset( $project['id'] ) ? (int) $project['id'] : 0;
		$ver = 1 + count( Store::for_project( 'packages', $id ) );
		$base = $dir . DIRECTORY_SEPARATOR . 'pkg-' . $id . '-v' . $ver;
		if ( ! is_dir( $base ) ) {
			mkdir( $base, 0755, true );
		}

		if ( ! $parts ) {
			$parts = self::default_parts( $project );
		}

		$manifest_parts = array();
		foreach ( $parts as $name => $body ) {
			if ( PathJail::is_escape( (string) $name ) ) {
				return array(
					'ok'       => false,
					'verified' => false,
					'errors'   => array( 'Zip-slip rejected: ' . $name ),
				);
			}
			$path = $base . DIRECTORY_SEPARATOR . basename( (string) $name );
			self::write_chunked( $path, (string) $body );
			if ( $encrypt ) {
				$enc = Crypto::encrypt( (string) $body );
				file_put_contents( $path . '.enc', $enc );
			}
			$manifest_parts[] = array(
				'name'   => basename( (string) $name ),
				'sha256' => Crypto::sha256_file( $path ),
				'bytes'  => (int) filesize( $path ),
			);
		}

		$manifest = array(
			'schema'         => defined( 'ZNMS_SCHEMA_VERSION' ) ? (int) ZNMS_SCHEMA_VERSION : 1,
			'version'        => $ver,
			'project_uuid'   => isset( $project['uuid'] ) ? (string) $project['uuid'] : '',
			'intent'         => isset( $project['intent'] ) ? (string) $project['intent'] : 'package',
			'created_at'     => Store::now(),
			'encrypted'      => $encrypt,
			'no_credentials' => true,
			'parts'          => $manifest_parts,
			'source'         => Redactor::strip_credentials( isset( $project['source'] ) && is_array( $project['source'] ) ? $project['source'] : array() ),
			'dest'           => Redactor::strip_credentials( isset( $project['dest'] ) && is_array( $project['dest'] ) ? $project['dest'] : array() ),
		);

		if ( Redactor::package_has_credentials( $manifest ) ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'errors'   => array( 'Package must not contain connector credentials.' ),
			);
		}

		$man_path = $base . DIRECTORY_SEPARATOR . 'manifest.json';
		file_put_contents( $man_path, Store::encode( $manifest ) );
		$checksum = Crypto::sha256_file( $man_path );

		$row = Store::put(
			'packages',
			array(
				'project_id' => $id,
				'version'    => $ver,
				'manifest'   => $manifest,
				'checksum'   => $checksum,
				'path'       => $base,
				'encrypted'  => $encrypt ? 1 : 0,
				'created_at' => Store::now(),
			)
		);

		$token = ReplayGuard::issue( $id, 'download', 900 );

		return array(
			'ok'             => true,
			'verified'       => false,
			'package'        => $row,
			'manifest'       => $manifest,
			'download_token' => $token['token'],
			'download_nonce' => $token['nonce'],
			'message'        => 'Package created. Cancellation does not block export. Source was not modified.',
		);
	}

	/**
	 * @param array<string, mixed> $package
	 * @return array{ok:bool,error:string}
	 */
	public static function verify( array $package ): array {
		$manifest = isset( $package['manifest'] ) && is_array( $package['manifest'] ) ? $package['manifest'] : array();
		$base     = isset( $package['path'] ) ? (string) $package['path'] : '';
		if ( Redactor::package_has_credentials( $manifest ) ) {
			return array(
				'ok'    => false,
				'error' => 'Package contains credentials.',
			);
		}
		$parts = isset( $manifest['parts'] ) && is_array( $manifest['parts'] ) ? $manifest['parts'] : array();
		foreach ( $parts as $part ) {
			$name = isset( $part['name'] ) ? (string) $part['name'] : '';
			$path = $base . DIRECTORY_SEPARATOR . $name;
			if ( ! is_file( $path ) ) {
				return array(
					'ok'    => false,
					'error' => 'Missing package part: ' . $name,
				);
			}
			$hash = Crypto::sha256_file( $path );
			if ( $hash !== (string) $part['sha256'] ) {
				return array(
					'ok'    => false,
					'error' => 'Package tamper detected: ' . $name,
				);
			}
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * @param array<string, mixed> $package
	 * @return array<string, mixed>
	 */
	public static function import_dry_run( array $package ): array {
		$check = self::verify( $package );
		if ( ! $check['ok'] ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'wrote'    => false,
				'error'    => $check['error'],
			);
		}

		return array(
			'ok'       => true,
			'verified' => false,
			'wrote'    => false,
			'dry_run'  => true,
			'message'  => 'Import dry-run only. Destination was not overwritten.',
		);
	}

	/**
	 * @param array<string, mixed> $project
	 * @return array<string, string>
	 */
	private static function default_parts( array $project ): array {
		$source = Redactor::strip_credentials( isset( $project['source'] ) && is_array( $project['source'] ) ? $project['source'] : array() );

		return array(
			'site.json' => Store::encode(
				array(
					'source' => $source,
					'intent' => isset( $project['intent'] ) ? $project['intent'] : 'package',
				)
			),
			'readme.txt' => "Zunnesco Migration Studio package\nSource preserved. No connector credentials.\n",
		);
	}

	private static function write_chunked( string $path, string $body ): void {
		$fh    = fopen( $path, 'wb' );
		$size  = strlen( $body );
		$chunk = FileTransfer::chunk_bytes();
		$off   = 0;
		if ( ! $fh ) {
			return;
		}
		while ( $off < $size ) {
			fwrite( $fh, substr( $body, $off, $chunk ) );
			$off += $chunk;
		}
		fclose( $fh );
	}
}
