<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Conservative reader: unknown feedback and incomplete reports never imply success. */
final class Reports {
    public static function summarize( string $csv, int $expected = 0 ) {
        if ( strlen( $csv ) >= 2097152 ) { return new \WP_Error( 'report_size', __( 'Report exceeds the safe parsing limit.', 'foody-woocommerce-integration' ) ); }
        $stream = fopen( 'php://temp', 'r+' );
        fwrite( $stream, preg_replace( '/^\xEF\xBB\xBF/', '', $csv ) ); rewind( $stream );
        try {
            $header = fgetcsv( $stream, 0, ',', '"', '' );
            if ( ! is_array( $header ) ) { return new \WP_Error( 'report_schema', __( 'Empty report; no outcomes assumed.', 'foody-woocommerce-integration' ) ); }
            $header = array_map( static fn( $s ) => strtolower( trim( $s ) ), $header );
            if ( count( array_unique( $header ) ) !== count( $header ) || ! in_array( 'sku', $header, true ) || ! in_array( 'feedback', $header, true ) ) { return new \WP_Error( 'report_schema', __( 'Unrecognized CSV columns; review the original report.', 'foody-woocommerce-integration' ) ); }
            $summary = array( 'rows' => 0, 'successful' => 0, 'failed' => 0, 'unknown' => 0, 'expected' => $expected, 'samples' => array() );
            $seen = array();
            while ( false !== ( $row = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
                if ( $row === array( null ) ) { continue; }
                if ( ++$summary['rows'] > 20000 ) { return new \WP_Error( 'report_rows', __( 'Report exceeds 20,000 rows.', 'foody-woocommerce-integration' ) ); }
                if ( count( $row ) !== count( $header ) ) { return new \WP_Error( 'report_schema', __( 'Malformed CSV row; no complete summary assumed.', 'foody-woocommerce-integration' ) ); }
                $item = array_combine( $header, $row ); $feedback = strtolower( trim( $item['feedback'] ) );
                $sku = trim( $item['sku'] );
                // Only classify explicit feedback wording, never a generic truthy value.
                $kind = preg_match( '/^product (?:creation|assignment|update) failed$/D', $feedback ) ? 'failed'
                    : ( preg_match( '/^product (?:creation|assignment|update) successful$/D', $feedback ) ? 'successful' : 'unknown' );
                if ( '' === $sku || isset( $seen[ $sku ] ) ) { $kind = 'unknown'; }
                $seen[ $sku ] = true; ++$summary[ $kind ];
                if ( $kind !== 'successful' && count( $summary['samples'] ) < 100 ) { $summary['samples'][] = array( 'sku' => substr( sanitize_text_field( $sku ), 0, 100 ), 'outcome' => $kind ); }
            }
            $summary['needs_review'] = ! $summary['rows'] || $summary['unknown'] > 0 || ! $expected || $summary['rows'] !== $expected;
            return $summary;
        } finally { fclose( $stream ); }
    }
    public static function fetch( int $id ): void {
        $lock = Lock::acquire( 'job-' . $id, 120 );
        if ( ! $lock ) { Jobs::enqueue( 'gn_fwi_fetch_report', array( $id ), 30 ); return; }
        try {
            $job = Jobs::data( $id );
            if ( ! $job || ! in_array( $job['state'], array( 'report_ready', 'needs_review' ), true ) || $job['type'] !== 'catalog' || $job['environment'] !== Jobs::environment() || ! Settings::get()['enabled'] || empty( $job['report_url'] ) ) { return; }
            $text = ( new Api() )->report( $job['report_url'] );
            $summary = is_wp_error( $text ) ? $text : self::summarize( $text, (int) ( $job['expected_items'] ?? 0 ) );
            if ( is_wp_error( $summary ) ) {
                $job['report_attempts'] = (int) ( $job['report_attempts'] ?? 0 ) + 1;
                $retry = (int) ( $summary->get_error_data()['retry_after'] ?? 0 );
                $job['message'] = $summary->get_error_message();
                if ( $retry && $job['report_attempts'] < 5 ) { Jobs::enqueue( 'gn_fwi_fetch_report', array( $id ), max( $retry, 60 * $job['report_attempts'] ) ); }
                else { $job['state'] = 'needs_review'; }
            } else {
                $job['summary'] = $summary;
                $job['state'] = $summary['failed'] ? 'item_errors' : ( $summary['needs_review'] ? 'needs_review' : 'report_reviewed' );
                $job['message'] = __( 'Report rows summarized. Check coverage and outcomes before treating the catalog as synchronized.', 'foody-woocommerce-integration' );
                Logger::record( 'report_summary', array_merge( $summary, array( 'job_id' => $id ) ) );
            }
            Jobs::save( $id, $job );
        } finally { $lock->release(); }
    }
}
