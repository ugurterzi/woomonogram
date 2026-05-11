<?php
/**
 * Product cache invalidation helpers.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
