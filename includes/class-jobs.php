<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Private job ledger and asynchronous worker, shared by catalog and promotions. */
final class Jobs {
    public static function register(): void {
        register_post_type( 'gn_fwi_job', array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false,
            'supports' => array( 'title' ), 'can_export' => false, 'rewrite' => false ) );
    }
    public static function create( string $type, string $method, string $path, ?array $payload, string $vendor = '', string $run = '' ): int {
        $id = wp_insert_post( array( 'post_type' => 'gn_fwi_job', 'post_status' => 'private', 'post_title' => ucfirst( $type ) . ' ' . gmdate( 'Y-m-d H:i:s' ) ), true );
        if ( is_wp_error( $id ) ) { throw new \RuntimeException( __( 'Cannot save background job.', 'foody-woocommerce-integration' ) ); }
        update_post_meta( $id, '_gn_fwi', array( 'type' => $type, 'method' => $method, 'path' => $path, 'payload' => $payload,
            'vendor' => $vendor, 'run' => $run, 'state' => 'pending', 'attempts' => 0, 'remote_id' => '', 'message' => '', 'updated' => time(),
            'expected_items' => count( $payload['products'] ?? array() ),
            'environment' => self::environment(), 'selection' => self::selection() ) );
        Logger::record( 'job_created', array( 'job_id' => $id, 'type' => $type, 'state' => 'pending' ) );
        if ( $run !== '' ) { update_post_meta( $id, '_gn_fwi_run', $run ); }
        update_post_meta( $id, '_gn_fwi_state', 'pending' );
        self::enqueue( 'gn_fwi_work_job', array( $id ), 3 );
        return $id;
    }
    public static function environment(): string {
        $s = Settings::get();
        return hash( 'sha256', $s['base_url'] . '|' . $s['chain_id'] . '|' . $s['client_id'] . '|' . implode( ',', $s['vendors'] ) );
    }
    public static function enqueue( string $hook, array $args, int $delay = 5 ): void {
        if ( function_exists( 'as_schedule_single_action' ) ) {
            $pending = as_get_scheduled_actions( array( 'hook' => $hook, 'args' => $args, 'group' => 'foody-integration', 'status' => 'pending', 'per_page' => 1 ), 'ids' );
            if ( ! $pending ) { as_schedule_single_action( time() + $delay, $hook, $args, 'foody-integration' ); }
        } elseif ( ! wp_next_scheduled( $hook, $args ) ) { wp_schedule_single_event( time() + $delay, $hook, $args ); }
    }
    public static function data( int $id ): array { return (array) get_post_meta( $id, '_gn_fwi', true ); }
    public static function selection(): string {
        $s = Settings::get();
        return hash( 'sha256', wp_json_encode( array_intersect_key( $s, array_flip( array( 'skus', 'categories', 'price_mode', 'send_quantity', 'max_quantity' ) ) ) ) );
    }
    public static function save( int $id, array $data ): void {
        $old = self::data( $id );
        $data['updated'] = time(); update_post_meta( $id, '_gn_fwi', $data );
        update_post_meta( $id, '_gn_fwi_state', $data['state'] ?? '' );
        if ( ( $old['state'] ?? '' ) !== ( $data['state'] ?? '' ) || ( $old['attempts'] ?? 0 ) !== ( $data['attempts'] ?? 0 ) ) {
            Logger::record( 'job_state', array( 'job_id' => $id, 'previous' => $old['state'] ?? '', 'state' => $data['state'] ?? '', 'attempts' => $data['attempts'] ?? 0, 'type' => $data['type'] ?? '' ) );
        }
    }
    public static function recent( int $limit = 30 ): array {
        return get_posts( array( 'post_type' => 'gn_fwi_job', 'post_status' => 'private', 'numberposts' => $limit, 'orderby' => 'ID', 'order' => 'DESC' ) );
    }
    public static function work( int $id ): void {
        $lock = Lock::acquire( 'job-' . $id, 120 );
        if ( ! $lock ) { return; }
        try {
            $data = self::data( $id );
            if ( ! $data || ! in_array( $data['state'], array( 'pending', 'retry' ), true ) ) { return; }
            if ( self::environment() !== $data['environment'] ) { $data['state'] = 'failed'; $data['message'] = __( 'Configuration changed. Create a fresh job.', 'foody-woocommerce-integration' ); self::save( $id, $data ); return; }
            if ( $data['type'] === 'catalog' && ( $data['selection'] ?? '' ) !== self::selection() ) { $data['state'] = 'failed'; $data['message'] = __( 'Product selection or pricing rules changed; create a fresh sync.', 'foody-woocommerce-integration' ); self::save( $id, $data ); return; }
            $s = Settings::get();
            if ( ! $s['enabled'] ) { $data['state'] = 'paused'; self::save( $id, $data ); return; }
            if ( $data['type'] === 'promotion' && ! $s['promotions_enabled'] ) { $data['state'] = 'paused'; self::save( $id, $data ); return; }
            $global = Lock::acquire( 'api-worker', 90 );
            if ( ! $global ) { self::enqueue( 'gn_fwi_work_job', array( $id ), 15 ); return; }
            try { $response = ( new Api() )->request( $data['method'], $data['path'], $data['payload'] ); }
            finally { $global->release(); }
            if ( is_wp_error( $response ) ) {
                ++$data['attempts'];
                $delay = (int) ( $response->get_error_data()['retry_after'] ?? 0 );
                $data['state'] = $delay && $data['attempts'] < 5 ? 'retry' : 'failed';
                $data['message'] = $response->get_error_message();
                self::save( $id, $data );
                if ( 'retry' === $data['state'] ) { self::enqueue( 'gn_fwi_work_job', array( $id ), max( $delay, 15 * ( 2 ** $data['attempts'] ) ) ); }
                return;
            }
            if ( $response['status'] !== 202 || empty( $response['data']['job_id'] ) ) {
                $data['state'] = 'failed'; $data['message'] = __( 'Expected HTTP 202 and a job ID; no completion assumed.', 'foody-woocommerce-integration' );
            } else {
                $data['remote_id'] = sanitize_text_field( $response['data']['job_id'] );
                update_post_meta( $id, '_gn_fwi_remote_id', $data['remote_id'] );
                $data['state'] = 'accepted'; $data['accepted_at'] = time(); $data['payload'] = null;
                $data['message'] = __( 'Accepted by Partner API; awaiting results.', 'foody-woocommerce-integration' );
                if ( $data['type'] === 'promotion' ) { self::enqueue( 'gn_fwi_poll_job', array( $id ), 60 ); }
            }
            self::save( $id, $data );
        } finally { $lock->release(); }
    }
    public static function poll( int $id ): void {
        $data = self::data( $id );
        if ( ! $data || $data['state'] !== 'accepted' || $data['type'] !== 'promotion' || $data['environment'] !== self::environment() || ! Settings::get()['enabled'] ) { return; }
        $data['polls'] = (int) ( $data['polls'] ?? 0 ) + 1;
        $api = new Api();
        $result = $api->request( 'GET', $api->path( 'promotion/jobs/' . rawurlencode( $data['remote_id'] ) ) );
        if ( is_wp_error( $result ) ) { $data['message'] = $result->get_error_message(); }
        else {
            $status = $result['data']['job_status'] ?? '';
            if ( in_array( $status, array( 'COMPLETED', 'FAILED', 'DUPLICATE' ), true ) ) {
                $data['state'] = strtolower( $status );
                $data['result'] = $result['data']['result'] ?? array();
                /* translators: %s: provider status code, not translated. */
                $data['message'] = sprintf( __( 'Remote status: %s. Review result details for item-level errors.', 'foody-woocommerce-integration' ), $status );
            }
        }
        self::save( $id, $data );
        if ( $data['state'] === 'accepted' && $data['polls'] < 30 ) { self::enqueue( 'gn_fwi_poll_job', array( $id ), 120 ); }
        elseif ( $data['state'] === 'accepted' ) { $data['state'] = 'needs_review'; $data['message'] = __( 'Promotion status polling expired. Check the provider before resubmitting.', 'foody-woocommerce-integration' ); self::save( $id, $data ); }
    }
    public static function webhook( \WP_REST_Request $request ) {
        $s = Settings::get();
        $secret = Settings::open( $s['webhook_secret'] );
        $raw = $request->get_body();
        if ( strlen( $raw ) > 1048576 ) { return new \WP_Error( 'size', __( 'Payload too large.', 'foody-woocommerce-integration' ), array( 'status' => 413 ) ); }
        // WP normally receives the uncompressed entity. Reject unsupported encodings;
        // hashing a transformed body would not authenticate the original message.
        if ( $request->get_header( 'content-encoding' ) && $request->get_header( 'content-encoding' ) !== 'identity' ) { return new \WP_Error( 'encoding', __( 'Use uncompressed webhook payloads.', 'foody-woocommerce-integration' ), array( 'status' => 415 ) ); }
        $signature = $request->get_header( 'x-dh-signature' );
        $valid = $secret && ( $s['webhook_mode'] === 'static'
            ? hash_equals( $secret, (string) $request->get_header( 'authorization' ) )
            : ( preg_match( '/^[a-f0-9]{64}$/D', $signature ) && hash_equals( hash_hmac( 'sha256', $raw, $secret ), $signature ) ) );
        if ( ! $valid ) { return new \WP_Error( 'auth', __( 'Invalid webhook authentication.', 'foody-woocommerce-integration' ), array( 'status' => 401 ) ); }
        $body = json_decode( $raw, true );
        if ( ! is_array( $body ) || ! isset( $body['job_id'] ) || ! is_string( $body['job_id'] ) || '' === trim( $body['job_id'] ) || strlen( $body['job_id'] ) > 200 ) { return new \WP_Error( 'body', __( 'Missing or invalid job identifier.', 'foody-woocommerce-integration' ), array( 'status' => 400 ) ); }
        $posts = get_posts( array( 'post_type' => 'gn_fwi_job', 'post_status' => 'private', 'numberposts' => 10, 'fields' => 'ids',
            'meta_key' => '_gn_fwi_remote_id', 'meta_value' => sanitize_text_field( $body['job_id'] ) ) );
        foreach ( $posts as $id ) {
            $data = self::data( $id );
            if ( $data['remote_id'] !== $body['job_id'] || $data['environment'] !== self::environment() ) { continue; }
            $vendor = $body['platform_vendor_id'] ?? $body['vendor_id'] ?? '';
            if ( $vendor !== $data['vendor'] ) { return new \WP_Error( 'vendor', __( 'Vendor does not match job.', 'foody-woocommerce-integration' ), array( 'status' => 400 ) ); }
            $lock = Lock::acquire( 'job-' . $id );
            if ( ! $lock ) { return new \WP_Error( 'busy', __( 'Job is busy; retry.', 'foody-woocommerce-integration' ), array( 'status' => 503 ) ); }
            try {
                $data = self::data( $id );
                if ( in_array( $data['state'], array( 'completed', 'report_ready', 'report_reviewed', 'item_errors' ), true ) ) { return new \WP_REST_Response( array( 'received' => true ), 200 ); }
                $status = $body['status'] ?? $body['job_status'] ?? '';
                if ( ! in_array( $status, array( 'COMPLETED', 'FAILED' ), true ) ) { return new \WP_Error( 'status', __( 'Unsupported job status.', 'foody-woocommerce-integration' ), array( 'status' => 400 ) ); }
                $data['state'] = $status === 'FAILED' ? 'failed' : 'report_ready';
                /* translators: %s: provider status code, not translated. */
                $data['message'] = sprintf( __( 'Job %s. Item outcomes require report review.', 'foody-woocommerce-integration' ), $status );
                $data['report_url'] = isset( $body['download_url'] ) && is_string( $body['download_url'] ) ? esc_url_raw( $body['download_url'] ) : '';
                self::save( $id, $data );
                if ( $data['state'] === 'report_ready' && $data['type'] === 'catalog' ) { self::enqueue( 'gn_fwi_fetch_report', array( $id ), 5 ); }
                return new \WP_REST_Response( array( 'received' => true ), 200 );
            } finally { $lock->release(); }
        }
        // A callback can beat persistence of the remote job ID. Ask the provider
        // to retry callbacks for our current vendors rather than silently losing it.
        $vendor = $body['platform_vendor_id'] ?? $body['vendor_id'] ?? '';
        if ( in_array( $vendor, $s['vendors'], true ) ) {
            Logger::record( 'webhook_unmatched' );
            return new \WP_Error( 'unmatched', __( 'Job not yet available; retry callback.', 'foody-woocommerce-integration' ), array( 'status' => 503 ) );
        }
        return new \WP_REST_Response( array( 'received' => true, 'matched' => false ), 200 );
    }
}
