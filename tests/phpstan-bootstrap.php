<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\CustomerShippingAccount
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-customer-shipping-account/performant-customer-shipping-account.php' );

if ( ! class_exists( 'WC_Shipping_Method' ) ) {
	/**
	 * The parts of WooCommerce's shipping method base class we use, so PHPStan can check our subclass.
	 * Never loaded at runtime: WooCommerce provides the real class.
	 */
	class WC_Shipping_Method { // phpcs:ignore Generic.Files.OneObjectStructurePerFile,Universal.Files.SeparateFunctionsFromOO
		/** @var string */
		public $id = '';
		/** @var int */
		public $instance_id = 0;
		/** @var string */
		public $method_title = '';
		/** @var string */
		public $method_description = '';
		/** @var string */
		public $title = '';
		/** @var string */
		public $tax_status = '';
		/** @var array<int, string> */
		public $supports = array();
		/** @var array<string, mixed> */
		public $instance_form_fields = array();

		public function init_instance_settings(): void {}

		/**
		 * @param string $key   Key.
		 * @param mixed  $empty Fallback.
		 * @return mixed
		 */
		public function get_option( $key, $empty = null ) {
			return $empty;
		}

		public function get_rate_id(): string {
			return '';
		}

		public function get_instance_option_key(): string {
			return '';
		}

		/** @param array<string, mixed> $args Rate. */
		public function add_rate( $args = array() ): void {}

		public function process_admin_options(): bool {
			return true;
		}
	}
}
