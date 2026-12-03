<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

final class Admin {
    private const PAGE = 'gn-fwi';
    private static function tabs(): array { return array( 'settings' => __( 'Settings', 'foody-woocommerce-integration' ), 'catalog' => __( 'Catalog preview', 'foody-woocommerce-integration' ), 'promotions' => __( 'Promotions', 'foody-woocommerce-integration' ), 'jobs' => __( 'Jobs & reports', 'foody-woocommerce-integration' ), 'logs' => __( 'Diagnostic logs', 'foody-woocommerce-integration' ) ); }
    public function register(): void {
        add_action( 'admin_menu', function () {
            add_menu_page( __( 'Foody Integration', 'foody-woocommerce-integration' ), __( 'Foody Integration', 'foody-woocommerce-integration' ), 'manage_options', self::PAGE, array( $this, 'page' ), 'dashicons-update', 56 );
            foreach ( self::tabs() as $tab => $label ) {
                $slug = $tab === 'settings' ? self::PAGE : self::PAGE . '&tab=' . $tab;
                add_submenu_page( self::PAGE, $label, $label, 'manage_options', $slug, array( $this, 'page' ) );
            }
        } );
        add_filter( 'submenu_file', static function ( $file ) {
            if ( ( $_GET['page'] ?? '' ) !== self::PAGE ) { return $file; }
            $tab = is_string( $_GET['tab'] ?? null ) ? sanitize_key( $_GET['tab'] ) : 'settings';
            return isset( self::tabs()[ $tab ] ) && $tab !== 'settings' ? self::PAGE . '&tab=' . $tab : self::PAGE;
        } );
        add_action( 'admin_post_gn_fwi_action', array( $this, 'handle' ) );
        ( new Live() )->register();
        add_filter( 'plugin_action_links_' . plugin_basename( GN_FWI_FILE ), static function ( $links ) {
            array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=gn-fwi' ) ) . ( '">' . esc_html__( 'Settings', 'foody-woocommerce-integration' ) . '</a>' ) ); return $links;
        } );
    }
    private function notice( string $message, bool $error = false ): void {
        set_transient( 'gn_fwi_notice_' . get_current_user_id(), array( 'message' => $message, 'error' => $error ), 120 );
    }
    private function redirect( string $tab = 'settings' ): void {
        if ( wp_doing_ajax() ) {
            $notice = get_transient( 'gn_fwi_notice_' . get_current_user_id() );
            if ( ! empty( $notice['error'] ) ) { delete_transient( 'gn_fwi_notice_' . get_current_user_id() ); wp_send_json_error( array( 'message' => $notice['message'] ), 400 ); }
            $_GET['tab'] = isset( self::tabs()[ $tab ] ) ? $tab : 'settings';
            ob_start(); $this->page(); $html = ob_get_clean();
            wp_send_json_success( array( 'html' => $html, 'tab' => $_GET['tab'], 'url' => admin_url( 'admin.php?page=gn-fwi&tab=' . $_GET['tab'] ) ) );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $tab ) ); exit;
    }
    private function form( string $operation, string $tab = 'settings' ): void {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'gn_fwi_action' );
        echo '<input type="hidden" name="action" value="gn_fwi_action"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
    }
    public function handle(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( __( 'Not authorized.', 'foody-woocommerce-integration' ), '', array( 'response' => 403 ) ); }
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
                    /* translators: %d: synchronization interval in minutes. */
                    $this->notice( sprintf( __( 'Settings saved. Sync interval: %d minutes.', 'foody-woocommerce-integration' ), $value['interval'] ) );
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
                    $this->notice( __( 'Report processing requested. Review the job outcome below.', 'foody-woocommerce-integration' ) ); $tab = 'jobs'; break;
                case 'test':
                    $s = Settings::get();
                    if ( ! $s['market_confirmed'] || ! $s['chain_id'] || ! $s['vendors'] || ! Settings::open( $s['client_secret'] ) ) { throw new \RuntimeException( __( 'Configure the confirmed environment, credentials, chain and vendors first.', 'foody-woocommerce-integration' ) ); }
                    $api = new Api();
                    $result = $api->request( 'GET', $api->path( 'categories', $s['vendors'][0] ) );
                    $this->notice( is_wp_error( $result ) ? $result->get_error_message() : __( 'Authentication and first vendor category access succeeded.', 'foody-woocommerce-integration' ), is_wp_error( $result ) );
                    break;
                case 'sync':
                    $result = Catalog::start();
                    $this->notice( is_wp_error( $result ) ? $result->get_error_message() : __( 'Catalog planning queued. HTTP acceptance is not item-level completion.', 'foody-woocommerce-integration' ), is_wp_error( $result ) );
                    $tab = 'jobs'; break;
                case 'preview':
                    $rows = Catalog::preview();
                    set_transient( 'gn_fwi_preview_' . get_current_user_id(), $rows, 300 );
                    $this->notice( __( 'Preview prepared without sending product updates.', 'foody-woocommerce-integration' ) ); $tab = 'catalog'; break;
                case 'export':
                    $s = Settings::get();
                    if ( ! $s['enabled'] ) { throw new \RuntimeException( __( 'Configure and enable the integration first.', 'foody-woocommerce-integration' ) ); }
                    $api = new Api();
                    foreach ( $s['vendors'] as $vendor ) { Jobs::create( 'export', 'POST', $api->path( 'catalog/export', $vendor ), null, $vendor ); }
                    $this->notice( __( 'Remote catalog export queued; results arrive through the webhook.', 'foody-woocommerce-integration' ) ); $tab = 'jobs'; break;
                case 'promotion_preview':
                    $s = Settings::get();
                    $payload = Promotions::payload( is_array( $input['promotion'] ?? null ) ? $input['promotion'] : array(), $s );
                    if ( is_wp_error( $payload ) ) { throw new \RuntimeException( $payload->get_error_message() ); }
                    set_transient( 'gn_fwi_promo_' . get_current_user_id(), array( 'payload' => $payload, 'environment' => Jobs::environment(), 'nonce' => wp_generate_uuid4() ), 600 );
                    $this->notice( __( 'Review the exact campaign below before sending.', 'foody-woocommerce-integration' ) ); $tab = 'promotions'; break;
                case 'promotion_send':
                    $s = Settings::get();
                    $draft = get_transient( 'gn_fwi_promo_' . get_current_user_id() );
                    if ( ! $s['enabled'] || ! $s['promotions_enabled'] || ! is_array( $draft ) || $draft['environment'] !== Jobs::environment() || ! hash_equals( $draft['nonce'], (string) ( $input['draft_nonce'] ?? '' ) ) ) { throw new \RuntimeException( __( 'Promotion preview expired, configuration changed, or promotions are disabled.', 'foody-woocommerce-integration' ) ); }
                    delete_transient( 'gn_fwi_promo_' . get_current_user_id() );
                    $api = new Api();
                    Jobs::create( 'promotion', 'PUT', $api->path( 'promotion' ), $draft['payload'] );
                    $this->notice( __( 'Promotion submission queued.', 'foody-woocommerce-integration' ) ); $tab = 'jobs'; break;
                case 'retry':
                    $id = absint( $input['job_id'] ?? 0 ); $job = Jobs::data( $id );
                    if ( ! $job || ! in_array( $job['state'], array( 'failed', 'paused' ), true ) || empty( $job['payload'] ) || $job['environment'] !== Jobs::environment() ) { throw new \RuntimeException( __( 'This job cannot be retried; create a fresh request.', 'foody-woocommerce-integration' ) ); }
                    $job['state'] = 'pending'; $job['attempts'] = 0; Jobs::save( $id, $job ); Jobs::enqueue( 'gn_fwi_work_job', array( $id ) );
                    $this->notice( __( 'Job retry queued.', 'foody-woocommerce-integration' ) ); $tab = 'jobs'; break;
                case 'report':
                    $id = absint( $input['job_id'] ?? 0 ); $job = Jobs::data( $id );
                    if ( ! $job || $job['environment'] !== Jobs::environment() || empty( $job['report_url'] ) ) { throw new \RuntimeException( __( 'No report is available for this environment.', 'foody-woocommerce-integration' ) ); }
                    $result = ( new Api() )->report( $job['report_url'] );
                    if ( is_wp_error( $result ) ) { throw new \RuntimeException( $result->get_error_message() ); }
                    // Display escaped text rather than downloading a formula-capable CSV.
                    set_transient( 'gn_fwi_report_' . get_current_user_id(), $result, 300 );
                    $this->notice( __( 'Report retrieved. Review individual outcomes; completion alone does not mean every item succeeded.', 'foody-woocommerce-integration' ) ); $tab = 'jobs'; break;
                default: throw new \RuntimeException( __( 'Unknown operation.', 'foody-woocommerce-integration' ) );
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
            if ( $secret ) { echo '<p>' . ( Settings::open( $value ) ? __( 'A secret is saved. Leave blank to keep it.', 'foody-woocommerce-integration' ) : __( 'No usable secret is saved.', 'foody-woocommerce-integration' ) ) . ' <label><input type="checkbox" name="settings[clear_' . esc_attr( $key ) . ( ']" value="1">' . esc_html__( ' Clear saved secret', 'foody-woocommerce-integration' ) . '</label></p>' ); }
        }
        if ( $description ) { echo '<p class="description">' . esc_html( $description ) . '</p>'; }
        echo '</td></tr>';
    }
    public function page(): void {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $tab = sanitize_key( $_GET['tab'] ?? 'settings' );
        $s = Settings::get();
        echo ( '<div class="wrap" id="gn-fwi-admin"><h1 tabindex="-1">' . esc_html__( 'Foody WooCommerce Integration', 'foody-woocommerce-integration' ) . '</h1><p>' . esc_html__( 'Catalog and promotions · Independent integration by George Nicolaou · v', 'foody-woocommerce-integration' ) ) . esc_html( GN_FWI_VERSION ) . '</p>';
        $notice = get_transient( 'gn_fwi_notice_' . get_current_user_id() );
        if ( $notice ) { delete_transient( 'gn_fwi_notice_' . get_current_user_id() ); echo '<div class="notice ' . ( $notice['error'] ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>'; }
        echo '<nav class="nav-tab-wrapper">';
        foreach ( self::tabs() as $key => $label ) {
            echo '<a class="nav-tab ' . ( $tab === $key ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=gn-fwi&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        $attention = 0;
        foreach ( Jobs::recent() as $post ) { if ( in_array( Jobs::data( $post->ID )['state'] ?? '', array( 'failed', 'item_errors', 'needs_review' ), true ) ) { ++$attention; } }
        /* translators: %d: number of recent background jobs requiring review. */
        if ( $attention ) { echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( _n( '%d of the latest 30 jobs needs attention.', '%d of the latest 30 jobs need attention.', $attention, 'foody-woocommerce-integration' ), $attention ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=gn-fwi&tab=jobs' ) ) . ( '">' . esc_html__( 'Review jobs and reports', 'foody-woocommerce-integration' ) . '</a></p></div>' ); }
        Help::render( $tab );
        echo '<div id="gn-fwi-progress">'; Live::progress(); echo '</div>';
        echo '<div id="gn-fwi-feedback" role="status" aria-live="polite"></div>';
        if ( $tab === 'settings' ) {
            echo ( '<h2>' . esc_html__( 'Connection and schedule', 'foody-woocommerce-integration' ) . '</h2><p>' . esc_html__( 'Confirm the production host, market, currency and vendor configuration with Foody. Sandbox is the initial default. Each vendor receives the same selected WooCommerce inventory.', 'foody-woocommerce-integration' ) . '</p>' );
            $this->form( 'save' ); echo '<table class="form-table">';
            $this->field( 'enabled', __( 'Enable synchronization', 'foody-woocommerce-integration' ), __( 'Disabled by default. Requires complete setup and explicit product scope.', 'foody-woocommerce-integration' ), 'checkbox' );
            $this->field( 'interval', __( 'Sync interval (minutes)', 'foody-woocommerce-integration' ), __( 'Default: 60. Saving replaces the previous recurring schedule. WordPress cron must be running.', 'foody-woocommerce-integration' ), 'number' );
            $this->field( 'base_url', __( 'Partner API base URL', 'foody-woocommerce-integration' ), __( 'Use the exact HTTPS host confirmed by your account manager.', 'foody-woocommerce-integration' ) );
            echo ( '<tr><th>' . esc_html__( 'Market', 'foody-woocommerce-integration' ) . '</th><td><select name="settings[market]"><option value="CY" ' ) . selected( $s['market'], 'CY', false ) . ( '>' . esc_html__( 'Cyprus', 'foody-woocommerce-integration' ) . '</option><option value="GR" ' ) . selected( $s['market'], 'GR', false ) . ( '>' . esc_html__( 'Greece', 'foody-woocommerce-integration' ) . '</option></select><p class="description">' . esc_html__( 'Label only: selecting a country does not establish provider support or change the endpoint.', 'foody-woocommerce-integration' ) . '</p></td></tr>' );
            $this->field( 'market_confirmed', __( 'Environment confirmed', 'foody-woocommerce-integration' ), __( 'I have confirmed the host, API access, currency and tax-inclusive price contract with the provider.', 'foody-woocommerce-integration' ), 'checkbox' );
            $this->field( 'client_id', __( 'Client ID', 'foody-woocommerce-integration' ) ); $this->field( 'client_secret', __( 'Client secret', 'foody-woocommerce-integration' ), '', 'password' ); $this->field( 'chain_id', __( 'Chain ID', 'foody-woocommerce-integration' ) );
            $this->field( 'vendors', __( 'Vendor IDs', 'foody-woocommerce-integration' ), __( 'One explicit vendor ID per line. No wildcard.', 'foody-woocommerce-integration' ), 'textarea' );
            $this->field( 'skus', __( 'Included SKUs', 'foody-woocommerce-integration' ), __( 'One SKU per line. A variable parent SKU selects its variations. Blank does not mean all products.', 'foody-woocommerce-integration' ), 'textarea' );
            echo ( '<tr><th><label for="gn-fwi-categories">' . esc_html__( 'Included categories', 'foody-woocommerce-integration' ) . '</label></th><td><select id="gn-fwi-categories" name="settings[categories][]" multiple size="8" class="regular-text">' );
            $terms = Multilingual::category_options();
            if ( ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) { echo '<option value="' . esc_attr( $term->term_id ) . '" ' . selected( in_array( (int) $term->term_id, Multilingual::categories( $s['categories'] ), true ), true, false ) . '>' . esc_html( $term->name ) . '</option>'; }
            }
            echo ( '</select><p class="description">' . esc_html__( 'Includes descendants. Combine categories and SKUs to select the products you want to send; neither selected means no products.', 'foody-woocommerce-integration' ) . '</p></td></tr>' );
            echo ( '<tr><th>' . esc_html__( 'Price source', 'foody-woocommerce-integration' ) . '</th><td><select name="settings[price_mode]"><option value="current" ' ) . selected( $s['price_mode'], 'current', false ) . ( '>' . esc_html__( 'Current price, including sale price', 'foody-woocommerce-integration' ) . '</option><option value="regular" ' ) . selected( $s['price_mode'], 'regular', false ) . ( '>' . esc_html__( 'Regular price', 'foody-woocommerce-integration' ) . '</option></select><p class="description">' . esc_html__( 'Prices include configured store-base VAT. No commission markup or coupons. Avoid duplicating discounts through promotions.', 'foody-woocommerce-integration' ) . '</p></td></tr>' );
            $this->field( 'send_quantity', __( 'Send managed quantities', 'foody-woocommerce-integration' ), __( 'Optional: Foody compares quantity with its sales buffer; this is not stored inventory. Confirm buffer and singleton-batch behavior first.', 'foody-woocommerce-integration' ), 'checkbox' );
            $this->field( 'max_quantity', __( 'Maximum units per order', 'foody-woocommerce-integration' ), __( 'Blank omits this field; enter a positive integer only when agreed.', 'foody-woocommerce-integration' ), 'number' );
            $this->field( 'promotions_enabled', __( 'Enable manual promotions', 'foody-woocommerce-integration' ), __( 'Enables reviewed strikethrough campaigns. WooCommerce coupons are never automatically mirrored.', 'foody-woocommerce-integration' ), 'checkbox' );
            echo ( '<tr><th>' . esc_html__( 'Webhook mode', 'foody-woocommerce-integration' ) . '</th><td><select name="settings[webhook_mode]"><option value="hmac" ' ) . selected( $s['webhook_mode'], 'hmac', false ) . ( '>' . esc_html__( 'HMAC-SHA256 (recommended)', 'foody-woocommerce-integration' ) . '</option><option value="static" ' ) . selected( $s['webhook_mode'], 'static', false ) . ( '>' . esc_html__( 'Static Authorization token', 'foody-woocommerce-integration' ) . '</option></select></td></tr>' );
            $this->field( 'webhook_secret', __( 'Webhook secret', 'foody-woocommerce-integration' ), __( 'Set the identical value and mode in Partner Portal. Use uncompressed callbacks.', 'foody-woocommerce-integration' ), 'password' );
            $this->field( 'download_hosts', __( 'Allowed result-download hosts', 'foody-woocommerce-integration' ), __( 'Exact lowercase hostnames supplied by Foody. Redirects and private-network URLs are rejected.', 'foody-woocommerce-integration' ), 'textarea' );
            $this->field( 'retention_days', __( 'History retention (days)', 'foody-woocommerce-integration' ), __( '7-90 days; default 30. Hourly cleanup removes old diagnostic events and inactive jobs. Active jobs are retained. Diagnostic history also has a 5,000-event cleanup target.', 'foody-woocommerce-integration' ), 'number' );
            echo '</table>'; submit_button( __( 'Save settings', 'foody-woocommerce-integration' ) ); echo '</form>';
            echo ( '<p><strong>' . esc_html__( 'Webhook URL:', 'foody-woocommerce-integration' ) . '</strong> <code>' ) . esc_html( rest_url( 'gn-fwi/v1/jobs' ) ) . '</code></p>';
            $this->form( 'test' ); submit_button( __( 'Test authentication and vendor access', 'foody-woocommerce-integration' ), 'secondary' ); echo '</form>';
            echo ( '<p>' . esc_html__( 'Credentials and cached tokens are encrypted using this site’s WordPress auth salt. Changing salts requires re-entering secrets. No customer orders are imported.', 'foody-woocommerce-integration' ) . '</p>' );
        } elseif ( $tab === 'logs' ) {
            $this->logs();
        } elseif ( $tab === 'catalog' ) {
            echo ( '<h2>' . esc_html__( 'Review selected products', 'foody-woocommerce-integration' ) . '</h2><p>' . esc_html__( 'Preview performs no product updates. Missing/zero-priced products are skipped. Existing platform products must already have matching SKUs. Full selected snapshots are sent per vendor at the configured interval.', 'foody-woocommerce-integration' ) . '</p>' );
            $this->form( 'preview', 'catalog' ); submit_button( __( 'Build preview', 'foody-woocommerce-integration' ), 'secondary' ); echo '</form>';
            $rows = get_transient( 'gn_fwi_preview_' . get_current_user_id() );
            if ( is_array( $rows ) ) {
                /* translators: %d: number of records in the bounded catalog preview. */
                echo '<p>' . esc_html( sprintf( __( '%d selected records found (scan bounded to 10,000 parents). Showing the first 100.', 'foody-woocommerce-integration' ), count( $rows ) ) ) . ( '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'foody-woocommerce-integration' ) . '</th><th>' . esc_html__( 'Payload / skipped reason', 'foody-woocommerce-integration' ) . '</th></tr></thead><tbody>' );
                foreach ( array_slice( $rows, 0, 100 ) as $row ) { echo '<tr><td>' . esc_html( $row['name'] ) . '</td><td><code>' . esc_html( $row['error'] ?: wp_json_encode( $row['payload'] ) ) . '</code></td></tr>'; }
                echo '</tbody></table>';
            }
            $this->form( 'sync', 'catalog' ); submit_button( __( 'Queue catalog sync now', 'foody-woocommerce-integration' ) ); echo '</form>';
            $this->form( 'export', 'catalog' ); submit_button( __( 'Request remote catalog export', 'foody-woocommerce-integration' ), 'secondary' ); echo '</form>';
        } elseif ( $tab === 'promotions' ) { $this->promotions(); }
        elseif ( $tab === 'jobs' ) { $this->jobs(); }
        echo '</div>';
    }
    private function promotions(): void {
        $s = Settings::get();
        echo ( '<h2>' . esc_html__( 'Strikethrough campaign', 'foody-woocommerce-integration' ) . '</h2><p>' . esc_html__( 'Review dates, SKUs and selected vendors. Use the same identity/dates when modifying or deactivating an existing campaign. Later start dates can change overlap precedence. Same-item bundles are not enabled because the current reference marks them work in progress.', 'foody-woocommerce-integration' ) . '</p>' );
        $this->form( 'promotion_preview', 'promotions' );
        echo ( '<table class="form-table"><tr><th>' . esc_html__( 'Vendor IDs', 'foody-woocommerce-integration' ) . '</th><td><textarea name="promotion[vendors]" rows="3" required>' ) . esc_textarea( implode( "\n", $s['vendors'] ) ) . '</textarea></td></tr>';
        foreach ( array( 'name' => __( 'Display name', 'foody-woocommerce-integration' ), 'locale' => __( 'Confirmed locale, e.g. en_GB', 'foody-woocommerce-integration' ), 'start' => __( 'Start (RFC3339 with timezone)', 'foody-woocommerce-integration' ), 'end' => __( 'End (RFC3339 with timezone)', 'foody-woocommerce-integration' ), 'value' => __( 'Discount value (up to 3 decimals)', 'foody-woocommerce-integration' ), 'order_limit' => __( 'Per-order usage limit (optional)', 'foody-woocommerce-integration' ), 'global_limit' => __( 'Global usage limit (optional)', 'foody-woocommerce-integration' ) ) as $key => $label ) {
            echo '<tr><th><label for="promo-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" id="promo-' . esc_attr( $key ) . '" name="promotion[' . esc_attr( $key ) . ']" ' . ( str_contains( $key, 'limit' ) ? '' : 'required' ) . '></td></tr>';
        }
        echo ( '<tr><th>' . esc_html__( 'Discount type', 'foody-woocommerce-integration' ) . '</th><td><select name="promotion[subtype]"><option value="PERCENTAGE">' . esc_html__( 'Percentage', 'foody-woocommerce-integration' ) . '</option><option value="ABSOLUTE">' . esc_html__( 'Absolute amount', 'foody-woocommerce-integration' ) . '</option><option value="FINAL_PRICE">' . esc_html__( 'Final price', 'foody-woocommerce-integration' ) . '</option></select></td></tr><tr><th>' . esc_html__( 'SKUs', 'foody-woocommerce-integration' ) . '</th><td><textarea name="promotion[skus]" rows="5" required></textarea></td></tr><tr><th>' . esc_html__( 'Campaign active', 'foody-woocommerce-integration' ) . '</th><td><label><input type="checkbox" name="promotion[active]" value="1" checked>' . esc_html__( ' Uncheck to deactivate campaign', 'foody-woocommerce-integration' ) . '</label></td></tr><tr><th>' . esc_html__( 'Items active', 'foody-woocommerce-integration' ) . '</th><td><label><input type="checkbox" name="promotion[item_active]" value="1" checked>' . esc_html__( ' Uncheck to remove these SKUs from a campaign', 'foody-woocommerce-integration' ) . '</label></td></tr></table>' );
        submit_button( __( 'Preview campaign', 'foody-woocommerce-integration' ), 'secondary' ); echo '</form>';
        $draft = get_transient( 'gn_fwi_promo_' . get_current_user_id() );
        if ( is_array( $draft ) ) {
            echo ( '<h3>' . esc_html__( 'Pending campaign review', 'foody-woocommerce-integration' ) . '</h3><pre style="white-space:pre-wrap">' ) . esc_html( wp_json_encode( $draft['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
            $this->form( 'promotion_send', 'promotions' ); echo '<input type="hidden" name="draft_nonce" value="' . esc_attr( $draft['nonce'] ) . '">'; submit_button( __( 'Confirm and queue this campaign', 'foody-woocommerce-integration' ) ); echo '</form>';
        }
    }
    public function jobs(): void {
        echo '<div id="gn-fwi-jobs">';
        echo ( '<h2>' . esc_html__( 'Recent background jobs', 'foody-woocommerce-integration' ) . '</h2><p>' . esc_html__( 'Pending → accepted → report ready → report reviewed / item errors / needs review. HTTP202 means acceptance, not successful item updates. Catalog reports are processed automatically only from your allowed download hosts. Unknown feedback and incomplete coverage require review. Failed/paused submissions can be explicitly retried; unknown-acceptance retries can create duplicate remote jobs.', 'foody-woocommerce-integration' ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'ID / operation', 'foody-woocommerce-integration' ) . '</th><th>' . esc_html__( 'State / updated UTC', 'foody-woocommerce-integration' ) . '</th><th>' . esc_html__( 'Remote job', 'foody-woocommerce-integration' ) . '</th><th>' . esc_html__( 'Details / actions', 'foody-woocommerce-integration' ) . '</th></tr></thead><tbody>' );
        foreach ( Jobs::recent() as $post ) {
            $job = Jobs::data( $post->ID );
            echo '<tr><td>' . esc_html( $post->ID . ' / ' . ( $job['type'] ?? '' ) . ' / ' . ( $job['vendor'] ?? '' ) ) . '</td><td>' . esc_html( I18n::state( $job['state'] ?? '' ) );
            if ( in_array( $job['state'] ?? '', array( 'pending', 'retry', 'accepted', 'report_ready' ), true ) ) { echo '<progress aria-label="' . esc_attr( I18n::state( $job['state'] ) ) . '"></progress>'; }
            echo '<br>' . esc_html( gmdate( 'Y-m-d H:i:s', (int) ( $job['updated'] ?? 0 ) ) ) . '</td><td>' . esc_html( $job['remote_id'] ?? '' ) . '</td><td>';
            if ( in_array( $job['state'] ?? '', array( 'failed', 'item_errors', 'needs_review' ), true ) ) { echo ( '<strong>' . esc_html__( 'Attention required.', 'foody-woocommerce-integration' ) . '</strong> ' ); }
            echo esc_html( I18n::message( $job['message'] ?? '' ) );
            if ( ! empty( $job['summary'] ) ) { echo '<pre>' . esc_html( wp_json_encode( $job['summary'], JSON_PRETTY_PRINT ) ) . '</pre>'; }
            if ( ! empty( $job['result'] ) ) { echo '<pre>' . esc_html( wp_json_encode( $job['result'], JSON_PRETTY_PRINT ) ) . '</pre>'; }
            foreach ( array( 'retry' => ! empty( $job['payload'] ) && in_array( $job['state'], array( 'failed', 'paused' ), true ), 'report' => ! empty( $job['report_url'] ), 'report_process' => ! empty( $job['report_url'] ) && ( $job['type'] ?? '' ) === 'catalog' && in_array( $job['state'] ?? '', array( 'needs_review', 'report_ready' ), true ) ) as $action => $available ) {
                if ( $available ) { $this->form( $action, 'jobs' ); echo '<input type="hidden" name="job_id" value="' . esc_attr( $post->ID ) . '">'; submit_button( array( 'retry' => __( 'Retry submission', 'foody-woocommerce-integration' ), 'report' => __( 'Read item report', 'foody-woocommerce-integration' ), 'report_process' => __( 'Recheck report', 'foody-woocommerce-integration' ) )[ $action ], 'secondary small', 'submit', false ); echo '</form>'; }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        $report = get_transient( 'gn_fwi_report_' . get_current_user_id() );
        if ( is_string( $report ) ) { echo ( '<h3>' . esc_html__( 'Item-level report (plain text)', 'foody-woocommerce-integration' ) . '</h3><textarea readonly class="large-text code" rows="18">' ) . esc_textarea( $report ) . '</textarea>'; }
        echo ( '<p>' . esc_html__( 'Background processing depends on WP-Cron / Action Scheduler. Configure a real server cron for reliable unattended processing. Hourly catalog updates do not delay webhook receipt or token renewal.', 'foody-woocommerce-integration' ) . '</p>' );
        echo '</div>';
    }
    private function logs(): void {
        echo ( '<h2>' . esc_html__( 'Diagnostic events', 'foody-woocommerce-integration' ) . '</h2><p>' . esc_html__( 'Private structured events: no credentials, authorization headers, request bodies, remote response bodies or signed download URLs. Showing the latest 100; export includes the latest 500.', 'foody-woocommerce-integration' ) . '</p>' );
        $this->form( 'log_export', 'logs' ); submit_button( __( 'Export diagnostic events (JSON)', 'foody-woocommerce-integration' ), 'secondary' ); echo '</form>';
        echo ( '<h3>' . esc_html__( 'Scheduling diagnostics', 'foody-woocommerce-integration' ) . '</h3><ul><li>' . esc_html__( 'Page-load WP-Cron: ', 'foody-woocommerce-integration' ) ) . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'disabled; a server cron is required', 'foody-woocommerce-integration' ) : __( 'enabled; a real server cron is recommended', 'foody-woocommerce-integration' ) ) . '</li>';
        foreach ( array( Catalog::HOOK => __( 'Catalog sync', 'foody-woocommerce-integration' ), 'gn_fwi_maintenance' => __( 'History maintenance', 'foody-woocommerce-integration' ) ) as $hook => $label ) {
            $next = wp_next_scheduled( $hook );
            echo '<li>' . esc_html( $label . ': ' . ( $next ? gmdate( 'Y-m-d H:i:s', $next ) . ' UTC' . ( $next < time() - 600 ? __( ' (overdue)', 'foody-woocommerce-integration' ) : '' ) : __( 'not scheduled', 'foody-woocommerce-integration' ) ) ) . '</li>';
        }
        /* translators: %d: configured history retention in days. */
        echo '</ul><p>' . esc_html( sprintf( __( 'Server-cron execution is not proven by a scheduled WordPress event. Retention: %d days; cleanup is bounded to keep requests short.', 'foody-woocommerce-integration' ), Settings::get()['retention_days'] ) ) . ( '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'UTC', 'foody-woocommerce-integration' ) . '</th><th>' . esc_html__( 'Event', 'foody-woocommerce-integration' ) . '</th><th>' . esc_html__( 'Context', 'foody-woocommerce-integration' ) . '</th></tr></thead><tbody>' );
        foreach ( Logger::recent() as $row ) { echo '<tr><td>' . esc_html( $row['time'] ) . '</td><td>' . esc_html( $row['event'] ) . '</td><td><code>' . esc_html( wp_json_encode( $row['context'] ) ) . '</code></td></tr>'; }
        echo '</tbody></table>';
    }
}
