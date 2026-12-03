<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** OAuth and bounded HTTP transport. Never returns remote error bodies containing secrets. */
final class Api {
    private array $settings;
    public function __construct( ?array $settings = null ) { $this->settings = $settings ?? Settings::get(); }
    public function path( string $suffix, ?string $vendor = null ): string {
        $path = '/v2/chains/' . rawurlencode( $this->settings['chain_id'] );
        if ( null !== $vendor ) { $path .= '/vendors/' . rawurlencode( $vendor ); }
        return $path . '/' . ltrim( $suffix, '/' );
    }
    public function token_key(): string {
        return 'gn_fwi_token_' . md5( $this->settings['base_url'] . $this->settings['client_id'] . $this->settings['client_secret'] );
    }
    public function forget_token(): void { delete_transient( $this->token_key() ); }
    private function quota() {
        $lock = Lock::acquire( 'http-quota', 10 );
        if ( ! $lock ) { return new \WP_Error( 'busy', __( 'Another API request is reserving a rate-limit slot.', 'foody-woocommerce-integration' ), array( 'retry_after' => 3 ) ); }
        try {
            $state = get_option( 'gn_fwi_http_quota', array( 'start' => time(), 'count' => 0 ) );
            if ( $state['start'] + 60 <= time() ) { $state = array( 'start' => time(), 'count' => 0 ); }
            // Half the conservative vendor limit leaves headroom for other clients/tools.
            if ( $state['count'] >= 30 ) { return new \WP_Error( 'rate_limit', __( 'Local request limit reached.', 'foody-woocommerce-integration' ), array( 'retry_after' => max( 2, $state['start'] + 61 - time() ) ) ); }
            ++$state['count'];
            update_option( 'gn_fwi_http_quota', $state, false );
            return true;
        } finally { $lock->release(); }
    }
    public function token() {
        $saved = get_transient( $this->token_key() );
        if ( is_string( $saved ) && ( $plain = Settings::open( $saved ) ) ) { return $plain; }
        $lock = Lock::acquire( 'oauth', 60 );
        if ( ! $lock ) { return new \WP_Error( 'oauth_busy', __( 'Token renewal is already running.', 'foody-woocommerce-integration' ), array( 'retry_after' => 5 ) ); }
        try {
            $result = $this->http( 'POST', '/v2/oauth/token', array( 'grant_type' => 'client_credentials',
                'client_id' => $this->settings['client_id'], 'client_secret' => Settings::open( $this->settings['client_secret'] ) ), '', true );
            if ( is_wp_error( $result ) ) { return $result; }
            $data = $result['data'];
            if ( empty( $data['access_token'] ) || ! is_string( $data['access_token'] ) || ( $data['token_type'] ?? '' ) !== 'Bearer' || (int) ( $data['expires_in'] ?? 0 ) < 120 ) {
                return new \WP_Error( 'oauth_response', __( 'The token response is missing a valid Bearer token and expiry.', 'foody-woocommerce-integration' ) );
            }
            set_transient( $this->token_key(), Settings::seal( $data['access_token'] ), min( 7200, (int) $data['expires_in'] ) - 90 );
            Logger::record( 'oauth_renewed' );
            return $data['access_token'];
        } finally { $lock->release(); }
    }
    public function request( string $method, string $path, ?array $body = null ) {
        $token = $this->token();
        if ( is_wp_error( $token ) ) { return $token; }
        $result = $this->http( $method, $path, $body, $token );
        if ( is_wp_error( $result ) && ( $result->get_error_data()['status'] ?? 0 ) === 401 ) {
            $this->forget_token();
            $token = $this->token();
            if ( is_wp_error( $token ) ) { return $token; }
            return $this->http( $method, $path, $body, $token );
        }
        return $result;
    }
    private function http( string $method, string $path, ?array $body, string $token, bool $form = false ) {
        if ( ! Settings::api_url( $this->settings['base_url'] ) || ! str_starts_with( $path, '/v2/' ) || str_contains( $path, '://' ) ) {
            return new \WP_Error( 'url', __( 'API URL is invalid.', 'foody-woocommerce-integration' ) );
        }
        $quota = $this->quota();
        if ( is_wp_error( $quota ) ) { return $quota; }
        $args = array( 'method' => $method, 'timeout' => 25, 'redirection' => 0, 'limit_response_size' => 2097152,
            'headers' => array( 'Accept' => 'application/json', 'Content-Type' => $form ? 'application/x-www-form-urlencoded' : 'application/json' ),
            'user-agent' => 'Foody-WooCommerce/' . GN_FWI_VERSION );
        if ( $token ) { $args['headers']['Authorization'] = 'Bearer ' . $token; }
        if ( null !== $body ) { $args['body'] = $form ? http_build_query( $body, '', '&' ) : wp_json_encode( $body ); }
        $response = wp_safe_remote_request( $this->settings['base_url'] . $path, $args );
        if ( is_wp_error( $response ) ) { Logger::record( 'api_transport' ); return new \WP_Error( 'transport', __( 'API transport failed; remote acceptance is unknown.', 'foody-woocommerce-integration' ), array( 'retry_after' => 60 ) ); }
        $status = (int) wp_remote_retrieve_response_code( $response );
        Logger::record( 'api_response', array( 'http_status' => $status ) );
        if ( $status < 200 || $status >= 300 ) {
            $retry = wp_remote_retrieve_header( $response, 'retry-after' );
            $delay = ctype_digit( (string) $retry ) ? (int) $retry : ( $retry ? max( 1, (int) strtotime( $retry ) - time() ) : 60 );
            /* translators: %d: HTTP response status code. */
            return new \WP_Error( 'http_' . $status, sprintf( __( 'Partner API returned HTTP %d.', 'foody-woocommerce-integration' ), $status ), array( 'status' => $status, 'retry_after' => ( $status === 429 || $status >= 500 ) ? min( 86400, max( 5, $delay ) ) : 0 ) );
        }
        $raw = wp_remote_retrieve_body( $response );
        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) ) { return new \WP_Error( 'json', __( 'Partner API returned an invalid JSON object.', 'foody-woocommerce-integration' ) ); }
        return array( 'status' => $status, 'data' => $data );
    }
    public function report( string $url ) {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' || ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) || ! empty( $parts['port'] )
            || ! in_array( strtolower( $parts['host'] ?? '' ), $this->settings['download_hosts'], true ) ) {
            return new \WP_Error( 'report_host', __( 'Report host is not in your configured allowlist.', 'foody-woocommerce-integration' ) );
        }
        $response = wp_safe_remote_get( $url, array( 'timeout' => 25, 'redirection' => 0, 'limit_response_size' => 2097152 ) );
        if ( is_wp_error( $response ) ) { return new \WP_Error( 'report', __( 'Could not download the job report.', 'foody-woocommerce-integration' ), array( 'retry_after' => 60 ) ); }
        $status = (int) wp_remote_retrieve_response_code( $response );
        /* translators: %d: HTTP response status code. */
        if ( $status !== 200 ) { return new \WP_Error( 'report', sprintf( __( 'Report download returned HTTP %d.', 'foody-woocommerce-integration' ), $status ), array( 'retry_after' => $status === 429 || $status >= 500 ? 120 : 0 ) ); }
        $body = wp_remote_retrieve_body( $response );
        if ( strlen( $body ) >= 2097152 ) { return new \WP_Error( 'report_size', __( 'Report is too large; no complete report assumed.', 'foody-woocommerce-integration' ) ); }
        return $body;
    }
}
