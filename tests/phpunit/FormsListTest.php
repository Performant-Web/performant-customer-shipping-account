<?php
/**
 * Guard: every form of ours that saves through a WordPress or WooCommerce hook has an e2e refusal test.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use WP_UnitTestCase;

/**
 * Scans src/ for save hooks and compares them with the list in tests/e2e/form-refusals.spec.ts.
 */
class FormsListTest extends WP_UnitTestCase {

	/**
	 * The save hooks that have refusal tests (the FORMS list in form-refusals.spec.ts), as written in src/.
	 * The shipping method's instance modal is WooCommerce's own AJAX save, out of scope (issue #70).
	 */
	private const COVERED = array(
		'woocommerce_process_shop_order_meta',
		"woocommerce_update_options_shipping_' . self::SECTION",
	);

	private const OUT_OF_SCOPE = array(
		"woocommerce_update_options_shipping_' . \$this->id . '_' . \$this->instance_id",
	);

	public function test_the_save_hooks_in_src_are_the_two_with_refusal_tests() {
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local source file.
			$re   = '/add_action\(\s*[\'"]?((?:admin_post_|wp_ajax_|save_post|woocommerce_update_options_|woocommerce_process_)[^,]*?)\s*,/';
			if ( preg_match_all( $re, $code, $m ) ) {
				foreach ( $m[1] as $hook ) {
					$found[] = trim( $hook, " \t\n\r\0\x0B'\"" ) === $hook ? $hook : trim( $hook );
				}
			}
		}
		$found = array_values( array_diff( array_map( array( $this, 'normalise' ), $found ), array_map( array( $this, 'normalise' ), self::OUT_OF_SCOPE ) ) );
		sort( $found );
		$expected = array_map( array( $this, 'normalise' ), self::COVERED );
		sort( $expected );
		$this->assertSame(
			$expected,
			$found,
			'A form handler was added or removed. Add its refusals to tests/e2e/form-refusals.spec.ts (FORMS) and update COVERED here.'
		);
	}

	/**
	 * Drop quotes and spaces so the same hook written two ways compares equal.
	 *
	 * @param string $hook Hook expression.
	 */
	private function normalise( string $hook ): string {
		return str_replace( array( "'", '"', ' ', '\\' ), '', $hook );
	}
}
