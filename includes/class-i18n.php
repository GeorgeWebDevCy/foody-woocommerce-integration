<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Human labels only; stored state and protocol codes always stay unchanged. */
final class I18n {
    public static function state( string $code ): string {
        $labels = array(
            'pending' => __( 'Pending', 'foody-woocommerce-integration' ),
            'retry' => __( 'Retry scheduled', 'foody-woocommerce-integration' ),
            'failed' => __( 'Failed', 'foody-woocommerce-integration' ),
            'paused' => __( 'Paused', 'foody-woocommerce-integration' ),
            'accepted' => __( 'Accepted', 'foody-woocommerce-integration' ),
            'completed' => __( 'Completed', 'foody-woocommerce-integration' ),
            'duplicate' => __( 'Duplicate', 'foody-woocommerce-integration' ),
            'report_ready' => __( 'Report ready', 'foody-woocommerce-integration' ),
            'report_reviewed' => __( 'Report reviewed', 'foody-woocommerce-integration' ),
            'item_errors' => __( 'Item errors', 'foody-woocommerce-integration' ),
            'needs_review' => __( 'Needs review', 'foody-woocommerce-integration' ),
        );
        return $labels[ $code ] ?? $code;
    }
    public static function message( string $message ): string {
        // Existing static messages remain translatable after changing admin language.
        // Free-form provider data has no corresponding catalog entry and stays intact.
        return translate( $message, 'foody-woocommerce-integration' );
    }
}
