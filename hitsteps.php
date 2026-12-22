<?php
/*
Plugin Name: Hitsteps Web Analytics
Plugin URI: https://www.hitsteps.com/
Description: Real-time visitor analytics and tracking for WordPress with visitor journeys, heatmaps, live chat, WooCommerce context, and uptime alerts.
Author: Hitsteps
Version: 6.0.8
Requires at least: 2.7
Requires PHP: 5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Author URI: https://www.hitsteps.com/
Text Domain: hitsteps-visitor-manager
Domain Path: /languages
*/ 

if (!defined('ABSPATH')) {
	exit;
}


// The compatibility escapers apply the same output-context filtering on older WordPress releases.
// phpcs:set WordPress.Security.EscapeOutput customEscapingFunctions[] hitsteps_wp_escape_attr,hitsteps_wp_escape_text,hitsteps_wp_escape_url,hitsteps_wp_javascript_string,hitsteps_wp_safe_post,hitsteps_commerce_woo_browser_inline_json,hitsteps_wordpress_dimensions_json
require_once dirname(__FILE__) . '/wordpress-compat.php';

require_once dirname(__FILE__).'/welcome-demo.php';

add_action('admin_menu', 'hst_admin_menu');
add_action('wp_footer', 'hitsteps');
add_action('wp_head', 'hitsteps');

function hitsteps_load_plugin_textdomain() {
	$domain = 'hitsteps-visitor-manager';
	$locale = apply_filters( 'plugin_locale', get_locale(), $domain );
	if ( $loaded = load_textdomain( $domain, trailingslashit( WP_LANG_DIR ) . 'plugins/' . $domain . '-' . $locale . '.mo' ) ) {
		return $loaded;
	} else {
		load_plugin_textdomain( $domain, FALSE, basename( dirname( __FILE__ ) ) . '/languages/' );
	}
}
add_action( 'plugins_loaded', 'hitsteps_load_plugin_textdomain' );  

function hitsteps(){
global $_SERVER,$_COOKIE,$hitsteps_tracker;

$option=get_hst_conf();

if (!isset($option['code'])) $option['code']='';

$option['code']=str_replace("\r",'',str_replace("\n",'',str_replace(" ","",trim(($option['code'])))));

if ( $option['code']!=''){
if ( !strpos(strtolower($option['code']),"hitsteps") ){

	if( round($option['iga'])==1 && current_user_can("manage_options") ) {

		echo "\n<!-- ".hitsteps_wp_escape_text(__("Hitsteps tracking code not shown because you're an administrator and you've configured the Hitsteps plugin to ignore administrator visits.", 'hitsteps-visitor-manager'))." -->\n";

		return;

	}

$htmlpar='';
$purl='https://www.';
$htssl='';
  if (isset($_SERVER["HTTPS"])){
      if ($_SERVER["HTTPS"]=='on'){
        $purl='https://';
        $htssl=" - SSL";
      }
  }
  if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"])){
  if ($_SERVER["HTTP_X_FORWARDED_PROTO"]=='https'){
        $purl='https://';
        $htssl=" - SSL";
  }
  }

?><!-- SNIPPET CODE<?php echo hitsteps_wp_escape_text($htssl); ?> v6.0.8 - DO NOT CHANGE --><?php


if (is_search()){


if (!isset($hitsteps_tracker)||round($hitsteps_tracker)==0){

?><script>MySearch=<?php echo hitsteps_wp_javascript_string(get_search_query()); ?>;</script><?php

}



$htmlpar.='&MySearch='.urlencode(addslashes(get_search_query()));
} ?><?php
	if( $option['tkn']!=2 ) {
?><?php if (!isset($hitsteps_tracker)){ ?>

	<script type='text/javascript'>
	function hitsteps_gc( name ) { if (document.cookie){ var hs_cookie_split = document.cookie.split(';'); if (hs_cookie_split){ for( var i in hs_cookie_split ) { if (typeof hs_cookie_split[i] == "undefined" || typeof hs_cookie_split[i] == "function"){}else{ if( hs_cookie_split[i].indexOf( name+'=' ) != -1 ) return decodeURIComponent( hs_cookie_split[i].split('=')[1] ); }}}} return '';}
<?php
if (!function_exists('wp_get_current_user'))
global $current_user; 



//visitor name
if (isset($_COOKIE['comment_author_'.md5( get_option("siteurl"))])){
$ipname=$_COOKIE['comment_author_'.md5( get_option("siteurl"))]; 
}else{
$ipname='';
}




if ($ipname=='') {

if (!function_exists('wp_get_current_user'))
@get_currentuserinfo(); 

if (function_exists('wp_get_current_user'))
$current_user=wp_get_current_user();

if (isset($current_user->first_name) && isset($current_user->last_name) && $current_user->first_name && $current_user->last_name){
	@$ipname=$current_user->first_name. ' '. $current_user->last_name;
}

if ($ipname=='') {
@$ipname=$current_user->user_login;
}
}



//visitor aliasing

if (isset($_COOKIE['comment_author_email_'.md5( get_option("siteurl"))])){
$ipemail=$_COOKIE['comment_author_email_'.md5( get_option("siteurl"))]; 
}else{
$ipemail='';
}

if ($ipemail=='') {
if (!function_exists('wp_get_current_user'))
@get_currentuserinfo(); 
if (function_exists('wp_get_current_user'))
$current_user=wp_get_current_user();
@$ipemail=$current_user->user_email;
}

if ($option['focus']==2){

	if ($ipemail!=''){
	$htmlpar.='&amp;ipname='.urlencode(addslashes($ipemail));
	$ipname=$ipemail;
	}

}else{

	if ($ipname!=''){
	$htmlpar.='&amp;ipname='.urlencode(addslashes($ipname));
	}

}


if ($ipemail!=''){
$htmlpar.='&amp;uniqueid='.urlencode(addslashes($ipemail));
}

?>

		_hs_uniqueid=<?php echo hitsteps_wp_javascript_string($ipemail); ?>;
		ipname=<?php echo hitsteps_wp_javascript_string($ipname); ?>;

		ipnames=hitsteps_gc( 'comment_author_<?php echo rawurlencode(md5(get_option("siteurl"))); ?>' );
		ipemails=hitsteps_gc( 'comment_author_email_<?php echo rawurlencode(md5(get_option("siteurl"))); ?>' );
		if (ipnames!=''&&ipname=='') ipname=ipnames;
		if (ipemails!=''&&_hs_uniqueid=='') _hs_uniqueid=ipemails;

  	</script><?php } ?>

<?php



	

	}

	
if (isset($_SERVER["HTTP_REFERER"])){
$htmlpar.='&amp;ref='.urlencode(addslashes($_SERVER["HTTP_REFERER"]));
}
$htmlpar.='&amp;title='.urlencode(addslashes(wp_title('',false)));





$keyword=array();
$keyword[]='real time web analytics';
$keyword[]='realtime web analytics';
$keyword[]='blog statistics';
$keyword[]='blog tracking';
$keyword[]='Realtime website statistics';
$keyword[]='Realtime blog statistics';
$keyword[]='website visitor tracking';
$keyword[]='visitor activity tracker';
$keyword[]='visitor activity monitoring';
$keyword[]='visitor activity monitor';
$keyword[]='user activity tracking';
$keyword[]='website tracking';
$keyword[]='website analytics';
$keyword[]='blog analytics';
$keyword[]='visitor analytics';
$keyword[]='web stats';
$keyword[]='web analytics';
$keyword[]='real time web stats';
$keyword[]='real time web analytics';
$keyword[]='track web visitors';
$keyword[]='website visitor tracker';
$keyword[]='wordpress analytics';
$keyword[]='woocommerce analytics';
$keyword[]='web statistics';
$keyword[]='joomla analytics';
$keyword[]='wordpress blog analytics';
$keyword[]='how track web site visitors';
$keyword[]='analytics';
$keyword[]='website traffic analytics';
$keyword[]='website traffic tracker';

$kwid=wp_rand(0,count($keyword)-1);

$business_event_script='';
if (round(isset($hitsteps_tracker)?$hitsteps_tracker:0)==0 && function_exists('hitsteps_wordpress_business_event_take_queue') && function_exists('hitsteps_wordpress_business_event_script')) {
	$business_event_script=hitsteps_wordpress_business_event_script(hitsteps_wordpress_business_event_take_queue());
}


?><?php if (round($hitsteps_tracker==0)){



?>

<script>
(function(){
var hstwp=<?php echo hitsteps_wordpress_dimensions_json(); ?>;
if (!window._hs_dimensions || typeof window._hs_dimensions !== 'object' || Object.prototype.toString.call(window._hs_dimensions) !== '[object Object]') window._hs_dimensions={};
for (var hstwk in hstwp) {
if (Object.prototype.hasOwnProperty.call(hstwp,hstwk) && !Object.prototype.hasOwnProperty.call(window._hs_dimensions,hstwk)) window._hs_dimensions[hstwk]=hstwp[hstwk];
}
var hstc=document.createElement('script');
var hstcs='www.';
hstc.src='https://hitsteps.dev/code?code=<?php echo rawurlencode(substr($option['code'],0,32)); ?>';
hstc.async=true;hstc.defer=true;
var htssc = document.getElementsByTagName('script')[0];
htssc.parentNode.insertBefore(hstc, htssc);
})();

<?php if (round($option['allowchat'])==2){ ?>var nochat=1; var _hs_heatmap_allowed=0;<?php }else{ ?>var nochat=0;<?php } ?>

</script>
<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The fixed script uses HEX-escaped JSON and contains no visitor-specific inline data.
    echo $business_event_script; ?>
<?php }else{ ?>

<noscript><img src="https://hitsteps.dev/code?mode=img&amp;code=<?php echo rawurlencode(substr($option['code'],0,32)); ?><?php echo hitsteps_wp_escape_attr($htmlpar); ?>" alt="" border='0' width='1' height='1' /></noscript>

<?php } ?>

<!-- Hitsteps TRACKING CODE<?php echo hitsteps_wp_escape_text($htssl); ?><?php if (round($hitsteps_tracker==0)){ ?> - Header Code<?php }else{ ?> - Footer Code<?php } ?> - DO NOT CHANGE --><?php 


$hitsteps_tracker=1;


}
}
}



