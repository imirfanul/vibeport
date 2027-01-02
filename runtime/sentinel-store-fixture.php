<?php
// Use an empty local site with the standard WooCommerce Cart and Checkout blocks.
if (!defined('WP_CLI') || !WP_CLI || getenv('VPS_DISPOSABLE_TEST')!=='1' ||
    wp_get_environment_type()!=='local' || !defined('VIBEPORT_DISPOSABLE_JOURNEYS') ||
    VIBEPORT_DISPOSABLE_JOURNEYS!==true || wp_parse_url(home_url(),PHP_URL_HOST)!=='127.0.0.1' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL) exit(1);
foreach (['cart','checkout'] as $slug) {
    if (!has_block('woocommerce/'.$slug,wc_get_page_id($slug))) WP_CLI::error('Use the default WooCommerce block pages.');
}
if (!add_option('vps_store_fixture_started',1,'',false)) WP_CLI::error('Recreate the fixture before retrying.');
update_option('woocommerce_coming_soon','no');
function vps_store_page($slug,$content) {
    $id=wp_insert_post(['post_type'=>'page','post_title'=>$slug,'post_name'=>$slug,'post_status'=>'publish','post_content'=>$content],true);
    if (is_wp_error($id) || get_post_field('post_name',$id)!==$slug) WP_CLI::error('Page creation failed. Recreate this fixture.');
}
$simple=new WC_Product_Simple();
$simple->set_name('Amber notebook');
$simple->set_regular_price('18');
$simple->set_virtual(true);
$simple->set_status('publish');
vps_store_page('qa-blocks','[product_page id="'.$simple->save().'"]');
$attr=new WC_Product_Attribute();
$attr->set_name('Size');
$attr->set_options(['Large','Small']);
$attr->set_visible(true);
$attr->set_variation(true);
$product=new WC_Product_Variable();
$product->set_name('Pocket notebook');
$product->set_attributes([$attr]);
$product->set_status('publish');
$product->save();
foreach (['Large'=>'22','Small'=>'15'] as $size=>$price) {
    $item=new WC_Product_Variation();
    $item->set_parent_id($product->get_id());
    $item->set_attributes(['size'=>$size]);
    $item->set_regular_price($price);
    $item->set_virtual(true);
    $item->set_status('publish');
    $item->save();
}
WC_Product_Variable::sync($product);
vps_store_page('qa-variable','[product_page id="'.$product->get_id().'"]');
$cases=['blocks','variable','navigation'];
vps_store_page('qa-navigation','<nav><a href="'.esc_url(home_url('/qa-blocks/')).'">Product</a></nav><p>VibePortFindMe</p>');
if (function_exists('wpforms')) {
    $fields=[['id'=>'0','type'=>'email','label'=>'Email','required'=>'1'],['id'=>'1','type'=>'text','label'=>'Reason','required'=>'1']];
    $settings=['form_title'=>'Support','submit_text'=>'Send','confirmation_type'=>'message','confirmation_message'=>'Message accepted','ajax_submit'=>'1'];
    $id=wpforms()->obj('form')->add('Support',['post_content'=>wpforms_encode(['settings'=>$settings,'fields'=>$fields,'field_id'=>'2'])],['builder'=>false]);
    if (!$id||is_wp_error($id)) WP_CLI::error('Failed to create WPForms fixture.');
    vps_store_page('qa-wpforms','[wpforms id="'.$id.'"]');
    $cases[]='wpforms';
}
flush_rewrite_rules(false);
foreach ($cases as $type) {
    $r=VibePort\Sentinel\Regression::create(['type'=>'journey_'.$type,'name'=>'QA '.$type,'path'=>'/qa-'.$type.'/']);
    if (is_wp_error($r)) WP_CLI::error($r->get_error_message());
}
