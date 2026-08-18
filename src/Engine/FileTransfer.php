<?php
/**
 * Chunked file transfer with checksums and resume. No root escape.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stream / chunk files. Do not load complete archives into memory.
 */
class FileTransfer {

	/**
	 * @return array<int, string>
	 */
	public static function exclude_patterns(): array {
		return array(
			'/cache/',
			'/tmp/',
			'/temp/',
			'/node_modules/',
			'/.git/',
			'/upgrade/',
			'/zun-migration-studio/',
		);
	}

	public static function is_excluded( string $relative ): bool {
		$relative = '/' . ltrim( str_replace( '\\', '/', $relative ), '/' );
		foreach ( self::exclude_patterns() as $pattern ) {
			if ( false !== strpos( $relative, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	public static function chunk_bytes(): int {
		if ( defined( 'ZNMS_CHUNK_BYTES' ) ) {
			return (int) ZNMS_CHUNK_BYTES;
		}

		return 1048576;
	}

	/**
	 * @param array<int, int> $completed_chunks
	 * @return array{ok:bool,chunks:array<int,array<string,mixed>>,resumed:array<int,int>,error:string}
	 */
	public static function chunk_file( string $path, string $root, array $completed_chunks = array() ): array {
		$jail = PathJail::allow( $path, $root );
		if ( ! $jail['ok'] ) {
			return array(
				'ok'      => false,
				'chunks'  => array(),
				'resumed' => $completed_chunks,
				'error'   => $jail['error'],
			);
		}
		$path = $jail['path'];
		if ( ! is_readable( $path ) || is_dir( $path ) ) {
			return array(
				'ok'      => false,
				'chunks'  => array(),
				'resumed' => $completed_chunks,
				'error'   => 'File is not readable.',
			);
		}
		$size   = (int) filesize( $path );
		$bytes  = self::chunk_bytes();
		$total  = (int) ceil( $size / $bytes );
		$chunks = array();
		$fh     = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return array(
				'ok'      => false,
				'chunks'  => array(),
				'resumed' => $completed_chunks,
				'error'   => 'Could not open file.',
			);
		}
		for ( $i = 0; $i < $total; $i++ ) {
			if ( in_array( $i, $completed_chunks, true ) ) {
				$chunks[] = array(
					'index'    => $i,
					'status'   => 'completed',
					'resumed'  => true,
					'checksum' => '',
					'bytes'    => 0,
				);
				fseek( $fh, $bytes, SEEK_CUR );
				continue;
			}
			$raw = fread( $fh, $bytes );
			if ( ! is_string( $raw ) ) {
				$raw = '';
			}
			$chunks[] = array(
				'index'    => $i,
				'status'   => 'completed',
				'resumed'  => false,
				'checksum' => Crypto::sha256( $raw ),
				'bytes'    => strlen( $raw ),
			);
		}
		fclose( $fh );

		return array(
			'ok'      => true,
			'chunks'  => $chunks,
			'resumed' => $completed_chunks,
			'error'   => '',
		);
	}

	/**
	 * Mirror-delete requires preview + approval and is off by default.
	 *
	 * @param array<int, string> $preview
	 * @return array{ok:bool,error:string,would_delete:array<int,string>}
	 */
	public static function mirror_delete( array $preview, bool $approved, bool $enabled ): array {
		if ( ! $enabled ) {
			return array(
				'ok'           => true,
				'error'        => '',
				'would_delete' => array(),
			);
		}
		if ( ! $approved ) {
			return array(
				'ok'           => false,
				'error'        => 'Mirror-delete requires preview and approval.',
				'would_delete' => $preview,
			);
		}

		return array(
			'ok'           => true,
			'error'        => '',
			'would_delete' => $preview,
		);
	}

	/**
	 * Snapshot source checksums so dest failure cannot imply source mutation.
	 *
	 * @param array<int, string> $paths
	 * @return array<string, string>
	 */
	public static function fingerprint_sources( array $paths, string $root ): array {
		$out = array();
		foreach ( $paths as $path ) {
			$jail = PathJail::allow( $path, $root );
			if ( ! $jail['ok'] ) {
				continue;
			}
			$out[ $jail['path'] ] = is_file( $jail['path'] ) ? Crypto::sha256_file( $jail['path'] ) : '';
		}

		return $out;
	}

	/**
	 * @param array<string, string> $before
	 */
	public static function source_unmodified( array $before ): bool {
		foreach ( $before as $path => $hash ) {
			if ( ! is_file( $path ) ) {
				return false;
			}
			if ( Crypto::sha256_file( $path ) !== $hash ) {
				return false;
			}
		}

		return true;
	}
}
