<?php
/**
 * Lifecycle: WooCommerce check, schema version, compatibility, privacy text.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\Lifecycle;
use Performant\CustomerShippingAccount\Plugin;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * The check, per version.
	 *
	 * @dataProvider versions
	 * @param string|null $version  Version.
	 * @param bool        $expected Expected.
	 */
	public function test_woocommerce_ok( $version, $expected ) {
		$this->assertSame( $expected, Lifecycle::woocommerce_ok( $version ) );
	}

	public function versions() {
		return array(
			'null'  => array( null, false ),
			'old'   => array( '9.8.2', false ),
			'beta'  => array( '9.9.0-beta.1', false ),
			'exact' => array( '9.9.0', true ),
			'newer' => array( '11.4.1', true ),
		);
	}

	public function test_old_woocommerce_loads_nothing_and_shows_the_notice_on_plugins_only() {
		$this->reset_boot();
		remove_all_filters( 'woocommerce_shipping_methods' );
		// WC_VERSION is a constant; when WooCommerce is absent boot() takes the same path.
		if ( defined( 'WC_VERSION' ) && Lifecycle::woocommerce_ok( WC_VERSION ) ) {
			$this->markTestSkipped( 'WooCommerce here is new enough; the check is covered by woocommerce_ok().' );
		}
		Plugin::boot();
		$this->assertFalse( has_filter( 'woocommerce_shipping_methods' ) );

		set_current_screen( 'plugins' );
		ob_start();
		Lifecycle::render_notice();
		$this->assertStringContainsString( 'Performant Customer Shipping Account needs WooCommerce 9.9 or later.', ob_get_clean() );

		set_current_screen( 'dashboard' );
		ob_start();
		Lifecycle::render_notice();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_notice_text_on_plugins_screen_and_silent_elsewhere() {
		set_current_screen( 'plugins' );
		ob_start();
		Lifecycle::render_notice();
		$this->assertStringContainsString( 'needs WooCommerce 9.9 or later.', ob_get_clean() );
		set_current_screen( 'dashboard' );
		ob_start();
		Lifecycle::render_notice();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_activation_stores_only_the_schema_version() {
		global $wpdb;
		delete_option( 'perfcsa_db_version' );
		Lifecycle::activate();
		$this->assertSame( 1, (int) get_option( 'perfcsa_db_version' ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfcsa_db_version' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto-on', 'auto' ) );
		$others = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfcsa\_%' AND option_name <> 'perfcsa_db_version'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array(), $others );
		foreach ( array_keys( $this->cron_array() ) as $time ) {
			foreach ( $this->cron_array()[ $time ] as $hook => $_ ) {
				$this->assertStringStartsNotWith( 'perfcsa_', $hook );
			}
		}
	}

	public function test_maybe_upgrade_is_idempotent_and_restores_a_missing_version() {
		Lifecycle::activate();
		Lifecycle::maybe_upgrade();
		Lifecycle::maybe_upgrade();
		$this->assertSame( 1, (int) get_option( 'perfcsa_db_version' ) );
		delete_option( 'perfcsa_db_version' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( 1, (int) get_option( 'perfcsa_db_version' ) );
	}

	public function test_compatibility_declarations_are_made() {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			$this->markTestSkipped( 'WooCommerce is not installed.' );
		}
		do_action( 'before_woocommerce_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$plugin = plugin_basename( PERFCSA_FILE );
		$util   = \Automattic\WooCommerce\Utilities\FeaturesUtil::class;
		foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
			$this->assertContains( $plugin, $util::get_compatible_plugins_for_feature( $feature )['compatible'], $feature );
		}
	}

	public function test_privacy_policy_content_is_registered_with_the_plugin_name() {
		if ( ! class_exists( 'WP_Privacy_Policy_Content' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		}
		set_current_screen( 'dashboard' ); // WordPress ignores the content outside the admin, and outside admin_init.
		// Firing the real admin_init would run WordPress's update checks (outside requests), so only mark it as running.
		$GLOBALS['wp_current_filter'][] = 'admin_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Lifecycle::add_privacy_policy_content();
		array_pop( $GLOBALS['wp_current_filter'] );
		$names = wp_list_pluck( (array) ( new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' ) )->getValue(), 'plugin_name' );
		$this->assertContains( 'Performant Customer Shipping Account for WooCommerce', $names, wp_json_encode( $names ) );
	}

	private function cron_array(): array {
		$cron = _get_cron_array();
		return is_array( $cron ) ? $cron : array();
	}

	private function reset_boot(): void {
		$prop = new \ReflectionProperty( Plugin::class, 'booted' );
		$prop->setAccessible( true );
		$prop->setValue( null, false );
	}
}
