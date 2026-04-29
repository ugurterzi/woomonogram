=== WooMonogram ===
Contributors: ugurterzi
Tags: woocommerce, monogram, initials, personalization, wpml, wcml
Requires at least: 6.0
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds optional or required monogram initials and position choices to WooCommerce products. WPML and WCML aware.

== Description ==

WooMonogram lets WooCommerce store owners offer monogram or initials customization on any product, with translation and multi-currency support out of the box.

**Features**

* Per-product monogram toggle (optional or required input)
* Up to 4 position options per product, each with a label and diagram image
* Surcharge added at cart level (does not modify stored product price)
* Cart, checkout, order, and email show a clean price breakdown
* "Remove monogram" link in cart for customers who change their mind
* Currency-aware admin product list column displays all configured surcharges
* WPML String Translation aware with bundled wpml-config.xml for auto-sync
* Translation products inherit master settings automatically
* WCML aware (manual per-currency surcharges)
* WordPress core gettext fallback when WPML inactive
* Front-end assets enqueued only on monogram-enabled product pages
* Object cache and WP Rocket aware

**Required plugins**

* WooCommerce
* Advanced Custom Fields (Free or Pro)

**Recommended plugins (graceful degradation if missing)**

* WPML Multilingual CMS
* WPML String Translation
* WPML Multilingual & Multicurrency for WooCommerce (WCML)

== Installation ==

1. Upload the `woomonogram` folder to `/wp-content/plugins/`.
2. Activate WooMonogram through the Plugins menu in WordPress.
3. Edit any product to find the "Monogram / Initials Feature" section.

If you upgrade from Fernco Monogram, an admin notice will guide you through the one-time data migration.

== Frequently Asked Questions ==

= Does it work without WPML? =

Yes. UI strings load from the bundled `.po`/`.mo` files based on site locale. WPML, when active, provides per-language admin overrides on top.

= Does it work without WCML? =

Yes. The default-currency surcharge works without WCML. With WCML active, you can set manual per-currency surcharges through WCML's manual-prices UI.

= How is the surcharge applied? =

The surcharge is added to the product's price at cart level via `woocommerce_before_calculate_totals`. It does not modify the product's stored price, so it doesn't interfere with sale prices, scheduled prices, or other plugins reading the product price.

= Can customers remove the monogram after adding to cart? =

Yes. There's a "Remove monogram" link inside the cart price column. It strips the monogram from the cart item without removing the product itself. The cart updates via AJAX without a page reload.

= Will I see the breakdown in order emails? =

Yes. The base price and monogram surcharge appear separately on the customer order page, customer confirmation email, and admin new-order email. The admin order edit screen keeps the standard combined view to avoid disrupting WooCommerce's admin layout.

= Can I use it for variable products? =

The current version supports simple products. Variable product support is on the roadmap.

== Screenshots ==

1. Product edit screen — monogram settings panel
2. Storefront — monogram input with position picker
3. Cart — surcharge displayed per item

== Changelog ==

= 2.0.0 =
* Renamed from Fernco Monogram to WooMonogram for general distribution.
* Added cart, checkout, order, and email price breakdowns showing base + monogram price separately.
* Added "Remove monogram" AJAX link inside the cart price column.
* Added bundled wpml-config.xml for automatic WPML field-sync configuration.
* Added currency-aware admin product list column showing all configured surcharges side by side.
* Added translation-product admin notice with link back to the master product.
* Added WordPress core gettext support (.po/.mo) alongside WPML String Translation.
* Added required + recommended plugin dependency checks with admin notices.
* Added one-time data migration from legacy Fernco data, plus a second internal migration for meta-key rename. Both idempotent, both with rollback safety.
* Refactored frontend CSS/JS to enqueued asset files; no inline styles or scripts.
* Frontend assets enqueue only on monogram-enabled product pages.
* Fixed a WCML save-pipeline regression where conditional field registration broke saves.
* Fixed a PHP 8.3 fatal in WCML's manual-prices UI caused by a meta-key collision with ACF's internal field tracking. Resolved by renaming integration meta keys.
* Fixed translation-product metabox visibility (now properly hidden via remove_meta_box).
* Fixed several ACF accessibility issues on the position-pair fields.

= 1.x =
Internal-use Fernco Monogram releases. Not publicly distributed.

== Upgrade Notice ==

= 2.0.0 =
First public release. Sites upgrading from Fernco Monogram will see a migration prompt — review the migration notes in the README before clicking through.
