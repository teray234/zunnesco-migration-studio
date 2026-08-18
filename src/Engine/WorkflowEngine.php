<?php
/**
 * Durable, resumable workflows. Steps are idempotent. Locks prevent duplicates.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

use Zunnesco\MigrationStudio\Integrations\AiGuard;
use Zunnesco\MigrationStudio\Repositories\ProjectRepository;
use Zunnesco\MigrationStudio\Repositories\Store;
use Zunnesco\MigrationStudio\Repositories\WorkflowRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pause/resume from checkpoint. Cancel where safe.
 */
class WorkflowEngine {

	/**
	 * @var WorkflowRepository
	 */
	private $workflows;

	/**
	 * @var ProjectRepository
	 */
	private $projects;

	public function __construct() {
		$this->workflows = new WorkflowRepository();
		$this->projects  = new ProjectRepository();
	}

	/**
	 * @return array<int, string>
	 */
	public static function steps_for( string $intent ): array {
		if ( 'backup' === $intent ) {
			return array( 'preflight', 'dest_backup', 'validate', 'complete' );
		}
		if ( 'clone' === $intent ) {
			return array( 'preflight', 'dest_backup', 'file_export', 'db_export', 'search_replace', 'rotate_secrets', 'disable_nonprod', 'validate', 'awaiting_cutover', 'complete' );
		}
		if ( 'staging_push' === $intent ) {
			return array( 'preflight', 'dest_backup', 'file_export', 'db_export', 'search_replace', 'validate', 'awaiting_cutover', 'complete' );
		}
		if ( 'migrate' === $intent ) {
			return array( 'preflight', 'dest_backup', 'file_export', 'db_export', 'search_replace', 'validate', 'awaiting_cutover', 'complete' );
		}

		return array( 'preflight', 'file_export', 'db_export', 'package_build', 'search_replace', 'validate', 'complete' );
	}

	/**
	 * @param array<string, mixed> $project
	 * @return array<string, mixed>
	 */
	public function ensure( array $project ): array {
		$existing = $this->workflows->for_project( (int) $project['id'] );
		if ( $existing ) {
			$this->ensure_steps( $existing, $project );

			return $existing;
		}

		$workflow = $this->workflows->save_workflow(
			array(
				'project_id'      => (int) $project['id'],
				'organization_id' => isset( $project['organization_id'] ) ? (string) $project['organization_id'] : '',
				'status'          => 'draft',
				'current_step'    => '',
				'checkpoint'      => array(),
			)
		);
		$this->ensure_steps( $workflow, $project );

		return $workflow;
	}

