<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Local diagnostic events. Deliberately never accepts payloads, URLs or credentials. */
final class Logger {
    public static function register(): void {
        register_post_type( 'gn_fwi_log', array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false,
            'can_export' => false, 'rewrite' => false, 'supports' => array( 'title' ) ) );
    }
    public static function record( string $event, array $context = array() ): void {
        $allowed = array( 'job_created', 'job_state', 'report_summary', 'api_response', 'api_transport', 'oauth_renewed', 'webhook_unmatched', 'settings_saved', 'plugin_loaded' );
        if ( ! in_array( $event, $allowed, true ) ) { return; }
        $safe = array();
        foreach ( array( 'job_id', 'http_status', 'attempts', 'rows', 'failed', 'unknown', 'successful', 'retention_days' ) as $key ) {
            if ( isset( $context[ $key ] ) && is_numeric( $context[ $key ] ) ) { $safe[ $key ] = max( 0, (int) $context[ $key ] ); }
        }
        foreach ( array( 'state', 'previous', 'type' ) as $key ) {
            if ( isset( $context[ $key ] ) && in_array( $context[ $key ], array( 'catalog', 'export', 'promotion', 'pending', 'retry', 'failed', 'paused', 'accepted', 'completed', 'duplicate', 'report_ready', 'report_reviewed', 'item_errors', 'needs_review' ), true ) ) { $safe[ $key ] = $context[ $key ]; }
        }
        $id = wp_insert_post( array( 'post_type' => 'gn_fwi_log', 'post_status' => 'private', 'post_title' => $event ), true );
        if ( ! is_wp_error( $id ) && $id ) { update_post_meta( $id, '_gn_fwi_log', array( 'time' => gmdate( 'c' ), 'event' => $event, 'context' => $safe ) ); }
    }
    public static function recent( int $limit = 100 ): array {
        $rows = array();
        foreach ( get_posts( array( 'post_type' => 'gn_fwi_log', 'post_status' => 'private', 'numberposts' => min( 500, max( 1, $limit ) ), 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids' ) ) as $id ) {
            $row = get_post_meta( $id, '_gn_fwi_log', true );
            if ( is_array( $row ) ) { $rows[] = $row; }
        }
        return $rows;
    }
    public static function maintain(): void {
        $lock = Lock::acquire( 'maintenance', 120 );
        if ( ! $lock ) { return; }
        try {
            $days = Settings::get()['retention_days'];
            // Bounded work per hourly pass; never touch another plugin's records.
            foreach ( array( 'gn_fwi_log', 'gn_fwi_job' ) as $type ) {
                $ids = get_posts( array( 'post_type' => $type, 'post_status' => 'private', 'fields' => 'ids', 'numberposts' => 200,
                    'date_query' => array( array( 'before' => gmdate( 'Y-m-d H:i:s', time() - $days * 86400 ), 'column' => 'post_date_gmt' ) ), 'orderby' => 'ID', 'order' => 'ASC' ) );
                foreach ( $ids as $id ) {
                    $job = $type === 'gn_fwi_job' ? Jobs::data( $id ) : array();
                    if ( $job && in_array( $job['state'] ?? '', array( 'pending', 'retry', 'accepted', 'report_ready' ), true ) ) { continue; }
                    if ( $job && (int) ( $job['updated'] ?? 0 ) > time() - $days * 86400 ) { continue; }
                    wp_delete_post( $id, true );
                }
            }
            // Cap diagnostic history as well as its age, deleting in small batches.
            foreach ( get_posts( array( 'post_type' => 'gn_fwi_log', 'post_status' => 'private', 'fields' => 'ids', 'numberposts' => 200, 'offset' => 5000, 'orderby' => 'ID', 'order' => 'DESC' ) ) as $id ) { wp_delete_post( $id, true ); }
            foreach ( Jobs::recent( 200 ) as $post ) {
                $job = Jobs::data( $post->ID );
                if ( in_array( $job['state'] ?? '', array( 'accepted', 'report_ready' ), true ) && (int) ( $job['updated'] ?? time() ) < time() - 21600 ) {
                    $job['state'] = 'needs_review'; $job['message'] = __( 'No final result after six hours. Check the provider before resubmitting.', 'foody-woocommerce-integration' ); Jobs::save( $post->ID, $job );
                }
            }
        } finally { $lock->release(); }
    }
}
