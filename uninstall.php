<?php
/**
 * Uninstall: runs Lifecycle::uninstall() on each site (SPEC §14).
 *
 * @package Performant\CustomerShippingAccount
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\CustomerShippingAccount\Autoloader::register( __DIR__ . '/src' );

if ( is_multisite() ) {
	$perfcsa_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $perfcsa_site_ids as $perfcsa_site_id ) {
		switch_to_blog( (int) $perfcsa_site_id );
		Performant\CustomerShippingAccount\Lifecycle::uninstall();
		restore_current_blog();
	}
} else {
	Performant\CustomerShippingAccount\Lifecycle::uninstall();
}
