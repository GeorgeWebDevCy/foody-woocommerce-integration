<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

final class Catalog {
    public const HOOK = 'gn_fwi_catalog_sync';
    public static function schedules( array $schedules ): array {
        $minutes = max( 1, (int) Settings::get()['interval'] );
        /* translators: %d: synchronization interval in minutes. */
        $schedules['gn_fwi_interval'] = array( 'interval' => $minutes * MINUTE_IN_SECONDS, 'display' => sprintf( __( 'Foody: every %d minutes', 'foody-woocommerce-integration' ), $minutes ) );
        return $schedules;
    }
    public static function reschedule(): void {
        wp_clear_scheduled_hook( self::HOOK );
        if ( Settings::get()['enabled'] ) { wp_schedule_event( time() + 60, 'gn_fwi_interval', self::HOOK ); }
    }
    public static function start() {
        $s = Settings::get();
        if ( ! $s['enabled'] ) { return new \WP_Error( 'disabled', __( 'Enable and configure synchronization first.', 'foody-woocommerce-integration' ) ); }
        $lock = Lock::acquire( 'plan-run', 60 );
        if ( ! $lock ) { return new \WP_Error( 'busy', __( 'A catalog run is being planned.', 'foody-woocommerce-integration' ) ); }
        try {
            $run = get_option( 'gn_fwi_catalog_run', array() );
            if ( ! empty( $run['planning'] ) && ( $run['updated'] ?? 0 ) > time() - 1800 ) { return new \WP_Error( 'busy', __( 'A catalog run is already being planned.', 'foody-woocommerce-integration' ) ); }
            $run = array( 'id' => wp_generate_uuid4(), 'planning' => true, 'page' => 1, 'queued' => 0, 'skipped' => 0, 'updated' => time(), 'environment' => Jobs::environment() );
            update_option( 'gn_fwi_catalog_run', $run, false );
            Jobs::enqueue( 'gn_fwi_plan_catalog', array( $run['id'], 1 ), 2 );
            return $run['id'];
        } finally { $lock->release(); }
    }
    public static function eligible( $product, array $settings, $parent = null ): bool {
        if ( $parent && ( $parent->get_status() !== 'publish' || $parent->is_virtual() || $parent->is_downloadable()
            || $parent->get_catalog_visibility() === 'hidden' || ! Multilingual::original_product( $parent ) ) ) { return false; }
        if ( ! $product || ! in_array( $product->get_type(), array( 'simple', 'variation' ), true ) || $product->get_status() !== 'publish'
            || $product->is_virtual() || $product->is_downloadable() || $product->get_catalog_visibility() === 'hidden' || ! Multilingual::original_product( $product ) ) { return false; }
        $sku = $product->get_sku();
        if ( ! $sku ) { return false; }
        if ( in_array( $sku, $settings['skus'], true ) || ( $parent && in_array( $parent->get_sku(), $settings['skus'], true ) ) ) { return true; }
        $id = $parent ? $parent->get_id() : $product->get_id();
        $terms = wc_get_product_term_ids( $id, 'product_cat' );
        $categories = Multilingual::categories( $settings['categories'] );
        foreach ( $terms as $term ) {
            $family = Multilingual::categories( array_merge( array( $term ), get_ancestors( $term, 'product_cat', 'taxonomy' ) ) );
            if ( array_intersect( $family, $categories ) ) { return true; }
        }
        return false;
    }
    public static function product( $product, array $settings ) {
        // Edit context bypasses customer-facing multicurrency getter filters.
        $raw = $settings['price_mode'] === 'regular' ? $product->get_regular_price( 'edit' ) : $product->get_price( 'edit' );
        if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw <= 0 ) { return new \WP_Error( 'price', __( 'Product has no positive configured price.', 'foody-woocommerce-integration' ) ); }
        $price = wc_get_price_including_tax( $product, array( 'qty' => 1, 'price' => $raw ) );
        $data = array( 'sku' => (string) $product->get_sku(), 'price' => (float) number_format( $price, 3, '.', '' ), 'active' => $product->get_stock_status() === 'instock' );
        if ( $settings['send_quantity'] && $product->managing_stock() ) {
            $manager = wc_get_product( $product->get_stock_managed_by_id() );
            $quantity = $manager ? $manager->get_stock_quantity() : null;
            if ( null !== $quantity ) { $data['quantity'] = max( 0, (int) floor( (float) $quantity ) ); }
        }
        if ( '' !== $settings['max_quantity'] ) { $data['maximum_sales_quantity'] = (int) $settings['max_quantity']; }
        return $data;
    }
    public static function plan( string $run_id, int $page ): void {
        Multilingual::all_languages( static function () use ( $run_id, $page ) { self::plan_page( $run_id, $page ); } );
    }
    private static function plan_page( string $run_id, int $page ): void {
        $lock = Lock::acquire( 'plan-run', 180 );
        if ( ! $lock ) { Jobs::enqueue( 'gn_fwi_plan_catalog', array( $run_id, $page ), 15 ); return; }
        try {
            $run = get_option( 'gn_fwi_catalog_run', array() );
            $s = Settings::get();
            if ( ! $s['enabled'] || ( $run['id'] ?? '' ) !== $run_id || ( $run['page'] ?? 0 ) !== $page || $run['environment'] !== Jobs::environment() ) { return; }
            $ids = wc_get_products( array( 'status' => 'publish', 'type' => array( 'simple', 'variable' ), 'limit' => 100, 'page' => $page, 'orderby' => 'ID', 'order' => 'ASC', 'return' => 'ids' ) );
            $products = array();
            foreach ( $ids as $id ) {
                $parent = wc_get_product( $id );
                if ( ! $parent ) { continue; }
                $children = $parent->is_type( 'variable' ) ? $parent->get_children() : array( $id );
                foreach ( $children as $child ) {
                    $p = wc_get_product( $child );
                    if ( ! self::eligible( $p, $s, $parent->is_type( 'variable' ) ? $parent : null ) ) { continue; }
                    $payload = self::product( $p, $s );
                    if ( is_wp_error( $payload ) ) { ++$run['skipped']; continue; }
                    $products[] = $payload;
                }
            }
            $api = new Api( $s );
            foreach ( $s['vendors'] as $vendor ) {
                foreach ( array_chunk( $products, 100 ) as $chunk ) { Jobs::create( 'catalog', 'PUT', $api->path( 'catalog', $vendor ), array( 'products' => $chunk ), $vendor, $run_id ); ++$run['queued']; }
            }
            $run['page'] = $page + 1; $run['updated'] = time();
            $run['planning'] = count( $ids ) === 100;
            update_option( 'gn_fwi_catalog_run', $run, false );
            if ( $run['planning'] ) { Jobs::enqueue( 'gn_fwi_plan_catalog', array( $run_id, $page + 1 ), 10 ); }
        } finally { $lock->release(); }
    }
    public static function preview(): array {
        return Multilingual::all_languages( static fn() => self::preview_all() );
    }
    private static function preview_all(): array {
        $s = Settings::get(); $rows = array();
        for ( $page = 1; $page <= 100; ++$page ) {
            $ids = wc_get_products( array( 'status' => 'publish', 'type' => array( 'simple', 'variable' ), 'limit' => 100, 'page' => $page, 'orderby' => 'ID', 'order' => 'ASC', 'return' => 'ids' ) );
            foreach ( $ids as $id ) {
                $parent = wc_get_product( $id );
                if ( ! $parent ) { continue; }
                foreach ( $parent->is_type( 'variable' ) ? $parent->get_children() : array( $id ) as $child ) {
                    $p = wc_get_product( $child );
                    if ( self::eligible( $p, $s, $parent->is_type( 'variable' ) ? $parent : null ) ) { $payload = self::product( $p, $s ); $rows[] = array( 'id' => $child, 'name' => $p->get_name(), 'payload' => is_wp_error( $payload ) ? null : $payload, 'error' => is_wp_error( $payload ) ? $payload->get_error_message() : '' ); }
                }
            }
            if ( count( $ids ) < 100 || count( $rows ) >= 10000 ) { break; }
        }
        return $rows;
    }
}
