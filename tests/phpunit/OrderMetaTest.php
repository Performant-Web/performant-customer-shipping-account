<?php
/**
 * OrderMeta: keys, placement note and action (SPEC §8 F2, §6 Must never 3 and 6).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers the order meta and the placement note.
 */
class OrderMetaTest extends WP_UnitTestCase {

	private const VALUES = array(
		'carrier'        => 'ups',
		'carrier_name'   => 'UPS',
		'account_number' => 'A1-2345',
	);

	private const HPOS_OPTIONS = array(
		'woocommerce_custom_orders_table_enabled',
		'woocommerce_custom_orders_table_data_sync_enabled',
	);

	/**
	 * The HPOS option values before the test, restored in tear_down().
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
		// WooCommerce refuses to change the orders table while orders are unsynced, so delete them first.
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
	 * Data for the storage tests: HPOS on (custom order tables) and off (posts table).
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
	 * Switch WooCommerce's order storage without syncing the two tables.
	 *
	 * @param bool $on Whether HPOS is on.
	 */
	private function use_hpos( bool $on ): void {
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		update_option( 'woocommerce_custom_orders_table_enabled', $on ? 'yes' : 'no' );
	}

	/**
	 * Build a saved order with one shipping item.
	 *
	 * @param string $method_id The shipping method id.
	 */
	private function order( string $method_id = 'perfcsa_account' ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( $method_id );
		$order->add_item( $item );
		$order->save();
		return $order;
	}

	/**
	 * The private notes of an order.
	 *
	 * @param \WC_Order $order The order.
	 * @return string[]
	 */
	private function notes( \WC_Order $order ): array {
		return wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
	}

	/**
	 * Save and read back the keys with HPOS on and off.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_apply_save_and_read_back( bool $hpos ) {
		$this->use_hpos( $hpos );
		$this->assertSame( $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );

		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );
		$order->save();

		wp_cache_flush();
		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( 'ups', $fresh->get_meta( OrderMeta::CARRIER ) );
		$this->assertSame( 'UPS', $fresh->get_meta( OrderMeta::CARRIER_NAME ) );
		$this->assertSame( 'A1-2345', $fresh->get_meta( OrderMeta::ACCOUNT_NUMBER ) );
		$this->assertSame( self::VALUES, OrderMeta::get( $fresh ) );
	}

	/**
	 * The HPOS tables are real tables, not the temporary ones a test would make (MySQL can't join a temporary table to itself).
	 */
	public function test_hpos_tables_are_real_tables() {
		global $wpdb;
		$this->use_hpos( true );
		$table = $wpdb->prefix . 'wc_orders';
		// SHOW TABLES does not list temporary tables, so this fails if the table was made as one.
		$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Nothing is saved for an order without our method, with HPOS on and off.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_apply_does_nothing_for_another_method( bool $hpos ) {
		$this->use_hpos( $hpos );
		$this->assertSame( $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );

		$order = $this->order( 'flat_rate' );
		OrderMeta::apply( $order, self::VALUES );
		$order->save();

		wp_cache_flush();
		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( array(), OrderMeta::get( $fresh ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER ) );
	}

	/**
	 * The keys are removed, with HPOS on and off.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_clear_removes_the_keys( bool $hpos ) {
		$this->use_hpos( $hpos );
		$this->assertSame( $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );

		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );
		$order->save();
		OrderMeta::clear( $order );
		$order->save();

		wp_cache_flush();
		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( array(), OrderMeta::get( $fresh ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER_NAME ) );
	}

	public function test_placed_adds_one_note_without_the_number_and_fires_once() {
		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );
		$order->save();

		$fired = 0;
		$args  = null;
		add_action(
			'perfcsa_order_placed',
			function ( $o, $account ) use ( &$fired, &$args ) {
				++$fired;
				$args = $account;
			},
			10,
			2
		);

		OrderMeta::placed( $order );
		OrderMeta::placed( $order );

		$notes = $this->notes( $order );
		$this->assertSame( array( "Ships on the customer's carrier account (carrier: UPS)." ), $notes );
		$this->assertStringNotContainsString( 'A1-2345', $notes[0] );
		$this->assertSame( 1, $fired );
		$this->assertSame( self::VALUES, $args );
	}

	public function test_placed_ignores_an_order_without_our_meta() {
		$order = $this->order( 'flat_rate' );
		OrderMeta::placed( $order );
		$this->assertSame( array(), $this->notes( $order ) );
	}
}
