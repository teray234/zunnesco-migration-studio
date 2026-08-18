<?php
/**
 * In-memory fallback for tests plus wpdb when WordPress is present.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared bag for Core tables. Project filters are applied by callers.
 */
class Store {

	/**
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private static $bags = array();

	/**
	 * @var array<string, int>
	 */
	private static $next = array();

	/**
	 * @var array<string, bool>
	 */
	private static $locks = array();

	public static function memory(): bool {
		if ( defined( 'ZNMS_FORCE_MEMORY_STORE' ) && ZNMS_FORCE_MEMORY_STORE ) {
			return true;
		}

		return ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] );
	}

	public static function reset(): void {
		self::$bags  = array();
		self::$next  = array();
		self::$locks = array();
	}

	public static function table( string $suffix ): string {
		global $wpdb;
		$prefix = isset( $wpdb ) && isset( $wpdb->prefix ) ? $wpdb->prefix : 'wp_';

		return $prefix . $suffix;
	}

	/**
	 * @param mixed $data
	 */
	public static function encode( $data ): string {
		if ( function_exists( 'wp_json_encode' ) ) {
			$json = wp_json_encode( $data );
			return is_string( $json ) ? $json : '{}';
		}
		$json = json_encode( $data );

		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function decode( $json ): array {
		if ( is_array( $json ) ) {
			return $json;
		}
		$decoded = json_decode( (string) $json, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	public static function now(): string {
		if ( function_exists( 'current_time' ) ) {
			return current_time( 'mysql' );
		}

		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function user_id(): int {
		if ( function_exists( 'get_current_user_id' ) ) {
			return (int) get_current_user_id();
		}

		return 0;
	}

	public static function uuid(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}

		$hex = bin2hex( function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 ) );

		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
	}

	/**
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'projects'    => 'zn_ms_projects',
			'workflows'   => 'zn_ms_workflows',
			'steps'       => 'zn_ms_steps',
			'checkpoints' => 'zn_ms_checkpoints',
			'artifacts'   => 'zn_ms_artifacts',
			'connections' => 'zn_ms_connections',
			'backups'     => 'zn_ms_backups',
			'packages'    => 'zn_ms_packages',
			'tokens'      => 'zn_ms_tokens',
			'logs'        => 'zn_ms_logs',
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function all( string $bag ): array {
		if ( ! self::memory() ) {
			self::hydrate( $bag );
		}

		return isset( self::$bags[ $bag ] ) ? array_values( self::$bags[ $bag ] ) : array();
	}

	/**
	 * @param array<string, mixed> $where
	 * @return array<int, array<string, mixed>>
	 */
	public static function where( string $bag, array $where ): array {
		$out = array();
		foreach ( self::all( $bag ) as $row ) {
			$ok = true;
			foreach ( $where as $key => $value ) {
				if ( ! isset( $row[ $key ] ) || (string) $row[ $key ] !== (string) $value ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get( string $bag, $id ) {
		if ( ! self::memory() ) {
			self::hydrate( $bag );
		}
		if ( is_numeric( $id ) ) {
			return isset( self::$bags[ $bag ][ (int) $id ] ) ? self::$bags[ $bag ][ (int) $id ] : null;
		}
		foreach ( self::all( $bag ) as $row ) {
			foreach ( array( 'uuid', 'slug', 'idempotency_key', 'nonce', 'token_hash' ) as $key ) {
				if ( isset( $row[ $key ] ) && (string) $row[ $key ] === (string) $id ) {
					return $row;
				}
			}
		}

		return null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function first( string $bag, array $where ) {
		$rows = self::where( $bag, $where );

		return $rows ? $rows[0] : null;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function put( string $bag, array $row ): array {
		if ( ! isset( self::$bags[ $bag ] ) ) {
			self::$bags[ $bag ] = array();
			self::$next[ $bag ] = 1;
		}
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( ! $id ) {
			$id                 = self::$next[ $bag ];
			self::$next[ $bag ] = $id + 1;
			$row['id']          = $id;
		} elseif ( $id >= self::$next[ $bag ] ) {
			self::$next[ $bag ] = $id + 1;
		}
		if ( empty( $row['uuid'] ) && in_array( $bag, array( 'projects', 'workflows' ), true ) ) {
			$row['uuid'] = self::uuid();
		}
		self::$bags[ $bag ][ $id ] = $row;
		if ( ! self::memory() ) {
			self::flush_row( $bag, $row );
		}

		return $row;
	}

	public static function delete( string $bag, int $id ): void {
		unset( self::$bags[ $bag ][ $id ] );
		if ( ! self::memory() && isset( self::tables()[ $bag ] ) ) {
			global $wpdb;
			$wpdb->delete( self::table( self::tables()[ $bag ] ), array( 'id' => $id ) );
		}
	}

	private static function hydrate( string $bag ): void {
		if ( isset( self::$bags[ $bag ] ) ) {
			return;
		}
		if ( ! isset( self::tables()[ $bag ] ) ) {
			self::$bags[ $bag ] = array();
			self::$next[ $bag ] = 1;
			return;
		}
		global $wpdb;
		$table = self::table( self::tables()[ $bag ] );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		self::$bags[ $bag ] = array();
		self::$next[ $bag ] = 1;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row = self::inflate( $row );
			$id  = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id ) {
				self::$bags[ $bag ][ $id ] = $row;
				if ( $id >= self::$next[ $bag ] ) {
					self::$next[ $bag ] = $id + 1;
				}
			}
		}
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function inflate( array $row ): array {
		$json_keys = array(
			'source_json'     => 'source',
			'dest_json'       => 'dest',
			'settings_json'   => 'settings',
			'preflight_json'  => 'preflight',
			'checkpoint_json' => 'checkpoint',
			'result_json'     => 'result',
			'cursor_json'     => 'cursor',
			'manifest_json'   => 'manifest',
			'context_json'    => 'context',
		);
		foreach ( $json_keys as $col => $alias ) {
			if ( isset( $row[ $col ] ) ) {
				$row[ $alias ] = self::decode( $row[ $col ] );
			}
		}

		return $row;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private static function flush_row( string $bag, array $row ): void {
		if ( ! isset( self::tables()[ $bag ] ) ) {
			return;
		}
		global $wpdb;
		$table = self::table( self::tables()[ $bag ] );
		$db    = $row;
		$map   = array(
			'source'     => 'source_json',
			'dest'       => 'dest_json',
			'settings'   => 'settings_json',
			'preflight'  => 'preflight_json',
			'checkpoint' => 'checkpoint_json',
			'result'     => 'result_json',
			'cursor'     => 'cursor_json',
			'manifest'   => 'manifest_json',
			'context'    => 'context_json',
		);
		foreach ( $map as $alias => $col ) {
			unset( $db[ $alias ] );
			if ( isset( $row[ $alias ] ) && is_array( $row[ $alias ] ) ) {
				$db[ $col ] = self::encode( $row[ $alias ] );
			}
		}
		$id = isset( $db['id'] ) ? (int) $db['id'] : 0;
		if ( $id ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( $exists ) {
				$wpdb->update( $table, $db, array( 'id' => $id ) );
				return;
			}
		}
		$wpdb->insert( $table, $db );
	}

	public static function acquire( string $key ): bool {
		if ( ! empty( self::$locks[ $key ] ) ) {
			return false;
		}
		self::$locks[ $key ] = true;

		return true;
	}

	public static function release( string $key ): void {
		unset( self::$locks[ $key ] );
	}

	/**
	 * Cross-project isolation. Empty project_id is denied.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function scoped_get( string $bag, $id, int $project_id ) {
		if ( $project_id < 1 ) {
			return null;
		}
		$row = self::get( $bag, $id );
		if ( ! $row || ! isset( $row['project_id'] ) || (int) $row['project_id'] !== $project_id ) {
			return null;
		}

		return $row;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_project( string $bag, int $project_id ): array {
		if ( $project_id < 1 ) {
			return array();
		}

		return self::where( $bag, array( 'project_id' => $project_id ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_org( string $bag, string $organization_id, string $workspace_id = '' ): array {
		if ( '' === $organization_id ) {
			return array();
		}
		$where = array( 'organization_id' => $organization_id );
		if ( '' !== $workspace_id ) {
			$where['workspace_id'] = $workspace_id;
		}

		return self::where( $bag, $where );
	}
}
