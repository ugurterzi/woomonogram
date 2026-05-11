<?php
/**
 * Single product frontend rendering.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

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
