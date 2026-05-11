<?php
/**
 * ACF field group registration and validation.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

function woomonogram_register_monogram_field_group() {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) return;

    acf_add_local_field_group( array(
        'key'      => 'group_woomonogram',
        'title'    => 'Monogram / Initials Feature',
        'fields'   => array(

            // ── ENABLE TOGGLE ──────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_enable',
                'label'             => 'Enable Monogram Feature',
                'name'              => 'woomonogram_enable',
                'type'              => 'true_false',
                'default_value'     => 0,
                'ui'                => 1,
                'ui_on_text'        => 'Enabled',
                'ui_off_text'       => 'Disabled',
                'instructions'      => 'Turn on to show the initials/monogram field on this product.',
                'wrapper'           => array( 'width' => '25' ),
            ),

            // ── REQUIRED TOGGLE ────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_required',
                'label'             => 'Make it Required',
                'name'              => 'woomonogram_required',
                'type'              => 'true_false',
                'default_value'     => 0,
                'ui'                => 1,
                'ui_on_text'        => 'Required',
                'ui_off_text'       => 'Optional',
                'instructions'      => 'If ON, customer must enter initials to add to cart.',
                'wrapper'           => array( 'width' => '25' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── SURCHARGE PRICE ────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_price',
                'label'             => 'Monogram Surcharge (Default currency)',
                'name'              => 'woomonogram_price',
                'type'              => 'number',
                'default_value'     => 10,
                'min'               => 0,
                'step'              => 0.01,
                'prepend'           => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol( woomonogram_default_currency() ) : woomonogram_default_currency(),
                'instructions'      => 'Enter amount in your WooCommerce default currency. For manual secondary currency prices, use the WCML manual prices section.',
                'wrapper'           => array( 'width' => '25' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── MAX CHARACTERS ─────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_maxchars',
                'label'             => 'Max Characters',
                'name'              => 'woomonogram_maxchars',
                'type'              => 'number',
                'default_value'     => 3,
                'min'               => 1,
                'max'               => 10,
                'instructions'      => 'Max letters the customer can enter (e.g. 2 for "AB", 3 for "ABC").',
                'wrapper'           => array( 'width' => '25' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── SECTION HEADER ─────────────────────────────────────────
            array(
                'key'               => 'field_woomonogram_positions_header',
                'label'             => '',
                'name'              => '',
                'type'              => 'message',
                'message'           => '<strong>Add up to 4 placement options below.</strong> Leave unused slots blank — they will be hidden on the frontend. Each option needs a label (shown to the customer) and a diagram image showing where the monogram will be placed.',
                'wrapper'           => array( 'width' => '100' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // ── POSITIONS 1–4 (label + image pairs) ───────────────────
            // We repeat this pattern 4 times (free ACF, no repeater field)

            // Position 1
            array(
                'key'               => 'field_woomonogram_pos1_label',
                'label'             => 'Position 1 — Label',
                'name'              => 'woomonogram_pos1_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Top Left',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos1_image',
                'label'             => '',
                'name'              => 'woomonogram_pos1_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos1-image-label"><strong>Position 1 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // Position 2
            array(
                'key'               => 'field_woomonogram_pos2_label',
                'label'             => 'Position 2 — Label',
                'name'              => 'woomonogram_pos2_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Bottom Right',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos2_image',
                'label'             => '',
                'name'              => 'woomonogram_pos2_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos2-image-label"><strong>Position 2 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // Position 3
            array(
                'key'               => 'field_woomonogram_pos3_label',
                'label'             => 'Position 3 — Label',
                'name'              => 'woomonogram_pos3_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Centre',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos3_image',
                'label'             => '',
                'name'              => 'woomonogram_pos3_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos3-image-label"><strong>Position 3 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

            // Position 4
            array(
                'key'               => 'field_woomonogram_pos4_label',
                'label'             => 'Position 4 — Label',
                'name'              => 'woomonogram_pos4_label',
                'type'              => 'text',
                'placeholder'       => 'e.g. Custom Area',
                'instructions'      => 'Label shown to the customer for this placement option. Will be registered in WPML for translation.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),
            array(
                'key'               => 'field_woomonogram_pos4_image',
                'label'             => '',
                'name'              => 'woomonogram_pos4_image',
                'type'              => 'image',
                'return_format'     => 'array',
                'preview_size'      => 'thumbnail',
                'library'           => 'all',
                'instructions'      => '<span id="woomonogram-pos4-image-label"><strong>Position 4 — Diagram Image</strong></span><br>Upload a diagram showing where this placement appears on the product.',
                'wrapper'           => array( 'width' => '50' ),
                'conditional_logic' => array( array( array(
                    'field'    => 'field_woomonogram_enable',
                    'operator' => '==',
                    'value'    => '1',
                ) ) ),
            ),

        ), // end fields

        'location' => array( array( array(
            'param'    => 'post_type',
            'operator' => '==',
            'value'    => 'product',
        ) ) ),

        'menu_order'            => 0,
        'position'              => 'normal',      // below main product data
        'style'                 => 'default',
        'label_placement'       => 'top',
        'instruction_placement' => 'label',
        'active'                => true,
    ) );

}
function woomonogram_validate_position_pairs() {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( '[woomonogram] validate_position_pairs called. POST acf keys: ' . ( isset( $_POST['acf'] ) ? implode( ',', array_keys( (array) $_POST['acf'] ) ) : 'NONE' ) );
    }

    if ( ! function_exists( 'acf_add_validation_error' ) ) {
        return;
    }

    $post_id = isset( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : 0;
    if ( $post_id && get_post_type( $post_id ) !== 'product' ) {
        return;
    }

    if ( empty( $_POST['acf'] ) || ! is_array( $_POST['acf'] ) ) {
        return;
    }

    $acf_data = wp_unslash( $_POST['acf'] );

    for ( $i = 1; $i <= 4; $i++ ) {
        $label_key = 'field_woomonogram_pos' . $i . '_label';
        $image_key = 'field_woomonogram_pos' . $i . '_image';

        $label = isset( $acf_data[ $label_key ] ) && is_scalar( $acf_data[ $label_key ] )
            ? trim( (string) $acf_data[ $label_key ] )
            : '';
        $image = $acf_data[ $image_key ] ?? '';

        if ( ! empty( $image ) && empty( $label ) ) {
            $message = sprintf(
                /* translators: %d = position number */
                esc_html__( 'Position %d has a diagram image but no label. Please enter a label or remove the image.', 'woomonogram' ),
                $i
            );

            acf_add_validation_error( 'acf[' . $label_key . ']', $message );
        }
    }
}