function hst_xss_strip($data)
{
    // Fix &entity\n;
    $data = str_ireplace(array('OnPointerEnter','onfocus','autofocus','onPageShow','<!--','-->','&amp;','&lt;','&gt;','onload','onclick','ondblclick','onkey','onmouse','onchange','onscroll','onblur','onerror','.addEventList'), array('OPointerEnter','ofocus','autofcus','oPageShow','&lt;!--','--&gt;','&amp;amp;','&amp;lt;','&amp;gt;','oload','oclick','odblclick','okey','omouse','ochange','oscroll','oblur','oerror','.adEvenList'), $data);
    $data = str_ireplace(array('<applet', '<img', '<base','<bgsound','<blink','<embed','<svg','<frame','<iframe','<frameset','<layer','<ilayer','<link','<meta','<object','<script','<style','<title','<xml'), '', $data);
    $data = preg_replace('/(&#*\w+)[\x00-\x20]+;/u', '$1;', $data);
    $data = preg_replace('/(&#x*[0-9A-F]+);*/iu', '$1;', $data);
    $data = html_entity_decode($data, ENT_COMPAT, 'UTF-8');

    // Remove any attribute starting with "on" or xmlns
    $data = preg_replace('#(<[^>]+?[\x00-\x20"\'])(?:on|xmlns)[^>]*+>#iu', '$1>', $data);

    // Remove javascript: and vbscript: protocols
    $data = preg_replace('#([a-z]*)[\x00-\x20]*=[\x00-\x20]*([`\'"]*)[\x00-\x20]*j[\x00-\x20]*a[\x00-\x20]*v[\x00-\x20]*a[\x00-\x20]*s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:#iu', '$1=$2nojavascript...', $data);
    $data = preg_replace('#([a-z]*)[\x00-\x20]*=([\'"]*)[\x00-\x20]*v[\x00-\x20]*b[\x00-\x20]*s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:#iu', '$1=$2novbscript...', $data);
    $data = preg_replace('#([a-z]*)[\x00-\x20]*=([\'"]*)[\x00-\x20]*-moz-binding[\x00-\x20]*:#u', '$1=$2nomozbinding...', $data);

    // Only works in IE: <span style="width: expression(alert('Ping!'));"></span>
    $data = preg_replace('#(<[^>]+?)style[\x00-\x20]*=[\x00-\x20]*[`\'"]*.*?expression[\x00-\x20]*\([^>]*+>#i', '$1>', $data);
    $data = preg_replace('#(<[^>]+?)style[\x00-\x20]*=[\x00-\x20]*[`\'"]*.*?behaviour[\x00-\x20]*\([^>]*+>#i', '$1>', $data);
    $data = preg_replace('#(<[^>]+?)style[\x00-\x20]*=[\x00-\x20]*[`\'"]*.*?s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:*[^>]*+>#iu', '$1>', $data);

    // Remove namespaced elements (we do not need them)
    $data = preg_replace('#</*\w+:\w[^>]*+>#i', '', $data);

    do {
        // Remove really unwanted tags
        $old_data = $data;
        $data = preg_replace('#</*(?:applet|b(?:ase|gsound|link)|embed|svg|frame(?:set)?|i(?:frame|layer)|l(?:ayer|ink)|meta|object|s(?:cript|tyle)|title|xml)[^>]*+>#i', '', urldecode($data));
    } while ($old_data !== $data);

    // we are done...
    return $data;
}





if (!function_exists("hst_clean_cache")){
function hst_clean_cache(){



	if(function_exists('wp_cache_clean_cache')){
	//to avoid a nasty bug!
	if(function_exists('wp_cache_debug')){
	global $file_prefix;
	@wp_cache_clean_cache($file_prefix);
	}
	}
	
	if (defined('W3TC')) {
	
	if(function_exists('w3tc_flush_all')){
	w3tc_flush_all();
	do_action('w3tc_flush_all');
	}
	
	if (function_exists('w3tc_pgcache_flush')) {
	w3tc_pgcache_flush();
	do_action('w3tc_pgcache_flush');
	}
	
	}

	if (defined('BREEZE_VERSION')) {
		try{
			$admin->breeze_clear_all_cache();
		}catch(Error $e){}
		do_action('breeze_clear_all_cache');
	}

	if (defined('WPHB_VERSION')){
		do_action('wp_ajax_wphb_front_clear_cache');
		do_action('wp_ajax_wphb_global_clear_cache');
		do_action('wp_ajax_wphb_preload_cache');
		do_action('wp_ajax_wphb_cloudflare_purge_cache');
	}

	if (defined('LSCWP_DIR')){
		do_action('litespeed_cache_api_purge');
	}

	if (defined('WPFC_MAIN_PATH')){
		do_action('wpfc_clear_all_cache');
	}


	if (function_exists('wpo_cache_flush')) {
		wpo_cache_flush();
	}

	if (class_exists('autoptimizeCache')){
		try{
			autoptimizeCache::clearall();
		}catch(Error $e){}
	}
	
	//Trigger following actions, as cache purges are all binded to this actions
	do_action('automatic_updates_complete');
	do_action('elementor/maintenance_mode/mode_changed');
	


}
}


if (!function_exists("get_hst_conf")){
function get_hst_conf(){

$option=get_option('hst_setting');

if (!is_array($option)) $option=array();

//remove PHP Notices
if (!isset($option['code'])) $option['code']='';
if (!isset($option['wgd'])) $option['wgd']=1;
if (!isset($option['wgl'])) $option['wgl']=2;
if (!isset($option['tkn'])) $option['tkn']=1;
if (!isset($option['focus'])) $option['focus']=1;
if (!isset($option['iga'])) $option['iga']=0;
if (!isset($option['igac'])) $option['igac']=0;
if (!isset($option['woo'])) $option['woo']=1;
if (!isset($option['jetpack'])) $option['jetpack']=1;
if (!isset($option['allowchat'])) $option['allowchat']=1;
if (!isset($option['stats'])) $option['stats']=2;
if (!isset($option['stats'])) $option['stats']=2;
if (!isset($option['wpmap'])) $option['wpmap']=2;
if (!isset($option['wpdash'])) $option['wpdash']=2;

//define pre-defined values.
if (round($option['wgd'])==0) $option['wgd']=1;
if (round($option['wgl'])==0) $option['wgl']=2;
if (round($option['tkn'])==0) $option['tkn']=1;
if (round($option['focus'])==0) $option['focus']=1;
if (round($option['iga'])==0) $option['iga']=0;
if (round($option['igac'])==0) $option['igac']=0;
if (round($option['woo'])==0) $option['woo']=1;
if (round($option['jetpack'])==0) $option['jetpack']=1;
if (round($option['allowchat'])==0) $option['allowchat']=1;
if (!isset($option['stats'])) $option['stats']=2;
if (round($option['stats'])==0) $option['stats']=2;
if (round($option['wpmap'])==0) $option['wpmap']=2;
if (round($option['wpdash'])==0) $option['wpdash']=2;

$option['list_pageviews_graph'] = isset($option['list_pageviews_graph']) && $option['list_pageviews_graph'] == 2 ? 2 : 1;
// Older installs used the dashboard summary setting to control the admin-bar graph.
$admin_bar_pageviews_graph = isset($option['admin_bar_pageviews_graph']) ? $option['admin_bar_pageviews_graph'] : $option['wgd'];
$option['admin_bar_pageviews_graph'] = $admin_bar_pageviews_graph == 2 ? 2 : 1;

return $option;

}
}

if (!function_exists("hitsteps_normalize_api_code")){
function hitsteps_normalize_api_code($code) {
	if (!is_scalar($code)) {
		return '';
	}

	$code=strtolower(str_replace("\r",'',str_replace("\n",'',str_replace(" ","",trim((string) $code)))));
	if (!preg_match('/\A[0-9a-f]{32}(?:[0-9a-f]{5})?\z/iD',$code)) {
		return '';
	}

	return $code;
}
}

if (!function_exists("set_hst_conf")){
function set_hst_conf($conf){update_option('hst_setting',$conf);}
}


if (!function_exists("hitsteps_admin_settings_assets")){
function hitsteps_admin_settings_assets(){
	$asset_url=WP_PLUGIN_URL.'/'.str_replace(basename(__FILE__),"",plugin_basename(__FILE__));
	// A new site can become pending after current_screen has already run.
	if (function_exists('hitsteps_trial_banner_assets')) hitsteps_trial_banner_assets();
	wp_enqueue_style('hitsteps-admin-settings',$asset_url.'admin-settings.css',array(),'6.0.8');
	wp_enqueue_script('hitsteps-admin-settings',$asset_url.'admin-settings.js',array(),'6.0.8');
}
}



if (!function_exists("hst_admin_menu")){
function hst_admin_menu(){

$x = WP_PLUGIN_URL.'/'.str_replace(basename( __FILE__),"",plugin_basename(__FILE__));

	$hitsteps_page_hook=add_options_page(__("Hitsteps Options",'hitsteps-visitor-manager'), __("Hitsteps",'hitsteps-visitor-manager'), 'manage_options', __FILE__, 'hst_optionpage');
	if ($hitsteps_page_hook) {
		add_action('admin_print_styles-'.$hitsteps_page_hook,'hitsteps_admin_settings_assets');
	}

}
}



