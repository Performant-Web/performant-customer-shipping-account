<?php
/**
 * OrderScreen: the admin box and the staff edit (SPEC §8 F3, F4).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Performant\CustomerShippingAccount\Admin\OrderScreen;
use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers the box and the save, with HPOS on and off.
 */
class OrderScreenTest extends WP_UnitTestCase {

	private const HPOS_OPTIONS = array(
		'woocommerce_custom_orders_table_enabled',
		'woocommerce_custom_orders_table_data_sync_enabled',
	);

	/**
	 * HPOS options before the test.
	 *
	 * @var array<string,mixed>
	 */
	private array $hpos_before = array();

	public function set_up() {
		parent::set_up();
		foreach ( self::HPOS_OPTIONS as $option ) {
			$this->hpos_before[ $option ] = get_option( $option );
		}
	}

	public function tear_down() {
		$_POST = array();
		foreach ( wc_get_orders( array( 'limit' => -1 ) ) as $order ) {
			$order->delete( true );
		}
		foreach ( $this->hpos_before as $option => $value ) {
			if ( false === $value ) {
				delete_option( $option );
			} else {
				update_option( $option, $value );
			}
		}
		parent::tear_down();
	}

	/**
	 * HPOS on and off.
	 *
	 * @return array<string,array{bool}>
	 */
	public function hpos(): array {
		return array(
			'on'  => array( true ),
			'off' => array( false ),
		);
	}

	/**
	 * Switch order storage.
	 *
	 * @param bool $on Whether HPOS is on.
	 */
	private function use_hpos( bool $on ): void {
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		wc_get_container()->get( DataSynchronizer::class )->create_database_tables();
		update_option( 'woocommerce_custom_orders_table_enabled', $on ? 'yes' : 'no' );
	}

	/**
	 * A saved order with a shipping line and, for our method, UPS 123-ABC.
	 *
	 * @param string $method_id Shipping method id.
	 * @param string $number    The account number.
	 */
	private function order( string $method_id = 'perfcsa_account', string $number = '123-ABC' ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( $method_id );
		$order->add_item( $item );
		if ( 'perfcsa_account' === $method_id ) {
			OrderMeta::apply(
				$order,
				array(
					'carrier'        => 'ups',
					'carrier_name'   => 'UPS',
					'account_number' => $number,
				)
			);
		}
		$order->save();
		return $order;
	}

	/**
	 * Log in as a role and post the edit.
	 *
	 * @param \WC_Order            $order  The order.
	 * @param array<string,string> $fields Posted fields.
	 * @param string               $role   User role.
	 * @param bool                 $nonce  Whether to send a valid nonce.
	 */
	private function submit( \WC_Order $order, array $fields, string $role = 'shop_manager', bool $nonce = true ): void {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		if ( 'shop_manager' === $role ) {
			get_user_by( 'id', $user_id )->add_cap( 'edit_shop_orders' );
		}
		wp_set_current_user( $user_id );
		$_POST = $fields + array( OrderScreen::NONCE_FIELD => $nonce ? wp_create_nonce( OrderScreen::NONCE_ACTION ) : 'bad' );
		OrderScreen::save( $order->get_id(), wc_get_order( $order->get_id() ) );
	}

	/**
	 * Notes of an order.
	 *
	 * @param \WC_Order $order The order.
	 * @return string[]
	 */
	private function notes( \WC_Order $order ): array {
		return wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
	}

