<?php
/**
 * Dependency checks and dependency notices.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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

    deactivate_plugins( plugin_basename( WOOMONOGRAM_FILE ) );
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
