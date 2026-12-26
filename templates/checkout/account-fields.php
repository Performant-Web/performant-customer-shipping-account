<?php
/**
 * The carrier fields on the shortcode checkout. Copy to your theme as
 * performant-customer-shipping-account/checkout/account-fields.php to change it.
 *
 * @package Performant\CustomerShippingAccount
 *
 * @var array<string,string> $options Carrier select options, value => label.
 * @var array<string,string> $values  The values typed so far.
 * @var string               $hint    Shown only while the script is not running.
 */

defined( 'ABSPATH' ) || exit;

woocommerce_form_field(
	'perfcsa_carrier',
	array(
		'type'     => 'select',
		'label'    => __( 'Carrier', 'performant-customer-shipping-account' ),
		'required' => true,
		'options'  => $options,
	),
	$values['perfcsa_carrier']
);
woocommerce_form_field(
	'perfcsa_carrier_name',
	array(
		'type'              => 'text',
		'label'             => __( 'Carrier name', 'performant-customer-shipping-account' ),
		'required'          => true,
		'custom_attributes' => array( 'maxlength' => 60 ),
	),
	$values['perfcsa_carrier_name']
);
woocommerce_form_field(
	'perfcsa_account_number',
	array(
		'type'              => 'text',
		'label'             => __( 'Carrier account number', 'performant-customer-shipping-account' ),
		'required'          => true,
		'custom_attributes' => array( 'maxlength' => 40 ),
	),
	$values['perfcsa_account_number']
);
?>
<p class="perfcsa-hint"><?php echo esc_html( $hint ); ?></p>
