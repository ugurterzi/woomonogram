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

function woomonogram_check_dependencies() {
    $missing = array();

    if ( ! function_exists( 'get_field' ) ) {
        $missing[] = 'Advanced Custom Fields';
    }

    if ( ! defined( 'WC_VERSION' ) && ! class_exists( 'WooCommerce' ) ) {
        $missing[] = 'WooCommerce';
    }

    return $missing;
}

function woomonogram_check_recommended() {
    $missing = array();

    if ( ! defined( 'ICL_SITEPRESS_VERSION' ) && ! class_exists( 'SitePress' ) ) {
        $missing['wpml'] = array(
            'name'    => 'WPML Multilingual CMS',
            'feature' => 'multi-language product translations',
        );
    }

    if ( ! defined( 'WPML_ST_VERSION' ) ) {
        $missing['wpml-st'] = array(
            'name'    => 'WPML String Translation',
            'feature' => 'translatable position labels and UI strings',
        );
    }

    if ( ! defined( 'WCML_VERSION' ) ) {
        $missing['wcml'] = array(
            'name'    => 'WPML Multilingual & Multicurrency for WooCommerce (WCML)',
            'feature' => 'manual per-currency monogram surcharges',
        );
    }

    return $missing;
}

function woomonogram_activate() {
    $missing = woomonogram_check_dependencies();
    if ( empty( $missing ) ) {
        return;
    }

    deactivate_plugins( plugin_basename( __FILE__ ) );
    wp_die(
        sprintf(
            /* translators: %s = comma-separated list of missing plugin names */
            esc_html__( 'WooMonogram requires the following plugin(s) to be installed and activated first: %s', 'woomonogram' ),
            '<strong>' . implode( '</strong>, <strong>', array_map( 'esc_html', $missing ) ) . '</strong>'
        ),
        esc_html__( 'Plugin Activation Error', 'woomonogram' ),
        array(
            'back_link' => true,
        )
    );
}

function woomonogram_dependency_notice() {
    $missing = woomonogram_check_dependencies();
    if ( empty( $missing ) ) {
        return;
    }

    $list = '<strong>' . implode( '</strong>, <strong>', array_map( 'esc_html', $missing ) ) . '</strong>';

    echo '<div class="notice notice-error"><p>';
    printf(
        /* translators: %s = comma-separated list of missing plugin names */
        esc_html__( 'WooMonogram is inactive because the following required plugin(s) are missing or deactivated: %s. Please install and activate them.', 'woomonogram' ),
        wp_kses( $list, array( 'strong' => array() ) )
    );
    echo '</p></div>';
}

function woomonogram_recommended_notice() {
    if ( ! empty( woomonogram_check_dependencies() ) ) {
        return;
    }

    $missing = woomonogram_check_recommended();
    if ( empty( $missing ) ) {
        return;
    }

    echo '<div class="notice notice-warning is-dismissible"><p>';
    echo '<strong>' . esc_html__( 'WooMonogram — recommended plugins missing:', 'woomonogram' ) . '</strong>';
    echo '</p><ul style="list-style: disc; margin-left: 22px;">';

    foreach ( $missing as $info ) {
        printf(
            '<li>%s — %s</li>',
            '<strong>' . esc_html( $info['name'] ) . '</strong>',
            sprintf(
                /* translators: %s = feature name e.g. "manual per-currency surcharges" */
                esc_html__( 'without it, %s will be unavailable.', 'woomonogram' ),
                esc_html( $info['feature'] )
            )
        );
    }

    echo '</ul><p>';
    echo esc_html__( 'The plugin will still work, but with reduced functionality. Install the listed plugins to enable all features.', 'woomonogram' );
    echo '</p></div>';
}

function woomonogram_legacy_data_exists() {
    global $wpdb;

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );
    if ( $count > 0 ) {
        return true;
    }

    $st_table = $wpdb->prefix . 'icl_strings';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st_table ) ) === $st_table ) {
        $st_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$st_table} WHERE context = %s",
            'fernco-monogram'
        ) );
        if ( $st_count > 0 ) {
            return true;
        }
    }

    return false;
}

function woomonogram_map_legacy_meta_key( $old_key ) {
    $legacy_prefix       = 'fernco'; // legacy
    $legacy_price_prefix = '_' . $legacy_prefix . '_monogram_price';
    $legacy_acf_prefix   = '_' . $legacy_prefix . '_';
    $legacy_plain_prefix = $legacy_prefix . '_';

    if ( strpos( $old_key, $legacy_price_prefix ) === 0 ) {
        return '_woomonogram_surcharge' . substr( $old_key, strlen( $legacy_price_prefix ) );
    }

    if ( strpos( $old_key, $legacy_acf_prefix ) === 0 ) {
        return '_woomonogram_' . substr( $old_key, strlen( $legacy_acf_prefix ) );
    }

    if ( strpos( $old_key, $legacy_plain_prefix ) === 0 ) {
        return 'woomonogram_' . substr( $old_key, strlen( $legacy_plain_prefix ) );
    }

    return null;
}

function woomonogram_migrate_price_to_surcharge_meta_keys() {
    global $wpdb;

    $rows = $wpdb->get_results(
        "SELECT post_id, meta_key, meta_value
         FROM {$wpdb->postmeta}
         WHERE meta_key REGEXP '^_woomonogram_price_[A-Z]{3}$'"
    );

    $copied = 0;

    foreach ( $rows as $row ) {
        $currency = substr( $row->meta_key, strlen( '_woomonogram_price_' ) );
        $new_key  = '_woomonogram_surcharge_' . $currency;
        $existing = get_post_meta( (int) $row->post_id, $new_key, true );
        $updated  = update_post_meta( (int) $row->post_id, $new_key, $row->meta_value );

        if ( $updated !== false || (string) $existing === (string) $row->meta_value ) {
            $copied++;
        }
    }

    return $copied;
}

function woomonogram_run_internal_migrations() {
    if ( get_option( 'woomonogram_meta_key_v2_migrated' ) === '1' ) {
        return;
    }

    woomonogram_migrate_price_to_surcharge_meta_keys();
    update_option( 'woomonogram_meta_key_v2_migrated', '1', false );
}

function woomonogram_unmigrated_legacy_data_exists() {
    global $wpdb;

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );

    foreach ( $rows as $row ) {
        $new_key = woomonogram_map_legacy_meta_key( $row->meta_key );
        if ( $new_key === null ) {
            continue;
        }

        $expected_value      = $row->meta_value;
        $legacy_field_prefix = 'field_' . $legacy_prefix . '_';
        if ( is_string( $expected_value ) && strpos( $expected_value, $legacy_field_prefix ) === 0 ) {
            $expected_value = 'field_woomonogram_' . substr( $expected_value, strlen( $legacy_field_prefix ) );
        }

        if ( ! metadata_exists( 'post', (int) $row->post_id, $new_key ) ) {
            return true;
        }

        $current_value = get_post_meta( (int) $row->post_id, $new_key, true );
        if ( (string) $current_value !== (string) $expected_value ) {
            return true;
        }
    }

    $st_table = $wpdb->prefix . 'icl_strings';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st_table ) ) === $st_table ) {
        $st_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$st_table} WHERE context = %s",
            'fernco-monogram'
        ) );
        if ( $st_count > 0 ) {
            return true;
        }
    }

    return false;
}