// Administrator own-visit exclusion (igac) lives in wordpress-own-visit.php:
// it writes the first-party blockip cookie on this site's own domain.

	if (!function_exists("hitsteps_admin_top_graph")){
		function hitsteps_admin_top_graph() {	
		add_action( 'admin_bar_menu', 'hitsteps_admintop_graph', 1001 );
		}
	}		
		
	if (!function_exists("hitsteps_admintop_graph")){
		function hitsteps_admintop_graph( &$wp_admin_bar ) {	
		if (current_user_can('manage_options')){
		
			$option=get_hst_conf();
			if (!isset($option['code'])) $option['code']='';
			
			if ($option['code'] != '' && $option['admin_bar_pageviews_graph'] === 1) {
			$url = 'https://www.hitsteps.com/login-code.php?code=' . $option['code'];

			$cookieblock='';
			if( round($option['igac'])==1) {
			$cookieblock="&cookieblock=1";
			}
			$title = __("Website last 48 hours pageviews graph",'hitsteps-visitor-manager');
			

			$menu = array(
				'id'    => 'hitstepsgraph',
				'title' => "<img width='96' height='24' src='https://hitsteps.pro/api/wp-graph.php?code=".$option['code'].$cookieblock."' alt='" . $title . "' title='" . $title . "' style='padding-top:5px;' />",
				'href'  => $url,
				'target'  => '_blank'
			);

			$wp_admin_bar->add_menu( $menu );
			
			}
		}
		
		}
	}
		
	if (!function_exists("hitsteps_admin_bar_menu")){
		function hitsteps_admin_bar_menu( &$wp_admin_bar ) {
		
		if (current_user_can('manage_options')){
		
			$option=get_hst_conf();
			if (!isset($option['code'])) $option['code']='';
			
			if ( $option['code']!=''){		
			$url = 'https://www.hitsteps.com/login-code.php?code=' . $option['code'];
			}else{
			$url =  admin_url('options-general.php?page=hitsteps-visitor-manager/hitsteps.php');
			}

			$title = __('Hitsteps Analytics','hitsteps-visitor-manager');

			$menu = array(
				'id'    => 'hitstepsbtn',
				'title' => "<img width='83' height='20' src='" . WP_PLUGIN_URL.'/'.str_replace(basename( __FILE__),"",plugin_basename(__FILE__)). "logo.png' alt='" . $title . "' title='" . $title . "' />",
				'href'  => $url
			);

			$wp_admin_bar->add_menu( $menu );

			hitsteps_admintop_graph($wp_admin_bar);
		}
		}
	}




// Honest review request: shown to an admin 7+ days after the API key was first seen and only after the
// site has received data. No reward, no gating; "Dismiss" and "Leave a review" both hide it for good.
if (!function_exists("hitsteps_review_notice_init")){
function hitsteps_review_notice_init(){
	if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
	$state=get_option('hst_review_notice');
	if (!is_array($state)) $state=array();
	if (!empty($state['done'])) return;
	$option=get_hst_conf();
	if (empty($option['code'])) return;
	if (empty($state['first_seen'])){
		$state['first_seen']=time();
		update_option('hst_review_notice',$state);
		return;
	}
	if (isset($_GET['hst_review_dismiss']) && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'],'hst_review_dismiss')){
		$state['done']=time();
		update_option('hst_review_notice',$state);
		return;
	}
	if (time()-(int)$state['first_seen'] < 7*86400) return;
	$has=hitsteps_wp_get_transient('hst_review_has_data');
	if ($has===false){
		$has='0';
		$res=wp_remote_get('https://www.hitsteps.com/api/wp-has-data.php?code='.rawurlencode($option['code']),array('timeout'=>5));
		if (!is_wp_error($res) && (int)wp_remote_retrieve_response_code($res)==200){
			$json=json_decode(wp_remote_retrieve_body($res),true);
			if (is_array($json) && !empty($json['has_data'])) $has='1';
		}
		hitsteps_wp_set_transient('hst_review_has_data',$has,$has==='1'?86400:43200);
	}
	if ($has!=='1') return;
	add_action('admin_notices','hitsteps_review_notice');
}
}
if (!function_exists("hitsteps_review_notice")){
function hitsteps_review_notice(){
	$dismiss=wp_nonce_url(add_query_arg('hst_review_dismiss','1'),'hst_review_dismiss');
	echo "<div id='hitsteps-review-notice' class='notice notice-info'><p><strong>".wp_kses(__('Enjoying Hitsteps?', 'hitsteps-visitor-manager'), array())."</strong> ".wp_kses(__('If it is useful to you, an honest review on WordPress.org helps other site owners find it. Good or bad, we read every one.', 'hitsteps-visitor-manager'), array())."</p><p><a class='button button-primary' target='_blank' rel='noopener' href='https://wordpress.org/support/plugin/hitsteps-visitor-manager/reviews/#new-post' onclick=\"fetch(this.nextElementSibling.href);this.parentNode.parentNode.style.display='none';\">".wp_kses(__('Leave a review', 'hitsteps-visitor-manager'), array())."</a> <a class='button' href='".hitsteps_wp_escape_url($dismiss)."'>".wp_kses(__('Dismiss', 'hitsteps-visitor-manager'), array())."</a></p></div>";
}
}
add_action('admin_init','hitsteps_review_notice_init');

if (!function_exists("hitsteps_admin_warnings")){
function hitsteps_admin_warnings() {

$option=get_hst_conf();

if (!isset($option['code'])) $option['code']='';
if (!isset($_REQUEST['hitmagic'])) $_REQUEST['hitmagic']='';

if (isset($_POST['action'])){
$postaction=$_POST['action'];
}else{
$postaction='';
}

	// The settings page leads with account creation, so the API-key notice only shows elsewhere in admin.
	$hitsteps_on_settings_page=(isset($_GET['page']) && $_GET['page']==='hitsteps-visitor-manager/hitsteps.php');
	if ( $option['code']=='' && $postaction!='do' && $_REQUEST['hitmagic']!='do' && !$hitsteps_on_settings_page ) {
		function hitsteps_warning() {
			/* translators: %1$s: URL of the Hitsteps settings page. */
			$message = __('Add your <a href="%1$s">Hitsteps API key</a> to start tracking visitors and unlock live analytics in WordPress.', 'hitsteps-visitor-manager');
			echo "
			<div id='hitsteps-warning' class='notice notice-info is-dismissible'><p><strong>".wp_kses(__('Connect Hitsteps Analytics.','hitsteps-visitor-manager'), array())."</strong> ".wp_kses(sprintf($message, hitsteps_wp_escape_url(admin_url('options-general.php?page=hitsteps-visitor-manager/hitsteps.php'))), array('a' => array('href' => true)))."</p></div>
			
			";

		}

		add_action('admin_notices', 'hitsteps_warning');

		return;

	}

}
hitsteps_admin_warnings();
hitsteps_admin_top_graph();

}


if (!function_exists("hitsteps_call")){
	function hitsteps_call($post){
		$hitsteps_api_receiver="https://www.hitsteps.com/api/wp-register.php";
		$post['v']=1;
		// HIT-19001: this plugin shows the "One step left" trial banner, so the server may ask a new one-click account to add a card.
		$post['trial_banner']=1;


		$arg=array(
		'method'=>'POST',
		'timeout'=>18,
		'redirection'=>5,
		'body'=>$post		
		);


			$result=wp_remote_post($hitsteps_api_receiver,$arg);

			$arr=array();

			if (is_wp_error($result)) {
				$arr['error']=998;
				$arr['msg']="Hitsteps could not connect to the registration service. Please try again.";
				return $arr;
			}

			if (!is_array($result)||!isset($result['body'])||!is_scalar($result['body'])) {
				$arr['error']=997;
				$arr['msg']="Hitsteps received an invalid response from the registration service.";
				return $arr;
			}

			$body=(string) $result['body'];
			if (function_exists('wp_remote_retrieve_response_code')) {
				$response_code=(int) wp_remote_retrieve_response_code($result);
				if ($response_code!=0&&($response_code<200||$response_code>=300)) {
					$arr['error']=996;
					$arr['msg']="Hitsteps registration is temporarily unavailable. Please try again.";
					return $arr;
				}
			}
			
			if ($body=='db_down_for_maintaince'){
			$arr['error']=99;
			$arr['msg']="Hitstep's internal database error";
			return $arr;
			}

			if (strpos(strtolower($body),"cloudflare")!==false) {
			$arr['error']=999;
			$arr['msg']="Hitsteps webserver is inaccessible from this plugin.";
			return $arr;
			}

			
			$arr=json_decode($body, true);
			if (!is_array($arr)) {
				$arr=array();
				$arr['error']=997;
				$arr['msg']="Hitsteps received an invalid response from the registration service.";
			}
					
			return $arr;
		
		
	}
}











