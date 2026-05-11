<?php
/**
 * Cart data, pricing, display, and AJAX actions.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
