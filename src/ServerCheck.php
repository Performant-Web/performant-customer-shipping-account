<?php
/**
 * Recheck eligibility and the fields when an order is placed, on both checkouts (SPEC §9, §8 F1 and F2, §6).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * The browser is never trusted: whatever the page showed, the method and the three fields are checked again here.
 * Prints no HTML and writes nothing; saving the values is the checkout components' job.
 */
final class ServerCheck {

	private const RATE_PATTERN = '/^perfcsa_account:(\d+)$/';

	/**
	 * Hook both checkouts.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'check_classic' ), 10, 2 );
		// Fires in CheckoutTrait::update_order_from_request() in WooCommerce 9.9.0 (minimum) and 11.4.1 (bin/dev), before the status leaves checkout-draft.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'check_store_api' ), 10, 2 );
	}

	/**
	 * The message for a customer who may not choose the method (F1).
	 *
	 * @return string
	 */
	private static function not_allowed_message(): string {
		return __( 'This shipping method is not available for your account.', 'performant-customer-shipping-account' );
	}

	/**
	 * Classic checkout: add errors so WooCommerce creates no order.
	 *
	 * @param mixed $data   The posted checkout data.
	 * @param mixed $errors The WP_Error WooCommerce collects errors in.
	 */
	public static function check_classic( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof \WP_Error ) {
			return;
		}

		$chosen    = isset( $data['shipping_method'] ) ? (array) $data['shipping_method'] : array();
		$instances = array();
		foreach ( $chosen as $rate_id ) {
			$instance = is_string( $rate_id ) ? self::instance_from_rate( $rate_id ) : null;
			if ( null !== $instance ) {
				$instances[] = $instance;
			}
		}
		if ( ! $instances ) {
			return;
		}

		foreach ( $instances as $instance ) {
			if ( ! Eligibility::can_choose( $instance, get_current_user_id() ) ) {
				$errors->add( 'perfcsa_not_allowed', self::not_allowed_message() );
				return;
			}
		}

		// WooCommerce has already verified its checkout nonce before this hook runs.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$input = array(
			'carrier'        => $_POST['perfcsa_carrier'] ?? '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- AccountNumber::validate() unslashes and cleans it.
			'carrier_name'   => $_POST['perfcsa_carrier_name'] ?? '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			'account_number' => $_POST['perfcsa_account_number'] ?? '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		foreach ( AccountNumber::validate( $input )['errors'] as $field => $message ) {
			$errors->add( 'perfcsa_' . $field, $message, array( 'id' => 'perfcsa_' . $field ) );
		}
	}

	/**
	 * Store API checkout: throw before the draft order leaves `checkout-draft`.
	 *
	 * @param \WC_Order        $order   The draft order.
	 * @param \WP_REST_Request $request The checkout request.
	 * @throws RouteException When refused.
	 */
	public static function check_store_api( \WC_Order $order, \WP_REST_Request $request ): void {
		$instances = array();
		foreach ( $order->get_shipping_methods() as $item ) {
			if ( 'perfcsa_account' === $item->get_method_id() ) {
				$instances[] = (int) $item->get_instance_id();
			}
		}
		if ( ! $instances ) {
			return;
		}

		foreach ( $instances as $instance ) {
			if ( ! Eligibility::can_choose( $instance, (int) $order->get_customer_id() ) ) {
				throw new RouteException( 'perfcsa_not_allowed', self::not_allowed_message(), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		}

		$fields = $request['additional_fields'];
		$fields = is_array( $fields ) ? $fields : array();
		// The checkout block keeps order fields in the draft order and may leave them out of the final request;
		// WooCommerce has already stored whatever it was sent in `_wc_other/…` meta by now.
		$value  = static function ( string $id ) use ( $fields, $order ) {
			return $fields[ $id ] ?? $order->get_meta( '_wc_other/' . $id );
		};
		$result = AccountNumber::validate(
			array(
				'carrier'        => $value( 'performant-csa/carrier' ),
				'carrier_name'   => $value( 'performant-csa/carrier-other' ),
				'account_number' => $value( 'performant-csa/account-number' ),
			)
		);
		if ( $result['errors'] ) {
			throw new RouteException( 'perfcsa_invalid_field', (string) reset( $result['errors'] ), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * The instance id of one of our rate ids.
	 *
	 * @param string $rate_id A chosen rate id.
	 * @return int|null Null when the rate is not ours.
	 */
	private static function instance_from_rate( string $rate_id ): ?int {
		return 1 === preg_match( self::RATE_PATTERN, $rate_id, $m ) ? (int) $m[1] : null;
	}
}