function woomonogram_run_migration() {
    global $wpdb;

    $result = array(
        'postmeta_copied' => 0,
        'surcharge_copied' => 0,
        'st_updated'      => 0,
        'errors'          => array(),
    );

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );

    foreach ( $rows as $row ) {
        $old_key = $row->meta_key;
        $new_key = woomonogram_map_legacy_meta_key( $old_key );

        if ( $new_key === null ) {
            continue;
        }

        $new_value          = $row->meta_value;
        $legacy_field_prefix = 'field_' . $legacy_prefix . '_';
        if ( is_string( $new_value ) && strpos( $new_value, $legacy_field_prefix ) === 0 ) {
            $new_value = 'field_woomonogram_' . substr( $new_value, strlen( $legacy_field_prefix ) );
        }

        $existing = get_post_meta( (int) $row->post_id, $new_key, true );
        $updated  = update_post_meta( (int) $row->post_id, $new_key, $new_value );

        if ( $updated !== false || (string) $existing === (string) $new_value ) {
            $result['postmeta_copied']++;
        } else {
            $result['errors'][] = sprintf( 'post_id=%d key=%s', (int) $row->post_id, $old_key );
        }
    }

    $result['surcharge_copied'] = woomonogram_migrate_price_to_surcharge_meta_keys();

    $st_table = $wpdb->prefix . 'icl_strings';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st_table ) ) === $st_table ) {
        $updated = $wpdb->update(
            $st_table,
            array( 'context' => 'woomonogram' ),
            array( 'context' => 'fernco-monogram' ),
            array( '%s' ),
            array( '%s' )
        );
        if ( $updated !== false ) {
            $result['st_updated'] = (int) $updated;
        }
    }

    return $result;
}

function woomonogram_run_cleanup() {
    global $wpdb;

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $deleted = $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );

    return array( 'rows_deleted' => (int) $deleted );
}

function woomonogram_migration_notice() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! empty( woomonogram_check_dependencies() ) ) return;

    $has_legacy      = woomonogram_legacy_data_exists();
    $needs_migration = $has_legacy ? woomonogram_unmigrated_legacy_data_exists() : false;
    $migrated_at     = get_option( 'woomonogram_migrated_at' );

    if ( ! $has_legacy && ! $migrated_at ) {
        return;
    }

    $base_url = admin_url( 'admin-post.php' );

    if ( $has_legacy && ( ! $migrated_at || $needs_migration ) ) {
        $url = wp_nonce_url(
            add_query_arg( 'action', 'woomonogram_migrate', $base_url ),
            'woomonogram_migrate'
        );
        echo '<div class="notice notice-warning"><p>';
        printf(
            esc_html__( 'WooMonogram detected legacy Fernco Monogram data in the database. %s to migrate it to the new key format.', 'woomonogram' ),
            '<a href="' . esc_url( $url ) . '" class="button button-primary" style="margin-left:8px;">' . esc_html__( 'Run Migration', 'woomonogram' ) . '</a>'
        );
        echo '</p></div>';
        return;
    }

    if ( $has_legacy && $migrated_at ) {
        $url = wp_nonce_url(
            add_query_arg( 'action', 'woomonogram_cleanup', $base_url ),
            'woomonogram_cleanup'
        );
        echo '<div class="notice notice-info"><p>';
        printf(
            esc_html__( 'WooMonogram migration completed on %s. Legacy data is still in the database for rollback safety. %s once the site is verified working.', 'woomonogram' ),
            esc_html( $migrated_at ),
            '<a href="' . esc_url( $url ) . '" class="button" style="margin-left:8px;">' . esc_html__( 'Delete Legacy Data', 'woomonogram' ) . '</a>'
        );
        echo '</p></div>';
    }
}

function woomonogram_handle_migrate() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions', 'woomonogram' ) );
    }
    check_admin_referer( 'woomonogram_migrate' );

    $result = woomonogram_run_migration();
    update_option( 'woomonogram_migrated_at', current_time( 'mysql' ) );
    update_option( 'woomonogram_migration_result', $result );

    set_transient( 'woomonogram_migration_message', sprintf(
        /* translators: 1: postmeta count, 2: WPML String Translation count */
        __( 'Migration complete. %1$d postmeta rows copied, %2$d WPML strings updated.', 'woomonogram' ),
        $result['postmeta_copied'],
        $result['st_updated']
    ), 60 );

    wp_safe_redirect( wp_get_referer() ?: admin_url() );
    exit;
}

function woomonogram_handle_cleanup() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions', 'woomonogram' ) );
    }
    check_admin_referer( 'woomonogram_cleanup' );

    $result = woomonogram_run_cleanup();
    set_transient( 'woomonogram_cleanup_message', sprintf(
        /* translators: %d: row count */
        __( 'Legacy data cleanup complete. %d rows deleted.', 'woomonogram' ),
        $result['rows_deleted']
    ), 60 );

    wp_safe_redirect( wp_get_referer() ?: admin_url() );
    exit;
}

function woomonogram_migration_result_notice() {
    $msg = get_transient( 'woomonogram_migration_message' );
    if ( $msg ) {
        delete_transient( 'woomonogram_migration_message' );
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
    }

    $cmsg = get_transient( 'woomonogram_cleanup_message' );
    if ( $cmsg ) {
        delete_transient( 'woomonogram_cleanup_message' );
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $cmsg ) . '</p></div>';
    }
}

function woomonogram_translation_product_notice() {
    if ( ! empty( woomonogram_check_dependencies() ) ) {
        return;
    }

    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || $screen->base !== 'post' || $screen->post_type !== 'product' ) {
        return;
    }

    $post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
    if ( ! $post_id || ! woomonogram_is_translation_product( $post_id ) ) {
        return;
    }

    $master_id  = woomonogram_master_product_id( $post_id );
    $master_url = $master_id ? get_edit_post_link( $master_id ) : '';

    $message = esc_html__(
        'Monogram settings are managed on the original-language product. Position labels can be translated through WPML String Translation.',
        'woomonogram'
    );

    echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'WooMonogram:', 'woomonogram' ) . '</strong> ' . $message;
    if ( $master_url ) {
        echo ' <a href="' . esc_url( $master_url ) . '">' . esc_html__( 'Edit the original product', 'woomonogram' ) . ' &rarr;</a>';
    }
    echo '</p></div>';
}

