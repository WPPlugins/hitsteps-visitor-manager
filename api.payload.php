<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once dirname(__FILE__) . '/wordpress-compat.php';


// WP-CLI loads plugins inside a function; without this the endpoints below
// would be local there and every query from WP-CLI (cron, Action Scheduler,
// order changes) would post to "?code=...".
global $hitsteps_public_web_api_receiver,$hitsteps_public_web_api_receiver1,$hitsteps_public_web_api_receiver2;
$hitsteps_public_web_api_receiver="https://hitsteps.com/api/query.php";
$hitsteps_public_web_api_receiver1="http://144.76.44.111/api/query.php";
$hitsteps_public_web_api_receiver2="http://46.4.176.151/api/query.php";

if (!function_exists('_hitsteps_public_query_clock')){
	function _hitsteps_public_query_clock(){
		return microtime(true);
	}
}

if (!function_exists('_hitsteps_public_query_body')){
	// The response body, or null for a transport error.
	function _hitsteps_public_query_body($result){
		if (is_wp_error($result)) return null;
		return is_array($result)&&isset($result['body'])?(string)$result['body']:'';
	}
}

if (!function_exists('_hitsteps_public_query_attempt')){
	function _hitsteps_public_query_attempt($url,$arg,$deadline){
		if ($deadline>0){
			$remaining=$deadline-_hitsteps_public_query_clock();
			if ($remaining<1) return new WP_Error('hitsteps_time_budget','Hitsteps time budget used up.');
			$arg['timeout']=min($arg['timeout'],(int)ceil($remaining));
		}
		return wp_remote_post($url,$arg);
	}
}

if (!function_exists("hitsteps_public_query")){
	// $budget (seconds, 0 for none) caps all attempts together; each attempt
	// waits at most $timeout. An identical query repeated in one request, such
	// as an email's HTML and plain-text parts, is sent only once.
	function hitsteps_public_query($post,$timeout=18,$budget=0){
		global $hitsteps_public_web_api_receiver,$hitsteps_public_web_api_receiver1,$hitsteps_public_web_api_receiver2;
		static $memo=array();
		
		$hs_option=get_hst_conf();
		
		if ($hs_option['code']!=''){
		
		$memo_key=md5(serialize(array($post,$hs_option['code'])));
		if (isset($memo[$memo_key])) return $memo[$memo_key];
		$deadline=round($budget)>0?_hitsteps_public_query_clock()+round($budget):0;
		
		$arg=array(
		'method'=>'POST',
		'timeout'=>round($timeout)>0?round($timeout):18,
		'redirection'=>5,
		'body'=>$post		
		);
		$main=$hitsteps_public_web_api_receiver."?code=".$hs_option['code'];
		$second=$hitsteps_public_web_api_receiver2."?code=".$hs_option['code'];
		$third=$hitsteps_public_web_api_receiver1."?code=".$hs_option['code'];

		 //Set the URL to work with
		$result=_hitsteps_public_query_attempt($main,$arg,$deadline);
		$arr=array();
		
		if ( is_wp_error( $result ) )
		{
		$result=_hitsteps_public_query_attempt($second,$arg,$deadline);
		if ( is_wp_error( $result ) )
		{
		$result=_hitsteps_public_query_attempt($third,$arg,$deadline);
		if ( is_wp_error( $result ) )
		{
		$arr['error']=98;
		$arr['msg']="HTTP_API Call connection error: ".$result->get_error_message();
		return $memo[$memo_key]=$arr;	
		}
		}
		}


		// A fallback can fail with a transport error too; never read a body from it.
		if (_hitsteps_public_query_body($result)==='db_down_for_maintaince'){
		$result=_hitsteps_public_query_attempt($second,$arg,$deadline);
		$body=_hitsteps_public_query_body($result);
		if ($body===null||$body==='db_down_for_maintaince'){
		$result=_hitsteps_public_query_attempt($third,$arg,$deadline);
		$body=_hitsteps_public_query_body($result);
		if ($body===null||$body==='db_down_for_maintaince'){
		$arr['error']=99;
		$arr['msg']="Hitstep's internal database error";
		return $memo[$memo_key]=$arr;
		}
		}
		}
		
		if (strpos(strtolower(_hitsteps_public_query_body($result)),"cloudflare")){
		$result=_hitsteps_public_query_attempt($second,$arg,$deadline);
		$body=_hitsteps_public_query_body($result);
		if ($body===null||$body==='db_down_for_maintaince'){
		$arr['error']=999;
		$arr['msg']=__("Hitsteps webserver is down at moment. connection couldn't established.",'hitsteps-visitor-manager');
		return $memo[$memo_key]=$arr;
		}
		}
	 
 
//var_dump($result['body']);die();
		
		$arr=(array) json_decode(_hitsteps_public_query_body($result), true);
		$arr['completed']=1;
		
		return $memo[$memo_key]=$arr;
		
		}else{
		$arr['error']=120;
		$arr['msg']=__("Please install the Hitsteps API code from the settings menu.",'hitsteps-visitor-manager');
		return $arr;
		}
	}
}









