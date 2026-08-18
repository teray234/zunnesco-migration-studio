<?php
/**
 * Clone: new secrets/salts/identity, URL replace, disable mail/payments/webhooks.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preserve-salts is not offered in Core.
 */
class CloneEngine {

	/**
	 * @param array<string, mixed> $project
	 * @return array<string, mixed>
	 */
	public static function prepare( array $project, $dest_backup = null ): array {
		$guard = DbMigrate::may_overwrite( is_array( $dest_backup ) ? $dest_backup : null );
		if ( ! $guard['ok'] && 'package' !== ( isset( $project['intent'] ) ? $project['intent'] : '' ) ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'error'    => $guard['error'],
			);
		}

		$identity = self::rotate_identity();
		$flags    = self::disable_nonprod();
		$source   = isset( $project['source'] ) && is_array( $project['source'] ) ? $project['source'] : array();
		$dest     = isset( $project['dest'] ) && is_array( $project['dest'] ) ? $project['dest'] : array();
		$search   = isset( $source['url'] ) ? (string) $source['url'] : '';
		$replace  = isset( $dest['url'] ) ? (string) $dest['url'] : 'https://staging.example.test';
		$dry      = SearchReplace::apply(
			array(
				'siteurl' => $search,
				'home'    => $search,
			),
			$search,
			$replace,
			true
		);

		return array(
			'ok'                 => true,
			'verified'           => false,
			'identity'           => $identity,
			'nonprod'            => $flags,
			'replace_dry_run'    => $dry,
			'preserve_salts'     => false,
			'rollback'           => array(
				'dest_backup_id' => is_array( $dest_backup ) && isset( $dest_backup['id'] ) ? (int) $dest_backup['id'] : 0,
				'source_touched' => false,
			),
			'message'            => 'Clone rehearsal prepared. New salts and connector identity. Mail/payments/webhooks disabled. Source preserved.',
		);
	}

	/**
	 * @return array<string, string>
	 */
	public static function rotate_identity(): array {
		return array(
			'install_uuid'      => self::uuid(),
			'connector_id'      => self::uuid(),
			'auth_key'          => Crypto::random_token( 32 ),
			'secure_auth_key'   => Crypto::random_token( 32 ),
			'logged_in_key'     => Crypto::random_token( 32 ),
			'nonce_key'         => Crypto::random_token( 32 ),
			'auth_salt'         => Crypto::random_token( 32 ),
			'secure_auth_salt'  => Crypto::random_token( 32 ),
			'logged_in_salt'    => Crypto::random_token( 32 ),
			'nonce_salt'        => Crypto::random_token( 32 ),
		);
	}

	/**
	 * @return array<string, bool>
	 */
	public static function disable_nonprod(): array {
		return array(
			'mail'      => false,
			'payments'  => false,
			'webhooks'  => false,
			'real_email'=> false,
		);
	}

	public static function salts_rotated( array $before, array $after ): bool {
		foreach ( array( 'auth_salt', 'secure_auth_salt', 'logged_in_salt', 'nonce_salt', 'install_uuid', 'connector_id' ) as $key ) {
			if ( empty( $after[ $key ] ) || ( isset( $before[ $key ] ) && $before[ $key ] === $after[ $key ] ) ) {
				return false;
			}
		}

		return true;
	}

	private static function uuid(): string {
		$hex = bin2hex( function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 ) );

		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
	}
}
