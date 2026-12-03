<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

final class Promotions {
    /** Validated strikethrough campaigns only; bundle support is WIP upstream. */
    public static function payload( array $input, array $settings ) {
        $vendors = Settings::lines( $input['vendors'] ?? array() );
        $skus = Settings::lines( $input['skus'] ?? '' );
        if ( ! $vendors || array_diff( $vendors, $settings['vendors'] ) || ! $skus || count( $skus ) > 20000 ) { return new \WP_Error( 'scope', __( 'Choose configured vendors and 1-20000 explicit SKUs.', 'foody-woocommerce-integration' ) ); }
        $subtype = $input['subtype'] ?? '';
        $active = ! empty( $input['active'] );
        $item_active = ! empty( $input['item_active'] );
        if ( ! in_array( $subtype, array( 'PERCENTAGE', 'ABSOLUTE', 'FINAL_PRICE' ), true ) ) { return new \WP_Error( 'type', __( 'Unsupported discount type.', 'foody-woocommerce-integration' ) ); }
        $value = $input['value'] ?? '';
        if ( ! preg_match( '/^\d+(?:\.\d{1,3})?$/D', (string) $value ) || (float) $value <= 0 || ( $subtype === 'PERCENTAGE' && ( (float) $value < 1 || (float) $value > 100 ) ) ) {
            return new \WP_Error( 'value', __( 'Use a positive discount with at most three decimals; percentages must be 1-100.', 'foody-woocommerce-integration' ) );
        }
        try {
            $dates = array();
            foreach ( array( 'start', 'end' ) as $key ) {
                $text = $input[ $key ] ?? '';
                if ( ! is_string( $text ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D', $text ) ) { throw new \Exception(); }
                $normalized = str_replace( 'Z', '+00:00', $text );
                $date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:sP', $normalized );
                $errors = \DateTimeImmutable::getLastErrors();
                if ( ! $date || ( $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d\TH:i:sP' ) !== $normalized ) { throw new \Exception(); }
                $dates[ $key ] = $date;
            }
            $start = $dates['start']; $end = $dates['end'];
            if ( $end <= $start ) { throw new \Exception(); }
        } catch ( \Throwable $e ) { return new \WP_Error( 'dates', __( 'Use valid RFC3339 timestamps with timezone; end must follow start.', 'foody-woocommerce-integration' ) ); }
        $locale = $input['locale'] ?? '';
        if ( ! preg_match( '/^[a-z]{2}_[A-Z]{2}$/D', $locale ) || empty( $input['name'] ) ) { return new \WP_Error( 'locale', __( 'Enter a display name and the locale confirmed by Foody.', 'foody-woocommerce-integration' ) ); }
        $payload = array( 'vendors' => $vendors, 'type' => 'STRIKETHROUGH', 'reason' => 'COMPETITIVENESS', 'active' => $active,
            'display_name' => array( $locale => sanitize_text_field( $input['name'] ) ),
            'conditions' => array( 'start_time' => $start->format( DATE_RFC3339 ), 'end_time' => $end->format( DATE_RFC3339 ) ),
            'discount' => array( array( 'sku' => $skus, 'discount_subtype' => $subtype, 'discount_value' => (float) $value, 'active' => $item_active ) ) );
        foreach ( array( 'order_limit', 'global_limit' ) as $limit ) {
            $v = (string) ( $input[ $limit ] ?? '' );
            if ( '' !== $v ) {
                if ( ! ctype_digit( $v ) || (int) $v < 1 ) { return new \WP_Error( 'limits', __( 'Promotion limits must be blank or positive integers.', 'foody-woocommerce-integration' ) ); }
                $payload['limits'][ $limit ] = (int) $v;
            }
        }
        return $payload;
    }
}