	/**
	 * Fresh copy of an order's number.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function number( \WC_Order $order ): string {
		wp_cache_flush();
		return (string) wc_get_order( $order->get_id() )->get_meta( OrderMeta::ACCOUNT_NUMBER );
	}

	/**
	 * The box is added for our order only, and shows the values escaped.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_box_added_and_escaped( bool $hpos ) {
		$this->use_hpos( $hpos );
		global $wp_meta_boxes; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$screen = wc_get_page_screen_id( 'shop-order' );

		$wp_meta_boxes = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		OrderScreen::add_box( $screen, $this->order( 'flat_rate' ) );
		$this->assertArrayNotHasKey( $screen, (array) $wp_meta_boxes );

		$ours = $this->order( 'perfcsa_account', '<b>1</b>' );
		OrderScreen::add_box( $screen, $ours );
		$this->assertArrayHasKey( 'perfcsa-order-screen', $wp_meta_boxes[ $screen ]['side']['default'] );

		ob_start();
		OrderScreen::render( $ours );
		$html = ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'selected=\'selected\'>UPS' ) );
		$this->assertStringContainsString( '&lt;b&gt;1&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>1</b>', $html );
	}

	/**
	 * Rendering the box runs no query.
	 */
	public function test_render_runs_no_query() {
		global $wpdb;
		$order = $this->order();
		ob_start();
		$before = $wpdb->num_queries;
		OrderScreen::render( $order );
		$after = $wpdb->num_queries;
		ob_end_clean();
		$this->assertSame( $before, $after );
	}

	/**
	 * A valid edit saves and adds one note without numbers; an unchanged save adds none.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_edit_saves_with_one_note( bool $hpos ) {
		$this->use_hpos( $hpos );
		$order  = $this->order();
		$fields = array(
			'perfcsa_carrier'        => 'ups',
			'perfcsa_carrier_name'   => '',
			'perfcsa_account_number' => '456-DEF',
		);
		$this->submit( $order, $fields );
		$this->assertSame( '456-DEF', $this->number( $order ) );
		$notes = $this->notes( $order );
		$this->assertSame( array( 'Customer shipping account changed.' ), $notes );

		$this->submit( $order, $fields );
		$this->assertCount( 1, $this->notes( $order ) );
	}

	/**
	 * No capability and a bad nonce both get 403 and change nothing.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_refused_with_403( bool $hpos ) {
		$this->use_hpos( $hpos );
		$order  = $this->order();
		$fields = array(
			'perfcsa_carrier'        => 'ups',
			'perfcsa_account_number' => '456-DEF',
		);
		foreach ( array( array( 'customer', true ), array( 'shop_manager', false ) ) as list( $role, $nonce ) ) {
			try {
				$this->submit( $order, $fields, $role, $nonce );
				$this->fail( 'Expected wp_die.' );
			} catch ( \WPDieException $e ) {
				$this->assertSame( 403, $e->getCode() );
			}
			$this->assertSame( '123-ABC', $this->number( $order ) );
		}
	}

	/**
	 * Bad input saves nothing; empty fields remove the keys.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_invalid_refused_and_empty_clears( bool $hpos ) {
		$this->use_hpos( $hpos );
		$order = $this->order();
		$this->submit(
			$order,
			array(
				'perfcsa_carrier'        => 'ups',
				'perfcsa_account_number' => str_repeat( '1', 41 ),
			)
		);
		$this->assertSame( '123-ABC', $this->number( $order ) );
		$this->submit(
			$order,
			array(
				'perfcsa_carrier'        => 'nope',
				'perfcsa_account_number' => '456',
			)
		);
		$this->assertSame( '123-ABC', $this->number( $order ) );
		$this->assertSame( array(), $this->notes( $order ) );

		$this->submit(
			$order,
			array(
				'perfcsa_carrier'        => '',
				'perfcsa_account_number' => '',
			)
		);
		wp_cache_flush();
		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER_NAME ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::ACCOUNT_NUMBER ) );
	}

	/**
	 * Our block fields are removed from WooCommerce's admin list, as WooCommerce builds it: keyed by the
	 * unprefixed field id, with the `_wc_other/` prefix only in the field's own `id` (CheckoutFieldsAdmin).
	 */
	public function test_block_fields_hidden() {
		$fields = array(
			'performant-csa/carrier'        => array( 'id' => '_wc_other/performant-csa/carrier' ),
			'performant-csa/carrier-other'  => array( 'id' => '_wc_other/performant-csa/carrier-other' ),
			'performant-csa/account-number' => array( 'id' => '_wc_other/performant-csa/account-number' ),
			'other-plugin/field'            => array( 'id' => '_wc_other/other-plugin/field' ),
		);
		$this->assertSame(
			array( 'other-plugin/field' => array( 'id' => '_wc_other/other-plugin/field' ) ),
			OrderScreen::hide_block_fields( $fields )
		);
	}
}
