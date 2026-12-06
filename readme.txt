=== KeyLion - License Manager for WooCommerce ===
Contributors: keylion
Tags: license keys, woocommerce, software licensing, activation, updates
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.07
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

= 0.1.07 =
* New: multilingual stores. With WPML, a translated product or tier uses the original product's license settings and keys, so translated orders always get a key and translated tiers are not blocked from sale.
* Feature set at this release (V1): a key for every paid order line, issued exactly once; keys in the order email, order note, thank-you page and My Account; products and tiers with their own activation limit, expiry and key format; generated or imported keys; per-site activations that customers can free themselves; a signed REST API to activate, deactivate, check and get the latest version; release management with version history and rollback; signed, short-lived download links; a WordPress client SDK; refunds, partial refunds and cancellations that update keys; shared-key detection; an activity log; add-on hooks; High-Performance Order Storage and block checkout support.

= 0.1.06 =
* New: any version on the Releases page can be deleted, including the current one. Deleting the current version makes the newest remaining version current, so sites are never offered a deleted release. Deleting the only version leaves the product with no update to serve until you upload a new zip.
* New: Releases > Version history has a "Name" column before Version. It shows the folder name inside each uploaded zip, so you can see at a glance which plugin or theme folder a release installs into. It shows a dash when the zip has no single top folder.

= 0.1.05 =
* Maintenance release: no code changes. The version was raised to match KeyLion Pro 0.1.05.

= 0.1.04 =
* Fix: a release zip whose top folder differs from the product's earlier releases (or from the plugin path or theme folder set on the product) is now refused with a clear message, so it can no longer install as a second plugin next to the original.
* Change: the upload review screen runs the same folder check before anything is published.

= 0.1.03 =
* New: keylion_before_notices action, so add-ons can show a notice bar at the top of KeyLion screens.
* Change: the tiers editor on the product screen is laid out in an aligned four-column grid with full-width fields, and stacks into one column on narrow screens.
* Change: the generator add and edit form uses an aligned grid instead of stacked fields of mixed widths.

= 0.1.02 =
* First Dev

= 0.1.01 =
* First Dev

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.1.07 =
Adds WPML support: translated products now use the original product's license settings. Keys, activations and releases are kept.

= 0.1.06 =
Adds a Name column to the Releases page, showing each zip's folder name.

= 0.1.04 =
Release uploads are now refused when the zip folder does not match the product's earlier releases.

= 0.1.03 =
Adds a hook that lets KeyLion Pro show its activation reminder inside KeyLion screens.

= 0.1.01 =
First development release.
