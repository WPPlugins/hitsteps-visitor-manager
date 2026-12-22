<?php

if (!defined('ABSPATH')) {
    exit;
}


/*
 * Privacy-safe WordPress context for Hitsteps Custom Dimensions.
 *
 * The values are staged before the async Hitsteps tracker loads. The tracker
 * remains authoritative for consent, intake gates, payload limits, and
 * on-demand definition creation. No title, author, username, email, search
 * term, taxonomy term, URL, or other free-form visitor content is included.
 */

if (!function_exists('hitsteps_wordpress_page_type')) {
function hitsteps_wordpress_page_type()
{
	if (function_exists('is_order_received_page') && is_order_received_page()) return 'woocommerce_order_received';
	if (function_exists('is_checkout') && is_checkout()) return 'woocommerce_checkout';
	if (function_exists('is_cart') && is_cart()) return 'woocommerce_cart';
	if (function_exists('is_account_page') && is_account_page()) return 'woocommerce_account';
	if (function_exists('is_product') && is_product()) return 'woocommerce_product';
	if (function_exists('is_search') && is_search()) {
		$post_type=function_exists('get_query_var')?get_query_var('post_type'):'';
		if (is_array($post_type)) $post_type=reset($post_type);
		return $post_type==='product'?'woocommerce_product_search':'search';
	}
	if (function_exists('is_shop') && is_shop()) return 'woocommerce_shop';
	if (function_exists('is_product_category') && is_product_category()) return 'woocommerce_product_category';
	if (function_exists('is_product_tag') && is_product_tag()) return 'woocommerce_product_tag';
	if (function_exists('is_front_page') && is_front_page()) return 'front_page';
	if (function_exists('is_home') && is_home()) return 'posts_home';
	if (function_exists('is_404') && is_404()) return 'not_found';
	if (function_exists('is_singular') && is_singular()) return 'singular';
	if (function_exists('is_post_type_archive') && is_post_type_archive()) return 'post_type_archive';
	if (function_exists('is_category') && is_category()) return 'category_archive';
	if (function_exists('is_tag') && is_tag()) return 'tag_archive';
	if (function_exists('is_tax') && is_tax()) return 'taxonomy_archive';
	if (function_exists('is_author') && is_author()) return 'author_archive';
	if (function_exists('is_date') && is_date()) return 'date_archive';
	if (function_exists('is_archive') && is_archive()) return 'archive';
	return 'other';
}
}

if (!function_exists('hitsteps_wordpress_post_type')) {
function hitsteps_wordpress_post_type()
{
	if ((function_exists('is_product') && is_product())
		|| (function_exists('is_shop') && is_shop())
		|| (function_exists('is_product_category') && is_product_category())
		|| (function_exists('is_product_tag') && is_product_tag())) return 'product';
	$post_type='';
	if (function_exists('get_post_type') && function_exists('get_queried_object_id')) {
		$post_type=get_post_type(get_queried_object_id());
	}
	if ((!is_string($post_type) || $post_type==='') && function_exists('get_query_var')) {
		$post_type=get_query_var('post_type');
		if (is_array($post_type)) $post_type=reset($post_type);
	}
	if (!is_string($post_type)) return '';
	$post_type=strtolower(trim($post_type));
	return preg_match('/\A[a-z0-9_-]{1,64}\z/D',$post_type)?$post_type:'';
}
}

if (!function_exists('hitsteps_wordpress_dimension_value')) {
function hitsteps_wordpress_dimension_value($value)
{
	if (!is_scalar($value)) return '';
	$value=trim((string)$value);
	if ($value==='' || strlen($value)>255 || preg_match('/[\x00-\x1F\x7F]/',$value)) return '';
	return $value;
}
}

if (!function_exists('hitsteps_wordpress_membership_label')) {
function hitsteps_wordpress_membership_label($value)
{
	if (!is_scalar($value)) return '';
	$value=trim((string)$value);
	if (function_exists('wp_strip_all_tags')) $value=wp_strip_all_tags($value);
	$value=preg_replace('/[\x00-\x1F\x7F]/','',$value);
	$value=trim(preg_replace('/\s+/',' ',$value));
	if ($value==='' || strlen($value)>255) return '';
	if (preg_match('/(?:https?:\/\/|ftp:\/\/|www\.|mailto:|tel:)/i',$value) || preg_match('/\S+@\S+/',$value)) return '';
	return $value;
}
}

