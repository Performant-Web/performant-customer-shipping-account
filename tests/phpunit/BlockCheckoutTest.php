<?php
/**
 * BlockCheckout: field registration, validation and saving (SPEC §8 F2, §9).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use Performant\CustomerShippingAccount\Checkout\BlockCheckout;
use WP_UnitTestCase;

/**
 * Covers the block checkout component.
 */
class BlockCheckoutTest extends WP_UnitTestCase {

	private function fields(): CheckoutFields {
		return Package::container()->get( CheckoutFields::class );
	}

	/**
	 * An order with one shipping line and the three fields stored the way the Store API stores them.
	 *
	 * @param string $method_id Shipping method id.
	 * @param array  $values    Field id => value.
	 */
	private function order( string $method_id, array $values ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( $method_id );
		$item->set_instance_id( 7 );
		$order->add_item( $item );
		foreach ( $values as $id => $value ) {
			$order->update_meta_data( '_wc_other/' . $id, $value );
		}
		return $order;
	}

	public function test_fields_are_registered_on_the_order_location() {
		update_option(
			'perfcsa_carriers',
			array(
				array(
					'key'     => 'ups',
					'name'    => 'UPS',
					'enabled' => true,
				),
				array(
					'key'     => 'dhl',
					'name'    => 'DHL',
					'enabled' => false,
				),
			)
		);
		foreach ( array( BlockCheckout::CARRIER, BlockCheckout::CARRIER_OTHER, BlockCheckout::ACCOUNT_NUMBER ) as $id ) {
			$this->fields()->deregister_checkout_field( $id );
		}
		$wrong  = array();
		$listen = static function ( $function_name, $message ) use ( &$wrong ) {
			$wrong[] = $function_name . ': ' . $message;
		};
		add_action( 'doing_it_wrong_run', $listen, 10, 2 );
		BlockCheckout::register_fields();
		remove_action( 'doing_it_wrong_run', $listen, 10 );
		$ours = array_filter(
			$wrong,
			static fn( $line ) => false !== strpos( $line, 'performant-csa' )
		);
		$this->assertSame( array(), array_values( $ours ), 'Registering our fields raised _doing_it_wrong.' );

		$ids = array_keys( $this->fields()->get_additional_fields() );
		foreach ( array( BlockCheckout::CARRIER, BlockCheckout::CARRIER_OTHER, BlockCheckout::ACCOUNT_NUMBER ) as $id ) {
			$this->assertContains( $id, $ids );
			$this->assertSame( 'order', $this->fields()->get_additional_fields()[ $id ]['location'] );
		}
		$options = wp_list_pluck( $this->fields()->get_additional_fields()[ BlockCheckout::CARRIER ]['options'], 'value' );
		$this->assertSame( array( 'ups', 'other' ), $options );
	}

	public function test_validate_shows_the_f2_message_at_the_field() {
		$errors = new \WP_Error();
		BlockCheckout::validate_field( $errors, BlockCheckout::ACCOUNT_NUMBER, 'bad!number' );
		$this->assertNotEmpty( $errors->get_error_messages( 'perfcsa_account_number' ) );

		$errors = new \WP_Error();
		BlockCheckout::validate_field( $errors, BlockCheckout::ACCOUNT_NUMBER, '123-ABC' );
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_our_rate_copies_values_to_our_keys() {
		$order = $this->order(
			'perfcsa_account',
			array(
				BlockCheckout::CARRIER        => 'ups',
				BlockCheckout::ACCOUNT_NUMBER => '123-ABC',
			)
		);
		BlockCheckout::save( $order );
		$this->assertSame( 'ups', $order->get_meta( '_perfcsa_carrier' ) );
		$this->assertSame( 'UPS', $order->get_meta( '_perfcsa_carrier_name' ) );
		$this->assertSame( '123-ABC', $order->get_meta( '_perfcsa_account_number' ) );
	}

	public function test_other_method_keeps_none_of_our_meta() {
		$order = $this->order(
			'flat_rate',
			array(
				BlockCheckout::CARRIER        => 'ups',
				BlockCheckout::ACCOUNT_NUMBER => '123-ABC',
			)
		);
		$order->update_meta_data( '_perfcsa_carrier', 'ups' );
		BlockCheckout::save( $order );
		$this->assertSame( '', $order->get_meta( '_perfcsa_carrier' ) );
		foreach ( $order->get_meta_data() as $meta ) {
			$this->assertStringStartsNotWith( '_perfcsa_', $meta->key );
			$this->assertStringNotContainsString( 'performant-csa/', $meta->key );
		}
	}
}
