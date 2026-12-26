<?php
/**
 * WooCommerce → Settings → Shipping → Customer shipping account.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount\Admin;

use Performant\CustomerShippingAccount\Carriers;
use Performant\CustomerShippingAccount\Lifecycle;

/**
 * Edits the carrier list through WooCommerce's own settings screen, so its capability and nonce checks apply.
 */
final class CarrierSettings {

	public const SECTION = 'perfcsa';

	public const FIELD = 'perfcsa_carrier_rows';

	/**
	 * Hook the section.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_sections_shipping', array( self::class, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( self::class, 'settings' ), 10, 2 );
		add_action( 'woocommerce_admin_field_perfcsa_carriers_table', array( self::class, 'render' ) );
		add_action( 'woocommerce_update_options_shipping_' . self::SECTION, array( self::class, 'save' ) );
	}

	/**
	 * Add the section link.
	 *
	 * @param array<string,string> $sections Section id ⇒ label.
	 * @return array<string,string>
	 */
	public static function add_section( array $sections ): array {
		$sections[ self::SECTION ] = __( 'Customer shipping account', 'performant-customer-shipping-account' );
		return $sections;
	}

	/**
	 * The section's settings: one custom field. It has no id, so WooCommerce stores nothing for it itself.
	 *
	 * @param array<int,array<string,mixed>> $settings        Settings so far.
	 * @param string                         $current_section Section id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function settings( array $settings, $current_section = '' ): array {
		if ( self::SECTION !== $current_section ) {
			return $settings;
		}
		return array(
			array(
				'title' => __( 'Carriers', 'performant-customer-shipping-account' ),
				'type'  => 'title',
				'desc'  => __( 'The carriers a customer can pick at checkout. "Other" is always offered.', 'performant-customer-shipping-account' ),
				'id'    => 'perfcsa_carriers_title',
			),
			array( 'type' => 'perfcsa_carriers_table' ),
			array(
				'type' => 'sectionend',
				'id'   => 'perfcsa_carriers_title',
			),
			array(
				'title'    => __( 'Uninstall', 'performant-customer-shipping-account' ),
				'desc'     => __( 'Also remove shipping accounts from orders', 'performant-customer-shipping-account' ),
				'desc_tip' => __( 'When the plugin is deleted. Shipping lines and totals stay.', 'performant-customer-shipping-account' ),
				'id'       => Lifecycle::OPTION_REMOVE_ORDER_DATA,
				'type'     => 'checkbox',
				'default'  => 'no',
				'autoload' => false,
			),
		);
	}

	/**
	 * Print the table.
	 */
	public static function render(): void {
		$rows   = Carriers::stored();
		$rows[] = array(
			'key'     => '',
			'name'    => '',
			'enabled' => true,
		);
		echo '<table class="widefat" style="max-width:640px"><thead><tr><th>' . esc_html__( 'Carrier', 'performant-customer-shipping-account' ) . '</th><th>' . esc_html__( 'Offer at checkout', 'performant-customer-shipping-account' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $i => $row ) {
			$name = self::FIELD . '[' . $i . ']';
			printf(
				'<tr><td><input type="hidden" name="%1$s[key]" value="%2$s"><input type="text" name="%1$s[name]" value="%3$s" maxlength="%4$d" class="regular-text" aria-label="%5$s"%6$s></td><td><input type="checkbox" name="%1$s[enabled]" value="1"%7$s></td></tr>',
				esc_attr( $name ),
				esc_attr( $row['key'] ),
				esc_attr( $row['name'] ),
				(int) Carriers::MAX_NAME_LENGTH,
				esc_attr__( 'Carrier', 'performant-customer-shipping-account' ),
				'' === $row['key'] ? ' placeholder="' . esc_attr__( 'Add a carrier', 'performant-customer-shipping-account' ) . '"' : '',
				checked( $row['enabled'], true, false )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Save the posted rows. WooCommerce has already checked the nonce and `manage_woocommerce`; checked again here
	 * because this is the one place the list is written.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$posted = isset( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked by WooCommerce; cleaned in merge().
		if ( ! is_array( $posted ) ) {
			return;
		}
		$result = self::merge( Carriers::stored(), $posted );
		update_option( Carriers::OPTION, $result['rows'], true );
		foreach ( $result['errors'] as $message ) {
			\WC_Admin_Settings::add_error( $message ); // @phpstan-ignore class.notFound
		}
	}

	/**
	 * Apply posted rows to the stored ones.
	 *
	 * @param array<int,array{key:string,name:string,enabled:bool}> $current Stored rows.
	 * @param array<mixed>                                          $posted  Posted rows, each with `key`, `name` and maybe `enabled`.
	 * @return array{rows:array<int,array{key:string,name:string,enabled:bool}>,errors:string[]}
	 */
	public static function merge( array $current, array $posted ): array {
		$split    = self::index_posted( $posted );
		$updated  = self::update_existing( $current, $split['by_key'] );
		$appended = self::add_new( $updated['rows'], $split['unkeyed'] );
		return array(
			'rows'   => $appended['rows'],
			'errors' => array_values( array_merge( $updated['errors'], $appended['errors'] ) ),
		);
	}

	/**
	 * Split posted rows into those with a key (indexed by it) and those without (new carriers).
	 *
	 * @param array<mixed> $posted Posted rows.
	 * @return array{by_key:array<string,array<mixed>>,unkeyed:array<int,array<mixed>>}
	 */
	private static function index_posted( array $posted ): array {
		$by_key  = array();
		$unkeyed = array();
		foreach ( $posted as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = isset( $row['key'] ) && is_string( $row['key'] ) ? $row['key'] : '';
			if ( '' !== $key ) {
				$by_key[ $key ] = $row;
			} else {
				$unkeyed[] = $row;
			}
		}
		return array(
			'by_key'  => $by_key,
			'unkeyed' => $unkeyed,
		);
	}

	/**
	 * Apply posted rows to the stored ones. A starting carrier keeps its key, and a blank name keeps the old one.
	 * A blank name on an added carrier removes it.
	 *
	 * @param array<int,array{key:string,name:string,enabled:bool}> $current Stored rows.
	 * @param array<string,array<mixed>>                            $by_key  Posted rows by key.
	 * @return array{rows:array<int,array{key:string,name:string,enabled:bool}>,errors:array<string,string>}
	 */
	private static function update_existing( array $current, array $by_key ): array {
		$errors = array();
		$rows   = array();
		foreach ( $current as $old ) {
			if ( ! isset( $by_key[ $old['key'] ] ) ) {
				$rows[] = $old;
				continue;
			}
			$row      = $by_key[ $old['key'] ];
			$name     = self::clean_name( $row['name'] ?? '' );
			$is_start = isset( Carriers::DEFAULTS[ $old['key'] ] );
			if ( '' === $name ) {
				if ( ! $is_start ) {
					continue;
				}
				$name = $old['name'];
			} elseif ( self::too_long( $name ) ) {
				$errors['length'] = __( 'Carrier names can be up to 60 characters.', 'performant-customer-shipping-account' );
				$name             = $old['name'];
			}
			$rows[] = array(
				'key'     => $old['key'],
				'name'    => $name,
				'enabled' => ! empty( $row['enabled'] ),
			);
		}
		return array(
			'rows'   => $rows,
			'errors' => $errors,
		);
	}

	/**
	 * Append the posted new carriers as `custom-<slug>`, within the length and count limits.
	 *
	 * @param array<int,array{key:string,name:string,enabled:bool}> $rows Rows so far.
	 * @param array<int,array<mixed>>                               $unkeyed Posted rows without a key.
	 * @return array{rows:array<int,array{key:string,name:string,enabled:bool}>,errors:array<string,string>}
	 */
	private static function add_new( array $rows, array $unkeyed ): array {
		$errors = array();
		$added  = count( array_diff( array_column( $rows, 'key' ), array_keys( Carriers::DEFAULTS ) ) );
		foreach ( $unkeyed as $row ) {
			$name = self::clean_name( $row['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			if ( self::too_long( $name ) ) {
				$errors['length'] = __( 'Carrier names can be up to 60 characters.', 'performant-customer-shipping-account' );
			} elseif ( $added >= Carriers::MAX_ADDED ) {
				$errors['count'] = __( 'You can add up to 30 carriers.', 'performant-customer-shipping-account' );
			} else {
				$rows[] = array(
					'key'     => self::unique_key( $name, $rows ),
					'name'    => $name,
					'enabled' => ! empty( $row['enabled'] ),
				);
				++$added;
			}
		}
		return array(
			'rows'   => $rows,
			'errors' => $errors,
		);
	}

	/**
	 * Plain text, trimmed.
	 *
	 * @param mixed $name Posted name.
	 */
	private static function clean_name( $name ): string {
		return is_string( $name ) ? trim( sanitize_text_field( $name ) ) : '';
	}

	/**
	 * Whether a name is over the limit.
	 *
	 * @param string $name Clean name.
	 */
	private static function too_long( string $name ): bool {
		return mb_strlen( $name ) > Carriers::MAX_NAME_LENGTH;
	}

	/**
	 * `custom-<slug>`, with -2, -3… until it is unused.
	 *
	 * @param string                                                $name Clean name.
	 * @param array<int,array{key:string,name:string,enabled:bool}> $rows Rows so far.
	 */
	private static function unique_key( string $name, array $rows ): string {
		$slug = sanitize_title( $name );
		$base = 'custom-' . ( '' === $slug ? 'carrier' : $slug );
		$used = wp_list_pluck( $rows, 'key' );
		$key  = $base;
		$n    = 2;
		while ( in_array( $key, $used, true ) ) {
			$key = $base . '-' . $n;
			++$n;
		}
		return $key;
	}
}
