<?php
/**
 * Schema and workflow tests. Run: php tests/test-schema.php
 *
 * @package Zunnesco\MigrationStudio
 */

if ( php_sapi_name() !== 'cli' ) {
	exit;
}

$root = dirname( __DIR__ );
$jail = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'znms-jail-' . getmypid();
$store = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'znms-store-' . getmypid();
@mkdir( $jail, 0755, true );
@mkdir( $jail . DIRECTORY_SEPARATOR . 'wp-content', 0755, true );
@mkdir( $store, 0755, true );

define( 'ABSPATH', $jail . DIRECTORY_SEPARATOR );
define( 'WP_CONTENT_DIR', $jail . DIRECTORY_SEPARATOR . 'wp-content' );
define( 'ZNMS_PLUGIN_DIR', $root . '/' );
define( 'ZNMS_VERSION', '1.0.0' );
define( 'ZNMS_DB_VERSION', '1.0.0' );
define( 'ZNMS_EDITION', 'core' );
define( 'ZNMS_SCHEMA_VERSION', 1 );
define( 'ZNMS_SANDBOX_LABEL', 'sandbox — not a live cutover engine / not zero-downtime / not unverified recoverable' );
define( 'ZNMS_UPLOAD_DIR', 'zun-migration-studio-tests' );
define( 'ZNMS_FORCE_MEMORY_STORE', true );
define( 'ZNMS_TEST_STORAGE', $store );
define( 'ZNMS_TEST_CONNECTOR_SECRET', 'test-connector-secret' );
define( 'ZNMS_TEST_INSTALL_UUID', '11111111-2222-3333-4444-555555555555' );
define( 'ZNMS_CHUNK_BYTES', 16 );
define( 'ZNMS_MAX_ZIP_FILES', 5 );
define( 'ZNMS_MAX_ZIP_UNCOMPRESSED', 100 );
define( 'AUTH_KEY', 'znms-test-auth-key' );
define( 'SECURE_AUTH_KEY', 'znms-test-secure-key' );

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		unset( $tag );
		return $value;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $tag ) {
		unset( $tag );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}
