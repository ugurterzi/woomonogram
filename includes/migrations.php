<?php
/**
 * Legacy data detection, migration, and cleanup.
 *
 * @package WooMonogram
 */

defined( 'ABSPATH' ) || exit;

function woomonogram_legacy_data_exists() {
    global $wpdb;

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );
    if ( $count > 0 ) {
        return true;
    }

    $st_table = $wpdb->prefix . 'icl_strings';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st_table ) ) === $st_table ) {
        $st_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$st_table} WHERE context = %s",
            'fernco-monogram'
        ) );
        if ( $st_count > 0 ) {
            return true;
        }
    }

    return false;
}
function woomonogram_map_legacy_meta_key( $old_key ) {
    $legacy_prefix       = 'fernco'; // legacy
    $legacy_price_prefix = '_' . $legacy_prefix . '_monogram_price';
    $legacy_acf_prefix   = '_' . $legacy_prefix . '_';
    $legacy_plain_prefix = $legacy_prefix . '_';

    if ( strpos( $old_key, $legacy_price_prefix ) === 0 ) {
        return '_woomonogram_surcharge' . substr( $old_key, strlen( $legacy_price_prefix ) );
    }

    if ( strpos( $old_key, $legacy_acf_prefix ) === 0 ) {
        return '_woomonogram_' . substr( $old_key, strlen( $legacy_acf_prefix ) );
    }

    if ( strpos( $old_key, $legacy_plain_prefix ) === 0 ) {
        return 'woomonogram_' . substr( $old_key, strlen( $legacy_plain_prefix ) );
    }

    return null;
}
function woomonogram_migrate_price_to_surcharge_meta_keys() {
    global $wpdb;

    $rows = $wpdb->get_results(
        "SELECT post_id, meta_key, meta_value
         FROM {$wpdb->postmeta}
         WHERE meta_key REGEXP '^_woomonogram_price_[A-Z]{3}$'"
    );

    $copied = 0;

    foreach ( $rows as $row ) {
        $currency = substr( $row->meta_key, strlen( '_woomonogram_price_' ) );
        $new_key  = '_woomonogram_surcharge_' . $currency;
        $existing = get_post_meta( (int) $row->post_id, $new_key, true );
        $updated  = update_post_meta( (int) $row->post_id, $new_key, $row->meta_value );

        if ( $updated !== false || (string) $existing === (string) $row->meta_value ) {
            $copied++;
        }
    }

    return $copied;
}
function woomonogram_run_internal_migrations() {
    if ( get_option( 'woomonogram_meta_key_v2_migrated' ) === '1' ) {
        return;
    }

    woomonogram_migrate_price_to_surcharge_meta_keys();
    update_option( 'woomonogram_meta_key_v2_migrated', '1', false );
}
function woomonogram_unmigrated_legacy_data_exists() {
    global $wpdb;

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );

    foreach ( $rows as $row ) {
        $new_key = woomonogram_map_legacy_meta_key( $row->meta_key );
        if ( $new_key === null ) {
            continue;
        }

        $expected_value      = $row->meta_value;
        $legacy_field_prefix = 'field_' . $legacy_prefix . '_';
        if ( is_string( $expected_value ) && strpos( $expected_value, $legacy_field_prefix ) === 0 ) {
            $expected_value = 'field_woomonogram_' . substr( $expected_value, strlen( $legacy_field_prefix ) );
        }

        if ( ! metadata_exists( 'post', (int) $row->post_id, $new_key ) ) {
            return true;
        }

        $current_value = get_post_meta( (int) $row->post_id, $new_key, true );
        if ( (string) $current_value !== (string) $expected_value ) {
            return true;
        }
    }

    $st_table = $wpdb->prefix . 'icl_strings';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st_table ) ) === $st_table ) {
        $st_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$st_table} WHERE context = %s",
            'fernco-monogram'
        ) );
        if ( $st_count > 0 ) {
            return true;
        }
    }

    return false;
}
function woomonogram_run_migration() {
    global $wpdb;

    $result = array(
        'postmeta_copied' => 0,
        'surcharge_copied' => 0,
        'st_updated'      => 0,
        'errors'          => array(),
    );

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );

    foreach ( $rows as $row ) {
        $old_key = $row->meta_key;
        $new_key = woomonogram_map_legacy_meta_key( $old_key );

        if ( $new_key === null ) {
            continue;
        }

        $new_value          = $row->meta_value;
        $legacy_field_prefix = 'field_' . $legacy_prefix . '_';
        if ( is_string( $new_value ) && strpos( $new_value, $legacy_field_prefix ) === 0 ) {
            $new_value = 'field_woomonogram_' . substr( $new_value, strlen( $legacy_field_prefix ) );
        }

        $existing = get_post_meta( (int) $row->post_id, $new_key, true );
        $updated  = update_post_meta( (int) $row->post_id, $new_key, $new_value );

        if ( $updated !== false || (string) $existing === (string) $new_value ) {
            $result['postmeta_copied']++;
        } else {
            $result['errors'][] = sprintf( 'post_id=%d key=%s', (int) $row->post_id, $old_key );
        }
    }

    $result['surcharge_copied'] = woomonogram_migrate_price_to_surcharge_meta_keys();

    $st_table = $wpdb->prefix . 'icl_strings';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st_table ) ) === $st_table ) {
        $updated = $wpdb->update(
            $st_table,
            array( 'context' => 'woomonogram' ),
            array( 'context' => 'fernco-monogram' ),
            array( '%s' ),
            array( '%s' )
        );
        if ( $updated !== false ) {
            $result['st_updated'] = (int) $updated;
        }
    }

    return $result;
}
function woomonogram_run_cleanup() {
    global $wpdb;

    $legacy_prefix = 'fernco'; // legacy
    $plain_like    = $wpdb->esc_like( $legacy_prefix . '_' ) . '%';
    $acf_like      = $wpdb->esc_like( '_' . $legacy_prefix . '_' ) . '%';

    $deleted = $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta}
         WHERE meta_key LIKE %s
            OR meta_key LIKE %s",
        $plain_like,
        $acf_like
    ) );

    return array( 'rows_deleted' => (int) $deleted );
}
function woomonogram_migration_notice() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! empty( woomonogram_check_dependencies() ) ) return;

    $has_legacy      = woomonogram_legacy_data_exists();
    $needs_migration = $has_legacy ? woomonogram_unmigrated_legacy_data_exists() : false;
    $migrated_at     = get_option( 'woomonogram_migrated_at' );

    if ( ! $has_legacy && ! $migrated_at ) {
        return;
    }

    $base_url = admin_url( 'admin-post.php' );

    if ( $has_legacy && ( ! $migrated_at || $needs_migration ) ) {
        $url = wp_nonce_url(
            add_query_arg( 'action', 'woomonogram_migrate', $base_url ),
            'woomonogram_migrate'
        );
        echo '<div class="notice notice-warning"><p>';
        printf(
            esc_html__( 'WooMonogram detected legacy Fernco Monogram data in the database. %s to migrate it to the new key format.', 'woomonogram' ),
            '<a href="' . esc_url( $url ) . '" class="button button-primary" style="margin-left:8px;">' . esc_html__( 'Run Migration', 'woomonogram' ) . '</a>'
        );
        echo '</p></div>';
        return;
    }

    if ( $has_legacy && $migrated_at ) {
        $url = wp_nonce_url(
            add_query_arg( 'action', 'woomonogram_cleanup', $base_url ),
            'woomonogram_cleanup'
        );
        echo '<div class="notice notice-info"><p>';
        printf(
            esc_html__( 'WooMonogram migration completed on %s. Legacy data is still in the database for rollback safety. %s once the site is verified working.', 'woomonogram' ),
            esc_html( $migrated_at ),
            '<a href="' . esc_url( $url ) . '" class="button" style="margin-left:8px;">' . esc_html__( 'Delete Legacy Data', 'woomonogram' ) . '</a>'
        );
        echo '</p></div>';
    }
}
function woomonogram_handle_migrate() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions', 'woomonogram' ) );
    }
    check_admin_referer( 'woomonogram_migrate' );

    $result = woomonogram_run_migration();
    update_option( 'woomonogram_migrated_at', current_time( 'mysql' ) );
    update_option( 'woomonogram_migration_result', $result );

    set_transient( 'woomonogram_migration_message', sprintf(
        /* translators: 1: postmeta count, 2: WPML String Translation count */
        __( 'Migration complete. %1$d postmeta rows copied, %2$d WPML strings updated.', 'woomonogram' ),
        $result['postmeta_copied'],
        $result['st_updated']
    ), 60 );

    wp_safe_redirect( wp_get_referer() ?: admin_url() );
    exit;
}
function woomonogram_handle_cleanup() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions', 'woomonogram' ) );
    }
    check_admin_referer( 'woomonogram_cleanup' );

    $result = woomonogram_run_cleanup();
    set_transient( 'woomonogram_cleanup_message', sprintf(
        /* translators: %d: row count */
        __( 'Legacy data cleanup complete. %d rows deleted.', 'woomonogram' ),
        $result['rows_deleted']
    ), 60 );

    wp_safe_redirect( wp_get_referer() ?: admin_url() );
    exit;
}
function woomonogram_migration_result_notice() {
    $msg = get_transient( 'woomonogram_migration_message' );
    if ( $msg ) {
        delete_transient( 'woomonogram_migration_message' );
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
    }

    $cmsg = get_transient( 'woomonogram_cleanup_message' );
    if ( $cmsg ) {
        delete_transient( 'woomonogram_cleanup_message' );
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $cmsg ) . '</p></div>';
    }
}
