<?php
/**
 * Migration projects. Duplicate copies no credentials.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Repositories;

use Zunnesco\MigrationStudio\Engine\Redactor;
use Zunnesco\MigrationStudio\Engine\StateMachine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD for zn_ms_projects.
 */
class ProjectRepository {

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function all( string $organization_id = '', string $workspace_id = '' ): array {
		if ( '' !== $organization_id ) {
			$rows = Store::for_org( 'projects', $organization_id, $workspace_id );
		} else {
			$rows = Store::all( 'projects' );
		}

		return array_map( array( $this, 'public_view' ), $rows );
	}

	/**
	 * @param int|string $id
	 * @return array<string, mixed>|null
	 */
	public function find( $id ) {
		$row = Store::get( 'projects', $id );

		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * @param int|string $id
	 * @return array<string, mixed>|null
	 */
	public function find_in_org( $id, string $organization_id, string $workspace_id = '' ) {
		$row = $this->find( $id );
		if ( ! $row ) {
			return null;
		}
		if ( '' === $organization_id || (string) $row['organization_id'] !== $organization_id ) {
			return null;
		}
		if ( '' !== $workspace_id && (string) $row['workspace_id'] !== $workspace_id ) {
			return null;
		}

		return $row;
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function save( array $data ): array {
		$title  = isset( $data['title'] ) ? $this->text( (string) $data['title'] ) : 'Untitled project';
		$slug   = isset( $data['slug'] ) ? $this->slug( (string) $data['slug'] ) : $this->slug( $title );
		$intent = isset( $data['intent'] ) ? $this->intent( (string) $data['intent'] ) : 'package';
		$status = isset( $data['status'] ) ? StateMachine::normalize( (string) $data['status'] ) : 'draft';

		$source = isset( $data['source'] ) && is_array( $data['source'] ) ? $data['source'] : array();
		$dest   = isset( $data['dest'] ) && is_array( $data['dest'] ) ? $data['dest'] : array();
		$source = Redactor::strip_credentials( $source );
		$dest   = Redactor::strip_credentials( $dest );

		$row = array(
			'title'           => $title,
			'slug'            => $slug,
			'status'          => $status,
			'intent'          => $intent,
			'clone_intent'    => ! empty( $data['clone_intent'] ) ? 1 : 0,
			'organization_id' => isset( $data['organization_id'] ) ? (string) $data['organization_id'] : 'local',
			'workspace_id'    => isset( $data['workspace_id'] ) ? (string) $data['workspace_id'] : 'local',
			'source'          => $source,
			'dest'            => $dest,
			'settings'        => isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array(),
			'preflight'       => isset( $data['preflight'] ) && is_array( $data['preflight'] ) ? $data['preflight'] : array(),
			'fingerprint'     => isset( $data['fingerprint'] ) ? (string) $data['fingerprint'] : '',
			'updated_at'      => Store::now(),
			'author_id'       => Store::user_id(),
		);

		$existing = isset( $data['id'] ) ? $this->find( (int) $data['id'] ) : null;
		if ( ! $existing && $slug ) {
			$existing = $this->find( $slug );
		}

		if ( $existing ) {
			$row['id']         = (int) $existing['id'];
			$row['uuid']       = $existing['uuid'];
			$row['created_at'] = $existing['created_at'];
			if ( empty( $data['status'] ) ) {
				$row['status'] = $existing['status'];
			}
		} else {
			$row['uuid']       = Store::uuid();
			$row['created_at'] = Store::now();
		}

		$same = $this->same_target( $row );
		if ( $same && empty( $row['clone_intent'] ) && 'package' !== $row['intent'] && 'backup' !== $row['intent'] ) {
			$row['settings']['same_target_blocked'] = true;
		}

		return $this->hydrate( Store::put( 'projects', $row ) );
	}

	/**
	 * Duplicate copies no credentials, tokens, or connection ciphertext.
	 *
	 * @return array<string, mixed>|null
	 */
	public function duplicate( $id ) {
		$src = $this->find( $id );
		if ( ! $src ) {
			return null;
		}

		$copy = $src;
		unset( $copy['id'], $copy['uuid'] );
		$copy['title']      = $src['title'] . ' (copy)';
		$copy['slug']       = $this->slug( $src['slug'] . '-copy-' . substr( Store::uuid(), 0, 8 ) );
		$copy['status']     = 'draft';
		$copy['preflight']  = array();
		$copy['fingerprint'] = '';
		$copy['source']     = Redactor::strip_credentials( isset( $src['source'] ) && is_array( $src['source'] ) ? $src['source'] : array() );
		$copy['dest']       = Redactor::strip_credentials( isset( $src['dest'] ) && is_array( $src['dest'] ) ? $src['dest'] : array() );
		$copy['settings']   = isset( $src['settings'] ) && is_array( $src['settings'] ) ? $src['settings'] : array();
		unset( $copy['settings']['credentials'], $copy['settings']['token'], $copy['settings']['password'] );

		$saved = $this->save( $copy );

		foreach ( Store::for_project( 'connections', (int) $src['id'] ) as $conn ) {
			unset( $conn );
		}

		return $this->public_view( $saved );
	}

	public function delete( int $id ): void {
		Store::delete( 'projects', $id );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public function public_view( array $row ): array {
		$row = $this->hydrate( $row );
		$row['source'] = Redactor::redact( isset( $row['source'] ) ? $row['source'] : array() );
		$row['dest']   = Redactor::redact( isset( $row['dest'] ) ? $row['dest'] : array() );
		unset( $row['source_json'], $row['dest_json'], $row['settings_json'], $row['preflight_json'] );

		return $row;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public function same_target( array $row ): bool {
		$source = isset( $row['source'] ) && is_array( $row['source'] ) ? $row['source'] : array();
		$dest   = isset( $row['dest'] ) && is_array( $row['dest'] ) ? $row['dest'] : array();
		$s_url  = isset( $source['url'] ) ? rtrim( (string) $source['url'], '/' ) : '';
		$d_url  = isset( $dest['url'] ) ? rtrim( (string) $dest['url'], '/' ) : '';
		$s_path = isset( $source['path'] ) ? (string) $source['path'] : '';
		$d_path = isset( $dest['path'] ) ? (string) $dest['path'] : '';

		if ( '' !== $s_url && $s_url === $d_url ) {
			return true;
		}
		if ( '' !== $s_path && $s_path === $d_path ) {
			return true;
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function hydrate( array $row ): array {
		if ( isset( $row['source_json'] ) && empty( $row['source'] ) ) {
			$row['source'] = Store::decode( $row['source_json'] );
		}
		if ( isset( $row['dest_json'] ) && empty( $row['dest'] ) ) {
			$row['dest'] = Store::decode( $row['dest_json'] );
		}
		if ( isset( $row['settings_json'] ) && empty( $row['settings'] ) ) {
			$row['settings'] = Store::decode( $row['settings_json'] );
		}
		if ( isset( $row['preflight_json'] ) && empty( $row['preflight'] ) ) {
			$row['preflight'] = Store::decode( $row['preflight_json'] );
		}
		if ( ! isset( $row['source'] ) || ! is_array( $row['source'] ) ) {
			$row['source'] = array();
		}
		if ( ! isset( $row['dest'] ) || ! is_array( $row['dest'] ) ) {
			$row['dest'] = array();
		}
		if ( ! isset( $row['settings'] ) || ! is_array( $row['settings'] ) ) {
			$row['settings'] = array();
		}
		if ( ! isset( $row['preflight'] ) || ! is_array( $row['preflight'] ) ) {
			$row['preflight'] = array();
		}

		return $row;
	}

	public function text( string $value ): string {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}

		return trim( strip_tags( $value ) );
	}

	public function slug( string $value ): string {
		if ( function_exists( 'sanitize_title' ) ) {
			return sanitize_title( $value );
		}
		$value = strtolower( (string) $value );

		return trim( (string) preg_replace( '/[^a-z0-9\-]+/', '-', $value ), '-' );
	}

	public function intent( string $intent ): string {
		$allowed = array( 'package', 'clone', 'migrate', 'staging_push', 'backup' );

		return in_array( $intent, $allowed, true ) ? $intent : 'package';
	}
}
