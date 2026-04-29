# Changelog

All notable changes to WooMonogram will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] — 2026-04-29

### Changed
- **Renamed plugin from Fernco Monogram to WooMonogram** for general distribution. All function names, constants, ACF keys, postmeta keys, form input names, cart item keys, CSS classes, JS globals, and language file names use the new `woomonogram` prefix.
- Plugin slug, text domain, and WPML String Translation context all changed to `woomonogram`.

### Added
- WordPress core gettext support via bundled `.po`/`.mo` files in `languages/`. UI strings now translate via standard WordPress i18n when WPML is inactive.
- Required-plugins check: refuses activation when WooCommerce or ACF is missing, with admin error notice.
- Recommended-plugins check: dismissible warning when WPML, WPML String Translation, or WCML is missing, listing what features become unavailable.
- One-time admin-triggered migration from legacy Fernco Monogram data: copies all `_fernco_*` postmeta to `_woomonogram_*` keys and updates WPML String Translation context. Cleanup of legacy data is a separate manual step.
- Second internal migration step that renames secondary-currency surcharge meta keys from `_woomonogram_price_{CURRENCY}` to `_woomonogram_surcharge_{CURRENCY}` to resolve a WCML/ACF meta-key collision. Idempotent. Old keys preserved for rollback.
- English (en_US) and Turkish (tr_TR) translation files.
- `wpml-config.xml` so WPML automatically copies master-controlled monogram fields and treats position labels as translatable. No manual admin setup required.
- Translation-product admin notice and link back to the original-language product where monogram settings are managed.
- Cart price breakdown: monogrammed cart items show `base price` and `+ surcharge Monogram price` on separate lines instead of the combined total.
- "Remove monogram" link inside the cart price column. AJAX-driven, returns refreshed fragments without a page reload.
- Cart and checkout subtotal breakdown showing base + surcharge multiplied by line quantity.
- Order details page, customer order confirmation email, and admin new-order email line subtotal show the same breakdown for transparency. Admin order edit screen left untouched to avoid disrupting WooCommerce's admin layout.
- Currency-aware admin product list column showing all configured surcharges side by side (e.g. `$38 / ₺1,230`).

### Refactored
- Frontend CSS and JS extracted from inline blocks into proper enqueued asset files.
- Frontend assets now enqueue only on monogram-enabled product pages, conditional on `is_product()` and the per-product monogram toggle.
- Asset versioning via the `WOOMONOGRAM_VERSION` constant.
- Plugin bootstrap gated on `plugins_loaded` priority 20 — hooks register only after dependency checks pass.
- WCML manual-currency surcharge save uses WCML's native POST shape (`_custom_woomonogram_surcharge[USD]`) via a small targeted handler instead of a JS fallback.
- Manual surcharge lookup simplified to a single canonical-key read with one fallback to currency-rate conversion.

### Removed
- Inline `<style>` blocks, inline `<script>` blocks, and per-element `style="..."` attributes from the render function.
- Dynamic per-currency ACF backup fields (single source of truth: ACF for default currency, WCML for secondary currencies).
- Hidden JS field, recursive POST scanner, and admin-footer hydration script left over from earlier WCML save attempts.
- Unused helper `fernco_get_wcml_currencies()` (was a fragile WCML internal-options scrape).

### Fixed
- WCML manual currency surcharges no longer save as empty values. Root cause was conditionally registering the WCML custom-price field based on ACF state — WCML uses the same field list at render and save time, so conditional registration broke the save pipeline. Now unconditional.
- PHP 8.3 fatal in WCML's `class-wcml-custom-prices-ui.php` caused by a meta-key collision: ACF stores `_woomonogram_price` as a field-tracking row containing the field key as a string, while WCML's manual-prices UI tried to multiply that value as a number. Resolved by renaming the integration meta keys from `_woomonogram_price_{CURRENCY}` to `_woomonogram_surcharge_{CURRENCY}` (handled by the second migration step).
- Translation-product ACF metabox is now properly hidden via `remove_meta_box` on `add_meta_boxes_product`. Previous `acf/load_field_group` with `active=false` didn't actually remove already-located metaboxes.
- `acf/validate_save_post` validation hook now registers at file top level instead of inside the `plugins_loaded` priority 20 bootstrap; the bootstrap fires too late for save validation.
- ACF position image fields now use empty labels with instructions HTML containing a span ID, paired with admin JS that applies `role="group"` and `aria-labelledby` for correct accessibility tree structure.
- Position 1 layout glitch resolved by setting `'wrapper' => array('width' => '100')` on the section header field.
- Monogram ACF field group is hidden on translated products so settings remain master-controlled.
- ACF position-pair validation now targets the actual `acf[field_key]` input name for better inline error placement.

## [1.x] — Pre-2.0.0

Internal-use Fernco Monogram releases. Not publicly distributed.
