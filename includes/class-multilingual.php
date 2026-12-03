<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Optional WPML adapter. No dependency on WPML classes or translated credentials. */
final class Multilingual {
    public static function active(): bool { return (bool) has_filter( 'wpml_current_language' ); }
    public static function all_languages( callable $callback ) {
        if ( ! self::active() ) { return $callback(); }
        $previous = apply_filters( 'wpml_current_language', null );
        do_action( 'wpml_switch_language', 'all' );
        try { return $callback(); }
        finally { do_action( 'wpml_switch_language', $previous ); }
    }
    public static function original_id( int $id, string $type ): int {
        if ( ! self::active() ) { return $id; }
        $element = $id;
        if ( $type === 'product_cat' ) {
            $term = get_term( $id, $type );
            if ( ! $term || is_wp_error( $term ) ) { return $id; }
            $element = (int) $term->term_taxonomy_id;
        }
        $details = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $element, 'element_type' => $type === 'product_cat' ? 'tax_product_cat' : 'post_' . $type ) );
        if ( ! is_object( $details ) || empty( $details->source_language_code ) ) { return $id; }
        return (int) apply_filters( 'wpml_object_id', $id, $type, true, $details->source_language_code );
    }
    public static function original_product( $product ): bool {
        $type = $product->get_type() === 'variation' ? 'product_variation' : 'product';
        return self::original_id( $product->get_id(), $type ) === (int) $product->get_id();
    }
    public static function categories( array $ids ): array {
        return array_values( array_unique( array_map( static fn( $id ) => self::original_id( (int) $id, 'product_cat' ), $ids ) ) );
    }
    public static function category_options() {
        $language = self::active() ? apply_filters( 'wpml_current_language', null ) : null;
        $terms = self::all_languages( static fn() => get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) );
        if ( is_wp_error( $terms ) || ! self::active() ) { return $terms; }
        $result = array();
        foreach ( $terms as $term ) {
            if ( self::original_id( (int) $term->term_id, 'product_cat' ) !== (int) $term->term_id ) { continue; }
            $option = clone $term;
            if ( $language && $language !== 'all' ) {
                $translated = get_term( (int) apply_filters( 'wpml_object_id', $term->term_id, 'product_cat', true, $language ), 'product_cat' );
                if ( $translated && ! is_wp_error( $translated ) ) { $option->name = $translated->name; }
            }
            $result[] = $option;
        }
        return $result;
    }
}
