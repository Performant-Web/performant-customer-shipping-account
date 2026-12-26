<?php
/**
 * The shipping method: registration, instance settings and the rate (SPEC §8 F1, F5).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\ShippingMethod;
use WP_UnitTestCase;

/**
 * Covers ShippingMethod.
 */
class ShippingMethodTest extends WP_UnitTestCase {

	private const NO_ROLES = 'No one can choose this method yet. Choose roles below.';

	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Add an instance to a new zone with the given stored settings.
	 *
	 * @param array $settings Settings to store.
	 */
	private function instance( array $settings = array() ): ShippingMethod {
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'Everywhere' );
		$zone->save();
		$id = $zone->add_shipping_method( ShippingMethod::ID );
		if ( $settings ) {
			update_option( 'woocommerce_perfcsa_account_' . $id . '_settings', $settings );
		}
		return new ShippingMethod( $id );
	}

	/**
	 * The rates the method offers to the current user.
	 *
	 * @param ShippingMethod $method The method.
	 * @return array
	 */
	private function rates( ShippingMethod $method ): array {
		$method->rates = array();
		$method->calculate_shipping( array() );
		return $method->rates;
	}

	public function test_registered_under_its_id() {
		$this->assertSame( ShippingMethod::class, WC()->shipping()->get_shipping_method_class_names()['perfcsa_account'] );
	}

	public function test_new_instance_defaults() {
		$method = $this->instance();

		$this->assertSame( 'Ship on my carrier account', $method->get_option( 'title' ) );
		$this->assertSame( 'roles', $method->get_option( 'mode' ) );
		$this->assertEmpty( $method->get_option( 'roles' ) );
		$this->assertSame( self::NO_ROLES, $method->get_instance_form_fields()['roles']['description'] );
		$this->assertSame( 'none', $method->tax_status );
	}

	public function test_description_gone_with_a_role_chosen() {
		$method = $this->instance(
			array(
				'mode'  => 'roles',
				'roles' => array( 'customer' ),
			)
		);
		$this->assertSame( '', $method->get_instance_form_fields()['roles']['description'] );
	}

	public function test_no_role_chosen_offers_nothing() {
		$method = $this->instance();
		$this->assertSame( array(), $this->rates( $method ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( array(), $this->rates( $method ) );
	}

	public function test_chosen_role_gets_one_free_untaxed_rate() {
		add_role( 'wholesale_customer', 'Wholesale' );
		$method = $this->instance(
			array(
				'title' => 'Mine',
				'mode'  => 'roles',
				'roles' => array( 'wholesale_customer' ),
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( array(), $this->rates( $method ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale_customer' ) ) );
		$rates = $this->rates( $method );
		$this->assertCount( 1, $rates );
		$rate = reset( $rates );
		$this->assertSame( 'perfcsa_account:' . $method->instance_id, $rate->get_id() );
		$this->assertSame( 'Mine', $rate->get_label() );
		$this->assertEquals( 0, $rate->get_cost() );
		$this->assertSame( array(), $rate->get_taxes() );
	}

	public function test_everyone_includes_guests() {
		$method = $this->instance( array( 'mode' => 'everyone' ) );
		$this->assertCount( 1, $this->rates( $method ) );
	}

	public function test_two_instances_follow_their_own_settings() {
		add_role( 'wholesale_customer', 'Wholesale' );
		$a = $this->instance(
			array(
				'mode'  => 'roles',
				'roles' => array( 'wholesale_customer' ),
			)
		);
		$b = $this->instance(
			array(
				'mode'  => 'roles',
				'roles' => array( 'customer' ),
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$this->assertCount( 0, $this->rates( $a ) );
		$this->assertCount( 1, $this->rates( $b ) );
	}
}
