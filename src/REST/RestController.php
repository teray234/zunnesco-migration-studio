<?php
/**
 * REST: /wp-json/zunnesco-migration-studio/v1 — no secrets.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\REST;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use Zunnesco\MigrationStudio\Engine\Authz;
use Zunnesco\MigrationStudio\Engine\BackupEngine;
use Zunnesco\MigrationStudio\Engine\Connector;
use Zunnesco\MigrationStudio\Engine\PackageEngine;
use Zunnesco\MigrationStudio\Engine\Preflight;
use Zunnesco\MigrationStudio\Engine\Redactor;
use Zunnesco\MigrationStudio\Engine\ReplayGuard;
use Zunnesco\MigrationStudio\Engine\SearchReplace;
use Zunnesco\MigrationStudio\Integrations\AiGuard;
use Zunnesco\MigrationStudio\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Projects, preflight, packages, backups, connector.
 */
class RestController {

	const NAMESPACE = 'zunnesco-migration-studio/v1';

	/**
	 * @var Plugin
	 */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/projects',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_projects' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_project' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/projects/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_project' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/projects/(?P<id>\d+)/preflight',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preflight' ),
				'permission_callback' => array( $this, 'can_run' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/projects/(?P<id>\d+)/export',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'export_package' ),
				'permission_callback' => array( $this, 'can_run' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/projects/(?P<id>\d+)/replace',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'replace' ),
				'permission_callback' => array( $this, 'can_run' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/projects/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'duplicate' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/backups/(?P<id>\d+)/restore-verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore_verify' ),
				'permission_callback' => array( $this, 'can_restore' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/ai/plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'ai_plan' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/connector/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'connector_token' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	public function can_manage(): bool {
		return Authz::can_manage();
	}

	public function can_run(): bool {
		return Authz::can_run();
	}

	public function can_restore(): bool {
		return Authz::can_restore();
	}

	public function list_projects() {
		return new WP_REST_Response( Redactor::redact( $this->plugin->projects()->all() ), 200 );
	}

	public function create_project( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$row    = $this->plugin->projects()->save( is_array( $params ) ? $params : array() );

		return new WP_REST_Response( $this->plugin->projects()->public_view( $row ), 201 );
	}

	public function get_project( WP_REST_Request $request ) {
		$row = $this->plugin->projects()->find( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'znms_not_found', 'Project not found.', array( 'status' => 404 ) );
		}

		return new WP_REST_Response( $this->plugin->projects()->public_view( $row ), 200 );
	}

	public function preflight( WP_REST_Request $request ) {
		$row = $this->plugin->projects()->find( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'znms_not_found', 'Project not found.', array( 'status' => 404 ) );
		}

		return new WP_REST_Response( Preflight::run( $row ), 200 );
	}

	public function export_package( WP_REST_Request $request ) {
		$row = $this->plugin->projects()->find( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'znms_not_found', 'Project not found.', array( 'status' => 404 ) );
		}
		$out = PackageEngine::export_from_project( $row );
		unset( $out['download_token'] );

		return new WP_REST_Response( Redactor::redact( $out ), 200 );
	}

	public function replace( WP_REST_Request $request ) {
		$row = $this->plugin->projects()->find( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'znms_not_found', 'Project not found.', array( 'status' => 404 ) );
		}
		$search  = (string) $request->get_param( 'search' );
		$replace = (string) $request->get_param( 'replace' );

		return new WP_REST_Response( SearchReplace::dry_run_project( $row, $search, $replace ), 200 );
	}

	public function duplicate( WP_REST_Request $request ) {
		$row = $this->plugin->projects()->duplicate( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'znms_not_found', 'Project not found.', array( 'status' => 404 ) );
		}

		return new WP_REST_Response( $row, 201 );
	}

	public function restore_verify( WP_REST_Request $request ) {
		return new WP_REST_Response( BackupEngine::restore_verify( (int) $request['id'] ), 200 );
	}

	public function ai_plan() {
		$gate = AiGuard::request();
		if ( ! $gate['ok'] ) {
			return new WP_Error( 'znms_ai', $gate['error'], array( 'status' => $gate['status'] ) );
		}
		$start = AiGuard::may_start_migration();

		return new WP_REST_Response( $start, 403 );
	}

	public function connector_token( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'project_id' );
		$issued = Connector::issue_token( $id );
		// Token plaintext is returned once to the managing user; never logged.
		return new WP_REST_Response(
			array(
				'install_uuid' => $issued['install_uuid'],
				'expires_at'   => $issued['expires_at'],
				'one_time'     => true,
				'nonce'        => $issued['nonce'],
			),
			200
		);
	}

	/**
	 * Unused helper kept for signed local connector routes.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function verify_connector( string $payload, string $signature, string $nonce, int $timestamp ): array {
		return ReplayGuard::verify_signed( $payload, $signature, $nonce, $timestamp );
	}
}
