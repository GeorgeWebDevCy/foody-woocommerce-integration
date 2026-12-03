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
                $ids = self::scan( $type, 'retention', gmdate( 'Y-m-d H:i:s', time() - $days * 86400 ) );
                foreach ( $ids as $id ) {
                    $job = $type === 'gn_fwi_job' ? Jobs::data( $id ) : array();
                    if ( $job && in_array( $job['state'] ?? '', array( 'pending', 'retry', 'accepted', 'report_ready' ), true ) ) { continue; }
                    if ( $job && (int) ( $job['updated'] ?? 0 ) > time() - $days * 86400 ) { continue; }
                    wp_delete_post( $id, true );
                }
            }
            // Cap diagnostic history as well as its age, deleting in small batches.
            foreach ( get_posts( array( 'post_type' => 'gn_fwi_log', 'post_status' => 'private', 'fields' => 'ids', 'numberposts' => 200, 'offset' => 5000, 'orderby' => 'ID', 'order' => 'DESC' ) ) as $id ) { wp_delete_post( $id, true ); }
            foreach ( self::scan( 'gn_fwi_job', 'stale' ) as $id ) {
                $job = Jobs::data( $id );
                if ( in_array( $job['state'] ?? '', array( 'accepted', 'report_ready' ), true ) && (int) ( $job['updated'] ?? time() ) < time() - 21600 ) {
                    $job['state'] = 'needs_review'; $job['message'] = __( 'No final result after six hours. Check the provider before resubmitting.', 'foody-woocommerce-integration' ); Jobs::save( $id, $job );
                }
            }
        } finally { $lock->release(); }
    }
    private static function scan( string $type, string $purpose, ?string $before = null ): array {
        global $wpdb;
        $key = 'gn_fwi_scan_' . $purpose . '_' . $type;
        $cursor = max( 0, (int) get_option( $key, 0 ) );
        // A persistent ID cursor prevents retained records from blocking later rows.
        // The fixed type/status bounds ensure this never scans unrelated content.
        $sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status='private' AND ID>%d";
        $args = array( $type, $cursor );
        if ( $before !== null ) { $sql .= ' AND post_date_gmt<%s'; $args[] = $before; }
        $sql .= ' ORDER BY ID ASC LIMIT 200';
        $ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, ...$args ) ) );
        update_option( $key, $ids ? max( $ids ) : 0, false );
        return $ids;
    }
}
