# SPEC: Performant Customer Shipping Account for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-customer-shipping-account` (free on WordPress.org, checked 2026-12-25: the plugin page redirects to search, so nothing is there; recheck in a browser before submission). The repository is `performant-customer-shipping-account` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`); WooCommerce: the current release and the one before it (11.4 and 11.3 on 2026-12-25), and never below 9.9.0, the first version whose block checkout can require a field only for one shipping method (§9 "Block checkout") |
| Research | factory `research/performant-ship-on-account.md` (2026-12-25) |
| Prefix | `perfcsa_` (options, hooks, meta, functions); shipping method id `perfcsa_account`; checkout field ids `performant-csa/carrier`, `performant-csa/carrier-other`, `performant-csa/account-number`; PHP namespace `Performant\CustomerShippingAccount`; no REST route of its own |

## 1. One-liner

Let the buyers you allow ship on their own carrier account: they pick the carrier, give the account number, pay no shipping; you see it on the order.

(149 characters.)

## 2. The problem and who has it

A store that sells to dealers, contractors and distributors often ships on the buyer's own carrier account ("bill my UPS", "freight collect"): the carrier bills the buyer, so the store charges no shipping. WooCommerce has no shipping method for that. Stores settle it by phone or email, or add a free shipping method plus a text field that every shopper can see, which lets anyone ship for free and leaves the number in a note where nobody finds it.

This plugin adds one shipping method, **Ship on my carrier account**, with a cost of 0. Only the customers the owner allows can pick it. When it is chosen, the buyer must give the carrier and the account number. Both are saved on the order and shown where staff pack and ship. The plugin never contacts a carrier.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner | Let trade customers ship on their own account without phoning, and nobody else | Only allowed customers see the method; a guest or another customer cannot place an order with it, even by sending the request by hand |
| Buyer (dealer, contractor) | Order online with shipping billed to their own carrier account | The method and the two fields are at checkout (classic and block); the account is on their confirmation |
| Shop manager / packer | Know which carrier and account to put on the label | Carrier and number on the order screen, in the new-order email and on the packing slip |

## 3. Evidence: the pains we fix

