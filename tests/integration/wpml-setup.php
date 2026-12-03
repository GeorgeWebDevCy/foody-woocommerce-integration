<?php
// Only run against the disposable Docker database created for this project.
if ( wp_get_environment_type() !== 'local' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'Local WP-CLI only.' ); }
global $sitepress, $wpdb;
if ( ! $sitepress ) { throw new RuntimeException( 'WPML is required for this integration test.' ); }
require_once WP_PLUGIN_DIR . '/sitepress-multilingual-cms/inc/setup/wpml-installation.class.php';
$installation = new WPML_Installation( $wpdb, $sitepress );
if ( ! $installation->set_active_languages( array( 'en', 'el' ) ) ) { throw new RuntimeException( 'Could not configure test languages.' ); }
$sitepress->set_default_language( 'en' );
$sitepress->set_setting( 'setup_complete', 1, true );
$sitepress->set_setting( 'existing_content_language_verified', 1, true );
$sitepress->set_setting( 'custom_posts_sync_option', array_merge( (array) $sitepress->get_setting( 'custom_posts_sync_option' ), array( 'product' => 1, 'product_variation' => 1, 'gn_fwi_job' => 0, 'gn_fwi_log' => 0 ) ), true );
update_option( 'woocommerce_currency', 'EUR' );
echo wp_json_encode( array( 'configured' => true, 'languages' => array_keys( $sitepress->get_active_languages() ) ) );