function _hs_contact_form_query_plain($input){
$render='';
$input['action']='contact_form_data_1';

//visitor data
if (!array_key_exists('user_ip',$input)) $input['user_ip']=_hitsteps_get_ip();
if (!array_key_exists('user_agent',$input)) $input['user_agent']=isset($_SERVER['HTTP_USER_AGENT'])?$_SERVER['HTTP_USER_AGENT']:'';

$timeout=18;$budget=0;
if (isset($input['query_timeout'])) {$timeout=$input['query_timeout'];unset($input['query_timeout']);}
if (isset($input['query_budget'])) {$budget=$input['query_budget'];unset($input['query_budget']);}
$data=hitsteps_public_query($input,$timeout,$budget);
$hs_option=get_hst_conf();
if ($hs_option['code']!=''){
if (!empty($data['error'])){
/* translators: 1: Hitsteps error number, 2: error message. */
$render=sprintf(__('Hitsteps error #%1$s: %2$s','hitsteps-visitor-manager'),$data['error'],$data['msg']);
}else{

$render.="\n--- ".__("Hitsteps Analytics",'hitsteps-visitor-manager')." ---\n";


if ($input['output_visitor_ip']){
if (isset($data['visitor_ip'])&&is_array($data['visitor_ip'])){
$devicetype=__("PC",'hitsteps-visitor-manager');
if ($data['visitor_ip']['mobile']) $devicetype=__("Phone",'hitsteps-visitor-manager');
if ($data['visitor_ip']['tablet']) $devicetype=__("Tablet",'hitsteps-visitor-manager');

$render.="\n".__("Name",'hitsteps-visitor-manager').": ".$data['visitor_ip']['name']."\n".__("From",'hitsteps-visitor-manager').": ".$data['visitor_ip']['city'].", ".$data['visitor_ip']['country_name']."\n".__("Org/ISP",'hitsteps-visitor-manager').": ".$data['visitor_ip']['org']."\n".__("Device",'hitsteps-visitor-manager').": ".$data['visitor_ip']['sw']."x".$data['visitor_ip']['sh']." ".$data['visitor_ip']['browser']." ".$data['visitor_ip']['browserv']." - ".$data['visitor_ip']['os']." - ".$devicetype." ".__("IP",'hitsteps-visitor-manager').": ".$data['visitor_ip']['ip']."\n";

}
}



if ($input['output_visitor_base']){
if (isset($data['visitor_base'])&&is_array($data['visitor_base'])){

$render.="
\n".__("First visited",'hitsteps-visitor-manager')." ".$data['visitor_base']['base']." ". __("from",'hitsteps-visitor-manager')." ". $data['visitor_base']['baseref'] ." ". __("landed on",'hitsteps-visitor-manager')." ".$data['visitor_base']['baseland']."\n";
}
}



if ($input['output_visitor_path']){
if (isset($data['visitor_path'])&&is_array($data['visitor_path'])){

$totalview=$data['visitor_path']['hits'];
$more='';
if ($totalview>50){$totalview="more than 50";
$more='more than ';
}

$render.="\n". __("Recent pageviews are",'hitsteps-visitor-manager')." ".$totalview." ". __("pages, result in spending",'hitsteps-visitor-manager') ." ".$more.round($data['visitor_path']['avg']/60,0)." ". __("minutes",'hitsteps-visitor-manager').":\n";


if (is_array($data['visitor_path']['pages'])){

$count=20;

foreach ($data['visitor_path']['pages'] as $pg){
$count--;
if ($count>0){
$pg['refname']=$pg['ref'];
$pg['reflink']="href='".$pg['ref']."'";
if ($pg['ref']==''){$pg['refname']=__("Direct",'hitsteps-visitor-manager');$pg['reflink']='';}


$render.="\n". __("To",'hitsteps-visitor-manager').": ".$pg['name']." - ". __("visited",'hitsteps-visitor-manager')." ".$pg['short_date']."\n ". __("From",'hitsteps-visitor-manager').": ".$pg['refname']."";

}}

}

$render.="\n";
}
}


if ($input['output_visitor_link']){
if (isset($data['visitor_link'])){

$render.="\n". __("Know more about this visitor",'hitsteps-visitor-manager').": ".$data['visitor_link'];
}
}


$render.="\n";


}
}


return $render;
}








