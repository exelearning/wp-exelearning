<?php
/**
 * PHPUnit bootstrap file for eXeLearning plugin tests.
 *
 * @package Exelearning
 */

// Composer autoloader.
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Determine the tests directory (where the WordPress test library is located).
$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	// wp-env uses this path for the WordPress test library.
	$_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "Could not find WordPress test library at {$_tests_dir}/includes/functions.php" . PHP_EOL;
	echo 'Make sure you are running tests inside wp-env: npx wp-env run tests-cli ...' . PHP_EOL;
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
	require dirname( __DIR__ ) . '/exelearning.php';
}

tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// A timed-out process may leave files behind. Never reuse another process's directory.
$_exelearning_uploads = sys_get_temp_dir() . '/exelearning-test-uploads-' . bin2hex( random_bytes( 12 ) );

/**
 * Deletes a directory tree without the plugin's code, which may be mutated.
 *
 * @param string $dir Directory to delete.
 */
function _exelearning_delete_test_uploads( $dir ) {
	if ( is_link( $dir ) || ! is_dir( $dir ) ) {
		return;
	}
	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $items as $item ) {
		$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
	}
	rmdir( $dir );
}

if ( ! mkdir( $_exelearning_uploads, 0700 ) ) {
	throw new RuntimeException( 'Cannot create private test uploads directory.' );
}
register_shutdown_function( '_exelearning_delete_test_uploads', $_exelearning_uploads );
// In mutation runs (make test-mutation), relative paths resolve inside it too,
// but not in the uploads base itself: a mutant that drops the base from a path
// writes there instead of the plugin tree, and still misses the file its test
// expects. Only then: other runs pass PHPUnit relative report paths.
if ( getenv( 'EXELEARNING_MUTATION_RUN' ) ) {
	mkdir( $_exelearning_uploads . '/cwd' );
	chdir( $_exelearning_uploads . '/cwd' );
}
tests_add_filter(
	'upload_dir',
	static function ( $dirs ) use ( $_exelearning_uploads ) {
		$dirs['path']    = $_exelearning_uploads . $dirs['subdir'];
		$dirs['basedir'] = $_exelearning_uploads;
		return $dirs;
	}
);

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';

// Shared test helpers. Loaded after WordPress so they can use its functions,
// and kept out of tests/unit/ because the suite only picks up *Test.php there.
require_once __DIR__ . '/helpers/class-bundle-fixture.php';
