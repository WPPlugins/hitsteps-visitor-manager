<?php

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Hitsteps for MainWP: the child-site half, loaded by the Hitsteps plugin.
 * MainWP Child runs these filters only for requests signed by the MainWP
 * Dashboard it is connected to:
 * - mainwp_child_extra_execution: Connect all sites probes the site and, when
 *   it has no Hitsteps code yet, sends the one code to save.
 * - mainwp_site_sync_others_data: a MainWP sync returns last-30-day numbers.
 * The site stores only its site code, in the hst_setting value the plugin
 * already uses. A code that is already there is never replaced: it may track
 * into the client's own Hitsteps account. The agency password and the
 * account token never come to this site.
 */

if (!function_exists('hitsteps_mainwp_child_api_base')) {
function hitsteps_mainwp_child_api_base()
{
	if (defined('HITSTEPS_MAINWP_API_BASE')&&is_string(HITSTEPS_MAINWP_API_BASE)&&HITSTEPS_MAINWP_API_BASE!=='') return HITSTEPS_MAINWP_API_BASE;
	return 'https://www.hitsteps.com/api/wp-mainwp.php';
}
}

if (!function_exists('hitsteps_mainwp_child_raw_code')) {
/* Whatever the plugin has saved as its code, the way the plugin reads it. */
function hitsteps_mainwp_child_raw_code()
{
	if (!function_exists('get_option')) return '';
	$option=get_option('hst_setting');
	if (!is_array($option)||!isset($option['code'])||!is_scalar($option['code'])) return '';
	return strtolower(str_replace(array("\r","\n"," "),'',trim((string)$option['code'])));
}
}

if (!function_exists('hitsteps_mainwp_child_code')) {
/* A full 37-character site code, the only kind the stats address accepts. */
function hitsteps_mainwp_child_code()
{
	$code=hitsteps_mainwp_child_raw_code();
	return preg_match('/\A[a-f0-9]{37}\z/D',$code)?$code:'';
}
}

if (!function_exists('hitsteps_mainwp_child_save_code')) {
/* saved: the site now has this code. kept: it already had another code and keeps it. */
function hitsteps_mainwp_child_save_code($code)
{
	$code=is_scalar($code)?strtolower(trim((string)$code)):'';
	if (!preg_match('/\A[a-f0-9]{37}\z/D',$code)) return 'rejected';
	$current=hitsteps_mainwp_child_raw_code();
	if ($current!=='') return $current===$code?'saved':'kept';
	$option=get_option('hst_setting');
	if (!is_array($option)) $option=array();
	$option['code']=$code;
	update_option('hst_setting',$option);
	return hitsteps_mainwp_child_code()===$code?'saved':'rejected';
}
}

if (!function_exists('hitsteps_mainwp_child_collect')) {
function hitsteps_mainwp_child_collect()
{
	$code=hitsteps_mainwp_child_code();
	$result=array(
		'code_set'=>hitsteps_mainwp_child_raw_code()!=='',
		'code'=>$code,
		'stats_ok'=>false,
		'visitors'=>0,
		'pageviews'=>0,
		'top_pages'=>'',
		'open_url'=>'',
	);
	if ($code===''||!function_exists('wp_remote_post')) return $result;
	$response=wp_remote_post(hitsteps_mainwp_child_api_base(),array(
		'timeout'=>8,
		'body'=>array('mode'=>'stats','code'=>$code),
	));
	if (is_wp_error($response)) return $result;
	$data=json_decode(wp_remote_retrieve_body($response),true);
	if (!is_array($data)||!empty($data['error'])||!isset($data['visitors'],$data['pageviews'])) return $result;
	$result['stats_ok']=true;
	$result['visitors']=(int)$data['visitors'];
	$result['pageviews']=(int)$data['pageviews'];
	$result['top_pages']=isset($data['top_pages_text'])?(string)$data['top_pages_text']:'';
	$result['open_url']=isset($data['open_url'])?(string)$data['open_url']:'';
	return $result;
}
}

if (!function_exists('hitsteps_mainwp_child_extra_execution')) {
/* MainWP Child: apply_filters('mainwp_child_extra_execution', array(), $_POST). */
function hitsteps_mainwp_child_extra_execution($information, $post=array())
{
	if (!is_array($post)||(empty($post['hitsteps_probe'])&&!isset($post['hitsteps_set_code']))) return $information;
	if (!is_array($information)) $information=array();
	if (isset($post['hitsteps_set_code'])) {
		$code=function_exists('wp_unslash')?wp_unslash($post['hitsteps_set_code']):$post['hitsteps_set_code'];
		$information['hitsteps_set_code']=hitsteps_mainwp_child_save_code($code);
	}
	$information['hitsteps']=hitsteps_mainwp_child_collect();
	return $information;
}
}

if (!function_exists('hitsteps_mainwp_child_sync')) {
/* MainWP Child: apply_filters('mainwp_site_sync_others_data', $information, $othersData). */
function hitsteps_mainwp_child_sync($information, $data=array())
{
	if (!is_array($data)||empty($data['hitsteps_sync'])) return $information;
	if (!is_array($information)) $information=array();
	$information['hitsteps']=hitsteps_mainwp_child_collect();
	return $information;
}
}

if (function_exists('add_filter')&&!defined('HITSTEPS_MAINWP_CHILD_HOOKED')) {
	define('HITSTEPS_MAINWP_CHILD_HOOKED',true);
	add_filter('mainwp_child_extra_execution','hitsteps_mainwp_child_extra_execution',10,2);
	add_filter('mainwp_site_sync_others_data','hitsteps_mainwp_child_sync',10,2);
}
