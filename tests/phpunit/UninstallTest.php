<?php
/**
 * Uninstall removes settings, zone methods and instance options, and keeps order data.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle::uninstall().
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Add a zone method row and its instance option.
	 *
	 * @param string $method_id Method id.
	 * @return int Instance id.
	 */
	private function add_method( string $method_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture.
		$wpdb->insert(
			$wpdb->prefix . 'woocommerce_shipping_zone_methods',
			array(
				'zone_id'      => 0,
				'method_id'    => $method_id,
				'method_order' => 1,
				'is_enabled'   => 1,
			)
		);
		$id = (int) $wpdb->insert_id;
		update_option( 'woocommerce_' . $method_id . '_' . $id . '_settings', array( 'x' => 1 ) );
		return $id;
	}

	/**
	 * Count our zone method rows.
	 */
	private function our_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id = %s", 'perfcsa_account' ) ); // phpcs:ignore WordPress.DB
	}

	public function test_removes_our_settings_and_methods_only() {
		update_option( Lifecycle::OPTION_CARRIERS, array( 'a' ) );
		update_option( Lifecycle::OPTION_DB_VERSION, 1 );
		$ours_a = $this->add_method( 'perfcsa_account' );
		$ours_b = $this->add_method( 'perfcsa_account' );
		$flat   = $this->add_method( 'flat_rate' );

		Lifecycle::uninstall();

		$this->assertFalse( get_option( Lifecycle::OPTION_CARRIERS ) );
		$this->assertFalse( get_option( Lifecycle::OPTION_DB_VERSION ) );
		$this->assertSame( 0, $this->our_rows() );
		$this->assertFalse( get_option( "woocommerce_perfcsa_account_{$ours_a}_settings" ) );
		$this->assertFalse( get_option( "woocommerce_perfcsa_account_{$ours_b}_settings" ) );
		$this->assertNotFalse( get_option( "woocommerce_flat_rate_{$flat}_settings" ) );
		global $wpdb;
		$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE instance_id = %d", $flat ) ) ); // phpcs:ignore WordPress.DB
	}

	public function test_order_data_is_kept() {
		$order = wc_create_order();
		$order->update_meta_data( Lifecycle::META_CARRIER, 'ups' );
		$order->update_meta_data( Lifecycle::META_CARRIER_NAME, 'UPS' );
		$order->update_meta_data( Lifecycle::META_ACCOUNT_NUMBER, 'A1234' );
		$order->save();

		Lifecycle::uninstall();

		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( 'ups', $fresh->get_meta( Lifecycle::META_CARRIER ) );
		$this->assertSame( 'UPS', $fresh->get_meta( Lifecycle::META_CARRIER_NAME ) );
		$this->assertSame( 'A1234', $fresh->get_meta( Lifecycle::META_ACCOUNT_NUMBER ) );
	}

	public function test_missing_zone_table_is_not_an_error() {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
		update_option( Lifecycle::OPTION_CARRIERS, array( 'a' ) );
		// DDL commits implicitly, so rename back in a finally block rather than rely on rollback.
		$wpdb->query( "ALTER TABLE {$table} RENAME TO {$table}_off" ); // phpcs:ignore WordPress.DB
		try {
			Lifecycle::uninstall();
			$this->assertFalse( get_option( Lifecycle::OPTION_CARRIERS ) );
			$this->assertSame( '', (string) $wpdb->last_error );
		} finally {
			$wpdb->query( "ALTER TABLE {$table}_off RENAME TO {$table}" ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Both sites of a network are cleaned.
	 */
	public function test_multisite_each_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_b = self::factory()->blog->create();
		$sites  = array( get_current_blog_id(), $site_b );
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			update_option( Lifecycle::OPTION_CARRIERS, array( 'a' ) );
			$this->add_method( 'perfcsa_account' );
			restore_current_blog();
		}
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			Lifecycle::uninstall();
			restore_current_blog();
		}
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->assertFalse( get_option( Lifecycle::OPTION_CARRIERS ) );
			$this->assertSame( 0, $this->our_rows() );
			restore_current_blog();
		}
	}

	/**
	 * Create orders carrying our keys, the block copy and other meta.
	 *
	 * @param int $count How many.
	 * @return int[] Order ids.
	 */
	private function orders_with_our_meta( int $count ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$order = wc_create_order();
			$order->update_meta_data( Lifecycle::META_CARRIER, 'ups' );
			$order->update_meta_data( Lifecycle::META_CARRIER_NAME, 'UPS' );
			$order->update_meta_data( Lifecycle::META_ACCOUNT_NUMBER, 'A1234' );
			$order->update_meta_data( Lifecycle::META_BLOCKS_PREFIX . 'carrier', 'ups' );
			$order->update_meta_data( '_other_plugin', 'keep' );
			$order->save();
			$ids[] = $order->get_id();
		}
		return $ids;
	}

	/**
	 * Count our meta rows in both meta tables.
	 */
	private function our_meta_rows(): int {
		global $wpdb;
		$like  = $wpdb->esc_like( Lifecycle::META_BLOCKS_PREFIX ) . '%';
		$total = 0;
		foreach ( array( $wpdb->postmeta, $wpdb->prefix . 'wc_orders_meta' ) as $table ) {
			$wpdb->suppress_errors( true );
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE meta_key LIKE %s OR meta_key LIKE %s", '\\_perfcsa\\_%', $like ) ); // phpcs:ignore WordPress.DB
			$wpdb->suppress_errors( false );
			$total += (int) $count; // A missing table (no HPOS) counts as none.
		}
		return $total;
	}

	public function test_box_ticked_removes_our_order_meta_in_batches() {
		$ids = $this->orders_with_our_meta( 450 );
		update_option( Lifecycle::OPTION_REMOVE_ORDER_DATA, 'yes', false );
		$this->assertGreaterThan( 0, $this->our_meta_rows() );
		$batches = 0;
		add_action(
			'perfcsa_uninstall_batch',
			static function () use ( &$batches ) {
				++$batches;
			}
		);

		Lifecycle::uninstall();

		$this->assertSame( 0, $this->our_meta_rows() );
		$this->assertSame( 3, $batches );
		$this->assertFalse( get_option( Lifecycle::OPTION_REMOVE_ORDER_DATA ) );
		$fresh = wc_get_order( $ids[0] );
		$this->assertSame( 'keep', $fresh->get_meta( '_other_plugin' ) );
		$this->assertSame( '', $fresh->get_meta( Lifecycle::META_ACCOUNT_NUMBER ) );
	}

	public function test_box_no_or_absent_keeps_order_meta() {
		$this->orders_with_our_meta( 2 );
		$before = $this->our_meta_rows();
		Lifecycle::uninstall();
		$this->assertSame( $before, $this->our_meta_rows() );
		update_option( Lifecycle::OPTION_REMOVE_ORDER_DATA, 'no', false );
		Lifecycle::uninstall();
		$this->assertSame( $before, $this->our_meta_rows() );
	}

	public function test_multisite_box_on_site_a_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_b = self::factory()->blog->create();
		$site_a = get_current_blog_id();
		$rows   = array();
		foreach ( array( $site_a, $site_b ) as $site ) {
			switch_to_blog( $site );
			add_post_meta( self::factory()->post->create(), Lifecycle::META_ACCOUNT_NUMBER, 'A1' );
			if ( $site === $site_a ) {
				update_option( Lifecycle::OPTION_REMOVE_ORDER_DATA, 'yes', false );
			}
			Lifecycle::uninstall();
			$rows[ $site ] = $this->our_meta_rows();
			restore_current_blog();
		}
		$this->assertSame( 0, $rows[ $site_a ] );
		$this->assertGreaterThan( 0, $rows[ $site_b ] );
	}
}
