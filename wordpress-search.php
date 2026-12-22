<?php

if (!defined('ABSPATH')) {
    exit;
}


/*
 * Browser-side internal search coverage (5.98).
 *
 * Classic WordPress searches are already carried by the page request's
 * `?s=`/MySearch value.  This small adapter covers searches which never cause
 * a navigation, such as the WordPress REST API, WooCommerce Blocks Store API,
 * and search-like admin-ajax/wc-ajax requests.
 */

if (!function_exists('hitsteps_wordpress_search_enabled')) {
function hitsteps_wordpress_search_enabled() {
	if (function_exists('is_admin') && is_admin()) return false;
	if (!function_exists('get_hst_conf')) return false;
	$option=get_hst_conf();
	return is_array($option) && !empty($option['code']);
}

function hitsteps_wordpress_search_enqueue() {
	if (!hitsteps_wordpress_search_enabled() || !function_exists('wp_enqueue_script')) return;
	$asset_url=plugins_url('wordpress-search.js',__FILE__);
	wp_enqueue_script('hitsteps-wordpress-search',$asset_url,array(),'5.98',true);
}
add_action('wp_enqueue_scripts','hitsteps_wordpress_search_enqueue',32);
}

?>
