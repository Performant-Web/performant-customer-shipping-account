<?php
/**
 * The write and query budgets of SPEC §10: placing an order with the method, and the block checkout.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use Performant\CustomerShippingAccount\Checkout\BlockCheckout;
use Performant\CustomerShippingAccount\Carriers;
use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Counts the statements the plugin runs, through WordPress's `query` filter, which sees every statement
 * before it is sent (so it works with SAVEQUERIES off).
 */
class BudgetTest extends WP_UnitTestCase {

	private const VALUES = array(
		'carrier'        => 'ups',
		'carrier_name'   => 'UPS',
		'account_number' => 'A1-2345',
	);

	/**
	 * Statements seen by the `query` filter while recording.
	 *
	 * @var string[]
	 */
	private array $statements = array();

	/**
	 * Start recording every statement the database runs.
	 */
	private function record(): void {
		$this->statements = array();
		add_filter( 'query', array( $this, 'collect' ) );
	}

	/**
	 * Stop recording and return what was seen.
	 *
	 * @return string[]
	 */
	private function stop(): array {
		remove_filter( 'query', array( $this, 'collect' ) );
		return $this->statements;
	}

	/**
	 * The `query` filter callback: keep the statement, pass it through unchanged.
	 *
	 * @param string $query The SQL.
	 * @return string
	 */
	public function collect( $query ) {
		$this->statements[] = (string) $query;
		return $query;
	}

	/**
	 * The statements that change rows, without the comment_count update WordPress makes when any comment is
	 * inserted: that bookkeeping comes with the note, it is not a write of ours.
	 *
	 * @param string[] $statements The statements.
	 * @return string[]
	 */
	private function writes( array $statements ): array {
		return array_values(
			array_filter(
				$statements,
				static fn( $sql ) => 1 === preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql )
					&& 1 !== preg_match( '/^\s*UPDATE\s+`?\w*posts`?\s+SET\s+`?comment_count`?\s*=/i', $sql )
			)
		);
	}

	/**
	 * Build an order with one shipping line and the given method, not yet saved.
	 *
	 * @param string $method_id The shipping method id.
	 */
	private function order( string $method_id = 'perfcsa_account' ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( $method_id );
		$item->set_instance_id( 7 );
		$order->add_item( $item );
		return $order;
	}

	/**
	 * Placing an order with the method: the plugin's writes are the order's meta (in the save) and one note.
	 */
	public function test_placement_writes_one_note_beyond_the_meta_save() {
		global $wpdb;
		$order = $this->order();
		OrderMeta::apply( $order, self::VALUES );

		$before = $wpdb->num_queries;
		$this->record();
		$order->save();
		$save = $this->writes( $this->stop() );
		$this->assertNotEmpty( $save, 'The order save must write its meta.' );

		$this->record();
		OrderMeta::placed( $order );
		$all    = $this->stop();
		$placed = $this->writes( $all );
		$this->assertCount( 1, $placed, 'placed() writes exactly one row: the note.' );
		$this->assertStringContainsString( 'INSERT', $placed[0] );
		$this->assertStringContainsString( $wpdb->comments, $placed[0] );
		// The note's own reads and bookkeeping touch only comments and posts; a read of options or meta is ours.
		$elsewhere = array_filter( $all, static fn( $sql ) => 1 !== preg_match( '/`?\w*(comments|posts)`?/i', $sql ) );
		$this->assertSame( array(), array_values( $elsewhere ), 'placed() reads or writes a table other than comments and posts.' );
		$this->assertGreaterThan( $before, $wpdb->num_queries );
	}

	/**
	 * Applying the values to an order runs no query: they are set in memory and saved with the order.
	 */
	public function test_apply_runs_no_query() {
		global $wpdb;
		$order  = $this->order();
		$before = $wpdb->num_queries;
		OrderMeta::apply( $order, self::VALUES );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * The whole placement, with our hook and without it: the difference is the one note, nothing more.
	 * Measured on the checkout action itself, so WooCommerce's own writes cancel out.
	 */
	public function test_our_placement_hook_adds_one_note_and_nothing_else() {
		$with_hook = $this->order();
		OrderMeta::apply( $with_hook, self::VALUES );
		$with_hook->save();

		$without_hook = $this->order();
		OrderMeta::apply( $without_hook, self::VALUES );
		$without_hook->save();

		$this->record();
		do_action( 'woocommerce_checkout_order_processed', $with_hook->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$with = $this->writes( $this->stop() );

		remove_action( 'woocommerce_checkout_order_processed', array( OrderMeta::class, 'placed_by_id' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$this->record();
		do_action( 'woocommerce_checkout_order_processed', $without_hook->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$without = $this->writes( $this->stop() );
		add_action( 'woocommerce_checkout_order_processed', array( OrderMeta::class, 'placed_by_id' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.

		$extra = array_values( array_diff( $with, $without ) );
		$this->assertCount( 1, $extra, 'Our hook adds exactly one write.' );
		$this->assertStringContainsString( 'INSERT', $extra[0] );
		$this->assertStringContainsString( 'comments', $extra[0] );
	}

	/**
	 * An order without our method: the hook writes nothing at all.
	 */
	public function test_order_without_our_method_gets_no_writes_from_us() {
		$flat = $this->order( 'flat_rate' );
		OrderMeta::apply( $flat, self::VALUES );
		$flat->save();

		$this->record();
		do_action( 'woocommerce_checkout_order_processed', $flat->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$this->assertSame( array(), $this->writes( $this->stop() ) );
	}

	/**
	 * The block checkout page enqueues no script or style of ours (SPEC §10).
	 */
	public function test_block_checkout_enqueues_nothing_of_ours() {
		$block = '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout -->';
		$page  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $block,
			)
		);
		update_option( 'woocommerce_checkout_page_id', $page );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each test with empty queues.
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start each test with empty queues.

		$this->go_to( get_permalink( $page ) );
		do_blocks( $block );
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.

		$ours = array_filter(
			array_merge( wp_scripts()->queue, wp_styles()->queue ),
			static fn( $handle ) => 0 === strpos( (string) $handle, 'perfcsa' )
		);
		$this->assertSame( array(), array_values( $ours ) );
	}

	/**
	 * Remove our three fields, so registering them again is not a duplicate-field notice.
	 */
	private function deregister_our_fields(): void {
		$fields = Package::container()->get( CheckoutFields::class );
		foreach ( array( BlockCheckout::CARRIER, BlockCheckout::CARRIER_OTHER, BlockCheckout::ACCOUNT_NUMBER ) as $id ) {
			$fields->deregister_checkout_field( $id );
		}
	}

	/**
	 * Registering our fields reads the carrier list from the autoloaded options, so it runs no query.
	 */
	public function test_field_registration_runs_no_query_when_the_list_is_autoloaded() {
		global $wpdb;
		update_option( Carriers::OPTION, Carriers::defaults() );
		wp_load_alloptions();
		$this->deregister_our_fields();

		$before = $wpdb->num_queries;
		BlockCheckout::register_fields();
		$this->assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * With no saved list, the option is not read at all (Carriers::stored() checks the autoloaded set first).
	 */
	public function test_field_registration_runs_no_query_when_the_list_is_absent() {
		global $wpdb;
		delete_option( Carriers::OPTION );
		wp_load_alloptions();
		$this->deregister_our_fields();

		$before = $wpdb->num_queries;
		BlockCheckout::register_fields();
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
