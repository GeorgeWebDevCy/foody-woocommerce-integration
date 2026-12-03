<?php
// Install as a temporary MU plugin on the disposable local test site only.
if ( wp_get_environment_type() !== 'local' ) { return; }
add_filter('pre_http_request',static function($pre,$args,$url){
    if(!get_option('gn_fwi_ui_fixture'))return $pre;
    if(wp_parse_url($url,PHP_URL_HOST)!=='sandbox.partner.deliveryhero.io')return new WP_Error('test_network','External network disabled for UI tests.');
    $path=wp_parse_url($url,PHP_URL_PATH);
    if(str_ends_with($path,'/result.csv'))return array('headers'=>array(),'body'=>"sku,feedback\nGN-AJAX-TOY,product update successful\n",'response'=>array('code'=>200,'message'=>'Synthetic local report'),'cookies'=>array());
    if(str_ends_with($path,'/oauth/token')){$data=array('access_token'=>'synthetic-local-token','token_type'=>'Bearer','expires_in'=>7200);$status=200;}
    elseif(str_ends_with($path,'/categories')){$data=array('categories'=>array());$status=200;}
    elseif(str_contains($path,'/promotion/jobs/')){$data=array('job_status'=>'COMPLETED','result'=>array('synthetic'=>true));$status=200;}
    else{$data=array('job_id'=>'synthetic-'.wp_generate_uuid4());$status=202;}
    return array('headers'=>array(),'body'=>wp_json_encode($data),'response'=>array('code'=>$status,'message'=>'Synthetic local response'),'cookies'=>array());
},10,3);
