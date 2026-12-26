<?php
/**
 * Display: the line on the order details and in the New order email (SPEC §8 F3, §6 Must never 3).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers where the line appears and where it must not.
 */
class DisplayTest extends WP_UnitTestCase {

	private const LINE = "Ship on customer's account: UPS, account 123-ABC";

	/**
	 * A saved order, with our meta when $number is not empty.
	 *
	 * @param string $number The account number, or '' for none.
	 * @param bool   $block  Also store WooCommerce's own copies, as a block checkout order has.
	 */
	private function order( string $number = '123-ABC', bool $block = false ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( 'perfcsa_account' );
		$order->add_item( $item );
		if ( '' !== $number ) {
			$order->update_meta_data( OrderMeta::CARRIER, 'ups' );
			$order->update_meta_data( OrderMeta::CARRIER_NAME, 'UPS' );
			$order->update_meta_data( OrderMeta::ACCOUNT_NUMBER, $number );
			if ( $block ) {
				$order->update_meta_data( '_wc_other/performant-csa/carrier', 'ups' );
				$order->update_meta_data( '_wc_other/performant-csa/account-number', $number );
			}
		}
		$order->save();
		return $order;
	}

	/**
	 * The content of one WooCommerce email for an order.
	 *
	 * @param string    $id    The email id, such as new_order.
	 * @param \WC_Order $order The order.
	 * @param bool      $plain Plain text instead of HTML.
	 */
	private function email( string $id, \WC_Order $order, bool $plain = false ): string {
		$emails = \WC()->mailer()->get_emails();
		foreach ( $emails as $email ) {
			if ( $email->id === $id ) {
				$email->object = $order;
				return $plain ? $email->get_content_plain() : $email->get_content_html();
			}
		}
		$this->fail( 'No email ' . $id );
	}

	/**
	 * Everything printed for the order details of an order.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function details( \WC_Order $order ): string {
		ob_start();
		do_action( 'woocommerce_order_details_after_customer_details', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		do_action( 'woocommerce_order_details_after_order_table', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		return (string) ob_get_clean();
	}

	public function test_new_order_email_has_the_line_once() {
		$order = $this->order();
		$this->assertSame( 1, substr_count( $this->email( 'new_order', $order ), self::LINE ) );
		$this->assertSame( 1, substr_count( $this->email( 'new_order', $order, true ), self::LINE ) );
	}

	public function test_customer_emails_have_neither_line_nor_number() {
		$order = $this->order( '123-ABC', true );
		foreach ( array( 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order', 'customer_invoice' ) as $id ) {
			foreach ( array( false, true ) as $plain ) {
				$out = $this->email( $id, $order, $plain );
				$this->assertStringNotContainsString( '123-ABC', $out, $id );
				$this->assertStringNotContainsString( "Ship on customer's account", $out, $id );
			}
		}
	}

	public function test_order_details_print_the_line_once() {
		$out = $this->details( $this->order() );
		$this->assertSame( 1, substr_count( $out, self::LINE ) );
	}

	public function test_the_number_is_escaped() {
		$order = $this->order( '<b>1</b>' );
		$out   = $this->details( $order );
		$this->assertStringNotContainsString( '<b>1</b>', $out );
		$this->assertStringContainsString( '&lt;b&gt;1&lt;/b&gt;', $out );
	}

	public function test_an_order_without_our_meta_prints_nothing() {
		$order = $this->order( '' );
		$this->assertSame( '', trim( $this->details( $order ) ) );
		$this->assertStringNotContainsString( "Ship on customer's account", $this->email( 'new_order', $order ) );
		$this->assertStringNotContainsString( "Ship on customer's account", $this->email( 'new_order', $order, true ) );
	}

	public function test_notes_never_hold_the_number() {
		$order = $this->order();
		OrderMeta::placed( $order );
		$notes = wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
		$this->assertStringNotContainsString( '123-ABC', implode( ' ', $notes ) );
	}

	public function test_a_block_order_shows_the_line_once_in_details_and_email() {
		$order = $this->order( '123-ABC', true );
		$this->assertSame( 1, substr_count( $this->details( $order ), '123-ABC' ) );
		$this->assertSame( 1, substr_count( $this->email( 'new_order', $order ), '123-ABC' ) );
		$this->assertSame( 1, substr_count( $this->email( 'new_order', $order, true ), '123-ABC' ) );
	}

	public function test_a_full_refund_keeps_the_account_and_prints_the_line_once() {
		$order = $this->order();
		$order->set_status( 'processing' );
		$order->save();
		wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => 0,
				'line_items' => array(),
			)
		);
		$order->set_status( 'refunded' );
		$order->save();

		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( '123-ABC', perfcsa_get_shipping_account( $fresh )['account_number'] );
		$this->assertSame( 1, substr_count( $this->details( $fresh ), self::LINE ) );
	}

	public function test_deleting_the_buyer_keeps_the_account_and_the_new_order_email() {
		$user  = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order = $this->order();
		$order->set_customer_id( $user );
		$order->save();

		wp_delete_user( $user );

		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( '123-ABC', perfcsa_get_shipping_account( $fresh )['account_number'] );
		$this->assertSame( 1, substr_count( $this->email( 'new_order', $fresh ), self::LINE ) );
	}

	public function test_a_theme_template_replaces_ours_on_the_order_details() {
		register_theme_directory( __DIR__ . '/fixtures' );
		delete_site_transient( 'theme_roots' );
		wp_clean_themes_cache();
		switch_theme( 'theme-override' );
		try {
			$out = $this->details( $this->order() );
			$this->assertSame( 1, substr_count( $out, 'THEMED LINE 123-ABC' ) );
			$this->assertStringNotContainsString( self::LINE, $out );
		} finally {
			switch_theme( WP_DEFAULT_THEME );
		}
	}
}
