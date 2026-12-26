<?php
/**
 * Eligibility: may this user choose this method instance (SPEC §8 F1, §6 Must never 1).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\Eligibility;
use Performant\CustomerShippingAccount\ShippingMethod;
use WP_UnitTestCase;

/**
 * Covers the one rule: closed by default, roles, everyone, the filter and multisite.
 */
class EligibilityTest extends WP_UnitTestCase {

	private const INSTANCE = 7;

	private function option_name(): string {
		return 'woocommerce_perfcsa_account_' . self::INSTANCE . '_settings';
	}

	/**
	 * Store the instance's settings as WooCommerce would.
	 *
	 * @param string $mode  The chosen mode.
	 * @param mixed  $roles The chosen roles.
	 */
	private function set_rule( string $mode, $roles ): void {
		update_option(
			$this->option_name(),
			array(
				'mode'  => $mode,
				'roles' => $roles,
			)
		);
	}

	private function customer(): int {
		return self::factory()->user->create( array( 'role' => 'customer' ) );
	}

	private function admin(): int {
		return self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	private function can_choose( int $user_id ): bool {
		return Eligibility::can_choose( self::INSTANCE, $user_id );
	}

	public function test_no_settings_refuses_everyone() {
		delete_option( $this->option_name() );

		$this->assertFalse( $this->can_choose( 0 ) );
		$this->assertFalse( $this->can_choose( $this->customer() ) );
		$this->assertFalse( $this->can_choose( $this->admin() ) );
	}

	public function test_roles_mode_with_no_roles_refuses_guest_customer_and_administrator() {
		$this->set_rule( 'roles', array() );

		$this->assertFalse( $this->can_choose( 0 ) );
		$this->assertFalse( $this->can_choose( $this->customer() ) );
		$this->assertFalse( $this->can_choose( $this->admin() ) );
	}

	public function test_missing_mode_defaults_to_roles_and_refuses_a_guest() {
		update_option( $this->option_name(), array( 'roles' => array( 'customer' ) ) );

		$this->assertFalse( $this->can_choose( 0 ) );
		$this->assertTrue( $this->can_choose( $this->customer() ) );
	}

	public function test_chosen_role_allows_its_user_and_refuses_others_and_guests() {
		add_role( 'wholesale_customer', 'Wholesale customer' );
		$this->set_rule( 'roles', array( 'wholesale_customer' ) );

		$wholesale = self::factory()->user->create( array( 'role' => 'wholesale_customer' ) );

		$this->assertTrue( $this->can_choose( $wholesale ) );
		$this->assertFalse( $this->can_choose( $this->customer() ) );
		$this->assertFalse( $this->can_choose( 0 ) );

		remove_role( 'wholesale_customer' );
	}

	public function test_removed_role_is_refused_on_the_next_call() {
		add_role( 'wholesale_customer', 'Wholesale customer' );
		$this->set_rule( 'roles', array( 'wholesale_customer' ) );
		$user = new \WP_User( self::factory()->user->create( array( 'role' => 'wholesale_customer' ) ) );

		$this->assertTrue( $this->can_choose( $user->ID ) );

		$user->remove_role( 'wholesale_customer' );

		$this->assertFalse( $this->can_choose( $user->ID ) );

		remove_role( 'wholesale_customer' );
	}

	public function test_everyone_mode_allows_a_guest() {
		$this->set_rule( 'everyone', array() );

		$this->assertTrue( $this->can_choose( 0 ) );
		$this->assertTrue( $this->can_choose( $this->customer() ) );
	}

	public function test_unknown_mode_refuses_everyone() {
		$this->set_rule( 'anyone-at-all', array( 'customer' ) );

		$this->assertFalse( $this->can_choose( 0 ) );
		$this->assertFalse( $this->can_choose( $this->customer() ) );
	}

	public function test_non_array_roles_refuses() {
		$this->set_rule( 'roles', 'customer' );

		$this->assertFalse( $this->can_choose( $this->customer() ) );
	}

	public function test_filter_can_allow_a_refused_user_and_receives_ids() {
		$this->set_rule( 'roles', array() );
		$user_id  = $this->customer();
		$received = null;

		$filter = static function ( $allowed, $uid, $instance ) use ( &$received ) {
			$received = array( $allowed, $uid, $instance );
			return true;
		};
		add_filter( 'perfcsa_customer_can_choose', $filter, 10, 3 );

		$this->assertTrue( $this->can_choose( $user_id ) );
		$this->assertSame( array( false, $user_id, self::INSTANCE ), $received );

		remove_filter( 'perfcsa_customer_can_choose', $filter, 10 );
	}

	public function test_filter_can_refuse_an_allowed_user() {
		$this->set_rule( 'everyone', array() );

		$filter = static function () {
			return false;
		};
		add_filter( 'perfcsa_customer_can_choose', $filter );

		$this->assertFalse( $this->can_choose( $this->customer() ) );

		remove_filter( 'perfcsa_customer_can_choose', $filter );
	}

	public function test_multisite_roles_on_site_a_allow_nothing_on_site_b() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run (bin/check --gate runs it).' );
		}
		add_role( 'wholesale_customer', 'Wholesale customer' );
		$this->set_rule( 'roles', array( 'wholesale_customer' ) );
		$user_id = self::factory()->user->create( array( 'role' => 'wholesale_customer' ) );
		$this->assertTrue( $this->can_choose( $user_id ) );

		$site_b = self::factory()->blog->create();
		switch_to_blog( $site_b );
		try {
			$this->assertFalse( $this->can_choose( $user_id ) );
		} finally {
			restore_current_blog();
			remove_role( 'wholesale_customer' );
		}
	}

	public function test_two_instances_in_one_zone_with_different_roles_each_admit_only_their_role() {
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'dealer', 'Dealer' );
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'Twice' );
		$zone->save();
		$one = $zone->add_shipping_method( ShippingMethod::ID );
		$two = $zone->add_shipping_method( ShippingMethod::ID );
		update_option(
			'woocommerce_perfcsa_account_' . $one . '_settings',
			array(
				'mode'  => 'roles',
				'roles' => array( 'wholesale' ),
			)
		);
		update_option(
			'woocommerce_perfcsa_account_' . $two . '_settings',
			array(
				'mode'  => 'roles',
				'roles' => array( 'dealer' ),
			)
		);

		$rates = static function () use ( $one, $two ): array {
			$ids = array();
			foreach ( array( $one, $two ) as $instance ) {
				$method        = new ShippingMethod( $instance );
				$method->rates = array();
				$method->calculate_shipping( array() );
				$ids = array_merge( $ids, array_keys( $method->rates ) );
			}
			return $ids;
		};

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$this->assertSame( array( 'perfcsa_account:' . $one ), $rates() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'dealer' ) ) );
		$this->assertSame( array( 'perfcsa_account:' . $two ), $rates() );

		wp_set_current_user( 0 );
		remove_role( 'wholesale' );
		remove_role( 'dealer' );
	}
}
