<?php
/**
 * Integer minor units + ISO currency. Never floats for meters.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money and usage meters.
 */
class Money {

	public static function amount( $value ): int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) ) {
			return (int) round( $value );
		}

		return (int) $value;
	}

	public static function currency( string $code ): string {
		$code = strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', $code ) );
		if ( 3 !== strlen( $code ) ) {
			return 'USD';
		}

		return $code;
	}

	public static function format( int $minor, string $currency = 'USD' ): string {
		$major = intdiv( $minor, 100 );
		$cents = abs( $minor % 100 );

		return sprintf( '%s %d.%02d', self::currency( $currency ), $major, $cents );
	}

	public static function clamp_non_negative( int $minor ): int {
		return $minor < 0 ? 0 : $minor;
	}
}