function _hs_contact_form_query_base_raw($input){
$render='';
$input['action']='contact_form_data_1';

//visitor data
if (!array_key_exists('user_ip',$input)) $input['user_ip']=_hitsteps_get_ip();
if (!array_key_exists('user_agent',$input)) $input['user_agent']=isset($_SERVER['HTTP_USER_AGENT'])?$_SERVER['HTTP_USER_AGENT']:'';

$timeout=18;$budget=0;
if (isset($input['query_timeout'])) {$timeout=$input['query_timeout'];unset($input['query_timeout']);}
if (isset($input['query_budget'])) {$budget=$input['query_budget'];unset($input['query_budget']);}
$data=hitsteps_public_query($input,$timeout,$budget);
$hs_option=get_hst_conf();
if ($hs_option['code']!=''){
if (!empty($data['error'])){
/* translators: 1: Hitsteps error number, 2: error message. */
$render="<small><i>".sprintf(__('Hitsteps error #%1$s: %2$s','hitsteps-visitor-manager'),$data['error'],$data['msg'])."</i></small>";
}else{




if ($input['output_visitor_baseraw']){
if ($input['output_visitor_base']){
if (isset($data['visitor_base'])&&is_array($data['visitor_base'])){

$render.= __("First Visited From",'hitsteps-visitor-manager').": ".$data['visitor_base']['baseland']."";
}



}

}else if ($input['output_visitor_external_ref']){{

$render.= __("Most Recent Referral",'hitsteps-visitor-manager').": ".$data['visitor_base']['lastland']."";	
}
}



}
}

return $render;
}























