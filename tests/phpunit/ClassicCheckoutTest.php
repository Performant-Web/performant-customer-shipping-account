<?php
/**
 * ClassicCheckout: the fields, the script and saving (SPEC §8 F2, §9, §10).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\Checkout\ClassicCheckout;
use Performant\CustomerShippingAccount\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers the shortcode checkout component.
 */
class ClassicCheckoutTest extends WP_UnitTestCase {

	/**
	 * A theme override written by a test, removed in tear_down().
	 *
	 * @var string
	 */
	private string $override = '';

	/**
	 * Pretend the cart ships and the package holds rates.
	 *
	 * @param string[] $rate_ids Rate ids in the package.
	 */
	private function package_with( array $rate_ids ): void {
		wc_load_cart();
		// WooCommerce says nothing ships until some zone has an enabled method.
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'Everywhere' );
		$zone->save();
		$zone->add_shipping_method( 'flat_rate' );
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->set_status( 'publish' );
		$product->save();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id() );
		$rates                     = array_fill_keys( $rate_ids, new \stdClass() );
		WC()->shipping()->packages = array( array( 'rates' => $rates ) );
	}

	/**
	 * Reset globals.
	 */
	public function tear_down() {
		if ( $this->override && file_exists( $this->override ) ) {
			wp_delete_file( $this->override );
		}
		WC()->shipping()->packages = array();
		$_POST                     = array();
		parent::tear_down();
	}

	public function test_allowed_customer_gets_fields_in_list_order_with_other() {
		update_option(
			'perfcsa_carriers',
			array(
				array(
					'key'     => 'ups',
					'name'    => 'UPS',
					'enabled' => true,
				),
				array(
					'key'     => 'fedex',
					'name'    => 'FedEx',
					'enabled' => false,
				),
				array(
					'key'     => 'dhl',
					'name'    => 'DHL Express',
					'enabled' => true,
				),
			)
		);
		$this->package_with( array( 'flat_rate:1', 'perfcsa_account:7' ) );
		$html = ClassicCheckout::block();

		foreach ( array( 'Carrier', 'Carrier name', 'Carrier account number', 'Only if you ship on your own carrier account' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		$this->assertStringContainsString( 'name="perfcsa_carrier"', $html );
		$this->assertStringContainsString( 'name="perfcsa_carrier_name"', $html );
		$this->assertStringContainsString( 'name="perfcsa_account_number"', $html );
		$this->assertStringContainsString( 'class="required"', $html );
		$this->assertStringNotContainsString( 'FedEx', $html );
		$this->assertLessThan( strpos( $html, 'DHL Express' ), strpos( $html, '>UPS<' ) );
		$this->assertLessThan( strpos( $html, '>Other<' ), strpos( $html, 'DHL Express' ) );
		$this->assertStringContainsString( 'value="other"', $html );
	}

	public function test_block_is_empty_without_our_rate() {
		$this->package_with( array( 'flat_rate:1' ) );
		$this->assertSame( '<div class="perfcsa-fields"></div>', ClassicCheckout::block() );
		$this->assertSame( array( 'div.perfcsa-fields' => '<div class="perfcsa-fields"></div>' ), ClassicCheckout::add_fragment( array() ) );
	}

	public function test_theme_override_is_used() {
		$this->override = wp_tempnam( 'perfcsa-override' );
		file_put_contents( $this->override, '<p>Themed fields</p>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$asked = '';
		add_filter(
			'woocommerce_locate_template',
			function ( $template, $name, $path ) use ( &$asked ) {
				$asked = $path . $name;
				return 'checkout/account-fields.php' === $name ? $this->override : $template;
			},
			10,
			3
		);
		$this->package_with( array( 'perfcsa_account:7' ) );
		$this->assertStringContainsString( 'Themed fields', ClassicCheckout::block() );
		$this->assertSame( 'performant-customer-shipping-account/checkout/account-fields.php', $asked );
	}

	public function test_script_is_small() {
		$this->assertLessThan( 2048, filesize( PERFCSA_DIR . '/assets/classic-checkout.js' ) );
	}

	/**
	 * Visit a page of the given content and say whether the script is enqueued.
	 *
	 * @param string $option  The WooCommerce page option that names it.
	 * @param string $content Its content.
	 */
	private function script_on( string $option, string $content ): bool {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $content,
			)
		);
		update_option( $option, $page );
		wp_dequeue_script( ClassicCheckout::SCRIPT );
		$this->go_to( get_permalink( $page ) );
		ClassicCheckout::enqueue();
		return wp_script_is( ClassicCheckout::SCRIPT, 'enqueued' );
	}

	public function test_script_on_the_shortcode_checkout() {
		$this->assertTrue( $this->script_on( 'woocommerce_checkout_page_id', '[woocommerce_checkout]' ) );
	}

	public function test_no_script_on_the_block_checkout() {
		$block = '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout -->';
		$this->assertFalse( $this->script_on( 'woocommerce_checkout_page_id', $block ) );
	}

	/**
	 * Own process: once any test has run WooCommerce's checkout code, it defines WOOCOMMERCE_CHECKOUT for good.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_no_script_on_the_cart_or_shop() {
		$this->assertFalse( $this->script_on( 'woocommerce_cart_page_id', '[woocommerce_cart]' ) );
		$this->assertFalse( $this->script_on( 'woocommerce_shop_page_id', 'Shop' ) );
	}

	/**
	 * An order with one shipping line.
	 *
	 * @param string $method Method id.
	 */
	private function order_with( string $method ): \WC_Order {
		$order = new \WC_Order();
		$item  = new \WC_Order_Item_Shipping();
		$item->set_method_id( $method );
		$item->set_instance_id( 7 );
		$order->add_item( $item );
		return $order;
	}

	public function test_saves_for_our_method_only() {
		$_POST = array(
			'perfcsa_carrier'        => 'other',
			'perfcsa_carrier_name'   => 'Acme',
			'perfcsa_account_number' => 'A1-2345',
		);
		$ours  = $this->order_with( 'perfcsa_account' );
		ClassicCheckout::save( $ours, array() );
		$this->assertSame( 'other', $ours->get_meta( OrderMeta::CARRIER ) );
		$this->assertSame( 'Acme', $ours->get_meta( OrderMeta::CARRIER_NAME ) );
		$this->assertSame( 'A1-2345', $ours->get_meta( OrderMeta::ACCOUNT_NUMBER ) );

		$flat = $this->order_with( 'flat_rate' );
		ClassicCheckout::save( $flat, array() );
		$this->assertSame( '', $flat->get_meta( OrderMeta::CARRIER ) );
		$this->assertSame( '', $flat->get_meta( OrderMeta::CARRIER_NAME ) );
		$this->assertSame( '', $flat->get_meta( OrderMeta::ACCOUNT_NUMBER ) );
	}

	/**
	 * The first render of the fields adds no query beyond WordPress's own option loads (SPEC §10). Every page
	 * has already loaded the autoloaded options before the checkout renders, and the carrier list is one of them,
	 * so the first call is the one measured, not a second call to itself.
	 */
	public function test_rendering_adds_no_queries() {
		global $wpdb;
		update_option(
			'perfcsa_carriers',
			array(
				array(
					'key'     => 'ups',
					'name'    => 'UPS',
					'enabled' => true,
				),
			)
		);
		wp_load_alloptions();
		$this->package_with( array( 'perfcsa_account:7' ) );
		$before = $wpdb->num_queries;
		$html   = ClassicCheckout::block();
		$this->assertStringContainsString( 'name="perfcsa_carrier"', $html );
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
