<?php
// Execute only in a disposable fixture with WooCommerce active.
if (!defined('WP_CLI') || !WP_CLI || getenv('VPS_DISPOSABLE_TEST')!=='1'
    || !in_array(wp_get_environment_type(),['local','development'],true)) exit(1);
use VibePort\Sentinel\Regression;
if (!class_exists('WC_Product_Simple') || Regression::status()['tests']) WP_CLI::error('Use an empty disposable test suite with WooCommerce.');
function vp9_result($value) {
    if (is_wp_error($value)) WP_CLI::error($value->get_error_message());
    return $value;
}
function vp9_check(array $expected) {
    $run=vp9_result(Regression::start());
    while ($run['status']==='running') $run=vp9_result(Regression::step($run['id']));
    if (array_column($run['results'],'status')!==$expected) WP_CLI::error('Unexpected WooCommerce test outcome.');
    if (str_contains(wp_json_encode(Regression::status()),'123.45')) WP_CLI::error('Price leaked into result.');
}
$product=new WC_Product_Simple();
$product->set_name('Temporary QA product');
$product->set_status('draft');
$product->set_regular_price('123.45');
$product->set_stock_status('instock');
$id=$product->save();
try {
    vp9_result(Regression::create(['type'=>'woo_price','name'=>'Price','post_id'=>$id,'expected'=>'0123.450']));
    vp9_result(Regression::create(['type'=>'woo_stock','name'=>'Inventory','post_id'=>$id,'status'=>'instock']));
    vp9_check(['pass','pass']);
    $product->set_regular_price('42.5');
    $product->save();
    vp9_check(['fail','pass']);
    $product->set_stock_status('outofstock');
    $product->save();
    vp9_check(['fail','fail']);
    $product->delete(true);
    vp9_check(['fail','fail']);
    WP_CLI::success('WooCommerce '.WC_VERSION.' price normalization, stock, changed values, deletion and redaction.');
} finally {
    if ($product->get_id()) $product->delete(true);
    foreach (Regression::status()['tests'] as $test) Regression::remove($test['id']);
}
