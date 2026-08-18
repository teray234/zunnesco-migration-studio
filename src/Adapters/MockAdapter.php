<?php
/**
 * In-memory mock adapter for tests. Not a production host adapter.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Adapters;

use Zunnesco\MigrationStudio\Engine\Crypto;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records chunks and batches without touching a remote host.
 */
class MockAdapter implements ProviderAdapter {

	/**
	 * @var array<int, array<string, mixed>>
	 */
	public $chunks = array();

	/**
	 * @var array<int, array<string, mixed>>
	 */
	public $batches = array();

	public function name(): string {
		return 'mock';
	}

	public function ping(): array {
		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	public function put_chunk( string $relative, array $chunk ): array {
		$this->chunks[] = array(
			'path'  => $relative,
			'chunk' => $chunk,
		);

		return array(
			'ok'       => true,
			'checksum' => isset( $chunk['checksum'] ) ? (string) $chunk['checksum'] : Crypto::sha256( '' ),
			'error'    => '',
		);
	}

	public function put_table_batch( string $table, array $rows ): array {
		$this->batches[] = array(
			'table' => $table,
			'rows'  => $rows,
		);

		return array(
			'ok'    => true,
			'error' => '',
		);
	}
}
