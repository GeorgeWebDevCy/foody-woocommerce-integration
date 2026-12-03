<?php
// Real SQL aggregation and HTML progress semantics; no provider requests.
if ( wp_get_environment_type() !== 'local' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'Local WP-CLI only.' ); }
use GN\FoodyWooCommerce\{Live, Jobs};
$old = get_option('gn_fwi_catalog_run',null); $ids=array(); $run=wp_generate_uuid4(); $checks=0;
$check=static function($ok)use(&$checks){if(!$ok)throw new RuntimeException('Live progress check failed');++$checks;};
$render=static function(){ob_start();Live::progress();return ob_get_clean();};
try {
    foreach(array('accepted','report_reviewed','failed','pending')as$state){
        $id=wp_insert_post(array('post_type'=>'gn_fwi_job','post_status'=>'private','post_title'=>'Synthetic live progress'));$ids[]=$id;
        update_post_meta($id,'_gn_fwi_run',$run);update_post_meta($id,'_gn_fwi_state',$state);update_post_meta($id,'_gn_fwi',array('state'=>$state));
    }
    $check(array_sum(Live::counts($run))===4);
    $check(Live::counts('unrelated')===array());
    update_option('gn_fwi_catalog_run',array('id'=>$run,'queued'=>4,'planning'=>true,'page'=>3,'skipped'=>2));
    $check(str_contains($render(),'<progress aria-label=')&&!str_contains($render(),'value='));
    update_option('gn_fwi_catalog_run',array('id'=>$run,'queued'=>4,'planning'=>false));
    $check(str_contains($render(),'max="4" value="2"'));
    Jobs::save($ids[3],array('state'=>'needs_review'));
    $check(Live::counts($run)['needs_review']===1);
    $check(str_contains($render(),'max="4" value="3"'));
    wp_delete_post($ids[2],true);
    $check(!str_contains($render(),'<progress')&&str_contains($render(),'partially retained'));
    echo wp_json_encode(array('checks'=>$checks,'aggregation'=>true,'honest_progress'=>true));
}finally{
    foreach($ids as$id)if(get_post($id))wp_delete_post($id,true);
    if($old===null)delete_option('gn_fwi_catalog_run');else update_option('gn_fwi_catalog_run',$old,false);
}
