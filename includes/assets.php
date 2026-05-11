<?php
/**
 * Frontend and admin asset enqueueing.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
        plugin_dir_url( WOOMONOGRAM_FILE ) . 'assets/js/woomonogram-admin.js',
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

    $asset_url = plugin_dir_url( WOOMONOGRAM_FILE ) . 'assets/';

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
