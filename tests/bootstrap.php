<?php
/**
 * PHPUnit bootstrap file.
 *
 * Loads the ClassicPress or WordPress test library from WP_TESTS_DIR and
 * activates this theme. Set up the library with bin/install-cp-tests.sh
 * (ClassicPress) or bin/install-wp-tests.sh (WordPress).
 *
 * @package IW26
 */

$iw26_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $iw26_tests_dir ) {
	$iw26_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $iw26_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find {$iw26_tests_dir}/includes/functions.php. Run bin/install-cp-tests.sh or bin/install-wp-tests.sh first." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The test library loads the polyfills from this path.
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );
}

require_once $iw26_tests_dir . '/includes/functions.php';

/**
 * Registers the directory containing this theme and makes the theme active.
 *
 * @return void
 */
function iw26_tests_register_theme() {
	$theme_dir  = dirname( __DIR__ );
	$theme      = basename( $theme_dir );
	$theme_root = dirname( $theme_dir );

	register_theme_directory( $theme_root );

	add_filter(
		'theme_root',
		static function () use ( $theme_root ) {
			return $theme_root;
		}
	);
	add_filter(
		'pre_option_template',
		static function () use ( $theme ) {
			return $theme;
		}
	);
	add_filter(
		'pre_option_stylesheet',
		static function () use ( $theme ) {
			return $theme;
		}
	);
}
tests_add_filter( 'muplugins_loaded', 'iw26_tests_register_theme' );

/**
 * Loads the supported plugins when IW26_TEST_PLUGINS_DIR is set.
 *
 * The default run tests the theme on its own. `composer test:plugins` sets
 * IW26_TEST_PLUGINS_DIR to a directory filled by bin/install-test-plugins.sh,
 * and the same tests then run with every supported plugin active.
 *
 * @return void
 */
function iw26_tests_load_plugins() {
	$dir = getenv( 'IW26_TEST_PLUGINS_DIR' );
	if ( ! $dir ) {
		return;
	}
	$plugins = array(
		'indieweb/indieweb.php',
		'webmention/webmention.php',
		'simple-location/simple-location.php',
		'syndication-links/syndication-links.php',
		'indieweb-post-kinds/indieweb-post-kinds.php',
		'tempus-fugit/tempus-fugit.php',
	);
	foreach ( $plugins as $plugin ) {
		$file = rtrim( $dir, '/' ) . '/' . $plugin;
		if ( ! file_exists( $file ) ) {
			echo "Missing test plugin {$file}. Run bin/install-test-plugins.sh." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit( 1 );
		}
		require $file;
	}
}
tests_add_filter( 'muplugins_loaded', 'iw26_tests_load_plugins' );

require $iw26_tests_dir . '/includes/bootstrap.php';
