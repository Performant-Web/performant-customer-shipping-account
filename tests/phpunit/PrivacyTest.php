<?php
/**
 * Privacy: the order exporter and eraser (SPEC §13).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers what WooCommerce's order exporter lists and what its eraser removes.
 */
class PrivacyTest extends WP_UnitTestCase {

	private const EMAIL = 'buyer@example.com';

	private const VALUES = array(
		'carrier'        => 'ups',
		'carrier_name'   => 'UPS',
		'account_number' => '123-ABC',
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
		wc_get_container()->get( DataSynchronizer::class )->create_database_tables();
		update_option( 'woocommerce_custom_orders_table_enabled', $on ? 'yes' : 'no' );
	}

	/**
	 * A saved order with one shipping item of our method, a billing email, and optionally our data.
	 *
	 * @param bool $with_account Whether the order carries the carrier account.
	 */
	private function order( bool $with_account = true ): \WC_Order {
		$order = new \WC_Order();
		$order->set_billing_email( self::EMAIL );
		$item = new \WC_Order_Item_Shipping();
		$item->set_method_id( 'perfcsa_account' );
		$order->add_item( $item );
		if ( $with_account ) {
			OrderMeta::apply( $order, self::VALUES );
		}
		$order->save();
		return $order;
	}

	/**
	 * The name and value pairs WooCommerce's order exporter lists for the buyer's email.
	 *
	 * @return array<string,string> Name => value.
	 */
	private function exported(): array {
		$response = \WC_Privacy_Exporters::order_data_exporter( self::EMAIL, 1 );
		$pairs    = array();
		foreach ( $response['data'] as $group ) {
			foreach ( $group['data'] as $pair ) {
				$pairs[ $pair['name'] ] = $pair['value'];
			}
		}
		return $pairs;
	}

	/**
	 * The export lists the carrier name and the account number, with HPOS on and off.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_export_lists_carrier_and_number( bool $hpos ) {
		$this->use_hpos( $hpos );
		$this->assertSame( $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );

		$this->order();
		wp_cache_flush();

		$pairs = $this->exported();
		$this->assertSame( 'UPS', $pairs['Shipping carrier'] ?? null );
		$this->assertSame( '123-ABC', $pairs['Carrier account number'] ?? null );
	}

	/**
	 * An order without our data adds nothing to the export, with HPOS on and off.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_export_ignores_an_order_without_our_data( bool $hpos ) {
		$this->use_hpos( $hpos );
		$this->assertSame( $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );

		$this->order( false );
		wp_cache_flush();

		$pairs = $this->exported();
		$this->assertArrayNotHasKey( 'Shipping carrier', $pairs );
		$this->assertArrayNotHasKey( 'Carrier account number', $pairs );
	}

	/**
	 * WooCommerce's eraser removes our keys and the Blocks copies, with HPOS on and off.
	 *
	 * @dataProvider hpos
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_eraser_removes_our_keys_and_blocks_copies( bool $hpos ) {
		$this->use_hpos( $hpos );
		$this->assertSame( $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );

		$order = $this->order();
		$order->update_meta_data( '_wc_other/performant-csa/carrier', 'ups' );
		$order->update_meta_data( '_wc_other/performant-csa/account-number', '123-ABC' );
		$order->save();

		\WC_Privacy_Erasers::remove_order_personal_data( $order );

		wp_cache_flush();
		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::CARRIER_NAME ) );
		$this->assertSame( '', $fresh->get_meta( OrderMeta::ACCOUNT_NUMBER ) );
		$this->assertSame( array(), $this->blocks_keys( $fresh ) );
	}

	/**
	 * The keys still stored under WooCommerce's `_wc_other/performant-csa/` prefix.
	 *
	 * @param \WC_Order $order The order.
	 * @return string[]
	 */
	private function blocks_keys( \WC_Order $order ): array {
		$keys = array();
		foreach ( $order->get_meta_data() as $meta ) {
			if ( str_starts_with( $meta->key, '_wc_other/performant-csa/' ) ) {
				$keys[] = $meta->key;
			}
		}
		return $keys;
	}
}
