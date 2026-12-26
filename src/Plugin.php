<?php
/**
 * Plugin entry point.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		self::load( defined( 'WC_VERSION' ) ? WC_VERSION : null );
	}

	/**
	 * Wire the components for the WooCommerce version given. Split from boot() so tests can pass a version.
	 *
	 * @param string|null $woocommerce_version The active WooCommerce version, or null when it is absent.
	 */
	public static function load( ?string $woocommerce_version ): void {
		// Below the minimum WooCommerce the plugin does not load: no method, field or display (SPEC §9).
		if ( ! Lifecycle::woocommerce_ok( $woocommerce_version ) ) {
			add_action( 'admin_notices', array( Lifecycle::class, 'render_notice' ) );
			return;
		}

		Lifecycle::register();

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		add_filter( 'woocommerce_shipping_methods', array( ShippingMethod::class, 'register' ) );

		OrderMeta::register();
		Checkout\ClassicCheckout::register();
		Checkout\BlockCheckout::register();
		ServerCheck::register();
		Display::register();
		Privacy::register();

		if ( is_admin() ) {
			Admin\CarrierSettings::register();
			Admin\OrderScreen::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfcsa_loaded' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFCSA_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFCSA_FILE, true );
		}
	}
}
