<?php
/**
 * Selected tables, batched rows, checkpoint per table/batch. No arbitrary SQL.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stream DB table batches. Retry does not duplicate (primary key).
 */
class DbMigrate {

	/**
	 * @param array<int, string> $tables
	 * @param array<string, mixed> $checkpoint
	 * @return array{ok:bool,tables:array<int,array<string,mixed>>,checkpoint:array<string,mixed>,error:string,rows:int}
	 */
	public static function export_tables( array $tables, array $rows_by_table, array $checkpoint = array(), int $batch = 100 ): array {
		$sql = SqlGuard::allow( isset( $checkpoint['sql'] ) ? (string) $checkpoint['sql'] : '' );
		if ( ! $sql['ok'] ) {
			return array(
				'ok'         => false,
				'tables'     => array(),
				'checkpoint' => $checkpoint,
				'error'      => $sql['error'],
				'rows'       => 0,
			);
		}
		$tables  = SqlGuard::selected_tables( $tables );
		$done    = isset( $checkpoint['completed_tables'] ) && is_array( $checkpoint['completed_tables'] ) ? $checkpoint['completed_tables'] : array();
		$reports = array();
		$total   = 0;
		foreach ( $tables as $table ) {
			$all   = isset( $rows_by_table[ $table ] ) && is_array( $rows_by_table[ $table ] ) ? $rows_by_table[ $table ] : array();
			$start = 0;
			if ( isset( $checkpoint['table'] ) && $checkpoint['table'] === $table && isset( $checkpoint['offset'] ) ) {
				$start = (int) $checkpoint['offset'];
			} elseif ( in_array( $table, $done, true ) ) {
				$reports[] = array(
					'table' => $table,
					'rows'  => count( $all ),
					'skip'  => true,
				);
				$total += count( $all );
				continue;
			}
			$seen = array();
			$copied = 0;
			for ( $i = $start; $i < count( $all ); $i += $batch ) {
				$chunk = array_slice( $all, $i, $batch );
				foreach ( $chunk as $row ) {
					$key = self::row_key( $row );
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ] = true;
					++$copied;
				}
				$checkpoint['table']  = $table;
				$checkpoint['offset'] = $i + $batch;
			}
			$done[]               = $table;
			$checkpoint['completed_tables'] = array_values( array_unique( $done ) );
			$reports[]            = array(
				'table' => $table,
				'rows'  => $copied,
				'skip'  => false,
			);
			$total += $copied;
		}

		return array(
			'ok'         => true,
			'tables'     => $reports,
			'checkpoint' => $checkpoint,
			'error'      => '',
			'rows'       => $total,
		);
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public static function row_key( array $row ): string {
		if ( isset( $row['ID'] ) ) {
			return 'ID:' . $row['ID'];
		}
		if ( isset( $row['id'] ) ) {
			return 'id:' . $row['id'];
		}
		if ( isset( $row['meta_id'] ) ) {
			return 'meta_id:' . $row['meta_id'];
		}

		return Crypto::sha256( (string) json_encode( $row ) );
	}

	/**
	 * Dest backup must exist and pass integrity before overwrite.
	 *
	 * @param array<string, mixed>|null $backup
	 * @return array{ok:bool,error:string}
	 */
	public static function may_overwrite( $backup ): array {
		if ( ! is_array( $backup ) ) {
			return array(
				'ok'    => false,
				'error' => 'Destination backup is required before overwrite.',
			);
		}
		$status = isset( $backup['status'] ) ? (string) $backup['status'] : '';
		if ( ! in_array( $status, array( 'checksum_ok', 'restore_verified' ), true ) ) {
			return array(
				'ok'    => false,
				'error' => 'Destination backup integrity must be verified before overwrite.',
			);
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}
}