if (!function_exists("hst_optionpage")){
function hst_optionpage(){
	if (!current_user_can('manage_options')) {
		return;
	}

$option=get_hst_conf();

$option['code']=htmlentities(hst_xss_strip($option['code']));
$option['wgd']=htmlentities(hst_xss_strip($option['wgd']));
$option['wgl']=htmlentities(hst_xss_strip($option['wgl']));
$option['woo']=htmlentities(hst_xss_strip($option['woo']));
$option['jetpack']=htmlentities(hst_xss_strip($option['jetpack']));
$option['allowchat']=htmlentities(hst_xss_strip($option['allowchat']));
$option['stats']=htmlentities(hst_xss_strip($option['stats']));
$option['wpmap']=htmlentities(hst_xss_strip($option['wpmap']));
$option['wpdash']=htmlentities(hst_xss_strip($option['wpdash']));

$magicable=1;
$post_action=isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
$hitsteps_posted_mode=isset($_POST['hitmode']) && in_array($_POST['hitmode'], array('new', 'loyal'), true) ? $_POST['hitmode'] : '';
$submitted_magic=isset($_POST['magic']) && is_array($_POST['magic']) ? $_POST['magic'] : array();
foreach ($submitted_magic as $field => $value) {
    if (!is_string($value)) unset($submitted_magic[$field]);
}
$submitted_nonce=isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? $_POST['_wpnonce'] : '';
$error_msg=array();


if (!function_exists('wp_get_current_user'))
global $current_user;

if(function_exists('get_currentuserinfo')){

if (!function_exists('wp_get_current_user'))
get_currentuserinfo();


}

if (function_exists('wp_get_current_user'))
$current_user=wp_get_current_user();



if ($current_user->user_email==''){
$magicable=0;
}

if ($current_user->display_name==''){

$current_user->display_name=isset($current_user->user_firstname)?$current_user->user_firstname:'';
}

if (isset($current_user->user_identity) && $current_user->user_identity!=''){

$current_user->display_name=$current_user->user_identity;

}

if (!isset($current_user->user_firstname) || $current_user->user_firstname==''){

$current_user->user_firstname=$current_user->display_name;

}



if ($current_user->display_name==''){

$magicable=0;
}

if(!function_exists('get_bloginfo')){

$magicable=0;
}





if ($hitsteps_posted_mode !== '' && isset($_REQUEST['hitmagic']) && $_REQUEST['hitmagic'] === 'do'){

if ($magicable==1){

//check data
$magic_error=1;
$error_msg=array();

if ($hitsteps_posted_mode==='new'){

$magic_error=0;
$email=isset($submitted_magic['email']) ? $submitted_magic['email'] : '';
$password=isset($submitted_magic['password']) ? $submitted_magic['password'] : '';
$nickname=isset($submitted_magic['nickname']) ? $submitted_magic['nickname'] : '';
$refhow=isset($submitted_magic['refhow']) ? $submitted_magic['refhow'] : '';
$wname=isset($submitted_magic['wname']) ? $submitted_magic['wname'] : '';
$summary=isset($submitted_magic['summary']) ? $submitted_magic['summary'] : '';
$site=isset($submitted_magic['site']) ? $submitted_magic['site'] : '';
$fname=isset($submitted_magic['fname']) ? $submitted_magic['fname'] : '';
$lname=isset($submitted_magic['lname']) ? $submitted_magic['lname'] : '';
$lang=isset($submitted_magic['lang']) ? $submitted_magic['lang'] : '';

if (!isset($_POST['terms'])||$_POST['terms']!='1'){$magic_error=1;$error_msg[]=__("You need to accept the terms and conditions.",'hitsteps-visitor-manager');}
if ($site==''){$magic_error=1;$error_msg[]=__("Cannot find your website address",'hitsteps-visitor-manager');}
if ($wname==''){$magic_error=1;$error_msg[]=__("Cannot find your website name",'hitsteps-visitor-manager');}
if ($email==''){$magic_error=1;$error_msg[]=__("Email address is required",'hitsteps-visitor-manager');}
if ($password==''){$magic_error=1;$error_msg[]=__("Password is required",'hitsteps-visitor-manager');}
if ($nickname==''){$magic_error=1;$error_msg[]=__("Nickname is required",'hitsteps-visitor-manager');}
if ( wp_verify_nonce($submitted_nonce, 'hst-plugin')!=1 ) {$magic_error=1;$error_msg[]=__("Nonce is invalid",'hitsteps-visitor-manager');}


}


if ($hitsteps_posted_mode==='loyal'){

$magic_error=0;
$email=isset($submitted_magic['email']) ? $submitted_magic['email'] : '';
$password=isset($submitted_magic['password']) ? $submitted_magic['password'] : '';
$nickname="";
$refhow="";
$wname=isset($submitted_magic['wname']) ? $submitted_magic['wname'] : '';
$summary=isset($submitted_magic['summary']) ? $submitted_magic['summary'] : '';
$site=isset($submitted_magic['site']) ? $submitted_magic['site'] : '';
$fname="";
$lname="";
$lang="";

if ($site==''){$magic_error=1;$error_msg[]=__("Cannot find your website address",'hitsteps-visitor-manager');}
if ($wname==''){$magic_error=1;$error_msg[]=__("Cannot find your website name",'hitsteps-visitor-manager');}
if ( wp_verify_nonce($submitted_nonce, 'hst-plugin')!=1 ) {$magic_error=1;$error_msg[]=__("Nonce is invalid",'hitsteps-visitor-manager');}


}


if ($magic_error==0){

$mdata = array(
            'ip'=>$_SERVER['REMOTE_ADDR'],
            'fname'=>$fname,
            'lname'=>$lname,
            'password'=>$password,
            'email'=>$email,
            'nick'=>$nickname,
            'name'=>$wname,
            'summary'=>$summary,
            'site'=>$site,
            'lang'=>$lang,
            'refhow'=>$refhow,
            'mode'=>$hitsteps_posted_mode

        );
        

$hcresult=hitsteps_call($mdata);

if (isset($hcresult['error'])&&$hcresult['error']==0){
	$registered_code=isset($hcresult['code']) ? hitsteps_normalize_api_code($hcresult['code']) : '';
	if ($registered_code!='') {
		$option['code']=$registered_code;
		set_hst_conf($option);
		$saved=1;
		$magiced=1;
		// A successful connection is never an error. Reuse its signed-in
		// registration response immediately, without a second HTTP request.
		if (function_exists('hitsteps_trial_registration_saved')) hitsteps_trial_registration_saved($registered_code, $hcresult);
		$magicable=0;
	}else{
		$magic_error=1;
		$error_msg[]=__("The Hitsteps registration service returned an invalid API code.",'hitsteps-visitor-manager');
	}
}else{
$magic_error=1;
if (!isset($hcresult['error'])) $hcresult['error']=9999;
if (!isset($hcresult['msg'])) $hcresult['msg']='';
$error_msg[]=$hcresult['msg']." (Err #".round($hcresult['error']).")";

}

}




}


}







if ($post_action === 'do') {
    if (wp_verify_nonce($submitted_nonce, 'hst-plugin') !== 1) {
        $error_msg[]=__("<h2>Nonce is not valid.</h2>",'hitsteps-visitor-manager');
    } else {
        $submitted_code=isset($_POST['code']) && is_string($_POST['code']) ? stripslashes($_POST['code']) : null;
        $normalized_code=hitsteps_normalize_api_code($submitted_code);
        if ($submitted_code === null || ($submitted_code !== '' && $normalized_code === '')) {
            // Keep what was typed in the key field so it can be corrected instead of retyped.
            if ($submitted_code !== null) $hitsteps_rejected_code=$submitted_code;
            if ($submitted_code !== null && stripos($submitted_code, '<script') !== false) {
                $error_msg[]=__("<h2>You have entered javascript tracking code. Please use API code instead.</h2>",'hitsteps-visitor-manager');
            } else {
                $error_msg[]=__("<h2>The API code you entered is not valid. You can find your API code in the Hitsteps dashboard settings.</h2>",'hitsteps-visitor-manager');
            }
        } else {
            $option=get_hst_conf();
            $option['code']=$normalized_code;
            foreach (array('wgd','wgl','tkn','focus','iga','igac','woo','jetpack','allowchat','stats','wpmap','wpdash') as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field]) && preg_match('/\A[0-9]{1,2}\z/D', $_POST[$field])) {
                    $option[$field]=(int)$_POST[$field];
                }
            }
            foreach (array('list_pageviews_graph', 'admin_bar_pageviews_graph') as $field) {
                if (isset($_POST[$field]) && in_array($_POST[$field], array('1', '2'), true)) {
                    $option[$field] = (int) $_POST[$field];
                }
            }
            set_hst_conf($option);
            $saved=1;
            // HIT-18595: one 5 s check that the key belongs to a Hitsteps website; errors keep the plain save.
            if (function_exists('hitsteps_api_key_check')) hitsteps_api_key_check($normalized_code);
        }
    }
}


?>

<?php
$x=WP_PLUGIN_URL.'/'.str_replace(basename(__FILE__),"",plugin_basename(__FILE__));
$nonce=wp_create_nonce('hst-plugin');
include dirname(__FILE__).'/admin-settings-page.php';
?>












<?php 


} 
}


if (!function_exists("hitsteps_dashboard_map_widget_function")){
function hitsteps_dashboard_map_widget_function() {

$option=get_hst_conf();
$purl='https://www.';

if ($_SERVER["HTTPS"]=='on'||$_SERVER["SERVER_PORT"]==443){
$purl='https://';
$htssl=" - SSL";
}
  if (isset($_SERVER["HTTPS"])){
      if ($_SERVER["HTTPS"]=='on'){
        $purl='https://';
        $htssl=" - SSL";
      }
  }
  if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"])){
  if ($_SERVER["HTTP_X_FORWARDED_PROTO"]=='https'){
        $purl='https://';
        $htssl=" - SSL";
  }
  }

$mapmode=$option['wpmap'];
if ($mapmode==2) $mapmode="&archive=1";
if ($mapmode==1) $mapmode="";

 if ($option['code']!=''){ ?><table border="0" cellpadding="0" style="border-collapse: collapse" width="100%">

	<tr>

		<td>


	<iframe scrollable='no' scrolling="no"  name="hitsteps-stat-map" frameborder="0" style="background-color: #fff; border: 1px solid #A4A2A3;" margin="0" padding="0" marginheight="0" marginwidth="0" width="100%" height="320" src="<?php echo hitsteps_wp_escape_attr($purl); ?>hitsteps.pro/widget/wp-map.php?code=<?php echo rawurlencode($option['code']); echo hitsteps_wp_escape_attr($mapmode); ?><?php if( round($option['igac'])==1) { ?>&cookieblock=1<?php } ?>">	

		<p align="center">
		<a href="https://www.hitsteps.com/login-code.php?code=<?php echo rawurlencode($option['code']); ?>">
			<span><font face="Verdana" style="font-size: 12pt"><?php echo wp_kses(__("Your browser cannot show our widget iframe. Please open the Hitsteps dashboard manually.",'hitsteps-visitor-manager'), array());?></font></span></a></iframe></td>

	</tr>

</table>



<?php



}else{ ?><table border="0" cellpadding="0" style="border-collapse: collapse" width="100%" height="54">

	<tr>

		<td>

			<p align="left"><?php echo wp_kses(__("Hitsteps API code is not installed. Please open WordPress settings -> Hitsteps for instructions.",'hitsteps-visitor-manager'), array());?><br>
	<?php echo wp_kses(__("You need a Hitsteps account to get an API key. Start a 7-day free trial. Cancel anytime before it ends.",'hitsteps-visitor-manager'), array());?></td>

	</tr>

</table>



<?php



}

}
}