if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		$title = strtolower( (string) $title );
		return trim( (string) preg_replace( '/[^a-z0-9\-]+/', '-', $title ), '-' );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0 ) {
		return json_encode( $data, $flags );
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return filter_var( (string) $url, FILTER_SANITIZE_URL );
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

require $root . '/src/Autoloader.php';
\Zunnesco\MigrationStudio\Autoloader::register();

use Zunnesco\MigrationStudio\Engine\BackupEngine;
use Zunnesco\MigrationStudio\Engine\CliAllowlist;
use Zunnesco\MigrationStudio\Engine\CloneEngine;
use Zunnesco\MigrationStudio\Engine\Crypto;
use Zunnesco\MigrationStudio\Engine\DbMigrate;
use Zunnesco\MigrationStudio\Engine\FileTransfer;
use Zunnesco\MigrationStudio\Engine\PackageEngine;
use Zunnesco\MigrationStudio\Engine\PathJail;
use Zunnesco\MigrationStudio\Engine\PrefixRegistry;
use Zunnesco\MigrationStudio\Engine\Redactor;
use Zunnesco\MigrationStudio\Engine\ReplayGuard;
use Zunnesco\MigrationStudio\Engine\SearchReplace;
use Zunnesco\MigrationStudio\Engine\SqlGuard;
use Zunnesco\MigrationStudio\Engine\StagingSync;
use Zunnesco\MigrationStudio\Engine\StateMachine;
use Zunnesco\MigrationStudio\Engine\UrlGuard;
use Zunnesco\MigrationStudio\Engine\WorkflowEngine;
use Zunnesco\MigrationStudio\Engine\ZipGuard;
use Zunnesco\MigrationStudio\Integrations\AiGuard;
use Zunnesco\MigrationStudio\Repositories\ProjectRepository;
use Zunnesco\MigrationStudio\Repositories\Store;
use Zunnesco\MigrationStudio\Seeds\SampleSeeder;

function znms_fail( $msg ) {
	fwrite( STDERR, $msg . "\n" );
	exit( 1 );
}

Store::reset();
SampleSeeder::seed();

$projects = new ProjectRepository();
$engine   = new WorkflowEngine();

$seed = $projects->find( 'local-clone-rehearsal' );
if ( ! $seed || 'draft' !== $seed['status'] || 'package' !== $seed['intent'] ) {
	znms_fail( 'seed draft Local clone rehearsal' );
}

$project = $projects->save(
	array(
		'title'           => 'Rehearsal A',
		'slug'            => 'rehearsal-a',
		'intent'          => 'package',
		'organization_id' => 'org-a',
		'workspace_id'    => 'ws-a',
		'source'          => array(
			'url'        => 'http://source.example.test',
			'wp_version' => '6.5',
			'plugins'    => array( 'akismet' ),
			'themes'     => array( 'twentytwentyfive' ),
		),
		'dest'            => array(
			'kind' => 'package_export',
			'url'  => 'http://dest.example.test',
		),
		'settings'        => array(
			'password'        => 'super-secret',
			'replace_samples' => array(),
		),
	)
);

$conn = Store::put(
	'connections',
	array(
		'project_id'  => (int) $project['id'],
		'role'        => 'source',
		'ciphertext'  => Crypto::encrypt( 'db-password-value' ),
		'last4'       => 'word',
	)
);
unset( $conn );

$started = $engine->start( (int) $project['id'] );
if ( empty( $started['ok'] ) || empty( $started['steps'] ) ) {
	znms_fail( 'start should create steps' );
}
$again = $engine->ensure_steps( $started['workflow'], $project );
if ( count( $again ) !== count( $started['steps'] ) ) {
	znms_fail( 'duplicate job does not duplicate steps' );
}
$keys = array();
foreach ( $again as $step ) {
	$key = $step['idempotency_key'];
	if ( isset( $keys[ $key ] ) ) {
		znms_fail( 'duplicate idempotency key' );
	}
	$keys[ $key ] = true;
}

$engine->run_next( (int) $project['id'] );
$paused = $engine->pause( (int) $project['id'] );
if ( empty( $paused['ok'] ) ) {
	znms_fail( 'pause' );
}
$resumed = $engine->resume( (int) $project['id'] );
if ( empty( $resumed['ok'] ) && empty( $resumed['done'] ) ) {
	znms_fail( 'resume from checkpoint' );
}

$dup = $projects->duplicate( (int) $project['id'] );
if ( ! $dup ) {
	znms_fail( 'duplicate project' );
}
$json = strtolower( (string) json_encode( $dup ) );
if ( false !== strpos( $json, 'super-secret' ) || false !== strpos( $json, 'db-password-value' ) || false !== strpos( $json, 'ciphertext' ) ) {
	znms_fail( 'project dup excludes credentials' );
}

$other = $projects->save(
	array(
		'title'           => 'Other org',
		'slug'            => 'other-org',
		'organization_id' => 'org-b',
		'workspace_id'    => 'ws-b',
		'intent'          => 'package',
	)
);
$iso = Store::scoped_get( 'steps', $started['steps'][0]['id'], (int) $other['id'] );
if ( $iso ) {
	znms_fail( 'cross-project isolation' );
}
$hidden = $projects->find_in_org( (int) $project['id'], 'org-b' );
if ( $hidden ) {
	znms_fail( 'cross-org isolation' );
}

$escape = PathJail::resolve( '../etc/passwd', ABSPATH );
if ( ! empty( $escape['ok'] ) ) {
	znms_fail( 'path jail denied' );
}
$link = $jail . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'escape-link';
$outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'znms-outside-' . getmypid();
@file_put_contents( $outside, 'nope' );
$linked = @symlink( $outside, $link );
if ( $linked ) {
	$deny = PathJail::allow( $link, ABSPATH );
	if ( ! empty( $deny['ok'] ) ) {
		znms_fail( 'symlink escape denied' );
	}
} else {
	$deny = PathJail::allow( $outside, ABSPATH );
	if ( ! empty( $deny['ok'] ) ) {
		znms_fail( 'path outside jail denied' );
	}
}

$token = ReplayGuard::issue( (int) $project['id'], 'connect', 900 );
$first = ReplayGuard::consume( $token['token'], $token['nonce'], 'connect' );
$second = ReplayGuard::consume( $token['token'], $token['nonce'], 'connect' );
if ( empty( $first['ok'] ) || ! empty( $second['ok'] ) ) {
	znms_fail( 'replay rejected' );
}

$slip = ZipGuard::inspect(
	array(
		array(
			'name' => '../evil.php',
			'size' => 10,
		),
	)
);
if ( ! empty( $slip['ok'] ) ) {
	znms_fail( 'zip-slip rejected' );
}
$bomb = ZipGuard::inspect(
	array(
		array( 'name' => 'a.txt', 'size' => 40 ),
		array( 'name' => 'b.txt', 'size' => 40 ),
		array( 'name' => 'c.txt', 'size' => 40 ),
	)
);
if ( ! empty( $bomb['ok'] ) ) {
	znms_fail( 'zip-bomb rejected' );
}

$ssrf = UrlGuard::allow_download( 'http://127.0.0.1/latest/meta-data' );
if ( ! empty( $ssrf['ok'] ) ) {
	znms_fail( 'SSRF blocked loopback' );
}
$meta = UrlGuard::allow_download( 'https://169.254.169.254/latest/meta-data' );
if ( ! empty( $meta['ok'] ) ) {
	znms_fail( 'SSRF blocked metadata' );
}

$fixtures = require $root . '/tests/fixtures/serialized.php';
$dry = SearchReplace::apply( $fixtures['valid'], 'http://source.example.test', 'http://dest.example.test', true );
if ( ! empty( $dry['wrote'] ) || $dry['value'] !== $fixtures['valid'] ) {
	znms_fail( 'dry-run no write' );
}
$live = SearchReplace::apply( $fixtures['valid'], 'http://source.example.test', 'http://dest.example.test', false );
if ( empty( $live['wrote'] ) || ! SearchReplace::is_serialized( $live['value']['widget'] ) ) {
	znms_fail( 'serialized replace keeps valid serialize' );
}
$check = unserialize( $live['value']['widget'], array( 'allowed_classes' => false ) );
if ( ! is_array( $check ) || 'http://dest.example.test/about' !== $check['url'] ) {
	znms_fail( 'serialized URL replaced' );
}
$bad = SearchReplace::apply( $fixtures['malformed'], 'http://source.example.test', 'http://dest.example.test', false );
if ( $bad['malformed'] < 1 || $bad['value'] !== $fixtures['malformed'] || ! empty( $bad['wrote'] ) ) {
	znms_fail( 'malformed serialize reported not silently rewritten' );
}

$need = DbMigrate::may_overwrite( null );
if ( ! empty( $need['ok'] ) ) {
	znms_fail( 'dest backup required before overwrite' );
}

$src_file = $jail . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'keep.txt';
file_put_contents( $src_file, 'source-bytes' );
$before = FileTransfer::fingerprint_sources( array( $src_file ), ABSPATH );
$clone_proj = $projects->save(
	array(
		'title'        => 'Dest fail',
		'slug'         => 'dest-fail',
		'intent'       => 'package',
		'clone_intent' => 1,
		'source'       => array( 'url' => 'http://source.example.test', 'wp_version' => '6.5' ),
		'dest'         => array( 'url' => 'http://dest.example.test', 'existing_data' => true ),
	)
);
$engine->start( (int) $clone_proj['id'] );
$engine->run_next( (int) $clone_proj['id'] );
$fail = $engine->run_next(
	(int) $clone_proj['id'],
	array(
		'root'         => ABSPATH,
		'files'        => array( 'wp-content/keep.txt' ),
		'source_paths' => array( $src_file ),
		'dest_fail'    => true,
	)
);
if ( ! empty( $fail['ok'] ) || empty( $fail['source_unmodified'] ) || ! FileTransfer::source_unmodified( $before ) ) {
	znms_fail( 'source unmodified on dest failure' );
}

$chunk_file = $jail . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'chunk.bin';
file_put_contents( $chunk_file, str_repeat( 'abcdefgh', 8 ) );
$first_pass = FileTransfer::chunk_file( $chunk_file, ABSPATH, array() );
$done_idx   = array();
foreach ( $first_pass['chunks'] as $chunk ) {
	$done_idx[] = $chunk['index'];
}
$resume_pass = FileTransfer::chunk_file( $chunk_file, ABSPATH, $done_idx );
foreach ( $resume_pass['chunks'] as $chunk ) {
	if ( empty( $chunk['resumed'] ) ) {
		znms_fail( 'chunk resume does not restart completed' );
	}
}

$pkg = PackageEngine::export_from_project(
	$project,
	array(
		'files.txt' => 'hello-part',
		'site.json' => '{"ok":true}',
	)
);
if ( empty( $pkg['ok'] ) || Redactor::package_has_credentials( $pkg['manifest'] ) ) {
	znms_fail( 'package has no credentials' );
}
$ok_pkg = PackageEngine::verify( $pkg['package'] );
if ( empty( $ok_pkg['ok'] ) ) {
	znms_fail( 'fresh package verifies' );
}
$part = $pkg['package']['path'] . DIRECTORY_SEPARATOR . 'files.txt';
file_put_contents( $part, 'tampered' );
$tamper = PackageEngine::verify( $pkg['package'] );
if ( ! empty( $tamper['ok'] ) ) {
	znms_fail( 'package tamper fails' );
}
file_put_contents( $part, 'hello-part' );
unlink( $pkg['package']['path'] . DIRECTORY_SEPARATOR . 'site.json' );
$missing = PackageEngine::verify( $pkg['package'] );
if ( ! empty( $missing['ok'] ) ) {
	znms_fail( 'missing part fails' );
}

$old = array(
	'install_uuid'     => 'old-uuid',
	'connector_id'     => 'old-connector',
	'auth_salt'        => 'old-auth',
	'secure_auth_salt' => 'old-secure',
	'logged_in_salt'   => 'old-logged',
	'nonce_salt'       => 'old-nonce',
);
$new = CloneEngine::rotate_identity();
if ( ! CloneEngine::salts_rotated( $old, $new ) ) {
	znms_fail( 'clone rotates salts/identity' );
}
$flags = CloneEngine::disable_nonprod();
if ( false !== $flags['mail'] || false !== $flags['payments'] || false !== $flags['webhooks'] ) {
	znms_fail( 'clone disables mail/payments' );
}

$backup = BackupEngine::create( (int) $project['id'], 'dest', 'payload-bytes', false );
$plan   = StagingSync::plan(
	$project,
	array( 'wp_posts', 'wp_wc_orders', 'wp_woocommerce_sessions', 'wp_options' ),
	$backup,
	false
);
if ( empty( $plan['ok'] ) || empty( $plan['woo_excluded'] ) || ! in_array( 'wp_wc_orders', $plan['tables_excluded'], true ) ) {
	znms_fail( 'Woo tables excluded by default on staging push' );
}

$failed_mark = StateMachine::transition( 'failed', 'completed' );
if ( ! empty( $failed_mark['ok'] ) ) {
	znms_fail( 'failed migration cannot be marked completed' );
}
$engine_fail = $engine->mark_completed( (int) $clone_proj['id'] );
if ( ! empty( $engine_fail['ok'] ) ) {
	znms_fail( 'failed project cannot be completed' );
}

if ( BackupEngine::is_recoverable( $backup ) ) {
	znms_fail( 'backup not recoverable until restore_verified' );
}
$verified = BackupEngine::restore_verify( (int) $backup['id'] );
if ( empty( $verified['ok'] ) || empty( $verified['recoverable'] ) ) {
	znms_fail( 'restore-verify marks restore_verified' );
}
$fresh = BackupEngine::find( (int) $backup['id'] );
if ( ! BackupEngine::is_recoverable( $fresh ) ) {
	znms_fail( 'backup recoverable after restore_verified' );
}

$prot = BackupEngine::create( (int) $project['id'], 'dest', 'protected-bytes', true );
$del  = BackupEngine::delete( (int) $prot['id'] );
if ( ! empty( $del['ok'] ) ) {
	znms_fail( 'protected point cannot delete' );
}

$sql = SqlGuard::allow( 'DROP TABLE wp_posts' );
$sh  = CliAllowlist::exec( 'rm -rf /' );
$cli = CliAllowlist::allow( 'rm -rf /' );
if ( ! empty( $sql['ok'] ) || ! empty( $sh['ok'] ) || ! empty( $cli['ok'] ) ) {
	znms_fail( 'no arbitrary SQL/shell' );
}

$ai = AiGuard::may_start_migration();
if ( ! empty( $ai['ok'] ) || 403 !== $ai['status'] ) {
	znms_fail( 'AI cannot start migration' );
}
$ai501 = AiGuard::request();
if ( 501 !== $ai501['status'] ) {
	znms_fail( 'AI is 501 without zunnesco_ai' );
}

$src = $root . '/src';
$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src ) );
foreach ( $rii as $file ) {
	if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
		continue;
	}
	$body = (string) file_get_contents( $file->getPathname() );
	if ( preg_match( '/\beval\s*\(/', $body ) ) {
		znms_fail( 'no eval: ' . $file->getPathname() );
	}
}

if ( false === strpos( ZNMS_SANDBOX_LABEL, 'sandbox' ) ) {
	znms_fail( 'sandbox labeled' );
}

$ours = PrefixRegistry::check( 'ZNMS_' );
$hit  = PrefixRegistry::check( 'ZNHM_' );
$mk   = PrefixRegistry::check( 'ZNMK_' );
$mm   = PrefixRegistry::check( 'ZNMM_' );
$mp   = PrefixRegistry::check( 'ZNMP_' );
$sa   = PrefixRegistry::check( 'ZNSA_' );
if ( empty( $ours['ok'] ) || ! empty( $hit['ok'] ) || ! empty( $mk['ok'] ) || ! empty( $mm['ok'] ) || ! empty( $mp['ok'] ) || ! empty( $sa['ok'] ) ) {
	znms_fail( 'prefix collision warning' );
}

fwrite( STDOUT, "ok\n" );
