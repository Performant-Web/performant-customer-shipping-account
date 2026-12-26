<?php
/**
 * The "Ship on my carrier account" shipping method (SPEC §7, §8 F1 and F5, §9).
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Performant\CustomerShippingAccount;

/**
 * A zone method with cost 0 and no tax, offered only to the customers Eligibility allows.
 */
class ShippingMethod extends \WC_Shipping_Method {

	public const ID = 'perfcsa_account';

	/**
	 * Set up one instance.
	 *
	 * @param int $instance_id Shipping zone method instance id.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = self::ID;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Ship on my carrier account', 'performant-customer-shipping-account' );
		$this->method_description = __( 'Customers you choose ship on their own carrier account: no shipping charge, and they give their carrier and account number.', 'performant-customer-shipping-account' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->tax_status         = 'none';

		$this->init_form_fields();
		$this->init_instance_settings();
		$this->title = $this->get_option( 'title' );

		add_action( 'woocommerce_update_options_shipping_' . $this->id . '_' . $this->instance_id, array( $this, 'process_admin_options' ) ); // @phpstan-ignore return.void
	}

	/**
	 * Register the method with WooCommerce.
	 *
	 * @param array<string, string> $methods Method classes keyed by id.
	 * @return array<string, string>
	 */
	public static function register( $methods ): array {
		$methods[ self::ID ] = self::class;
		return $methods;
	}

	/**
	 * The instance settings form (F5).
	 */
	public function init_form_fields(): void {
		$this->instance_form_fields = array(
			'title' => array(
				'title'   => __( 'Title', 'performant-customer-shipping-account' ),
				'type'    => 'text',
				'default' => __( 'Ship on my carrier account', 'performant-customer-shipping-account' ),
			),
			'mode'  => array(
				'title'   => __( 'Who can choose it', 'performant-customer-shipping-account' ),
				'type'    => 'select',
				'default' => 'roles',
				'options' => array(
					'roles'    => __( 'Customers with the chosen roles', 'performant-customer-shipping-account' ),
					'everyone' => __( 'Everyone, including guests', 'performant-customer-shipping-account' ),
				),
			),
			'roles' => array(
				'title'       => __( 'Roles', 'performant-customer-shipping-account' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'default'     => array(),
				'options'     => wp_roles()->get_names(),
				'description' => $this->roles_description(),
				'desc_tip'    => false,
			),
		);
	}

	/**
	 * Add the one 0-cost rate, only when the current user may choose this instance.
	 *
	 * @param array<string, mixed> $package The shipping package.
	 */
	public function calculate_shipping( $package = array() ): void {
		if ( ! Eligibility::can_choose( $this->instance_id, get_current_user_id() ) ) {
			return;
		}

		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => $this->title,
				'cost'    => 0,
				'taxes'   => false,
				'package' => $package,
			)
		);
	}

	/**
	 * The warning shown while the roles mode has no role (F1). A field description, because the zone
	 * modal renders instance form fields and nothing else.
	 *
	 * @return string
	 */
	private function roles_description(): string {
		$stored = get_option( $this->get_instance_option_key(), array() );
		$stored = is_array( $stored ) ? $stored : array();
		$mode   = $stored['mode'] ?? 'roles';
		$roles  = $stored['roles'] ?? array();
		if ( 'roles' === $mode && empty( $roles ) ) {
			return __( 'No one can choose this method yet. Choose roles below.', 'performant-customer-shipping-account' );
		}
		return '';
	}
}
