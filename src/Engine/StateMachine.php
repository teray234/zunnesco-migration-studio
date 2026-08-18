<?php
/**
 * Project / workflow state machine.
 *
 * Failed migrations cannot appear completed.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * draft → preflight → ready → transferring → transforming → validating
 * → awaiting_cutover → completing → completed
 * plus paused | canceled | failed | rolled_back.
 */
class StateMachine {

	/**
	 * @return array<int, string>
	 */
	public static function states(): array {
		return array(
			'draft',
			'preflight',
			'ready',
			'transferring',
			'transforming',
			'validating',
			'awaiting_cutover',
			'completing',
			'completed',
			'paused',
			'canceled',
			'failed',
			'rolled_back',
		);
	}

	public static function normalize( string $status ): string {
		return in_array( $status, self::states(), true ) ? $status : 'draft';
	}

	/**
	 * @return array<string, array<int, string>>
	 */
	public static function transitions(): array {
		return array(
			'draft'            => array( 'preflight', 'canceled' ),
			'preflight'        => array( 'ready', 'failed', 'paused', 'canceled' ),
			'ready'            => array( 'transferring', 'paused', 'canceled' ),
			'transferring'     => array( 'transforming', 'paused', 'failed', 'canceled' ),
			'transforming'     => array( 'validating', 'paused', 'failed', 'canceled' ),
			'validating'       => array( 'awaiting_cutover', 'completing', 'paused', 'failed' ),
			'awaiting_cutover' => array( 'completing', 'paused', 'canceled', 'failed' ),
			'completing'       => array( 'completed', 'failed' ),
			'completed'        => array( 'rolled_back' ),
			'paused'           => array( 'preflight', 'ready', 'transferring', 'transforming', 'validating', 'awaiting_cutover', 'canceled', 'failed' ),
			'canceled'         => array(),
			'failed'           => array( 'rolled_back', 'paused' ),
			'rolled_back'      => array(),
		);
	}

	public static function can_transition( string $from, string $to ): bool {
		$from = self::normalize( $from );
		$to   = self::normalize( $to );
		if ( 'failed' === $from && 'completed' === $to ) {
			return false;
		}
		if ( 'canceled' === $from && 'completed' === $to ) {
			return false;
		}
		$map = self::transitions();

		return isset( $map[ $from ] ) && in_array( $to, $map[ $from ], true );
	}

	/**
	 * @return array{ok:bool,status:string,verified:bool,error:string}
	 */
	public static function transition( string $from, string $to ): array {
		$from = self::normalize( $from );
		$to   = self::normalize( $to );
		if ( ! self::can_transition( $from, $to ) ) {
			return array(
				'ok'       => false,
				'status'   => $from,
				'verified' => false,
				'error'    => sprintf( 'Cannot transition %s → %s. Failed or canceled jobs cannot be marked completed.', $from, $to ),
			);
		}

		return array(
			'ok'       => true,
			'status'   => $to,
			'verified' => 'completed' !== $to,
			'error'    => '',
		);
	}

	public static function is_terminal( string $status ): bool {
		return in_array( $status, array( 'completed', 'canceled', 'rolled_back' ), true );
	}

	public static function can_pause( string $status ): bool {
		return in_array( $status, array( 'preflight', 'ready', 'transferring', 'transforming', 'validating', 'awaiting_cutover' ), true );
	}

	public static function can_cancel( string $status ): bool {
		return ! in_array( $status, array( 'completed', 'rolled_back', 'completing' ), true );
	}
}
