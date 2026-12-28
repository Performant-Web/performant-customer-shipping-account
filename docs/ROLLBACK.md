# Rolling back Performant Customer Shipping Account

Version 0.1.0 is the first release, so there is no earlier plugin zip to go back to. For 0.1.0, rolling back means deactivating the plugin (or deleting it, below) and, if you need the store exactly as it was, restoring the site from a backup taken before the install.

Later releases: attach the previous version's zip to the release, then install it over the current one (Plugins → Add New → Upload, or replace the folder). Settings and order data are kept across versions, so an older zip reads the same options and order meta. Check the release notes for anything a version says it changes.

## What deactivating does

- The plugin stops loading. Its shipping method, checkout fields, server checks, order screen box, order-received and My Account lines, the New order email line, and the carrier settings section all disappear.
- Nothing is removed. Zone rows for "Ship on my carrier account" stay, so reactivating restores the method as it was.
- An order placed with the method keeps its carrier and account number. They stay visible to anything that reads order meta, but the plugin no longer shows them.
- The plugin has no deactivation hook, no scheduled events and no background jobs, so deactivation leaves nothing running.

While deactivated, a checkout that still lists the method gets no rate for it, so customers cannot pick it.

## What the plugin leaves in the database

| Where | What | Removed by deactivating? | Removed when deleted, by default? | Removed when deleted with "Also remove shipping accounts from orders" ticked? |
| --- | --- | --- | --- | --- |
| Option `perfcsa_carriers` | the carrier list | no | yes | yes |
| Option `perfcsa_db_version` | schema version | no | yes | yes |
| Option `perfcsa_remove_order_data` | your tick box choice | no | yes | yes |
| Option `woocommerce_perfcsa_account_<n>_settings` (one per zone method) | title, who may choose, roles | no | yes | yes |
| Rows in WooCommerce's zone methods table with method `perfcsa_account` | the method in each zone | no | yes | yes |
| Order meta `_perfcsa_carrier`, `_perfcsa_carrier_name`, `_perfcsa_account_number` (HPOS or posts meta) | carrier and account number on each order | no | no | yes |
| Order meta `_wc_other/performant-csa/*` (WooCommerce's copy of the three checkout fields) | the same values as WooCommerce saves them | no | no | yes |

No custom table, transient, cron event or log file is created.

## What deleting the plugin does

Deleting the plugin runs `uninstall.php` on each site of a multisite network. For each site it:

1. If "Also remove shipping accounts from orders" was ticked on WooCommerce → Settings → Shipping → Customer shipping account, removes the three order meta keys and the `_wc_other/performant-csa/*` copies from every order, 200 orders at a time.
2. Deletes the options `perfcsa_remove_order_data`, `perfcsa_carriers` and `perfcsa_db_version`.
3. Deletes each zone's `perfcsa_account` method row and its `woocommerce_perfcsa_account_<n>_settings` option.

Order shipping lines and totals are never changed. Order data stays unless the tick box was on, so back up first if you might want it later.

If WooCommerce is already removed when the plugin is deleted, the zone rows find no table and are skipped, and the options are still removed. Order meta is still removed from the posts meta table if the tick box was on, because that table always exists.

## Before you roll back

1. Take a database backup. Deleting with the tick box on cannot be undone.
2. Note which orders used the method if staff rely on the account numbers: they are on each order's screen box and in the New order email.
3. If you deleted the plugin without the tick box and want the data back, restore the database backup; the order meta is not kept anywhere else.
