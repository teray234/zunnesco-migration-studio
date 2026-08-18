<?php
/**
 * SSRF: remote URL download allowlist / block private, loopback, metadata.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Restrict outbound downloads.
 */
class UrlGuard {

	/**
	 * @return array<int, string>
	 */
	public static function blocked_hosts(): array {
		return array(
			'localhost',
			'127.0.0.1',
			'0.0.0.0',
			'::1',
			'169.254.169.254',
			'metadata.google.internal',
		);
	}

	public static function is_blocked_host( string $host ): bool {
		$host = strtolower( trim( $host, '[]' ) );
		if ( in_array( $host, self::blocked_hosts(), true ) ) {
			return true;
		}
		if ( self::is_private_ip( $host ) ) {
			return true;
		}

		$resolved = self::resolve_host( $host );
		foreach ( $resolved as $ip ) {
			if ( self::is_private_ip( $ip ) ) {
				return true;
			}
		}

		return false;
	}

	public static function is_blocked_url( string $url ): bool {
		$parts = self::parse( $url );
		if ( empty( $parts['host'] ) ) {
			return true;
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
			return true;
		}

		return self::is_blocked_host( (string) $parts['host'] );
	}

	/**
	 * @param array<int, string> $allowlist
	 * @return array{ok:bool,error:string}
	 */
	public static function allow_download( string $url, array $allowlist = array() ): array {
		if ( self::is_blocked_url( $url ) ) {
			return array(
				'ok'    => false,
				'error' => 'SSRF blocked: private, loopback, or metadata URL.',
			);
		}
		$parts = self::parse( $url );
		if ( empty( $parts['scheme'] ) || 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'Remote downloads require HTTPS.',
			);
		}
		if ( $allowlist ) {
			$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
			$ok   = false;
			foreach ( $allowlist as $allowed ) {
				if ( strtolower( (string) $allowed ) === $host ) {
					$ok = true;
					break;
				}
			}
			if ( ! $ok ) {
				return array(
					'ok'    => false,
					'error' => 'Host is not on the download allowlist.',
				);
			}
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	public static function is_private_ip( string $ip ): bool {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			if ( false === $long ) {
				return true;
			}
			$ranges = array(
				array( ip2long( '10.0.0.0' ), ip2long( '10.255.255.255' ) ),
				array( ip2long( '127.0.0.0' ), ip2long( '127.255.255.255' ) ),
				array( ip2long( '169.254.0.0' ), ip2long( '169.254.255.255' ) ),
				array( ip2long( '172.16.0.0' ), ip2long( '172.31.255.255' ) ),
				array( ip2long( '192.168.0.0' ), ip2long( '192.168.255.255' ) ),
				array( ip2long( '0.0.0.0' ), ip2long( '0.255.255.255' ) ),
			);
			foreach ( $ranges as $range ) {
				if ( $long >= $range[0] && $long <= $range[1] ) {
					return true;
				}
			}

			return false;
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			if ( in_array( $ip, array( '::1', '::' ), true ) ) {
				return true;
			}
			$lower = strtolower( $ip );
			if ( 0 === strpos( $lower, 'fc' ) || 0 === strpos( $lower, 'fd' ) || 0 === strpos( $lower, 'fe80' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<int, string>
	 */
	public static function resolve_host( string $host ): array {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		if ( ! function_exists( 'gethostbynamel' ) ) {
			return array();
		}
		$ips = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		return is_array( $ips ) ? $ips : array();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function parse( string $url ): array {
		if ( function_exists( 'wp_parse_url' ) ) {
			$parts = wp_parse_url( $url );
			return is_array( $parts ) ? $parts : array();
		}
		$parts = parse_url( $url );

		return is_array( $parts ) ? $parts : array();
	}
}
