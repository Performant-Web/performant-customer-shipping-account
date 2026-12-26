<?php
/**
 * The plugin never makes an outside request (SPEC §7).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use WP_UnitTestCase;

/**
 * Guards every later issue.
 */
class NoNetworkTest extends WP_UnitTestCase {

	public function test_source_has_no_network_calls() {
		$pattern = '/wp_remote_|wp_safe_remote_|curl_|fsockopen|file_get_contents\(\s*[\'"]http/';
		foreach ( array( 'src', 'templates' ) as $dir ) {
			$path = PERFCSA_DIR . '/' . $dir;
			if ( ! is_dir( $path ) ) {
				continue;
			}
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
				$this->assertSame( 0, preg_match( $pattern, $code ), $file->getPathname() );
			}
		}
	}

	public function test_boot_and_a_front_end_load_make_no_http_request() {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->fail( 'Outside request during boot or a front-end load: ' . $url );
				return $pre;
			},
			10,
			3
		);
		// boot() is a no-op once it has run, so clear its guard first; the bootstrap has already booted.
		$prop = new \ReflectionProperty( \Performant\CustomerShippingAccount\Plugin::class, 'booted' );
		$prop->setAccessible( true );
		$prop->setValue( null, false );
		$loaded = did_action( 'perfcsa_loaded' );
		\Performant\CustomerShippingAccount\Plugin::boot();
		$this->assertGreaterThan( $loaded, did_action( 'perfcsa_loaded' ), 'boot() must run for this test to mean anything.' );
		$this->go_to( home_url( '/' ) );
		do_action( 'wp_loaded' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
	}
}