if (!function_exists('hitsteps_wordpress_membership_active_status')) {
function hitsteps_wordpress_membership_active_status($status)
{
	$status=strtolower(trim((string)$status));
	return $status==='' || in_array($status,array('active','approved','complimentary','current','free_trial','trial'),true);
}
}

if (!function_exists('hitsteps_wordpress_membership_context_result')) {
function hitsteps_wordpress_membership_context_result($level='')
{
	$result=array('customer_type'=>'member');
	$level=hitsteps_wordpress_membership_label($level);
	if ($level!=='') $result['membership_level']=$level;
	return $result;
}
}

if (!function_exists('hitsteps_wordpress_membership_user_id')) {
function hitsteps_wordpress_membership_user_id()
{
	$user_id=function_exists('get_current_user_id')?(int)get_current_user_id():0;
	if ($user_id<=0 && function_exists('wp_get_current_user')) {
		$user=wp_get_current_user();
		$user_id=is_object($user)&&isset($user->ID)?(int)$user->ID:0;
	}
	return $user_id>0?$user_id:0;
}
}

if (!function_exists('hitsteps_wordpress_membership_pmpro')) {
function hitsteps_wordpress_membership_pmpro($user_id)
{
	if (!function_exists('pmpro_getMembershipLevelForUser')) return false;
	$level=pmpro_getMembershipLevelForUser($user_id);
	if (!$level) return false;
	$status=is_object($level)&&isset($level->status)?$level->status:(is_array($level)&&isset($level['status'])?$level['status']:'');
	if (!hitsteps_wordpress_membership_active_status($status)) return false;
	$end=is_object($level)&&isset($level->enddate)?$level->enddate:(is_array($level)&&isset($level['enddate'])?$level['enddate']:'');
	if ($end!=='' && $end!=='0000-00-00 00:00:00') {
		$end_time=strtotime((string)$end);
		if ($end_time!==false && $end_time<time()) return false;
	}
	$name=is_object($level)&&isset($level->name)?$level->name:(is_array($level)&&isset($level['name'])?$level['name']:'');
	return hitsteps_wordpress_membership_context_result($name);
}
}

if (!function_exists('hitsteps_wordpress_membership_woocommerce')) {
function hitsteps_wordpress_membership_woocommerce($user_id)
{
	if (!function_exists('wc_memberships_get_user_memberships')) return false;
	$active_api=function_exists('wc_memberships_is_user_active_member')&&wc_memberships_is_user_active_member($user_id);
	$memberships=wc_memberships_get_user_memberships($user_id);
	if (!is_array($memberships)) return $active_api?hitsteps_wordpress_membership_context_result():false;
	foreach ($memberships as $membership) {
		if (!is_object($membership)) continue;
		$status=method_exists($membership,'get_status')?$membership->get_status():(isset($membership->status)?$membership->status:'');
		if (!hitsteps_wordpress_membership_active_status($status)) continue;
		$plan=method_exists($membership,'get_plan')?$membership->get_plan():null;
		$name=is_object($plan)&&method_exists($plan,'get_name')?$plan->get_name():(is_object($plan)&&isset($plan->name)?$plan->name:'');
		return hitsteps_wordpress_membership_context_result($name);
	}
	return $active_api?hitsteps_wordpress_membership_context_result():false;
}
}

