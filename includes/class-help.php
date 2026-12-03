<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

/** Contextual guidance only; opening help never changes settings or sends data. */
final class Help {
    public static function render( string $tab ): void {
        $steps = array(
            'settings' => array(
                __( 'Get the confirmed API address, client credentials, chain ID and vendor IDs from Foody. Save them before testing the connection; the test checks category access for the first vendor only.', 'foody-woocommerce-integration' ),
                __( 'Choose SKUs, categories or both. An empty selection sends nothing. All configured vendors receive the same selection; products must already exist in Foody with matching SKUs.', 'foody-woocommerce-integration' ),
                __( 'Configure the displayed webhook URL and matching secret in Partner Portal, then add the exact result-download hosts supplied by Foody. Leave quantity sending off until Foody confirms its stock-buffer rules.', 'foody-woocommerce-integration' ),
                __( 'Review Catalog preview before enabling synchronization. The initial interval is 60 minutes and each run sends a full selected snapshot. Arrange a server cron for reliable scheduling, then monitor Jobs & reports.', 'foody-woocommerce-integration' ),
            ),
            'catalog' => array(
                __( 'Build preview reads your saved selection without updating Foody. Check the names, prices, availability and skipped reasons; only the first 100 preview rows are displayed.', 'foody-woocommerce-integration' ),
                __( 'Missing SKUs, hidden, virtual or downloadable products are excluded. Missing or zero prices cannot be sent. WPML translations are represented by their original product or variation, avoiding duplicate translated rows.', 'foody-woocommerce-integration' ),
                __( 'Queue catalog sync now sends the selected WooCommerce values after synchronization is enabled. Request remote catalog export instead asks Foody for its current catalog; it does not import products into WooCommerce.', 'foody-woocommerce-integration' ),
            ),
            'promotions' => array(
                __( 'Enter configured vendor IDs, existing SKUs, a display name, the locale confirmed by Foody and dates with a timezone. Choose a percentage, absolute discount or final price, then preview the exact campaign.', 'foody-woocommerce-integration' ),
                __( 'Preview does not send anything. Confirm and queue sends the reviewed campaign only while synchronization and manual promotions are enabled. The preview expires after 10 minutes.', 'foody-woocommerce-integration' ),
                __( 'Uncheck Campaign active to deactivate the campaign, or Items active to remove the listed SKUs. Use the same identity and dates for an existing campaign. Check sale-price settings to avoid applying a discount twice; WooCommerce coupons are not mirrored.', 'foody-woocommerce-integration' ),
            ),
            'jobs' => array(
                __( 'Accepted means Foody queued a request, not that every product succeeded. Report reviewed means a recognizable report was summarized; item errors or needs review require checking the outcomes and coverage.', 'foody-woocommerce-integration' ),
                __( 'Read item report opens the original result as plain text. Recheck report retries retrieval and summarizing for eligible catalog jobs; it does not send product updates again.', 'foody-woocommerce-integration' ),
                __( 'Retry submission resends a retained failed or paused request. Check Foody first if remote acceptance was uncertain, because resubmitting may create a duplicate remote job. Create a fresh sync after changing the product selection or pricing rules.', 'foody-woocommerce-integration' ),
            ),
            'logs' => array(
                __( 'Use these private events to investigate requests, retries, job transitions and report counts. The screen shows the latest 100 events; JSON export contains the latest 500.', 'foody-woocommerce-integration' ),
                __( 'Diagnostic events exclude credentials, headers, request bodies and signed report URLs. Raw job reports are separate and may contain product information; review any file before sharing it with support.', 'foody-woocommerce-integration' ),
                __( 'History retention is set in Settings, initially 30 days. Cleanup runs hourly in small batches and keeps active jobs. An overdue schedule suggests checking cron; a future scheduled time does not prove that the server cron is running.', 'foody-woocommerce-integration' ),
            ),
        );
        if ( ! isset( $steps[ $tab ] ) ) { return; }
        echo '<details class="gn-fwi-help postbox" style="padding:12px 16px;margin-top:16px"><summary style="cursor:pointer;font-weight:600">' . esc_html__( 'How to use this section', 'foody-woocommerce-integration' ) . '</summary><ol>';
        foreach ( $steps[ $tab ] as $step ) { echo '<li>' . esc_html( $step ) . '</li>'; }
        echo '</ol><p><a href="https://github.com/GeorgeWebDevCy/foody-woocommerce-integration/blob/main/docs/features.md" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Full feature reference (GitHub)', 'foody-woocommerce-integration' ) . '</a></p></details>';
    }
}
