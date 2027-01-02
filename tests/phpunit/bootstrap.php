<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\CustomerShippingAccount
 */

$perfcsa_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perfcsa_tests_dir ) {
	$perfcsa_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perfcsa_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perfcsa_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perfcsa_tests_dir . '/includes/functions.php';
require_once __DIR__ . '/accessible.php';

// WooCommerce, when the site has it (bin/dev up with WOOCOMMERCE=on); its tests skip without it.
$perfcsa_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perfcsa_woocommerce ) {
		if ( file_exists( $perfcsa_woocommerce ) ) {
			require $perfcsa_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-customer-shipping-account.php';
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			// The HPOS order tables are made here, not inside a test: the test case turns CREATE TABLE into
			// CREATE TEMPORARY TABLE, and MySQL can't use one temporary table twice in a query (HPOS joins its addresses table to itself).
			wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require $perfcsa_tests_dir . '/includes/bootstrap.php';

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
