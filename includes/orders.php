<?php
/**
 * Order item meta and order/email subtotal display.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
