<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

final class Admin {
    private const PAGE = 'gn-fwi';
    private const TABS = array( 'settings' => 'Settings', 'catalog' => 'Catalog preview', 'promotions' => 'Promotions', 'jobs' => 'Jobs & reports', 'logs' => 'Diagnostic logs' );
    public function register(): void {
        add_action( 'admin_menu', function () {
            add_menu_page( 'Foody Integration', 'Foody Integration', 'manage_options', self::PAGE, array( $this, 'page' ), 'dashicons-update', 56 );
            foreach ( self::TABS as $tab => $label ) {
                $slug = $tab === 'settings' ? self::PAGE : self::PAGE . '&tab=' . $tab;
                add_submenu_page( self::PAGE, $label, $label, 'manage_options', $slug, array( $this, 'page' ) );
            }
        } );
        add_filter( 'submenu_file', static function ( $file ) {
            if ( ( $_GET['page'] ?? '' ) !== self::PAGE ) { return $file; }
            $tab = is_string( $_GET['tab'] ?? null ) ? sanitize_key( $_GET['tab'] ) : 'settings';
            return isset( self::TABS[ $tab ] ) && $tab !== 'settings' ? self::PAGE . '&tab=' . $tab : self::PAGE;
        } );
        add_action( 'admin_post_gn_fwi_action', array( $this, 'handle' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( GN_FWI_FILE ), static function ( $links ) {
            array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=gn-fwi' ) ) . '">Settings</a>' ); return $links;
        } );
    }
    private function notice( string $message, bool $error = false ): void {
        set_transient( 'gn_fwi_notice_' . get_current_user_id(), array( 'message' => $message, 'error' => $error ), 120 );
    }
    private function redirect( string $tab = 'settings' ): void {
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $tab ) ); exit;
    }
    private function form( string $operation, string $tab = 'settings' ): void {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'gn_fwi_action' );
        echo '<input type="hidden" name="action" value="gn_fwi_action"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
    }
    public function handle(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not authorized.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'gn_fwi_action' );
        $input = wp_unslash( $_POST );
        $operation = sanitize_key( $input['operation'] ?? '' );
        $tab = sanitize_key( $input['tab'] ?? 'settings' );
        try {
            switch ( $operation ) {
                case 'save':
                    $value = Settings::validate( is_array( $input['settings'] ?? null ) ? $input['settings'] : array() );
                    if ( is_wp_error( $value ) ) { $this->notice( $value->get_error_message(), true ); break; }
                    update_option( Settings::OPTION, $value, false );
                    // update_option hooks do not run for first option creation.
                    Catalog::reschedule();
                    Logger::record( 'settings_saved', array( 'retention_days' => $value['retention_days'] ) );
                    $this->notice( 'Settings saved. Sync interval: ' . $value['interval'] . ' minutes.' );
                    break;
                case 'log_export':
                    nocache_headers();
                    header( 'Content-Type: application/json; charset=utf-8' );
                    header( 'Content-Disposition: attachment; filename="foody-diagnostic-events.json"' );
                    header( 'X-Content-Type-Options: nosniff' );
                    echo wp_json_encode( array( 'version' => GN_FWI_VERSION, 'generated_utc' => gmdate( 'c' ), 'events' => Logger::recent( 500 ) ), JSON_PRETTY_PRINT );
                    exit;
                case 'report_process':
                    Reports::fetch( absint( $input['job_id'] ?? 0 ) );
                    $this->notice( 'Report processing requested. Review the job outcome below.' ); $tab = 'jobs'; break;
                case 'test':
                    $s = Settings::get();
                    if ( ! $s['market_confirmed'] || ! $s['chain_id'] || ! $s['vendors'] || ! Settings::open( $s['client_secret'] ) ) { throw new \RuntimeException( 'Configure the confirmed environment, credentials, chain and vendors first.' ); }
                    $api = new Api();
                    $result = $api->request( 'GET', $api->path( 'categories', $s['vendors'][0] ) );
                    $this->notice( is_wp_error( $result ) ? $result->get_error_message() : 'Authentication and first vendor category access succeeded.', is_wp_error( $result ) );
                    break;
                case 'sync':
                    $result = Catalog::start();
                    $this->notice( is_wp_error( $result ) ? $result->get_error_message() : 'Catalog planning queued. HTTP acceptance is not item-level completion.', is_wp_error( $result ) );
                    $tab = 'jobs'; break;
                case 'preview':
                    $rows = Catalog::preview();
                    set_transient( 'gn_fwi_preview_' . get_current_user_id(), $rows, 300 );
                    $this->notice( 'Preview prepared without sending product updates.' ); $tab = 'catalog'; break;
                case 'export':
                    $s = Settings::get();
                    if ( ! $s['enabled'] ) { throw new \RuntimeException( 'Configure and enable the integration first.' ); }
                    $api = new Api();
                    foreach ( $s['vendors'] as $vendor ) { Jobs::create( 'export', 'POST', $api->path( 'catalog/export', $vendor ), null, $vendor ); }
                    $this->notice( 'Remote catalog export queued; results arrive through the webhook.' ); $tab = 'jobs'; break;
                case 'promotion_preview':
                    $s = Settings::get();
                    $payload = Promotions::payload( is_array( $input['promotion'] ?? null ) ? $input['promotion'] : array(), $s );
                    if ( is_wp_error( $payload ) ) { throw new \RuntimeException( $payload->get_error_message() ); }
                    set_transient( 'gn_fwi_promo_' . get_current_user_id(), array( 'payload' => $payload, 'environment' => Jobs::environment(), 'nonce' => wp_generate_uuid4() ), 600 );
                    $this->notice( 'Review the exact campaign below before sending.' ); $tab = 'promotions'; break;
                case 'promotion_send':
                    $s = Settings::get();
                    $draft = get_transient( 'gn_fwi_promo_' . get_current_user_id() );
                    if ( ! $s['enabled'] || ! $s['promotions_enabled'] || ! is_array( $draft ) || $draft['environment'] !== Jobs::environment() || ! hash_equals( $draft['nonce'], (string) ( $input['draft_nonce'] ?? '' ) ) ) { throw new \RuntimeException( 'Promotion preview expired, configuration changed, or promotions are disabled.' ); }
                    delete_transient( 'gn_fwi_promo_' . get_current_user_id() );
                    $api = new Api();
                    Jobs::create( 'promotion', 'PUT', $api->path( 'promotion' ), $draft['payload'] );
                    $this->notice( 'Promotion submission queued.' ); $tab = 'jobs'; break;
                case 'retry':
                    $id = absint( $input['job_id'] ?? 0 ); $job = Jobs::data( $id );
                    if ( ! $job || ! in_array( $job['state'], array( 'failed', 'paused' ), true ) || empty( $job['payload'] ) || $job['environment'] !== Jobs::environment() ) { throw new \RuntimeException( 'This job cannot be retried; create a fresh request.' ); }
                    $job['state'] = 'pending'; $job['attempts'] = 0; Jobs::save( $id, $job ); Jobs::enqueue( 'gn_fwi_work_job', array( $id ) );
                    $this->notice( 'Job retry queued.' ); $tab = 'jobs'; break;
                case 'report':
                    $id = absint( $input['job_id'] ?? 0 ); $job = Jobs::data( $id );
                    if ( ! $job || $job['environment'] !== Jobs::environment() || empty( $job['report_url'] ) ) { throw new \RuntimeException( 'No report is available for this environment.' ); }
                    $result = ( new Api() )->report( $job['report_url'] );
                    if ( is_wp_error( $result ) ) { throw new \RuntimeException( $result->get_error_message() ); }
                    // Display escaped text rather than downloading a formula-capable CSV.
                    set_transient( 'gn_fwi_report_' . get_current_user_id(), $result, 300 );
                    $this->notice( 'Report retrieved. Review individual outcomes; completion alone does not mean every item succeeded.' ); $tab = 'jobs'; break;
                default: throw new \RuntimeException( 'Unknown operation.' );
            }
        } catch ( \Throwable $e ) { $this->notice( $e->getMessage(), true ); }
        $this->redirect( $tab );
    }
    private function field( string $key, string $label, string $description = '', string $type = 'text' ): void {
        $s = Settings::get(); $value = $s[ $key ];
        echo '<tr><th scope="row"><label for="gn-fwi-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
        if ( 'checkbox' === $type ) {
            echo '<input id="gn-fwi-' . esc_attr( $key ) . '" type="checkbox" name="settings[' . esc_attr( $key ) . ']" value="1" ' . checked( (bool) $value, true, false ) . '>';
        } elseif ( 'textarea' === $type ) {
            echo '<textarea class="large-text code" rows="4" id="gn-fwi-' . esc_attr( $key ) . '" name="settings[' . esc_attr( $key ) . ']">' . esc_textarea( implode( "\n", (array) $value ) ) . '</textarea>';
        } else {
            $secret = $type === 'password';
            echo '<input class="regular-text" id="gn-fwi-' . esc_attr( $key ) . '" type="' . esc_attr( $type ) . '" name="settings[' . esc_attr( $key ) . ']" value="' . ( $secret ? '' : esc_attr( (string) $value ) ) . '" autocomplete="' . ( $secret ? 'new-password' : 'off' ) . '">';
            if ( $secret ) { echo '<p>' . ( Settings::open( $value ) ? 'A secret is saved. Leave blank to keep it.' : 'No usable secret is saved.' ) . ' <label><input type="checkbox" name="settings[clear_' . esc_attr( $key ) . ']" value="1"> Clear saved secret</label></p>'; }
        }
        if ( $description ) { echo '<p class="description">' . esc_html( $description ) . '</p>'; }
        echo '</td></tr>';
    }
    public function page(): void {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $tab = sanitize_key( $_GET['tab'] ?? 'settings' );
        $s = Settings::get();
        echo '<div class="wrap"><h1>Foody WooCommerce Integration</h1><p>Catalog and promotions · Independent integration by orionas.elite · v' . esc_html( GN_FWI_VERSION ) . '</p>';
        $notice = get_transient( 'gn_fwi_notice_' . get_current_user_id() );
        if ( $notice ) { delete_transient( 'gn_fwi_notice_' . get_current_user_id() ); echo '<div class="notice ' . ( $notice['error'] ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>'; }
        echo '<nav class="nav-tab-wrapper">';
        foreach ( self::TABS as $key => $label ) {
            echo '<a class="nav-tab ' . ( $tab === $key ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=gn-fwi&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        $attention = 0;
        foreach ( Jobs::recent() as $post ) { if ( in_array( Jobs::data( $post->ID )['state'] ?? '', array( 'failed', 'item_errors', 'needs_review' ), true ) ) { ++$attention; } }
        if ( $attention ) { echo '<div class="notice notice-warning"><p>' . esc_html( $attention . ' of the latest 30 jobs need attention.' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=gn-fwi&tab=jobs' ) ) . '">Review jobs and reports</a></p></div>'; }
        if ( $tab === 'settings' ) {
            echo '<h2>Connection and schedule</h2><p>Confirm the production host, market, currency and vendor configuration with Foody. Sandbox is the initial default. Each vendor receives the same selected WooCommerce inventory.</p>';
            $this->form( 'save' ); echo '<table class="form-table">';
            $this->field( 'enabled', 'Enable synchronization', 'Disabled by default. Requires complete setup and explicit product scope.', 'checkbox' );
            $this->field( 'interval', 'Sync interval (minutes)', 'Default: 60. Saving replaces the previous recurring schedule. WordPress cron must be running.', 'number' );
            $this->field( 'base_url', 'Partner API base URL', 'Use the exact HTTPS host confirmed by your account manager.' );
            echo '<tr><th>Market</th><td><select name="settings[market]"><option value="CY" ' . selected( $s['market'], 'CY', false ) . '>Cyprus</option><option value="GR" ' . selected( $s['market'], 'GR', false ) . '>Greece</option></select><p class="description">Label only: selecting a country does not establish provider support or change the endpoint.</p></td></tr>';
            $this->field( 'market_confirmed', 'Environment confirmed', 'I have confirmed the host, API access, currency and tax-inclusive price contract with the provider.', 'checkbox' );
            $this->field( 'client_id', 'Client ID' ); $this->field( 'client_secret', 'Client secret', '', 'password' ); $this->field( 'chain_id', 'Chain ID' );
            $this->field( 'vendors', 'Vendor IDs', 'One explicit vendor ID per line. No wildcard.', 'textarea' );
            $this->field( 'skus', 'Included SKUs', 'One SKU per line. A variable parent SKU selects its variations. Blank does not mean all products.', 'textarea' );
            echo '<tr><th><label for="gn-fwi-categories">Included categories</label></th><td><select id="gn-fwi-categories" name="settings[categories][]" multiple size="8" class="regular-text">';
            $terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
            if ( ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) { echo '<option value="' . esc_attr( $term->term_id ) . '" ' . selected( in_array( (int) $term->term_id, $s['categories'], true ), true, false ) . '>' . esc_html( $term->name ) . '</option>'; }
            }
            echo '</select><p class="description">Includes descendants. Combine categories and SKUs to select the products you want to send; neither selected means no products.</p></td></tr>';
            echo '<tr><th>Price source</th><td><select name="settings[price_mode]"><option value="current" ' . selected( $s['price_mode'], 'current', false ) . '>Current price, including sale price</option><option value="regular" ' . selected( $s['price_mode'], 'regular', false ) . '>Regular price</option></select><p class="description">Prices include configured store-base VAT. No commission markup or coupons. Avoid duplicating discounts through promotions.</p></td></tr>';
            $this->field( 'send_quantity', 'Send managed quantities', 'Optional: Foody compares quantity with its sales buffer; this is not stored inventory. Confirm buffer and singleton-batch behavior first.', 'checkbox' );
            $this->field( 'max_quantity', 'Maximum units per order', 'Blank omits this field; enter a positive integer only when agreed.', 'number' );
            $this->field( 'promotions_enabled', 'Enable manual promotions', 'Enables reviewed strikethrough campaigns. WooCommerce coupons are never automatically mirrored.', 'checkbox' );
            echo '<tr><th>Webhook mode</th><td><select name="settings[webhook_mode]"><option value="hmac" ' . selected( $s['webhook_mode'], 'hmac', false ) . '>HMAC-SHA256 (recommended)</option><option value="static" ' . selected( $s['webhook_mode'], 'static', false ) . '>Static Authorization token</option></select></td></tr>';
            $this->field( 'webhook_secret', 'Webhook secret', 'Set the identical value and mode in Partner Portal. Use uncompressed callbacks.', 'password' );
            $this->field( 'download_hosts', 'Allowed result-download hosts', 'Exact lowercase hostnames supplied by Foody. Redirects and private-network URLs are rejected.', 'textarea' );
            $this->field( 'retention_days', 'History retention (days)', '7-90 days; default 30. Hourly cleanup removes old diagnostic events and inactive jobs. Active jobs are retained. Diagnostic history also has a 5,000-event cleanup target.', 'number' );
            echo '</table>'; submit_button( 'Save settings' ); echo '</form>';
            echo '<p><strong>Webhook URL:</strong> <code>' . esc_html( rest_url( 'gn-fwi/v1/jobs' ) ) . '</code></p>';
            $this->form( 'test' ); submit_button( 'Test authentication and vendor access', 'secondary' ); echo '</form>';
            echo '<p>Credentials and cached tokens are encrypted using this site’s WordPress auth salt. Changing salts requires re-entering secrets. No customer orders are imported.</p>';
        } elseif ( $tab === 'logs' ) {
            $this->logs();
        } elseif ( $tab === 'catalog' ) {
            echo '<h2>Review selected products</h2><p>Preview performs no product updates. Missing/zero-priced products are skipped. Existing platform products must already have matching SKUs. Full selected snapshots are sent per vendor at the configured interval.</p>';
            $this->form( 'preview', 'catalog' ); submit_button( 'Build preview', 'secondary' ); echo '</form>';
            $rows = get_transient( 'gn_fwi_preview_' . get_current_user_id() );
            if ( is_array( $rows ) ) {
                echo '<p>' . count( $rows ) . ' selected records found (scan bounded to 10,000 parents). Showing the first 100.</p><table class="widefat striped"><thead><tr><th>Product</th><th>Payload / skipped reason</th></tr></thead><tbody>';
                foreach ( array_slice( $rows, 0, 100 ) as $row ) { echo '<tr><td>' . esc_html( $row['name'] ) . '</td><td><code>' . esc_html( $row['error'] ?: wp_json_encode( $row['payload'] ) ) . '</code></td></tr>'; }
                echo '</tbody></table>';
            }
            $this->form( 'sync', 'catalog' ); submit_button( 'Queue catalog sync now' ); echo '</form>';
            $this->form( 'export', 'catalog' ); submit_button( 'Request remote catalog export', 'secondary' ); echo '</form>';
        } elseif ( $tab === 'promotions' ) { $this->promotions(); }
        elseif ( $tab === 'jobs' ) { $this->jobs(); }
        echo '</div>';
    }
    private function promotions(): void {
        $s = Settings::get();
        echo '<h2>Strikethrough campaign</h2><p>Review dates, SKUs and selected vendors. Use the same identity/dates when modifying or deactivating an existing campaign. Later start dates can change overlap precedence. Same-item bundles are not enabled because the current reference marks them work in progress.</p>';
        $this->form( 'promotion_preview', 'promotions' );
        echo '<table class="form-table"><tr><th>Vendor IDs</th><td><textarea name="promotion[vendors]" rows="3" required>' . esc_textarea( implode( "\n", $s['vendors'] ) ) . '</textarea></td></tr>';
        foreach ( array( 'name' => 'Display name', 'locale' => 'Confirmed locale, e.g. en_GB', 'start' => 'Start (RFC3339 with timezone)', 'end' => 'End (RFC3339 with timezone)', 'value' => 'Discount value (up to 3 decimals)', 'order_limit' => 'Per-order usage limit (optional)', 'global_limit' => 'Global usage limit (optional)' ) as $key => $label ) {
            echo '<tr><th><label for="promo-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" id="promo-' . esc_attr( $key ) . '" name="promotion[' . esc_attr( $key ) . ']" ' . ( str_contains( $key, 'limit' ) ? '' : 'required' ) . '></td></tr>';
        }
        echo '<tr><th>Discount type</th><td><select name="promotion[subtype]"><option>PERCENTAGE</option><option>ABSOLUTE</option><option>FINAL_PRICE</option></select></td></tr><tr><th>SKUs</th><td><textarea name="promotion[skus]" rows="5" required></textarea></td></tr><tr><th>Campaign active</th><td><label><input type="checkbox" name="promotion[active]" value="1" checked> Uncheck to deactivate campaign</label></td></tr><tr><th>Items active</th><td><label><input type="checkbox" name="promotion[item_active]" value="1" checked> Uncheck to remove these SKUs from a campaign</label></td></tr></table>';
        submit_button( 'Preview campaign', 'secondary' ); echo '</form>';
        $draft = get_transient( 'gn_fwi_promo_' . get_current_user_id() );
        if ( is_array( $draft ) ) {
            echo '<h3>Pending campaign review</h3><pre style="white-space:pre-wrap">' . esc_html( wp_json_encode( $draft['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
            $this->form( 'promotion_send', 'promotions' ); echo '<input type="hidden" name="draft_nonce" value="' . esc_attr( $draft['nonce'] ) . '">'; submit_button( 'Confirm and queue this campaign' ); echo '</form>';
        }
    }
    private function jobs(): void {
        echo '<h2>Recent background jobs</h2><p>Pending → accepted → report ready → report reviewed / item errors / needs review. HTTP202 means acceptance, not successful item updates. Catalog reports are processed automatically only from your allowed download hosts. Unknown feedback and incomplete coverage require review. Failed/paused submissions can be explicitly retried; unknown-acceptance retries can create duplicate remote jobs.</p><table class="widefat striped"><thead><tr><th>ID / operation</th><th>State / updated UTC</th><th>Remote job</th><th>Details / actions</th></tr></thead><tbody>';
        foreach ( Jobs::recent() as $post ) {
            $job = Jobs::data( $post->ID );
            echo '<tr><td>' . esc_html( $post->ID . ' / ' . ( $job['type'] ?? '' ) . ' / ' . ( $job['vendor'] ?? '' ) ) . '</td><td>' . esc_html( $job['state'] ?? '' ) . '<br>' . esc_html( gmdate( 'Y-m-d H:i:s', (int) ( $job['updated'] ?? 0 ) ) ) . '</td><td>' . esc_html( $job['remote_id'] ?? '' ) . '</td><td>';
            if ( in_array( $job['state'] ?? '', array( 'failed', 'item_errors', 'needs_review' ), true ) ) { echo '<strong>Attention required.</strong> '; }
            echo esc_html( $job['message'] ?? '' );
            if ( ! empty( $job['summary'] ) ) { echo '<pre>' . esc_html( wp_json_encode( $job['summary'], JSON_PRETTY_PRINT ) ) . '</pre>'; }
            if ( ! empty( $job['result'] ) ) { echo '<pre>' . esc_html( wp_json_encode( $job['result'], JSON_PRETTY_PRINT ) ) . '</pre>'; }
            foreach ( array( 'retry' => ! empty( $job['payload'] ) && in_array( $job['state'], array( 'failed', 'paused' ), true ), 'report' => ! empty( $job['report_url'] ), 'report_process' => ! empty( $job['report_url'] ) && ( $job['type'] ?? '' ) === 'catalog' && in_array( $job['state'] ?? '', array( 'needs_review', 'report_ready' ), true ) ) as $action => $available ) {
                if ( $available ) { $this->form( $action, 'jobs' ); echo '<input type="hidden" name="job_id" value="' . esc_attr( $post->ID ) . '">'; submit_button( array( 'retry' => 'Retry submission', 'report' => 'Read item report', 'report_process' => 'Recheck report' )[ $action ], 'secondary small', 'submit', false ); echo '</form>'; }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        $report = get_transient( 'gn_fwi_report_' . get_current_user_id() );
        if ( is_string( $report ) ) { echo '<h3>Item-level report (plain text)</h3><textarea readonly class="large-text code" rows="18">' . esc_textarea( $report ) . '</textarea>'; }
        echo '<p>Background processing depends on WP-Cron / Action Scheduler. Configure a real server cron for reliable unattended processing. Hourly catalog updates do not delay webhook receipt or token renewal.</p>';
    }
    private function logs(): void {
        echo '<h2>Diagnostic events</h2><p>Private structured events: no credentials, authorization headers, request bodies, remote response bodies or signed download URLs. Showing the latest 100; export includes the latest 500.</p>';
        $this->form( 'log_export', 'logs' ); submit_button( 'Export diagnostic events (JSON)', 'secondary' ); echo '</form>';
        echo '<h3>Scheduling diagnostics</h3><ul><li>Page-load WP-Cron: ' . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'disabled; a server cron is required' : 'enabled; a real server cron is recommended' ) . '</li>';
        foreach ( array( Catalog::HOOK => 'Catalog sync', 'gn_fwi_maintenance' => 'History maintenance' ) as $hook => $label ) {
            $next = wp_next_scheduled( $hook );
            echo '<li>' . esc_html( $label . ': ' . ( $next ? gmdate( 'Y-m-d H:i:s', $next ) . ' UTC' . ( $next < time() - 600 ? ' (overdue)' : '' ) : 'not scheduled' ) ) . '</li>';
        }
        echo '</ul><p>Server-cron execution is not proven by a scheduled WordPress event. Retention: ' . esc_html( Settings::get()['retention_days'] ) . ' days; cleanup is bounded to keep requests short.</p><table class="widefat striped"><thead><tr><th>UTC</th><th>Event</th><th>Context</th></tr></thead><tbody>';
        foreach ( Logger::recent() as $row ) { echo '<tr><td>' . esc_html( $row['time'] ) . '</td><td>' . esc_html( $row['event'] ) . '</td><td><code>' . esc_html( wp_json_encode( $row['context'] ) ) . '</code></td></tr>'; }
        echo '</tbody></table>';
    }
}
