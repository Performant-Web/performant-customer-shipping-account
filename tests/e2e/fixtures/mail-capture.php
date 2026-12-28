<?php
/**
 * Test-only mail capture (order-accuracy.spec.ts, #69). tests/ never ships (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins and removes it, and its log,
 * afterwards. On `pre_wp_mail` it appends each email's recipients, subject and body to
 * wp-content/uploads/perfcsa-mail.json (a JSON list) and returns true, so nothing is sent.
 *
 * @package Performant\CustomerShippingAccount
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		$file = wp_upload_dir()['basedir'] . '/perfcsa-mail.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a test-only log.
		$list = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array();
		$list = is_array( $list ) ? $list : array();
		$to   = $atts['to'] ?? '';

		$list[] = array(
			'to'      => is_array( $to ) ? implode( ',', $to ) : (string) $to,
			'subject' => (string) ( $atts['subject'] ?? '' ),
			'message' => (string) ( $atts['message'] ?? '' ),
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
		file_put_contents( $file, wp_json_encode( $list ), LOCK_EX );
		return true;
	},
	PHP_INT_MAX,
	2
);
