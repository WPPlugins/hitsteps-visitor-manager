<?php

if (!defined('ABSPATH')) {
    exit;
}


if (!function_exists('hitsteps_wordpress_plugin_conversion_value')) {
function hitsteps_wordpress_plugin_conversion_value($value, $limit=191)
{
    if (!is_scalar($value)) return '';
    $value=trim((string)$value);
    if ($value==='') return '';
    $value=preg_replace('/[\x00-\x1F\x7F]/', '', $value);
    if ($value==='') return '';
    return substr($value, 0, max(1, (int)$limit));
}
}

if (!function_exists('hitsteps_wordpress_conversion_event')) {
function hitsteps_wordpress_conversion_event($event_type, $event_key, $uid=0, $revenue=0, $label='', $source='')
{
    static $sent=array();
    if (!function_exists('hitsteps_public_query')||!function_exists('get_hst_conf')) return false;

    $option=get_hst_conf();
    if (!isset($option['code'])||$option['code']==='') return false;

    $event_type=hitsteps_wordpress_plugin_conversion_value($event_type,32);
    if (!in_array($event_type,array('woocommerce_order','form_submission'),true)) return false;
    $event_key=hitsteps_wordpress_plugin_conversion_value($event_key,160);
    if ($event_key==='') return false;
    $uid=round($uid);
    $revenue=is_numeric($revenue)?round($revenue,2):0;
    if ($revenue<0) $revenue=0;
    $label=hitsteps_wordpress_plugin_conversion_value($label,191);
    $source=hitsteps_wordpress_plugin_conversion_value($source,64);

    $dedupe=$event_type.'|'.$event_key;
    if (isset($sent[$dedupe])) return $sent[$dedupe];

    $data=array(
        'action'=>'wordpress_conversion_event',
        'event_type'=>$event_type,
        'event_key'=>$event_key,
        'input_UID'=>$uid,
        'revenue'=>$revenue,
        'label'=>$label,
        'source'=>$source
    );
    // At most 4 s in all: this runs inside WooCommerce status changes, which
    // can be a payment gateway's webhook.
    $result=hitsteps_public_query($data,4,4);
    $sent[$dedupe]=is_array($result)&&round(isset($result['error'])?$result['error']:1)==0;
    return $sent[$dedupe];
}
}

?>