if (!function_exists("hitsteps_dashboard_widget_function")){
function hitsteps_dashboard_widget_function() {
	$option=get_hst_conf();

$purl='https://www.';
if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="off";
if ($_SERVER["HTTPS"]=='on'||$_SERVER["SERVER_PORT"]==443){
$purl='https://';
$htssl=" - SSL";
}	
  if (isset($_SERVER["HTTPS"])){
      if ($_SERVER["HTTPS"]=='on'){
        $purl='https://';
        $htssl=" - SSL";
      }
  }
  if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"])){
  if ($_SERVER["HTTP_X_FORWARDED_PROTO"]=='https'){
        $purl='https://';
        $htssl=" - SSL";
  }
  }


 if ($option['code']!=''){ ?><table border="0" cellpadding="0" style="border-collapse: collapse" width="100%">
	<tr>
		<td>

	<iframe scrollable="no" scrolling="no"  name="hitsteps-stat" frameborder="0" style="background-color: #fff; border: 1px solid #A4A2A3;" margin="0" padding="0" marginheight="0" marginwidth="0" width="100%" height="420" src="<?php echo hitsteps_wp_escape_attr($purl); ?>hitsteps.pro/widget/wp3.2.php?code=<?php echo rawurlencode($option['code']); ?><?php if( round($option['igac'])==1) { ?>&cookieblock=1<?php } ?>">	


		<p align="center">
		<a href="https://www.hitsteps.com/login-code.php?code=<?php echo rawurlencode($option['code']); ?>">
		<span>
			<font face="Verdana" style="font-size: 12pt"><?php echo wp_kses(__("Your browser cannot show our widget iframe. Please open the Hitsteps dashboard manually.",'hitsteps-visitor-manager'), array());?></font></span></a></iframe></td>

	</tr>

</table>
<?php



}else{ hitsteps_demo_welcome($option); ?><table border="0" cellpadding="0" style="border-collapse: collapse" width="100%" height="54">

	<tr>

		<td>

			<p align="left"><?php echo wp_kses(__("Hitsteps API code is not installed. Please open WordPress settings -> Hitsteps for instructions.",'hitsteps-visitor-manager'), array());?><br>
	<?php echo wp_kses(__("You need a Hitsteps account to get an API key. Start a 7-day free trial. Cancel anytime before it ends.",'hitsteps-visitor-manager'), array());?></td>

	</tr>

</table>



<?php



}

}
}



if (!function_exists("hitsteps_minidashboard_widget_function")){
function hitsteps_minidashboard_widget_function() {
	$option=get_hst_conf();

$purl='https://www.';
if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="off";
if ($_SERVER["HTTPS"]=='on'||$_SERVER["SERVER_PORT"]==443){
$purl='https://';
$htssl=" - SSL";
}	

  if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"])){
  if ($_SERVER["HTTP_X_FORWARDED_PROTO"]=='https'){
        $purl='https://';
        $htssl=" - SSL";
  }
  }


 if ($option['code']!=''){
?>
	<iframe name="hitsteps-stat-mini" frameborder="0" style="background-color: #fff; border: 1px solid #A4A2A3;" margin="0" padding="0" marginheight="0" marginwidth="0" width="100%" height="420" src="<?php echo hitsteps_wp_escape_attr($purl); ?>hitsteps.pro/widget/wp-dashboard.php?code=<?php echo rawurlencode($option['code']); ?><?php if( round($option['igac'])==1) { ?>&cookieblock=1<?php } ?>">

		<p align="center">
		<a href="https://www.hitsteps.com/login-code.php?code=<?php echo rawurlencode($option['code']); ?>">
		<span>
			<font face="Verdana" style="font-size: 12pt"><?php echo wp_kses(__("Your browser cannot show our widget iframe. Please open the Hitsteps dashboard manually.",'hitsteps-visitor-manager'), array());?></font></span></a></iframe></td>

	</tr>

</table>
<?php



}else{ ?><table border="0" cellpadding="0" style="border-collapse: collapse" width="100%" height="54">

	<tr>

		<td>

			<p align="left"><?php echo wp_kses(__("Hitsteps API code is not installed. Please open WordPress settings -> Hitsteps for instructions.",'hitsteps-visitor-manager'), array());?><br>
	<?php echo wp_kses(__("You need a Hitsteps account to get an API key. Start a 7-day free trial. Cancel anytime before it ends.",'hitsteps-visitor-manager'), array());?></td>

	</tr>

</table>



<?php



}

}
}


if (!function_exists("hitsteps_online_visual_widget_function")){
function hitsteps_online_visual_widget_function() {
	$option=get_hst_conf();

	if (!current_user_can('manage_options') && $option['wgl']==2) {
		return;
	}

	$code=hitsteps_normalize_api_code($option['code']);
	if ($code!='') {
		$visual_url='https://www.hitsteps.pro/stats/widget-online-visualize.php?code='.rawurlencode($code);
		$dashboard_url='https://www.hitsteps.com/login-code.php?code='.rawurlencode($code).'&page=dashboard';
		?>
	<iframe name="hitsteps-online-visual" frameborder="0" style="background-color: #fff; border: 1px solid #A4A2A3;" marginheight="0" marginwidth="0" width="100%" height="420" loading="lazy" referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-modals" title="<?php echo hitsteps_wp_escape_attr(__("Online Visual widget",'hitsteps-visitor-manager')); ?>" src="<?php echo hitsteps_wp_escape_attr($visual_url); ?>">
		<p align="center">
		<a href="<?php echo hitsteps_wp_escape_attr($dashboard_url); ?>" target="_blank" rel="noopener noreferrer">
			<span><font face="Verdana" style="font-size: 12pt"><?php echo wp_kses(__("Your browser cannot show our widget iframe. Please open the Hitsteps dashboard manually.",'hitsteps-visitor-manager'), array());?></font></span></a></iframe>
	<?php
	}else{
		?><table border="0" cellpadding="0" style="border-collapse: collapse" width="100%" height="54">
	<tr>
		<td>
		<p align="left"><?php echo wp_kses(__("Hitsteps API code is not installed. Please open WordPress settings -> Hitsteps for instructions.",'hitsteps-visitor-manager'), array());?><br>
		<?php echo wp_kses(__("You need a Hitsteps account to get an API key. Start a 7-day free trial. Cancel anytime before it ends.",'hitsteps-visitor-manager'), array());?></td>
	</tr>
	</table>
	<?php
	}
}
}


if (!function_exists("hitsteps_add_dashboard_widgets")){
function hitsteps_add_dashboard_widgets() {

$option=get_hst_conf();


if ($option['wgd']!=2){

    if (function_exists('wp_add_dashboard_widget')){
    if (current_user_can('manage_options')||$option['wgl']!=2) {

      wp_add_dashboard_widget('hitsteps_dashboard_widget', __("Hitsteps - Your Analytics Summary",'hitsteps-visitor-manager'), 'hitsteps_dashboard_widget_function');	
    }
    }
}

if ($option['wpmap']!=3){
    if (function_exists('wp_add_dashboard_widget')){
    if (current_user_can('manage_options')||$option['wgl']!=2) {
    $mapmode=__("Online",'hitsteps-visitor-manager');
    if ($option['wpmap']=='2') $mapmode=__("Today",'hitsteps-visitor-manager');
      wp_add_dashboard_widget('hitsteps_dashboard_map_widget', 'Hitsteps - '.$mapmode.' '. __("Visitors Map",'hitsteps-visitor-manager'), 'hitsteps_dashboard_map_widget_function');	
    }
    }
}
if ($option['wpdash']!=1){
    if (function_exists('wp_add_dashboard_widget')){
    if (current_user_can('manage_options')||$option['wgl']!=2) {
      wp_add_dashboard_widget('hitsteps_minidashboard_widget', 'Hitsteps - '. __("Recent visitors",'hitsteps-visitor-manager'), 'hitsteps_minidashboard_widget_function');	
    }
    }
}

if (function_exists('wp_add_dashboard_widget')){
    if (current_user_can('manage_options')||$option['wgl']!=2) {
      wp_add_dashboard_widget('hitsteps_online_visual_widget', 'Hitsteps - Online Visual', 'hitsteps_online_visual_widget_function');
    }
}

}



add_action('wp_dashboard_setup', 'hitsteps_add_dashboard_widgets' );
}


