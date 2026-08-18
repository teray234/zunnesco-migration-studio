<?php
/**
 * Provider adapter contract. Production SFTP/S3/cPanel are not shipped in Core.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transfer providers implement this interface.
 */
interface ProviderAdapter {

	public function name(): string;

	/**
	 * @return array{ok:bool,error:string}
	 */
	public function ping(): array;

	/**
	 * @param array<string, mixed> $chunk
	 * @return array{ok:bool,checksum:string,error:string}
	 */
	public function put_chunk( string $relative, array $chunk ): array;

	/**
	 * @return array{ok:bool,error:string}
	 */
	public function put_table_batch( string $table, array $rows ): array;
}
