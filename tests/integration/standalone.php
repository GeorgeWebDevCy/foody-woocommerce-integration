<?php
if ( wp_get_environment_type() !== 'local' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'Local WP-CLI only.' ); }
use GN\FoodyWooCommerce\{Catalog, Settings, Multilingual};
if ( Multilingual::active() ) { throw new RuntimeException( 'Deactivate WPML before this optional-dependency test.' ); }
$p = new WC_Product_Simple(); $p->set_name( 'Standalone product' ); $p->set_status( 'publish' ); $p->set_sku( 'GN-STANDALONE-' . wp_generate_uuid4() ); $p->set_regular_price( '10.99' ); $p->save();
$settings=Settings::get();$settings['skus']=array($p->get_sku());$settings['categories']=array();update_option(Settings::OPTION,$settings);
$rows=Catalog::preview();
if(count($rows)!==1||$rows[0]['id']!==$p->get_id())throw new RuntimeException('Standalone catalog regression');
require_once ABSPATH.'wp-admin/includes/template.php';wp_set_current_user(1);
$checks=1;
foreach(array('en_US','el') as $locale){switch_to_locale($locale);unload_textdomain('foody-woocommerce-integration',true);load_plugin_textdomain('foody-woocommerce-integration',false,'foody-woocommerce-integration/languages');foreach(array('settings','catalog','promotions','jobs','logs') as $tab){$_GET['tab']=$tab;ob_start();(new \GN\FoodyWooCommerce\Admin())->page();$html=ob_get_clean();if(!str_contains($html,$locale==='el'?'Ρυθμίσεις':'Settings'))throw new RuntimeException('Standalone translated admin regression');++$checks;}restore_previous_locale();}
echo wp_json_encode(array('checks'=>$checks,'wpml_active'=>Multilingual::active(),'sync_enabled'=>Settings::get()['enabled'],'version'=>GN_FWI_VERSION));
