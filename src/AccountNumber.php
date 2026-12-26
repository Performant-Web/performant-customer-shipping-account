<?php
/**
 * Clean and validate the carrier, carrier name and account number (SPEC §9, §8 F2).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * The one place F2's rules live. Prints nothing and reads no request data: both checkouts, the Store API,
 * `ServerCheck` and the order screen pass in what they received and map the errors to their own fields.
 */
final class AccountNumber {

	/**
	 * One check for every carrier (SPEC §7): ASCII letters, digits, space and hyphen, 1 to 40 characters.
	 * `\z` rather than `$` so a trailing newline is refused, not accepted.
	 */
	private const NUMBER_PATTERN = '/^[A-Za-z0-9 -]{1,40}\z/';

	/**
	 * Clean and validate the posted fields.
	 *
	 * @param array<string,mixed> $input Raw `carrier`, `carrier_name` and `account_number`, possibly slashed or missing.
	 * @return array{values?:array{carrier:string,carrier_name:string,account_number:string},errors:array<string,string>}
	 *         `values` is set only when `errors` is empty.
	 */
	public static function validate( array $input ): array {
		$errors  = array();
		$carrier = self::raw( $input, 'carrier' );
		$name    = self::carrier_name( $carrier, self::raw( $input, 'carrier_name' ), $errors );
		$number  = self::account_number( self::raw( $input, 'account_number' ), $errors );

		if ( $errors ) {
			return array( 'errors' => $errors );
		}

		return array(
			'values' => array(
				'carrier'        => $carrier,
				'carrier_name'   => (string) $name,
				'account_number' => $number,
			),
			'errors' => array(),
		);
	}

	/**
	 * The carrier's name: the list's name for a listed carrier, the cleaned posted name for "Other".
	 *
	 * @param string               $carrier The posted carrier key.
	 * @param string               $posted  The posted name; used only for "Other".
	 * @param array<string,string> $errors  Collected errors.
	 * @return string|null Null when the carrier or name is refused.
	 */
	private static function carrier_name( string $carrier, string $posted, array &$errors ): ?string {
		$enabled = Carriers::enabled();
		if ( isset( $enabled[ $carrier ] ) ) {
			return $enabled[ $carrier ];
		}

		if ( Carriers::OTHER !== $carrier ) {
			$errors['carrier'] = __( 'Choose a carrier from the list.', 'performant-customer-shipping-account' );
			return null;
		}

		$name = trim( sanitize_text_field( $posted ) );
		if ( '' === $name ) {
			$errors['carrier_name'] = __( "Enter the carrier's name.", 'performant-customer-shipping-account' );
			return null;
		}
		if ( mb_strlen( $name ) > Carriers::MAX_NAME_LENGTH ) {
			$errors['carrier_name'] = __( 'The carrier name can be up to 60 characters.', 'performant-customer-shipping-account' );
			return null;
		}
		return $name;
	}

	/**
	 * The trimmed account number. Never shortened: a number that is too long is refused.
	 *
	 * @param string               $posted The posted number.
	 * @param array<string,string> $errors Collected errors.
	 * @return string
	 */
	private static function account_number( string $posted, array &$errors ): string {
		$number = trim( $posted, ' ' );
		if ( '' === $number ) {
			$errors['account_number'] = __( 'Enter your carrier account number.', 'performant-customer-shipping-account' );
		} elseif ( 1 !== preg_match( self::NUMBER_PATTERN, $number ) ) {
			$errors['account_number'] = __( 'The account number can use letters, digits, spaces and hyphens, up to 40 characters.', 'performant-customer-shipping-account' );
		}
		return $number;
	}

	/**
	 * A posted value as an unslashed string; anything that is not a string counts as empty.
	 *
	 * @param array<string,mixed> $input The posted fields.
	 * @param string              $key   The field key.
	 * @return string
	 */
	private static function raw( array $input, string $key ): string {
		$value = $input[ $key ] ?? '';
		return is_string( $value ) ? wp_unslash( $value ) : '';
	}
}
