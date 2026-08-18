<?php
/**
 * Encrypt credentials and package artifacts. Short-lived tokens.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AES-256-CBC + HMAC tokens.
 */
class Crypto {

	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$key = self::key();
		$iv  = random_bytes( 16 );
		$raw = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $raw ) {
			return '';
		}

		return 'enc:' . base64_encode( $iv . $raw );
	}

	public static function decrypt( string $stored ): string {
		if ( 0 !== strpos( $stored, 'enc:' ) ) {
			return '';
		}
		$blob = base64_decode( substr( $stored, 4 ), true );
		if ( ! is_string( $blob ) || strlen( $blob ) < 17 ) {
			return '';
		}
		$iv  = substr( $blob, 0, 16 );
		$raw = substr( $blob, 16 );
		$out = openssl_decrypt( $raw, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );

		return is_string( $out ) ? $out : '';
	}

	public static function hash( string $value ): string {
		return hash_hmac( 'sha256', $value, self::key_hex() );
	}

	public static function sign( string $payload ): string {
		return hash_hmac( 'sha256', $payload, self::connector_secret() );
	}

	public static function verify( string $payload, string $signature ): bool {
		$expected = self::sign( $payload );

		return hash_equals( $expected, $signature );
	}

	public static function random_token( int $bytes = 32 ): string {
		return bin2hex( function_exists( 'random_bytes' ) ? random_bytes( $bytes ) : openssl_random_pseudo_bytes( $bytes ) );
	}

	public static function sha256_file( string $path ): string {
		if ( ! is_readable( $path ) ) {
			return '';
		}

		return (string) hash_file( 'sha256', $path );
	}

	public static function sha256( string $data ): string {
		return hash( 'sha256', $data );
	}

	public static function connector_secret(): string {
		if ( function_exists( 'get_option' ) ) {
			$saved = (string) get_option( 'znms_connector_secret', '' );
			if ( '' !== $saved ) {
				return $saved;
			}
		}
		if ( defined( 'ZNMS_TEST_CONNECTOR_SECRET' ) ) {
			return (string) ZNMS_TEST_CONNECTOR_SECRET;
		}

		return self::key_hex();
	}

	private static function key(): string {
		return hash( 'sha256', self::key_hex(), true );
	}

	private static function key_hex(): string {
		$seed = '';
		if ( defined( 'AUTH_KEY' ) ) {
			$seed .= AUTH_KEY;
		}
		if ( defined( 'SECURE_AUTH_KEY' ) ) {
			$seed .= SECURE_AUTH_KEY;
		}
		if ( '' === $seed ) {
			$seed = 'znms-local-test-key-not-for-production';
		}

		return hash( 'sha256', $seed );
	}
}