No plugin was found whose job this is (searches of WordPress.org on 2026-12-25, research), so there are no reviews to count. The pains below come from the job itself and from the research's list of what can go wrong on a real store.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | A zero-cost method open to every shopper lets anyone ship for free | research "What could go wrong on a real store" | Hidden for everyone until the owner chooses who may use it; checked again when the order is placed (F1) |
| P2 | General checkout-field plugins can add a text field, but nothing ties it to a shipping choice or makes shipping free; the number is optional or missing | [Checkout Field Manager](https://wordpress.org/plugins/woocommerce-checkout-manager/), [Flexible Checkout Fields](https://wordpress.org/plugins/flexible-checkout-fields/) (research, not read in detail) | Carrier and account number are required exactly when this method is chosen, on both checkouts, checked on the server (F2) |
| P3 | The number gets lost: in a customer note or an email instead of where the packer looks | research "Order data" | On the order screen, the store's new-order email and handed to packing slips by a documented function (F3, F4) |
| P4 | Totals and tax go wrong when shipping is free by a trick (a coupon, a manual edit) | research "tax on shipping set to zero correctly" | A real shipping line of cost 0 with no shipping tax; item tax untouched (F2) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| None found for the exact job (four WordPress.org searches, 2026-12-25) | | | | | |
| [Checkout Field Manager](https://wordpress.org/plugins/woocommerce-checkout-manager/) | 80,000+ | 2026-12-14 | 4.5/5 (785) | Adds checkout fields | Not read in detail; nothing found in the research that makes shipping free or ties a field to one shipping method |
| [Flexible Checkout Fields](https://wordpress.org/plugins/flexible-checkout-fields/) | 70,000+ | 2026-12-07 | 4.7/5 (297) | Adds checkout fields | Same as above |
| [Advanced Shipment Tracking](https://wordpress.org/plugins/woo-advanced-shipment-tracking/) | 70,000+ | 2026-12-23 | 4.5/5 (356) | Tracking numbers after shipping | A different job |

Paid extensions were not reached in the research; none is listed.

**Our angle in one sentence:** one small shipping method that only the customers you choose can pick, which requires their carrier and account number and puts both where your packer looks, on both checkouts, with nothing sent anywhere.

**Parity with the closest competitor's free version.** There is no competitor for the exact job. The nearest free plugins add checkout fields; the rows below are what those do that matters here (from the research, not read in detail).

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| A text field at checkout, required or optional | v0.1: two fields (carrier, account number), required only when this method is chosen | F2 |
| A select field | v0.1: the carrier list, plus "Other" with a name | F2, F5 |
| The value on the order and in emails | v0.1: order screen, the store's new-order email, the buyer's confirmation and order page | F3 |
| Conditional logic on fields | v0.1 only for this method's fields; general conditional fields are not this plugin's job | F2 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | customer shipping account |
| Tags (up to 5) | shipping account, freight collect, carrier account, b2b, woocommerce shipping |
| Other phrases for the readme | ship on my account, bill my UPS account, bill recipient, third party shipping account number at checkout, collect shipping |

How these were chosen: the research's seed searches ("customer shipping account number", "fedex account number customer", "collect shipping freight collect", "ship on customer carrier account"); volumes were not measured (§15).

## 6. Must never

Each rule has a test in §12.

1. **Let a customer the owner did not allow choose the method.** A fresh method instance allows no one. A guest (unless the owner chose "Everyone, including guests") and a logged-in customer whose role is not allowed do not see it, and cannot place an order with it from the classic or block checkout or by sending the request by hand.
2. **Contact a carrier, check a number against a carrier, or make any outside request.** No HTTP call, no script or font from another host, nothing sent to us (STANDARDS N4).
3. **Send the account number anywhere** except the site's own pages and emails named in F3. It is never in a URL, a log line, an order note, a cached page or an error shown to another customer.
4. **Charge for shipping or change the order's tax.** The rate costs 0, is not taxable, and the order total equals what it would be with any other free shipping method.
5. **Trust the browser.** Which method was chosen, whether the customer is allowed, and whether the fields are present and valid are checked again on the server when the order is placed.
6. **Place an order with this method without a carrier and an account number**, or save the fields on an order that used another method.
7. **Slow other pages.** On a page that is not the cart, checkout, order received, My Account order view or an admin order screen, the plugin runs no query and loads no file of its own (§10).

Checked against the category (§4): no rule limits what the checkout-field plugins do; rule 1 is the job's main risk (P1).

## 7. Scope

All of it free. No trialware in the WordPress.org build.

| Capability | In v0.1 |
| --- | --- |
| Shipping method **Ship on my carrier account** (id `perfcsa_account`), added to any shipping zone; cost 0, not taxable | yes |
| Per method instance: title, and who may choose it: customers with chosen roles (default none) or everyone including guests | yes |
| Carrier and account number fields, required only when this method is chosen, on classic and block checkout; "Other" carrier with a name | yes |
| Carrier list: a store-wide setting, a starting list the owner can edit | yes |
| Carrier and number on the order screen (editable by staff), in the store's new-order email, on the order-received page and the buyer's My Account order view | yes |
| A public function, filter and documented meta keys for packing slips and other plugins | yes |
| WooCommerce personal-data exporter and eraser for the number | yes |
| HPOS, block checkout and multisite | yes |
| "Also remove shipping accounts from orders" tick box (off by default): when the plugin is deleted, its order data is removed too (§14) | yes |

**Not doing (v1), and why:**
- Checking a number's format per carrier or against the carrier: one check (characters and length) fits every carrier; carrier rules change and are not public in one place.
- Saving a buyer's accounts for next time: v0.1 asks each order; WooCommerce's order-location fields are not saved to the customer.
- Restricting by cart amount, product or approval per customer: roles cover the trade-customer case; a filter (`perfcsa_customer_can_choose`) lets code do more.
- A freight-collect line on the packing slip itself: packing-slip plugins print it, reading F4's function.
- Label printing, rates, tracking: other plugins' jobs (Order Tracking holds tracking numbers).
- The number in emails to the buyer: not needed for the job, and it keeps the number out of more inboxes (§13).

## 8. User flows and acceptance criteria

v1 is done when every box is checked. *The method* is Ship on my carrier account. *Allowed* means: the instance's mode is "Everyone, including guests", or the user is logged in and has one of the instance's chosen roles, after the filter `perfcsa_customer_can_choose`.

1. **F1: Who sees the method.**
   - [ ] Given a zone with the method added and no roles chosen (the default), when any shopper (guest, customer, administrator) loads checkout with an address in that zone, then the method is not listed, and its settings say "No one can choose this method yet. Choose roles below."
   - [ ] Given the roles "Wholesale customer" chosen, when a user with that role loads checkout (classic or block), then the method is listed with its title and "Free" (WooCommerce's own label for a cost of 0); for a customer without that role and for a guest, it is not.
   - [ ] Given the mode "Everyone, including guests", then a guest sees it.
   - [ ] Given a customer who is not allowed, when a hand-made classic checkout post or Store API request names a rate `perfcsa_account:<instance>`, then no order is created and the response is "This shipping method is not available for your account."
   - [ ] Given an allowed customer whose role is removed while their checkout page is open, when they place the order, then the same refusal is shown and no order is created.
   - [ ] Given a multisite network, with roles chosen on site A only, then the method is listed on site A and not on site B.
   - [ ] Given the method instance is disabled in the zone, then it is listed for no one.
2. **F2: Place an order on the buyer's account.**
   - [ ] Given an allowed customer chooses the method, then the fields "Carrier" (a select of the store's carriers plus "Other") and "Carrier account number" appear and are required; given they choose another method, then the fields are hidden and not required (classic and block).
   - [ ] Given "Other" is chosen, then "Carrier name" appears and is required (up to 60 characters).
   - [ ] Given the account number is empty or only spaces, when they place the order, then it is refused with "Enter your carrier account number." at the field.
   - [ ] Given a number of 1 to 40 characters made of letters, digits, spaces and hyphens, then it is saved trimmed, otherwise as typed; given more than 40 characters or any other character, then it is refused with "The account number can use letters, digits, spaces and hyphens, up to 40 characters." (never cut silently).
   - [ ] Given a carrier value not in the store's list and not "Other", then it is refused with "Choose a carrier from the list."
   - [ ] Given a valid order, then it has one shipping line "Ship on my carrier account" with cost 0 and shipping tax 0; the item tax and the order total equal those of the same cart with WooCommerce's Free shipping method; the order note "Ships on the customer's carrier account (carrier: UPS)." is added, without the number.
   - [ ] Given a cart in two shipping packages where only one uses the method, then the fields are required, and both packages' lines are saved as WooCommerce does.
   - [ ] Given a cart that needs no shipping, then neither the method nor the fields appear.
   - [ ] Given the customer typed a number, then switched to another method and placed the order, then no carrier or number is saved on the order.
   - [ ] Given the browser's script is blocked on classic checkout, then the fields are shown with the hint "Only if you ship on your own carrier account" and the server still requires them only for the method.
3. **F3: Where the carrier and number are shown.**
   - [ ] Given a placed order, then the admin order screen has a box "Customer shipping account" with carrier and number; the store's New order email shows "Ship on customer's account: UPS, account 123-ABC"; the order-received page and the buyer's My Account order view show the same line, escaped, once each.
   - [ ] Given the customer's order emails (processing, completed, on hold, invoice), then neither the number nor the carrier appears in them.
   - [ ] Given another customer, then they cannot see the line (WooCommerce's own order-view check).
   - [ ] Given an order that did not use the method, then no line appears anywhere.
4. **F4: Staff edit and other plugins read.**
   - [ ] Given shop staff (`edit_shop_orders`) edit the carrier or number on the order screen and save, then the F2 rules apply, it is saved with a nonce, and the note "Customer shipping account changed." is added (no numbers in the note).
   - [ ] Given a user without `edit_shop_orders` posts the edit, then it is refused (403) and nothing changes.
   - [ ] Given `perfcsa_get_shipping_account( $order )`, then it returns `[ 'carrier' => key, 'carrier_name' => name, 'account_number' => number ]` or an empty array, after the filter `perfcsa_order_shipping_account`.
   - [ ] Given a plugin reads the order meta directly, then it finds `_perfcsa_carrier`, `_perfcsa_carrier_name` and `_perfcsa_account_number`.
5. **F5: Settings.**
   - [ ] Given `manage_woocommerce`, when the owner adds the method to a zone (WooCommerce → Settings → Shipping), then the instance settings are: title (default "Ship on my carrier account"), who may choose it (chosen roles, default none; or everyone including guests).
   - [ ] Given WooCommerce → Settings → Shipping → Customer shipping account, then the store-wide carrier list is editable: each row a name (up to 60 characters) and a ticked or unticked state; the starting list is UPS, FedEx, DHL Express, Purolator, Canada Post and USPS, with Order Tracking's keys (`ups`, `fedex`, `dhl`, `purolator`, `canada-post`, `usps`), and the owner may add up to 30 more (key `custom-<slug>`); "Other" is always offered.
   - [ ] Given every carrier is unticked, then the select shows only "Other".
   - [ ] Given a user without `manage_woocommerce`, then a hand-made settings post is refused by WooCommerce's own settings check.
   - [ ] Given a fresh install, then no zone has the method; nothing changes at checkout until the owner adds it.

## 9. Design

**Build order.** Milestone 1: `Lifecycle` (with the HPOS and block-checkout declarations and the WooCommerce 9.9.0 check), `Eligibility`, `Carriers`, `ShippingMethod` (F1, F5). Milestone 2: `AccountNumber`, `ServerCheck`, `BlockCheckout`, `ClassicCheckout`, `OrderMeta` (F2; §15 questions 1 and 3). Milestone 3: `Display`, `OrderScreen` and the public function (F3, F4; §15 question 2). Milestone 4: `Privacy`, uninstall and the multisite suite (§13, §14).

- **Components** (12, one job each; CORE excluded): `Lifecycle` (activation, requirements check including WooCommerce ≥ 9.9.0, uninstall, privacy-policy text), `Carriers` (the store-wide list with its defaults and the `perfcsa_carriers` filter; the only place the list lives; `src/Carriers.php`, its settings section is `src/Admin/CarrierSettings.php`), `Eligibility` (the one rule "may this customer choose this instance": mode, roles, filter), `ShippingMethod` (the `WC_Shipping_Method` subclass: instance settings, the 0-cost untaxed rate only when `Eligibility` allows), `AccountNumber` (clean and validate carrier, carrier name and number: the one place F2's rules live), `ServerCheck` (at order placement on both checkouts: if a chosen rate is ours, recheck eligibility and the fields; prints no HTML), `ClassicCheckout` (the fields' markup, the small show/hide script, reading the post), `BlockCheckout` (registers the three order-location fields with their conditional rules), `OrderMeta` (writes and reads our three meta keys, the order note, the public function), `OrderScreen` (the admin box and the edit), `Display` (order-received page, My Account order view, the store's New order email), `Privacy` (exporter and eraser).
- **CORE:** C1 (with the HPOS and block-checkout declarations), C2, C3, C8, C12, C13. No outside calls, no REST route of our own, no background job.
- **Block checkout.** The three fields are registered with `woocommerce_register_additional_checkout_field` on `woocommerce_init`, location `order`, so they are saved to the order and not to the customer. `required` and the inverse `hidden` use the JSON Schema rule "`cart.shipping_rates` contains an item matching `^perfcsa_account:`" (rate ids are `method_id:instance_id`); the carrier-name field adds "`checkout.additional_fields.performant-csa/carrier` is `other`". These rules exist since WooCommerce 9.9.0 (changelog: "Introduce conditional visibility and validation to Checkout additional fields", #56505) and are evaluated in the browser and on the server. Below 9.9.0 the plugin does not load and shows "Performant Customer Shipping Account needs WooCommerce 9.9 or later." on the Plugins screen; its supported floor (the current release and the one before) is already above that. `ServerCheck` checks again regardless of the schema (Must never 5). On `woocommerce_set_additional_field_value` the values are copied to our three meta keys, so both checkouts store the same keys (§15 question 1).
- **Classic checkout.** The fields are printed after the order notes; a script of under 2 KB shows them when a `perfcsa_account:` rate is chosen (on WooCommerce's `updated_checkout` event). `ServerCheck` hooks `woocommerce_after_checkout_validation` and reads the chosen methods from the post.
- **Templates** (STANDARDS N7, public API): `templates/checkout/account-fields.php`, `templates/order/shipping-account.php`, loaded with `wc_get_template()`, overridable in `<theme>/performant-customer-shipping-account/`.
- **Headless (DECISIONS row 133):** yes for the block path: the rate comes from the Store API's shipping rates and the fields travel as `additional_fields` in the Store API checkout request; the decisions live in `Eligibility`, `AccountNumber` and `ServerCheck`, which print no HTML. The classic fields are theme output only.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Store-wide carrier list | option `perfcsa_carriers` (autoload on; up to 36 rows) | the six carriers of F5, ticked | yes |
| Per-instance settings: `title`, `mode`, `roles` | WooCommerce's instance option `woocommerce_perfcsa_account_<n>_settings` | "Ship on my carrier account", roles, none | yes, with the zone method rows of `perfcsa_account` |
| An order's carrier key, carrier name, account number | order meta `_perfcsa_carrier`, `_perfcsa_carrier_name`, `_perfcsa_account_number` (HPOS or classic) | none | **no**, unless the owner ticks "Also remove shipping accounts from orders" (§14) |
| WooCommerce's own copy for block orders | order meta `_wc_other/performant-csa/<field>` (written by WooCommerce) | none | as the row above |
| Owner's choice to remove order data | option `perfcsa_remove_order_data` (`yes`/`no`, autoload off; read only at uninstall) | `no` | yes |
| Schema version | option `perfcsa_db_version` | set on activation | yes |

No custom table, no transient, no log.

- **Routes that carry our data** (no route of our own):

| Method and address | Who | Does | Refuses with |
| --- | --- | --- | --- |
| classic checkout post (`?wc-ajax=checkout`) with `shipping_method[]=perfcsa_account:<n>` and `perfcsa_carrier`, `perfcsa_carrier_name`, `perfcsa_account_number` | the customer | validates, places the order | not allowed: F1's message; bad fields: F2's messages; no order |
| `POST /wc/store/v1/checkout` with the rate selected and `additional_fields` | the customer | the same | the same messages |
| order screen save (F4) | `edit_shop_orders` and nonce | saves the edit | 403; F2 messages |
| settings saves (F5) | `manage_woocommerce` | saves | WooCommerce's own checks |

- **Hooks for developers** (public API, in the readme). Function `perfcsa_get_shipping_account( WC_Order|int $order ): array`. Filters: `perfcsa_customer_can_choose( bool $allowed, int $user_id, int $instance_id )`, `perfcsa_carriers( array $carriers )`, `perfcsa_order_shipping_account( array $account, WC_Order $order )`. Action: `perfcsa_order_placed( WC_Order $order, array $account )`. Order Tracking, or any plugin, may read the carrier list through `perfcsa_carriers` and the order's account through the function.
- **Admin UI.** No menu of our own: the instance settings are WooCommerce's zone method modal; the carrier list is a section under WooCommerce → Settings → Shipping; the box is on the order screen. No notice outside these screens.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Eligibility.php` | F1 | guest, customer (allowed and not), shop manager |
| `src/ShippingMethod.php` | F1, F2, F5 | guest, customer (allowed and not), administrator |
| `src/Carriers.php` | F2, F5 | customer, administrator |
| `src/AccountNumber.php` | F2, F4 | customer, shop manager |
| `src/ServerCheck.php` | F1, F2 | guest, customer (allowed and not) |
| `src/Checkout/ClassicCheckout.php`, `templates/checkout/account-fields.php`, `assets/classic-checkout.js` | F2 | customer (allowed) |
| `src/Checkout/BlockCheckout.php` | F2 | customer (allowed) |
| `src/OrderMeta.php` | F2, F4 | customer, shop manager |
| `src/Admin/OrderScreen.php` | F4 | shop manager, customer (refused) |
| `src/Display.php`, `templates/order/shipping-account.php` | F3 | customer, another customer, shop manager |
| `src/Privacy.php` | §13 | administrator |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page other than cart, checkout, order received or My Account order view (active vs inactive) | +0 queries, 0 bytes of our code (PR gate) | QUALITY.md §5 |
| Cart and checkout | +0 queries beyond WooCommerce's own option and user loads; classic checkout script under 2 KB; no script of ours on block checkout | a test counting queries on checkout with and without the plugin |
| Placing an order with the method | +1 write of the order's meta (saved with the order) and +1 note | a test on the checkout request |
| Order screen | +0 queries (meta comes with the order) | a test on the order screen |
| Background work | none | |

Time budgets are recorded in the nightly run and the release check, not a PR gate.

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix; WooCommerce current and previous, never below 9.9.0.
- Runs alongside: the conflict set; WooCommerce's own shipping methods and other shipping-method plugins (ours never hides theirs); checkout-field plugins, including Performant Checkout Fields (separate field ids, no shared logic); Performant Order Tracking (reads `perfcsa_carriers` if it wants the list); packing-slip and invoice plugins (read F4's function).
- Multisite: supported per site; settings and orders are per site.
- Block editor, shortcodes, widgets: not used. Classic checkout (shortcode) and block checkout both supported.
- WooCommerce: declares HPOS (`custom_order_tables`) and block checkout (`cart_checkout_blocks`) compatibility; never reads orders from the posts table directly.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, Must never 1 | PHPUnit `EligibilityTest` | default none, roles, everyone, filter, removed role, multisite per site |
| P1, F1, Must never 1, 5 | PHPUnit `ServerCheckTest` | a not-allowed user naming our rate on either checkout gets the refusal and no order |
| P1, F1 | Playwright `eligibility.spec` | guest and not-allowed customer do not see the method (classic and block); allowed customer does |
| P1, F1 | Playwright `forged-request.spec` | hand-made classic post and Store API request with our rate, as guest and not-allowed user, are refused |
| F2, P2, Must never 6 | PHPUnit `AccountNumberTest` | empty, spaces, 40 and 41 characters, disallowed characters, Unicode, trimming, unknown carrier, Other without a name |
| F2, P2 | Playwright `classic-checkout.spec`, `block-checkout.spec` | fields appear only with our method, are required, the order is placed with both values; switching away saves nothing |
| F2, P4, Must never 4 | PHPUnit `TotalsTest` | shipping line 0, shipping tax 0, totals equal Free shipping's, with tax on and off, prices incl. and excl. tax |
| F3, P3, Must never 3 | PHPUnit `DisplayTest` and Playwright `display.spec` | the line appears once in each F3 place; not in customer emails, notes, URLs or logs; another customer cannot see it |
| F4 | PHPUnit `OrderScreenTest`, `PublicApiTest` | edit with nonce and note; 403 without capability; function and filter as documented |
| F5 | PHPUnit `SettingsTest` | defaults, carrier list caps, unticked carriers, capability |
| Must never 2 | PHPUnit `NoNetworkTest` | a static scan and a run with the HTTP API blocked find no outbound call |
| Must never 7 | budget test | §10 page-load budget |
| §13 | PHPUnit `PrivacyTest` | export lists carrier and number; erase removes our keys and WooCommerce's `_wc_other/performant-csa/*` copies |
| §14 | PHPUnit `LifecycleTest` | the plugin does not load below WooCommerce 9.9.0 and shows the notice; activation stores only the schema version; uninstall with and without the remove box |

Edge cases to test: a zone with the method twice (two instances, different roles); a cart where shipping is recalculated after the address changes zone; a coupon for free shipping alongside our method; local pickup chosen (fields hidden); an admin-created order (no fields required, staff may add them in F4); a refund; a customer deleted after ordering; HPOS on and off; the plugin network-activated; a theme overriding the template; a number pasted with a leading space.

## 13. Privacy, security and outside connections

- **External requests:** none. The readme's "External services" section says so. Nothing is ever sent to us.
- **Personal data stored:** the carrier and account number on the order. The number usually identifies a business, but can identify a person, so it is treated as personal data. WooCommerce's order exporter includes it (filter `woocommerce_privacy_export_order_personal_data_meta`); when WooCommerce's eraser anonymises an order (`woocommerce_privacy_remove_order_personal_data`), our three keys and WooCommerce's `_wc_other/performant-csa/*` copies are removed. Nothing is stored on the customer. The privacy-policy text says this.
- **Where the number goes:** the order screen, the store's New order email, the order-received page and the buyer's own order view. Not in customer emails, order notes, URLs or logs.
- **Capability, nonce, sanitisation, escaping:** edits need `edit_shop_orders` and a nonce; settings need `manage_woocommerce`. Values are cleaned by `AccountNumber` on input and escaped on output in every template.

## 14. Install, upgrade, deactivate, uninstall

- **Install / activation:** activation stores the schema version only and adds nothing to any zone. On each load the plugin checks WordPress, PHP and WooCommerce ≥ 9.9.0; if one is not met, the plugin shows a notice on the Plugins screen and does not load (no method, field or display).
- **Upgrade:** `perfcsa_db_version` compared on each admin page load; no migration in v0.1; settings are never reset.
- **Deactivate:** the method disappears from checkout (WooCommerce skips an unknown method); orders keep their data; zone rows stay, so reactivating restores the method.
- **Uninstall:** removes `perfcsa_carriers`, `perfcsa_db_version`, every `perfcsa_account` row in the zones and its instance options. Order data stays (shipping records) unless "Also remove shipping accounts from orders" was ticked on the plugin's settings section; then our keys and the `_wc_other/performant-csa/*` copies are removed in batches of 200 orders. Multisite: per site.

## 15. Open questions

1. **Copying block values to our keys.** Confirm `woocommerce_set_additional_field_value` fires for order-location fields on the block checkout in the two supported WooCommerce versions, and that the values can be read in `ServerCheck` before the order is saved. Fallback: read them with `CheckoutFields::get_field_from_object()` after placement. Resolved by the developer in the first block-checkout issue. **Answer (WooCommerce 11.4):** the action fires, with the `WC_Order`, once per field, before WooCommerce writes its own `_wc_other/…` copy, and also when an admin edits the fields, with no fixed order between fields. `BlockCheckout` therefore does not use it. It reads the three stored values together on `woocommerce_store_api_checkout_update_order_from_request` (priority 20, after `ServerCheck`, before WooCommerce's save) and writes our keys once with `OrderMeta::apply()`; for an order without our rate it deletes our keys and the three `_wc_other/performant-csa/*` copies there. The fields must be registered on `woocommerce_init` on every request: registered later (on `wp`), the block's browser code sends no value for them. `Carriers::stored()` skips `get_option()` when the option is not in the autoloaded set, so that registration adds no front-end query. `ServerCheck` reads a field from the request, or from the draft order's `_wc_other/` meta when the request leaves it out.
2. **WooCommerce's own display of additional fields.** WooCommerce may already show order-location fields on the order screen, the confirmation or emails. Confirm where, in the two supported versions; our display must not repeat it (F3's "once"), and the number must not reach customer emails (F3). If WooCommerce puts it in customer emails and offers no filter to stop it, the developer says so on the issue before building F3. Resolved by the developer. **Answer (WooCommerce 11.4):** WooCommerce prints order-location fields on the order-received page and My Account order view (`CheckoutFieldsFrontend::render_order_other_fields`, `AdditionalFields` block), and in every email, the store's and the customer's (`WC_Emails::additional_checkout_fields`), each filtered by the field option `show_in_order_confirmation` (default true). `BlockCheckout` registers our three fields with it set to false, so each F3 place shows only our line and customer emails get nothing; no `needs-human` was needed. The admin order screen (`CheckoutFieldsAdmin`) has no such option, but it adds its fields through `woocommerce_admin_shipping_fields` (priority 10), so `OrderScreen` removes our three entries there (priority 20) and its box is the only place they show. WooCommerce keys those entries by the unprefixed field id (`performant-csa/account-number`) and carries the `_wc_other/` prefix only in each entry's `id`, so the filter matches both (issue #80; `OrderScreenTest::test_block_fields_hidden`). `Display` prints on `woocommerce_order_details_after_order_table` and, for the `new_order` email only, on `woocommerce_email_order_meta`; `DisplayTest` seeds a block order to prove each place shows the line once.
3. **The `contains`/`pattern` rule in both engines.** Confirm the rule in §9 is accepted by WooCommerce's browser and server engines without `_doing_it_wrong()`. Fallback: an `enum` of the method's instance rate ids, built when the zones change. Resolved by the developer. **Answer (WooCommerce 11.4):** the `contains`/`pattern` rule is used, the fallback is not needed; registration raises no `_doing_it_wrong()` (`BlockCheckoutTest`) and `block-checkout.spec` shows the fields appear and hide in the browser.

## 16. Sources

Read on 2026-12-25:
- Factory `research/performant-ship-on-account.md` (plugin figures, searches, risks).
- WooCommerce, [Additional checkout fields](https://github.com/woocommerce/woocommerce/blob/trunk/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields.md) (trunk): locations, `required` and `hidden` as JSON Schema, the document object's `cart.shipping_rates` (`method_id:instance_id`), the `pattern` keyword's two engines, meta keys `_wc_other/`, `woocommerce_set_additional_field_value`.
- WooCommerce [changelog.txt](https://github.com/woocommerce/woocommerce/blob/trunk/changelog.txt): 9.9.0 (2025-06-02) "Introduce conditional visibility and validation to Checkout additional fields" (#56505); latest 11.4.1 (2026-12-17).
- WooCommerce `includes/class-wc-privacy-exporters.php` and `class-wc-privacy-erasers.php` (trunk): the filter and action named in §13.
- WordPress.org plugin API for the installs, dates and ratings in §4 (via the research).
