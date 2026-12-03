<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

final class Settings {
    public const OPTION = 'gn_fwi_settings';

    public static function defaults(): array {
        return array( 'enabled' => false, 'interval' => 60, 'base_url' => 'https://sandbox.partner.deliveryhero.io',
            'market' => 'CY', 'client_id' => '', 'client_secret' => '', 'chain_id' => '', 'vendors' => array(),
            'skus' => array(), 'categories' => array(), 'price_mode' => 'current', 'send_quantity' => false,
            'max_quantity' => '', 'webhook_mode' => 'hmac', 'webhook_secret' => '', 'download_hosts' => array(),
            'promotions_enabled' => false, 'market_confirmed' => false, 'retention_days' => 30 );
    }

    public static function get(): array {
        return array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) );
    }

    public static function seal( string $value ): string {
        if ( '' === $value ) { return ''; }
        if ( ! function_exists( 'openssl_encrypt' ) ) { throw new \RuntimeException( __( 'OpenSSL is required to store credentials.', 'foody-woocommerce-integration' ) ); }
        $iv = random_bytes( 12 );
        $tag = '';
        $cipher = openssl_encrypt( $value, 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv, $tag );
        if ( false === $cipher ) { throw new \RuntimeException( __( 'Credential encryption failed.', 'foody-woocommerce-integration' ) ); }
        return base64_encode( $iv . $tag . $cipher );
    }

    public static function open( string $value ): string {
        if ( '' === $value ) { return ''; }
        $bytes = base64_decode( $value, true );
        if ( false === $bytes || strlen( $bytes ) < 29 || ! function_exists( 'openssl_decrypt' ) ) { return ''; }
        $plain = openssl_decrypt( substr( $bytes, 28 ), 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, substr( $bytes, 0, 12 ), substr( $bytes, 12, 16 ) );
        return false === $plain ? '' : $plain;
    }

    public static function api_url( string $url ): bool {
        $parts = wp_parse_url( $url );
        return is_array( $parts ) && ( $parts['scheme'] ?? '' ) === 'https'
            && preg_match( '/^(?:[a-z0-9-]+\.)partner\.deliveryhero\.io$/D', $parts['host'] ?? '' )
            && empty( $parts['user'] ) && empty( $parts['pass'] ) && empty( $parts['query'] )
            && empty( $parts['fragment'] ) && empty( $parts['port'] ) && in_array( $parts['path'] ?? '', array( '', '/' ), true );
    }

    public static function lines( $input ): array {
        $parts = is_array( $input ) ? $input : preg_split( '/[\r\n,]+/', (string) $input );
        return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', $parts ) ), 'strlen' ) ) );
    }

    public static function validate( array $input ) {
        $old = self::get();
        $value = $old;
        foreach ( array( 'enabled', 'send_quantity', 'promotions_enabled', 'market_confirmed' ) as $key ) { $value[ $key ] = ! empty( $input[ $key ] ); }
        $interval = filter_var( $input['interval'] ?? 60, FILTER_VALIDATE_INT );
        if ( false === $interval || $interval < 1 || $interval > 10080 ) { return new \WP_Error( 'interval', __( 'Sync interval must be 1-10080 minutes.', 'foody-woocommerce-integration' ) ); }
        $value['interval'] = $interval;
        $retention = filter_var( $input['retention_days'] ?? $old['retention_days'], FILTER_VALIDATE_INT );
        if ( false === $retention || $retention < 7 || $retention > 90 ) { return new \WP_Error( 'retention', __( 'History retention must be 7-90 days.', 'foody-woocommerce-integration' ) ); }
        $value['retention_days'] = $retention;
        $value['base_url'] = rtrim( trim( (string) ( $input['base_url'] ?? '' ) ), '/' );
        if ( ! self::api_url( $value['base_url'] ) ) { return new \WP_Error( 'host', __( 'Use an HTTPS *.partner.deliveryhero.io host confirmed by your account manager.', 'foody-woocommerce-integration' ) ); }
        foreach ( array( 'chain_id', 'client_id' ) as $key ) { $value[ $key ] = sanitize_text_field( $input[ $key ] ?? '' ); }
        $value['market'] = in_array( $input['market'] ?? '', array( 'CY', 'GR' ), true ) ? $input['market'] : 'CY';
        $value['price_mode'] = ( $input['price_mode'] ?? '' ) === 'regular' ? 'regular' : 'current';
        $value['webhook_mode'] = ( $input['webhook_mode'] ?? '' ) === 'static' ? 'static' : 'hmac';
        foreach ( array( 'vendors', 'skus', 'download_hosts' ) as $key ) { $value[ $key ] = self::lines( $input[ $key ] ?? '' ); }
        foreach ( $value['download_hosts'] as $host ) {
            if ( ! preg_match( '/^(?=.{1,253}$)[a-z0-9]+(?:[.-][a-z0-9]+)*\.[a-z]{2,}$/D', $host ) ) { return new \WP_Error( 'download_host', __( 'Enter exact lowercase report hostnames, without URLs or wildcards.', 'foody-woocommerce-integration' ) ); }
        }
        foreach ( $value['vendors'] as $vendor ) {
            if ( '*' === $vendor || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $vendor ) ) { return new \WP_Error( 'vendor', __( 'Use explicit vendor IDs; wildcard scope is not supported.', 'foody-woocommerce-integration' ) ); }
        }
        $value['categories'] = array_values( array_filter( array_map( 'absint', self::lines( $input['categories'] ?? '' ) ) ) );
        foreach ( $value['categories'] as $id ) { if ( ! term_exists( $id, 'product_cat' ) ) { return new \WP_Error( 'category', __( 'An included category does not exist.', 'foody-woocommerce-integration' ) ); } }
        $max = (string) ( $input['max_quantity'] ?? '' );
        if ( '' !== $max && ( ! ctype_digit( $max ) || (int) $max < 1 ) ) { return new \WP_Error( 'max', __( 'Maximum units per order must be blank or a positive integer.', 'foody-woocommerce-integration' ) ); }
        $value['max_quantity'] = $max;
        try {
            foreach ( array( 'client_secret', 'webhook_secret' ) as $key ) {
                if ( ! empty( $input[ 'clear_' . $key ] ) ) { $value[ $key ] = ''; }
                elseif ( isset( $input[ $key ] ) && '' !== $input[ $key ] ) { $value[ $key ] = self::seal( (string) $input[ $key ] ); }
            }
        } catch ( \Throwable $e ) { return new \WP_Error( 'encryption', $e->getMessage() ); }
        if ( $value['enabled'] && ( ! $value['market_confirmed'] || ! $value['chain_id'] || ! $value['client_id'] || ! self::open( $value['client_secret'] ) || ! $value['vendors'] || ( ! $value['skus'] && ! $value['categories'] ) || ! self::open( $value['webhook_secret'] ) ) ) {
            return new \WP_Error( 'setup', __( 'Before enabling sync, confirm your environment and configure credentials, chain, vendors, product scope and webhook secret.', 'foody-woocommerce-integration' ) );
        }
        return $value;
    }
}

final class Lock {
    private string $name;
    private string $token;
    private function __construct( string $name, string $token ) { $this->name = $name; $this->token = $token; }
    public static function acquire( string $key, int $ttl = 120 ): ?self {
        global $wpdb;
        $name = 'gn_fwi_lock_' . md5( $key );
        $old = get_option( $name );
        if ( is_string( $old ) && (int) explode( '|', $old )[0] < time() ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $name, $old ) );
            wp_cache_delete( $name, 'options' );
        }
        $token = ( time() + $ttl ) . '|' . wp_generate_uuid4();
        return add_option( $name, $token, '', false ) ? new self( $name, $token ) : null;
    }
    public function release(): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $this->name, $this->token ) );
        wp_cache_delete( $this->name, 'options' );
    }
}
