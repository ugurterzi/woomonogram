<?php
/**
 * WPML string registration and translation helpers.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
