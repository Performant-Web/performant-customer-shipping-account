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

if ( ! class_exists( 'WC_Order' ) ) {
	/**
	 * The parts of WooCommerce's order we use, so PHPStan can check OrderMeta. Never loaded at runtime.
	 */
	class WC_Order { // phpcs:ignore Generic.Files.OneObjectStructurePerFile,Universal.Files.SeparateFunctionsFromOO
		public function get_id(): int {
			return 0;
		}

		public function get_customer_id(): int {
			return 0;
		}

		/** @return array<int, WC_Order_Item_Shipping> */
		public function get_shipping_methods(): array {
			return array();
		}

		/**
		 * @param string $key   Key.
		 * @param bool   $single Single value.
		 * @return mixed
		 */
		public function get_meta( $key = '', $single = true ) {
			return '';
		}

		/**
		 * @param string $key   Key.
		 * @param mixed  $value Value.
		 */
		public function update_meta_data( $key, $value ): void {}

		/** @param string $key Key. */
		public function delete_meta_data( $key ): void {}

		public function save(): int {
			return 0;
		}

		/**
		 * @param string $note          Note.
		 * @param int    $is_customer   Customer note.
		 */
		public function add_order_note( $note, $is_customer = 0 ): int {
			return 0;
		}
	}

	/**
	 * A shipping line of an order. Never loaded at runtime.
	 */
	class WC_Order_Item_Shipping { // phpcs:ignore Generic.Files.OneObjectStructurePerFile,Universal.Files.SeparateFunctionsFromOO
		public function get_method_id(): string {
			return '';
		}

		public function get_instance_id(): int {
			return 0;
		}
	}

	/**
	 * @param mixed $order Order or id.
	 * @return WC_Order|false
	 */
	function wc_get_order( $order = false ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO
		return false;
	}
}

if ( ! function_exists( 'wc_get_template' ) ) {
	/**
	 * WooCommerce template loader, as we call it. Never loaded at runtime.
	 *
	 * @param string               $template_name Template.
	 * @param array<string,mixed>  $args          Variables for the template.
	 * @param string               $template_path Theme folder.
	 * @param string               $default_path  Plugin folder.
	 */
	function wc_get_template( $template_name, $args = array(), $template_path = '', $default_path = '' ): void {} // phpcs:ignore Universal.Files.SeparateFunctionsFromOO
}

if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
	/**
	 * Whether the page is a WooCommerce endpoint. Never loaded at runtime.
	 *
	 * @param string|false $endpoint Endpoint.
	 */
	function is_wc_endpoint_url( $endpoint = false ): bool { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO
		return false;
	}
}

if ( ! function_exists( 'wc_get_page_screen_id' ) ) {
	/**
	 * The screen id of a WooCommerce page, as we call it. Never loaded at runtime.
	 *
	 * @param string $page Page name.
	 */
	function wc_get_page_screen_id( $page ): string { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO
		return '';
	}
}
