<?php
/**
 * WooMonogram
 *
 * Plugin Name: WooMonogram
 * Plugin URI: https://triceps.com.tr/
 * Description: Adds optional or required monogram initials and position choices to WooCommerce products. WCML and WPML aware.
 * Version: 2.0.0
 * Requires Plugins: woocommerce, advanced-custom-fields
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Author: Ugur Terzi
 * Author URI: https://triceps.com.tr/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woomonogram
 * Domain Path: /languages
 *
 * Stack: WooCommerce, Advanced Custom Fields, optional WPML/WCML.
 *
 * HOW TO INSTALL:
 *   Paste this file into /wp-content/plugins/woomonogram/woomonogram.php
 *   Then activate it from Plugins > Installed Plugins.
 *   (Or paste into your child theme's functions.php — plugin is cleaner.)
 *
 * STEP SUMMARY:
 *   0. Dependency check on activation and on every admin load.
 *      Required: ACF + WooCommerce (plugin refuses to bootstrap if missing).
 *      Recommended: WPML, WPML String Translation, WCML (yellow notice if missing,
 *      plugin still works with reduced features).
 *   1. ACF field group is registered via PHP (no manual UI setup needed).
 *   2. Admin enables monogram per product and fills in price, chars, positions.
 *   3. Frontend reads ACF fields and renders the form.
 *   4. Frontend CSS/JS live in assets/ and are enqueued conditionally.
 *   5. Secondary-currency surcharges are stored through WCML manual prices
 *      as _woomonogram_surcharge_{CURRENCY}.
 *   6. Cart saves all data, price is adjusted via WCML-aware filter.
 *   7. All dynamic strings are registered with WPML for translation.
 *   8. Object cache is purged on product save.
 *   9. UI strings are translatable via standard WordPress .po/.mo files in
 *      the languages/ directory. WPML String Translation, when active,
 *      provides per-language admin overrides on top of the .mo translations.
 *   10. One-time admin migration copies legacy Fernco Monogram postmeta and
 *       WPML String Translation context to WooMonogram keys on request.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'WOOMONOGRAM_VERSION', '2.0.0' );

// Use this for plugin path/URL helpers inside includes; __FILE__ there points to the include file.
define( 'WOOMONOGRAM_FILE', __FILE__ );

require_once __DIR__ . '/includes/dependencies.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/migrations.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/assets.php';
require_once __DIR__ . '/includes/wpml.php';
require_once __DIR__ . '/includes/wcml.php';
require_once __DIR__ . '/includes/acf-fields.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/cache.php';

// Load function definitions before registering hooks. Activation hooks must remain in
// this root plugin file so __FILE__ resolves to the main plugin file.
// These hooks intentionally register at the top level. Dependency/admin notices,
// activation handlers, migration handlers, translation-product metabox handling,
// and ACF validation need to run before or outside the bootstrap dependency gate.
register_activation_hook( __FILE__, 'woomonogram_activate' );
register_activation_hook( __FILE__, 'woomonogram_run_internal_migrations' );
add_action( 'plugins_loaded', 'woomonogram_bootstrap', 20 );
add_action( 'admin_notices', 'woomonogram_dependency_notice' );
add_action( 'admin_notices', 'woomonogram_recommended_notice' );
add_action( 'admin_notices', 'woomonogram_migration_notice' );
add_action( 'admin_notices', 'woomonogram_migration_result_notice' );
add_action( 'admin_notices', 'woomonogram_translation_product_notice' );
add_action( 'admin_post_woomonogram_migrate', 'woomonogram_handle_migrate' );
add_action( 'admin_post_woomonogram_cleanup', 'woomonogram_handle_cleanup' );
add_action( 'add_meta_boxes_product', 'woomonogram_remove_metabox_on_translations', 99 );
add_action( 'acf/validate_save_post', 'woomonogram_validate_position_pairs' );

function woomonogram_bootstrap() {
    if ( ! empty( woomonogram_check_dependencies() ) ) {
        return;
    }

    woomonogram_run_internal_migrations();

    add_filter( 'wcml_custom_prices_fields', 'woomonogram_add_wcml_custom_price_field', 10, 2 );
    add_filter( 'wcml_custom_prices_fields_labels', 'woomonogram_add_wcml_custom_price_field_label', 10, 2 );
    add_filter( 'wcml_product_custom_prices', 'woomonogram_load_wcml_custom_prices_value', 10, 3 );
    add_action( 'woocommerce_process_product_meta', 'woomonogram_save_monogram_currency_prices', 90, 1 );
    add_action( 'init', 'woomonogram_load_textdomain' );
    add_action( 'acf/init', 'woomonogram_register_monogram_field_group' );
    add_action( 'acf/save_post', 'woomonogram_register_wpml_strings', 20 );
    add_action( 'admin_enqueue_scripts', 'woomonogram_enqueue_admin_assets' );
    add_action( 'wp_enqueue_scripts', 'woomonogram_enqueue_monogram_assets' );
    add_action( 'woocommerce_before_add_to_cart_button', 'woomonogram_render_monogram_fields', 15 );
    add_filter( 'woocommerce_add_cart_item_data', 'woomonogram_save_cart_data', 10, 3 );
    add_filter( 'woocommerce_add_to_cart_validation', 'woomonogram_validate_initials', 10, 3 );
    add_action( 'woocommerce_before_calculate_totals', 'woomonogram_add_monogram_price', 20, 1 );
    add_filter( 'woocommerce_cart_item_price', 'woomonogram_render_cart_item_price', 10, 3 );
    add_filter( 'woocommerce_cart_item_subtotal', 'woomonogram_render_cart_item_subtotal', 10, 3 );
    add_filter( 'woocommerce_get_item_data', 'woomonogram_display_cart_meta', 10, 2 );
    add_action( 'woocommerce_checkout_create_order_line_item', 'woomonogram_save_order_meta', 10, 4 );
    add_filter( 'woocommerce_order_formatted_line_subtotal', 'woomonogram_render_order_line_subtotal', 10, 3 );
    add_action( 'wc_ajax_woomonogram_remove_monogram', 'woomonogram_ajax_remove_monogram' );
    add_action( 'wp_ajax_woomonogram_remove_monogram', 'woomonogram_ajax_remove_monogram' );
    add_action( 'wp_ajax_nopriv_woomonogram_remove_monogram', 'woomonogram_ajax_remove_monogram' );
    add_action( 'acf/save_post', 'woomonogram_purge_product_cache', 20 );
    add_filter( 'manage_edit-product_columns', 'woomonogram_add_product_column', 20 );
    add_action( 'manage_product_posts_custom_column', 'woomonogram_render_product_column', 10, 2 );
}
