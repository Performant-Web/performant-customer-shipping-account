<?php
/**
 * BlockCheckout: the three order fields on the Checkout block and copying them to our keys (SPEC §8 F2, §9, §15).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Checkout;

use Performant\CustomerShippingAccount\AccountNumber;
use Performant\CustomerShippingAccount\Carriers;
use Performant\CustomerShippingAccount\OrderMeta;

/**
 * No script of ours: WooCommerce renders and evaluates the fields from the schema rules (SPEC §10).
 */
final class BlockCheckout {

	public const CARRIER        = 'performant-csa/carrier';
	public const CARRIER_OTHER  = 'performant-csa/carrier-other';
	public const ACCOUNT_NUMBER = 'performant-csa/account-number';

	/**
	 * Prefix of the meta key WooCommerce stores an order-location field under.
	 */
	private const STORED = '_wc_other/';

	/**
	 * Hook the registration, validation and saving.
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_validate_additional_field', array( self::class, 'validate_field' ), 10, 3 );
		// After ServerCheck (priority 10), before WooCommerce saves the order.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'save' ), 20, 1 );
	}

	/**
	 * Register the three order-location fields.
	 */
	public static function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$options = array();
		foreach ( Carriers::enabled() as $key => $name ) {
			$options[] = array(
				'value' => (string) $key,
				'label' => $name,
			);
		}
		$options[] = array(
			'value' => Carriers::OTHER,
			'label' => __( 'Other', 'performant-customer-shipping-account' ),
		);

		$ours  = self::our_rate_rule();
		$other = array(
			'type'       => 'object',
			'properties' => array(
				'checkout' => array(
					'properties' => array(
						'additional_fields' => array(
							'required'   => array( self::CARRIER ),
							'properties' => array( self::CARRIER => array( 'const' => Carriers::OTHER ) ),
						),
					),
				),
			),
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::CARRIER,
				'label'                      => __( 'Carrier', 'performant-customer-shipping-account' ),
				'location'                   => 'order',
				'show_in_order_confirmation' => false,
				'type'                       => 'select',
				'options'                    => $options,
				'required'                   => $ours,
				'hidden'                     => self::inverse( $ours ),
			)
		);
		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::CARRIER_OTHER,
				'label'                      => __( 'Carrier name', 'performant-customer-shipping-account' ),
				'location'                   => 'order',
				'show_in_order_confirmation' => false,
				'type'                       => 'text',
				'attributes'                 => array( 'maxLength' => Carriers::MAX_NAME_LENGTH ),
				'required'                   => array( 'allOf' => array( $ours, $other ) ),
				'hidden'                     => self::inverse( array( 'allOf' => array( $ours, $other ) ) ),
			)
		);
		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::ACCOUNT_NUMBER,
				'label'                      => __( 'Carrier account number', 'performant-customer-shipping-account' ),
				'location'                   => 'order',
				'show_in_order_confirmation' => false,
				'type'                       => 'text',
				'attributes'                 => array( 'maxLength' => 40 ),
				'required'                   => $ours,
				'hidden'                     => self::inverse( $ours ),
			)
		);
	}

	/**
	 * "A selected shipping rate id starts with our method id" (SPEC §9).
	 *
	 * @return array<string,mixed>
	 */
	private static function our_rate_rule(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'cart' => array(
					'properties' => array(
						'shipping_rates' => array(
							'type'     => 'array',
							'contains' => array(
								'type'    => 'string',
								'pattern' => '^perfcsa_account:',
							),
						),
					),
				),
			),
		);
	}

	/**
	 * The schema for "this rule does not hold".
	 *
	 * @param array<string,mixed> $rule The rule.
	 * @return array<string,mixed>
	 */
	private static function inverse( array $rule ): array {
		return array( 'not' => $rule );
	}

	/**
	 * Show the F2 messages at our fields. Empty values are left to WooCommerce's required check and ServerCheck.
	 *
	 * @param mixed $errors      The WP_Error to add to.
	 * @param mixed $field_key   The field id.
	 * @param mixed $field_value The value.
	 */
	public static function validate_field( $errors, $field_key, $field_value ): void {
		if ( ! $errors instanceof \WP_Error || ! is_string( $field_value ) || '' === trim( $field_value ) ) {
			return;
		}
		// Valid stand-ins for the fields not being checked, so only this field's error comes back.
		$input = array(
			'carrier'        => Carriers::OTHER,
			'carrier_name'   => 'x',
			'account_number' => '1',
		);
		$map   = array(
			self::CARRIER        => array( 'carrier', 'carrier' ),
			self::CARRIER_OTHER  => array( 'carrier_name', 'carrier_name' ),
			self::ACCOUNT_NUMBER => array( 'account_number', 'account_number' ),
		);
		if ( ! isset( $map[ $field_key ] ) ) {
			return;
		}
		list( $name, $error_key ) = $map[ $field_key ];
		$input[ $name ]           = $field_value;
		$result                   = AccountNumber::validate( $input );
		if ( isset( $result['errors'][ $error_key ] ) ) {
			$errors->add( 'perfcsa_' . $error_key, $result['errors'][ $error_key ] );
		}
	}

	/**
	 * Copy the values to our keys for an order that uses the method; drop every copy from one that does not.
	 * WooCommerce's `woocommerce_set_additional_field_value` fires per field in no fixed order, and again on
	 * admin edits, so the values are read together here instead (SPEC §15 question 1).
	 *
	 * @param mixed $order The draft order (a WC_Order), saved by WooCommerce right after.
	 */
	public static function save( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( ! OrderMeta::uses_method( $order ) ) {
			OrderMeta::clear( $order );
			foreach ( array( self::CARRIER, self::CARRIER_OTHER, self::ACCOUNT_NUMBER ) as $id ) {
				$order->delete_meta_data( self::STORED . $id );
			}
			return;
		}
		$result = AccountNumber::validate(
			array(
				'carrier'        => $order->get_meta( self::STORED . self::CARRIER ),
				'carrier_name'   => $order->get_meta( self::STORED . self::CARRIER_OTHER ),
				'account_number' => $order->get_meta( self::STORED . self::ACCOUNT_NUMBER ),
			)
		);
		if ( isset( $result['values'] ) ) {
			OrderMeta::apply( $order, $result['values'] );
		}
	}
}
