<?php
/**
 * Admin: projects, preflight, package export, dry-run replace, restore-verify.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Admin;

use Zunnesco\MigrationStudio\Engine\Authz;
use Zunnesco\MigrationStudio\Engine\BackupEngine;
use Zunnesco\MigrationStudio\Engine\PackageEngine;
use Zunnesco\MigrationStudio\Engine\Preflight;
use Zunnesco\MigrationStudio\Engine\SearchReplace;
use Zunnesco\MigrationStudio\Engine\WorkflowEngine;
use Zunnesco\MigrationStudio\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migration Studio screens.
 */
class Admin {

	const CAP = Authz::MANAGE;

	/**
	 * @var Plugin
	 */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . ZNMS_PLUGIN_BASENAME, array( $this, 'links' ) );
	}

	public function menu(): void {
		$cap = self::CAP;
		add_menu_page( __( 'Migration Studio', 'zunnesco-migration-studio' ), __( 'Migration Studio', 'zunnesco-migration-studio' ), $cap, 'znms-projects', array( $this, 'render_projects' ), 'dashicons-migrate', 58 );
		add_submenu_page( 'znms-projects', __( 'Projects', 'zunnesco-migration-studio' ), __( 'Projects', 'zunnesco-migration-studio' ), $cap, 'znms-projects', array( $this, 'render_projects' ) );
		add_submenu_page( 'znms-projects', __( 'New project', 'zunnesco-migration-studio' ), __( 'New project', 'zunnesco-migration-studio' ), $cap, 'znms-new', array( $this, 'render_new' ) );
		add_submenu_page( 'znms-projects', __( 'Packages', 'zunnesco-migration-studio' ), __( 'Packages', 'zunnesco-migration-studio' ), Authz::RUN, 'znms-packages', array( $this, 'render_packages' ) );
		add_submenu_page( 'znms-projects', __( 'Backups', 'zunnesco-migration-studio' ), __( 'Backups', 'zunnesco-migration-studio' ), Authz::RESTORE, 'znms-backups', array( $this, 'render_backups' ) );
	}

	/**
	 * @param array<string, string> $links
	 * @return array<string, string>
	 */
	public function links( array $links ): array {
		$links['open'] = '<a href="' . esc_url( admin_url( 'admin.php?page=znms-projects' ) ) . '">' . esc_html__( 'Open', 'zunnesco-migration-studio' ) . '</a>';

		return $links;
	}

	public function assets( string $hook ): void {
		if ( false === strpos( $hook, 'znms-' ) ) {
			return;
		}
		wp_enqueue_style( 'znms-admin', ZNMS_PLUGIN_URL . 'assets/admin/admin.css', array(), ZNMS_VERSION );
		wp_enqueue_script( 'znms-admin', ZNMS_PLUGIN_URL . 'assets/admin/admin.js', array(), ZNMS_VERSION, true );
		wp_localize_script(
			'znms-admin',
			'znmsAdmin',
			array(
				'rest'    => esc_url_raw( rest_url( ZNMS_REST_NAMESPACE . '/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'sandbox' => ZNMS_SANDBOX_LABEL,
			)
		);
	}

	public function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		if ( isset( $_POST['znms_create'] ) ) {
			check_admin_referer( 'znms_create' );
			$row = $this->plugin->projects()->save(
				array(
					'title'  => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
					'intent' => isset( $_POST['intent'] ) ? sanitize_key( wp_unslash( $_POST['intent'] ) ) : 'package',
					'source' => array(
						'url'  => isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : home_url( '/' ),
						'path' => defined( 'ABSPATH' ) ? ABSPATH : '',
					),
					'dest'   => array(
						'kind' => 'package_export',
						'url'  => isset( $_POST['dest_url'] ) ? esc_url_raw( wp_unslash( $_POST['dest_url'] ) ) : '',
					),
					'clone_intent' => ! empty( $_POST['clone_intent'] ),
				)
			);
			wp_safe_redirect( admin_url( 'admin.php?page=znms-projects&project=' . (int) $row['id'] . '&notice=created' ) );
			exit;
		}

		if ( isset( $_POST['znms_preflight'] ) ) {
			check_admin_referer( 'znms_preflight' );
			$id = isset( $_POST['project_id'] ) ? (int) $_POST['project_id'] : 0;
			$row = $this->plugin->projects()->find( $id );
			if ( $row ) {
				Preflight::run( $row );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=znms-projects&project=' . $id . '&notice=preflight' ) );
			exit;
		}

		if ( isset( $_POST['znms_export'] ) ) {
			check_admin_referer( 'znms_export' );
			if ( ! current_user_can( Authz::RUN ) ) {
				wp_die( esc_html__( 'You cannot run transfers.', 'zunnesco-migration-studio' ) );
			}
			$id  = isset( $_POST['project_id'] ) ? (int) $_POST['project_id'] : 0;
			$row = $this->plugin->projects()->find( $id );
			if ( $row ) {
				PackageEngine::export_from_project( $row );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=znms-packages&project=' . $id . '&notice=exported' ) );
			exit;
		}

		if ( isset( $_POST['znms_replace'] ) ) {
			check_admin_referer( 'znms_replace' );
			$id  = isset( $_POST['project_id'] ) ? (int) $_POST['project_id'] : 0;
			$row = $this->plugin->projects()->find( $id );
			if ( $row ) {
				SearchReplace::dry_run_project(
					$row,
					isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
					isset( $_POST['replace'] ) ? sanitize_text_field( wp_unslash( $_POST['replace'] ) ) : ''
				);
			}
			wp_safe_redirect( admin_url( 'admin.php?page=znms-projects&project=' . $id . '&notice=dryrun' ) );
			exit;
		}

		if ( isset( $_POST['znms_restore_verify'] ) ) {
			check_admin_referer( 'znms_restore_verify' );
			if ( ! current_user_can( Authz::RESTORE ) ) {
				wp_die( esc_html__( 'Restore capability is required.', 'zunnesco-migration-studio' ) );
			}
			$bid = isset( $_POST['backup_id'] ) ? (int) $_POST['backup_id'] : 0;
			BackupEngine::restore_verify( $bid );
			wp_safe_redirect( admin_url( 'admin.php?page=znms-backups&notice=verified' ) );
			exit;
		}

		if ( isset( $_GET['znms_duplicate'] ) ) {
			check_admin_referer( 'znms_duplicate' );
			$this->plugin->projects()->duplicate( (int) $_GET['znms_duplicate'] );
			wp_safe_redirect( admin_url( 'admin.php?page=znms-projects&notice=duplicated' ) );
			exit;
		}

		if ( isset( $_POST['znms_pause'] ) || isset( $_POST['znms_resume'] ) || isset( $_POST['znms_cancel'] ) ) {
			check_admin_referer( 'znms_workflow' );
			$id  = isset( $_POST['project_id'] ) ? (int) $_POST['project_id'] : 0;
			$eng = new WorkflowEngine();
			if ( isset( $_POST['znms_pause'] ) ) {
				$eng->pause( $id );
			} elseif ( isset( $_POST['znms_resume'] ) ) {
				$eng->resume( $id );
			} else {
				$eng->cancel( $id );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=znms-projects&project=' . $id ) );
			exit;
		}
	}

	public function render_projects(): void {
		$this->guard();
		$id = isset( $_GET['project'] ) ? (int) $_GET['project'] : 0;
		if ( $id ) {
			$this->render_detail( $id );
			return;
		}
		$rows = $this->plugin->projects()->all();
		$this->header( __( 'Projects', 'zunnesco-migration-studio' ) );
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=znms-new' ) ) . '">' . esc_html__( 'New project', 'zunnesco-migration-studio' ) . '</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'zunnesco-migration-studio' ) . '</th><th>' . esc_html__( 'Intent', 'zunnesco-migration-studio' ) . '</th><th>' . esc_html__( 'Status', 'zunnesco-migration-studio' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$view = admin_url( 'admin.php?page=znms-projects&project=' . (int) $row['id'] );
			$dup  = wp_nonce_url( admin_url( 'admin.php?page=znms-projects&znms_duplicate=' . (int) $row['id'] ), 'znms_duplicate' );
			echo '<tr><td><a href="' . esc_url( $view ) . '">' . esc_html( $row['title'] ) . '</a></td><td>' . esc_html( $row['intent'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td><td><a href="' . esc_url( $dup ) . '">' . esc_html__( 'Duplicate', 'zunnesco-migration-studio' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		$this->footer();
	}

	public function render_new(): void {
		$this->guard();
		$this->header( __( 'New project', 'zunnesco-migration-studio' ) );
		echo '<form method="post" class="znms-form">';
		wp_nonce_field( 'znms_create' );
		echo '<table class="form-table"><tr><th><label for="title">' . esc_html__( 'Title', 'zunnesco-migration-studio' ) . '</label></th><td><input class="regular-text" id="title" name="title" required /></td></tr>';
		echo '<tr><th><label for="intent">' . esc_html__( 'Intent', 'zunnesco-migration-studio' ) . '</label></th><td><select id="intent" name="intent"><option value="package">package</option><option value="clone">clone</option><option value="backup">backup</option><option value="staging_push">staging_push</option></select></td></tr>';
		echo '<tr><th><label for="source_url">' . esc_html__( 'Source URL', 'zunnesco-migration-studio' ) . '</label></th><td><input class="regular-text" id="source_url" name="source_url" value="' . esc_attr( home_url( '/' ) ) . '" /></td></tr>';
		echo '<tr><th><label for="dest_url">' . esc_html__( 'Destination URL (optional)', 'zunnesco-migration-studio' ) . '</label></th><td><input class="regular-text" id="dest_url" name="dest_url" /></td></tr>';
		echo '<tr><th></th><td><label><input type="checkbox" name="clone_intent" value="1" /> ' . esc_html__( 'Clone intent (required for same-target clone)', 'zunnesco-migration-studio' ) . '</label></td></tr></table>';
		echo '<p><button class="button button-primary" name="znms_create" value="1">' . esc_html__( 'Create project', 'zunnesco-migration-studio' ) . '</button></p></form>';
		$this->footer();
	}

	private function render_detail( int $id ): void {
		$row = $this->plugin->projects()->find( $id );
		if ( ! $row ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Project not found.', 'zunnesco-migration-studio' ) . '</p></div>';
			return;
		}
		$this->header( $row['title'] );
		echo '<p><strong>' . esc_html__( 'Status', 'zunnesco-migration-studio' ) . ':</strong> ' . esc_html( $row['status'] ) . ' · <strong>' . esc_html__( 'Intent', 'zunnesco-migration-studio' ) . ':</strong> ' . esc_html( $row['intent'] ) . '</p>';
		echo '<p>' . esc_html__( 'Source is preserved by default. Destination overwrite requires a verified backup.', 'zunnesco-migration-studio' ) . '</p>';

		echo '<form method="post" style="display:inline-block;margin-right:8px">';
		wp_nonce_field( 'znms_preflight' );
		echo '<input type="hidden" name="project_id" value="' . (int) $id . '" />';
		echo '<button class="button button-primary" name="znms_preflight" value="1">' . esc_html__( 'Run preflight', 'zunnesco-migration-studio' ) . '</button></form>';

		echo '<form method="post" style="display:inline-block;margin-right:8px">';
		wp_nonce_field( 'znms_export' );
		echo '<input type="hidden" name="project_id" value="' . (int) $id . '" />';
		echo '<button class="button" name="znms_export" value="1">' . esc_html__( 'Export package', 'zunnesco-migration-studio' ) . '</button></form>';

		echo '<form method="post" style="margin-top:1em">';
		wp_nonce_field( 'znms_replace' );
		echo '<input type="hidden" name="project_id" value="' . (int) $id . '" />';
		echo '<p><label>' . esc_html__( 'Search', 'zunnesco-migration-studio' ) . ' <input name="search" class="regular-text" /></label> ';
		echo '<label>' . esc_html__( 'Replace', 'zunnesco-migration-studio' ) . ' <input name="replace" class="regular-text" /></label> ';
		echo '<button class="button" name="znms_replace" value="1">' . esc_html__( 'Dry-run replace', 'zunnesco-migration-studio' ) . '</button></p></form>';

		echo '<form method="post">';
		wp_nonce_field( 'znms_workflow' );
		echo '<input type="hidden" name="project_id" value="' . (int) $id . '" />';
		echo '<button class="button" name="znms_pause" value="1">' . esc_html__( 'Pause', 'zunnesco-migration-studio' ) . '</button> ';
		echo '<button class="button" name="znms_resume" value="1">' . esc_html__( 'Resume', 'zunnesco-migration-studio' ) . '</button> ';
		echo '<button class="button" name="znms_cancel" value="1">' . esc_html__( 'Cancel', 'zunnesco-migration-studio' ) . '</button></form>';

		if ( ! empty( $row['preflight'] ) ) {
			echo '<h2>' . esc_html__( 'Last preflight', 'zunnesco-migration-studio' ) . '</h2><pre class="znms-pre">';
			echo esc_html( wp_json_encode( $row['preflight'], JSON_PRETTY_PRINT ) );
			echo '</pre>';
		}
		$this->footer();
	}

	public function render_packages(): void {
		if ( ! current_user_can( Authz::RUN ) ) {
			wp_die( esc_html__( 'You cannot run transfers.', 'zunnesco-migration-studio' ) );
		}
		$this->header( __( 'Packages', 'zunnesco-migration-studio' ) );
		echo '<p>' . esc_html__( 'Customer-owned exports. Cancellation does not block export. No connector credentials.', 'zunnesco-migration-studio' ) . '</p>';
		$this->footer();
	}

	public function render_backups(): void {
		if ( ! current_user_can( Authz::RESTORE ) ) {
			wp_die( esc_html__( 'Restore capability is required.', 'zunnesco-migration-studio' ) );
		}
		$this->header( __( 'Backups', 'zunnesco-migration-studio' ) );
		echo '<p>' . esc_html__( 'A backup is not recoverable until restore_verified. Protected points cannot be deleted.', 'zunnesco-migration-studio' ) . '</p>';
		echo '<form method="post"><p>';
		wp_nonce_field( 'znms_restore_verify' );
		echo '<label>' . esc_html__( 'Backup ID', 'zunnesco-migration-studio' ) . ' <input name="backup_id" type="number" min="1" /></label> ';
		echo '<button class="button button-primary" name="znms_restore_verify" value="1">' . esc_html__( 'Restore-verify to temp', 'zunnesco-migration-studio' ) . '</button></p></form>';
		$this->footer();
	}

	private function guard(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You cannot manage Migration Studio.', 'zunnesco-migration-studio' ) );
		}
	}

	private function header( string $title ): void {
		echo '<div class="wrap znms-wrap"><h1>' . esc_html( $title ) . '</h1>';
		echo '<p class="znms-sandbox"><code>' . esc_html( ZNMS_SANDBOX_LABEL ) . '</code></p>';
	}

	private function footer(): void {
		echo '</div>';
	}
}
