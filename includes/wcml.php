<?php
/**
 * WCML manual currency surcharge integration.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
