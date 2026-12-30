=== Performant Customer Shipping Account for WooCommerce ===
Contributors: performantweb
Tags: shipping account, freight collect, carrier account, b2b, woocommerce shipping
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 9.9
WC tested up to: 11.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let the buyers you allow ship on their own carrier account: they pick the carrier, give the account number, pay no shipping; you see it on the order.

== Description ==

Performant Customer Shipping Account for WooCommerce adds a shipping method, "Ship on my carrier account", for stores that sell to dealers, contractors and distributors who ship on their own carrier account (UPS, FedEx, DHL Express, Purolator, Canada Post, USPS, or another carrier). The carrier bills the buyer, so the store charges no shipping.

You choose which customers may use the method, by role, or let everyone, including guests, choose it. Customers who are not allowed do not see it at checkout, and the server refuses an order with it even if a request is forged.

When an allowed customer chooses the method, the classic and block checkouts ask for the carrier and the carrier account number. Both are required for this method only. The shipping cost is 0 and not taxable, so the order total matches the same order with WooCommerce's Free shipping method.

The carrier and account number are shown on the order screen, in the store's New order email, on the order-received page and in the buyer's My Account order view. Customer emails do not show the account number. The plugin never contacts a carrier and never checks an account number against one.

Developers can read the carrier and account number of an order with one function and several filters. See "For developers" below.

== How to set it up ==

1. Go to WooCommerce → Settings → Shipping and add the "Ship on my carrier account" method to a shipping zone.
2. In that method's settings, choose the roles that may use it, or choose "Everyone, including guests". By default no one can choose it.
3. Optional: go to WooCommerce → Settings → Shipping → Customer shipping account to edit the carrier list. It starts with UPS, FedEx, DHL Express, Purolator, Canada Post and USPS. You can untick carriers, add up to 30 more, and "Other" is always offered.

Nothing changes at checkout until you add the method to a zone.

== External services ==

This plugin connects to no outside service and sends nothing to us or to any carrier. It makes no HTTP requests and loads no script, font or file from another host.

== Privacy ==

The carrier and account number are stored on the order, not on the customer's account. The account number usually identifies a business but can identify a person, so the plugin treats it as personal data.

* The number is shown on the order screen, the store's New order email, the order-received page and the buyer's own My Account order view. It is not in customer emails, order notes, web addresses or logs.
* WooCommerce's personal-data exporter includes the carrier and account number of an order.
* WooCommerce's personal-data eraser removes them from an order.
* When you uninstall the plugin, the shipping accounts stay on existing orders unless you tick "Also remove shipping accounts from orders" on WooCommerce → Settings → Shipping → Customer shipping account before you remove it.

The plugin's privacy-policy text says the same.

== Frequently Asked Questions ==

= Why don't I see the method at checkout? =

The method shows only when all of these are true: it is added to a shipping zone that matches the customer's address, the zone's method is enabled, the customer is allowed to choose it (its roles, or "Everyone, including guests"), and the cart needs shipping. A new method allows no one until you choose roles.

= This shipping method is not available for your account. =

The customer is not allowed to choose "Ship on my carrier account" for this shipping zone. The order was not created. Ask the store owner to add one of the customer's roles to the method's settings.

= Enter your carrier account number. =

The carrier account number field is required when this method is chosen. Enter the number the carrier gave the customer.

= The account number can use letters, digits, spaces and hyphens, up to 40 characters. =

Remove any other characters or shorten the number. The plugin never cuts a number down silently.

= Choose a carrier from the list. =

The carrier is not in the store's carrier list. Choose a carrier from the list, or choose "Other" and enter its name.

= No one can choose this method yet. Choose roles below. =

This message is in the method's settings. Choose at least one role, or choose "Everyone, including guests", to let customers see the method.

= Performant Customer Shipping Account needs WooCommerce 9.9 or later. =

The plugin does not load on WooCommerce versions older than 9.9. Update WooCommerce, then the plugin works again.

= Is the number in the customer's emails? =

No. The customer's order emails (processing, completed, on hold and invoice) show neither the carrier nor the account number. The store's New order email shows both.

== For developers ==

Function:

* `perfcsa_get_shipping_account( WC_Order|int $order ): array`
  Returns `[ 'carrier' => key, 'carrier_name' => name, 'account_number' => number ]`, or an empty array when the order did not use the method. Use it in packing slips and other plugins.

Filters:

* `perfcsa_customer_can_choose( bool $allowed, int $user_id, int $instance_id )`: change whether a customer may choose the method.
* `perfcsa_carriers( array $carriers )`: change the carrier list.
* `perfcsa_order_shipping_account( array $account, WC_Order $order )`: change the account that `perfcsa_get_shipping_account()` returns.

Action:

* `perfcsa_order_placed( WC_Order $order, array $account )`: runs after an order with the method is placed.

Order meta keys (HPOS or classic orders):

* `_perfcsa_carrier`: the carrier key.
* `_perfcsa_carrier_name`: the carrier's name.
* `_perfcsa_account_number`: the account number.

Templates, loaded with `wc_get_template()`, can be overridden by copying them to `<theme>/performant-customer-shipping-account/`:

* `templates/checkout/account-fields.php`
* `templates/order/shipping-account.php`

== Changelog ==

= 0.1.0 =
* New: "Ship on my carrier account" shipping method, added to any shipping zone, cost 0 and not taxable.
* New: choose who may use the method, by customer role or for everyone including guests.
* New: carrier and account number fields on the classic and block checkouts, required only for this method.
* New: store-wide carrier list, editable under WooCommerce → Settings → Shipping.
* New: carrier and account number on the order screen (editable by staff), in the New order email, on the order-received page and in the My Account order view.
* New: public function `perfcsa_get_shipping_account()`, filters and meta keys for other plugins.
* New: WooCommerce personal-data exporter and eraser cover the account number.
* New: "Also remove shipping accounts from orders" setting; when ticked, deleting the plugin removes the carrier and account number from orders.
* Compatible with HPOS and block checkout; per-site on multisite.
* Fixed: the order screen shows the account number once, in the "Customer shipping account" box, not again in WooCommerce's own field.