function woomonogram_remove_metabox_on_translations( $post ) {
    if ( ! $post || ! woomonogram_is_translation_product( $post->ID ) ) {
        return;
    }

    remove_meta_box( 'acf-group_woomonogram', 'product', 'normal' );
}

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

function woomonogram_load_textdomain() {
    load_plugin_textdomain(
        'woomonogram',
        false,
        dirname( plugin_basename( __FILE__ ) ) . '/languages/'
    );
}

function woomonogram_get_acf_value( $field_name, $post_id = false ) {
    if ( ! function_exists( 'get_field' ) ) {
        return null;
    }

    return get_field( $field_name, $post_id );
}

function woomonogram_clean_initials( $value, $max_chars = 10 ) {
    $value = trim( sanitize_text_field( wp_unslash( $value ) ) );
    $value = preg_replace( '/[^\p{L}]/u', '', $value );
    $value = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $value, 'UTF-8' ) : strtoupper( $value );

    if ( function_exists( 'mb_substr' ) ) {
        return mb_substr( $value, 0, max( 1, (int) $max_chars ), 'UTF-8' );
    }

    return substr( $value, 0, max( 1, (int) $max_chars ) );
}

function woomonogram_position_string_name( $product_id, $slot ) {
    return "pos_{$product_id}_{$slot}_label";
}

function woomonogram_default_currency() {
    return function_exists( 'get_woocommerce_currency' )
        ? get_option( 'woocommerce_currency', get_woocommerce_currency() )
        : get_option( 'woocommerce_currency', 'TRY' );
}

function woomonogram_default_language() {
    return apply_filters( 'wpml_default_language', null );
}

function woomonogram_master_product_id( $product_id ) {
    $product_id        = (int) $product_id;
    $default_language  = woomonogram_default_language();

    if ( ! $product_id || ! $default_language ) {
        return $product_id;
    }

    $master_product_id = apply_filters( 'wpml_object_id', $product_id, 'product', true, $default_language );

    return $master_product_id ? (int) $master_product_id : $product_id;
}

function woomonogram_is_translation_product( $post_id ) {
    $post_id          = (int) $post_id;
    $default_language = woomonogram_default_language();

    if ( ! $post_id || ! $default_language ) {
        return false;
    }

    $master_id = apply_filters( 'wpml_object_id', $post_id, 'product', true, $default_language );

    return $master_id && (int) $master_id !== $post_id;
}

function woomonogram_enabled_for_product( $product_id ) {
    return (bool) woomonogram_get_acf_value( 'woomonogram_enable', woomonogram_master_product_id( $product_id ) );
}

function woomonogram_get_current_currency() {
    $currency = apply_filters( 'wcml_price_currency', null );

    if ( ! $currency && function_exists( 'get_woocommerce_currency' ) ) {
        $currency = get_woocommerce_currency();
    }

    return $currency ?: woomonogram_default_currency();
}

function woomonogram_product_uses_manual_currency_prices( $product_id ) {
    return get_post_meta( woomonogram_master_product_id( $product_id ), '_wcml_custom_prices_status', true ) === '1';
}

function woomonogram_get_manual_monogram_price( $product_id, $currency ) {
    $master_id = woomonogram_master_product_id( $product_id );
    $price     = get_post_meta( $master_id, '_woomonogram_surcharge_' . strtoupper( $currency ), true );

    return ( $price !== '' && $price !== null ) ? (float) $price : null;
}

function woomonogram_get_monogram_price( $product_id, $currency = null ) {
    $product_id        = woomonogram_master_product_id( $product_id );
    $currency         = $currency ?: woomonogram_get_current_currency();
    $default_currency = woomonogram_default_currency();
    $base_price       = (float) woomonogram_get_acf_value( 'woomonogram_price', $product_id );

    if ( $base_price <= 0 ) {
        return 0.0;
    }

    if ( $currency === $default_currency ) {
        return $base_price;
    }

    if ( woomonogram_product_uses_manual_currency_prices( $product_id ) ) {
        $manual_price = woomonogram_get_manual_monogram_price( $product_id, $currency );
        if ( $manual_price !== null ) {
            return $manual_price;
        }
    }

    return (float) apply_filters( 'wcml_raw_price_amount', $base_price, $currency );
}

function woomonogram_format_monogram_price_meta( $amount, $currency ) {
    $decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
    $amount   = function_exists( 'wc_format_decimal' )
        ? wc_format_decimal( (float) $amount, $decimals )
        : number_format( (float) $amount, $decimals, '.', '' );
    $amount   = rtrim( rtrim( $amount, '0' ), '.' );

    return trim( $amount . ' ' . $currency );
}

function woomonogram_add_wcml_custom_price_field( $fields, $product_id = null ) {
    // Must be unconditional: WCML uses this same field list to render and save manual currency prices.
    $fields[] = '_woomonogram_surcharge';

    return array_values( array_unique( $fields ) );
}

function woomonogram_add_wcml_custom_price_field_label( $labels, $product_id = null ) {
    $labels['_woomonogram_surcharge'] = __( 'Monogram Surcharge', 'woomonogram' );

    return $labels;
}

function woomonogram_load_wcml_custom_prices_value( $custom_prices, $product_id, $currency ) {
    $master_id = woomonogram_master_product_id( $product_id );
    $currency  = strtoupper( (string) $currency );
    $value     = get_post_meta( $master_id, '_woomonogram_surcharge_' . $currency, true );

    // Always provide a float to WCML. The unsuffixed _woomonogram_price key is
    // reserved by ACF as the field-key reference for woomonogram_price, so WCML
    // must use the non-conflicting _woomonogram_surcharge key instead.
    $custom_prices['_woomonogram_surcharge'] = is_numeric( $value ) ? (float) $value : 0.0;

    return $custom_prices;
}

function woomonogram_save_monogram_currency_prices( $post_id ) {
    if ( empty( $_POST['_custom_woomonogram_surcharge'] ) || ! is_array( $_POST['_custom_woomonogram_surcharge'] ) ) {
        return;
    }

    $master_id = woomonogram_master_product_id( $post_id );

    foreach ( wp_unslash( $_POST['_custom_woomonogram_surcharge'] ) as $currency => $value ) {
        $currency = strtoupper( sanitize_key( $currency ) );
        if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
            continue;
        }

        $value    = is_scalar( $value ) ? trim( (string) $value ) : '';
        $meta_key = '_woomonogram_surcharge_' . $currency;

        if ( $value === '' ) {
            delete_post_meta( $master_id, $meta_key );
        } else {
            $value = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $value ) : preg_replace( '/[^0-9.,-]/', '', $value );
            if ( ! is_numeric( $value ) ) {
                delete_post_meta( $master_id, $meta_key );
                continue;
            }

            update_post_meta( $master_id, $meta_key, (string) $value );
        }
    }
}

// ─────────────────────────────────────────────
// 1. REGISTER ACF FIELD GROUP VIA PHP
//    No JSON import needed. Fields appear automatically
//    on every WooCommerce Product edit screen.
// ─────────────────────────────────────────────

