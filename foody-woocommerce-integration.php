<?php
/**
 * Plugin Name: Foody WooCommerce Integration
 * Plugin URI: https://github.com/GeorgeWebDevCy/foody-woocommerce-integration
 * Description: Configurable catalog synchronization and promotions for Delivery Hero Partner API merchants.
 * Version: 0.4.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: George Nicolaou
 * Author URI: https://profiles.wordpress.org/orionas.elite/
 * License: GPL-2.0-or-later
 * Text Domain: foody-woocommerce-integration
 * Domain Path: /languages
 * Update URI: https://github.com/GeorgeWebDevCy/foody-woocommerce-integration
 */
defined( 'ABSPATH' ) || exit;
define( 'GN_FWI_VERSION', '0.4.0' );
define( 'GN_FWI_FILE', __FILE__ );
foreach ( array( 'loader', 'i18n', 'settings', 'multilingual', 'logger', 'api', 'jobs', 'reports', 'catalog', 'promotions', 'help', 'live', 'admin', 'plugin' ) as $module ) {
    require_once __DIR__ . '/includes/class-' . $module . '.php';
}
register_deactivation_hook( __FILE__, array( '\GN\FoodyWooCommerce\Plugin', 'deactivate' ) );
add_action( 'init', static function () {
    load_plugin_textdomain( 'foody-woocommerce-integration', false, dirname( plugin_basename( GN_FWI_FILE ) ) . '/languages' );
}, 0 );
add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', GN_FWI_FILE, true );
    }
} );
add_action( 'plugins_loaded', static function () {
    if ( class_exists( 'WooCommerce' ) ) {
        ( new \GN\FoodyWooCommerce\Plugin() )->run();
    }
    require_once __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';
    $updater = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
        'https://github.com/GeorgeWebDevCy/foody-woocommerce-integration', GN_FWI_FILE, 'foody-woocommerce-integration'
    );
    $updater->getVcsApi()->enableReleaseAssets( '/^foody-woocommerce-integration-[0-9.]+\.zip$/' );
    $updater->setBranch( 'main' );
    $updater->addResultFilter( static function ( $info ) {
        if ( $info ) {
            $info->icons = array( 'default' => plugins_url( 'assets/icon.png', GN_FWI_FILE ) );
            $info->banners = array( 'high' => plugins_url( 'assets/banner.png', GN_FWI_FILE ), 'low' => plugins_url( 'assets/banner.png', GN_FWI_FILE ) );
        }
        return $info;
    } );
    \GN\FoodyWooCommerce\Plugin::$updater = $updater;
} );