if (!class_exists('hst_SUPPORT')){
if (function_exists('class_exists')){
if (class_exists('WP_Widget')){

/**

 * hst_SUPPORT Class

 */

class hst_SUPPORT extends WP_Widget {

    /** constructor */

   function __construct() {

        parent::__construct(false, $name = __("Hitsteps Live Chat Support",'hitsteps-visitor-manager'));	

    }



    /** @see WP_Widget::widget */

    function widget($args, $instance) {

    

    

$option=get_hst_conf();

$option['code']=substr(str_replace("\r",'',str_replace("\n",'',str_replace(" ","",trim(($option['code']))))),0,32);


if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="";
if (!isset($instance['widget_title']))$instance['widget_title']="";
if (!isset($instance['widget_comments_title']))$instance['widget_comments_title']="";
if (!isset($instance['use_theme']))$instance['use_theme']="";


$purl='https://www.';
if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="off";
if ($_SERVER["HTTPS"]=='on'||$_SERVER["SERVER_PORT"]==443){

$purl='https://';

$htssl=" - SSL";

}
  if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"])){
  if ($_SERVER["HTTP_X_FORWARDED_PROTO"]=='https'){
        $purl='https://';
        $htssl=" - SSL";
  }
  }

    

    

 if ($option['code']!=''){

        extract( $args );

        $title = apply_filters('widget_title', $instance['widget_title']);
        $widget_comments_title = apply_filters('widget_comments_title', $instance['widget_comments_title']);


        ?>

              <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This wrapper is supplied by the active theme.
              echo $before_widget; ?>

                  <?php if ( $title )

                        echo $before_title . hitsteps_wp_safe_post($title) . $after_title; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- before_title and after_title are trusted theme markup. ?>

<div style="text-align: center;" class="hs-wordpress-chat-placeholder">
<!-- ONLINE SUPPORT CODE v6.0.8 - DO NOT CHANGE --><div id="hs-live-chat-pos"><script type="text/javascript">
var hschatcs='www.';if (document.location.protocol=='https:') hschatcs='';hschatcsrc='https://hitsteps.dev/online?code=<?php echo rawurlencode($option['code']); ?>&lang=<?php echo urlencode($instance['lang']); ?>&img=<?php echo urlencode($instance['wd_img']); ?>&off=<?php echo urlencode($instance['wd_off']); ?>';
document.write('<scri'+'pt type="text/javascript" src="'+hschatcsrc+'"></scr'+'ipt>');
</script></div><!-- ONLINE SUPPORT CODE - DO NOT CHANGE -->




</div>

                  <?php echo hitsteps_wp_safe_post($widget_comments_title); ?>

              <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This wrapper is supplied by the active theme.
              echo $after_widget; ?>

        <?php

    }

    }



    /** @see WP_Widget::update */

    function update($new_instance, $old_instance) {		

	$instance = $old_instance;

	$instance['widget_title'] = strip_tags($new_instance['title']);
	$instance['widget_comments_title'] = strip_tags($new_instance['comment']);
	$instance['lang'] = strip_tags($new_instance['lang']);
	$instance['wd_img'] = strip_tags($new_instance['img']);
	$instance['wd_off'] = strip_tags($new_instance['off']);

        return $instance;

    }



    /** @see WP_Widget::form */

    function form($instance) {

    $option=get_hst_conf();		

     if ($option['code']!=''){

        @$title = hitsteps_wp_escape_attr($instance['widget_title']);
        @$widget_comments_title = hitsteps_wp_escape_attr($instance['widget_comments_title']);
        @$widget_lang = hitsteps_wp_escape_attr($instance['lang']);
        @$img = hitsteps_wp_escape_attr($instance['wd_img']);
        @$off = hitsteps_wp_escape_attr($instance['wd_off']);

        ?>

            <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('title')); ?>"><?php echo wp_kses(__('Title:', 'hitsteps-visitor-manager'), array()); ?> <input class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('title')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('title')); ?>" type="text" value="<?php echo hitsteps_wp_escape_attr($title); ?>" /></label></p>

            <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('comment')); ?>"><?php echo wp_kses(__('Your Comment:', 'hitsteps-visitor-manager'), array()); ?> <input class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('comment')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('comment')); ?>" type="text" value="<?php echo hitsteps_wp_safe_post($widget_comments_title); ?>" /></label></p>

             <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('lang')); ?>"><?php echo wp_kses(__('Language:', 'hitsteps-visitor-manager'), array()); ?>  <select class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('lang')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('lang')); ?>" >
				<option value="auto"<?php if ($widget_lang=='auto'){ echo " selected"; } ?>><?php echo wp_kses(__("Auto-Detect",'hitsteps-visitor-manager'), array());?></option>
				<option value="en"<?php if ($widget_lang=='en'){ echo " selected"; } ?>>English</option>
				<option value="hi"<?php if ($widget_lang=='hi'){ echo " selected"; } ?>>हिन्दी</option>
				<option value="es"<?php if ($widget_lang=='es'){ echo " selected"; } ?>>Español</option>
				<option value="fr"<?php if ($widget_lang=='fr'){ echo " selected"; } ?>>Français</option>
				<option value="de"<?php if ($widget_lang=='de'){ echo " selected"; } ?>>Deutsch</option>
				<option value="nl"<?php if ($widget_lang=='nl'){ echo " selected"; } ?>>Nederlands</option>
				<option value="da"<?php if ($widget_lang=='da'){ echo " selected"; } ?>>Dansk</option>
				<option value="no"<?php if ($widget_lang=='no'){ echo " selected"; } ?>>Norsk</option>
				<option value="fi"<?php if ($widget_lang=='fi'){ echo " selected"; } ?>>Suomi</option>
				<option value="sv"<?php if ($widget_lang=='sv'){ echo " selected"; } ?>>Svenska</option>
				<option value="pt"<?php if ($widget_lang=='pt'){ echo " selected"; } ?>>Português</option>
				<option value="pl"<?php if ($widget_lang=='pl'){ echo " selected"; } ?>>Polski</option>
				<option value="id"<?php if ($widget_lang=='id'){ echo " selected"; } ?>>Bahasa Indonesia</option>
				<option value="ms"<?php if ($widget_lang=='ms'){ echo " selected"; } ?>>Bahasa Melayu</option>
				<option value="ro"<?php if ($widget_lang=='ro'){ echo " selected"; } ?>>Română</option>
				<option value="el"<?php if ($widget_lang=='el'){ echo " selected"; } ?>>Ελληνικά</option>
				<option value="ar"<?php if ($widget_lang=='ar'){ echo " selected"; } ?>>العربية</option>
				<option value="he"<?php if ($widget_lang=='he'){ echo " selected"; } ?>>עברית</option>
				<option value="it"<?php if ($widget_lang=='it'){ echo " selected"; } ?>>Italiano</option>
				<option value="ko"<?php if ($widget_lang=='ko'){ echo " selected"; } ?>>한국어</option>
				<option value="ja"<?php if ($widget_lang=='ja'){ echo " selected"; } ?>>日本語</option>
				<option value="zh"<?php if ($widget_lang=='zh'){ echo " selected"; } ?>>简体中文</option>
				<option value="vi"<?php if ($widget_lang=='vi'){ echo " selected"; } ?>>Tiếng Việt</option>
				<option value="cs"<?php if ($widget_lang=='cs'){ echo " selected"; } ?>>Čeština</option>
				<option value="th"<?php if ($widget_lang=='th'){ echo " selected"; } ?>>ไทย</option>
				<option value="ru"<?php if ($widget_lang=='ru'){ echo " selected"; } ?>>Русский</option>
				<option value="fa"<?php if ($widget_lang=='fa'){ echo " selected"; } ?>>فارسی</option>
				<option value="tr"<?php if ($widget_lang=='tr'){ echo " selected"; } ?>>Türkçe</option>
            </select></label></p>

            <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('img')); ?>"><?php echo wp_kses(__('Custom Online Icon: (optional)', 'hitsteps-visitor-manager'), array()); ?> <input class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('img')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('img')); ?>" type="text" value="<?php echo hitsteps_wp_escape_attr($img); ?>" /></label></p>

            <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('off')); ?>"><?php echo wp_kses(__('Custom Offline Icon: (optional)', 'hitsteps-visitor-manager'), array()); ?> <input class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('off')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('off')); ?>" type="text" value="<?php echo hitsteps_wp_escape_attr($off); ?>" /></label></p>

		<p><?php echo wp_kses(__("What is this widget?",'hitsteps-visitor-manager'), array());?></p><span><?php echo wp_kses(__("Hitsteps offers a built-in live chat feature. The widget shows an online support icon when you are online and an offline message form icon when you are not online.",'hitsteps-visitor-manager'), array());?></span>

      <p><a href="https://addons.mozilla.org/en-us/firefox/addon/hitsteps-analytics/" target="_blank"><?php echo wp_kses(__("Firefox add-on",'hitsteps-visitor-manager'), array());?></a> <?php echo wp_kses(__("or",'hitsteps-visitor-manager'), array());?> <a href="https://chrome.google.com/webstore/detail/hitsteps-visitor-manager/faidpebiglhmilmbidibmepbhpojkkoc" target="_blank"><?php echo wp_kses(__("Chrome extension",'hitsteps-visitor-manager'), array());?></a> <?php echo wp_kses(__("can notify you about incoming messages and let you chat with visitors.",'hitsteps-visitor-manager'), array());?>

</p><?php 

    }else{

            ?>

            <p><?php echo wp_kses(__("Please configure the Hitsteps API code in WordPress settings -> Hitsteps before using the chat widget.",'hitsteps-visitor-manager'), array());?></p>

        <?php 

    }

    

    }





function get_hst_conf(){

$option=get_option('hst_setting');

if (round($option['wgd'])==0) $option['wgd']=1;

if (round($option['wgl'])==0) $option['wgl']=2;

if (round($option['tkn'])==0) $option['tkn']=1;
if (round($option['focus'])==0) $option['focus']=1;

if (round($option['iga'])==0) $option['iga']=2;
if (round($option['igac'])==0) $option['igac']=2;

if (round($option['allowchat'])==0) $option['allowchat']=1;

if (round($option['woo'])==0) $option['woo']=1;

if (round($option['stats'])==0) $option['stats']=2;

if (round($option['wpmap'])==0)  $option['wpmap'] =2;

if (round($option['wpdash'])==0) $option['wpdash']=2;


return $option;

}



} // class hst_SUPPORT


function hitsteps_register_support_widget() {
	if (function_exists('register_widget')) {
		register_widget('hst_SUPPORT');
	}
}
add_action('widgets_init', 'hitsteps_register_support_widget');

/**

 * hst_SUPPORT Class

 */

class hst_STATS extends WP_Widget {

    /** constructor */

    function __construct() {

        parent::__construct(false, $name = __("Hitsteps Statistics",'hitsteps-visitor-manager'));	

    }



    /** @see WP_Widget::widget */