	/**
	 * Duplicate job does not duplicate steps.
	 *
	 * @param array<string, mixed> $workflow
	 * @param array<string, mixed> $project
	 * @return array<int, array<string, mixed>>
	 */
	public function ensure_steps( array $workflow, array $project ): array {
		$intent = isset( $project['intent'] ) ? (string) $project['intent'] : 'package';
		$keys   = self::steps_for( $intent );
		$out    = array();
		foreach ( $keys as $key ) {
			$out[] = $this->workflows->ensure_step(
				array(
					'workflow_id'     => (int) $workflow['id'],
					'project_id'      => (int) $project['id'],
					'step_key'        => $key,
					'idempotency_key' => (int) $workflow['id'] . ':' . $key,
				)
			);
		}

		return $out;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function start( int $project_id, bool $from_ai = false ): array {
		if ( $from_ai ) {
			$ai = AiGuard::may_start_migration();
			if ( ! $ai['ok'] ) {
				return $ai;
			}
		}
		$project = $this->projects->find( $project_id );
		if ( ! $project ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'error'    => 'Project not found.',
			);
		}
		$pre = Preflight::run( $project );
		if ( empty( $pre['can_start'] ) ) {
			return array(
				'ok'       => false,
				'verified' => false,
				'error'    => 'Preflight blockers prevent start.',
				'preflight'=> $pre,
			);
		}
		$workflow = $this->ensure( $project );
		$steps    = $this->ensure_steps( $workflow, $project );

		return array(
			'ok'       => true,
			'verified' => false,
			'workflow' => $workflow,
			'steps'    => $steps,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function run_next( int $project_id, array $context = array() ): array {
		$project  = $this->projects->find( $project_id );
		$workflow = $this->workflows->for_project( $project_id );
		if ( ! $project || ! $workflow ) {
			return array(
				'ok'    => false,
				'error' => 'Workflow not found.',
			);
		}
		if ( in_array( $workflow['status'], array( 'failed', 'canceled', 'completed', 'rolled_back' ), true ) ) {
			return array(
				'ok'    => false,
				'error' => 'Workflow is not runnable.',
				'status'=> $workflow['status'],
			);
		}
		$steps = $this->workflows->steps_for( (int) $workflow['id'] );
		$next  = null;
		foreach ( $steps as $step ) {
			if ( in_array( $step['status'], array( 'pending', 'paused' ), true ) ) {
				$next = $step;
				break;
			}
		}
		if ( ! $next ) {
			return array(
				'ok'    => true,
				'done'  => true,
				'error' => '',
			);
		}

		$lock = StepLock::acquire( $next );
		if ( ! $lock['ok'] ) {
			return array(
				'ok'    => false,
				'error' => $lock['error'],
			);
		}

		$result = $this->execute_step( $project, $workflow, $lock['step'], $context );
		$status = ! empty( $result['ok'] ) ? 'completed' : 'failed';
		$step   = StepLock::release( $lock['step'], $status, $result );

		if ( 'failed' === $status ) {
			$workflow['status'] = 'failed';
			$project['status']  = 'failed';
			$this->workflows->save_workflow( $workflow );
			Store::put( 'projects', $project );

			return array(
				'ok'       => false,
				'verified' => false,
				'step'     => $step,
				'result'   => $result,
				'source_unmodified' => ! empty( $result['source_unmodified'] ),
			);
		}

		$workflow['current_step'] = $step['step_key'];
		$workflow['checkpoint']   = isset( $result['checkpoint'] ) ? $result['checkpoint'] : array( 'step' => $step['step_key'] );
		$workflow['status']       = $this->status_after( $step['step_key'] );
		$project['status']        = $workflow['status'];
		$this->workflows->save_workflow( $workflow );
		Store::put( 'projects', $project );
		$this->workflows->checkpoint( (int) $workflow['id'], $project_id, $step['step_key'], $workflow['checkpoint'] );

		return array(
			'ok'       => true,
			'verified' => 'complete' === $step['step_key'] ? false : false,
			'step'     => $step,
			'result'   => $result,
			'workflow' => $workflow,
		);
	}

	/**
	 * @param array<string, mixed> $project
	 * @param array<string, mixed> $workflow
	 * @param array<string, mixed> $step
	 * @param array<string, mixed> $context
	 * @return array<string, mixed>
	 */
	private function execute_step( array $project, array $workflow, array $step, array $context ): array {
		$key = $step['step_key'];
		if ( 'preflight' === $key ) {
			return Preflight::run( $project );
		}
		if ( 'dest_backup' === $key ) {
			$backup = BackupEngine::create( (int) $project['id'], 'dest', isset( $context['dest_payload'] ) ? (string) $context['dest_payload'] : '', ! empty( $context['protect'] ) );

			return array(
				'ok'         => in_array( $backup['status'], array( 'checksum_ok', 'restore_verified' ), true ),
				'backup'     => $backup,
				'checkpoint' => array( 'backup_id' => $backup['id'] ),
			);
		}
		if ( 'file_export' === $key ) {
			$root = isset( $context['root'] ) ? (string) $context['root'] : ( defined( 'ABSPATH' ) ? (string) ABSPATH : sys_get_temp_dir() );
			$rels = isset( $context['files'] ) && is_array( $context['files'] ) ? $context['files'] : array();
			$done = isset( $workflow['checkpoint']['completed_chunks'] ) && is_array( $workflow['checkpoint']['completed_chunks'] ) ? $workflow['checkpoint']['completed_chunks'] : array();
			$fp   = isset( $context['source_paths'] ) && is_array( $context['source_paths'] ) ? FileTransfer::fingerprint_sources( $context['source_paths'], $root ) : array();
			$out  = Connector::export_files( $rels, $root, $done );
			$out['source_unmodified'] = $fp ? FileTransfer::source_unmodified( $fp ) : true;
			if ( ! empty( $context['dest_fail'] ) ) {
				$out['ok']                = false;
				$out['error']             = 'Destination write failed.';
				$out['source_unmodified'] = FileTransfer::source_unmodified( $fp );

				return $out;
			}

			return $out;
		}
		if ( 'db_export' === $key ) {
			$tables = isset( $context['tables'] ) && is_array( $context['tables'] ) ? $context['tables'] : array();
			$rows   = isset( $context['rows'] ) && is_array( $context['rows'] ) ? $context['rows'] : array();
			$cp     = isset( $workflow['checkpoint'] ) && is_array( $workflow['checkpoint'] ) ? $workflow['checkpoint'] : array();

			return Connector::export_db( $tables, $rows, $cp );
		}
		if ( 'package_build' === $key ) {
			return PackageEngine::export_from_project( $project, isset( $context['parts'] ) && is_array( $context['parts'] ) ? $context['parts'] : array() );
		}
		if ( 'search_replace' === $key ) {
			return SearchReplace::dry_run_project( $project );
		}
		if ( 'rotate_secrets' === $key ) {
			$before = isset( $context['old_identity'] ) && is_array( $context['old_identity'] ) ? $context['old_identity'] : array();
			$after  = CloneEngine::rotate_identity();

			return array(
				'ok'      => CloneEngine::salts_rotated( $before, $after ),
				'identity'=> $after,
			);
		}
		if ( 'disable_nonprod' === $key ) {
			$flags = CloneEngine::disable_nonprod();

			return array(
				'ok'     => true,
				'nonprod'=> $flags,
			);
		}
		if ( 'validate' === $key ) {
			return array(
				'ok'       => true,
				'verified' => false,
				'message'  => 'Postflight recorded. Uncertainty remains until a human reviews the report.',
			);
		}
		if ( 'awaiting_cutover' === $key ) {
			return array(
				'ok'       => true,
				'verified' => false,
				'message'  => 'Awaiting cutover. Core does not claim zero-downtime.',
			);
		}
		if ( 'complete' === $key ) {
			if ( 'failed' === $workflow['status'] ) {
				return array(
					'ok'    => false,
					'error' => 'Failed migration cannot be marked completed.',
				);
			}

			return array(
				'ok'       => true,
				'verified' => false,
				'message'  => 'Workflow finished. Do not treat this as unverified production success.',
			);
		}

		return array(
			'ok'    => false,
			'error' => 'Unknown step.',
		);
	}

	private function status_after( string $step ): string {
		$map = array(
			'preflight'        => 'ready',
			'dest_backup'      => 'transferring',
			'file_export'      => 'transferring',
			'db_export'        => 'transferring',
			'package_build'    => 'transforming',
			'search_replace'   => 'transforming',
			'rotate_secrets'   => 'transforming',
			'disable_nonprod'  => 'transforming',
			'validate'         => 'validating',
			'awaiting_cutover' => 'awaiting_cutover',
			'complete'         => 'completed',
		);

		return isset( $map[ $step ] ) ? $map[ $step ] : 'transferring';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pause( int $project_id ): array {
		$workflow = $this->workflows->for_project( $project_id );
		$project  = $this->projects->find( $project_id );
		if ( ! $workflow || ! $project ) {
			return array(
				'ok'    => false,
				'error' => 'Not found.',
			);
		}
		if ( ! StateMachine::can_pause( (string) $workflow['status'] ) && 'draft' !== $workflow['status'] && 'ready' !== $workflow['status'] ) {
			$move = StateMachine::transition( (string) $workflow['status'], 'paused' );
			if ( ! $move['ok'] && ! StateMachine::can_pause( (string) $project['status'] ) ) {
				return array(
					'ok'    => false,
					'error' => 'Cannot pause from ' . $workflow['status'],
				);
			}
		}
		$workflow['status'] = 'paused';
		$project['status']  = 'paused';
		$this->workflows->save_workflow( $workflow );
		Store::put( 'projects', $project );

		return array(
			'ok'         => true,
			'checkpoint' => $this->workflows->last_checkpoint( (int) $workflow['id'] ),
			'workflow'   => $workflow,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function resume( int $project_id, array $context = array() ): array {
		$workflow = $this->workflows->for_project( $project_id );
		$project  = $this->projects->find( $project_id );
		if ( ! $workflow || ! $project ) {
			return array(
				'ok'    => false,
				'error' => 'Not found.',
			);
		}
		$cp = $this->workflows->last_checkpoint( (int) $workflow['id'] );
		$workflow['status'] = isset( $cp['step_key'] ) ? $this->status_after( (string) $cp['step_key'] ) : 'ready';
		if ( 'completed' === $workflow['status'] ) {
			$workflow['status'] = 'validating';
		}
		$project['status'] = $workflow['status'];
		$this->workflows->save_workflow( $workflow );
		Store::put( 'projects', $project );

		return $this->run_next( $project_id, $context );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function cancel( int $project_id ): array {
		$workflow = $this->workflows->for_project( $project_id );
		$project  = $this->projects->find( $project_id );
		if ( ! $workflow || ! $project ) {
			return array(
				'ok'    => false,
				'error' => 'Not found.',
			);
		}
		if ( ! StateMachine::can_cancel( (string) $workflow['status'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'Cannot cancel during completing.',
			);
		}
		$workflow['status'] = 'canceled';
		$project['status']  = 'canceled';
		$this->workflows->save_workflow( $workflow );
		Store::put( 'projects', $project );

		return array(
			'ok'      => true,
			'export_allowed' => true,
			'message' => 'Canceled where safe. Customer-owned export remains available.',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function mark_completed( int $project_id ): array {
		$project = $this->projects->find( $project_id );
		if ( ! $project ) {
			return array(
				'ok'    => false,
				'error' => 'Not found.',
			);
		}
		$move = StateMachine::transition( (string) $project['status'], 'completed' );
		if ( ! $move['ok'] ) {
			return $move;
		}
		$project['status'] = 'completed';
		Store::put( 'projects', $project );

		return $move;
	}
}
