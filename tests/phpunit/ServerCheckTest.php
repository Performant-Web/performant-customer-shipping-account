<?php
/**
 * ServerCheck: eligibility and fields rechecked at placement (SPEC §8 F1, F2, §6 Must never 5).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\ServerCheck;
use WP_UnitTestCase;

/**
 * Covers both checkouts' server-side checks.
 */
class ServerCheckTest extends WP_UnitTestCase {

	private const F1 = 'This shipping method is not available for your account.';

	/**
	 * Make the method instance admit one role.
	 */
	public function set_up() {
		parent::set_up();
		update_option(
			'woocommerce_perfcsa_account_7_settings',
			array(
				'mode'  => 'roles',
				'roles' => array( 'wholesale' ),
			)
		);
		add_role( 'wholesale', 'Wholesale' );
		$_POST = array();
	}

	/**
	 * Clean up the posted data.
	 */
	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Run the classic validation.
	 *
	 * @param array<string,string> $fields Posted fields.
	 * @param string[]             $rates  Chosen rates.
	 */
	private function classic( array $fields, array $rates = array( 'perfcsa_account:7' ) ): \WP_Error {
		$_POST  = $fields;
		$errors = new \WP_Error();
		ServerCheck::check_classic( array( 'shipping_method' => $rates ), $errors );
		return $errors;
	}

	private function valid(): array {
		return array(
			'perfcsa_carrier'        => 'other',
			'perfcsa_carrier_name'   => 'Acme',
			'perfcsa_account_number' => 'A1-2345',
		);
	}

	public function test_guest_and_unroled_customer_refused() {
		$this->assertSame( array( self::F1 ), $this->classic( $this->valid() )->get_error_messages( 'perfcsa_not_allowed' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( array( self::F1 ), $this->classic( $this->valid() )->get_error_messages( 'perfcsa_not_allowed' ) );
	}

	public function test_role_allows_and_removal_refuses_again() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'wholesale' ) );
		wp_set_current_user( $user->ID );
		$this->assertFalse( $this->classic( $this->valid() )->has_errors() );
		$user->remove_role( 'wholesale' );
		$this->assertNotEmpty( $this->classic( $this->valid() )->get_error_messages( 'perfcsa_not_allowed' ) );
	}

	public function test_field_errors_are_linked_and_do_not_leak_the_number() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$long   = str_repeat( '1', 41 );
		$errors = $this->classic( array_merge( $this->valid(), array( 'perfcsa_account_number' => $long ) ) );
		$this->assertSame( array( 'id' => 'perfcsa_account_number' ), $errors->get_error_data( 'perfcsa_account_number' ) );
		$this->assertStringNotContainsString( $long, implode( ' ', $errors->get_error_messages() ) );

		$this->assertNotEmpty( $this->classic( array_merge( $this->valid(), array( 'perfcsa_account_number' => '' ) ) )->get_error_messages( 'perfcsa_account_number' ) );
		$this->assertNotEmpty( $this->classic( array_merge( $this->valid(), array( 'perfcsa_carrier' => 'nope' ) ) )->get_error_messages( 'perfcsa_carrier' ) );
	}

	public function test_two_packages_one_ours_still_requires_fields() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$errors = $this->classic( array(), array( 'flat_rate:1', 'perfcsa_account:7' ) );
		$this->assertNotEmpty( $errors->get_error_messages( 'perfcsa_account_number' ) );
		$this->assertFalse( $this->classic( array(), array( 'flat_rate:1' ) )->has_errors() );
	}

	/**
	 * A draft order with our rate in the Store API check.
	 *
	 * @param int $customer_id Customer id.
	 */
	private function draft( int $customer_id ): \WC_Order {
		$order = new \WC_Order();
		$order->set_status( 'checkout-draft' );
		$order->set_customer_id( $customer_id );
		$item = new \WC_Order_Item_Shipping();
		$item->set_method_id( 'perfcsa_account' );
		$item->set_instance_id( 7 );
		$order->add_item( $item );
		$order->save();
		return $order;
	}

	public function test_store_api_refuses_not_allowed_with_400() {
		$user = self::factory()->user->create( array( 'role' => 'customer' ) );
		try {
			ServerCheck::check_store_api( $this->draft( $user ), new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' ) );
			$this->fail( 'Expected a RouteException.' );
		} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e ) {
			$this->assertSame( 'perfcsa_not_allowed', $e->getErrorCode() );
			$this->assertSame( self::F1, $e->getMessage() );
			$this->assertSame( 400, $e->getCode() );
		}
	}

	public function test_store_api_refuses_bad_number_without_leaking_it() {
		$user    = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_param(
			'additional_fields',
			array(
				'performant-csa/carrier'        => 'other',
				'performant-csa/carrier-other'  => 'Acme',
				'performant-csa/account-number' => 'bad!number',
			)
		);
		try {
			ServerCheck::check_store_api( $this->draft( $user ), $request );
			$this->fail( 'Expected a RouteException.' );
		} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e ) {
			$this->assertSame( 'perfcsa_invalid_field', $e->getErrorCode() );
			$this->assertSame( 400, $e->getCode() );
			$this->assertStringNotContainsString( 'bad!number', $e->getMessage() );
		}
	}
}
