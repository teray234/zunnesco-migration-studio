<?php
/**
 * Never log DB/SFTP passwords, private keys, tokens, WP salts, or post content.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redacts secrets from previews, logs, packages, and REST payloads.
 */
class Redactor {

	const MASK = '[REDACTED]';

	/**
	 * @return array<int, string>
	 */
	public static function secret_keys(): array {
		return array(
			'authorization',
			'x-api-key',
			'api_key',
			'apikey',
			'api-key',
			'token',
			'access_token',
			'refresh_token',
			'client_secret',
			'password',
			'db_password',
			'sftp_password',
			'secret',
			'private_key',
			'privatekey',
			'auth_key',
			'secure_auth_key',
			'logged_in_key',
			'nonce_key',
			'auth_salt',
			'secure_auth_salt',
			'logged_in_salt',
			'nonce_salt',
			'ciphertext',
			'connector_secret',
			'post_content',
			'post_content_filtered',
		);
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	public static function redact( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $child ) {
				$lower = strtolower( (string) $key );
				if ( in_array( $lower, self::secret_keys(), true ) || self::looks_secret( $lower ) ) {
					$out[ $key ] = self::MASK;
					continue;
				}
				$out[ $key ] = self::redact( $child );
			}

			return $out;
		}

		if ( is_string( $value ) ) {
			return self::redact_string( $value );
		}

		return $value;
	}

	public static function looks_secret( string $lower ): bool {
		foreach ( array( 'password', 'secret', 'token', 'salt', 'private_key', 'ciphertext' ) as $needle ) {
			if ( false !== strpos( $lower, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	public static function redact_string( string $value ): string {
		$value = preg_replace( '/Bearer\s+[A-Za-z0-9\-\._~\+\/]+=*/i', 'Bearer ' . self::MASK, $value );
		$value = preg_replace( '/(Authorization\s*:\s*)(.+)/i', '$1' . self::MASK, $value );
		$value = preg_replace( '/(password\s*[:=]\s*)([^\s&]+)/i', '$1' . self::MASK, $value );
		$value = preg_replace( '/(AUTH_KEY|SECURE_AUTH_KEY|LOGGED_IN_KEY|NONCE_KEY|AUTH_SALT|SECURE_AUTH_SALT|LOGGED_IN_SALT|NONCE_SALT)\s*[:=]\s*[^\s]+/i', '$1=' . self::MASK, $value );

		return is_string( $value ) ? $value : self::MASK;
	}

	/**
	 * Strip credential slots entirely (project duplicate / package export).
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public static function strip_credentials( array $data ): array {
		$banned = self::secret_keys();
		$out    = array();
		foreach ( $data as $key => $value ) {
			$lower = strtolower( (string) $key );
			if ( in_array( $lower, $banned, true ) || self::looks_secret( $lower ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = self::strip_credentials( $value );
				continue;
			}
			$out[ $key ] = $value;
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $manifest
	 */
	public static function package_has_credentials( array $manifest ): bool {
		$json = strtolower( (string) json_encode( $manifest ) );
		foreach ( array( 'password', 'private_key', 'auth_salt', 'connector_secret', 'db_password', 'sftp_password' ) as $needle ) {
			if ( false !== strpos( $json, $needle ) && false === strpos( $json, '[redacted]' ) ) {
				return true;
			}
		}

		return false;
	}
}
