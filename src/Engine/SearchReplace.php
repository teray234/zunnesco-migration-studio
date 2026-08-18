<?php
/**
 * Serialized-safe URL/path replace. Never blind string replace on serialized PHP.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unserialize with classes disabled. Dry-run. Report malformed.
 */
class SearchReplace {

	/**
	 * @param mixed $value
	 * @return array{ok:bool,value:mixed,changed:int,malformed:int,wrote:bool,errors:array<int,string>}
	 */
	public static function apply( $value, string $search, string $replace, bool $dry_run = true ): array {
		$errors    = array();
		$changed   = 0;
		$malformed = 0;
		$out       = self::walk( $value, $search, $replace, $changed, $malformed, $errors );

		return array(
			'ok'        => 0 === $malformed,
			'value'     => $dry_run ? $value : $out,
			'changed'   => $changed,
			'malformed' => $malformed,
			'wrote'     => ! $dry_run && 0 === $malformed && $changed > 0,
			'errors'    => $errors,
			'dry_run'   => $dry_run,
		);
	}

	/**
	 * @param array<string, mixed> $project
	 * @return array<string, mixed>
	 */
	public static function dry_run_project( array $project, string $search = '', string $replace = '' ): array {
		$source = isset( $project['source'] ) && is_array( $project['source'] ) ? $project['source'] : array();
		$dest   = isset( $project['dest'] ) && is_array( $project['dest'] ) ? $project['dest'] : array();
		if ( '' === $search ) {
			$search = isset( $source['url'] ) ? (string) $source['url'] : '';
		}
		if ( '' === $replace ) {
			$replace = isset( $dest['url'] ) ? (string) $dest['url'] : '';
		}
		$samples = isset( $project['settings']['replace_samples'] ) && is_array( $project['settings']['replace_samples'] )
			? $project['settings']['replace_samples']
			: array();

		$reports = array();
		$changed = 0;
		$bad     = 0;
		foreach ( $samples as $i => $sample ) {
			$result    = self::apply( $sample, $search, $replace, true );
			$reports[] = $result;
			$changed  += (int) $result['changed'];
			$bad      += (int) $result['malformed'];
		}

		return array(
			'ok'        => true,
			'verified'  => false,
			'dry_run'   => true,
			'wrote'     => false,
			'search'    => $search,
			'replace'   => $replace,
			'changed'   => $changed,
			'malformed' => $bad,
			'samples'   => $reports,
			'message'   => 'Dry-run only. Source is preserved. No writes.',
		);
	}

	/**
	 * @param mixed $value
	 * @param array<int, string> $errors
	 * @return mixed
	 */
	private static function walk( $value, string $search, string $replace, int &$changed, int &$malformed, array &$errors ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $child ) {
				$out[ $key ] = self::walk( $child, $search, $replace, $changed, $malformed, $errors );
			}

			return $out;
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( self::is_serialized( $value ) ) {
			return self::replace_serialized( $value, $search, $replace, $changed, $malformed, $errors );
		}
		$json = json_decode( $value, true );
		if ( is_array( $json ) && null !== $json && ( '{' === substr( trim( $value ), 0, 1 ) || '[' === substr( trim( $value ), 0, 1 ) ) ) {
			$walked = self::walk( $json, $search, $replace, $changed, $malformed, $errors );
			$enc    = json_encode( $walked );

			return is_string( $enc ) ? $enc : $value;
		}
		if ( '' !== $search && false !== strpos( $value, $search ) ) {
			++$changed;

			return str_replace( $search, $replace, $value );
		}

		return $value;
	}

	/**
	 * @param array<int, string> $errors
	 */
	private static function replace_serialized( string $value, string $search, string $replace, int &$changed, int &$malformed, array &$errors ): string {
		$un = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $un && 'b:0;' !== $value ) {
			++$malformed;
			$errors[] = 'Malformed serialized data was reported and not rewritten.';

			return $value;
		}
		$walked = self::walk( $un, $search, $replace, $changed, $malformed, $errors );
		$out    = serialize( $walked );
		$check  = @unserialize( $out, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $check && 'b:0;' !== $out ) {
			++$malformed;
			$errors[] = 'Re-serialize produced invalid data; original kept.';

			return $value;
		}

		return $out;
	}

	public static function is_serialized( string $data ): bool {
		$data = trim( $data );
		if ( 'N;' === $data ) {
			return true;
		}
		if ( ! preg_match( '/^[aOsibd]:/', $data ) ) {
			return false;
		}

		return (bool) preg_match( '/^[aOsibd]:[0-9]+[:;{]/', $data ) || (bool) preg_match( '/^[b]:[01];$/', $data ) || (bool) preg_match( '/^[i]:-?[0-9]+;$/', $data );
	}
}
