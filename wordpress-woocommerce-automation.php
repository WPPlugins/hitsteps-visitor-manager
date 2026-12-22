<?php

if (!defined('ABSPATH')) {
    exit;
}


/*
 * Provision the small set of WooCommerce journey Segments from an
 * administrator request. The request is deliberately not made on storefront
 * traffic: it is an owner-only, once-per-day retry and the server remains the
 * authority for quotas, idempotency, and Funnel availability.
 */

if (!function_exists('hitsteps_wordpress_woocommerce_automation_path')) {
function hitsteps_wordpress_woocommerce_automation_path($url)
{
    if (!is_scalar($url) || is_bool($url)) return '';
    $path=@parse_url((string)$url,PHP_URL_PATH);
    if (!is_string($path) || $path==='') return '';
    $path=preg_replace('~/+~','/',trim($path));
    if ($path==='' || strpos($path,'%')!==false || preg_match('/[\x00-\x1F\x7F]/',$path)) return '';
    if ($path[0]!=='/') $path='/'.$path;
    if (substr($path,-1)!=='/') $path.='/';
    return strlen($path)<=255?$path:'';
}
}

if (!function_exists('hitsteps_wordpress_woocommerce_automation_paths')) {
function hitsteps_wordpress_woocommerce_automation_paths()
{
    if (!function_exists('WC') || !function_exists('wc_get_cart_url') || !function_exists('wc_get_checkout_url')) return array();
    $cart=hitsteps_wordpress_woocommerce_automation_path(wc_get_cart_url());
    $checkout=hitsteps_wordpress_woocommerce_automation_path(wc_get_checkout_url());
    if ($cart==='' || $checkout==='') return array();
    $checkout_base=rtrim($checkout,'/');
    $thankyou=hitsteps_wordpress_woocommerce_automation_path($checkout_base.'/order-received/');
    if ($thankyou==='') return array();
    $paths=array('cart_path'=>$cart,'checkout_path'=>$checkout,'thankyou_path'=>$thankyou);
    $permalinks=function_exists('get_option')?get_option('woocommerce_permalinks',array()):array();
    $product_base=is_array($permalinks)&&isset($permalinks['product_base'])?(string)$permalinks['product_base']:'';
    /* Empty/custom placeholder bases do not identify product pages reliably. */
    if ($product_base!=='' && strpos($product_base,'%')===false) {
        $product=hitsteps_wordpress_woocommerce_automation_path('/'.trim($product_base,'/').'/');
        if ($product!=='') $paths['product_path']=$product;
    }
    return $paths;
}
}

if (!function_exists('hitsteps_wordpress_woocommerce_automation')) {
function hitsteps_wordpress_woocommerce_automation()
{
    if (!function_exists('is_admin') || !is_admin() || (function_exists('wp_doing_ajax')&&wp_doing_ajax())) return;
    if (function_exists('current_user_can')&&!current_user_can('manage_options')) return;
    if (!function_exists('get_hst_conf') || !function_exists('hitsteps_public_query') || !function_exists('get_option') || !function_exists('update_option')) return;
    if (!function_exists('WC') || !WC()) return;
    $option=get_hst_conf();
    $code=is_array($option)&&isset($option['code'])?(string)$option['code']:'';
    if (!preg_match('/\A[0-9a-f]{37}\z/iD',$code)) return;
    $paths=hitsteps_wordpress_woocommerce_automation_paths();
    if (count($paths)<3) return;
    $hash=md5(serialize($paths));
    $state=get_option('hitsteps_woocommerce_automation_v1',array());
    if (!is_array($state)) $state=array();
    if (isset($state['paths_hash'])&&(string)$state['paths_hash']===$hash&&isset($state['status'])&&(string)$state['status']==='ready') return;
    $last=isset($state['attempted_at'])?(int)$state['attempted_at']:0;
    if ($last>time()-86400 && isset($state['paths_hash'])&&(string)$state['paths_hash']===$hash) return;
    $result=hitsteps_public_query(array_merge(array('action'=>'wordpress_ensure_woocommerce_segments'),$paths),5);
    $status=is_array($result)&&isset($result['status'])?(string)$result['status']:'transport_error';
    $ready=is_array($result)&&isset($result['error'])&&(int)$result['error']===0&&isset($result['provisioned'])&&(int)$result['provisioned']===1;
    update_option('hitsteps_woocommerce_automation_v1',array(
        'version'=>1,'attempted_at'=>time(),'paths_hash'=>$hash,
        'status'=>$ready?'ready':$status,
        'segments'=>$ready&&isset($result['segments'])&&is_array($result['segments'])?$result['segments']:array(),
        'funnel'=>$ready&&isset($result['funnel'])&&is_array($result['funnel'])?$result['funnel']:array()
    ),false);
}
}
add_action('admin_init','hitsteps_wordpress_woocommerce_automation',30);

?>
