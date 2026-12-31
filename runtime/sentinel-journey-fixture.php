<?php
if (!defined('WP_CLI') || !WP_CLI || getenv('VPS_DISPOSABLE_TEST')!=='1' ||
    wp_get_environment_type()!=='local' || !defined('VIBEPORT_DISPOSABLE_JOURNEYS') ||
    VIBEPORT_DISPOSABLE_JOURNEYS!==true || wp_parse_url(home_url(),PHP_URL_HOST)!=='127.0.0.1') exit(1);
function fixture_page($name,$content) {
    $page=wp_insert_post(['post_type'=>'page','post_title'=>$name,'post_name'=>$name,'post_content'=>$content,'post_status'=>'publish'],true);
    if (is_wp_error($page)) WP_CLI::error($page->get_error_message());
    return $page;
}
$product=new WC_Product_Simple();
$product->set_name('Journey test');
$product->set_regular_price('10');
$product->set_virtual(true);
$product->set_status('publish');
$id=$product->save();
fixture_page('qa-cart','[product_page id="'.$id.'"]');
update_option('woocommerce_cart_page_id',fixture_page('test-basket','[woocommerce_cart]'));
update_option('woocommerce_checkout_page_id',fixture_page('test-checkout','[woocommerce_checkout]'));
$form=WPCF7_ContactForm::get_template();
$form->set_title('Journey fixture');
$form->save();
fixture_page('qa-form','[contact-form-7 id="'.$form->id().'"]');
flush_rewrite_rules(false);
foreach (['cart','form'] as $item) {
    $r=VibePort\Sentinel\Regression::create(['type'=>'journey_'.$item,'name'=>'Journey '.$item,'path'=>'/qa-'.$item.'/']);
    if (is_wp_error($r)) WP_CLI::error($r->get_error_message());
}
