<?php
/**
 * AccountNumber: the carrier, carrier name and account number rules (SPEC §8 F2, §6 Must never 5 and 6).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\AccountNumber;
use Performant\CustomerShippingAccount\Carriers;
use WP_UnitTestCase;

/**
 * Covers the one place F2's rules live.
 */
class AccountNumberTest extends WP_UnitTestCase {

	private const ENTER_NUMBER   = 'Enter your carrier account number.';
	private const BAD_NUMBER     = 'The account number can use letters, digits, spaces and hyphens, up to 40 characters.';
	private const CHOOSE_CARRIER = 'Choose a carrier from the list.';
	private const ENTER_NAME     = "Enter the carrier's name.";
	private const LONG_NAME      = 'The carrier name can be up to 60 characters.';

	/**
	 * Validate with a valid carrier unless the test overrides it.
	 *
	 * @param array<string,mixed> $input The posted fields.
	 * @return array{values?:array<string,string>,errors:array<string,string>}
	 */
	private function validate( array $input ): array {
		return AccountNumber::validate( $input + array( 'carrier' => 'ups' ) );
	}

	/**
	 * The error for a field, or null.
	 *
	 * @param array<string,mixed> $input The posted fields.
	 * @param string              $field The field key.
	 */
	private function error_for( array $input, string $field ): ?string {
		return $this->validate( $input )['errors'][ $field ] ?? null;
	}

	public function test_empty_spaces_and_missing_numbers_ask_for_the_number() {
		$this->assertSame( self::ENTER_NUMBER, $this->error_for( array( 'account_number' => '' ), 'account_number' ) );
		$this->assertSame( self::ENTER_NUMBER, $this->error_for( array( 'account_number' => '   ' ), 'account_number' ) );
		$this->assertSame( self::ENTER_NUMBER, $this->error_for( array(), 'account_number' ) );
		$this->assertSame( self::ENTER_NUMBER, $this->error_for( array( 'account_number' => array( '1' ) ), 'account_number' ) );
	}

	public function test_number_is_trimmed() {
		$result = $this->validate( array( 'account_number' => ' 123-ABC ' ) );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( '123-ABC', $result['values']['account_number'] );
	}

	public function test_posted_values_are_unslashed() {
		$result = AccountNumber::validate(
			array(
				'carrier'        => 'other',
				'carrier_name'   => "O\\'Brien Freight",
				'account_number' => '123',
			)
		);
		$this->assertSame( "O'Brien Freight", $result['values']['carrier_name'] );
	}

	public function test_forty_characters_pass_and_forty_one_fail_without_shortening() {
		$forty  = str_repeat( 'A1', 20 );
		$result = $this->validate( array( 'account_number' => $forty ) );
		$this->assertSame( $forty, $result['values']['account_number'] );

		$result = $this->validate( array( 'account_number' => $forty . 'Z' ) );
		$this->assertSame( self::BAD_NUMBER, $result['errors']['account_number'] );
		$this->assertArrayNotHasKey( 'values', $result );
	}

	public function test_disallowed_characters_fail() {
		foreach ( array( '12_34', '12/34', 'ÜPS123', "12\u{00A0}34", "1234\n", "12\t34" ) as $number ) {
			$this->assertSame( self::BAD_NUMBER, $this->error_for( array( 'account_number' => $number ), 'account_number' ), $number );
		}
	}

	public function test_listed_carrier_uses_its_own_name_and_ignores_a_posted_name() {
		$result = AccountNumber::validate(
			array(
				'carrier'        => 'ups',
				'carrier_name'   => 'Evil Carrier',
				'account_number' => '123',
			)
		);
		$this->assertSame(
			array(
				'carrier'        => 'ups',
				'carrier_name'   => 'UPS',
				'account_number' => '123',
			),
			$result['values']
		);
	}

	public function test_unticked_unknown_and_empty_carriers_are_refused() {
		$rows               = Carriers::defaults();
		$rows[1]['enabled'] = false;
		update_option( Carriers::OPTION, $rows );

		foreach ( array( 'fedex', 'nope', '', ' ' ) as $carrier ) {
			$this->assertSame( self::CHOOSE_CARRIER, $this->error_for( array( 'carrier' => $carrier ), 'carrier' ), $carrier );
		}
		$this->assertSame( self::CHOOSE_CARRIER, AccountNumber::validate( array() )['errors']['carrier'] );
	}

	public function test_other_needs_a_name_of_up_to_sixty_characters() {
		$other = array(
			'carrier'        => Carriers::OTHER,
			'account_number' => '123',
		);
		$this->assertSame( self::ENTER_NAME, $this->error_for( $other, 'carrier_name' ) );
		$this->assertSame( self::ENTER_NAME, $this->error_for( $other + array( 'carrier_name' => '  ' ), 'carrier_name' ) );
		$this->assertSame( self::ENTER_NAME, $this->error_for( $other + array( 'carrier_name' => '<b></b>' ), 'carrier_name' ) );
		$this->assertSame( self::LONG_NAME, $this->error_for( $other + array( 'carrier_name' => str_repeat( 'ü', 61 ) ), 'carrier_name' ) );

		$sixty  = str_repeat( 'ü', 60 );
		$result = $this->validate( $other + array( 'carrier_name' => ' ' . $sixty . ' ' ) );
		$this->assertSame(
			array(
				'carrier'        => 'other',
				'carrier_name'   => $sixty,
				'account_number' => '123',
			),
			$result['values']
		);
	}

	public function test_other_name_is_sanitised() {
		$result = AccountNumber::validate(
			array(
				'carrier'        => 'other',
				'carrier_name'   => 'Local <script>x</script>Freight',
				'account_number' => '123',
			)
		);
		$this->assertSame( 'Local Freight', $result['values']['carrier_name'] );
	}

	public function test_all_three_errors_at_once() {
		$result = AccountNumber::validate(
			array(
				'carrier'        => 'other',
				'carrier_name'   => '',
				'account_number' => '',
			)
		);
		$this->assertSame(
			array(
				'carrier_name'   => self::ENTER_NAME,
				'account_number' => self::ENTER_NUMBER,
			),
			$result['errors']
		);

		$result = AccountNumber::validate( array( 'carrier' => 'nope' ) );
		$this->assertSame( array( 'carrier', 'account_number' ), array_keys( $result['errors'] ) );
		$this->assertArrayNotHasKey( 'values', $result );
	}
}
