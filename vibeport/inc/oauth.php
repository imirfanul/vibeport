<?php
namespace VibePort;
defined('ABSPATH') || exit;

// Optional public-client flow, restricted to one exact ChatGPT callback configured by the administrator.
function origin_of($url){
    $u=wp_parse_url($url);
    return ($u['scheme']??'').'://'.($u['host']??'').(isset($u['port'])?':'.$u['port']:'');
}
function oauth_ok(){
    return is_ssl()&&get_option('permalink_structure')&&rtrim(home_url('/'),'/')===origin_of(endpoint())&&str_starts_with(endpoint(),'https://')&&origin_of(admin_url())===origin_of(endpoint());
}
function oauth_on(){return config()['oauth']&&!config()['paused']&&oauth_ok();}
function callback_valid($url){
    return is_string($url)&&preg_match('~\Ahttps://chatgpt\.com/(?:connector_platform_oauth_redirect|connector/oauth/[A-Za-z0-9_-]{1,128})\z~',$url);
}
function callback_url(){return config()['callback']??'https://chatgpt.com/connector_platform_oauth_redirect';}
function oauth_client(){return 'vibeport-'.substr(digest([endpoint(),callback_url(),opt('epoch',''),opt('oauth_epoch','')]),0,24);}
function auth_metadata(){
    return ['issuer'=>origin_of(endpoint()),'authorization_response_iss_parameter_supported'=>true,
        'authorization_endpoint'=>admin_url_vp('authorize'),'registration_endpoint'=>rest_url(NS.'/register'),'token_endpoint'=>rest_url(NS.'/token'),
        'response_types_supported'=>['code'],'token_endpoint_auth_methods_supported'=>['none'],'code_challenge_methods_supported'=>['S256'],
        'grant_types_supported'=>['authorization_code'],'scopes_supported'=>['site:read','site:propose']];
}
function resource_info(){return ['resource'=>endpoint(),'authorization_servers'=>[origin_of(endpoint())],'scopes_supported'=>['site:read','site:propose'],'bearer_methods_supported'=>['header']];}
add_action('parse_request',function(){
    $path=wp_parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if(!is_string($path)||!str_starts_with($path,'/.well-known/oauth-')||!oauth_on())return;
    if($path==='/.well-known/oauth-authorization-server')$data=auth_metadata();
    elseif(in_array($path,['/.well-known/oauth-protected-resource','/.well-known/oauth-protected-resource'.wp_parse_url(endpoint(),PHP_URL_PATH)],true))$data=resource_info();
    else return;
    nocache_headers();wp_send_json($data,200);
},0);
function validate_grant($a){
    require_admin();
    ensure(oauth_on()&&callback_valid(callback_url()),'ChatGPT authorization is disabled.');
    ensure(($a['client_id']??null)===oauth_client()&&($a['redirect_uri']??null)===callback_url(),'Unknown client or redirect URL.');
    ensure(($a['response_type']??'')==='code'&&($a['resource']??'')===endpoint(),'Check the resource and response type.');
    ensure(($a['code_challenge_method']??null)==='S256'&&preg_match('/^[A-Za-z0-9_-]{43}$/D',str($a,'code_challenge',43)),'PKCE S256 required.');
    $scopes=preg_split('/\s+/',trim(str($a,'scope',120,false)))?:[];
    ensure(!array_diff($scopes,['','site:read','site:propose']),'Unsupported scope.');
    return ['user'=>uid(),'client'=>oauth_client(),'redirect'=>callback_url(),'resource'=>endpoint(),'challenge'=>$a['code_challenge'],
        'state'=>str($a,'state',2048),'can_write'=>in_array('site:propose',$scopes,true),'epoch'=>opt('epoch',''),'expires'=>time()+300];
}
function make_code($grant,$write){
    require_admin();
    ensure(oauth_on()&&$grant['client']===oauth_client()&&$grant['expires']>time()&&uid()===$grant['user'],'Sign-in request expired.');
    $code=bin2hex(random_bytes(32));$grant['write']=$grant['can_write']&&$write;$grant['expires']=time()+120;
    unset($grant['state']);
    ensure(set_transient('vbp1_code_'.digest($code),$grant,120),'Unable to create authorization code.');
    return $code;
}
function consent_post(){
    require_admin();$handle=sanitize_key(wp_unslash($_POST['handle']??''));check_admin_referer('vbp_consent_'.$handle);
    $key='vbp1_consent_'.digest($handle);$g=get_transient($key);
    ensure($g&&$g['user']===uid()&&$g['expires']>time()&&$g['client']===oauth_client()&&delete_transient($key),'The request expired. Start again from your client.');
    $result=['state'=>$g['state'],'iss'=>origin_of(endpoint())];
    if(($_POST['choice']??'')==='allow')$result['code']=make_code($g,isset($_POST['propose']));
    else $result['error']='access_denied';
    // Both the original request and stored redirect must match the configured allowlist entry.
    ensure(callback_valid($g['redirect'])&&$g['redirect']===callback_url(),'Callback mismatch.');
    wp_redirect($g['redirect'].'?'.http_build_query($result,'','&',PHP_QUERY_RFC3986),303);exit;
}
function token_exchange($a){
    ensure(oauth_on()&&($a['grant_type']??null)==='authorization_code'&&($a['client_id']??null)===oauth_client());
    $key='vbp1_code_'.digest(str($a,'code',64));$g=get_transient($key);
    ensure($g&&$g['expires']>time()&&$g['client']===oauth_client()&&$g['epoch']===opt('epoch',''));
    ensure(($a['resource']??null)===endpoint()&&$g['resource']===endpoint()&&($a['redirect_uri']??null)===callback_url()&&$g['redirect']===callback_url());
    $verifier=str($a,'code_verifier',128);
    ensure(preg_match('/^[A-Za-z0-9._~-]{43,128}$/D',$verifier));
    ensure(hash_equals($g['challenge'],rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='))&&delete_transient($key));
    [, $token]=new_key('ChatGPT',$g['write'],1,'oauth',$g['user']);
    return ['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>DAY_IN_SECONDS,'scope'=>$g['write']?'site:read site:propose':'site:read'];
}
function oauth_route($req){
    if(!oauth_on())return reply(['error'=>'disabled'],404);
    if(!origin_allowed($req)||strlen($req->get_body())>16000)return reply(['error'=>'invalid_request'],400);
    if($req->get_route()==='/'.NS.'/resource')return reply(resource_info());
    try{
        limit('auth-'.($_SERVER['REMOTE_ADDR']??''),40);
        if($req->get_route()==='/'.NS.'/register'){
            $r=$req->get_json_params();
            if(!callback_valid(callback_url())||($r['redirect_uris']??null)!==[callback_url()]||($r['token_endpoint_auth_method']??'none')!=='none')return reply(['error'=>'invalid_client_metadata'],400);
            return reply(['client_id'=>oauth_client(),'client_name'=>'ChatGPT','redirect_uris'=>[callback_url()],'grant_types'=>['authorization_code'],'response_types'=>['code'],'token_endpoint_auth_method'=>'none'],201);
        }
        return reply(token_exchange($req->get_body_params()));
    }catch(\Throwable $e){return reply(['error'=>'invalid_grant'],400);}
}
add_action('rest_api_init',function(){
    foreach(['resource'=>'GET','register'=>'POST','token'=>'POST'] as $path=>$method)
        register_rest_route(NS,'/'.$path,['methods'=>$method,'callback'=>__NAMESPACE__.'\oauth_route','permission_callback'=>'__return_true']);
});
