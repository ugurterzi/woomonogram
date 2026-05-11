<?php
/**
 * WordPress admin UI helpers.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
