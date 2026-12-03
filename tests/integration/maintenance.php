<?php
if ( wp_get_environment_type() !== 'local' || ! defined( 'WP_CLI' ) || ! WP_CLI ) { throw new RuntimeException( 'Local WP-CLI only.' ); }
use GN\FoodyWooCommerce\{Logger, Jobs};
if ( Jobs::recent( 1 ) ) { throw new RuntimeException( 'Use a disposable test site with no pre-existing Foody jobs.' ); }
$ids=array();$keys=array('gn_fwi_scan_retention_gn_fwi_job','gn_fwi_scan_stale_gn_fwi_job');$old=array();
foreach($keys as $key){$old[$key]=get_option($key,null);delete_option($key);}
$past=gmdate('Y-m-d H:i:s',time()-100*86400);
try{
    for($i=0;$i<200;$i++){
        $id=wp_insert_post(array('post_type'=>'gn_fwi_job','post_status'=>'private','post_title'=>'Synthetic retained job','post_date_gmt'=>$past,'post_date'=>$past));$ids[]=$id;
        update_post_meta($id,'_gn_fwi',array('state'=>'pending','updated'=>time()));
    }
    $expired=wp_insert_post(array('post_type'=>'gn_fwi_job','post_status'=>'private','post_title'=>'Synthetic expired job','post_date_gmt'=>$past,'post_date'=>$past));$ids[]=$expired;
    update_post_meta($expired,'_gn_fwi',array('state'=>'failed','updated'=>time()-100*86400));
    $stale=wp_insert_post(array('post_type'=>'gn_fwi_job','post_status'=>'private','post_title'=>'Synthetic stale job'));$ids[]=$stale;
    update_post_meta($stale,'_gn_fwi',array('state'=>'accepted','updated'=>time()-25200));
    Logger::maintain();if(!get_post($expired))throw new RuntimeException('Scan was not bounded');
    Logger::maintain();if(get_post($expired))throw new RuntimeException('Cleanup failed to advance beyond retained rows');
    if(Jobs::data($stale)['state']!=='needs_review')throw new RuntimeException('Stale scanner failed to advance');
    if(!get_post($ids[0]))throw new RuntimeException('Active work was incorrectly deleted');
    echo wp_json_encode(array('checks'=>4,'bounded_scan'=>true,'retention_progress'=>true,'stale_progress'=>true,'active_jobs_preserved'=>true));
}finally{
    foreach($ids as $id)if(get_post($id))wp_delete_post($id,true);
    foreach($old as $key=>$value){if($value===null)delete_option($key);else update_option($key,$value,false);}
}
