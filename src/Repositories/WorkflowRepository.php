<?php
/**
 * Durable workflows, steps, and checkpoints.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Workflow + step persistence.
 */
class WorkflowRepository {

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function save_workflow( array $data ): array {
		$row = array(
			'project_id'      => isset( $data['project_id'] ) ? (int) $data['project_id'] : 0,
			'organization_id' => isset( $data['organization_id'] ) ? (string) $data['organization_id'] : '',
			'status'          => isset( $data['status'] ) ? (string) $data['status'] : 'draft',
			'current_step'    => isset( $data['current_step'] ) ? (string) $data['current_step'] : '',
			'checkpoint'      => isset( $data['checkpoint'] ) && is_array( $data['checkpoint'] ) ? $data['checkpoint'] : array(),
			'result'          => isset( $data['result'] ) && is_array( $data['result'] ) ? $data['result'] : array(),
			'updated_at'      => Store::now(),
		);
		if ( isset( $data['id'] ) ) {
			$existing = Store::get( 'workflows', (int) $data['id'] );
			if ( $existing ) {
				$row['id']         = (int) $existing['id'];
				$row['uuid']       = $existing['uuid'];
				$row['created_at'] = $existing['created_at'];
			}
		}
		if ( empty( $row['created_at'] ) ) {
			$row['created_at'] = Store::now();
		}

		return Store::put( 'workflows', $row );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find_workflow( $id ) {
		return Store::get( 'workflows', $id );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function for_project( int $project_id ) {
		return Store::first( 'workflows', array( 'project_id' => $project_id ) );
	}

	/**
	 * Idempotent step create. Same key does not duplicate.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function ensure_step( array $data ): array {
		$key = isset( $data['idempotency_key'] ) ? (string) $data['idempotency_key'] : '';
		if ( '' !== $key ) {
			$existing = Store::get( 'steps', $key );
			if ( $existing ) {
				return $existing;
			}
		}

		$row = array(
			'workflow_id'     => isset( $data['workflow_id'] ) ? (int) $data['workflow_id'] : 0,
			'project_id'      => isset( $data['project_id'] ) ? (int) $data['project_id'] : 0,
			'step_key'        => isset( $data['step_key'] ) ? (string) $data['step_key'] : '',
			'status'          => isset( $data['status'] ) ? (string) $data['status'] : 'pending',
			'idempotency_key' => $key,
			'lock_token'      => '',
			'result'          => array(),
			'attempt'         => 0,
			'created_at'      => Store::now(),
			'updated_at'      => Store::now(),
		);

		return Store::put( 'steps', $row );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public function save_step( array $row ): array {
		$row['updated_at'] = Store::now();

		return Store::put( 'steps', $row );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function steps_for( int $workflow_id ): array {
		return Store::where( 'steps', array( 'workflow_id' => $workflow_id ) );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function step_by_key( int $workflow_id, string $step_key ) {
		return Store::first(
			'steps',
			array(
				'workflow_id' => $workflow_id,
				'step_key'    => $step_key,
			)
		);
	}

	/**
	 * @param array<string, mixed> $cursor
	 * @return array<string, mixed>
	 */
	public function checkpoint( int $workflow_id, int $project_id, string $step_key, array $cursor ): array {
		$existing = Store::first(
			'checkpoints',
			array(
				'workflow_id' => $workflow_id,
				'step_key'    => $step_key,
			)
		);
		$row      = array(
			'workflow_id' => $workflow_id,
			'project_id'  => $project_id,
			'step_key'    => $step_key,
			'cursor'      => $cursor,
			'created_at'  => Store::now(),
		);
		if ( $existing ) {
			$row['id'] = (int) $existing['id'];
		}

		return Store::put( 'checkpoints', $row );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function last_checkpoint( int $workflow_id ) {
		$rows = Store::where( 'checkpoints', array( 'workflow_id' => $workflow_id ) );
		if ( ! $rows ) {
			return null;
		}

		return $rows[ count( $rows ) - 1 ];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function scoped_step( $id, int $project_id ) {
		return Store::scoped_get( 'steps', $id, $project_id );
	}
}