function _hs_contact_form_query($input){
$render='';
$input['action']='contact_form_data_1';

//visitor data
if (!array_key_exists('user_ip',$input)) $input['user_ip']=_hitsteps_get_ip();
if (!array_key_exists('user_agent',$input)) $input['user_agent']=isset($_SERVER['HTTP_USER_AGENT'])?$_SERVER['HTTP_USER_AGENT']:'';

$timeout=18;$budget=0;
if (isset($input['query_timeout'])) {$timeout=$input['query_timeout'];unset($input['query_timeout']);}
if (isset($input['query_budget'])) {$budget=$input['query_budget'];unset($input['query_budget']);}
$data=hitsteps_public_query($input,$timeout,$budget);
$hs_option=get_hst_conf();
if ($hs_option['code']!=''){
if (!empty($data['error'])){
/* translators: 1: Hitsteps error number, 2: error message. */
$message=__('Hitsteps error #%1$s: %2$s','hitsteps-visitor-manager');
$render="<small><i>".hitsteps_wp_escape_text(sprintf($message,$data['error'],$data['msg']))."</i></small>";
}else{

$render.="<!-- ". hitsteps_wp_escape_text(__("Hitsteps: You can hide this column",'hitsteps-visitor-manager'))." --><div style='margin:15px;padding:5px;padding-bottom:0px;background: #23282D; border:1px solid #eee; font-family: Helvetica, arial, tahoma; font-size: 9pt;'><img src='" . WP_PLUGIN_URL.'/'.str_replace(basename( __FILE__),"",plugin_basename(__FILE__)). "logo.png' width='90' height='20' alt='".htmlspecialchars(hitsteps_wp_escape_text(__("Hitsteps Analytics",'hitsteps-visitor-manager')),ENT_QUOTES,'UTF-8')."' />";


if ($input['output_visitor_ip']){
if (isset($data['visitor_ip'])&&is_array($data['visitor_ip'])){
$devicetype=hitsteps_wp_escape_text(__("PC",'hitsteps-visitor-manager'));
if ($data['visitor_ip']['mobile']) $devicetype=hitsteps_wp_escape_text(__("Phone",'hitsteps-visitor-manager'));
if ($data['visitor_ip']['tablet']) $devicetype=hitsteps_wp_escape_text(__("Tablet",'hitsteps-visitor-manager'));

$render.="<div style='padding:10px;margin-bottom:5px;background: #efefef; '><img style='float: left; margin-right: 5px; margin-bottom:5px;border: #eee 1px solid;' src='http://www.hitsteps.net/responsive/flags/".rawurlencode(strtoupper($data['visitor_ip']['country'])).".png' width='74' height='50'>". hitsteps_wp_escape_text(__("Name",'hitsteps-visitor-manager')).": ".hitsteps_wp_escape_text($data['visitor_ip']['name'])."<br>". hitsteps_wp_escape_text(__("From",'hitsteps-visitor-manager')).": ".hitsteps_wp_escape_text($data['visitor_ip']['city']).", ".hitsteps_wp_escape_text($data['visitor_ip']['country_name'])."<br>". hitsteps_wp_escape_text(__("Org/ISP",'hitsteps-visitor-manager')).": ".hitsteps_wp_escape_text($data['visitor_ip']['org'])."<br>". hitsteps_wp_escape_text(__("Device",'hitsteps-visitor-manager')).": ".hitsteps_wp_escape_text($data['visitor_ip']['sw'])."x".hitsteps_wp_escape_text($data['visitor_ip']['sh'])." ".hitsteps_wp_escape_text($data['visitor_ip']['browser'])." ".hitsteps_wp_escape_text($data['visitor_ip']['browserv'])." - ".hitsteps_wp_escape_text($data['visitor_ip']['os'])." - ".$devicetype." ". hitsteps_wp_escape_text(__("IP",'hitsteps-visitor-manager')).": ".hitsteps_wp_escape_text($data['visitor_ip']['ip'])."</div>";

}
}



if ($input['output_visitor_base']){
if (isset($data['visitor_base'])&&is_array($data['visitor_base'])){

$render.="
<div style='padding:10px;margin-bottom:5px;background: #efefef; '>". hitsteps_wp_escape_text(__("First visited",'hitsteps-visitor-manager'))." ".hitsteps_wp_escape_text($data['visitor_base']['base'])." ". hitsteps_wp_escape_text(__("from",'hitsteps-visitor-manager'))." ". hitsteps_wp_escape_text($data['visitor_base']['baseref']) ." ". hitsteps_wp_escape_text(__("landed on",'hitsteps-visitor-manager'))." ".hitsteps_wp_escape_text($data['visitor_base']['baseland'])."</div>";
}
}



if ($input['output_visitor_path']){
if (isset($data['visitor_path'])&&is_array($data['visitor_path'])){

$totalview=$data['visitor_path']['hits'];
$more='';
if ($totalview>50){$totalview=hitsteps_wp_escape_text(__("more than 50",'hitsteps-visitor-manager'));
$more=hitsteps_wp_escape_text(__("more than",'hitsteps-visitor-manager')).' ';
}

$render.="<div style='padding:10px;margin-bottom:5px;background: #efefef; '>". hitsteps_wp_escape_text(__("Recent pageviews are",'hitsteps-visitor-manager'))." ".$totalview." ". hitsteps_wp_escape_text(__("pages, result in spending",'hitsteps-visitor-manager'))." ".$more.round($data['visitor_path']['avg']/60,0)." ". hitsteps_wp_escape_text(__("minutes",'hitsteps-visitor-manager')).":<br><br>";


if (is_array($data['visitor_path']['pages'])){

$count=20;

foreach ($data['visitor_path']['pages'] as $pg){
$count--;
if ($count>0){
$pg['refname']=$pg['ref'];
$pg['reflink']="href='".hitsteps_wp_escape_url($pg['ref'])."'";
	if ($pg['ref']==''){$pg['refname']=hitsteps_wp_escape_text(__("Direct",'hitsteps-visitor-manager'));$pg['reflink']='';}


	$render.="<div style='padding:5px; margin: 3px;margin-bottom:5px;background: #fff; line-height: 15pt;'>". hitsteps_wp_escape_text(__("To",'hitsteps-visitor-manager')).": <a style='text-decoration: none;color: #666;' href='".hitsteps_wp_escape_url($pg['url'])."'>".hitsteps_wp_escape_text($pg['name'])."</a> - ". hitsteps_wp_escape_text(__("visited",'hitsteps-visitor-manager'))." ".hitsteps_wp_escape_text($pg['short_date'])."<br><i style='text-decoration: none;color: #999;'>". hitsteps_wp_escape_text(__("From",'hitsteps-visitor-manager')).": <a style='text-decoration: none;color: #999;' ".$pg['reflink'].">".hitsteps_wp_escape_text($pg['refname'])."</a></i></div>";

}}

}

$render.="</div>";
}
}


if ($input['output_visitor_link']){
if (isset($data['visitor_link'])){

$render.="<a style='display:block; padding:10px; background: #23282D;color: #fff; text-decoration: none;' href='".hitsteps_wp_escape_url($data['visitor_link'])."'>". hitsteps_wp_escape_text(__("Know more about this visitor",'hitsteps-visitor-manager'))."</a>";
}
}


$render.="</div>";


}
}


return $render;
 }


