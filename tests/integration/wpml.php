<?php
// Real WordPress + WooCommerce + licensed WPML test, using synthetic products only.
if ( wp_get_environment_type() !== 'local' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'Local WP-CLI only.' ); }
use GN\FoodyWooCommerce\{Catalog, Settings, Multilingual};
$GLOBALS['checks'] = array();
function gn_fwi_check( bool $ok, string $label ): void { global $checks; if ( ! $ok ) { throw new RuntimeException( $label ); } $checks[] = $label; }
function gn_fwi_language( int $id, string $type, string $language, $trid = false, ?string $source = null ): void {
    do_action( 'wpml_set_element_language_details', array( 'element_id' => $id, 'element_type' => $type, 'trid' => $trid, 'language_code' => $language, 'source_language_code' => $source ) );
}
function gn_fwi_product( string $name, string $sku, string $language, string $class = 'WC_Product_Simple' ) {
    do_action( 'wpml_switch_language', $language );
    $p = new $class(); $p->set_name( $name ); $p->set_status( 'publish' );
    $p->set_sku( $sku ); $p->set_regular_price( '19.99' ); $p->set_manage_stock( true ); $p->set_stock_quantity( 3 ); $p->set_stock_status( 'instock' );
    $p->save(); gn_fwi_language( $p->get_id(), 'post_product', $language ); return $p;
}
gn_fwi_check( Multilingual::active(), 'WPML adapter detects real WPML' );
$suffix = substr( wp_generate_uuid4(), 0, 8 );
$en = gn_fwi_product( 'English toy', 'GN-EN-' . $suffix, 'en' );
$el = gn_fwi_product( 'Ελληνικό παιχνίδι', 'GN-EL-' . $suffix, 'el' );
$trid = apply_filters( 'wpml_element_trid', null, $en->get_id(), 'post_product' );
gn_fwi_language( $el->get_id(), 'post_product', 'el', $trid, 'en' );
// WCML uses the same identity across translations. Assign after linking the group.
update_post_meta( $el->get_id(), '_sku', $en->get_sku() ); clean_post_cache( $el->get_id() );
$el = wc_get_product( $el->get_id() );
gn_fwi_check( Multilingual::original_product( $en ) && ! Multilingual::original_product( $el ), 'original and translated real products are distinguished' );
$greek_original = gn_fwi_product( 'Πρωτότυπο ελληνικό προϊόν', 'GN-GREEK-' . $suffix, 'el' );
gn_fwi_check( Multilingual::original_product( $greek_original ), 'original product authored in Greek remains eligible' );
$variable = gn_fwi_product( 'Variable toy', 'GN-VAR-' . $suffix, 'en', 'WC_Product_Variable' );
$attribute = new WC_Product_Attribute(); $attribute->set_name( 'Size' ); $attribute->set_options( array( 'Small' ) ); $attribute->set_variation( true );
$variable->set_attributes( array( $attribute ) ); $variable->save();
$variation = new WC_Product_Variation(); $variation->set_parent_id( $variable->get_id() ); $variation->set_status( 'publish' ); $variation->set_attributes( array( 'size' => 'Small' ) ); $variation->set_sku( 'GN-CHILD-' . $suffix ); $variation->set_regular_price( '29.99' ); $variation->save();
gn_fwi_language( $variation->get_id(), 'post_product_variation', 'en' );
$variable_el = gn_fwi_product( 'Μεταβλητό παιχνίδι', 'GN-VAR-EL-' . $suffix, 'el', 'WC_Product_Variable' );
gn_fwi_language( $variable_el->get_id(), 'post_product', 'el', apply_filters( 'wpml_element_trid', null, $variable->get_id(), 'post_product' ), 'en' );
$variation_el = new WC_Product_Variation(); $variation_el->set_parent_id( $variable_el->get_id() ); $variation_el->set_status( 'publish' ); $variation_el->set_regular_price( '29.99' ); $variation_el->save();
gn_fwi_language( $variation_el->get_id(), 'post_product_variation', 'el', apply_filters( 'wpml_element_trid', null, $variation->get_id(), 'post_product_variation' ), 'en' );
update_post_meta( $variation_el->get_id(), '_sku', $variation->get_sku() ); clean_post_cache( $variation_el->get_id() );
gn_fwi_check( Multilingual::original_product( $variation ) && ! Multilingual::original_product( wc_get_product( $variation_el->get_id() ) ), 'translated variations resolve to the original variation' );
do_action( 'wpml_switch_language', 'en' );
$term_en = wp_insert_term( 'English category ' . $suffix, 'product_cat' );
gn_fwi_language( $term_en['term_taxonomy_id'], 'tax_product_cat', 'en' );
do_action( 'wpml_switch_language', 'el' );
$term_el = wp_insert_term( 'Ελληνική κατηγορία ' . $suffix, 'product_cat' );
$term_trid = apply_filters( 'wpml_element_trid', null, $term_en['term_taxonomy_id'], 'tax_product_cat' );
gn_fwi_language( $term_el['term_taxonomy_id'], 'tax_product_cat', 'el', $term_trid, 'en' );
Multilingual::all_languages( static function () use ( $en, $term_en ) { wp_set_object_terms( $en->get_id(), array( (int) $term_en['term_id'] ), 'product_cat' ); } );
gn_fwi_check( Multilingual::original_id( $term_el['term_id'], 'product_cat' ) === (int) $term_en['term_id'], 'real translated category resolves to its original term ID' );
$settings = Settings::get(); $settings['skus'] = array( $en->get_sku(), $greek_original->get_sku(), $variable->get_sku() ); $settings['categories'] = array();
update_option( Settings::OPTION, $settings );
$snapshots = array();
foreach ( array( 'en', 'el' ) as $language ) {
    do_action( 'wpml_switch_language', $language );
    $rows = Catalog::preview(); $snapshots[ $language ] = array_column( $rows, 'id' ); sort( $snapshots[ $language ] );
    gn_fwi_check( apply_filters( 'wpml_current_language', null ) === $language, 'preview restores language ' . $language );
}
$expected = array( $en->get_id(), $greek_original->get_id(), $variation->get_id() ); sort( $expected );
gn_fwi_check( $snapshots['en'] === $expected && $snapshots['el'] === $expected, 'both admin languages export one row per original product without translated duplicates' );
$settings['skus'] = array(); $settings['categories'] = array( $term_el['term_id'] ); update_option( Settings::OPTION, $settings );
$rows = Catalog::preview();
gn_fwi_check( in_array( $en->get_id(), array_column( $rows, 'id' ), true ) && ! in_array( $el->get_id(), array_column( $rows, 'id' ), true ), 'translated category selection selects the original catalog item' );
$options = Multilingual::category_options();
$matching = array_values( array_filter( $options, static fn( $term ) => (int) $term->term_id === (int) $term_en['term_id'] ) );
gn_fwi_check( count( $matching ) === 1 && str_contains( $matching[0]->name, 'Ελληνική κατηγορία' ), 'category selector preserves original IDs while displaying translated names' );
global $sitepress;
gn_fwi_check( ! $sitepress->is_translated_post_type( 'gn_fwi_job' ) && ! $sitepress->is_translated_post_type( 'gn_fwi_log' ), 'private diagnostic and job records are not translatable' );
$converted = static fn( $value ) => (float) $value * 10;
add_filter( 'woocommerce_product_get_price', $converted ); add_filter( 'woocommerce_product_get_regular_price', $converted );
$payload = Catalog::product( $en, $settings );
remove_filter( 'woocommerce_product_get_price', $converted ); remove_filter( 'woocommerce_product_get_regular_price', $converted );
gn_fwi_check( abs( $payload['price'] - 19.99 ) < 0.001, 'real WooCommerce price payload ignores customer-facing conversion filters' );
require_once ABSPATH . 'wp-admin/includes/template.php';
wp_set_current_user( 1 );
$views = array();
foreach ( array( 'en_US', 'el' ) as $locale ) {
    switch_to_locale( $locale );
    unload_textdomain( 'foody-woocommerce-integration', true );
    load_plugin_textdomain( 'foody-woocommerce-integration', false, 'foody-woocommerce-integration/languages' );
    foreach ( array( 'settings', 'catalog', 'promotions', 'jobs', 'logs' ) as $tab ) {
        $_GET['tab'] = $tab; ob_start(); ( new \GN\FoodyWooCommerce\Admin() )->page(); $html = ob_get_clean();
        $views[ $locale ][ $tab ] = $html;
        gn_fwi_check( str_contains( $html, $locale === 'el' ? 'Ρυθμίσεις' : 'Settings' ), $locale . ' translation renders on ' . $tab );
        gn_fwi_check( str_contains( $html, '<details class="gn-fwi-help postbox"' ) && str_contains( $html, $locale === 'el' ? 'Πώς να χρησιμοποιήσετε αυτή την ενότητα' : 'How to use this section' ), $locale . ' contextual help renders on ' . $tab );
    }
    if ( $locale === 'el' ) {
        gn_fwi_check( str_contains( $views[$locale]['promotions'], 'value="PERCENTAGE"' ) && str_contains( $views[$locale]['promotions'], 'Ποσοστό' ), 'Greek discount labels retain the original API enum values' );
        gn_fwi_check( \GN\FoodyWooCommerce\I18n::state( 'pending' ) === 'Σε αναμονή', 'Greek state labels do not change stored state codes' );
        gn_fwi_check( \GN\FoodyWooCommerce\I18n::message( 'Enable and configure synchronization first.' ) === 'Ενεργοποιήστε και ρυθμίστε πρώτα τον συγχρονισμό.', 'existing static job messages translate when the admin locale changes' );
    }
    restore_previous_locale();
}
gn_fwi_check( ! Settings::get()['enabled'], 'integration remains disabled; no Foody API mutations were sent' );
echo wp_json_encode( array( 'checks' => count( $GLOBALS['checks'] ), 'passed' => $GLOBALS['checks'], 'fixture_ids' => $expected ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
