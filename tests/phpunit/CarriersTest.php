<?php
/**
 * Tests for the carrier list.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Tests;

use Performant\CustomerShippingAccount\Carriers;
use WP_UnitTestCase;

/**
 * Covers Carriers.
 */
class CarriersTest extends WP_UnitTestCase {

	public function test_defaults_in_order_all_enabled() {
		$rows = Carriers::all();
		$this->assertSame( array( 'ups', 'fedex', 'dhl', 'purolator', 'canada-post', 'usps' ), wp_list_pluck( $rows, 'key' ) );
		$this->assertSame( 'DHL Express', $rows[2]['name'] );
		$this->assertSame( array( true ), array_values( array_unique( wp_list_pluck( $rows, 'enabled' ) ) ) );
	}

	public function test_enabled_drops_unticked_rows() {
		$rows               = Carriers::defaults();
		$rows[1]['enabled'] = false;
		update_option( Carriers::OPTION, $rows );
		$this->assertArrayNotHasKey( 'fedex', Carriers::enabled() );
		$this->assertSame( 'UPS', Carriers::enabled()['ups'] );
	}

	public function test_all_unticked_leaves_enabled_empty() {
		$rows = array_map(
			static function ( $row ) {
				$row['enabled'] = false;
				return $row;
			},
			Carriers::defaults()
		);
		update_option( Carriers::OPTION, $rows );
		$this->assertSame( array(), Carriers::enabled() );
	}

	public function test_other_has_no_name() {
		$this->assertNull( Carriers::name_for( 'other' ) );
		$this->assertSame( 'UPS', Carriers::name_for( 'ups' ) );
	}

	public function test_filter_rows_are_seen_and_bad_ones_dropped() {
		add_filter(
			'perfcsa_carriers',
			static function ( $rows ) {
				$rows[] = array(
					'key'     => 'x',
					'name'    => 'X Co',
					'enabled' => true,
				);
				$rows[] = array( 'key' => 'nameless' );
				return $rows;
			}
		);
		$this->assertCount( 7, Carriers::all() );
		$this->assertSame( 'X Co', Carriers::enabled()['x'] );
	}

	public function test_non_array_option_gives_defaults() {
		update_option( Carriers::OPTION, 'garbage' );
		$this->assertCount( 6, Carriers::all() );
	}
}
