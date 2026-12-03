<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Authenticated UI transport; polling reads local state and never drives workers. */
final class Live {
    public function register(): void {
        add_action( 'wp_ajax_gn_fwi_action', array( new Admin(), 'handle' ) );
        add_action( 'wp_ajax_gn_fwi_status', array( $this, 'status' ) );
        add_action( 'admin_enqueue_scripts', static function () {
            if ( ( $_GET['page'] ?? '' ) !== 'gn-fwi' || ! current_user_can( 'manage_options' ) ) { return; }
            wp_enqueue_script( 'gn-fwi-admin', plugins_url( 'assets/admin.js', GN_FWI_FILE ), array(), GN_FWI_VERSION, true );
            wp_enqueue_style( 'gn-fwi-admin', plugins_url( 'assets/admin.css', GN_FWI_FILE ), array(), GN_FWI_VERSION );
            wp_localize_script( 'gn-fwi-admin', 'gnFwiLive', array(
                'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'gn_fwi_live' ),
                'working' => __( 'Working… Please wait.', 'foody-woocommerce-integration' ),
                'error' => __( 'The request could not be confirmed. Refresh and check the result before trying again; it may already have run.', 'foody-woocommerce-integration' ),
                'offline' => __( 'Live updates unavailable. Refresh the page to check current results.', 'foody-woocommerce-integration' ),
                'paused' => __( 'Live updates paused after 15 minutes. Resume to check again.', 'foody-woocommerce-integration' ),
                'resume' => __( 'Resume live updates', 'foody-woocommerce-integration' ),
                'updated' => __( 'Job status updated.', 'foody-woocommerce-integration' ),
            ) );
        } );
    }
    public function status(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array(), 403 ); }
        check_ajax_referer( 'gn_fwi_live', 'nonce' );
        ob_start(); self::progress(); $progress = ob_get_clean();
        ob_start(); ( new Admin() )->jobs(); $jobs = ob_get_clean();
        nocache_headers();
        wp_send_json_success( array( 'progress' => $progress, 'jobs' => $jobs ) );
    }
    public static function counts( string $run ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT s.meta_value AS state, COUNT(*) AS total FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} r ON r.post_id=p.ID AND r.meta_key='_gn_fwi_run'
             INNER JOIN {$wpdb->postmeta} s ON s.post_id=p.ID AND s.meta_key='_gn_fwi_state'
             WHERE p.post_type='gn_fwi_job' AND p.post_status='private' AND r.meta_value=%s GROUP BY s.meta_value", $run
        ), ARRAY_A );
        $counts = array();
        foreach ( $rows as $row ) { $counts[ $row['state'] ] = (int) $row['total']; }
        return $counts;
    }
    public static function progress(): void {
        $run = get_option( 'gn_fwi_catalog_run', array() );
        if ( empty( $run['id'] ) ) { return; }
        $counts = self::counts( (string) $run['id'] );
        $total = (int) ( $run['queued'] ?? 0 );
        $settled = array_sum( array_intersect_key( $counts, array_flip( array( 'report_reviewed', 'item_errors', 'needs_review', 'failed', 'paused' ) ) ) );
        $attention = array_sum( array_intersect_key( $counts, array_flip( array( 'item_errors', 'needs_review', 'failed', 'paused' ) ) ) );
        $waiting = (int) ( $counts['accepted'] ?? 0 ) + (int) ( $counts['report_ready'] ?? 0 );
        $tracked = array_sum( $counts );
        echo '<section class="gn-fwi-progress-card" aria-labelledby="gn-fwi-progress-title"><h2 id="gn-fwi-progress-title">' . esc_html__( 'Latest catalog run', 'foody-woocommerce-integration' ) . '</h2>';
        if ( ! empty( $run['planning'] ) ) {
            echo '<progress aria-label="' . esc_attr__( 'Planning catalog batches', 'foody-woocommerce-integration' ) . '"></progress>';
            /* translators: 1: pages scanned, 2: batches queued, 3: skipped invalid-price products. */
            echo '<p>' . esc_html( sprintf( __( 'Planning: %1$d pages scanned, %2$d batches queued, %3$d skipped for invalid prices.', 'foody-woocommerce-integration' ), max( 0, (int) $run['page'] - 1 ), $total, (int) $run['skipped'] ) ) . '</p>';
        } elseif ( $total && $tracked === $total ) {
            echo '<progress max="' . esc_attr( $total ) . '" value="' . esc_attr( min( $total, $settled ) ) . '" aria-label="' . esc_attr__( 'Batches with results or requiring attention', 'foody-woocommerce-integration' ) . '"></progress>';
            /* translators: 1: settled batches, 2: total batches, 3: attention batches. */
            echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d batches settled; %3$d require attention. Settled does not mean every item succeeded.', 'foody-woocommerce-integration' ), $settled, $total, $attention ) ) . '</p>';
        } else {
            echo '<p>' . esc_html( $total ? __( 'Complete progress counts are unavailable for this older or partially retained run. Review individual jobs.', 'foody-woocommerce-integration' ) : __( 'Planning finished with no eligible product batches.', 'foody-woocommerce-integration' ) ) . '</p>';
        }
        if ( $waiting ) {
            /* translators: %d: batches waiting for provider results or report processing. */
            echo '<p>' . esc_html( sprintf( __( '%d batches await provider results or report processing. Provider completion percentage is unknown.', 'foody-woocommerce-integration' ), $waiting ) ) . '</p>';
        }
        echo '<p class="description">' . esc_html__( 'Live status checks read WordPress only. Background work still requires WP-Cron or Action Scheduler.', 'foody-woocommerce-integration' ) . '</p></section>';
    }
}
