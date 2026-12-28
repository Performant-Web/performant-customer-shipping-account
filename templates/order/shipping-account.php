<?php
/**
 * The carrier account line on the order details and in the store's New order email. Copy to your theme as
 * performant-customer-shipping-account/order/shipping-account.php to change it.
 *
 * @package Performant\CustomerShippingAccount
 *
 * @var string $carrier        The carrier's name.
 * @var string $account_number The account number.
 * @var bool   $plain_text     True in a plain text email.
 * @var bool   $is_email       True in an email.
 */

defined( 'ABSPATH' ) || exit;

$perfcsa_line = sprintf(
	/* translators: 1: carrier name, such as UPS. 2: the customer's account number. */
	__( "Ship on customer's account: %1\$s, account %2\$s", 'performant-customer-shipping-account' ),
	$carrier,
	$account_number
);

if ( $plain_text ) {
	echo "\n" . wp_strip_all_tags( $perfcsa_line ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text email, tags stripped.
	return;
}

$perfcsa_line = sprintf(
	/* translators: 1: carrier name, such as UPS. 2: the customer's account number. */
	__( "Ship on customer's account: %1\$s, account %2\$s", 'performant-customer-shipping-account' ),
	esc_html( $carrier ),
	esc_html( $account_number )
);
?>
<p class="perfcsa-shipping-account"><?php echo wp_kses( $perfcsa_line, array() ); ?></p>
