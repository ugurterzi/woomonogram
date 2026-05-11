<?php
/**
 * Shared runtime helpers.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

function woomonogram_load_textdomain() {
    load_plugin_textdomain(
        'woomonogram',
        false,
        dirname( plugin_basename( WOOMONOGRAM_FILE ) ) . '/languages/'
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
