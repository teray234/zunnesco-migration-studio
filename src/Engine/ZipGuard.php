<?php
/**
 * Zip-slip, symlink escape, zip-bomb (file count + decompression size).
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate archive entries before extract.
 */
class ZipGuard {

	public static function max_files(): int {
		if ( defined( 'ZNMS_MAX_ZIP_FILES' ) ) {
			return (int) ZNMS_MAX_ZIP_FILES;
		}

		return 10000;
	}

	public static function max_uncompressed(): int {
		if ( defined( 'ZNMS_MAX_ZIP_UNCOMPRESSED' ) ) {
			return (int) ZNMS_MAX_ZIP_UNCOMPRESSED;
		}

		return 2147483648;
	}

	/**
	 * @param array<int, array<string, mixed>> $entries
	 * @return array{ok:bool,error:string,files:int,bytes:int}
	 */
	public static function inspect( array $entries ): array {
		$files = 0;
		$bytes = 0;
		foreach ( $entries as $entry ) {
			$name = isset( $entry['name'] ) ? (string) $entry['name'] : '';
			$size = isset( $entry['size'] ) ? (int) $entry['size'] : 0;
			$link = ! empty( $entry['symlink'] ) || ( isset( $entry['type'] ) && 'link' === $entry['type'] );
			if ( PathJail::is_escape( $name ) || self::is_absolute( $name ) ) {
				return array(
					'ok'    => false,
					'error' => 'Zip-slip rejected: ' . $name,
					'files' => $files,
					'bytes' => $bytes,
				);
			}
			if ( $link ) {
				return array(
					'ok'    => false,
					'error' => 'Archive symlink escape denied.',
					'files' => $files,
					'bytes' => $bytes,
				);
			}
			++$files;
			$bytes += $size;
			if ( $files > self::max_files() ) {
				return array(
					'ok'    => false,
					'error' => 'Zip-bomb rejected: file count exceeds limit.',
					'files' => $files,
					'bytes' => $bytes,
				);
			}
			if ( $bytes > self::max_uncompressed() ) {
				return array(
					'ok'    => false,
					'error' => 'Zip-bomb rejected: decompression size exceeds limit.',
					'files' => $files,
					'bytes' => $bytes,
				);
			}
		}

		return array(
			'ok'    => true,
			'error' => '',
			'files' => $files,
			'bytes' => $bytes,
		);
	}

	public static function is_absolute( string $name ): bool {
		$name = str_replace( '\\', '/', $name );

		return (bool) preg_match( '#^(?:[a-zA-Z]:)?/#', $name );
	}

	/**
	 * @return array{ok:bool,error:string,files:int,bytes:int}
	 */
	public static function inspect_zip( string $path ): array {
		if ( ! class_exists( 'ZipArchive' ) || ! is_readable( $path ) ) {
			return array(
				'ok'    => false,
				'error' => 'Archive is not readable.',
				'files' => 0,
				'bytes' => 0,
			);
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return array(
				'ok'    => false,
				'error' => 'Archive could not be opened.',
				'files' => 0,
				'bytes' => 0,
			);
		}
		$entries = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$stat = $zip->statIndex( $i );
			if ( ! is_array( $stat ) ) {
				continue;
			}
			$entries[] = array(
				'name'    => isset( $stat['name'] ) ? (string) $stat['name'] : '',
				'size'    => isset( $stat['size'] ) ? (int) $stat['size'] : 0,
				'symlink' => false,
			);
		}
		$zip->close();

		return self::inspect( $entries );
	}
}
