<?php
/**
 * Tests for the carrier settings section.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\Admin\CarrierSettings;
use Performant\CustomerShippingAccount\Carriers;
use WP_UnitTestCase;

/**
 * Covers CarrierSettings::save().
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Admin_Settings' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		$errors = new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' );
		$errors->setAccessible( true );
		$errors->setValue( null, array() );
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Post the stored rows, then the changes, to the save.
	 *
	 * @param array $changes Key ⇒ row fields to override; '' keys are new rows.
	 * @param array $added   New rows.
	 */
	private function save( array $changes = array(), array $added = array() ): void {
		$rows = array();
		foreach ( Carriers::stored() as $row ) {
			$post = array(
				'key'  => $row['key'],
				'name' => $row['name'],
			);
			if ( $row['enabled'] ) {
				$post['enabled'] = '1';
			}
			$rows[] = array_merge( $post, $changes[ $row['key'] ] ?? array() );
		}
		foreach ( $added as $row ) {
			$rows[] = array_merge( array( 'key' => '' ), $row );
		}
		$_POST[ CarrierSettings::FIELD ] = wp_slash( $rows );
		CarrierSettings::save();
	}

	private function errors(): array {
		$errors = new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' );
		$errors->setAccessible( true );
		return (array) $errors->getValue();
	}

	private function keys(): array {
		return wp_list_pluck( Carriers::stored(), 'key' );
	}

	public function test_rename_keeps_key() {
		$this->save( array( 'ups' => array( 'name' => 'UPS Ground' ) ) );
		$this->assertSame( 'UPS Ground', Carriers::name_for( 'ups' ) );
		$this->assertContains( 'ups', $this->keys() );
	}

	public function test_adding_same_name_twice_makes_unique_keys() {
		$this->save( array(), array( array( 'name' => 'Freight Co' ) ) );
		$this->save( array(), array( array( 'name' => 'Freight Co' ) ) );
		$this->assertContains( 'custom-freight-co', $this->keys() );
		$this->assertContains( 'custom-freight-co-2', $this->keys() );
	}

	public function test_long_name_is_not_saved_and_error_is_set() {
		$this->save( array(), array( array( 'name' => str_repeat( 'a', 61 ) ) ) );
		$this->assertCount( 6, Carriers::stored() );
		$this->assertContains( 'Carrier names can be up to 60 characters.', $this->errors() );
	}

	public function test_a_31st_added_row_is_not_saved() {
		for ( $i = 1; $i <= 30; $i++ ) {
			$this->save( array(), array( array( 'name' => "Carrier $i" ) ) );
		}
		$this->assertCount( 36, Carriers::stored() );
		$this->save( array(), array( array( 'name' => 'One too many' ) ) );
		$this->assertCount( 36, Carriers::stored() );
		$this->assertContains( 'You can add up to 30 carriers.', $this->errors() );
	}

	public function test_clearing_an_added_row_removes_it() {
		$this->save( array(), array( array( 'name' => 'Freight Co' ) ) );
		$this->save( array( 'custom-freight-co' => array( 'name' => '' ) ) );
		$this->assertNotContains( 'custom-freight-co', $this->keys() );
	}

	public function test_a_starting_row_cannot_be_removed() {
		$this->save( array( 'ups' => array( 'name' => '' ) ) );
		$this->assertSame( 'UPS', Carriers::name_for( 'ups' ) );
		$_POST[ CarrierSettings::FIELD ] = array(
			array(
				'key'  => 'fedex',
				'name' => 'FedEx',
			),
		);
		CarrierSettings::save();
		$this->assertCount( 6, Carriers::stored() );
	}

	public function test_a_customer_changes_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->save( array( 'ups' => array( 'name' => 'Hacked' ) ) );
		$this->assertSame( 'UPS', Carriers::name_for( 'ups' ) );
		$this->assertFalse( get_option( Carriers::OPTION ) );
	}

	public function test_the_option_is_autoloaded() {
		$this->save( array( 'ups' => array( 'name' => 'UPS Ground' ) ) );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Carriers::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, wp_autoload_values_to_autoload() );
	}

	public function test_remove_order_data_box_is_off_by_default_and_saves_yes_without_autoload() {
		$fields = array_column( CarrierSettings::settings( array(), CarrierSettings::SECTION ), null, 'id' );
		$field  = $fields[ \Performant\CustomerShippingAccount\Lifecycle::OPTION_REMOVE_ORDER_DATA ];
		$this->assertSame( 'checkbox', $field['type'] );
		$this->assertSame( 'no', get_option( $field['id'], $field['default'] ) );

		$_POST[ $field['id'] ] = '1';
		\WC_Admin_Settings::save_fields( array( $field ) );
		$this->assertSame( 'yes', get_option( $field['id'] ) );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $field['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNotContains( $autoload, wp_autoload_values_to_autoload() );
	}
}
