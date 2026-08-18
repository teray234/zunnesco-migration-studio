<?php
/**
 * Path jail: ABSPATH / wp-content only. Deny zip-slip and symlink escape.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves and validates relative paths.
 */
class PathJail {

	/**
	 * @return array<int, string>
	 */
	public static function roots(): array {
		$roots = array();
		if ( defined( 'ABSPATH' ) ) {
			$roots[] = (string) ABSPATH;
		}
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$roots[] = (string) WP_CONTENT_DIR;
		} elseif ( defined( 'ABSPATH' ) ) {
			$roots[] = rtrim( (string) ABSPATH, '/\\' ) . DIRECTORY_SEPARATOR . 'wp-content';
		}

		return $roots;
	}

	public static function normalize( string $path ): string {
		$path = str_replace( array( '\\', "\0" ), array( '/', '' ), $path );
		$path = preg_replace( '#/+#', '/', $path );

		return (string) $path;
	}

	public static function is_escape( string $relative ): bool {
		$relative = self::normalize( $relative );
		if ( '' === $relative ) {
			return true;
		}
		if ( preg_match( '#^(?:[a-zA-Z]:)?/#', $relative ) ) {
			return true;
		}
		if ( false !== strpos( $relative, '..' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array{ok:bool,path:string,error:string}
	 */
	public static function resolve( string $relative, string $root = '' ): array {
		if ( self::is_escape( $relative ) ) {
			return array(
				'ok'    => false,
				'path'  => '',
				'error' => 'Path escapes the jail.',
			);
		}
		$root = '' !== $root ? $root : ( defined( 'ABSPATH' ) ? (string) ABSPATH : sys_get_temp_dir() );
		$root = rtrim( str_replace( '\\', '/', $root ), '/' );
		$full = $root . '/' . ltrim( self::normalize( $relative ), '/' );

		return self::allow( $full, $root );
	}

	/**
	 * @return array{ok:bool,path:string,error:string}
	 */
	public static function allow( string $path, string $root = '' ): array {
		$real = realpath( $path );
		if ( false === $real ) {
			$parent = realpath( dirname( $path ) );
			$real   = $parent ? $parent . DIRECTORY_SEPARATOR . basename( $path ) : $path;
		}
		$real = str_replace( '\\', '/', $real );

		if ( is_link( $path ) ) {
			$target = readlink( $path );
			if ( is_string( $target ) && ( self::is_escape( $target ) || ! self::inside( $target, $root ) ) ) {
				return array(
					'ok'    => false,
					'path'  => '',
					'error' => 'Symlink escape denied.',
				);
			}
			$resolved = realpath( $path );
			if ( $resolved && ! self::inside( $resolved, $root ) ) {
				return array(
					'ok'    => false,
					'path'  => '',
					'error' => 'Symlink escape denied.',
				);
			}
		}

		if ( ! self::inside( $real, $root ) ) {
			return array(
				'ok'    => false,
				'path'  => '',
				'error' => 'Path is outside ABSPATH / wp-content.',
			);
		}

		return array(
			'ok'    => true,
			'path'  => $real,
			'error' => '',
		);
	}

	public static function inside( string $path, string $root = '' ): bool {
		$path = rtrim( str_replace( '\\', '/', $path ), '/' );
		foreach ( self::candidate_roots( $root ) as $jail ) {
			$jail = rtrim( str_replace( '\\', '/', $jail ), '/' );
			$real = realpath( $jail );
			if ( $real ) {
				$jail = str_replace( '\\', '/', $real );
			}
			if ( $path === $jail || 0 === strpos( $path, $jail . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<int, string>
	 */
	private static function candidate_roots( string $root ): array {
		$roots = self::roots();
		if ( '' !== $root ) {
			array_unshift( $roots, $root );
		}

		return $roots;
	}
}
