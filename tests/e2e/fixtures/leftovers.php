<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user, post and HPOS order meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\CustomerShippingAccount
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfcsa_like  = '%' . $wpdb->esc_like( 'perfcsa' ) . '%';
$perfcsa_found = array();
$perfcsa_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfcsa_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfcsa_found[] = $where . ':' . $name;
	}
};

$perfcsa_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfcsa_sites as $perfcsa_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfcsa_site );
	}
	$perfcsa_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfcsa_like ) );
	$perfcsa_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfcsa_like ) );
	$perfcsa_orders_meta = $wpdb->prefix . 'wc_orders_meta';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfcsa_orders_meta ) ) ) ) {
		$perfcsa_scan( 'ordermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$perfcsa_orders_meta} WHERE meta_key LIKE %s", $perfcsa_like ) );
	}
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfcsa_hooks ) {
		foreach ( array_keys( (array) $perfcsa_hooks ) as $perfcsa_hook ) {
			if ( false !== strpos( (string) $perfcsa_hook, 'perfcsa' ) ) {
				$perfcsa_found[] = 'cron:' . $perfcsa_hook;
			}
		}
	}
	$perfcsa_zone_table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfcsa_zone_table ) ) ) ) {
		$perfcsa_scan( 'zone_method', $wpdb->prepare( "SELECT instance_id FROM {$perfcsa_zone_table} WHERE method_id = %s", 'perfcsa_account' ) );
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfcsa_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfcsa' ) . '%' ) );
	$perfcsa_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfcsa_groups ) ) ) ) {
		$perfcsa_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfcsa_groups} WHERE slug LIKE %s", $perfcsa_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfcsa_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfcsa_like ) );
}
$perfcsa_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfcsa_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfcsa*' ) as $perfcsa_path ) {
	$perfcsa_found[] = 'uploads:' . basename( (string) $perfcsa_path );
}

$perfcsa_found = array_values( array_unique( $perfcsa_found ) );
sort( $perfcsa_found );
echo wp_json_encode( $perfcsa_found );