if (!function_exists('_hitsteps_payload_normalize_ip')) {
	function _hitsteps_payload_normalize_ip($value)
	{
		$value=trim((string)$value);
		if ($value==='') return '';
		if (substr($value,0,1)==='[' && preg_match('/^\[([^\]]+)\](?::[0-9]+)?$/',$value,$match)) $value=$match[1];
		if (strpos($value,'%')!==false) $value=substr($value,0,strpos($value,'%'));
		$packed=@inet_pton($value);
		if ($packed===false) return '';
		if (strlen($packed)===16 && substr($packed,0,10)===str_repeat("\0",10) && substr($packed,10,2)==="\xff\xff") $packed=substr($packed,12,4);
		$normalized=@inet_ntop($packed);
		return $normalized===false ? '' : strtolower($normalized);
	}
}

if (!function_exists('_hitsteps_payload_ip_in_cidr')) {
	function _hitsteps_payload_ip_in_cidr($ip,$cidr)
	{
		$parts=explode('/',trim((string)$cidr),2);
		$ip_binary=@inet_pton(_hitsteps_payload_normalize_ip($ip));
		$network_binary=@inet_pton(_hitsteps_payload_normalize_ip($parts[0]));
		if ($ip_binary===false || $network_binary===false || strlen($ip_binary)!==strlen($network_binary)) return false;
		$max_bits=strlen($ip_binary)*8;
		if (isset($parts[1]) && !preg_match('/^[0-9]+$/D',$parts[1])) return false;
		$bits=isset($parts[1]) ? (int)$parts[1] : $max_bits;
		if ($bits<0 || $bits>$max_bits) return false;
		$whole_bytes=(int)floor($bits/8);
		$remaining_bits=$bits%8;
		if ($whole_bytes>0 && substr($ip_binary,0,$whole_bytes)!==substr($network_binary,0,$whole_bytes)) return false;
		if ($remaining_bits===0) return true;
		$mask=(0xff << (8-$remaining_bits)) & 0xff;
		return (ord($ip_binary[$whole_bytes]) & $mask)===(ord($network_binary[$whole_bytes]) & $mask);
	}
}

if (!function_exists('_hitsteps_payload_is_cloudflare_ip')) {
	function _hitsteps_payload_is_cloudflare_ip($ip)
	{
		$ranges=array(
			'173.245.48.0/20','103.21.244.0/22','103.22.200.0/22','103.31.4.0/22',
			'141.101.64.0/18','108.162.192.0/18','190.93.240.0/20','188.114.96.0/20',
			'197.234.240.0/22','198.41.128.0/17','162.158.0.0/15','104.16.0.0/13',
			'104.24.0.0/14','172.64.0.0/13','131.0.72.0/22','2400:cb00::/32',
			'2606:4700::/32','2803:f800::/32','2405:b500::/32','2405:8100::/32',
			'2a06:98c0::/29','2c0f:f248::/32'
		);
		foreach ($ranges as $range) if (_hitsteps_payload_ip_in_cidr($ip,$range)) return true;
		return false;
	}
}

if (!function_exists('_hitsteps_payload_ip_is_private')) {
	function _hitsteps_payload_ip_is_private($ip)
	{
		return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)===false;
	}
}