function woomonogram_register_monogram_field_group() {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) return;

    acf_add_local_field_group( array(
        'key'      => 'group_woomonogram',
        'title'    => 'Monogram / Initials Feature',
        'fields'   => array(

            // ── ENABLE TOGGLE ──────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_enable',
                'label'             => 'Enable Monogram Feature',
                'name'              => 'woomonogram_enable',
                'type'              => 'true_false',
                'default_value'     => 0,
                'ui'                => 1,
                'ui_on_text'        => 'Enabled',
                'ui_off_text'       => 'Disabled',
                'instructions'      => 'Turn on to show the initials/monogram field on this product.',
                'wrapper'           => array( 'width' => '25' ),
            ),

            // ── REQUIRED TOGGLE ────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_required',
                'label'             => 'Make it Required',
                'name'              => 'woomonogram_required',
                'type'              => 'true_false',
                'default_value'     => 0,
                'ui'                => 1,
                'ui_on_text'        => 'Required',
                'ui_off_text'       => 'Optional',
                'instructions'      => 'If ON, customer must enter initials to add to cart.',
                'wrapper'           => array( 'width' => '25' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── SURCHARGE PRICE ────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_price',
                'label'             => 'Monogram Surcharge (Default currency)',
                'name'              => 'woomonogram_price',
                'type'              => 'number',
                'default_value'     => 10,
                'min'               => 0,
                'step'              => 0.01,
                'prepend'           => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol( woomonogram_default_currency() ) : woomonogram_default_currency(),
                'instructions'      => 'Enter amount in your WooCommerce default currency. For manual secondary currency prices, use the WCML manual prices section.',
                'wrapper'           => array( 'width' => '25' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── MAX CHARACTERS ─────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_maxchars',
                'label'             => 'Max Characters',
                'name'              => 'woomonogram_maxchars',
                'type'              => 'number',
                'default_value'     => 3,
                'min'               => 1,
                'max'               => 10,
                'instructions'      => 'Max letters the customer can enter (e.g. 2 for "AB", 3 for "ABC").',
                'wrapper'           => array( 'width' => '25' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── SECTION HEADER ─────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_positions_header',
                'label'             => '',
                'name'              => '',
                'type'              => 'message',
                'message'           => '<strong>Add up to 4 placement options below.</strong> Leave unused slots blank — they will be hidden on the frontend. Each option needs a label (shown to the customer) and a diagram image showing where the monogram will be placed.',
                'wrapper'           => array( 'width' => '100' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── POSITIONS 1–4 (label + image pairs) ───────────────────
            // We repeat this pattern 4 times (free ACF, no repeater field)

            // Position 1
            array(
                'key'               => 'field_woomonogram_pos1_label',
                'label'             => 'Position 1 — Label',
                'name'              => 'woomonogram_pos1_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Top Left',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos1_image',
                'label'             => '',
                'name'              => 'woomonogram_pos1_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos1-image-label"><strong>Position 1 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // Position 2
            array(
                'key'               => 'field_woomonogram_pos2_label',
                'label'             => 'Position 2 — Label',
                'name'              => 'woomonogram_pos2_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Bottom Right',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos2_image',
                'label'             => '',
                'name'              => 'woomonogram_pos2_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos2-image-label"><strong>Position 2 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // Position 3
            array(
                'key'               => 'field_woomonogram_pos3_label',
                'label'             => 'Position 3 — Label',
                'name'              => 'woomonogram_pos3_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Centre',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos3_image',
                'label'             => '',
                'name'              => 'woomonogram_pos3_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos3-image-label"><strong>Position 3 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // Position 4
            array(
                'key'               => 'field_woomonogram_pos4_label',
                'label'             => 'Position 4 — Label',
                'name'              => 'woomonogram_pos4_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Custom Area',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos4_image',
                'label'             => '',
                'name'              => 'woomonogram_pos4_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos4-image-label"><strong>Position 4 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

        ), // end fields

        'location' => array( array( array(
            'param'    => 'post_type',
            'operator' => '==',
            'value'    => 'product',
        ) ) ),

        'menu_order'            => 0,
        'position'              => 'normal',      // below main product data
        'style'                 => 'default',
        'label_placement'       => 'top',
        'instruction_placement' => 'label',
        'active'                => true,
    ) );

}

function woomonogram_validate_position_pairs() {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( '[woomonogram] validate_position_pairs called. POST acf keys: ' . ( isset( $_POST['acf'] ) ? implode( ',', array_keys( (array) $_POST['acf'] ) ) : 'NONE' ) );
    }

    if ( ! function_exists( 'acf_add_validation_error' ) ) {
        return;
    }

    $post_id = isset( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : 0;
    if ( $post_id && get_post_type( $post_id ) !== 'product' ) {
        return;
    }

    if ( empty( $_POST['acf'] ) || ! is_array( $_POST['acf'] ) ) {
        return;
    }

    $acf_data = wp_unslash( $_POST['acf'] );

    for ( $i = 1; $i <= 4; $i++ ) {
        $label_key = 'field_woomonogram_pos' . $i . '_label';
        $image_key = 'field_woomonogram_pos' . $i . '_image';

        $label = isset( $acf_data[ $label_key ] ) && is_scalar( $acf_data[ $label_key ] )
            ? trim( (string) $acf_data[ $label_key ] )
            : '';
        $image = $acf_data[ $image_key ] ?? '';

        if ( ! empty( $image ) && empty( $label ) ) {
            $message = sprintf(
                /* translators: %d = position number */
                esc_html__( 'Position %d has a diagram image but no label. Please enter a label or remove the image.', 'woomonogram' ),
                $i
            );

            acf_add_validation_error( 'acf[' . $label_key . ']', $message );
        }
    }
}


// ─────────────────────────────────────────────
// 2. HELPER — get all configured positions for a product
// ─────────────────────────────────────────────

function woomonogram_get_positions( $product_id ) {
    $positions = array();
    for ( $i = 1; $i <= 4; $i++ ) {
        $label = woomonogram_get_acf_value( "woomonogram_pos{$i}_label", $product_id );
        $image = woomonogram_get_acf_value( "woomonogram_pos{$i}_image", $product_id );

        if ( empty( $image ) ) {
            continue;
        }

        if ( empty( $label ) ) {
            /* translators: %d = position number */
            $label = sprintf( __( 'Position %d', 'woomonogram' ), $i );
        }

        $positions[] = array(
            'key'         => "pos_{$i}",
            'slot'        => $i,
            'string_name' => woomonogram_position_string_name( $product_id, $i ),
            'label'       => $label,
            'image'       => $image,
        );
    }
    return $positions;
}


// ─────────────────────────────────────────────
// 3. WPML — Register dynamic position labels for translation
//    Runs when admin saves a product. Static UI strings use English gettext
//    sources; product position labels remain admin-entered content.
// ─────────────────────────────────────────────

function woomonogram_register_wpml_strings( $post_id ) {
    if ( get_post_type( $post_id ) !== 'product' ) return;
    $post_id = woomonogram_master_product_id( $post_id );
    if ( ! woomonogram_get_acf_value( 'woomonogram_enable', $post_id ) ) return;

    $source_language = woomonogram_default_language();

    for ( $i = 1; $i <= 4; $i++ ) {
        $label = woomonogram_get_acf_value( "woomonogram_pos{$i}_label", $post_id );
        if ( ! empty( $label ) ) {
            // Product-entered labels belong to the site's default language, not the current admin UI language.
            if ( $source_language ) {
                do_action( 'wpml_register_single_string', 'woomonogram', woomonogram_position_string_name( $post_id, $i ), $label, false, $source_language );
            } else {
                do_action( 'wpml_register_single_string', 'woomonogram', woomonogram_position_string_name( $post_id, $i ), $label );
            }
        }
    }

    // Register the static UI strings too (so WPML can translate them)
    do_action( 'wpml_register_single_string', 'woomonogram', 'field_label_initials',       'Type your initials' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'field_label_optional',       'Optional' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'field_label_required',       'Required' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'field_label_choose_pos',     'Choose position' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'meta_label_initials',        'Initials' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'meta_label_position',        'Position' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'meta_label_monogram_price',  'Monogram fee' );
    do_action( 'wpml_register_single_string', 'woomonogram', 'cart_breakdown_monogram_price', __( 'Monogram price', 'woomonogram' ) );
    do_action( 'wpml_register_single_string', 'woomonogram', 'cart_remove_monogram', __( 'Remove monogram', 'woomonogram' ) );
    do_action( 'wpml_register_single_string', 'woomonogram', 'validation_required_notice', 'Please type your initials.' );
}


// ─────────────────────────────────────────────
// 4. HELPER — translate a registered WPML string
// ─────────────────────────────────────────────

/**
 * Apply WPML String Translation override on top of an already-translated string.
 *
 * Callers MUST pass the English string through __() before calling this function
 * so static i18n tools can extract literals, .mo translations can apply, and
 * WPML can provide per-language admin overrides on top.
 *
 * @param string $string_name Stable WPML key registered via wpml_register_single_string.
 * @param string $translated  The string already passed through __() in the caller.
 * @return string The translation, with WPML override applied if available.
 */
function woomonogram_t( $string_name, $translated ) {
    return apply_filters( 'wpml_translate_single_string', $translated, 'woomonogram', $string_name );
}

function woomonogram_enqueue_admin_assets( $hook_suffix ) {
    if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
        return;
    }

    if ( ! function_exists( 'get_current_screen' ) ) {
        return;
    }

    $screen = get_current_screen();
    if ( ! $screen || $screen->post_type !== 'product' ) {
        return;
    }

    wp_enqueue_script(
        'woomonogram-admin',
        plugin_dir_url( __FILE__ ) . 'assets/js/woomonogram-admin.js',
        array(),
        WOOMONOGRAM_VERSION,
        true
    );
}

function woomonogram_enqueue_monogram_assets() {
    $is_product_page  = function_exists( 'is_product' ) && is_product();
    $is_cart_page     = function_exists( 'is_cart' ) && is_cart();
    $is_checkout_page = function_exists( 'is_checkout' ) && is_checkout();

    if ( ! $is_product_page && ! $is_cart_page && ! $is_checkout_page ) {
        return;
    }

    if ( $is_product_page ) {
        $product_id = get_queried_object_id();
        if ( ! $product_id ) {
            return;
        }

        $product_id = woomonogram_master_product_id( $product_id );
        if ( ! woomonogram_enabled_for_product( $product_id ) ) {
            return;
        }
    }

    $asset_url = plugin_dir_url( __FILE__ ) . 'assets/';

    wp_enqueue_style(
        'woomonogram',
        $asset_url . 'css/woomonogram.css',
        array(),
        WOOMONOGRAM_VERSION
    );

    $script_args = true;
    global $wp_version;
    if ( isset( $wp_version ) && version_compare( $wp_version, '6.3', '>=' ) ) {
        $script_args = array(
            'in_footer' => true,
            'strategy'  => 'defer',
        );
    }

    wp_enqueue_script(
        'woomonogram',
        $asset_url . 'js/woomonogram.js',
        array(),
        WOOMONOGRAM_VERSION,
        $script_args
    );

    wp_localize_script(
        'woomonogram',
        'wooMonogram',
        array(
            'inputId'        => 'woomonogram-initials',
            'panelSelector'  => '.woomonogram-position-panel',
            'wrapSelector'   => '.woomonogram-wrap',
            'optionSelector' => '.woomonogram-pos-option',
            'activeClass'    => 'woomonogram-pos-active',
            'formClass'      => 'woomonogram-form',
            'allowedChars'   => 'A-ZÇĞİÖŞÜa-zçğışöşü',
            'ajaxEndpoint'   => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'woomonogram_remove_monogram' ) : '',
        )
    );
}


// ─────────────────────────────────────────────
// 5. FRONTEND — Render the monogram field block
//    Hooked just before Add to Cart button.
// ─────────────────────────────────────────────

function woomonogram_render_monogram_fields() {
    global $product;
    if ( ! $product ) return;

    $product_id = woomonogram_master_product_id( $product->get_id() );

    // Feature disabled on this product → bail
    if ( ! woomonogram_enabled_for_product( $product_id ) ) return;

    $is_required = (bool) woomonogram_get_acf_value( 'woomonogram_required', $product_id );
    $max_chars   = (int)  woomonogram_get_acf_value( 'woomonogram_maxchars', $product_id ) ?: 3;
    $currency    = woomonogram_get_current_currency();
    $extra_price = woomonogram_get_monogram_price( $product_id, $currency );
    $positions   = woomonogram_get_positions( $product_id );

    $formatted_price = wc_price( $extra_price, array( 'currency' => $currency ) );

    // Translated UI strings
    $lbl_initials  = woomonogram_t( 'field_label_initials', __( 'Type your initials', 'woomonogram' ) );
    $lbl_opt_req   = $is_required
                        ? woomonogram_t( 'field_label_required', __( 'Required', 'woomonogram' ) )
                        : woomonogram_t( 'field_label_optional', __( 'Optional', 'woomonogram' ) );
    $lbl_position  = woomonogram_t( 'field_label_choose_pos', __( 'Choose position', 'woomonogram' ) );

    // Placeholder: repeat X by max_chars (e.g. XXX)
    $placeholder   = str_repeat( 'X', $max_chars );

    ?>
    <div class="woomonogram-wrap">

        <?php /* ── INITIALS INPUT ─────────────────────────────── */ ?>
        <p class="woomonogram-label">
            <?php echo esc_html( $lbl_initials ); ?>
            <span class="woomonogram-label--required">
                (<?php echo esc_html( $lbl_opt_req ); ?> + <?php echo wp_kses_post( $formatted_price ); ?>)
            </span>
        </p>

        <input
            type="text"
            id="woomonogram-initials"
            name="woomonogram_initials"
            maxlength="<?php echo esc_attr( $max_chars ); ?>"
            placeholder="<?php echo esc_attr( $placeholder ); ?>"
            autocomplete="off"
            class="woomonogram-initials-input"
            <?php echo $is_required ? 'required' : ''; ?>
        >

        <?php /* ── POSITION PICKER (only if positions configured) ──── */ ?>
        <?php if ( ! empty( $positions ) ) : ?>

            <div class="woomonogram-position-panel" hidden>
                <p class="woomonogram-label woomonogram-label--position">
                    <?php echo esc_html( $lbl_position ); ?>
                </p>

                <div class="woomonogram-positions">
                    <?php foreach ( $positions as $idx => $pos ) :
                        // Translate the position label via WPML
                        // The key format must match what was registered in woomonogram_register_wpml_strings
                        $translated_label = apply_filters(
                            'wpml_translate_single_string',
                            $pos['label'],
                            'woomonogram',
                            $pos['string_name']
                        );
                        $is_first = ( $idx === 0 );
                    ?>
                    <label
                        class="woomonogram-pos-option <?php echo $is_first ? 'woomonogram-pos-active' : ''; ?>"
                    >
                        <input
                            type="radio"
                            name="woomonogram_position"
                            value="<?php echo esc_attr( $pos['key'] ); ?>"
                            <?php checked( $is_first ); ?>
                            class="woomonogram-pos-radio"
                        >
                        <span class="woomonogram-pos-option__label">
                            <?php echo esc_html( $translated_label ); ?>
                        </span>
                        <?php if ( ! empty( $pos['image']['url'] ) ) : ?>
                            <img
                                src="<?php echo esc_url( $pos['image']['sizes']['medium'] ?? $pos['image']['url'] ); ?>"
                                alt="<?php echo esc_attr( $translated_label ); ?>"
                                class="woomonogram-pos-option__image"
                                loading="lazy"
                            >
                        <?php endif; ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php endif; ?>

    </div>
    <?php
}


// ─────────────────────────────────────────────
// 6. CART — Save monogram data to cart item
// ─────────────────────────────────────────────

function woomonogram_save_cart_data( $cart_item_data, $product_id, $variation_id ) {
    $settings_product_id = woomonogram_master_product_id( $product_id );
    if ( $variation_id && function_exists( 'wc_get_product' ) ) {
        $variation = wc_get_product( $variation_id );
        if ( $variation && $variation->get_parent_id() ) {
            $settings_product_id = woomonogram_master_product_id( $variation->get_parent_id() );
        }
    }

    $max_chars = (int) woomonogram_get_acf_value( 'woomonogram_maxchars', $settings_product_id ) ?: 3;
    $initials  = isset( $_POST['woomonogram_initials'] ) ? woomonogram_clean_initials( $_POST['woomonogram_initials'], $max_chars ) : '';

    if ( ! empty( $initials ) ) {
        $selected_position = isset( $_POST['woomonogram_position'] ) ? sanitize_key( wp_unslash( $_POST['woomonogram_position'] ) ) : '';
        $position_label    = '';

        foreach ( woomonogram_get_positions( $settings_product_id ) as $position ) {
            if ( $position['key'] === $selected_position ) {
                $position_label = apply_filters( 'wpml_translate_single_string', $position['label'], 'woomonogram', $position['string_name'] );
                break;
            }
        }

        $cart_item_data['woomonogram_initials'] = $initials;
        $cart_item_data['woomonogram_position'] = $selected_position;
        $cart_item_data['woomonogram_position_label'] = $position_label;
        // Store parent product ID so variation cart items read the product-level ACF/WCML settings.
        $cart_item_data['woomonogram_product_id'] = $settings_product_id;
    }
    return $cart_item_data;
}


// ─────────────────────────────────────────────
// 7. VALIDATION — Block add-to-cart if required but empty
// ─────────────────────────────────────────────

function woomonogram_validate_initials( $passed, $product_id, $qty ) {
    $settings_product_id = woomonogram_master_product_id( $product_id );
    if ( isset( $_POST['variation_id'] ) && function_exists( 'wc_get_product' ) ) {
        $variation = wc_get_product( absint( wp_unslash( $_POST['variation_id'] ) ) );
        if ( $variation && $variation->get_parent_id() ) {
            $settings_product_id = woomonogram_master_product_id( $variation->get_parent_id() );
        }
    }

    if ( ! woomonogram_enabled_for_product( $settings_product_id ) ) return $passed;
    if ( ! woomonogram_get_acf_value( 'woomonogram_required', $settings_product_id ) ) return $passed;

    $max_chars = (int) woomonogram_get_acf_value( 'woomonogram_maxchars', $settings_product_id ) ?: 3;
    $initials  = isset( $_POST['woomonogram_initials'] ) ? woomonogram_clean_initials( $_POST['woomonogram_initials'], $max_chars ) : '';

    if ( empty( $initials ) ) {
        $notice = woomonogram_t( 'validation_required_notice', __( 'Please type your initials.', 'woomonogram' ) );
        wc_add_notice( $notice, 'error' );
        return false;
    }
    return $passed;
}


// ─────────────────────────────────────────────
// 8. PRICE — Add surcharge (WCML-aware, cache-safe)
//    woocommerce_before_calculate_totals runs server-side
//    on cart/checkout — never cached by WP Rocket or Redis.
// ─────────────────────────────────────────────

function woomonogram_add_monogram_price( $cart ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;

    // Static cache: stores the true base price (before any surcharge) per cart item key,
    // per currency. Keyed by "{cart_item_key}_{currency}" so a currency switch forces a reset.
    // Using a static avoids the foreach-copy trap: $cart_item is a copy, writing back to it
    // does nothing. We never modify cart_contents — we always read the WC product base price
    // on the FIRST call of this hook per page load, then replay that same base on subsequent calls.
    static $base_prices = array();

    $currency = woomonogram_get_current_currency();

    foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
        if ( empty( $cart_item['woomonogram_initials'] ) ) continue;

        $product_id = woomonogram_master_product_id( $cart_item['woomonogram_product_id'] ?? $cart_item['product_id'] );
        if ( ! woomonogram_enabled_for_product( $product_id ) ) continue;

        $addon_price = woomonogram_get_monogram_price( $product_id, $currency );
        if ( $addon_price <= 0 ) continue;

        $cache_key = $cart_item_key . '_' . $currency;

        // Snapshot the clean product price the first time we see this item+currency combo.
        // On subsequent recalculations the WC price object may already include our surcharge,
        // so we must NOT read it again — use the cached original instead.
        if ( ! isset( $base_prices[ $cache_key ] ) ) {
            $base_prices[ $cache_key ] = (float) $cart_item['data']->get_price();
        }

        $cart_item['data']->set_price( $base_prices[ $cache_key ] + (float) $addon_price );
    }
}


// ─────────────────────────────────────────────
// 9. CART / CHECKOUT DISPLAY
//    Shows initials + position under the product name in cart.
// ─────────────────────────────────────────────

function woomonogram_render_cart_item_price( $price_html, $cart_item, $cart_item_key ) {
    if ( empty( $cart_item['woomonogram_initials'] ) ) {
        return $price_html;
    }

    if ( ! isset( $cart_item['data'] ) || ! is_object( $cart_item['data'] ) ) {
        return $price_html;
    }

    $product_id = $cart_item['woomonogram_product_id'] ?? $cart_item['product_id'];
    $currency   = woomonogram_get_current_currency();
    $surcharge  = woomonogram_get_monogram_price( $product_id, $currency );

    if ( $surcharge <= 0 ) {
        return $price_html;
    }

    $combined_price = (float) $cart_item['data']->get_price();
    $base_price     = $combined_price - (float) $surcharge;

    if ( $base_price < 0 ) {
        return $price_html;
    }

    $base_html      = wc_price( $base_price, array( 'currency' => $currency ) );
    $surcharge_html = wc_price( $surcharge, array( 'currency' => $currency ) );
    $label_price    = woomonogram_t( 'cart_breakdown_monogram_price', __( 'Monogram price', 'woomonogram' ) );
    $label_remove   = woomonogram_t( 'cart_remove_monogram', __( 'Remove monogram', 'woomonogram' ) );
    $remove_link    = '';

    if ( ! empty( $cart_item_key ) && ! is_admin() ) {
        $remove_link = sprintf(
            '<br><a href="#" class="woomonogram-remove-monogram" data-cart-item-key="%s" data-nonce="%s">&times; %s</a>',
            esc_attr( $cart_item_key ),
            esc_attr( wp_create_nonce( 'woomonogram_remove_monogram' ) ),
            esc_html( $label_remove )
        );
    }

    return sprintf(
        '<span class="woomonogram-cart-base">%s</span><br><small class="woomonogram-cart-surcharge" style="color:#777;">+ %s %s</small>%s',
        $base_html,
        $surcharge_html,
        esc_html( $label_price ),
        $remove_link
    );
}

function woomonogram_render_cart_item_subtotal( $subtotal_html, $cart_item, $cart_item_key ) {
    if ( empty( $cart_item['woomonogram_initials'] ) ) {
        return $subtotal_html;
    }

    if ( ! isset( $cart_item['data'] ) || ! is_object( $cart_item['data'] ) ) {
        return $subtotal_html;
    }

    $product_id = $cart_item['woomonogram_product_id'] ?? $cart_item['product_id'];
    $currency   = woomonogram_get_current_currency();
    $surcharge  = woomonogram_get_monogram_price( $product_id, $currency );

    if ( $surcharge <= 0 ) {
        return $subtotal_html;
    }

    $combined_unit_price = (float) $cart_item['data']->get_price();
    $base_unit_price     = $combined_unit_price - (float) $surcharge;

    if ( $base_unit_price < 0 ) {
        return $subtotal_html;
    }

    $quantity = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;
    if ( $quantity < 1 ) {
        $quantity = 1;
    }

    $base_line_total      = $base_unit_price * $quantity;
    $surcharge_line_total = (float) $surcharge * $quantity;
    $base_html            = wc_price( $base_line_total, array( 'currency' => $currency ) );
    $surcharge_html       = wc_price( $surcharge_line_total, array( 'currency' => $currency ) );
    $label_price          = woomonogram_t( 'cart_breakdown_monogram_price', __( 'Monogram price', 'woomonogram' ) );

    return sprintf(
        '<span class="woomonogram-cart-base">%s</span><br><small class="woomonogram-cart-surcharge" style="color:#777;">+ %s %s</small>',
        $base_html,
        $surcharge_html,
        esc_html( $label_price )
    );
}

function woomonogram_display_cart_meta( $item_data, $cart_item ) {
    if ( empty( $cart_item['woomonogram_initials'] ) ) return $item_data;

    $lbl_initials = woomonogram_t( 'meta_label_initials', __( 'Initials', 'woomonogram' ) );
    $lbl_position = woomonogram_t( 'meta_label_position', __( 'Position', 'woomonogram' ) );

    $item_data[] = array(
        'name'  => $lbl_initials,
        'value' => esc_html( $cart_item['woomonogram_initials'] ),
    );

    if ( ! empty( $cart_item['woomonogram_position_label'] ) ) {
        $item_data[] = array(
            'name'  => $lbl_position,
            'value' => esc_html( $cart_item['woomonogram_position_label'] ),
        );
    }

    return $item_data;
}

function woomonogram_ajax_remove_monogram() {
    check_ajax_referer( 'woomonogram_remove_monogram', 'nonce' );

    $cart_item_key = isset( $_POST['cart_item_key'] )
        ? sanitize_text_field( wp_unslash( $_POST['cart_item_key'] ) )
        : '';

    if ( empty( $cart_item_key ) ) {
        wp_send_json_error( array( 'message' => 'Missing cart item key' ), 400 );
    }

    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        wp_send_json_error( array( 'message' => 'Cart unavailable' ), 500 );
    }

    $cart          = WC()->cart;
    $cart_contents = $cart->get_cart_contents();

    if ( ! isset( $cart_contents[ $cart_item_key ] ) ) {
        wp_send_json_error( array( 'message' => 'Cart item not found' ), 404 );
    }

    foreach ( array( 'woomonogram_initials', 'woomonogram_position', 'woomonogram_position_label', 'woomonogram_product_id' ) as $key ) {
        unset( $cart_contents[ $cart_item_key ][ $key ] );
    }

    $cart->cart_contents = $cart_contents;
    $cart->set_session();
    $cart->calculate_totals();

    if ( class_exists( 'WC_AJAX' ) ) {
        WC_AJAX::get_refreshed_fragments();
    }

    wp_send_json_success();
}


// ─────────────────────────────────────────────
// 10. ORDER META — Save to order line items
//     Appears in: Admin order view, customer emails,
//     order confirmation page, packing slips.
// ─────────────────────────────────────────────

function woomonogram_save_order_meta( $item, $cart_item_key, $values, $order ) {
    if ( empty( $values['woomonogram_initials'] ) ) return;

    $lbl_initials = woomonogram_t( 'meta_label_initials', __( 'Initials', 'woomonogram' ) );
    $lbl_position = woomonogram_t( 'meta_label_position', __( 'Position', 'woomonogram' ) );
    $lbl_price    = woomonogram_t( 'meta_label_monogram_price', __( 'Monogram fee', 'woomonogram' ) );
    $product_id   = $values['woomonogram_product_id'] ?? $values['product_id'];
    $currency     = is_callable( array( $order, 'get_currency' ) ) ? $order->get_currency() : woomonogram_get_current_currency();
    $price        = woomonogram_get_monogram_price( $product_id, $currency );

    $item->add_meta_data( $lbl_initials, $values['woomonogram_initials'] );

    if ( ! empty( $values['woomonogram_position_label'] ) ) {
        $item->add_meta_data(
            $lbl_position,
            $values['woomonogram_position_label']
        );
    }

    if ( $price > 0 ) {
        $item->add_meta_data( $lbl_price, woomonogram_format_monogram_price_meta( $price, $currency ) );
    }
}

function woomonogram_render_order_line_subtotal( $subtotal_html, $item, $order ) {
    if ( ! is_object( $item ) || ! is_object( $order ) ) {
        return $subtotal_html;
    }

    if ( ! is_callable( array( $item, 'get_meta' ) ) ) {
        return $subtotal_html;
    }

    $initials = $item->get_meta( woomonogram_t( 'meta_label_initials', __( 'Initials', 'woomonogram' ) ), true );
    if ( empty( $initials ) ) {
        return $subtotal_html;
    }

    if ( ! is_callable( array( $item, 'get_total' ) ) || ! is_callable( array( $item, 'get_quantity' ) ) ) {
        return $subtotal_html;
    }

    $line_total = (float) $item->get_total();
    $quantity   = (int) $item->get_quantity();
    if ( $quantity < 1 ) {
        $quantity = 1;
    }

    $product_id = is_callable( array( $item, 'get_product_id' ) ) ? (int) $item->get_product_id() : 0;
    if ( ! $product_id ) {
        return $subtotal_html;
    }

    $currency  = is_callable( array( $order, 'get_currency' ) ) ? $order->get_currency() : woomonogram_get_current_currency();
    $surcharge = woomonogram_get_monogram_price( $product_id, $currency );

    if ( $surcharge <= 0 ) {
        return $subtotal_html;
    }

    $surcharge_line_total = (float) $surcharge * $quantity;
    $base_line_total      = $line_total - $surcharge_line_total;

    if ( $base_line_total < 0 ) {
        return $subtotal_html;
    }

    $base_html      = wc_price( $base_line_total, array( 'currency' => $currency ) );
    $surcharge_html = wc_price( $surcharge_line_total, array( 'currency' => $currency ) );
    $label_price    = woomonogram_t( 'cart_breakdown_monogram_price', __( 'Monogram price', 'woomonogram' ) );

    return sprintf(
        '<span class="woomonogram-cart-base">%s</span><br><small class="woomonogram-cart-surcharge" style="color:#777;">+ %s %s</small>',
        $base_html,
        $surcharge_html,
        esc_html( $label_price )
    );
}


// ─────────────────────────────────────────────
// 11. CACHE — Purge object cache on product save
//     WP Rocket handles page cache purge automatically.
//     This covers WooCommerce transients + Redis object cache.
// ─────────────────────────────────────────────

function woomonogram_purge_product_cache( $post_id ) {
    if ( get_post_type( $post_id ) !== 'product' ) return;

    // WooCommerce transients
    if ( function_exists( 'wc_delete_product_transients' ) ) {
        wc_delete_product_transients( $post_id );
    }

    // WordPress object cache (covers Redis)
    clean_post_cache( $post_id );

    // If WP Rocket is active, purge that product's page cache too
    if ( function_exists( 'rocket_clean_post' ) ) {
        rocket_clean_post( $post_id );
    }
}


// ─────────────────────────────────────────────
// 12. ADMIN COLUMN — Quick view in product list
//     Shows a monogram icon on products that have it enabled.
// ─────────────────────────────────────────────

function woomonogram_add_product_column( $columns ) {
    // Insert after the product name column
    $new = array();
    foreach ( $columns as $key => $val ) {
        $new[ $key ] = $val;
        if ( $key === 'name' ) {
            $new['woomonogram'] = esc_html__( '✦ Monogram', 'woomonogram' );
        }
    }
    return $new;
}

function woomonogram_format_column_price( $amount, $currency ) {
    $symbol = function_exists( 'get_woocommerce_currency_symbol' )
        ? get_woocommerce_currency_symbol( $currency )
        : $currency;
    $decimals  = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
    $formatted = function_exists( 'wc_format_decimal' )
        ? wc_format_decimal( $amount, $decimals )
        : number_format( (float) $amount, $decimals, '.', '' );
    $formatted = rtrim( rtrim( $formatted, '0' ), '.' );

    return $symbol . $formatted;
}

function woomonogram_collect_column_prices( $post_id ) {
    global $wpdb;

    $master_id        = woomonogram_master_product_id( $post_id );
    $output           = array();
    $default_currency = woomonogram_default_currency();
    $default_value    = (float) woomonogram_get_acf_value( 'woomonogram_price', $master_id );

    if ( $default_value > 0 ) {
        $output[] = woomonogram_format_column_price( $default_value, $default_currency );
    }

    $like = $wpdb->esc_like( '_woomonogram_surcharge_' ) . '%';
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT meta_key, meta_value
         FROM {$wpdb->postmeta}
         WHERE post_id = %d
           AND meta_key LIKE %s",
        (int) $master_id,
        $like
    ) );

    if ( empty( $rows ) ) {
        return $output;
    }

    foreach ( $rows as $row ) {
        $currency = strtoupper( substr( $row->meta_key, strlen( '_woomonogram_surcharge_' ) ) );
        if ( $currency === '' || $currency === $default_currency ) {
            continue;
        }

        if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
            continue;
        }

        if ( ! is_numeric( $row->meta_value ) ) {
            continue;
        }

        $value = (float) $row->meta_value;
        if ( $value <= 0 ) {
            continue;
        }

        $output[] = woomonogram_format_column_price( $value, $currency );
    }

    return $output;
}

function woomonogram_render_product_column( $column, $post_id ) {
    if ( $column !== 'woomonogram' ) return;

    $enabled  = woomonogram_get_acf_value( 'woomonogram_enable', $post_id );
    $required = woomonogram_get_acf_value( 'woomonogram_required', $post_id );

    if ( ! $enabled ) {
        echo '<span style="color:#ccc;">—</span>';
        return;
    }

    echo '<span style="color:#2ea832;font-weight:600;">' . esc_html__( '✔ ON', 'woomonogram' ) . '</span>';
    echo '<br><small style="color:#888;">';
    echo $required ? esc_html__( 'Required', 'woomonogram' ) : esc_html__( 'Optional', 'woomonogram' );

    $prices = woomonogram_collect_column_prices( $post_id );
    if ( ! empty( $prices ) ) {
        echo ' · ' . esc_html( implode( ' / ', $prices ) );
    }

    echo '</small>';
}

// End of woomonogram.php
