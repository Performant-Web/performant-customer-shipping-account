<?php
/**
 * Test-only setup for forged-request.spec.ts, run with `wp eval-file`: prints JSON with the product, our rate's
 * instance id and the classic checkout URL. Safe to run again.
 */

// Without WooCommerce active the product class is missing and PHP dies with a fatal error that wpCli() hides. Say so
// as JSON instead, so the spec fails with the cause.
if ( ! class_exists( 'WC_Product_Simple' ) ) {
	echo wp_json_encode( array( 'error' => 'woocommerce-not-loaded' ) );
	exit( 1 );
}

if ( ! get_role( 'wholesale' ) ) {
	add_role( 'wholesale', 'Wholesale' );
}
foreach ( array(
	'perfcsa-forged-customer'  => 'customer',
	'perfcsa-forged-wholesale' => 'wholesale',
) as $login => $role ) {
	if ( ! get_user_by( 'login', $login ) ) {
		wp_insert_user(
			array(
				'user_login' => $login,
				'user_email' => $login . '@example.com',
				'user_pass'  => 'Passw0rd!perfcsa',
				'role'       => $role,
			)
		);
	}
}

$product = new WC_Product_Simple();
$product->set_name( 'Forged widget' );
$product->set_regular_price( '10' );
$product->set_status( 'publish' );
$product->save();

update_option( 'woocommerce_cod_settings', array_merge( (array) get_option( 'woocommerce_cod_settings', array() ), array( 'enabled' => 'yes' ) ) );

$zone_id = 0;
foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
	if ( 'Forged requests' === $zone['zone_name'] ) {
		$zone_id = (int) $zone['id'];
	}
}
if ( ! $zone_id ) {
	// Canada, so a zone made by another spec (they use the US) never matches first.
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( 'Forged requests' );
	$zone->add_location( 'CA', 'country' );
	$zone->save();
	$zone->add_shipping_method( 'flat_rate' );
	$zone_id = $zone->get_id();
}
// The zone can exist without our rate (made while the plugin was inactive), so look for the rate itself.
$zone        = new WC_Shipping_Zone( $zone_id );
$instance_id = 0;
foreach ( $zone->get_shipping_methods() as $method ) {
	if ( 'perfcsa_account' === $method->id ) {
		$instance_id = (int) $method->get_instance_id();
	}
}
if ( ! $instance_id ) {
	$instance_id = (int) $zone->add_shipping_method( 'perfcsa_account' );
}
if ( ! $instance_id ) {
	echo wp_json_encode( array( 'error' => 'perfcsa-rate-not-added' ) );
	exit( 1 );
}
update_option(
	'woocommerce_perfcsa_account_' . $instance_id . '_settings',
	array(
		'title' => 'My carrier account',
		'mode'  => 'roles',
		'roles' => array( 'wholesale' ),
	)
);
WC_Cache_Helper::get_transient_version( 'shipping', true );

$page_id = wp_insert_post(
	array(
		'post_title'   => 'Forged classic checkout',
		'post_status'  => 'publish',
		'post_type'    => 'page',
		'post_content' => '[woocommerce_checkout]',
	)
);

echo wp_json_encode(
	array(
		'product'  => $product->get_id(),
		'instance' => $instance_id,
		'checkout' => get_permalink( $page_id ),
	)
);
