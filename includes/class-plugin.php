<?php
namespace GN\FoodyWooCommerce;
defined( 'ABSPATH' ) || exit;

final class Plugin {
    public static $updater;
    public function run(): void {
        $loader = new \GN_Foody_WooCommerce_Loader();
        add_action( 'init', array( Jobs::class, 'register' ) );
        add_action( 'init', array( Logger::class, 'register' ) );
        add_filter( 'cron_schedules', array( Catalog::class, 'schedules' ) );
        $loader->add_action( Catalog::HOOK, new Catalog(), 'start' );
        $loader->add_action( 'gn_fwi_plan_catalog', new Catalog(), 'plan', 10, 2 );
        $loader->add_action( 'gn_fwi_work_job', new Jobs(), 'work' );
        $loader->add_action( 'gn_fwi_poll_job', new Jobs(), 'poll' );
        $loader->add_action( 'gn_fwi_fetch_report', new Reports(), 'fetch' );
        $loader->add_action( 'gn_fwi_maintenance', new Logger(), 'maintain' );
        $loader->run();
        add_action( 'update_option_' . Settings::OPTION, static function ( $old, $new ) {
            delete_transient( ( new Api( $old ) )->token_key() );
            Catalog::reschedule();
        }, 10, 2 );
        add_action( 'init', static function () {
            if ( get_option( 'gn_fwi_loaded_version' ) !== GN_FWI_VERSION ) {
                Logger::record( 'plugin_loaded' ); update_option( 'gn_fwi_loaded_version', GN_FWI_VERSION, false );
            }
            if ( ! wp_next_scheduled( 'gn_fwi_maintenance' ) ) { wp_schedule_event( time() + 300, 'hourly', 'gn_fwi_maintenance' ); }
            if ( Settings::get()['enabled'] && ! wp_next_scheduled( Catalog::HOOK ) ) { Catalog::reschedule(); }
        }, 20 );
        add_action( 'rest_api_init', static function () {
            register_rest_route( 'gn-fwi/v1', '/jobs', array( 'methods' => 'POST', 'callback' => array( Jobs::class, 'webhook' ), 'permission_callback' => '__return_true' ) );
        } );
        ( new Admin() )->register();
    }
    public static function deactivate(): void {
        foreach ( array( Catalog::HOOK, 'gn_fwi_plan_catalog', 'gn_fwi_work_job', 'gn_fwi_poll_job', 'gn_fwi_fetch_report', 'gn_fwi_maintenance' ) as $hook ) {
            wp_unschedule_hook( $hook );
            if ( function_exists( 'as_unschedule_all_actions' ) ) { as_unschedule_all_actions( $hook, null, 'foody-integration' ); }
        }
        delete_transient( ( new Api() )->token_key() );
    }
}
