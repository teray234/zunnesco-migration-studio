<?php
/**
 * Locks prevent duplicate step execution.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

use Zunnesco\MigrationStudio\Repositories\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-step lock tokens.
 */
class StepLock {

	/**
	 * @param array<string, mixed> $step
	 * @return array{ok:bool,step:array<string,mixed>,error:string}
	 */
	public static function acquire( array $step ): array {
		$key = 'step:' . ( isset( $step['idempotency_key'] ) ? $step['idempotency_key'] : $step['id'] );
		if ( ! Store::acquire( $key ) ) {
			return array(
				'ok'    => false,
				'step'  => $step,
				'error' => 'Step is locked.',
			);
		}
		if ( isset( $step['status'] ) && 'running' === $step['status'] && ! empty( $step['lock_token'] ) ) {
			Store::release( $key );

			return array(
				'ok'    => false,
				'step'  => $step,
				'error' => 'Step is already running.',
			);
		}
		$step['lock_token'] = Crypto::random_token( 8 );
		$step['status']     = 'running';
		$step['attempt']    = isset( $step['attempt'] ) ? (int) $step['attempt'] + 1 : 1;
		$step               = Store::put( 'steps', $step );

		return array(
			'ok'    => true,
			'step'  => $step,
			'error' => '',
		);
	}

	/**
	 * @param array<string, mixed> $step
	 * @return array<string, mixed>
	 */
	public static function release( array $step, string $status, array $result = array() ): array {
		$key = 'step:' . ( isset( $step['idempotency_key'] ) ? $step['idempotency_key'] : $step['id'] );
		$step['status']     = $status;
		$step['lock_token'] = '';
		$step['result']     = $result;
		$step               = Store::put( 'steps', $step );
		Store::release( $key );

		return $step;
	}
}
