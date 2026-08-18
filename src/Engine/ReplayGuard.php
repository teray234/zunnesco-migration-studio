<?php
/**
 * Short-lived / one-time tokens. Replay protection.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

use Zunnesco\MigrationStudio\Repositories\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issue and consume connection / download tokens once.
 */
class ReplayGuard {

	/**
	 * @return array<string, mixed>
	 */
	public static function issue( int $project_id, string $purpose = 'connect', int $ttl = 900 ): array {
		$plain = Crypto::random_token( 24 );
		$nonce = Crypto::random_token( 16 );
		$row   = Store::put(
			'tokens',
			array(
				'project_id'  => $project_id,
				'token_hash'  => Crypto::hash( $plain ),
				'nonce'       => $nonce,
				'purpose'     => $purpose,
				'expires_at'  => gmdate( 'Y-m-d H:i:s', time() + $ttl ),
				'used_at'     => '',
				'created_at'  => Store::now(),
			)
		);
		$row['token'] = $plain;

		return $row;
	}

	/**
	 * @return array{ok:bool,error:string,row?:array<string,mixed>}
	 */
	public static function consume( string $token, string $nonce, string $purpose = 'connect' ): array {
		$hash = Crypto::hash( $token );
		$row  = Store::first(
			'tokens',
			array(
				'token_hash' => $hash,
				'nonce'      => $nonce,
				'purpose'    => $purpose,
			)
		);
		if ( ! $row ) {
			return array(
				'ok'    => false,
				'error' => 'Replay rejected: unknown token.',
			);
		}
		if ( ! empty( $row['used_at'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'Replay rejected: token already used.',
			);
		}
		if ( ! empty( $row['expires_at'] ) && strtotime( (string) $row['expires_at'] ) < time() ) {
			return array(
				'ok'    => false,
				'error' => 'Replay rejected: token expired.',
			);
		}
		$row['used_at'] = Store::now();
		Store::put( 'tokens', $row );

		return array(
			'ok'    => true,
			'error' => '',
			'row'   => $row,
		);
	}

	/**
	 * Signed local REST: timestamp + nonce + signature.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function verify_signed( string $payload, string $signature, string $nonce, int $timestamp, int $skew = 300 ): array {
		if ( abs( time() - $timestamp ) > $skew ) {
			return array(
				'ok'    => false,
				'error' => 'Replay rejected: timestamp skew.',
			);
		}
		$used = Store::first( 'tokens', array( 'nonce' => $nonce, 'purpose' => 'signed' ) );
		if ( $used ) {
			return array(
				'ok'    => false,
				'error' => 'Replay rejected: nonce reused.',
			);
		}
		if ( ! Crypto::verify( $timestamp . '.' . $nonce . '.' . $payload, $signature ) ) {
			return array(
				'ok'    => false,
				'error' => 'Replay rejected: bad signature.',
			);
		}
		Store::put(
			'tokens',
			array(
				'project_id' => 0,
				'token_hash' => Crypto::hash( $nonce ),
				'nonce'      => $nonce,
				'purpose'    => 'signed',
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + $skew ),
				'used_at'    => Store::now(),
				'created_at' => Store::now(),
			)
		);

		return array(
			'ok'    => true,
			'error' => '',
		);
	}
}
