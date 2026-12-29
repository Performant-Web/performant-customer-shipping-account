<?php
/**
 * The "Customer shipping account" box on the admin order screen and the staff edit (SPEC §8 F3, F4, §9).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Admin;

use Performant\CustomerShippingAccount\AccountNumber;
use Performant\CustomerShippingAccount\Carriers;
use Performant\CustomerShippingAccount\Checkout\BlockCheckout;
use Performant\CustomerShippingAccount\OrderMeta;

/**
 * Shows the box for an order that uses the method (or already holds our keys) and saves staff edits.
 * Works with HPOS and the posts table: both fire the same two hooks. Reads only the loaded order: no query.
 */
final class OrderScreen {

	public const NONCE_ACTION = 'perfcsa_order_screen';
	public const NONCE_FIELD  = 'perfcsa_order_screen_nonce';

	private const FIELDS = array( 'perfcsa_carrier', 'perfcsa_carrier_name', 'perfcsa_account_number' );

	/**
	 * Hook the box, the save and WooCommerce's own copy of our fields.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 20, 2 );
		// After WooCommerce adds the block fields (priority 10), so the box is the only place they show.
		add_filter( 'woocommerce_admin_shipping_fields', array( self::class, 'hide_block_fields' ), 20 );
	}

	/**
	 * Add the box on the order screen when it applies.
	 *
	 * @param mixed $screen The screen id or post type.
	 * @param mixed $subject The order or post being edited.
	 */
	public static function add_box( $screen = '', $subject = null ): void {
		unset( $screen );
		$order = self::order_from( $subject );
		if ( ! $order || ! self::applies( $order ) ) {
			return;
		}
		add_meta_box(
			'perfcsa-order-screen',
			__( 'Customer shipping account', 'performant-customer-shipping-account' ),
			array( self::class, 'render' ),
			wc_get_page_screen_id( 'shop-order' ),
			'side',
			'default'
		);
	}

