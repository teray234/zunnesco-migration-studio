<?php
/**
 * Generic local connector adapter (this plugin).
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Adapters;

use Zunnesco\MigrationStudio\Engine\Connector;
use Zunnesco\MigrationStudio\Engine\Crypto;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to the local Zunnesco connector identity.
 */
class GenericConnector implements ProviderAdapter {

	public function name(): string {
		return 'generic-connector';
	}

	public function ping(): array {
		return array(
			'ok'            => true,
			'error'         => '',
			'install_uuid'  => Connector::install_uuid(),
		);
	}

	public function put_chunk( string $relative, array $chunk ): array {
		$bytes = isset( $chunk['bytes'] ) ? (string) $chunk['bytes'] : '';
		$hash  = isset( $chunk['checksum'] ) ? (string) $chunk['checksum'] : Crypto::sha256( $bytes );

		return array(
			'ok'       => '' !== $relative,
			'checksum' => $hash,
			'error'    => '' !== $relative ? '' : 'Relative path required.',
		);
	}

	public function put_table_batch( string $table, array $rows ): array {
		unset( $rows );

		return array(
			'ok'    => '' !== $table,
			'error' => '' !== $table ? '' : 'Table required.',
		);
	}
}
