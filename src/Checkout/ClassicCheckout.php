<?php
/**
 * The shortcode checkout's carrier fields: markup, script and saving (SPEC §9, §8 F2).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Checkout;

use Performant\CustomerShippingAccount\AccountNumber;
use Performant\CustomerShippingAccount\Carriers;
use Performant\CustomerShippingAccount\OrderMeta;

/**
 * Prints the fields only for a customer whose package already holds our rate (so Eligibility has allowed
 * them), refreshes them with WooCommerce's own checkout fragments, and saves the posted values to the order.
 * The decision to refuse bad input is ServerCheck's.
 */
final class ClassicCheckout {

	public const SCRIPT = 'perfcsa-classic-checkout';

	private const RATE_PATTERN = '/^perfcsa_account:\d+$/';

	/**
	 * Hook the shortcode checkout.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_order_notes', array( self::class, 'print_block' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'add_fragment' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'save' ), 10, 2 );
	}

	/**
	 * Print the block after the order notes.
	 */
	public static function print_block(): void {
		echo self::block(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the template.
	}

	/**
	 * Return the block as the `div.perfcsa-fields` fragment, so a changed address adds or removes the fields.
	 *
	 * @param mixed $fragments WooCommerce's fragments.
	 * @return array<string,string>
	 */
	public static function add_fragment( $fragments ): array {
		$fragments                       = is_array( $fragments ) ? $fragments : array();
		$fragments['div.perfcsa-fields'] = self::block();
		return $fragments;
	}

	/**
	 * The wrapper, with the fields inside only when the package carries our rate.
	 *
	 * @return string
	 */
	public static function block(): string {
		if ( ! self::has_our_rate() ) {
			return '<div class="perfcsa-fields"></div>';
		}

		$options                    = array( '' => __( 'Choose a carrier', 'performant-customer-shipping-account' ) ) + Carriers::enabled();
		$options[ Carriers::OTHER ] = __( 'Other', 'performant-customer-shipping-account' );

		ob_start();
		wc_get_template(
			'checkout/account-fields.php',
			array(
				'options' => $options,
				'values'  => self::posted_values(),
				'hint'    => __( 'Only if you ship on your own carrier account', 'performant-customer-shipping-account' ),
			),
			'performant-customer-shipping-account/',
			PERFCSA_DIR . '/templates/'
		);
		return '<div class="perfcsa-fields">' . ob_get_clean() . '</div>';
	}

	/**
	 * Whether the cart needs shipping and a package's calculated rates include ours. Reads no database.
	 *
	 * @return bool
	 */
	private static function has_our_rate(): bool {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return false;
		}
		foreach ( WC()->shipping()->get_packages() as $package ) {
			foreach ( array_keys( (array) ( $package['rates'] ?? array() ) ) as $rate_id ) {
				if ( 1 === preg_match( self::RATE_PATTERN, (string) $rate_id ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * What the customer typed so far, so a refresh of the fragment does not empty the fields.
	 *
	 * @return array<string,string>
	 */
	private static function posted_values(): array {
		// WooCommerce verifies its own nonce for the checkout refresh; these values only prefill fields.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$post = array();
		if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
			parse_str( wp_unslash( $_POST['post_data'] ), $post );
		} else {
			$post = wp_unslash( $_POST );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput

		$values = array();
		foreach ( array( 'perfcsa_carrier', 'perfcsa_carrier_name', 'perfcsa_account_number' ) as $key ) {
			$values[ $key ] = isset( $post[ $key ] ) && is_string( $post[ $key ] ) ? sanitize_text_field( $post[ $key ] ) : '';
		}
		return $values;
	}

	/**
	 * Load the script on the shortcode checkout only: nowhere else, and not on the block checkout.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) || has_block( 'woocommerce/checkout', get_queried_object_id() ) ) {
			return;
		}
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/classic-checkout.js', PERFCSA_FILE ), array( 'jquery' ), PERFCSA_VERSION, true );
	}

	/**
	 * Save the posted values when the order ships on our method. Anything typed for another method is dropped.
	 * The order is saved by WooCommerce after this hook.
	 *
	 * @param \WC_Order $order The order being created.
	 * @param mixed     $data  The posted checkout data.
	 */
	public static function save( \WC_Order $order, $data = array() ): void {
		unset( $data );
		if ( ! OrderMeta::uses_method( $order ) ) {
			return;
		}
		// WooCommerce has already verified its checkout nonce before this hook runs.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$result = AccountNumber::validate(
			array(
				'carrier'        => $_POST['perfcsa_carrier'] ?? '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- AccountNumber::validate() unslashes and cleans it.
				'carrier_name'   => $_POST['perfcsa_carrier_name'] ?? '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'account_number' => $_POST['perfcsa_account_number'] ?? '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( isset( $result['values'] ) ) {
			OrderMeta::apply( $order, $result['values'] );
		}
	}
}
