<?php
/**
 * Plugin container.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio;

use Zunnesco\MigrationStudio\Admin\Admin;
use Zunnesco\MigrationStudio\Engine\Connector;
use Zunnesco\MigrationStudio\Integrations\LicensingBridge;
use Zunnesco\MigrationStudio\Repositories\ProjectRepository;
use Zunnesco\MigrationStudio\Repositories\WorkflowRepository;
use Zunnesco\MigrationStudio\REST\RestController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots services.
 */
class Plugin {

	/**
	 * @var self|null
	 */
	private static $instance;

	/**
	 * @var ProjectRepository
	 */
	private $projects;

	/**
	 * @var WorkflowRepository
	 */
	private $workflows;

	public static function instance(): self {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->projects  = new ProjectRepository();
		$this->workflows = new WorkflowRepository();
	}

	public function register(): void {
		if ( function_exists( 'load_plugin_textdomain' ) ) {
			load_plugin_textdomain( 'zunnesco-migration-studio', false, dirname( ZNMS_PLUGIN_BASENAME ) . '/languages' );
		}

		LicensingBridge::hook();
		Connector::ensure_identity();

		( new Admin( $this ) )->register();
		( new RestController( $this ) )->register();

		if ( function_exists( 'add_action' ) ) {
			add_action( 'init', array( $this, 'maybe_upgrade' ) );
			add_action( 'znms_backup_schedule', array( $this, 'run_backup_stub' ) );
		}

		/**
		 * Fires after Zunnesco Migration Studio is ready.
		 *
		 * @since 1.0.0
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		if ( function_exists( 'do_action' ) ) {
			do_action( 'zunnesco_migration_studio/loaded', $this );
		}
	}

	public function maybe_upgrade(): void {
		if ( get_option( 'znms_db_version' ) !== ZNMS_DB_VERSION ) {
			Activator::install_tables();
		}

		$settings = get_option( 'znms_settings', array() );
		$merged   = function_exists( 'wp_parse_args' )
			? wp_parse_args( is_array( $settings ) ? $settings : array(), Activator::default_settings() )
			: array_merge( Activator::default_settings(), is_array( $settings ) ? $settings : array() );

		if ( $merged !== $settings ) {
			update_option( 'znms_settings', $merged );
		}

		Activator::seed_starter_content();
	}

	public function run_backup_stub(): void {
		// Schedule stub only. Core does not claim a live backup warehouse.
	}

	public function projects(): ProjectRepository {
		return $this->projects;
	}

	public function workflows(): WorkflowRepository {
		return $this->workflows;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		if ( ! function_exists( 'get_option' ) ) {
			return Activator::default_settings();
		}

		$saved = get_option( 'znms_settings', array() );

		return function_exists( 'wp_parse_args' )
			? wp_parse_args( is_array( $saved ) ? $saved : array(), Activator::default_settings() )
			: array_merge( Activator::default_settings(), is_array( $saved ) ? $saved : array() );
	}
}
