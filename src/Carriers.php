<?php
/**
 * The store-wide carrier list.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * The only place the carrier list lives (SPEC §9): stored rows, defaults, the filter and the read API.
 */
final class Carriers {

	public const OPTION = 'perfcsa_carriers';

	/**
	 * The key of the choice that is always offered and never stored.
	 */
	public const OTHER = 'other';

	/**
	 * Order Tracking reads these keys (SPEC §11): they can be renamed or unticked, never removed.
	 */
	public const DEFAULTS = array(
		'ups'         => 'UPS',
		'fedex'       => 'FedEx',
		'dhl'         => 'DHL Express',
		'purolator'   => 'Purolator',
		'canada-post' => 'Canada Post',
		'usps'        => 'USPS',
	);

	public const MAX_NAME_LENGTH = 60;

	public const MAX_ADDED = 30;

	/**
	 * The stored rows, before the filter. The defaults when nothing usable is stored.
	 *
	 * @return array<int,array{key:string,name:string,enabled:bool}>
	 */
	public static function stored(): array {
		// Saved options are autoloaded, so one missing from the autoloaded set was never saved. Skipping
		// get_option() then spares every front-end load the query a missing option costs (SPEC §10).
		$option = array_key_exists( self::OPTION, wp_load_alloptions() ) ? get_option( self::OPTION, null ) : null;
		$rows   = array();
		if ( is_array( $option ) ) {
			foreach ( $option as $row ) {
				$row = self::clean_row( $row );
				if ( null !== $row ) {
					$rows[] = $row;
				}
			}
		}
		return $rows ? $rows : self::defaults();
	}

	/**
	 * The six starting rows, all enabled.
	 *
	 * @return array<int,array{key:string,name:string,enabled:bool}>
	 */
	public static function defaults(): array {
		$rows = array();
		foreach ( self::DEFAULTS as $key => $name ) {
			$rows[] = array(
				'key'     => $key,
				'name'    => $name,
				'enabled' => true,
			);
		}
		return $rows;
	}

	/**
	 * The rows in display order, after the `perfcsa_carriers` filter.
	 *
	 * @return array<int,array{key:string,name:string,enabled:bool}>
	 */
	public static function all(): array {
		/**
		 * Filters the carrier rows: each `[ 'key' => string, 'name' => string, 'enabled' => bool ]`.
		 *
		 * @param array $rows The rows in display order.
		 */
		$filtered = apply_filters( 'perfcsa_carriers', self::stored() );
		$rows     = array();
		foreach ( (array) $filtered as $row ) {
			$row = self::clean_row( $row );
			if ( null !== $row ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Enabled carriers, key ⇒ name. "Other" is not included: it is always offered.
	 *
	 * @return array<string,string>
	 */
	public static function enabled(): array {
		$list = array();
		foreach ( self::all() as $row ) {
			if ( $row['enabled'] ) {
				$list[ $row['key'] ] = $row['name'];
			}
		}
		return $list;
	}

	/**
	 * The name of a carrier, or null for an unknown key (and for "other").
	 *
	 * @param string $key Carrier key.
	 */
	public static function name_for( string $key ): ?string {
		foreach ( self::all() as $row ) {
			if ( $row['key'] === $key ) {
				return $row['name'];
			}
		}
		return null;
	}

	/**
	 * A well-formed row, or null when key or name is missing.
	 *
	 * @param mixed $row A candidate row.
	 * @return array{key:string,name:string,enabled:bool}|null
	 */
	private static function clean_row( $row ): ?array {
		if ( ! is_array( $row ) || ! isset( $row['key'], $row['name'] ) || ! is_string( $row['key'] ) || ! is_string( $row['name'] ) ) {
			return null;
		}
		if ( '' === $row['key'] || '' === $row['name'] || self::OTHER === $row['key'] ) {
			return null;
		}
		return array(
			'key'     => $row['key'],
			'name'    => $row['name'],
			'enabled' => ! isset( $row['enabled'] ) || (bool) $row['enabled'],
		);
	}
}
