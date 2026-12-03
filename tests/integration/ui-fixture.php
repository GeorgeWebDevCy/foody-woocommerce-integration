<?php
if(wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Local WP-CLI only.');
use GN\FoodyWooCommerce\{Settings,Catalog,Jobs};
$mode=$args[0]??'';
if($mode==='init'){
    if(get_option('gn_fwi_ui_fixture'))throw new RuntimeException('Fixture already exists');
    if(!file_exists(WPMU_PLUGIN_DIR.'/gn-fwi-ui-mock.php'))throw new RuntimeException('Install local-only network mock first');
    $saved=array('settings'=>get_option(Settings::OPTION,null),'run'=>get_option('gn_fwi_catalog_run',null),'quota'=>get_option('gn_fwi_http_quota',null),'start'=>time());
    update_option('gn_fwi_ui_fixture',$saved,false);
    $p=new WC_Product_Simple();$p->set_name('Synthetic AJAX toy');$p->set_sku('GN-AJAX-TOY');$p->set_status('publish');$p->set_regular_price('19.99');$p->save();
    $saved['product']=$p->get_id();update_option('gn_fwi_ui_fixture',$saved,false);
    $s=Settings::defaults();$s['enabled']=true;$s['promotions_enabled']=true;$s['market_confirmed']=true;$s['client_id']='synthetic';$s['client_secret']=Settings::seal('synthetic');$s['webhook_secret']=Settings::seal('synthetic');$s['chain_id']='synthetic';$s['vendors']=array('synthetic');$s['skus']=array('GN-AJAX-TOY');$s['download_hosts']=array('sandbox.partner.deliveryhero.io');update_option(Settings::OPTION,$s,false);
    echo 'Synthetic UI fixture ready; network mocked.';
}elseif($mode==='advance'){
    $run=get_option('gn_fwi_catalog_run');
    if(!empty($run['planning']))Catalog::plan($run['id'],(int)$run['page']);
    foreach(Jobs::recent(100)as$post){$j=Jobs::data($post->ID);if(($j['state']??'')==='pending')Jobs::work($post->ID);}
    echo 'Local workers advanced against synthetic transport.';
}elseif($mode==='settle'){
    foreach(Jobs::recent(100)as$post){$j=Jobs::data($post->ID);if(($j['type']??'')==='catalog'&&($j['state']??'')==='accepted'){
        $request=new WP_REST_Request('POST','/gn-fwi/v1/jobs');$raw=wp_json_encode(array('job_id'=>$j['remote_id'],'vendor_id'=>$j['vendor'],'status'=>'COMPLETED','download_url'=>'https://sandbox.partner.deliveryhero.io/result.csv'));
        $request->set_body($raw);$request->set_header('x-dh-signature',hash_hmac('sha256',$raw,'synthetic'));
        $response=Jobs::webhook($request);if(is_wp_error($response))throw new RuntimeException($response->get_error_message());
        GN\FoodyWooCommerce\Reports::fetch($post->ID);
    }elseif(($j['type']??'')==='promotion'&&($j['state']??'')==='accepted'){Jobs::poll($post->ID);}}
    echo 'Authenticated synthetic callback and report processing finished; mock promotion polled.';
}elseif($mode==='greek'){
    $saved=get_option('gn_fwi_ui_fixture');$users=get_users(array('role'=>'administrator','number'=>1));$id=$users[0]->ID;
    $saved['locale_user']=$id;$saved['locale']=get_user_meta($id,'locale',true);$saved['icl_language']=get_user_meta($id,'icl_admin_language',true);update_option('gn_fwi_ui_fixture',$saved,false);
    update_user_meta($id,'locale','el');update_user_meta($id,'icl_admin_language','el');echo 'Local administrator language set to Greek.';
}elseif($mode==='english'){
    $saved=get_option('gn_fwi_ui_fixture');update_user_meta($saved['locale_user'],'locale',$saved['locale']);update_user_meta($saved['locale_user'],'icl_admin_language',$saved['icl_language']);echo 'Original administrator language restored.';
}elseif($mode==='cleanup'){
    $saved=get_option('gn_fwi_ui_fixture');if(!$saved)throw new RuntimeException('No owned fixture');
    if(isset($saved['locale_user'])){update_user_meta($saved['locale_user'],'locale',$saved['locale']);update_user_meta($saved['locale_user'],'icl_admin_language',$saved['icl_language']);}
    (new GN\FoodyWooCommerce\Api())->forget_token();
    foreach(get_posts(array('post_type'=>array('gn_fwi_job','gn_fwi_log'),'post_status'=>'private','numberposts'=>-1,'date_query'=>array(array('after'=>gmdate('Y-m-d H:i:s',$saved['start']),'inclusive'=>true))))as$p)wp_delete_post($p->ID,true);
    wp_delete_post($saved['product'],true);
    foreach(array(Settings::OPTION=>'settings','gn_fwi_catalog_run'=>'run','gn_fwi_http_quota'=>'quota')as$key=>$value){if($saved[$value]===null)delete_option($key);else update_option($key,$saved[$value],false);}
    GN\FoodyWooCommerce\Plugin::deactivate();Catalog::reschedule();delete_option('gn_fwi_ui_fixture');echo 'Owned fixture removed and settings restored.';
}else throw new RuntimeException('Unknown fixture operation');