    function widget($args, $instance) {

    
if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="";
if (!isset($instance['widget_title']))$instance['widget_title']="";
if (!isset($instance['widget_comments_title']))$instance['widget_comments_title']="";
if (!isset($instance['use_theme']))$instance['use_theme']="";
if (!isset($instance['hitsteps_online'])) $instance['hitsteps_online']='';
if (!isset($instance['hitsteps_visit'])) $instance['hitsteps_visit']='';
if (!isset($instance['hitsteps_pageview'])) $instance['hitsteps_pageview']='';
if (!isset($instance['hitsteps_unique'])) $instance['hitsteps_unique']='';
if (!isset($instance['hitsteps_returning'])) $instance['hitsteps_returning']='';
if (!isset($instance['hitsteps_new_visit'])) $instance['hitsteps_new_visit']='';
if (!isset($instance['hitsteps_total_pageview'])) $instance['hitsteps_total_pageview']='';
if (!isset($instance['hitsteps_total_visit'])) $instance['hitsteps_total_visit']='';
if (!isset($instance['hitsteps_yesterday_visit'])) $instance['hitsteps_yesterday_visit']='';
if (!isset($instance['hitsteps_yesterday_pageview'])) $instance['hitsteps_yesterday_pageview']='';
if (!isset($instance['hitsteps_yesterday_unique'])) $instance['hitsteps_yesterday_unique']='';
if (!isset($instance['hitsteps_yesterday_return'])) $instance['hitsteps_yesterday_return']='';
if (!isset($instance['hitsteps_yesterday_new_visit'])) $instance['hitsteps_yesterday_new_visit']='';
if (!isset($instance['use_theme'])) $instance['use_theme']='';
if (!isset($instance['credits'])) $instance['credits']='';
if (!isset($instance['affid'])) $instance['affid']='';
if (!isset($instance['lang'])) $instance['lang']='';


$option=get_hst_conf();

$option['code']=substr(str_replace("\r",'',str_replace("\n",'',str_replace(" ","",trim(($option['code']))))),0,32);
$purl='https://www.';
if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="off";
if ($_SERVER["HTTPS"]=='on'||$_SERVER["SERVER_PORT"]==443){
$purl='https://';
$htssl=" - SSL";
}
  if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"])){
  if ($_SERVER["HTTP_X_FORWARDED_PROTO"]=='https'){
        $purl='https://';
        $htssl=" - SSL";
  }
  }


if ($option['code']!=''){
{
        extract( $args );
        $title = apply_filters('widget_title', $instance['widget_title']);
        $widget_comments_title = apply_filters('widget_comments_title', $instance['widget_comments_title']);








        ?>

              <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This wrapper is supplied by the active theme.
              echo $before_widget; ?>

                  <?php if ( $title )

                        echo $before_title . hitsteps_wp_safe_post($title) . $after_title; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- before_title and after_title are trusted theme markup. ?>


<?php
	$parameters = array('code' => $option['code'], 'lang' => $instance['lang']);
	$metrics = array(
		'online' => 'hitsteps_online',
		'visit' => 'hitsteps_visit',
		'pageview' => 'hitsteps_pageview',
		'unique' => 'hitsteps_unique',
		'returning' => 'hitsteps_returning',
		'new_visit' => 'hitsteps_new_visit',
		'yesterday_visit' => 'hitsteps_yesterday_visit',
		'yesterday_pageview' => 'hitsteps_yesterday_pageview',
		'yesterday_unique' => 'hitsteps_yesterday_unique',
		'yesterday_return' => 'hitsteps_yesterday_return',
		'yesterday_new_visit' => 'hitsteps_yesterday_new_visit',
		'total_visit' => 'hitsteps_total_visit',
		'total_pageview' => 'hitsteps_total_pageview',
	);
	foreach ($metrics as $name => $field) {
		if (!$instance[$field]) {
			$parameters[$name] = 'yes';
		}
	}
	$widget_url = '//hitsteps.pro/api/widget_stats.php?' . http_build_query($parameters, '', '&');
	static $widget_scripts = 0;
	$handle = 'hitsteps-public-stats-' . ++$widget_scripts;
	wp_register_script($handle, $widget_url, array(), null);
	wp_enqueue_script($handle);
	wp_print_scripts($handle);
?>




<?php if (!$instance['use_theme']){ ?><style>
.hitsteps_statistic_widget{

background-color: #627AAD;
border: 2px solid #ffffff;
color: #ffffff;
border-radius: 10px; -moz-border-radius: 10px; -webkit-border-radius: 10px;
box-shadow:0 0 8px rgba(82,168,236,.5);-moz-box-shadow:0 0 8px rgba(82,168,236,.6);-webkit-box-shadow:0 0 8px rgba(82,168,236,.5); padding: 10px;
font-size: 8pt;
}
.hitsteps_online{
padding-bottom: 10px;
text-align: center;
}
#hitsteps_online{
font-size: 15pt;
}
.hitsteps_statistics_values{
font-weight: bold;
}
.hitsteps_credits{
text-align: right;
font-size: 8pt;
padding-top: 5px;
}
.hitsteps_credits a{
text-decoration: none;
color: #ffffff;
}
.hitsteps_credits a:hover{
text-decoration: underline;
}
</style><?php } ?>
                  <?php echo hitsteps_wp_safe_post($widget_comments_title); ?>

              <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This wrapper is supplied by the active theme.
              echo $after_widget; ?>

        <?php

    }}

    }



    /** @see WP_Widget::update */

    function update($new_instance, $old_instance) {				

	$instance = $old_instance;

//	$instance['widget_title'] = strip_tags($new_instance['title']);

//	$instance['widget_comments_title'] = strip_tags($new_instance['comment']);
	



        return $new_instance;

    }



    /** @see WP_Widget::form */

    function form($instance) {	


if (!isset($_SERVER["HTTPS"])) $_SERVER["HTTPS"]="";
if (!isset($instance['widget_title']))$instance['widget_title']="";
if (!isset($instance['widget_comments_title']))$instance['widget_comments_title']="";
if (!isset($instance['use_theme']))$instance['use_theme']="";
if (!isset($instance['hitsteps_online'])) $instance['hitsteps_online']='';
if (!isset($instance['hitsteps_visit'])) $instance['hitsteps_visit']='';
if (!isset($instance['hitsteps_pageview'])) $instance['hitsteps_pageview']='';
if (!isset($instance['hitsteps_unique'])) $instance['hitsteps_unique']='';
if (!isset($instance['hitsteps_returning'])) $instance['hitsteps_returning']='';
if (!isset($instance['hitsteps_new_visit'])) $instance['hitsteps_new_visit']='';
if (!isset($instance['hitsteps_total_pageview'])) $instance['hitsteps_total_pageview']='';
if (!isset($instance['hitsteps_total_visit'])) $instance['hitsteps_total_visit']='';
if (!isset($instance['hitsteps_yesterday_visit'])) $instance['hitsteps_yesterday_visit']='';
if (!isset($instance['hitsteps_yesterday_pageview'])) $instance['hitsteps_yesterday_pageview']='';
if (!isset($instance['hitsteps_yesterday_unique'])) $instance['hitsteps_yesterday_unique']='';
if (!isset($instance['hitsteps_yesterday_return'])) $instance['hitsteps_yesterday_return']='';
if (!isset($instance['hitsteps_yesterday_new_visit'])) $instance['hitsteps_yesterday_new_visit']='';
if (!isset($instance['use_theme'])) $instance['use_theme']='';
if (!isset($instance['credits'])) $instance['credits']='';
if (!isset($instance['affid'])) $instance['affid']='';
if (!isset($instance['lang'])) $instance['lang']='';

    $option=get_hst_conf();		

     if ($option['code']!=''){  	

        $title = hitsteps_wp_escape_attr($instance['widget_title']);
        $widget_comments_title = hitsteps_wp_escape_attr($instance['widget_comments_title']);
        $widget_lang = hitsteps_wp_escape_attr($instance['lang']);
        $hitsteps_online = intval(hitsteps_wp_escape_attr($instance['hitsteps_online']));
        $hitsteps_visit = intval(hitsteps_wp_escape_attr($instance['hitsteps_visit']));
        $hitsteps_pageview = intval(hitsteps_wp_escape_attr($instance['hitsteps_pageview']));
        $hitsteps_unique = intval(hitsteps_wp_escape_attr($instance['hitsteps_unique']));
        $hitsteps_returning = intval(hitsteps_wp_escape_attr($instance['hitsteps_returning']));
        $hitsteps_new_visit = intval(hitsteps_wp_escape_attr($instance['hitsteps_new_visit']));
        $hitsteps_total_pageview = intval(hitsteps_wp_escape_attr($instance['hitsteps_total_pageview']));
        $hitsteps_total_visit = intval(hitsteps_wp_escape_attr($instance['hitsteps_total_visit']));
        $hitsteps_yesterday_visit = intval(hitsteps_wp_escape_attr($instance['hitsteps_yesterday_visit']));
        $hitsteps_yesterday_pageview = intval(hitsteps_wp_escape_attr($instance['hitsteps_yesterday_pageview']));
        $hitsteps_yesterday_unique = intval(hitsteps_wp_escape_attr($instance['hitsteps_yesterday_unique']));
        $hitsteps_yesterday_return = intval(hitsteps_wp_escape_attr($instance['hitsteps_yesterday_return']));
        $hitsteps_yesterday_new_visit = intval(hitsteps_wp_escape_attr($instance['hitsteps_yesterday_new_visit']));
        $use_theme = intval(hitsteps_wp_escape_attr($instance['use_theme']));
        $credits = intval(hitsteps_wp_escape_attr($instance['credits']));
        $affid = intval(hitsteps_wp_escape_attr($instance['affid']));


{


        ?>




            <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('widget_title')); ?>"><?php echo wp_kses(__('Title:', 'hitsteps-visitor-manager'), array()); ?> <input class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('widget_title')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('widget_title')); ?>" type="text" value="<?php echo hitsteps_wp_escape_attr($title); ?>" /></label></p>
            <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('widget_comments_title')); ?>"><?php echo wp_kses(__('Your Comment:', 'hitsteps-visitor-manager'), array()); ?> <input class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('widget_comments_title')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('widget_comments_title')); ?>" type="text" value="<?php echo hitsteps_wp_safe_post($widget_comments_title); ?>" /></label></p>
            
            <p><?php echo wp_kses(__("This widget lets you show visitor statistics publicly in your sidebar.",'hitsteps-visitor-manager'), array());?></p>
            
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_online')); ?>"  <?php if ($hitsteps_online==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_online')); ?>"  <?php if ($hitsteps_online==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show online counts",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_visit')); ?>"  <?php if ($hitsteps_visit==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_visit')); ?>"  <?php if ($hitsteps_visit==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Visits Today",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_pageview')); ?>"  <?php if ($hitsteps_pageview==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_pageview')); ?>"  <?php if ($hitsteps_pageview==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Pageviews Today",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_unique')); ?>"  <?php if ($hitsteps_unique==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_unique')); ?>"  <?php if ($hitsteps_unique==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show New Visitors Count for Today",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_returning')); ?>"  <?php if ($hitsteps_returning==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_returning')); ?>"  <?php if ($hitsteps_returning==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Returning Visitors Today",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_new_visit')); ?>"  <?php if ($hitsteps_new_visit==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_new_visit')); ?>"  <?php if ($hitsteps_new_visit==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show New Visits % Today",'hitsteps-visitor-manager'), array());?></p>
---
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_visit')); ?>"  <?php if ($hitsteps_yesterday_visit==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_visit')); ?>"  <?php if ($hitsteps_yesterday_visit==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Vists Yesterday",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_pageview')); ?>"  <?php if ($hitsteps_yesterday_pageview==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_pageview')); ?>"  <?php if ($hitsteps_yesterday_pageview==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Pageviews Yesterday",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_unique')); ?>"  <?php if ($hitsteps_yesterday_unique==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_unique')); ?>"  <?php if ($hitsteps_yesterday_unique==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show New Visitors Count for Yesterday",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_return')); ?>"  <?php if ($hitsteps_yesterday_return==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_return')); ?>"  <?php if ($hitsteps_yesterday_return==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Returning Visitors Yesterday",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_new_visit')); ?>"  <?php if ($hitsteps_yesterday_new_visit==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_yesterday_new_visit')); ?>"  <?php if ($hitsteps_yesterday_new_visit==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show New Visits % Yesterday",'hitsteps-visitor-manager'), array());?></p>
---
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_total_pageview')); ?>"  <?php if ($hitsteps_total_pageview==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_total_pageview')); ?>"  <?php if ($hitsteps_total_pageview==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Total Pageviews",'hitsteps-visitor-manager'), array());?></p>
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_total_visit')); ?>"  <?php if ($hitsteps_total_visit==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('hitsteps_total_visit')); ?>"  <?php if ($hitsteps_total_visit==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Show Total Visits",'hitsteps-visitor-manager'), array());?></p>
---              
            <p><input type="radio" value="0" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('use_theme')); ?>"  <?php if ($use_theme==0) echo "checked"; ?> checked><?php echo wp_kses(__("Yes",'hitsteps-visitor-manager'), array());?>&nbsp;
               <input type="radio" value="1" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('use_theme')); ?>"  <?php if ($use_theme==1) echo "checked"; ?>><?php echo wp_kses(__("No",'hitsteps-visitor-manager'), array());?>&nbsp;&nbsp;<br><?php echo wp_kses(__("Use Custom Theme?",'hitsteps-visitor-manager'), array());?></p>
