<?php
namespace VibePort;
defined('ABSPATH') || exit;
// Each operation maps to one fixed native WordPress or WooCommerce controller and field set.
function record_map(){
    $wp='records';$wc='woo business';
    $post='title content excerpt slug status parent featured_media comment_status menu_order date';
    $term='name description slug parent';
    $price='regular_price sale_price sku manage_stock stock_quantity stock_status low_stock_amount backorders weight dimensions shipping_class tax_status tax_class virtual';
    $types=[
      'wp_page'=>['pages',$post,'lgcud',$wp.' private'],
      'wp_post'=>['posts','title content excerpt slug status featured_media comment_status date categories tags sticky','lgcud',$wp.' private'],
      'pattern'=>['blocks','title content status','lgcud',$wp],
      'navigation'=>['navigation','title content status','lgcud',$wp],
      'template'=>['templates','title content status slug description','lgcud',$wp],
      'template_part'=>['template-parts','title content status slug area','lgcud',$wp],
      'menu'=>['menus','name slug description locations auto_add','lgcud',$wp],
      'menu_entry'=>['menu-items','title description url parent menus type object object_id menu_order status target attr_title classes','lgcud',$wp],
      'category'=>['categories',$term,'lgcud',$wp],
      'tag'=>['tags','name description slug','lgcud',$wp],
      'comment'=>['comments','post parent content status','lgcud',$wp.' private'],
      'author'=>['users','name description url slug','lgu',$wp.' people'],
      'attachment'=>['media','title caption alt_text description','lgu',$wp],
      'sidebar'=>['sidebars','widgets','lgu',$wp],
      'widget'=>['widgets','sidebar id_base','lgu',$wp],
      'menu_location'=>['menu-locations','menu','lg',$wp],
      'block_type'=>['block-types','name title description category supports attributes','l',$wp],
      'stock_pattern'=>['block-patterns/patterns','name title description categories content','l',$wp],
      'theme'=>['themes','name status stylesheet template version','l',$wp],
      'font_family'=>['font-families','name slug font_family_settings','lg',$wp],
      'product'=>['products','name type slug status featured catalog_visibility description short_description '.$price.' categories tags images attributes default_attributes grouped_products upsell_ids cross_sell_ids reviews_allowed','lgcud',$wc],
      'variation'=>['products/{parent}/variations','description status '.$price.' image attributes menu_order','lgcud',$wc],
      'product_attribute'=>['products/attributes','name slug type order_by has_archives','lgcud',$wc],
      'attribute_term'=>['products/attributes/{parent}/terms','name slug description menu_order','lgcud',$wc],
      'product_category'=>['products/categories','name slug parent description display image menu_order','lgcud',$wc],
      'product_tag'=>['products/tags','name slug description','lgcud',$wc],
      'product_brand'=>['products/brands','name slug parent description image','lgcud',$wc],
      'product_review'=>['products/reviews','product_id review rating status','lgud',$wc],
      'shipping_class'=>['products/shipping_classes','name slug description','lgcud',$wc],
      'coupon'=>['coupons','code amount discount_type description date_expires individual_use product_ids excluded_product_ids usage_limit usage_limit_per_user limit_usage_to_x_items free_shipping product_categories excluded_product_categories exclude_sale_items minimum_amount maximum_amount','lgcud',$wc],
      'order'=>['orders','status customer_id currency customer_note line_items shipping_lines coupon_lines','lgcu',$wc.' people'],
      'order_note'=>['orders/{parent}/notes','note customer_note','lgcd',$wc.' people'],
      'customer'=>['customers','first_name last_name email','lgcu',$wc.' people'],
      'shipping_zone'=>['shipping/zones','name order','lgcud',$wc],
      'zone_method'=>['shipping/zones/{parent}/methods','method_id enabled order','lgcud',$wc],
      'shipping_method'=>['shipping_methods','id title description','lg',$wc],
      'tax_rate'=>['taxes','country state postcode city rate name priority compound shipping order class','lgcud',$wc],
      'tax_class'=>['taxes/classes','name slug','lc',$wc],
      'payment_gateway'=>['payment_gateways','id title enabled description order','lgu',$wc],
      'country'=>['data/countries','code name states','l',$wc],
      'currency'=>['data/currencies','code name symbol','l',$wc],
      'sales_report'=>['reports/sales','total_sales net_sales total_orders total_items total_tax total_shipping total_refunds total_discount totals total_customers','l',$wc],
      'bestseller'=>['reports/top_sellers','product_id title quantity','l',$wc],
    ];
    foreach(['coupons','orders','reviews','customers','products'] as $type)$types[$type.'_totals']=['reports/'.$type.'/totals','slug name total','l',$wc];
    return $types;
}
function record_specs(){
    $specs=[];
    foreach(record_map() as $kind=>[$route,$allowed,$methods,$scope]){
        $parent=str_contains($route,'{parent}')?'parent_id ':'';
        foreach(['l'=>'list','g'=>'get','c'=>'create','u'=>'update','d'=>'delete'] as $code=>$op){
            if(!str_contains($methods,$code))continue;
            $args=$parent;
            if(in_array($code,['g','u','d'],true))$args.='record ';
            if($op==='list')$args.='page? limit? search? filters?';
            $hint=in_array($code,['u','c'],true)?' Supply data as a JSON object. Allowed fields include '.$allowed.'.':'';
            if($hint)$args.='data';
            $write=in_array($code,['c','u','d'],true);
            $specs['native_'.$op.'_'.$kind]=[str_starts_with($scope,'woo')?'Commerce':'WordPress',
                ($write?'Propose an administrator-reviewed action. ':'').ucfirst($op).' '.str_replace('_',' ',$kind).' via its native API.'.($op==='list'?' Optional filters is a JSON object.':'').$hint,
                trim($args),$scope,$write,'record_driver'];
        }
    }
    return $specs;
}
function native_request($method,$path,$args){
    $req=new \WP_REST_Request($method,$path);
    if($method==='GET')$req->set_query_params($args);else $req->set_body_params($args);
    $res=rest_do_request($req);$data=$res->get_data();
    ensure($res->get_status()>=200&&$res->get_status()<300,'Native API returned '.$res->get_status().'. '.cut(plain($data['message']??'Verify this integration and your arguments.'),250));
    return [$data,$res->get_headers()];
}
function record_body($kind,$fields,$op,$raw){
    $a=data_object($raw);request_keys($a,$fields);ensure($a,'Choose one or more fields.');
    foreach(['title','name','slug','sku','code','label','first_name','last_name','customer_note','note'] as $key){
        if(isset($a[$key])){ensure(is_string($a[$key]),'Plain text is required.');$a[$key]=sanitize_text_field($a[$key]);}
    }
    foreach(['content','description','excerpt','short_description','review','caption'] as $key){
        if(isset($a[$key]))$a[$key]=markup(str($a,$key,120000,false));
    }
    if(isset($a['url']))ensure(str_starts_with($a['url'],'/')||preg_match('~^https?://~i',$a['url']),'Choose an HTTP URL.');
    if(isset($a['images'])||isset($a['image'])){
        $images=$a['images']??[$a['image']];ensure(is_array($images)&&count($images)<=30,'Choose up to 30 library images.');
        foreach($images as $item){ensure(is_array($item),'Supply Media Library id objects.');request_keys($item,'id');check_image(num($item));}
    }
    foreach(['line_items'=>'id product_id variation_id quantity','shipping_lines'=>'id method_id method_title total','coupon_lines'=>'id code','attributes'=>'id name visible variation position options option','default_attributes'=>'id name option','categories'=>'id','tags'=>'id'] as $field=>$keys){
        if(!isset($a[$field]))continue;
        ensure(is_array($a[$field])&&array_is_list($a[$field])&&count($a[$field])<=60,'Use a list with at most 60 items.');
        foreach($a[$field] as $entry){
            if($kind==='wp_post'&&in_array($field,['categories','tags'],true)&&is_int($entry))continue;
            ensure(is_array($entry),'Use objects for nested records.');request_keys($entry,$keys);
        }
    }
    if(in_array($kind,['wp_post','wp_page','product','variation'],true)&&$op==='create'&&!isset($a['status']))$a['status']='draft';
    if($kind==='order_note')$a['customer_note']=false;
    if($kind==='order')ensure(!isset($a['status'])||!in_array($a['status'],['refunded','trash'],true),'Refunds and trash require the WooCommerce dashboard.');
    if($kind==='customer'&&$op==='create')ensure(is_email($a['email']??''),'A valid email is required.');
    if($kind==='payment_gateway')ensure(!isset($a['id']),'Gateway ID is read-only.');
    if(isset($a['content'])&&in_array($kind,['template','template_part','navigation','pattern'],true))ensure(has_blocks($a['content']),'Use serialized Gutenberg blocks.');
    return $a;
}
function record_pick($row,$fields){
    $data=[];
    foreach(explode(' ','id '.$fields.' modified_gmt date_modified_gmt permalink link type source total quantity price stock_status count parent_id') as $key){
        if(!is_array($row)||!array_key_exists($key,$row))continue;
        $v=$row[$key];
        if(is_array($v)&&isset($v['raw']))$v=$v['raw'];
        if(is_array($v)&&in_array($key,['line_items','shipping_lines','coupon_lines','images','image'],true)){
            $keys=array_flip(['id','name','product_id','variation_id','quantity','total','code','src','alt','method_id','method_title']);
            $v=array_is_list($v)?array_map(static fn($i)=>array_intersect_key((array)$i,$keys),$v):array_intersect_key($v,$keys);
        }
        $data[$key]=$v;
    }
    return $data;
}
function record_driver($name,$phase,$args){
    [, $op,$kind]=explode('_',$name,3);
    [$path,$allowed,$methods,$scope]=record_map()[$kind];
    $wc=str_starts_with($scope,'woo');
    if($wc)allow('manage_woocommerce');
    $prefix=$wc?'/wc/v3/':'/wp/v2/';
    $base=[];
    if(str_contains($path,'{parent}')){
        $base['parent_id']=num($args,'parent_id');
        $path=str_replace('{parent}',(string)$base['parent_id'],$path);
    }
    $route=$prefix.$path;$record='';
    $context=['context'=>'edit'];
    if($wc||in_array($kind,['theme','block_type','menu_location','stock_pattern'],true))$context=[];
    if(!in_array($op,['list','create'],true)){
        $record=str($args,'record',180);
        if(in_array($kind,['template','template_part'],true))ensure(preg_match('~^[\w-]+//[\w-]+$~D',$record),'Use the theme//slug ID.');
        elseif(in_array($kind,['payment_gateway','shipping_method','sidebar','widget','menu_location'],true))ensure(preg_match('/^[\w-]+$/D',$record),'Invalid identifier.');
        else ensure(ctype_digit($record)&&intval($record)>0,'Supply a numeric ID as text.');
        $route.='/'.$record;
        $base['record']=$record;
        if(in_array($kind,['wp_post','wp_page'],true)){
            $p=content_post((int)$record);
            ensure($p->post_type===($kind==='wp_page'?'page':'post'),'Unexpected post type.');
            if($op==='update'&&isset(data_object($args['data'])['content']))ensure(in_array(builder((int)$record),['classic','gutenberg'],true),'Use structured editing on this page.');
        }
        if($kind==='attachment')check_image((int)$record);
        if($kind==='author'&&$op==='update')ensure(!user_can((int)$record,'manage_options'),'Use the WordPress profile editor for administrators.');
    }
    if($op==='list'){
        $query=['per_page'=>min($args['limit']??12,40),'page'=>min($args['page']??1,10000)]+$context;
        if(!empty($args['search']))$query['search']=sanitize_text_field(str($args,'search',100));
        if(!empty($args['filters'])){
            $f=data_object($args['filters']);request_keys($f,'status order orderby parent product category include exclude slug type stock_status sku after before period date_min date_max');
            $query+=$f;
        }
        if($wc&&!config()['private']&&in_array($kind,['product','variation'],true))$query['status']='publish';
        [$rows,$headers]=native_request('GET',$route,$query);$list=[];
        foreach((array)$rows as $row){
            if(!is_array($row))continue;
            if(!empty($row['id'])&&in_array($kind,['wp_page','wp_post','product','attachment'],true)&&get_post_field('post_password',(int)$row['id'],'raw'))continue;
            if($kind==='attachment'&&!image_visible(get_post((int)$row['id'])))continue;
            $list[]=record_pick($row,$allowed);
            if(count($list)>=$query['per_page'])break;
        }
        return ['items'=>$list,'pages'=>$headers['X-WP-TotalPages']??null,'total'=>$headers['X-WP-Total']??null];
    }
    $before=null;
    if($op!=='create'){
        [$row]=native_request('GET',$route,$context);
        if($wc&&in_array($kind,['product','variation'],true)){
            ensure(!get_post_field('post_password',(int)$record,'raw')&&(!isset($row['status'])||$row['status']==='publish'||config()['private']),'Private products are disabled.');
        }
        $before=record_pick($row,$allowed);
        if($op==='get')return $before;
    }
    $payload=$op==='delete'?[]:record_body($kind,$allowed,$op,str($args,'data',200000));
    $old=$before?array_intersect_key($before,$payload):[];
    $inverse=null;
    if($op==='update'&&count($old)===count($payload)&&!in_array($kind,['order','customer','payment_gateway','zone_method','tax_rate','template','template_part'],true)
        &&!array_filter($old,static fn($v)=>!is_scalar($v))){
        $inverse=[$name,$base+['data'=>json($old)]];
    }
    if($op==='delete'){
        $force=!in_array($kind,['wp_page','wp_post','product','variation','coupon','comment','product_review'],true);
        $payload=['force'=>$force];
    }
    $label=str_replace('_',' ',ucfirst($op).' '.$kind).' '.$record;
    if($phase==='plan'){
        $delta=$op==='delete'?['action'=>$payload['force']?'Delete permanently':'Move to trash']:$payload;
        return work_plan(trim($label),$before,$delta,(bool)$inverse);
    }
    [$saved]=native_request($op==='delete'?'DELETE':'POST',$route,$payload);
    $ref=$saved['id']??$saved['instance_id']??$record;
    if($op!=='delete'&&$ref!==''&&str_contains($methods,'g')){
        [$reloaded]=native_request('GET',$op==='create'?$route.'/'.$ref:$route,$context);
        ensure(!empty($reloaded)&&is_array($reloaded),'Native save needs manual read-back verification.');
        foreach($payload as $field=>$value){
            if(is_scalar($value)&&isset($saved[$field],$reloaded[$field])&&is_scalar($saved[$field]))
                ensure((string)$reloaded[$field]===(string)$saved[$field],'Saved data changed during read-back. Inspect the target.');
        }
    }
    return work_done('Native API accepted '.trim($label).' · '.(string)$ref,$inverse,$ref);
}
