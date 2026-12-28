=== KeyLion - License Manager for WooCommerce ===
Contributors: keylion
Tags: license keys, woocommerce, software licensing, activation, updates
Requires at least: 6.2
Tested up to: 7.1.5
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.16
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
Copy `sdk/keylion-sdk.php` into the plugin you sell and register it. The SDK is plain, readable code. For a free plugin hosted on your own store, register it with `'free' => true` to skip the license key.

== Changelog ==

= 0.1.16 =
* New: the client SDK has a free mode. Register a free plugin with 'free' => true and it checks for updates with no license key and no license screen. It needs the KeyLion Free Updates add-on on your store.

= 0.1.15 =
* Change: a license is flagged only when it goes past the number of sites it allows. Unlimited licenses are never flagged, and other failed requests no longer count.
* Change: removed the "different sites in 7 days" setting. Each license's own site limit is used instead.
* New: Product column in the logs.
* Change: the "License deleted" log entry records the product.

= 0.1.14 =
* Fix: saving an existing product in KeyLion keeps its status. A private or draft product is no longer published.

= 0.1.13 =
* New: search box at the top of every KeyLion screen for pages, products, licenses, sites, releases, generators and logs.
* New: choose or add WooCommerce categories on the KeyLion product screen.
* New: "What this key also unlocks" is grouped by category, collapsible, with a switch to select a whole category.
* New: "Updated" date column and a "Hide $0.00 Product" switch on the Products screen.
* Change: the current tab is shown in the brand color, and the Releases product menu has a label.

= 0.1.12 =
* Fix: a license for a tiered product now unlocks the add-ons ticked on the product. Already saved products are corrected without saving them again.
* Change: the KeyLion menu sits directly under WooCommerce.

= 0.1.11 =
* New: long dropdowns in the KeyLion admin, such as "Assign to", have a search field and a short, scrolling list.
* Change: on the Dashboard, "Setup health" and "Connect your software" sit side by side on wide screens.
* Change: on the Products screen, product names line up with the category name.
* Fix: the license key "Show" button changes to "Hide" while the key is visible.

= 0.1.10 =
* New: the Products screen groups your products by WooCommerce product category. Click a category to collapse it; your browser remembers which ones you closed.
* Change: the Products screen lists all products on one page, so a category is never split.

= 0.1.09 =
* Fix: publishing a pre-release version now says it was saved and is not the current release, instead of saying it is the current release.
* Change: the WordPress side menu is shorter. Tools, Logs, Theme and add-on pages are no longer listed there; open them from KeyLion's own navigation.

= 0.1.08 =
* Design: on a product, "What do you sell?" now says that themes and web apps (for example Next.js) are supported.
* Design: the KeyLion logo is the default logo in the admin header, and the KeyLion icon is the menu icon.
* New: two hooks for add-ons that offer pre-release versions. keylion_release_is_current lets an add-on keep a new upload from becoming the current release, and keylion_update_release lets it offer a different version to a license (for example a beta it opted in to). Nothing changes unless an add-on uses them. The KeyLion Betas add-on needs this release.
* Fix: add-on pages: text inside table cards now has side padding, long dropdown labels fit, sub-headings in table cards are styled, and the Save row has the same spacing as a card.
* Change: add-on pages (All Access, Upgrades, Reports and the rest) now sit in a second row of tabs under the main tab bar. The row shows on the Add-ons page and on every add-on page.

= 0.1.07 =
* Fix: the client SDK (sdk/keylion-sdk.php) no longer offers an older version as an update. It compares the store's version with the installed one.
* Fix: the client SDK can update a plugin on the same site that runs your store. The file is downloaded and checked before WordPress enters maintenance mode.
* Change: the client SDK now says why an update could not be downloaded (no key saved, license not active, store refused, store in maintenance) instead of always blaming the license.
* New: the client SDK refreshes when you click "Check again" on Dashboard > Updates, and has a form() method so a plugin can show the license form inside its own screen.
* Change: tested with WordPress 7.1.5 and WooCommerce 11.3.
* New: rolling back to a version or deleting one now tells add-ons on the same site (KeyLion Pro uses this to refresh its update notice at once).
* New: KeyLion > Releases has an "Update check wait time" setting (5 minutes to 24 hours, default 15). Customer sites running KeyLion Pro 0.1.09 or later wait this long before asking your store for the latest version again.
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

= 0.1.16 =
Adds a free mode to the client SDK for plugins that need updates without a license key.

= 0.1.15 =
Licenses are now flagged only when they go past their own site limit.

= 0.1.14 =
Important if you have private or draft products: saving one in KeyLion no longer publishes it.

= 0.1.13 =
Adds a search box, product categories on the product screen and grouped add-on switches.

= 0.1.12 =
Important if you sell tiers that unlock add-ons: license keys on a tier now unlock the right add-ons.

= 0.1.08 =
Add-on pages move to a second row of tabs under the main tab bar. Nothing else changes.

= 0.1.07 =
Copy the new sdk/keylion-sdk.php into the plugins you sell to get the update fixes. Adds WPML support (translated products use the original product's license settings) and an update check wait time setting on KeyLion > Releases. Keys, activations and releases are kept.

= 0.1.06 =
Adds a Name column to the Releases page, showing each zip's folder name.

= 0.1.04 =
Release uploads are now refused when the zip folder does not match the product's earlier releases.

= 0.1.03 =
Adds a hook that lets KeyLion Pro show its activation reminder inside KeyLion screens.

= 0.1.01 =
First development release.