if (!function_exists('hitsteps_wordpress_membership_memberpress')) {
function hitsteps_wordpress_membership_memberpress($user_id)
{
	if (!class_exists('MeprUser')) return false;
	try { $user=new MeprUser($user_id); } catch (Exception $ignore) { return false; }
	if (!is_object($user)||!method_exists($user,'get_active_memberships')) return false;
	$memberships=$user->get_active_memberships();
	if (!is_array($memberships)||count($memberships)===0) return false;
	foreach ($memberships as $membership) {
		$name='';
		if (is_object($membership)) {
			if (method_exists($membership,'get_title')) $name=$membership->get_title();
			elseif (isset($membership->post_title)) $name=$membership->post_title;
		} elseif (is_scalar($membership)&&class_exists('MeprProduct')) {
			try {
				$product=new MeprProduct((int)$membership);
				if (is_object($product)) $name=method_exists($product,'get_title')?$product->get_title():(isset($product->post_title)?$product->post_title:'');
			} catch (Exception $ignore_product) {}
		}
		$result=hitsteps_wordpress_membership_context_result($name);
		if ($result['customer_type']==='member') return $result;
	}
	return hitsteps_wordpress_membership_context_result();
}
}

if (!function_exists('hitsteps_wordpress_membership_rcp')) {
function hitsteps_wordpress_membership_rcp($user_id)
{
	$memberships=array();
	if (function_exists('rcp_get_customer_by_user_id')) {
		$customer=rcp_get_customer_by_user_id($user_id);
		if (is_object($customer)&&method_exists($customer,'get_memberships')) $memberships=$customer->get_memberships();
	}
	if (!$memberships&&function_exists('rcp_get_user_memberships')) $memberships=rcp_get_user_memberships($user_id);
	if (!is_array($memberships)) return false;
	foreach ($memberships as $membership) {
		$status=is_object($membership)&&method_exists($membership,'get_status')?$membership->get_status():(is_array($membership)&&isset($membership['status'])?$membership['status']:(is_object($membership)&&isset($membership->status)?$membership->status:''));
		if (!hitsteps_wordpress_membership_active_status($status)) continue;
		$level_id=is_object($membership)&&method_exists($membership,'get_object_id')?$membership->get_object_id():(is_array($membership)&&isset($membership['object_id'])?$membership['object_id']:(is_object($membership)&&isset($membership->object_id)?$membership->object_id:0));
		$name='';
		if ($level_id&&function_exists('rcp_get_membership_level')) {
			$level=rcp_get_membership_level((int)$level_id);
			$name=is_object($level)&&isset($level->name)?$level->name:(is_array($level)&&isset($level['name'])?$level['name']:'');
		}
		$result=hitsteps_wordpress_membership_context_result($name);
		if ($result['customer_type']==='member') return $result;
	}
	return false;
}
}

if (!function_exists('hitsteps_wordpress_membership_pms')) {
function hitsteps_wordpress_membership_pms($user_id)
{
	if (!function_exists('pms_get_member_subscriptions')) return false;
	$subscriptions=pms_get_member_subscriptions($user_id);
	if (!is_array($subscriptions)) return false;
	foreach ($subscriptions as $subscription) {
		$status=is_array($subscription)&&isset($subscription['status'])?$subscription['status']:(is_object($subscription)&&isset($subscription->status)?$subscription->status:'');
		if (!hitsteps_wordpress_membership_active_status($status)) continue;
		$plan_id=is_array($subscription)&&isset($subscription['subscription_plan_id'])?$subscription['subscription_plan_id']:(is_object($subscription)&&isset($subscription->subscription_plan_id)?$subscription->subscription_plan_id:0);
		$name='';
		if ($plan_id&&function_exists('pms_get_subscription_plan')) {
			$plan=pms_get_subscription_plan((int)$plan_id);
			$name=is_object($plan)&&isset($plan->name)?$plan->name:(is_array($plan)&&isset($plan['name'])?$plan['name']:'');
		}
		$result=hitsteps_wordpress_membership_context_result($name);
		if ($result['customer_type']==='member') return $result;
	}
	return false;
}
}

if (!function_exists('hitsteps_wordpress_membership_s2member')) {
function hitsteps_wordpress_membership_s2member($user_id)
{
	if (!function_exists('get_user_meta')) return false;
	$role=get_user_meta($user_id,'s2member_access_role',true);
	if (!is_scalar($role)||!preg_match('/^s2member_level([0-9]+)$/i',(string)$role,$matches)) return false;
	return hitsteps_wordpress_membership_context_result('Level '.(int)$matches[1]);
}
}

