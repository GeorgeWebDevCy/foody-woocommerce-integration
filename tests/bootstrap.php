<?php
// In-memory WordPress adapters for deterministic public-interface behavior tests.
// These tests do not replace a real WordPress activation/upgrade test.
define( 'ABSPATH', __DIR__ . '/' );
define( 'GN_FWI_VERSION', '0.1.0' );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['options'] = $GLOBALS['transients'] = $GLOBALS['posts'] = $GLOBALS['meta'] = $GLOBALS['events'] = $GLOBALS['http_calls'] = $GLOBALS['http_queue'] = array();
$GLOBALS['filters'] = array();
function __( $s, $domain = '' ) { return $s; }
function esc_html__( $s, $domain = '' ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function has_filter( $tag ) { return ! empty( $GLOBALS['filters'][ $tag ] ); }
function apply_filters( $tag, $value, ...$args ) { foreach ( $GLOBALS['filters'][ $tag ] ?? array() as $callback ) { $value = $callback( $value, ...$args ); } return $value; }
function do_action( $tag, ...$args ) { foreach ( $GLOBALS['filters'][ $tag ] ?? array() as $callback ) { $callback( ...$args ); } }
function get_term( $id, $tax ) { return (object) array( 'term_id' => $id, 'term_taxonomy_id' => $id + 1000 ); }
class WP_Error {
    public function __construct( public string $code = '', public string $message = '', public $data = null ) {}
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
    public function get_error_code() { return $this->code; }
}
class WP_REST_Request {
    public function __construct( private string $body = '', private array $headers = array() ) {}
    public function get_body() { return $this->body; }
    public function get_header( $key ) { return $this->headers[ $key ] ?? ''; }
}
class WP_REST_Response {
    public function __construct( public $data, public int $status ) {}
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) { return false; } $GLOBALS['options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); }
function get_transient( $k ) { $v = $GLOBALS['transients'][ $k ] ?? null; return $v && $v[1] > time() ? $v[0] : false; }
function set_transient( $k, $v, $ttl ) { $GLOBALS['transients'][ $k ] = array( $v, time() + $ttl ); }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); }
function wp_salt( $x ) { return 'synthetic-test-site-salt-never-a-real-credential'; }
function wp_parse_url( $s ) { return parse_url( $s ); }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function absint( $n ) { return abs( (int) $n ); }
function term_exists( $id, $tax ) { return in_array( (int) $id, array( 10, 20 ), true ) ? $id : false; }
function wp_cache_delete( $x, $y ) {}
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function wp_safe_remote_request( $url, $args ) {
    $GLOBALS['http_calls'][] = array( $url, $args );
    if ( ! $GLOBALS['http_queue'] ) { throw new RuntimeException( 'Unexpected HTTP call: ' . $url ); }
    return array_shift( $GLOBALS['http_queue'] );
}
function wp_safe_remote_get( $url, $args ) { return wp_safe_remote_request( $url, $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['status']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_retrieve_header( $r, $k ) { return $r['headers'][ $k ] ?? ''; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['events'][ $hook ] ); }
function wp_schedule_event( $ts, $schedule, $hook ) { $GLOBALS['events'][ $hook ] = array( $ts, $schedule ); }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['events'][ $hook ][0] ?? false; }
function wp_schedule_single_event( $ts, $hook, $args ) { $GLOBALS['events'][ $hook ] = array( $ts, $args ); }
function wp_insert_post( $p, $error = false ) { $id = $GLOBALS['posts'] ? max( array_keys( $GLOBALS['posts'] ) ) + 1 : 1; $GLOBALS['posts'][ $id ] = $p; return $id; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; }
function get_posts( $args ) {
    $ids = array_keys( $GLOBALS['posts'] );
    if ( isset( $args['post_type'] ) ) { $ids = array_values( array_filter( $ids, fn( $id ) => $GLOBALS['posts'][ $id ]['post_type'] === $args['post_type'] ) ); }
    if ( isset( $args['meta_key'] ) ) { $ids = array_values( array_filter( $ids, fn( $id ) => get_post_meta( $id, $args['meta_key'], true ) === $args['meta_value'] ) ); }
    if ( isset( $args['date_query'] ) ) { $before = strtotime( $args['date_query'][0]['before'] . ' UTC' ); $ids = array_values( array_filter( $ids, fn( $id ) => strtotime( ( $GLOBALS['posts'][ $id ]['post_date_gmt'] ?? gmdate( 'Y-m-d H:i:s' ) ) . ' UTC' ) < $before ) ); }
    if ( ( $args['order'] ?? 'DESC' ) === 'DESC' ) { rsort( $ids ); }
    $ids = array_slice( $ids, $args['offset'] ?? 0, $args['numberposts'] ?? count( $ids ) );
    return ( $args['fields'] ?? '' ) === 'ids' ? $ids : array_map( fn( $id ) => (object) array( 'ID' => $id ), $ids );
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ $id ], $GLOBALS['meta'][ $id ] ); }
function esc_url_raw( $v ) { return $v; }
function wc_get_product_term_ids( $id, $tax ) { return array( 20 ); }
function get_ancestors( $id, $tax, $type ) { return array( 10 ); }
function wc_get_price_including_tax( $p, $args ) { return (float) $args['price']; }
function wc_get_product( $id ) { return $GLOBALS['products'][ $id ] ?? null; }
class TestWpdb {
    public string $options = 'wp_options';
    public string $posts = 'wp_posts';
    public function prepare( $q, ...$args ) { return $args; }
    public function query( $args ) { if ( get_option( $args[0] ) === $args[1] ) { delete_option( $args[0] ); } }
    public function get_col( $args ) {
        $ids=array_keys($GLOBALS['posts']);sort($ids);
        return array_slice(array_values(array_filter($ids,function($id)use($args){$p=$GLOBALS['posts'][$id];return $p['post_type']===$args[0]&&($p['post_status']??'')==='private'&&$id>$args[1]&&(!isset($args[2])||($p['post_date_gmt']??gmdate('Y-m-d H:i:s'))<$args[2]);})),0,200);
    }
}
$GLOBALS['wpdb'] = new TestWpdb();
class Product {
    public string $visibility = 'visible';
    public function __construct( public string $sku = 'SKU-001', public string $status = 'instock', public string $price = '19.99', public string $regular = '24.99', public $quantity = 2, public int $id = 123 ) {}
    public function get_type() { return 'simple'; }
    public function get_status() { return 'publish'; }
    public function is_virtual() { return false; }
    public function is_downloadable() { return false; }
    public function get_catalog_visibility() { return $this->visibility; }
    public function get_sku() { return $this->sku; }
    public function get_id() { return $this->id; }
    public function get_price( $context = 'view' ) { return $context !== 'edit' && ! empty( $GLOBALS['test_currency'] ) ? (string) ( (float) $this->price * 2 ) : $this->price; }
    public function get_regular_price( $context = 'view' ) { return $context !== 'edit' && ! empty( $GLOBALS['test_currency'] ) ? (string) ( (float) $this->regular * 2 ) : $this->regular; }
    public function get_stock_status() { return $this->status; }
    public function managing_stock() { return null !== $this->quantity; }
    public function get_stock_managed_by_id() { return 123; }
    public function get_stock_quantity() { return $this->quantity; }
}
foreach ( array( 'settings', 'multilingual', 'logger', 'api', 'jobs', 'reports', 'catalog', 'promotions' ) as $file ) { require __DIR__ . '/../includes/class-' . $file . '.php'; }
