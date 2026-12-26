<?php
/**
 * Activation, requirements check, schema version, storage registry, privacy-policy text.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Lifecycle (SPEC §9, §13, §14). Uninstall removes settings only; order data is a later milestone.
 */
final class Lifecycle {

	public const MIN_WOOCOMMERCE = '9.9.0';
	public const DB_VERSION      = 1;

	// What the plugin stores (SPEC §9 data table); uninstall reads these.
	public const OPTION_DB_VERSION       = 'perfcsa_db_version';
	public const OPTION_CARRIERS         = 'perfcsa_carriers';
	public const OPTION_INSTANCE_PATTERN = 'woocommerce_perfcsa_account_%d_settings';
	public const META_CARRIER            = '_perfcsa_carrier';
	public const META_CARRIER_NAME       = '_perfcsa_carrier_name';
	public const META_ACCOUNT_NUMBER     = '_perfcsa_account_number';
	public const META_BLOCKS_PREFIX      = '_wc_other/performant-csa/';

	/**
	 * Whether the WooCommerce version is new enough.
	 *
	 * @param string|null $wc_version WC_VERSION, or null when WooCommerce is not loaded.
	 */
	public static function woocommerce_ok( ?string $wc_version ): bool {
		return null !== $wc_version && version_compare( $wc_version, self::MIN_WOOCOMMERCE, '>=' );
	}

	/**
	 * Hook the admin-side lifecycle work.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
	}

	/**
	 * Activation: store the schema version, nothing else (SPEC §14).
	 */
	public static function activate(): void {
		update_option( self::OPTION_DB_VERSION, self::DB_VERSION, true );
	}

	/**
	 * Store the current schema version when it is missing or lower. No migration step in v0.1.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::OPTION_DB_VERSION, 0 ) < self::DB_VERSION ) {
			update_option( self::OPTION_DB_VERSION, self::DB_VERSION, true );
		}
	}

	/**
	 * Uninstall, for the current site: the carrier list, schema version and our zone methods (SPEC §14).
	 * Direct $wpdb because WooCommerce may be inactive when the plugin is deleted.
	 */
	public static function uninstall(): void {
		global $wpdb;
		delete_option( self::OPTION_CARRIERS );
		delete_option( self::OPTION_DB_VERSION );

		$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce may be inactive, and this is a one-off.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from the prefix.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT instance_id FROM {$table} WHERE method_id = %s", 'perfcsa_account' ) );
		foreach ( $ids as $instance_id ) {
			delete_option( sprintf( self::OPTION_INSTANCE_PATTERN, (int) $instance_id ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
		$wpdb->delete( $table, array( 'method_id' => 'perfcsa_account' ) );
	}

	/**
	 * Suggested privacy-policy text (SPEC §13).
	 */
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Performant Customer Shipping Account for WooCommerce',
			wp_kses_post(
				wpautop(
					__( 'When a customer chooses Ship on my carrier account at checkout, this store saves the carrier and the carrier account number they enter on the order. The store\'s staff see them on the order and in the store\'s new-order email, and the customer sees them on their own order pages. They are not sent to the carrier or anyone else. They are included when you export a customer\'s personal data and removed when an order\'s personal data is erased.', 'performant-customer-shipping-account' )
				)
			)
		);
	}

	/**
	 * Plugins-screen notice when WooCommerce is too old.
	 */
	public static function render_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-error" data-perfcsa-notice><p>%s</p></div>',
			esc_html__( 'Performant Customer Shipping Account needs WooCommerce 9.9 or later.', 'performant-customer-shipping-account' )
		);
	}
}