	/**
	 * Print the box.
	 *
	 * @param mixed $subject The order or post being edited.
	 */
	public static function render( $subject ): void {
		$order = self::order_from( $subject );
		if ( ! $order ) {
			return;
		}
		$stored  = OrderMeta::get( $order );
		$current = (string) ( $stored['carrier'] ?? '' );
		$options = Carriers::enabled();
		if ( '' !== $current && Carriers::OTHER !== $current && ! isset( $options[ $current ] ) ) {
			// Unticked since the order was placed: show what was stored.
			$options[ $current ] = '' !== (string) ( $stored['carrier_name'] ?? '' ) ? $stored['carrier_name'] : $current;
		}
		$options[ Carriers::OTHER ] = __( 'Other', 'performant-customer-shipping-account' );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<p><label for="perfcsa_carrier"><strong>' . esc_html__( 'Carrier', 'performant-customer-shipping-account' ) . '</strong></label><br>';
		echo '<select name="perfcsa_carrier" id="perfcsa_carrier" class="widefat"><option value="">' . esc_html__( 'Choose a carrier', 'performant-customer-shipping-account' ) . '</option>';
		foreach ( $options as $key => $name ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $current, (string) $key, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></p>';
		self::text_field( 'perfcsa_carrier_name', __( 'Carrier name', 'performant-customer-shipping-account' ), (string) ( $stored['carrier_name'] ?? '' ), Carriers::MAX_NAME_LENGTH );
		self::text_field( 'perfcsa_account_number', __( 'Carrier account number', 'performant-customer-shipping-account' ), (string) ( $stored['account_number'] ?? '' ), 40 );
	}

	/**
	 * Save the edit: nonce and capability first, then F2's rules, then the order, the note and WooCommerce's copy.
	 *
	 * @param mixed $order_id The order id.
	 * @param mixed $subject   The order, when WooCommerce passes it.
	 */
	public static function save( $order_id, $subject = null ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified below, once we know the box was on the page.
		$posted = isset( $_POST[ self::NONCE_FIELD ] ) || isset( $_POST['perfcsa_carrier'] ) || isset( $_POST['perfcsa_account_number'] );
		if ( ! $posted ) {
			return; // The box was not on the page (for example an order that had no such line when it loaded).
		}
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) && is_string( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$allowed = current_user_can( 'edit_shop_orders' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
		if ( ! $allowed || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this order.', 'performant-customer-shipping-account' ), '', array( 'response' => 403 ) );
		}

		$order = $subject instanceof \WC_Order ? $subject : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! self::applies( $order ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$input = array();
		foreach ( self::FIELDS as $field ) {
			$input[ substr( $field, 8 ) ] = $_POST[ $field ] ?? '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		self::apply_input( $order, $input );
	}

	/**
	 * Take our three fields off WooCommerce's own block-field list on this screen.
	 *
	 * WooCommerce keys these entries by the unprefixed field id and puts the `_wc_other/` prefix only in each
	 * entry's `id`, so both forms are matched.
	 *
	 * @param mixed $fields The admin shipping fields.
	 * @return mixed
	 */
	public static function hide_block_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		$ours   = array( BlockCheckout::CARRIER, BlockCheckout::CARRIER_OTHER, BlockCheckout::ACCOUNT_NUMBER );
		$stored = array_map( static fn( string $id ): string => BlockCheckout::STORED . $id, $ours );
		foreach ( $fields as $key => $field ) {
			$stored_id = is_array( $field ) ? (string) ( $field['id'] ?? '' ) : '';
			if ( in_array( $key, $ours, true ) || in_array( $stored_id, $stored, true ) ) {
				unset( $fields[ $key ] );
			}
		}
		return $fields;
	}

	/**
	 * Validate, store and note the edit.
	 *
	 * @param \WC_Order           $order The order.
	 * @param array<string,mixed> $input The posted carrier, carrier_name and account_number.
	 */
	private static function apply_input( \WC_Order $order, array $input ): void {
		$before = OrderMeta::get( $order );
		$empty  = '' === trim( (string) $input['carrier'] ) && '' === trim( (string) $input['account_number'] );
		if ( $empty ) {
			OrderMeta::clear( $order );
			self::mirror( $order, null );
			self::finish( $order, ! empty( $before ) );
			return;
		}

		$kept = (string) ( $before['carrier'] ?? '' );
		if ( '' !== $kept && $input['carrier'] === $kept && ! isset( Carriers::enabled()[ $kept ] ) && Carriers::OTHER !== $kept ) {
			// A carrier no longer on the list stays as it was (SPEC F5); only the number is checked.
			$as_other = array(
				'carrier'      => Carriers::OTHER,
				'carrier_name' => $before['carrier_name'],
			);
			$result   = AccountNumber::validate( array_merge( $input, $as_other ) );
			if ( isset( $result['values'] ) ) {
				$result['values']['carrier'] = $kept;
			}
		} else {
			$result = AccountNumber::validate( $input );
		}

		if ( ! isset( $result['values'] ) ) {
			foreach ( $result['errors'] as $message ) {
				if ( class_exists( '\WC_Admin_Meta_Boxes' ) ) {
					\WC_Admin_Meta_Boxes::add_error( $message );
				}
			}
			return;
		}
		OrderMeta::apply( $order, $result['values'] );
		self::mirror( $order, $result['values'] );
		self::finish( $order, $result['values'] !== $before );
	}

	/**
	 * Save the order, with the private note when something changed.
	 *
	 * @param \WC_Order $order   The order.
	 * @param bool      $changed Whether a value changed.
	 */
	private static function finish( \WC_Order $order, bool $changed ): void {
		if ( ! $changed ) {
			return;
		}
		$order->save();
		// The note never holds the number (SPEC F4).
		$order->add_order_note( __( 'Customer shipping account changed.', 'performant-customer-shipping-account' ), 0 );
	}

	/**
	 * Keep WooCommerce's copy of the block fields in step, only when the order already has one.
	 *
	 * @param \WC_Order                 $order  The order.
	 * @param array<string,string>|null $values The new values, or null to remove.
	 */
	private static function mirror( \WC_Order $order, ?array $values ): void {
		$map = array(
			BlockCheckout::CARRIER        => 'carrier',
			BlockCheckout::CARRIER_OTHER  => 'carrier_name',
			BlockCheckout::ACCOUNT_NUMBER => 'account_number',
		);
		$has = false;
		foreach ( array_keys( $map ) as $id ) {
			$has = $has || '' !== (string) $order->get_meta( BlockCheckout::STORED . $id );
		}
		if ( ! $has ) {
			return;
		}
		foreach ( $map as $id => $key ) {
			if ( null === $values ) {
				$order->delete_meta_data( BlockCheckout::STORED . $id );
			} else {
				$order->update_meta_data( BlockCheckout::STORED . $id, $values[ $key ] );
			}
		}
	}

	/**
	 * Whether the box belongs on this order.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function applies( \WC_Order $order ): bool {
		return OrderMeta::uses_method( $order ) || ! empty( OrderMeta::get( $order ) );
	}

	/**
	 * The order behind what the meta box hook passes.
	 *
	 * @param mixed $subject An order, a post or nothing.
	 */
	private static function order_from( $subject ): ?\WC_Order {
		if ( $subject instanceof \WC_Order ) {
			return $subject;
		}
		if ( $subject instanceof \WP_Post ) {
			$order = wc_get_order( $subject->ID );
			return $order instanceof \WC_Order ? $order : null;
		}
		return null;
	}

	/**
	 * One labelled text input.
	 *
	 * @param string $name  Field name and id.
	 * @param string $label Label.
	 * @param string $value Current value.
	 * @param int    $max   Maximum length.
	 */
	private static function text_field( string $name, string $label, string $value, int $max ): void {
		echo '<p><label for="' . esc_attr( $name ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
		echo '<input type="text" class="widefat" name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '" maxlength="' . esc_attr( (string) $max ) . '" value="' . esc_attr( $value ) . '"></p>';
	}
}
