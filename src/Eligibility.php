<?php
/**
 * The one rule: may this user choose this method instance (SPEC §9, §8 F1, §6 Must never 1).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * Closed by default. Prints nothing and reads no request data, so the checkout, the Store API and any
 * headless client share the same answer.
 */
final class Eligibility {

	private const MODE_EVERYONE = 'everyone';
	private const MODE_ROLES    = 'roles';

	/**
	 * Whether the user may choose the method instance.
	 *
	 * @param int $instance_id Shipping zone method instance id.
	 * @param int $user_id     The user; 0 for a guest.
	 * @return bool
	 */
	public static function can_choose( int $instance_id, int $user_id ): bool {
		$settings = get_option( self::settings_option( $instance_id ) );

		// Missing or malformed settings are refused before the filter runs: the filter can only widen a valid rule.
		if ( ! is_array( $settings ) ) {
			return false;
		}

		$mode = $settings['mode'] ?? self::MODE_ROLES;
		if ( self::MODE_EVERYONE === $mode ) {
			$allowed = true;
		} elseif ( self::MODE_ROLES === $mode ) {
			$allowed = self::has_chosen_role( $user_id, $settings['roles'] ?? null );
		} else {
			return false;
		}

		/**
		 * Lets a developer allow or refuse a customer for a method instance.
		 *
		 * @param bool $allowed     The answer from the owner's settings.
		 * @param int  $user_id     The user; 0 for a guest.
		 * @param int  $instance_id The shipping zone method instance id.
		 */
		return (bool) apply_filters( 'perfcsa_customer_can_choose', $allowed, $user_id, $instance_id );
	}

	/**
	 * The WooCommerce option that holds an instance's settings.
	 *
	 * @param int $instance_id Shipping zone method instance id.
	 * @return string
	 */
	private static function settings_option( int $instance_id ): string {
		return 'woocommerce_perfcsa_account_' . $instance_id . '_settings';
	}

	/**
	 * Whether the user is logged in, exists on this site, and has one of the chosen roles.
	 *
	 * @param int   $user_id The user; 0 for a guest.
	 * @param mixed $roles   The chosen roles from the settings.
	 * @return bool
	 */
	private static function has_chosen_role( int $user_id, $roles ): bool {
		if ( $user_id <= 0 || ! is_array( $roles ) ) {
			return false;
		}

		// Read fresh on every call: a role removed while a checkout is open is refused at placement.
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return false;
		}

		return array() !== array_intersect( $user->roles, $roles );
	}
}
