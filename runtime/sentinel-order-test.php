<?php
// Only an empty disposable store, with no external services or live gateways.
if (!defined('WP_CLI') || !WP_CLI) exit;
if (getenv('VPS_DISPOSABLE_TEST')!=='1' ||
    wp_get_environment_type()!=='local' || !defined('VIBEPORT_DISPOSABLE_JOURNEYS') ||
    VIBEPORT_DISPOSABLE_JOURNEYS!==true || wp_parse_url(home_url(),PHP_URL_HOST)!=='127.0.0.1' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL ||
    !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON || is_multisite() ||
    !class_exists('WooCommerce') || !class_exists('VibePort\Sentinel\Journey') ||
    array_diff(get_option('active_plugins',[]),['woocommerce/woocommerce.php','vibeport/vibeport.php']) ||
    !has_filter('pre_wp_mail','__return_true') || wc_get_orders(['limit'=>1]) ||
    wc_get_products(['limit'=>1]) || WC_Tax::get_rates_for_tax_class('')) {
    WP_CLI::error('Use a fresh, isolated loopback store with only WooCommerce and VibePort, no products, orders or standard tax rates, and all fixture safeguards enabled.');
}
function vps_check_order($ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    WP_CLI::log('PASS '.$message);
}
add_filter('pre_http_request',static fn()=>new WP_Error('offline','Offline order test.'),PHP_INT_MAX);
foreach (['calc_taxes'=>'yes','prices_include_tax'=>'no','tax_based_on'=>'shipping','enable_coupons'=>'yes',
    'currency'=>'USD','price_num_decimals'=>'2'] as $setting=>$value) {
    add_filter('pre_option_woocommerce_'.$setting,static fn()=>$value);
}
add_filter('pre_option_woocommerce_flat_rate_98231_settings',static fn()=>[
    'title'=>'Test delivery','cost'=>'3 + [qty]','tax_status'=>'none','enabled'=>'yes'
]);
$order=null;$taxId=0;$error=null;
$product=new WC_Product_Simple();
$coupon=new WC_Coupon();
try {
    $taxId=WC_Tax::_insert_tax_rate(['tax_rate_country'=>'US','tax_rate_state'=>'WA','tax_rate'=>'10.0000',
        'tax_rate_name'=>'Synthetic test rate','tax_rate_priority'=>1,'tax_rate_compound'=>0,
        'tax_rate_shipping'=>0,'tax_rate_order'=>0,'tax_rate_class'=>'']);
    vps_check_order($taxId>0,'Synthetic test rate installed');
    $product->set_name('Fixture parcel');
    $product->set_regular_price('20.00');
    $product->set_status('publish');
    $product->set_tax_status('taxable');
    $product->save();
    $coupon->set_code('fixture-'.wp_generate_uuid4());
    $coupon->set_discount_type('percent');
    $coupon->set_amount('10');
    $coupon->save();
    $order=wc_create_order(['created_via'=>'vibeport-local-test']);
    vps_check_order($order instanceof WC_Order,'Disposable order created');
    $order->set_shipping_country('US');
    $order->set_shipping_state('WA');
    $order->set_shipping_postcode('98101');
    $order->set_billing_email('visitor@example.invalid');
    $order->add_product($product,2);
    $shipping=new WC_Shipping_Flat_Rate(98231);
    $package=['contents'=>[['data'=>$product,'quantity'=>2,'line_total'=>40]],'contents_cost'=>40,
        'destination'=>['country'=>'US','state'=>'WA','postcode'=>'98101','city'=>'Seattle']];
    $rates=$shipping->get_rates_for_package($package);
    $rate=reset($rates);
    vps_check_order($rate && wc_format_decimal($rate->get_cost(),2)==='5.00','Flat shipping rate includes quantity');
    $line=new WC_Order_Item_Shipping();
    $line->set_shipping_rate($rate);
    $order->add_item($line);
    $order->calculate_totals();
    vps_check_order(!is_wp_error($order->apply_coupon($coupon)),'Coupon accepted');
    vps_check_order(is_wp_error($order->apply_coupon($coupon)),'Duplicate coupon rejected');
    $order->calculate_totals();
    $order=wc_get_order($order->get_id());
    foreach (['discount_total'=>'4.00','shipping_total'=>'5.00','total_tax'=>'3.60','total'=>'44.60'] as $field=>$amount) {
        vps_check_order(wc_format_decimal($order->{'get_'.$field}(),2)===$amount,'Stored '.$field.' equals '.$amount);
    }
    // Exercise a real offline gateway. No financial provider is called.
    $gateway=new WC_Gateway_BACS();
    $order->set_payment_method($gateway);
    $order->save();
    $reply=$gateway->process_payment($order->get_id());
    $order=wc_get_order($order->get_id());
    vps_check_order(($reply['result']??'')==='success' && $order->has_status('on-hold') && !$order->is_paid(),'Offline transfer awaits settlement');
    $order->update_status('failed');
    vps_check_order(!$order->is_paid() && $order->needs_payment(),'Failed order remains unpaid and retryable');
    $order->payment_complete('fixture-'.wp_generate_uuid4());
    vps_check_order(wc_get_order($order->get_id())->is_paid(),'Simulated retry records settlement');
    $order->update_status('completed');
    vps_check_order(wc_get_order($order->get_id())->has_status('completed'),'Order completion persisted');
} catch (Throwable $e) {
    $error=$e->getMessage();
} finally {
    foreach ([$order,$coupon,$product] as $object) {
        if (!$object instanceof WC_Data || !$object->get_id()) continue;
        try { $object->delete(true); }
        catch (Throwable $e) { $error='Cleanup failed. Discard this fixture.'; }
    }
    if ($taxId) WC_Tax::_delete_tax_rate($taxId);
}
if ($error!==null) WP_CLI::error($error);
vps_check_order(!wc_get_orders(['limit'=>1])&&!wc_get_products(['limit'=>1])&&!WC_Tax::get_rates_for_tax_class('') &&
    !wc_get_coupon_id_by_code($coupon->get_code()),'Order, coupon, product and test rate removed');
