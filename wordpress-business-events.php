<?php

if (!defined('ABSPATH')) {
    exit;
}


/*
 * Privacy-safe WordPress business events.
 *
 * WordPress hooks run on the request that handles a login, registration,
 * comment, password, or supported form flow. That request commonly redirects
 * (or is an AJAX request) before the Hitsteps browser tracker can run, so
 * events are kept in a short-lived, bounded first-party cookie and drained on
 * the next tracked page. The browser then sends them through the normal
 * trackAction contract, which supplies the visitor UID and remains
 * authoritative for consent, feature gates, rate limits, dimensions, and
 * retention.
 */

if (!function_exists('hitsteps_wordpress_business_event_json')) {
function hitsteps_wordpress_business_event_json($value)
{
	$flags=0;
	foreach (array('JSON_HEX_TAG','JSON_HEX_AMP','JSON_HEX_APOS','JSON_HEX_QUOT','JSON_UNESCAPED_SLASHES','JSON_UNESCAPED_UNICODE') as $constant) {
		if (defined($constant)) $flags|=constant($constant);
	}
	if (function_exists('wp_json_encode')) return wp_json_encode($value,$flags);
	return json_encode($value,$flags);
}
}

if (!function_exists('hitsteps_wordpress_business_event_cookie_name')) {
function hitsteps_wordpress_business_event_cookie_name()
{
	$site='';
	if (function_exists('get_option')) $site=(string)get_option('siteurl');
	return '_hs_wp_events_'.substr(md5($site),0,16);
}
}

if (!function_exists('hitsteps_wordpress_business_event_request_allowed')) {
function hitsteps_wordpress_business_event_request_allowed()
{
	if (defined('WP_CLI') && WP_CLI) return false;
	if (defined('DOING_CRON') && DOING_CRON) return false;
	if (function_exists('wp_doing_cron') && wp_doing_cron()) return false;
	if (function_exists('is_admin') && is_admin() && !(defined('DOING_AJAX') && DOING_AJAX) && !(defined('REST_REQUEST') && REST_REQUEST)) return false;
	/* Match the plugin's administrator ignore setting. Otherwise an ignored
	 * administrator login could sit in the redirect cookie and be attributed
	 * much later if that browser becomes a normal visitor. */
	if (function_exists('get_hst_conf') && function_exists('current_user_can') && current_user_can('manage_options')) {
		$option=get_hst_conf();
		if (is_array($option) && !empty($option['iga'])) return false;
	}
	return true;
}
}

if (!function_exists('hitsteps_wordpress_business_event_scalar')) {
function hitsteps_wordpress_business_event_scalar($value, $limit)
{
	if (!is_scalar($value)) return '';
	$value=trim((string)$value);
	if ($value==='' || strlen($value)>$limit || preg_match('/[\x00-\x1F\x7F]/',$value)) return '';
	return $value;
}
}