if (!function_exists('hitsteps_wordpress_membership_context')) {
function hitsteps_wordpress_membership_context()
{
	$user_id=hitsteps_wordpress_membership_user_id();
	if ($user_id<=0) return array();
	$providers=array(
		'hitsteps_wordpress_membership_woocommerce',
		'hitsteps_wordpress_membership_pmpro',
		'hitsteps_wordpress_membership_memberpress',
		'hitsteps_wordpress_membership_rcp',
		'hitsteps_wordpress_membership_pms',
		'hitsteps_wordpress_membership_s2member'
	);
	foreach ($providers as $provider) {
		$result=call_user_func($provider,$user_id);
		if (is_array($result)&&!empty($result['customer_type'])) break;
	}
	if (!isset($result)||!is_array($result)) $result=array();
	if (function_exists('apply_filters')) $result=apply_filters('hitsteps_wordpress_membership_context',$result,$user_id);
	return is_array($result)?$result:array();
}
}

if (!function_exists('hitsteps_wordpress_dimensions')) {
function hitsteps_wordpress_dimensions()
{
	$dimensions=array(
		'wp_page_type'=>hitsteps_wordpress_page_type(),
		'wp_auth_state'=>(function_exists('is_user_logged_in') && is_user_logged_in())?'authenticated':'anonymous',
	);
	$post_type=hitsteps_wordpress_post_type();
	if ($post_type!=='') $dimensions['wp_post_type']=$post_type;
	if (function_exists('get_locale')) $dimensions['wp_locale']=get_locale();
	if (function_exists('wp_is_block_theme')) $dimensions['wp_theme_type']=wp_is_block_theme()?'block':'classic';
	$membership=hitsteps_wordpress_membership_context();
	foreach (array('customer_type'=>'customer_type','membership_level'=>'membership_level') as $key=>$context_key) {
		if (isset($membership[$context_key])) {
			$value=hitsteps_wordpress_membership_label($membership[$context_key]);
			if ($value!=='') $dimensions[$key]=$value;
		}
	}
	/* Site filters remain the final authority and can replace or clear a mapped
	 * provider value. Provider identifiers, user IDs, roles, and subscription
	 * metadata are never sent as Dimensions. */
	if (function_exists('apply_filters')) {
		foreach (array('customer_type'=>'hitsteps_wordpress_customer_type','membership_level'=>'hitsteps_wordpress_membership_level') as $key=>$hook) {
			$value=hitsteps_wordpress_dimension_value(apply_filters($hook,isset($dimensions[$key])?$dimensions[$key]:''));
			if ($value!=='') $dimensions[$key]=$value;
			elseif (isset($dimensions[$key])) unset($dimensions[$key]);
		}
	}
	if (function_exists('apply_filters')) $dimensions=apply_filters('hitsteps_wordpress_dimensions',$dimensions);
	return is_array($dimensions)?$dimensions:array();
}
}

if (!function_exists('hitsteps_wordpress_dimensions_json')) {
function hitsteps_wordpress_dimensions_json()
{
	$clean=array();
	foreach (hitsteps_wordpress_dimensions() as $key=>$value) {
		$key=strtolower(trim((string)$key));
		if (!preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D',$key)) continue;
		$value=hitsteps_wordpress_dimension_value($value);
		if ($value==='') continue;
		$clean[$key]=$value;
		if (count($clean)>=8) break;
	}
	$flags=0;
	if (defined('JSON_HEX_TAG')) $flags|=JSON_HEX_TAG;
	if (defined('JSON_HEX_AMP')) $flags|=JSON_HEX_AMP;
	if (defined('JSON_HEX_APOS')) $flags|=JSON_HEX_APOS;
	if (defined('JSON_HEX_QUOT')) $flags|=JSON_HEX_QUOT;
	$json=function_exists('wp_json_encode')?wp_json_encode($clean,$flags):json_encode($clean,$flags);
	return is_string($json)&&$json!==''?$json:'{}';
}
}

?>
