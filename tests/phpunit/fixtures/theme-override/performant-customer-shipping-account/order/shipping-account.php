<?php
/**
 * Test theme override of the order line.
 *
 * @package Performant\CustomerShippingAccount
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions
echo 'THEMED LINE ' . esc_html( $account_number );
