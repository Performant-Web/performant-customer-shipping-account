<?php
/**
 * Activation, requirements check, schema version, storage registry, privacy-policy text.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Lifecycle (SPEC §9, §13, §14). Uninstall removes settings, and order data only when the owner ticked the box.
 */
final class Lifecycle {

	public const MIN_WOOCOMMERCE = '9.9.0';
	public const DB_VERSION      = 1;

	// What the plugin stores (SPEC §9 data table); uninstall reads these.
	public const OPTION_DB_VERSION        = 'perfcsa_db_version';
	public const OPTION_REMOVE_ORDER_DATA = 'perfcsa_remove_order_data';
	public const OPTION_CARRIERS          = 'perfcsa_carriers';
	public const OPTION_INSTANCE_PATTERN  = 'woocommerce_perfcsa_account_%d_settings';
	public const META_CARRIER             = '_perfcsa_carrier';
	public const META_CARRIER_NAME        = '_perfcsa_carrier_name';
	public const META_ACCOUNT_NUMBER      = '_perfcsa_account_number';
	public const META_BLOCKS_PREFIX       = '_wc_other/performant-csa/';

	// Orders handled per round when removing order data on uninstall (SPEC §14).
	public const BATCH_SIZE = 200;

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
		if ( 'yes' === get_option( self::OPTION_REMOVE_ORDER_DATA, 'no' ) ) {
			self::remove_order_data();
		}
		delete_option( self::OPTION_REMOVE_ORDER_DATA );
		delete_option( self::OPTION_CARRIERS );
		delete_option( self::OPTION_DB_VERSION );

		$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce may be inactive, and this is a one-off.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce may be inactive, and this is a one-off.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT instance_id FROM %i WHERE method_id = %s', $table, 'perfcsa_account' ) );
		foreach ( $ids as $instance_id ) {
			delete_option( sprintf( self::OPTION_INSTANCE_PATTERN, (int) $instance_id ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
		$wpdb->delete( $table, array( 'method_id' => 'perfcsa_account' ) );
	}

	/**
	 * Delete our order meta, 200 orders at a time, from the HPOS and posts meta tables (those that exist).
	 * Fires `perfcsa_uninstall_batch` with the order ids of each batch.
	 */
	private static function remove_order_data(): void {
		global $wpdb;
		$tables = array();
		$map    = array(
			$wpdb->prefix . 'wc_orders_meta' => 'order_id',
			$wpdb->postmeta                  => 'post_id',
		);
		foreach ( $map as $table => $id_column ) {
			// A probe rather than SHOW TABLES, which does not list temporary tables. The HPOS table may not exist.
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from the prefix.
			$exists = false !== $wpdb->query( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table ) );
			$wpdb->suppress_errors( $suppress );
			if ( $exists ) {
				$tables[ $table ] = $id_column;
			}
		}
		$where   = $wpdb->prepare(
			'(meta_key IN (%s, %s, %s) OR meta_key LIKE %s)',
			self::META_CARRIER,
			self::META_CARRIER_NAME,
			self::META_ACCOUNT_NUMBER,
			$wpdb->esc_like( self::META_BLOCKS_PREFIX ) . '%'
		);
		$selects = array();
		foreach ( $tables as $table => $id_column ) {
			$ident     = $wpdb->prepare( '%i', $table );
			$selects[] = "SELECT {$id_column} AS id FROM {$ident} WHERE {$where}";
		}
		if ( ! $selects ) {
			return;
		}
		$union = implode( ' UNION ', $selects );
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- built from table names and a prepared clause.
			$ids = array_map( 'intval', $wpdb->get_col( sprintf( 'SELECT DISTINCT id FROM (%s) AS perfcsa_ids ORDER BY id ASC LIMIT %d', $union, self::BATCH_SIZE ) ) );
			if ( ! $ids ) {
				break;
			}
			do_action( 'perfcsa_uninstall_batch', $ids );
			$list    = implode( ',', $ids );
			$deleted = 0;
			foreach ( $tables as $table => $id_column ) {
				$ident = $wpdb->prepare( '%i', $table );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier from %i, ids are integers, clause prepared above.
				$deleted += (int) $wpdb->query( "DELETE FROM {$ident} WHERE {$id_column} IN ({$list}) AND {$where}" );
			}
		} while ( $deleted > 0 );
		wp_cache_flush();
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