if (!function_exists('hitsteps_wordpress_business_event_normalize')) {
function hitsteps_wordpress_business_event_normalize($key, $value='')
{
	$key=hitsteps_wordpress_business_event_scalar($key,64);
	$value=hitsteps_wordpress_business_event_scalar($value,255);
	if ($key==='' || !preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D',$key)) return false;
	if (stripos($key,'hitsteps.')===0) return false;
	/* Do not let the convenience PHP bridge become an identity or content
	 * transport. Site-specific Actions may still use the regular JavaScript
	 * API when they deliberately need richer, consented context. */
	if ($value!=='' && preg_match('/(?:https?:\/\/|www\.|mailto:|tel:|\S+@\S+)/i',$value)) return false;
	return array('k'=>$key,'v'=>$value);
}
}

if (!function_exists('hitsteps_wordpress_business_event_cookie_options')) {
function hitsteps_wordpress_business_event_cookie_options()
{
	$path=defined('COOKIEPATH') && COOKIEPATH!==''?COOKIEPATH:'/';
	$domain=defined('COOKIE_DOMAIN')?(string)COOKIE_DOMAIN:'';
	$secure=function_exists('is_ssl')?is_ssl():(!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off');
	return array($path,$domain,(bool)$secure);
}
}

if (!function_exists('hitsteps_wordpress_business_event_read_queue')) {
function hitsteps_wordpress_business_event_read_queue()
{
	$name=hitsteps_wordpress_business_event_cookie_name();
	$raw=isset($_COOKIE[$name])&&!is_array($_COOKIE[$name])?rawurldecode((string)$_COOKIE[$name]):'';
	$decoded=$raw!==''?json_decode($raw,true):array();
	if (!is_array($decoded)) $decoded=array();
	$now=time();
	$queue=array();
	foreach ($decoded as $event) {
		if (!is_array($event)) continue;
		$normalized=hitsteps_wordpress_business_event_normalize(isset($event['k'])?$event['k']:'',isset($event['v'])?$event['v']:'');
		$created=isset($event['t'])&&!is_array($event['t'])?(int)$event['t']:0;
		if ($normalized===false || $created<=0 || $created>$now+60 || $created<$now-300) continue;
		$normalized['t']=$created;
		$queue[]=$normalized;
		if (count($queue)>=8) break;
	}
	return $queue;
}
}

if (!function_exists('hitsteps_wordpress_business_event_set_cookie')) {
function hitsteps_wordpress_business_event_set_cookie($value, $expires)
{
	if (headers_sent()) return false;
	$options=hitsteps_wordpress_business_event_cookie_options();
	return setcookie(hitsteps_wordpress_business_event_cookie_name(),$value,(int)$expires,$options[0],$options[1],$options[2],false);
}
}

if (!function_exists('hitsteps_wordpress_track_business_event')) {
function hitsteps_wordpress_track_business_event($key, $value='')
{
	if (!hitsteps_wordpress_business_event_request_allowed()) return false;
	$normalized=hitsteps_wordpress_business_event_normalize($key,$value);
	if ($normalized===false) return false;
	$queue=hitsteps_wordpress_business_event_read_queue();
	$now=time();
	$normalized['t']=$now;
	$queue[]=$normalized;
	$queue=array_slice($queue,-8);
	$encoded=hitsteps_wordpress_business_event_json($queue);
	if (!is_string($encoded) || $encoded==='') return false;
	$encoded=rawurlencode($encoded);
	while (strlen($encoded)>1800 && count($queue)>1) {
		array_shift($queue);
		$encoded=rawurlencode(hitsteps_wordpress_business_event_json($queue));
	}
	if (strlen($encoded)>1800) return false;
	$GLOBALS['hitsteps_wordpress_business_event_queue']=$queue;
	$_COOKIE[hitsteps_wordpress_business_event_cookie_name()]=$encoded;
	return hitsteps_wordpress_business_event_set_cookie($encoded,$now+300);
}
}

if (!function_exists('hitsteps_wordpress_business_form_event')) {
function hitsteps_wordpress_business_form_event($provider, $form_id='')
{
	$providers=array('elementor','wpforms','formidable','custom');
	$provider=hitsteps_wordpress_business_event_scalar($provider,32);
	if (!in_array(strtolower($provider),$providers,true)) return false;
	$provider=strtolower($provider);
	$form_id=hitsteps_wordpress_business_event_scalar($form_id,32);
	if ($form_id!=='' && !preg_match('/^[0-9]+$/D',$form_id)) $form_id='';
	$value=$provider.($form_id!==''?':'.$form_id:'');
	return hitsteps_wordpress_track_business_event('wp_form_submission',$value);
}
}

if (!function_exists('hitsteps_wordpress_business_event_take_queue')) {
function hitsteps_wordpress_business_event_take_queue()
{
	static $taken=false;
	if ($taken) return array();
	$taken=true;
	$queue=(isset($GLOBALS['hitsteps_wordpress_business_event_queue']) && is_array($GLOBALS['hitsteps_wordpress_business_event_queue']))
		?$GLOBALS['hitsteps_wordpress_business_event_queue']
		:hitsteps_wordpress_business_event_read_queue();
	$result=array();
	foreach ($queue as $event) {
		$normalized=hitsteps_wordpress_business_event_normalize(isset($event['k'])?$event['k']:'',isset($event['v'])?$event['v']:'');
		if ($normalized===false) continue;
		$result[]=$normalized;
		if (count($result)>=8) break;
	}
	return $result;
}
}

if (!function_exists('hitsteps_wordpress_business_event_script')) {
function hitsteps_wordpress_business_event_script($queue)
{
	/* Always drain the first-party cookie in the browser. Never inline a
	 * visitor-specific queue here: full-page caches may retain this markup and
	 * otherwise expose or misattribute the event to a later visitor. The
	 * argument is retained for the entry-point API and future compatibility. */
	$json='[]';
	$name=hitsteps_wordpress_business_event_json(hitsteps_wordpress_business_event_cookie_name());
	$options=hitsteps_wordpress_business_event_cookie_options();
	$path=hitsteps_wordpress_business_event_json($options[0]);
	if (!is_string($json) || $json==='') $json='[]';
	if (!is_string($name) || $name==='') $name='"_hs_wp_events"';
	if (!is_string($path) || $path==='') $path='"/"';
	return '<script>(function(){var hsWpBusinessEvents='.$json.';var hsWpCookieName='.$name.';var hsWpCookiePath='.$path.';function hsWpReadCookie(){var raw="",parts=(document.cookie||"").split(";");for(var i=0;i<parts.length;i++){var part=parts[i].replace(/^\\s+/,"");if(part.indexOf(hsWpCookieName+"=")===0){raw=part.substr(hsWpCookieName.length+1);break;}}if(!raw)return [];try{var decoded=JSON.parse(decodeURIComponent(raw)),now=Math.floor(new Date().getTime()/1000),out=[];if(!Array.isArray(decoded))return [];for(var i=0;i<decoded.length&&out.length<8;i++){var item=decoded[i];if(!item||typeof item.k!=="string"||typeof item.v!=="string"||typeof item.t!=="number")continue;if(!/^[A-Za-z][A-Za-z0-9_.-]*$/.test(item.k)||item.k.toLowerCase().indexOf("hitsteps.")===0||item.k.length>64||item.v.length>255||/^[\\s\\S]*[\\u0000-\\u001f\\u007f][\\s\\S]*$/.test(item.k+item.v)||/(?:https?:\\/\\/|www\\.|mailto:|tel:|\\S+@\\S+)/i.test(item.v)||item.t>now+60||item.t<now-300)continue;out.push({k:item.k,v:item.v});}return out;}catch(ignore){return [];}}function hsWpCustomFormSubmit(event){var form=event&&event.target;if(!form||!form.getAttribute||!form.getAttribute("data-hitsteps-business-form"))return;var hs=window.hitsteps;if(hs&&typeof hs.trackAction===\'function\'){try{hs.trackAction("wp_form_submission","custom");}catch(ignore){}}}if(document.addEventListener)document.addEventListener("submit",hsWpCustomFormSubmit,true);if(!hsWpBusinessEvents.length)hsWpBusinessEvents=hsWpReadCookie();var hsWpAttempts=0;function hsWpDrain(){if(!hsWpBusinessEvents.length)hsWpBusinessEvents=hsWpReadCookie();if(!hsWpBusinessEvents.length){if(hsWpAttempts++<200)setTimeout(hsWpDrain,50);return;}var hs=window.hitsteps;if(hs&&typeof hs.trackAction===\'function\'){for(var i=0;i<hsWpBusinessEvents.length;i++){try{hs.trackAction(hsWpBusinessEvents[i].k,hsWpBusinessEvents[i].v);}catch(ignore){}}document.cookie=hsWpCookieName+"=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path="+hsWpCookiePath;hsWpBusinessEvents=[];return;}if(hsWpAttempts++<200)setTimeout(hsWpDrain,50);}setTimeout(hsWpDrain,0);})();</script>';
}
}

if (!function_exists('hitsteps_wordpress_business_event_login')) {
function hitsteps_wordpress_business_event_login($user_login, $user=null)
{
	/* WordPress 2.7 supplies only the successful login name. */
	if (is_object($user) || (is_string($user_login) && $user_login!=='')) hitsteps_wordpress_track_business_event('wp_login','success');
}
}

if (!function_exists('hitsteps_wordpress_business_event_registration')) {
function hitsteps_wordpress_business_event_registration($user_id, $userdata=array())
{
	hitsteps_wordpress_track_business_event('wp_registration','success');
}
}

if (!function_exists('hitsteps_wordpress_business_event_logout')) {
function hitsteps_wordpress_business_event_logout($user_id=0)
{
	hitsteps_wordpress_track_business_event('wp_logout','success');
}
}

if (!function_exists('hitsteps_wordpress_business_event_comment')) {
function hitsteps_wordpress_business_event_comment($comment_id, $comment_approved=0, $commentdata=array())
{
	if ((string)$comment_approved==='1' || strtolower((string)$comment_approved)==='approved') $status='approved';
	elseif (strtolower((string)$comment_approved)==='spam') $status='spam';
	elseif (strtolower((string)$comment_approved)==='trash') $status='trash';
	else $status='pending';
	hitsteps_wordpress_track_business_event('wp_comment',$status);
}
}

if (!function_exists('hitsteps_wordpress_business_event_lost_password')) {
function hitsteps_wordpress_business_event_lost_password($errors=null, $user_data=null)
{
	if (is_object($errors) && method_exists($errors,'has_errors') && $errors->has_errors()) return;
	hitsteps_wordpress_track_business_event('wp_password_reset','requested');
}
}

if (!function_exists('hitsteps_wordpress_business_event_password_reset')) {
function hitsteps_wordpress_business_event_password_reset($user)
{
	if (is_object($user)) hitsteps_wordpress_track_business_event('wp_password_reset','completed');
}
}

if (!function_exists('hitsteps_wordpress_business_event_elementor')) {
function hitsteps_wordpress_business_event_elementor($record, $ajax_handler=null)
{
	if (!is_object($record)) return;
	$form_id='';
	if (method_exists($record,'get_form_settings')) {
		$settings=$record->get_form_settings();
		if (is_array($settings)) {
			foreach (array('form_id','id') as $field) {
				if (isset($settings[$field]) && is_scalar($settings[$field]) && preg_match('/^[0-9]+$/D',trim((string)$settings[$field]))) {
					$form_id=trim((string)$settings[$field]); break;
				}
			}
		}
	}
	hitsteps_wordpress_business_form_event('elementor',$form_id);
}
}

if (!function_exists('hitsteps_wordpress_business_event_wpforms')) {
function hitsteps_wordpress_business_event_wpforms($fields, $entry, $form_data, $entry_id)
{
	$form_id='';
	if (is_array($form_data) && isset($form_data['id']) && is_scalar($form_data['id']) && preg_match('/^[0-9]+$/D',trim((string)$form_data['id']))) $form_id=trim((string)$form_data['id']);
	hitsteps_wordpress_business_form_event('wpforms',$form_id);
}
}

if (!function_exists('hitsteps_wordpress_business_event_formidable')) {
function hitsteps_wordpress_business_event_formidable($entry_id, $form_id)
{
	$form_id=is_scalar($form_id)&&preg_match('/^[0-9]+$/D',trim((string)$form_id))?trim((string)$form_id):'';
	hitsteps_wordpress_business_form_event('formidable',$form_id);
}
}

add_action('wp_login','hitsteps_wordpress_business_event_login',20,2);
add_action('user_register','hitsteps_wordpress_business_event_registration',20,2);
add_action('wp_logout','hitsteps_wordpress_business_event_logout',20,1);
add_action('comment_post','hitsteps_wordpress_business_event_comment',20,3);
add_action('lostpassword_post','hitsteps_wordpress_business_event_lost_password',20,2);
add_action('password_reset','hitsteps_wordpress_business_event_password_reset',20,2);
add_action('elementor_pro/forms/new_record','hitsteps_wordpress_business_event_elementor',20,2);
add_action('wpforms_process_complete','hitsteps_wordpress_business_event_wpforms',20,4);
add_action('frm_after_create_entry','hitsteps_wordpress_business_event_formidable',20,2);

?>
