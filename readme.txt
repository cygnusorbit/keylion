=== KeyLion - License Manager for WooCommerce ===
Contributors: keylion
Tags: license keys, woocommerce, software licensing, activation, updates
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.05
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell software license keys with WooCommerce. Keys are issued when an order is paid, activated per site, and protected with signed responses.

== Description ==

KeyLion turns a WooCommerce product into a licensed product. When an order is paid, the customer gets a license key by email, on the thank-you page and in My Account.

* One key per order line, issued exactly once, even if WooCommerce fires its hooks twice.
* Each product tier (a WooCommerce variation) has its own activation limit, expiry and key format.
* Use generated keys or import keys you already own.
* Activate and deactivate sites through a REST API. Staging sites can be free.
* Upload plugin or theme zips; KeyLion reads the version and offers updates to licensed sites through the normal WordPress updater.
* Every API answer is signed with Ed25519, so a client can prove it is talking to your store.
* Flags keys that look shared and lets you disable them in one click.
* Refunds and cancellations disable the matching keys.
* Works with High-Performance Order Storage and the block checkout.

KeyLion does not contact any outside server. Everything runs on your own site.

== Installation ==

1. Install and activate WooCommerce.
2. Upload KeyLion to the `/wp-content/plugins/` folder and activate it.
3. Open KeyLion in the admin menu and add your first product.

== Frequently Asked Questions ==

= Does KeyLion send data to you? =
No. KeyLion makes no outside requests of its own.

= Where are the keys stored? =
In your database, encrypted. Add a `KEYLION_SECRET` constant to wp-config.php to keep the secret out of the database.

= How do I protect my own plugin? =
Copy `sdk/keylion-sdk.php` into the plugin you sell and register it. The SDK is plain, readable code.

== Changelog ==

= 0.1.05 =
* Fixed Plugin Release

= 0.1.04 =
* Fixed Plugin Release

= 0.1.03 =
* New: keylion_before_notices action, so add-ons can show a notice bar at the top of KeyLion screens.

= 0.1.02 =
* First Dev

= 0.1.01 =
* First Dev

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.1.03 =
Adds a hook that lets KeyLion Pro show its activation reminder inside KeyLion screens.

= 0.1.01 =
First development release.