---            
             <p><label for="<?php echo hitsteps_wp_escape_attr($this->get_field_id('lang')); ?>"><?php echo wp_kses(__('Language:', 'hitsteps-visitor-manager'), array()); ?>  <select class="widefat" id="<?php echo hitsteps_wp_escape_attr($this->get_field_id('lang')); ?>" name="<?php echo hitsteps_wp_escape_attr($this->get_field_name('lang')); ?>" >
				<option value="auto"<?php if ($widget_lang=='auto'){ echo " selected"; } ?>><?php echo wp_kses(__("Auto-Detect",'hitsteps-visitor-manager'), array());?></option>
				<option value="en"<?php if ($widget_lang=='en'){ echo " selected"; } ?>>English</option>
				<option value="hi"<?php if ($widget_lang=='hi'){ echo " selected"; } ?>>हिन्दी</option>
				<option value="es"<?php if ($widget_lang=='es'){ echo " selected"; } ?>>Español</option>
				<option value="fr"<?php if ($widget_lang=='fr'){ echo " selected"; } ?>>Français</option>
				<option value="de"<?php if ($widget_lang=='de'){ echo " selected"; } ?>>Deutsch</option>
				<option value="nl"<?php if ($widget_lang=='nl'){ echo " selected"; } ?>>Nederlands</option>
				<option value="da"<?php if ($widget_lang=='da'){ echo " selected"; } ?>>Dansk</option>
				<option value="no"<?php if ($widget_lang=='no'){ echo " selected"; } ?>>Norsk</option>
				<option value="fi"<?php if ($widget_lang=='fi'){ echo " selected"; } ?>>Suomi</option>
				<option value="sv"<?php if ($widget_lang=='sv'){ echo " selected"; } ?>>Svenska</option>
				<option value="pt"<?php if ($widget_lang=='pt'){ echo " selected"; } ?>>Português</option>
				<option value="pl"<?php if ($widget_lang=='pl'){ echo " selected"; } ?>>Polski</option>
				<option value="id"<?php if ($widget_lang=='id'){ echo " selected"; } ?>>Bahasa Indonesia</option>
				<option value="ms"<?php if ($widget_lang=='ms'){ echo " selected"; } ?>>Bahasa Melayu</option>
				<option value="ro"<?php if ($widget_lang=='ro'){ echo " selected"; } ?>>Română</option>
				<option value="el"<?php if ($widget_lang=='el'){ echo " selected"; } ?>>Ελληνικά</option>
				<option value="ar"<?php if ($widget_lang=='ar'){ echo " selected"; } ?>>العربية</option>
				<option value="he"<?php if ($widget_lang=='he'){ echo " selected"; } ?>>עברית</option>
				<option value="it"<?php if ($widget_lang=='it'){ echo " selected"; } ?>>Italiano</option>
				<option value="ko"<?php if ($widget_lang=='ko'){ echo " selected"; } ?>>한국어</option>
				<option value="ja"<?php if ($widget_lang=='ja'){ echo " selected"; } ?>>日本語</option>
				<option value="zh"<?php if ($widget_lang=='zh'){ echo " selected"; } ?>>简体中文</option>
				<option value="vi"<?php if ($widget_lang=='vi'){ echo " selected"; } ?>>Tiếng Việt</option>
				<option value="cs"<?php if ($widget_lang=='cs'){ echo " selected"; } ?>>Čeština</option>
				<option value="th"<?php if ($widget_lang=='th'){ echo " selected"; } ?>>ไทย</option>
				<option value="ru"<?php if ($widget_lang=='ru'){ echo " selected"; } ?>>Русский</option>
				<option value="fa"<?php if ($widget_lang=='fa'){ echo " selected"; } ?>>فارسی</option>
				<option value="tr"<?php if ($widget_lang=='tr'){ echo " selected"; } ?>>Türkçe</option>
            </select></label></p>
 
 
 
      <?php 

}
    }else{

            ?>

            <p><?php echo wp_kses(__("Please configure your Hitsteps API code in WordPress settings -> Hitsteps before using the statistics widget.",'hitsteps-visitor-manager'), array());?></p>

        <?php 

    }

    

    }





function get_hst_conf(){

$option=get_option('hst_setting');

if (round($option['wgd'])==0) $option['wgd']=1;
if (round($option['wgl'])==0) $option['wgl']=2;

if (round($option['tkn'])==0) $option['tkn']=1;
if (round($option['focus'])==0) $option['focus']=1;

if (round($option['iga'])==0) $option['iga']=2;
if (round($option['igac'])==0) $option['igac']=2;

if (round($option['woo'])==0) $option['woo']=1;
if (round($option['allowchat'])==0) $option['allowchat']=1;

if (round($option['stats'])==0) $option['stats']=2;

if (round($option['wpmap'])==0) $option['wpmap']=2;

if (round($option['wpdash'])==0) $option['wpdash']=2;

return $option;

}



} // class hst_STATS



// register hst_STATS widget
function hitsteps_register_stats_widget() {
	if (function_exists('register_widget')) {
		register_widget('hst_STATS');
	}
}
add_action('widgets_init', 'hitsteps_register_stats_widget');

}}
}


	# add "Settings" link to plugin on plugins page
	add_filter('plugin_action_links', 'hitsteps_settingsLink', 0, 2);
	function hitsteps_settingsLink($actionLinks, $file) {
 		if (($file == 'hitsteps-visitor-manager/hitsteps.php') && function_exists('admin_url')) {
			$settingsLink = '<a href="' . admin_url('options-general.php?page=hitsteps-visitor-manager/hitsteps.php') . '">' . __('Settings','hitsteps-visitor-manager') . '</a>';

			# Add 'Settings' link to plugin's action links
			array_unshift($actionLinks, $settingsLink);
		}

		return $actionLinks;
	}


function hitsteps_can_show_list_pageviews() {
    $option = get_option('hst_setting');
    return isset($option['code']) && $option['code'] != ''
        && (!isset($option['list_pageviews_graph']) || $option['list_pageviews_graph'] != 2)
        && (current_user_can('manage_options') || !isset($option['wgl']) || $option['wgl'] != 2);
}

if (!function_exists('hitsteps_posts_columns_head')){
function hitsteps_posts_columns_head($defaults) {
    if (hitsteps_can_show_list_pageviews()) {
        $defaults['hitsteps_graph'] = 'Daily Pageviews';
    }
    return $defaults;
}
}

if (!function_exists('hitsteps_posts_columns_content')){
function hitsteps_posts_columns_content($column_name, $post_ID) {
    if ($column_name === 'hitsteps_graph' && hitsteps_can_show_list_pageviews()) {
        $post_graph = hitsteps_get_page_graph($post_ID);
        if ($post_graph) {
            echo hitsteps_wp_safe_post($post_graph);
        }
    }
}
}


if (!function_exists('hitsteps_get_page_graph')){
function hitsteps_get_page_graph($post_ID) {

	$option=get_option('hst_setting');
	return "<a target='_blank' href='https://www.hitsteps.com/stats/detail.php?code=".rawurlencode(substr($option['code'],0,32))."&amp;surl=".urlencode(get_permalink($post_ID))."'><img src=\"https://hitsteps.pro/api/wp-graph.php?code=".rawurlencode($option['code'])."&amp;bg=white&amp;purl=".urlencode(str_replace("https://","http://",get_permalink($post_ID)))."\" width=\"96\" height=\"24\" title=\"".hitsteps_wp_escape_attr(__("Daily Pageviews",'hitsteps-visitor-manager'))."\"/></a>";
}
}

add_filter('manage_posts_columns', 'hitsteps_posts_columns_head');
add_filter('manage_pages_columns', 'hitsteps_posts_columns_head');
add_action('manage_posts_custom_column', 'hitsteps_posts_columns_content', 10, 2);
add_action('manage_pages_custom_column', 'hitsteps_posts_columns_content', 10, 2);

if (!function_exists('hitsteps_graph_css')){
function hitsteps_graph_css() {
echo '<style>
    .column-hitsteps_graph {
      width: 100px;
      font-size: 8pt !important;
    }
  </style>';
}
}
add_action('admin_head', 'hitsteps_graph_css');


include('api.payload.php');
include('wordpress-dimensions.php');
include('wordpress-own-visit.php');
include('wordpress-expired-notice.php');
include('wordpress-business-events.php');
include('wordpress-conversion-events.php');
include('init.gravityform.php');
include('init.cf7.php');
include('init.ninjaform.php');
include('init.woocommerce.php');
include('init.jetpack.php');
include('wordpress-search.php');
include('wordpress-woocommerce-automation.php');

if (!defined('HITSTEPS_COMMERCE_PLUGIN_FILE')) define('HITSTEPS_COMMERCE_PLUGIN_FILE',__FILE__);
include('commerce-woocommerce.php');
register_activation_hook(__FILE__,'hitsteps_commerce_woo_activate');
register_uninstall_hook(__FILE__,'hitsteps_commerce_woo_uninstall');

$hitsteps_mainwp_child=__DIR__.'/mainwp-child.php';
if (is_readable($hitsteps_mainwp_child)) include_once $hitsteps_mainwp_child;

?>