if (!function_exists('_hitsteps_payload_is_trusted_proxy_ip')) {
	function _hitsteps_payload_is_trusted_proxy_ip($ip)
	{
		$ip=_hitsteps_payload_normalize_ip($ip);
		if ($ip==='') return false;
		if (_hitsteps_payload_is_cloudflare_ip($ip) || _hitsteps_payload_ip_is_private($ip)) return true;
		$configured=defined('HITSTEPS_TRUSTED_PROXY_CIDRS') ? constant('HITSTEPS_TRUSTED_PROXY_CIDRS') : getenv('HITSTEPS_TRUSTED_PROXY_CIDRS');
		if ($configured===false) $configured='';
		foreach (preg_split('/\s*,\s*/',trim((string)$configured),-1,PREG_SPLIT_NO_EMPTY) as $cidr) {
			if (_hitsteps_payload_ip_in_cidr($ip,$cidr)) return true;
		}
		return false;
	}
}

if (!function_exists('_hitsteps_payload_header_ips')) {
	function _hitsteps_payload_header_ips($key)
	{
		$result=array();
		if (!isset($_SERVER[$key])) return $result;
		foreach (explode(',',(string)$_SERVER[$key]) as $value) {
			$value=_hitsteps_payload_normalize_ip(trim($value," \t\n\r\0\x0B\""));
			if ($value!=='') $result[]=$value;
		}
		return $result;
	}
}

if (!function_exists('_hitsteps_payload_has_cloudflare_hop')) {
	function _hitsteps_payload_has_cloudflare_hop()
	{
		$remote=isset($_SERVER['REMOTE_ADDR']) ? _hitsteps_payload_normalize_ip($_SERVER['REMOTE_ADDR']) : '';
		if ($remote==='') return false;
		$chain=_hitsteps_payload_header_ips('HTTP_X_FORWARDED_FOR');
		$chain[]=$remote;
		for ($index=count($chain)-1;$index>=0;$index--) {
			if (_hitsteps_payload_is_cloudflare_ip($chain[$index])) return true;
			if (_hitsteps_payload_is_trusted_proxy_ip($chain[$index])) continue;
			return false;
		}
		return false;
	}
}

if (!function_exists('_hitsteps_payload_forwarded_client_ip')) {
	function _hitsteps_payload_forwarded_client_ip()
	{
		$remote=isset($_SERVER['REMOTE_ADDR']) ? _hitsteps_payload_normalize_ip($_SERVER['REMOTE_ADDR']) : '';
		if ($remote==='' || !_hitsteps_payload_is_trusted_proxy_ip($remote)) return $remote;
		foreach (array('HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED','HTTP_FORWARDED_FOR','HTTP_CLIENT_IP') as $key) {
			$chain=_hitsteps_payload_header_ips($key);
			if (!$chain) continue;
			$chain[]=$remote;
			for ($index=count($chain)-1;$index>=0;$index--) {
				if (!_hitsteps_payload_is_trusted_proxy_ip($chain[$index])) return $chain[$index];
			}
			return $chain[0];
		}
		return $remote;
	}
}

if (!function_exists('_hitsteps_payload_storage_ip')) {
	function _hitsteps_payload_storage_ip($value)
	{
		$value=_hitsteps_payload_normalize_ip($value);
		$packed=@inet_pton($value);
		if ($packed===false) return '';
		if (strlen($packed)===4) return $value;
		$masked=@inet_ntop(substr($packed,0,6).str_repeat("\0",10));
		if ($masked===false) return '';
		$masked=strtolower($masked);
		if (strlen($masked)<=15) return $masked;
		if (strlen($masked)===16 && substr($masked,-2)==='::') return substr($masked,0,-1);
		return '';
	}
}

if (!function_exists('_hitsteps_payload_display_ip')) {
	function _hitsteps_payload_display_ip($value)
	{
		$value=trim((string)$value);
		if (preg_match('/^[0-9a-f]{1,4}(?::[0-9a-f]{1,4}){2}:$/i',$value)) $value.=':';
		$normalized=_hitsteps_payload_normalize_ip($value);
		return $normalized!=='' ? $normalized : $value;
	}
}

	 function _hitsteps_get_ip()
	    {
				if (_hitsteps_payload_has_cloudflare_hop()) {
					foreach (array('HTTP_CF_CONNECTING_IP','HTTP_CF_CONNECTING_IPV6') as $key) {
						$candidates=_hitsteps_payload_header_ips($key);
						if (!$candidates) continue;
						$candidate=$candidates[0];
						if ($key==='HTTP_CF_CONNECTING_IPV6' && strlen(inet_pton($candidate))!==16) continue;
						return _hitsteps_payload_storage_ip($candidate);
					}
				}
				return _hitsteps_payload_storage_ip(_hitsteps_payload_forwarded_client_ip());
		}

?>
