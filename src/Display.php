<?php
/**
 * Display: the carrier account line on the order details and in the New order email (SPEC §8 F3, §9).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Prints one line, only inside WooCommerce's own order view (which checks who owns the order) and only
 * in the store's own email. Customer emails get nothing, so the number never reaches the buyer's inbox.
 */
final class Display {

	/**
	 * Hook the order details and the email.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ), 10, 1 );
		add_action( 'woocommerce_email_order_meta', array( self::class, 'email' ), 10, 4 );
	}

	/**
	 * Order received page and My Account order view.
	 *
	 * @param mixed $order The order.
	 */
	public static function order_details( $order ): void {
		self::render( $order, false, false );
	}

	/**
	 * The New order email only.
	 *
	 * @param mixed $order         The order.
	 * @param mixed $sent_to_admin Whether the email goes to the store.
	 * @param mixed $plain_text    Whether it is plain text.
	 * @param mixed $email         The email object.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		if ( ! is_object( $email ) || ! isset( $email->id ) || 'new_order' !== $email->id ) {
			return;
		}
		self::render( $order, true, (bool) $plain_text );
	}

	/**
	 * Load the template when the order has an account.
	 *
	 * @param mixed $order      The order.
	 * @param bool  $is_email   Whether this is an email.
	 * @param bool  $plain_text Whether plain text.
	 */
	private static function render( $order, bool $is_email, bool $plain_text ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$account = perfcsa_get_shipping_account( $order );
		if ( empty( $account['account_number'] ) ) {
			return;
		}
		$carrier = '' !== (string) ( $account['carrier_name'] ?? '' ) ? $account['carrier_name'] : (string) ( $account['carrier'] ?? '' );

		wc_get_template(
			'order/shipping-account.php',
			array(
				'carrier'        => $carrier,
				'account_number' => $account['account_number'],
				'plain_text'     => $plain_text,
				'is_email'       => $is_email,
			),
			'performant-customer-shipping-account/',
			PERFCSA_DIR . '/templates/'
		);
	}
}
