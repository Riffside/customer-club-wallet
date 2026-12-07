=== Customer Club Wallet ===
Contributors: mamadflat
Tags: woocommerce, wallet, store credit, loyalty, customer club
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 7.4
WC requires at least: 8.3
WC tested up to: 10.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An auditable wallet and store-credit plugin for WooCommerce, with optional Customer Club integration.

== Description ==

Customer Club Wallet provides wallet balances and optional classic-checkout spending independently from Customer Club core.

It requires WooCommerce. Customer Club 2.0.0 or newer is optional and enables point-to-wallet conversion. All money is stored in integer minor currency units and all built-in wallet changes use immutable idempotent events.

== Installation ==

1. Install and activate WooCommerce.
2. Upload and activate Customer Club Wallet.
3. Open Club Wallet in WordPress administration and enable only the required modules.
4. Optionally install Customer Club 2.0.0 or newer to enable point conversion.

== Frequently Asked Questions ==

= Does deleting Customer Club delete wallet data? =

No. Customer Club no longer owns wallet options or tables. This add-on owns its own data lifecycle.

= Does uninstall delete wallet data? =

Not by default. Administrators must explicitly enable wallet data removal before deleting the plugin.

= Does this release move existing data automatically? =

No. The plugin recognizes its own wallet table names, but automatic migration is deliberately excluded. Site owners can transfer existing data separately.

= How can I display the current balance? =

Use `[customer_club_wallet_balance]`. It returns content only for a signed-in customer.

= Are Cart and Checkout Blocks supported? =

Not yet. Wallet checkout spending currently targets classic WooCommerce checkout.

== Changelog ==
= 1.0.1 =
General-purpose public packaging and bilingual documentation.

= 1.0.0 =
* Extract wallet balances, conversion, checkout spending, restoration, adapters, and reports into an independent add-on.
* Run with WooCommerce alone and enable Customer Club conversion only when a compatible core is active.
* Add a private My Account endpoint, balance shortcode, privacy guidance, and data export support.
* Preserve all wallet data on deactivation and by default on uninstall.
* Deliberately omit automatic data migration so administrators control their own deployment.
