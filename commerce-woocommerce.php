<?php

if (!defined('ABSPATH')) {
    exit;
}
// The compatibility escapers apply the same output-context filtering on older WordPress releases.
// phpcs:set WordPress.Security.EscapeOutput customEscapingFunctions[] hitsteps_wp_escape_attr,hitsteps_wp_escape_text,hitsteps_wp_escape_url,hitsteps_wp_javascript_string,hitsteps_wp_safe_post,hitsteps_commerce_woo_browser_inline_json,hitsteps_wordpress_dimensions_json
require_once dirname(__FILE__) . '/wordpress-compat.php';



/*
 * Hitsteps Commerce for WooCommerce (ECOM-150).
 *
 * This sender is inert until an exact per-blog credential/coverage option is
 * installed by the Hitsteps Commerce setup flow. It uses WooCommerce CRUD
 * objects only, never enumerates existing orders, and keeps each blog's
 * credential, outbox, privacy fence, and schedule isolated.
 */

if (!defined('HITSTEPS_COMMERCE_WOO_SCHEMA_VERSION')) define('HITSTEPS_COMMERCE_WOO_SCHEMA_VERSION','2');
if (!defined('HITSTEPS_COMMERCE_WOO_ENDPOINT')) define('HITSTEPS_COMMERCE_WOO_ENDPOINT','https://www.hitsteps.com/api/commerce-woocommerce.php');
if (!defined('HITSTEPS_COMMERCE_WOO_PATH')) define('HITSTEPS_COMMERCE_WOO_PATH','/api/commerce-woocommerce.php');
if (!defined('HITSTEPS_COMMERCE_WOO_MAX_BODY')) define('HITSTEPS_COMMERCE_WOO_MAX_BODY',524288);
if (!defined('HITSTEPS_COMMERCE_WOO_MAX_RESPONSE')) define('HITSTEPS_COMMERCE_WOO_MAX_RESPONSE',65536);
if (!defined('HITSTEPS_COMMERCE_WOO_MAX_ITEMS')) define('HITSTEPS_COMMERCE_WOO_MAX_ITEMS',250);
if (!defined('HITSTEPS_COMMERCE_WOO_MAX_REFUNDS')) define('HITSTEPS_COMMERCE_WOO_MAX_REFUNDS',100);
if (!defined('HITSTEPS_COMMERCE_WOO_MAX_ATTEMPTS')) define('HITSTEPS_COMMERCE_WOO_MAX_ATTEMPTS',12);

function hitsteps_commerce_woo_declare_hpos_compatibility() {
	if (class_exists('\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil') && defined('HITSTEPS_COMMERCE_PLUGIN_FILE')) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables',HITSTEPS_COMMERCE_PLUGIN_FILE,true);
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks',HITSTEPS_COMMERCE_PLUGIN_FILE,true);
	}
}
add_action('before_woocommerce_init','hitsteps_commerce_woo_declare_hpos_compatibility');

function hitsteps_commerce_woo_blog_id() {
	return function_exists('get_current_blog_id') ? get_current_blog_id() : 1;
}

function hitsteps_commerce_woo_table($kind='outbox') {
	global $wpdb;
	return $wpdb->prefix.($kind==='privacy'?'hitsteps_commerce_privacy':'hitsteps_commerce_outbox');
}

function hitsteps_commerce_woo_install_blog() {
	global $wpdb;
	if (!function_exists('dbDelta')) require_once ABSPATH.'wp-admin/includes/upgrade.php';
	$outbox=hitsteps_commerce_woo_table('outbox');
	$privacy=hitsteps_commerce_woo_table('privacy');
	if (method_exists($wpdb,'get_charset_collate')) $charset=$wpdb->get_charset_collate();
	else {
		$charset=!empty($wpdb->charset)?'DEFAULT CHARACTER SET '.$wpdb->charset:'';
		if (!empty($wpdb->collate)) $charset.=' COLLATE '.$wpdb->collate;
	}
	$sql="CREATE TABLE {$outbox} (
	 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	 event_id varchar(191) NOT NULL,
	 body_hash char(64) NOT NULL,
	 signal_kind varchar(32) NOT NULL,
	 order_id bigint(20) unsigned NOT NULL,
	 refund_id bigint(20) unsigned NOT NULL DEFAULT 0,
	 privacy_version bigint(20) unsigned NOT NULL DEFAULT 0,
	 payload longtext NOT NULL,
	 state tinyint(3) unsigned NOT NULL DEFAULT 0,
	 attempts smallint(5) unsigned NOT NULL DEFAULT 0,
	 available_at bigint(20) unsigned NOT NULL DEFAULT 0,
	 locked_until bigint(20) unsigned NOT NULL DEFAULT 0,
	 lock_token char(32) NOT NULL DEFAULT '',
	 last_error varchar(64) NOT NULL DEFAULT '',
	 created_at bigint(20) unsigned NOT NULL,
	 delivered_at bigint(20) unsigned NOT NULL DEFAULT 0,
	 PRIMARY KEY  (id),
	 UNIQUE KEY event_id (event_id),
	 KEY body_hash (body_hash),
	 KEY due (state,available_at,locked_until,id),
	 KEY order_privacy (order_id,privacy_version,state,id),
	 KEY retention (state,delivered_at,created_at,id)
	) {$charset};
	CREATE TABLE {$privacy} (
	 order_id bigint(20) unsigned NOT NULL,
	 privacy_version bigint(20) unsigned NOT NULL,
	 fenced_at bigint(20) unsigned NOT NULL,
	 PRIMARY KEY  (order_id),
	 KEY fenced_at (fenced_at,order_id)
	) {$charset};";
	dbDelta($sql);
	update_option('hitsteps_commerce_woo_schema_version',HITSTEPS_COMMERCE_WOO_SCHEMA_VERSION,false);
}

function hitsteps_commerce_woo_activate($network_wide=false) {
	if (function_exists('is_multisite') && is_multisite() && $network_wide && function_exists('get_sites') && function_exists('switch_to_blog') && function_exists('restore_current_blog')) {
		$sites=get_sites(array('fields'=>'ids','number'=>0));
		foreach ($sites as $blog_id) {
			switch_to_blog($blog_id);
			hitsteps_commerce_woo_install_blog();
			restore_current_blog();
		}
	} else hitsteps_commerce_woo_install_blog();
}

function hitsteps_commerce_woo_upgrade() {
	$config=get_option('hitsteps_commerce_woocommerce',false);
	$installed=(string)get_option('hitsteps_commerce_woo_schema_version','');
	if (($config!==false || $installed!=='') && $installed!==HITSTEPS_COMMERCE_WOO_SCHEMA_VERSION) hitsteps_commerce_woo_install_blog();
	if ($config!==false) hitsteps_commerce_woo_schedule_recurring();
}
add_action('admin_init','hitsteps_commerce_woo_upgrade',20);

function hitsteps_commerce_woo_new_site($new_site) {
	$blog_id=is_object($new_site) && isset($new_site->blog_id)?(int)$new_site->blog_id:(int)$new_site;
	if ($blog_id<=0 || !function_exists('switch_to_blog') || !function_exists('restore_current_blog')) return;
	switch_to_blog($blog_id);
	hitsteps_commerce_woo_install_blog();
	restore_current_blog();
}
add_action('wp_initialize_site','hitsteps_commerce_woo_new_site',20,1);

function hitsteps_commerce_woo_cleanup_blog() {
	global $wpdb;
	foreach (array(hitsteps_commerce_woo_table('outbox'),hitsteps_commerce_woo_table('privacy')) as $table) {
        if (preg_match('/\A[A-Za-z0-9_]+\z/D', $table) !== 1) {
            continue;
        }
        if (method_exists($wpdb, 'has_cap') && $wpdb->has_cap('identifier_placeholders')) {
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The has_cap() branch above limits %i to wpdb versions that implement it.
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The identifier is a core table prefix plus a fixed suffix and only ASCII letters, digits and underscores passed validation. Legacy wpdb lacks %i.
            $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
        }
	}
	delete_option('hitsteps_commerce_woo_schema_version');
	delete_option('hitsteps_commerce_woocommerce');
	wp_clear_scheduled_hook('hitsteps_commerce_woo_process_outbox');
}

function hitsteps_commerce_woo_uninstall() {
	if (function_exists('is_multisite') && is_multisite() && function_exists('get_sites') && function_exists('switch_to_blog') && function_exists('restore_current_blog')) {
		$sites=get_sites(array('fields'=>'ids','number'=>0));
		foreach ($sites as $blog_id) {
			switch_to_blog($blog_id);
			hitsteps_commerce_woo_cleanup_blog();
			restore_current_blog();
		}
	} else hitsteps_commerce_woo_cleanup_blog();
}

function hitsteps_commerce_woo_uninitialize_site($old_site) {
	$blog_id=is_object($old_site) && isset($old_site->blog_id)?(int)$old_site->blog_id:(int)$old_site;
	if ($blog_id<=0 || !function_exists('switch_to_blog') || !function_exists('restore_current_blog')) return;
	switch_to_blog($blog_id);
	hitsteps_commerce_woo_cleanup_blog();
	restore_current_blog();
}
add_action('wp_uninitialize_site','hitsteps_commerce_woo_uninitialize_site',5,1);

function hitsteps_commerce_woo_drop_tables($tables,$blog_id=0) {
	global $wpdb;
	$prefix=$blog_id>0?$wpdb->get_blog_prefix((int)$blog_id):$wpdb->prefix;
	$tables[]=$prefix.'hitsteps_commerce_outbox';
	$tables[]=$prefix.'hitsteps_commerce_privacy';
	return array_values(array_unique($tables));
}
add_filter('wpmu_drop_tables','hitsteps_commerce_woo_drop_tables',10,2);

function hitsteps_commerce_woo_schedule_recurring() {
	if (function_exists('as_next_scheduled_action') && function_exists('as_schedule_recurring_action')) {
		if (!as_next_scheduled_action('hitsteps_commerce_woo_process_outbox',array(),'hitsteps-commerce')) {
			as_schedule_recurring_action(time()+60,300,'hitsteps_commerce_woo_process_outbox',array(),'hitsteps-commerce',true);
		}
	} elseif (!wp_next_scheduled('hitsteps_commerce_woo_process_outbox')) {
		wp_schedule_event(time()+60,'hitsteps_commerce_five_minutes','hitsteps_commerce_woo_process_outbox');
	}
}

function hitsteps_commerce_woo_cron_schedules($schedules) {
	if (!isset($schedules['hitsteps_commerce_five_minutes'])) $schedules['hitsteps_commerce_five_minutes']=array('interval'=>300,'display'=>'Hitsteps Commerce every five minutes');
	return $schedules;
}
add_filter('cron_schedules','hitsteps_commerce_woo_cron_schedules');

function hitsteps_commerce_woo_config() {
	$value=get_option('hitsteps_commerce_woocommerce',array());
	if (!is_array($value)) return false;
	$required=array('enabled','site_id','provider_account_id','key_id','secret','activated_at');
	foreach ($required as $field) if (!isset($value[$field])) return false;
	$value['site_id']=(int)$value['site_id'];
	$value['enabled']=(int)$value['enabled'];
	$value['activated_at']=(int)$value['activated_at'];
	if ($value['enabled']!==1 || $value['site_id']<=0 || $value['activated_at']<=0 || $value['activated_at']>time()+300
		|| !is_string($value['provider_account_id']) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/#-]{0,190}$/D',$value['provider_account_id'])
		|| !is_string($value['key_id']) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D',$value['key_id'])
		|| !is_string($value['secret']) || strlen($value['secret'])<32 || strlen($value['secret'])>512) return false;
	return $value;
}

function hitsteps_commerce_woo_equals($left,$right) {
	if (!is_string($left) || !is_string($right) || strlen($left)!==strlen($right)) return false;
	$result=0;
	for ($index=0;$index<strlen($left);$index++) $result|=ord($left[$index])^ord($right[$index]);
	return $result===0;
}

function hitsteps_commerce_woo_json($value) {
	$flags=0;
	if (defined('JSON_UNESCAPED_SLASHES')) $flags|=JSON_UNESCAPED_SLASHES;
	if (defined('JSON_UNESCAPED_UNICODE')) $flags|=JSON_UNESCAPED_UNICODE;
	if (function_exists('wp_json_encode')) return wp_json_encode($value,$flags);
	return json_encode($value,$flags);
}

function hitsteps_commerce_woo_ascii_id($value,$maximum=191) {
	if (!is_scalar($value)) return null;
	$value=trim((string)$value);
	return $value!=='' && strlen($value)<=$maximum && preg_match('/^[#A-Za-z0-9][#A-Za-z0-9._:\/#-]*$/D',$value)?$value:null;
}

function hitsteps_commerce_woo_text($value,$maximum) {
	if ($value===null || !is_scalar($value)) return null;
	$value=trim((function_exists('wp_strip_all_tags') ? wp_strip_all_tags((string)$value) : strip_tags((string)$value)));
	if ($value==='' || preg_match('/[\x00-\x1f\x7f]/D',$value)) return null;
	if (function_exists('mb_strcut')) $value=mb_strcut($value,0,$maximum,'UTF-8'); else $value=substr($value,0,$maximum);
	return $value===''?null:$value;
}

function hitsteps_commerce_woo_decimal($value,$allow_zero=true,$absolute=false) {
	if (!is_scalar($value)) return null;
	$value=trim((string)$value);
	if (!preg_match('/^-?(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,6})?$/D',$value)) return null;
	if (substr($value,0,1)==='-') {
		if (!$absolute) return null;
		$value=substr($value,1);
	}
	$parts=explode('.',$value,2);
	$integer=ltrim($parts[0],'0');
	if ($integer==='') $integer='0';
	$fraction=isset($parts[1])?rtrim($parts[1],'0'):'';
	$normalized=$integer.($fraction!==''?'.'.$fraction:'');
	if (!$allow_zero && preg_match('/^0(?:\.0+)?$/D',$normalized)) return null;
	return $normalized;
}

function hitsteps_commerce_woo_time($value) {
	if (!is_object($value) || !method_exists($value,'getTimestamp')) return null;
	$timestamp=(int)$value->getTimestamp();
	return $timestamp>0?gmdate('Y-m-d\TH:i:s\Z',$timestamp):null;
}

function hitsteps_commerce_woo_linkage_allowed() {
	/* Hitsteps policy 2026-09-14: Commerce linkage is essential analytics and
	 * does not depend on the GDPR popup answer. Site owners keep the filter
	 * below to switch linkage off for their own reasons. */
	return apply_filters('hitsteps_commerce_woocommerce_linkage_allowed',true)===true;
}

/*
 * Browser Commerce is deliberately separate from the provider sender above.
 * The provider option is an owner-gated, server-to-server order integration;
 * the browser lane uses the ordinary plugin API key and only sends public
 * product/cart context through the core trackCartChange/trackProductView
 * contract. Core site, entitlement, sender and Hitsteps opt-out gates remain
 * authoritative; mutable popup consent and DNT do not gate Commerce.
 */
function hitsteps_commerce_woo_browser_enabled() {
	if (is_admin() || !function_exists('get_hst_conf') || !function_exists('WC')) return false;
	$option=get_hst_conf();
	return is_array($option) && !empty($option['code']) && (!isset($option['woo']) || (int)$option['woo']!==2);
}

function hitsteps_commerce_woo_browser_inline_json($value) {
	$flags=0;
	foreach (array('JSON_HEX_TAG','JSON_HEX_AMP','JSON_HEX_APOS','JSON_HEX_QUOT','JSON_UNESCAPED_SLASHES','JSON_UNESCAPED_UNICODE') as $constant) {
		if (defined($constant)) $flags|=constant($constant);
	}
	if (function_exists('wp_json_encode')) return wp_json_encode($value,$flags);
	return json_encode($value,$flags);
}

function hitsteps_commerce_woo_browser_category($product) {
	if (!is_object($product) || !method_exists($product,'get_category_ids')) return null;
	$names=array();
	foreach ((array)$product->get_category_ids() as $id) {
		$term=get_term((int)$id,'product_cat');
		if ($term && !is_wp_error($term)) {
			$name=hitsteps_commerce_woo_text($term->name,80);
			if ($name!==null) $names[]=$name;
		}
		if (count($names)>=3) break;
	}
	if (!$names) return null;
	return hitsteps_commerce_woo_text(implode(' / ',$names),255);
}

function hitsteps_commerce_woo_browser_product($product,$quantity='1',$line_total=null) {
	if (!is_object($product) || !method_exists($product,'get_id')) return false;
	$product_id=(int)$product->get_id();
	$name=method_exists($product,'get_name')?hitsteps_commerce_woo_text($product->get_name(),255):null;
	if ($product_id<=0 || $name===null) return false;
	$is_variation=method_exists($product,'is_type')&&$product->is_type('variation');
	$variation_id=$is_variation?$product_id:0;
	if ($is_variation && method_exists($product,'get_parent_id')) {
		$parent_id=(int)$product->get_parent_id();
		if ($parent_id<=0) return false;
		$product_id=$parent_id;
	}
	$item=array('product_id'=>(string)$product_id,'name'=>$name);
	if ($variation_id>0) $item['variant_id']=(string)$variation_id;
	if (method_exists($product,'get_sku')) {
		$sku=hitsteps_commerce_woo_text($product->get_sku(),128);
		if ($sku!==null) $item['sku']=$sku;
	}
	$category=hitsteps_commerce_woo_browser_category($product);
	if ($category!==null) $item['category']=$category;
	$quantity=hitsteps_commerce_woo_decimal($quantity,false,false);
	if ($quantity!==null) $item['quantity']=$quantity;
	$currency=function_exists('get_woocommerce_currency')?strtoupper((string)get_woocommerce_currency()):'';
	$unit=method_exists($product,'get_price')?hitsteps_commerce_woo_decimal($product->get_price(),true,false):null;
	if ($unit!==null && preg_match('/^[A-Z]{3}$/D',$currency)) {
		$item['currency']=$currency;
		$item['unit_amount']=$unit;
		if ($line_total!==null) {
			$total=hitsteps_commerce_woo_decimal($line_total,true,false);
			if ($total!==null) $item['line_total']=$total;
		} elseif ($quantity==='1') {
			$item['line_total']=$unit;
		}
	}
	return $item;
}

function hitsteps_commerce_woo_browser_product_config() {
	if (!function_exists('is_product') || !is_product() || !function_exists('wc_get_product')) return null;
	$product=wc_get_product(function_exists('get_queried_object_id') ? get_queried_object_id() : get_the_ID());
	return $product?hitsteps_commerce_woo_browser_product($product,'1'):null;
}

function hitsteps_commerce_woo_browser_list_products() {
	global $wp_query;
	if (!function_exists('wc_get_product') || !is_object($wp_query) || !isset($wp_query->posts) || !is_array($wp_query->posts)) return array();
	$items=array();
	foreach ($wp_query->posts as $post) {
		$product_id=is_object($post) && isset($post->ID)?(int)$post->ID:(is_scalar($post)?(int)$post:0);
		if ($product_id<=0 && is_object($post) && method_exists($post,'get_id')) $product_id=(int)$post->get_id();
		$product=$product_id>0?wc_get_product($product_id):false;
		$item=$product?hitsteps_commerce_woo_browser_product($product,'1'):false;
		if ($item) $items[]=$item;
		if (count($items)>=50) break;
	}
	return $items;
}

function hitsteps_commerce_woo_browser_list_reference() {
	$path=isset($_SERVER['REQUEST_URI'])?(string)$_SERVER['REQUEST_URI']:'';
	$path=(string)@parse_url($path,PHP_URL_PATH);
	$path=trim(preg_replace('/[^A-Za-z0-9_\/-]+/','-',strtolower($path)),'/-');
	if ($path==='') $path='shop';
	$reference=hitsteps_commerce_woo_ascii_id('woo-list-'.$path,191);
	return $reference===null?'woo-list-shop':$reference;
}

function hitsteps_commerce_woo_browser_enqueue() {
	if (!function_exists('wp_add_inline_script') || !hitsteps_commerce_woo_browser_enabled()) return;
	$asset_url=plugins_url('commerce-woocommerce.js',HITSTEPS_COMMERCE_PLUGIN_FILE);
	wp_enqueue_script('hitsteps-commerce-woocommerce',$asset_url,array(),'5.98',true);
	$is_product_list=function_exists('is_shop') && (is_shop() || (function_exists('is_product_category') && is_product_category()) || (function_exists('is_product_tag') && is_product_tag()) || (function_exists('is_post_type_archive') && is_post_type_archive('product')));
	$config=array(
		'storageNamespace'=>'woo-'.sha1((string)hitsteps_commerce_woo_blog_id().'|'.(function_exists('home_url') ? home_url('/') : rtrim(get_option('home'), '/') . '/')),
		'cartEndpoint'=>function_exists('rest_url')?rest_url('wc/store/v1/cart'):'',
		'productsEndpoint'=>function_exists('rest_url')?rest_url('wc/store/v1/products'):'',
		'isProductList'=>(bool)$is_product_list,
		'isProduct'=>function_exists('is_product')&&is_product(),
		'isCart'=>function_exists('is_cart')&&is_cart(),
		'isCheckout'=>function_exists('is_checkout')&&is_checkout()&&!(function_exists('is_order_received_page')&&is_order_received_page()),
		'isOrderReceived'=>function_exists('is_order_received_page')&&is_order_received_page(),
		'listReference'=>hitsteps_commerce_woo_browser_list_reference(),
		'listName'=>function_exists('wp_get_document_title')?wp_get_document_title():'Shop',
		'listProducts'=>$is_product_list?hitsteps_commerce_woo_browser_list_products():array(),
		'product'=>hitsteps_commerce_woo_browser_product_config(),
		'currency'=>function_exists('get_woocommerce_currency')?strtoupper((string)get_woocommerce_currency()):'USD'
	);
	wp_add_inline_script('hitsteps-commerce-woocommerce','window.hitstepsWooCommerce='.hitsteps_commerce_woo_browser_inline_json($config).';','before');
}
add_action('wp_enqueue_scripts','hitsteps_commerce_woo_browser_enqueue',31);

function hitsteps_commerce_woo_browser_thankyou($order_id) {
	if (!hitsteps_commerce_woo_browser_enabled() || !function_exists('wc_get_order')) return;
	$order=wc_get_order((int)$order_id);
	if (!$order || !method_exists($order,'get_order_number')) return;
	$status=method_exists($order,'get_status')?(string)$order->get_status():'';
	if (in_array($status,array('failed','cancelled'),true)) return;
	$reference=hitsteps_commerce_woo_ascii_id('#'.$order->get_order_number(),64);
	if ($reference===null) return;
	$data=array('orderReference'=>$reference,'checkoutComplete'=>$status!=='' && $status!=='pending');
	if (method_exists($order,'get_meta')) {
		$data['checkoutReference']=hitsteps_commerce_woo_ascii_id($order->get_meta('_hitsteps_commerce_checkout_reference',true));
		$data['journeyReference']=hitsteps_commerce_woo_ascii_id($order->get_meta('_hitsteps_commerce_journey_reference',true),96);
	}
	echo '<script>window.hitstepsWooCommerceThankyou='.hitsteps_commerce_woo_browser_inline_json($data).';</script>';
}
add_action('woocommerce_thankyou','hitsteps_commerce_woo_browser_thankyou',25,1);

function hitsteps_commerce_woo_checkout_reference() {
	if (!function_exists('WC') || !WC() || !WC()->session) return null;
	$value=WC()->session->get('hitsteps_commerce_checkout_reference');
	$order_id=(int)WC()->session->get('hitsteps_commerce_checkout_order_id');
	/* A regular second purchase needs its own checkout. Preserve a pending or
	 * failed payment retry, order-pay and order-received URLs, and old order
	 * metadata. Only a fresh checkout after an established order starts anew. */
	if ($order_id>0 && function_exists('is_checkout') && is_checkout()
		&& !(function_exists('is_order_received_page') && is_order_received_page())
		&& !(function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay'))
		&& function_exists('wc_get_order')) {
		$order=wc_get_order($order_id);
		$rotate=$order && method_exists($order,'get_status') && !in_array($order->get_status(),array('pending','failed'),true);
		/* Woo resumes a pending/failed order only while its cart hash matches.
		 * A changed cart creates a different order and needs a new checkout
		 * identity too; otherwise the earlier order has already claimed it. */
		if (!$rotate && $order && method_exists($order,'get_status') && in_array($order->get_status(),array('pending','failed'),true)
			&& method_exists($order,'has_cart_hash') && method_exists($order,'get_cart_hash')
			&& isset(WC()->cart) && is_object(WC()->cart) && method_exists(WC()->cart,'get_cart_hash')) {
			$cart_hash=WC()->cart->get_cart_hash();
			$order_cart_hash=$order->get_cart_hash();
			if (is_string($cart_hash) && $cart_hash!=='' && is_string($order_cart_hash) && $order_cart_hash!=='') $rotate=!$order->has_cart_hash($cart_hash);
		}
		if ($rotate) {
			$value=null;
			WC()->session->set('hitsteps_commerce_checkout_order_id',0);
		}
	}
	if (hitsteps_commerce_woo_ascii_id($value)!==null) return $value;
	$random=function_exists('wp_generate_uuid4')?wp_generate_uuid4():md5(uniqid((string)wp_rand(0,2147483647),true));
	$value='woo_checkout_'.str_replace('-','',$random);
	WC()->session->set('hitsteps_commerce_checkout_reference',$value);
	return $value;
}

function hitsteps_commerce_woo_checkout_order_processed($order_id,$posted_data=array(),$order=null) {
	if (!function_exists('WC') || !WC() || !WC()->session || !hitsteps_commerce_woo_linkage_allowed()) return;
	if (is_object($order_id)) $order=$order_id;
	elseif (!$order && function_exists('wc_get_order')) $order=wc_get_order((int)$order_id);
	if (!$order || !method_exists($order,'get_meta') || !method_exists($order,'get_id')) return;
	$reference=hitsteps_commerce_woo_ascii_id($order->get_meta('_hitsteps_commerce_checkout_reference',true));
	$current=hitsteps_commerce_woo_ascii_id(WC()->session->get('hitsteps_commerce_checkout_reference'));
	if ($reference!==null && $current!==null && hitsteps_commerce_woo_equals($reference,$current)) WC()->session->set('hitsteps_commerce_checkout_order_id',(int)$order->get_id());
}
add_action('woocommerce_checkout_order_processed','hitsteps_commerce_woo_checkout_order_processed',30,3);
add_action('woocommerce_store_api_checkout_order_processed','hitsteps_commerce_woo_checkout_order_processed',30,1);

function hitsteps_commerce_woo_checkout_fields() {
	static $shown=false;
	if ($shown || hitsteps_commerce_woo_config()===false || !hitsteps_commerce_woo_linkage_allowed()) return;
	$shown=true;
	$reference=hitsteps_commerce_woo_checkout_reference();
	if ($reference===null) return;
	echo '<input type="hidden" name="_hs_commerce_journey_ref" id="_hs_commerce_journey_ref" value="" />';
	echo '<input type="hidden" name="_hs_commerce_checkout_ref" id="_hs_commerce_checkout_ref" value="'.hitsteps_wp_escape_attr($reference).'" />';
	echo '<script>(function(){function hsCommerceWoo(){var j="";try{j=sessionStorage.getItem("_HS_commerce_journey_v1")||"";}catch(e){}var f=document.getElementById("_hs_commerce_journey_ref");if(f&&j)f.value=j;}setTimeout(hsCommerceWoo,1000);setTimeout(hsCommerceWoo,3000);})();</script>';
}
add_action('woocommerce_after_order_notes','hitsteps_commerce_woo_checkout_fields',30);
add_action('woocommerce_pay_order_after_submit','hitsteps_commerce_woo_checkout_fields',30);

function hitsteps_commerce_woo_capture_linkage_values($order,$posted_checkout,$journey) {
	if (!is_object($order) || !method_exists($order,'update_meta_data') || !hitsteps_commerce_woo_linkage_allowed()) return;
	$posted_checkout=hitsteps_commerce_woo_ascii_id($posted_checkout);
	$session_checkout=hitsteps_commerce_woo_checkout_reference();
	if ($posted_checkout===null || $session_checkout===null || !hitsteps_commerce_woo_equals($posted_checkout,$session_checkout)) return;
	$journey=hitsteps_commerce_woo_ascii_id($journey,96);
	if ($journey!==null) $order->update_meta_data('_hitsteps_commerce_journey_reference',$journey);
	$order->update_meta_data('_hitsteps_commerce_checkout_reference',$posted_checkout);
}

function hitsteps_commerce_woo_capture_linkage($order,$data=array()) {
	$checkout=isset($_POST['_hs_commerce_checkout_ref'])?(function_exists('wp_unslash') ? wp_unslash($_POST['_hs_commerce_checkout_ref']) : stripslashes_deep($_POST['_hs_commerce_checkout_ref'])):null;
	$journey=isset($_POST['_hs_commerce_journey_ref'])?(function_exists('wp_unslash') ? wp_unslash($_POST['_hs_commerce_journey_ref']) : stripslashes_deep($_POST['_hs_commerce_journey_ref'])):null;
	hitsteps_commerce_woo_capture_linkage_values($order,$checkout,$journey);
}
add_action('woocommerce_checkout_create_order','hitsteps_commerce_woo_capture_linkage',20,2);

function hitsteps_commerce_woo_inherit_renewal_linkage($renewal_order,$subscription) {
	/* WooCommerce Subscriptions creates renewal orders server-side, without a
	 * browser checkout. A renewal inherits the initiating order's session-bound
	 * references so Hitsteps can attribute it to the same visitor; the server
	 * links such orders by visitor id only and never re-claims the original
	 * checkout journey. Consent, session and privacy rules are unchanged. */
	if (!is_object($renewal_order) || !method_exists($renewal_order,'update_meta_data') || !hitsteps_commerce_woo_linkage_allowed()) return $renewal_order;
	$parent=is_object($subscription)&&method_exists($subscription,'get_parent')?$subscription->get_parent():null;
	if (!is_object($parent) || !method_exists($parent,'get_meta')) return $renewal_order;
	$checkout=hitsteps_commerce_woo_ascii_id($parent->get_meta('_hitsteps_commerce_checkout_reference',true));
	if ($checkout===null) return $renewal_order;
	$journey=hitsteps_commerce_woo_ascii_id($parent->get_meta('_hitsteps_commerce_journey_reference',true),96);
	if ($journey!==null) $renewal_order->update_meta_data('_hitsteps_commerce_journey_reference',$journey);
	$renewal_order->update_meta_data('_hitsteps_commerce_checkout_reference',$checkout);
	$renewal_order->update_meta_data('_hitsteps_commerce_linkage_inherited','1');
	if (method_exists($renewal_order,'save_meta_data')) $renewal_order->save_meta_data();
	return $renewal_order;
}
add_filter('wcs_renewal_order_created','hitsteps_commerce_woo_inherit_renewal_linkage',20,2);

function hitsteps_commerce_woo_blocks_schema() {
	return array(
		'checkout_reference'=>array('type'=>'string','readonly'=>false),
		'journey_reference'=>array('type'=>'string','readonly'=>false)
	);
}

function hitsteps_commerce_woo_blocks_data() {
	return array('checkout_reference'=>'','journey_reference'=>'');
}

function hitsteps_commerce_woo_cart_item_data($cart_item) {
	/* Store API id is the variation ID, not the parent product ID. Keep the
	 * same identity pair as authoritative WooCommerce order lines. */
	return array('product_id'=>(string)(int)$cart_item['product_id'],
		'variant_id'=>!empty($cart_item['variation_id'])?(string)(int)$cart_item['variation_id']:'');
}

function hitsteps_commerce_woo_cart_item_schema() {
	return array(
		'product_id'=>array('type'=>'string','readonly'=>true),
		'variant_id'=>array('type'=>'string','readonly'=>true)
	);
}

function hitsteps_commerce_woo_register_cart_item_data() {
	if (!function_exists('woocommerce_store_api_register_endpoint_data') || !class_exists('\\Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\CartItemSchema')) return;
	woocommerce_store_api_register_endpoint_data(array(
		'endpoint'=>\Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER,
		'namespace'=>'hitsteps-commerce','data_callback'=>'hitsteps_commerce_woo_cart_item_data',
		'schema_callback'=>'hitsteps_commerce_woo_cart_item_schema','schema_type'=>ARRAY_A
	));
}
add_action('woocommerce_blocks_loaded','hitsteps_commerce_woo_register_cart_item_data');

function hitsteps_commerce_woo_register_blocks_data() {
	if (!function_exists('woocommerce_store_api_register_endpoint_data') || !class_exists('\\Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\CheckoutSchema')) return;
	woocommerce_store_api_register_endpoint_data(array(
		'endpoint'=>\Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
		'namespace'=>'hitsteps-commerce','data_callback'=>'hitsteps_commerce_woo_blocks_data',
		'schema_callback'=>'hitsteps_commerce_woo_blocks_schema','schema_type'=>ARRAY_A
	));
}
add_action('woocommerce_blocks_loaded','hitsteps_commerce_woo_register_blocks_data');

function hitsteps_commerce_woo_blocks_assets() {
	if (!function_exists('wp_add_inline_script') || !function_exists('is_checkout') || !is_checkout() || hitsteps_commerce_woo_config()===false || !hitsteps_commerce_woo_linkage_allowed()) return;
	$reference=hitsteps_commerce_woo_checkout_reference();
	if ($reference===null) return;
	$asset_url=plugins_url('commerce-woocommerce-blocks.js',HITSTEPS_COMMERCE_PLUGIN_FILE);
	wp_enqueue_script('hitsteps-commerce-woocommerce-blocks',$asset_url,array('wp-data'),'5.98',true);
	wp_add_inline_script('hitsteps-commerce-woocommerce-blocks','window.hitstepsCommerceWoo='.hitsteps_commerce_woo_json(array('checkoutReference'=>$reference)).';','before');
}
add_action('wp_enqueue_scripts','hitsteps_commerce_woo_blocks_assets',30);

function hitsteps_commerce_woo_capture_blocks_linkage($order,$request) {
	if (!is_object($request) && !is_array($request)) return;
	$extensions=isset($request['extensions'])?$request['extensions']:array();
	$data=is_array($extensions) && isset($extensions['hitsteps-commerce']) && is_array($extensions['hitsteps-commerce'])?$extensions['hitsteps-commerce']:array();
	$checkout=isset($data['checkout_reference'])?$data['checkout_reference']:null;
	$journey=isset($data['journey_reference'])?$data['journey_reference']:null;
	hitsteps_commerce_woo_capture_linkage_values($order,$checkout,$journey);
}
add_action('woocommerce_store_api_checkout_update_order_from_request','hitsteps_commerce_woo_capture_blocks_linkage',20,2);

function hitsteps_commerce_woo_snapshot_line_meta($item,$cart_item_key,$values,$order) {
	if (!is_object($item) || !method_exists($item,'add_meta_data')) return;
	$product=isset($values['data']) && is_object($values['data'])?$values['data']:null;
	if ($product && method_exists($product,'get_sku')) {
		$sku=hitsteps_commerce_woo_text($product->get_sku(),128);
		if ($sku!==null) $item->add_meta_data('_hitsteps_commerce_sku_snapshot',$sku,true);
	}
	if ($product && method_exists($product,'get_category_ids')) {
		$names=array();
		foreach ((array)$product->get_category_ids() as $id) {
			$term=get_term((int)$id,'product_cat');
			if ($term && !is_wp_error($term)) {
				$name=hitsteps_commerce_woo_text($term->name,80);
				if ($name!==null) $names[]=$name;
			}
			if (count($names)>=3) break;
		}
		if ($names) $item->add_meta_data('_hitsteps_commerce_category_snapshot',implode(' / ',$names),true);
	}
}
add_action('woocommerce_checkout_create_order_line_item','hitsteps_commerce_woo_snapshot_line_meta',20,4);

/* The line snapshots are Hitsteps bookkeeping, not order details: keep them off
 * the admin order screen, its item editor and the order preview (emails already
 * hide underscore keys). The stored values are unchanged. */
function hitsteps_commerce_woo_hidden_order_itemmeta($keys) {
	$keys=is_array($keys)?$keys:array();
	foreach (array('_hitsteps_commerce_sku_snapshot','_hitsteps_commerce_category_snapshot') as $key) {
		if (!in_array($key,$keys,true)) $keys[]=$key;
	}
	return $keys;
}
add_filter('woocommerce_hidden_order_itemmeta','hitsteps_commerce_woo_hidden_order_itemmeta');

function hitsteps_commerce_woo_tender($order) {
	$method=is_object($order) && method_exists($order,'get_payment_method')?strtolower((string)$order->get_payment_method()):'';
	$tender='unknown';
	if (in_array($method,array('stripe','woocommerce_payments','authorize_net_cim_credit_card','square_credit_card'),true)) $tender='card';
	elseif (in_array($method,array('paypal','ppcp-gateway','apple_pay','google_pay'),true)) $tender='wallet';
	elseif ($method==='bacs' || $method==='cheque') $tender='bank';
	elseif ($method==='cod') $tender='cash';
	$filtered=apply_filters('hitsteps_commerce_woocommerce_tender_type',$tender,$order);
	return in_array($filtered,array('card','cash','gift_card','bank','wallet','store_credit','other','unknown'),true)?$filtered:'unknown';
}

function hitsteps_commerce_woo_order_items($order,&$complete) {
	$complete=true;
	$out=array();
	$items=$order->get_items('line_item');
	if (count($items)>HITSTEPS_COMMERCE_WOO_MAX_ITEMS) $complete=false;
	$position=0;
	foreach ($items as $item) {
		if ($position>=HITSTEPS_COMMERCE_WOO_MAX_ITEMS) break;
		$line_id=hitsteps_commerce_woo_ascii_id($item->get_id());
		$name=hitsteps_commerce_woo_text($item->get_name(),255);
		$quantity=hitsteps_commerce_woo_decimal($item->get_quantity(),false,false);
		$line_total=hitsteps_commerce_woo_decimal($item->get_total(),true,false);
		if ($line_id===null || $name===null || $quantity===null || $line_total===null) {
			$complete=false;
			continue;
		}
		$product_id=(int)$item->get_product_id();
		$variation_id=(int)$item->get_variation_id();
		$out[]=array(
			'provider_line_id'=>$line_id,'provider_product_id'=>$product_id>0?(string)$product_id:null,
			'provider_variant_id'=>$variation_id>0?(string)$variation_id:null,
			'sku'=>hitsteps_commerce_woo_text($item->get_meta('_hitsteps_commerce_sku_snapshot',true),128),
			'name'=>$name,'category'=>hitsteps_commerce_woo_text($item->get_meta('_hitsteps_commerce_category_snapshot',true),255),
			'quantity'=>$quantity,'unit_amount'=>null,'line_total'=>$line_total,'discount'=>null,
			'tax'=>hitsteps_commerce_woo_decimal($item->get_total_tax(),true,false)
		);
		$position++;
	}
	return $out;
}

function hitsteps_commerce_woo_refunds($order,&$complete,&$latest) {
	$complete=true;
	$out=array();
	$refunds=$order->get_refunds();
	if (count($refunds)>HITSTEPS_COMMERCE_WOO_MAX_REFUNDS) $complete=false;
	$position=0;
	foreach ($refunds as $refund) {
		if ($position>=HITSTEPS_COMMERCE_WOO_MAX_REFUNDS) break;
		if (is_a($refund,'WC_Order_Refund')) {
			$refund=hitsteps_commerce_woo_fresh_object($refund);
			if (!$refund) { $complete=false; break; }
		}
		$id=hitsteps_commerce_woo_ascii_id($refund->get_id());
		$created=hitsteps_commerce_woo_time($refund->get_date_created());
		$amount=hitsteps_commerce_woo_decimal($refund->get_amount(),true,true);
		if ($id===null || $created===null || $amount===null) {
			$complete=false;
			continue;
		}
		if ($latest===null || strcmp($created,$latest)>0) $latest=$created;
		$refunded_payment=method_exists($refund,'get_refunded_payment')?(bool)$refund->get_refunded_payment():false;
		$refund_items=array();
		$items_complete=true;
		$items=$refund->get_items('line_item');
		if (count($items)>HITSTEPS_COMMERCE_WOO_MAX_ITEMS) $items_complete=false;
		$item_position=0;
		foreach ($items as $item) {
			if ($item_position>=HITSTEPS_COMMERCE_WOO_MAX_ITEMS) break;
			$original=hitsteps_commerce_woo_ascii_id($item->get_meta('_refunded_item_id',true));
			$quantity=hitsteps_commerce_woo_decimal($item->get_quantity(),false,true);
			$subtotal=hitsteps_commerce_woo_decimal($item->get_total(),true,true);
			$tax=hitsteps_commerce_woo_decimal($item->get_total_tax(),true,true);
			if ($original===null || $quantity===null || $subtotal===null) {
				$items_complete=false;
				continue;
			}
			$refund_items[]=array('provider_line_id'=>$original,'quantity'=>$quantity,'subtotal'=>$subtotal,'tax'=>$tax,'disposition'=>'unknown');
			$item_position++;
		}
		if (!$items_complete) $complete=false;
		$out[]=array('provider_refund_id'=>$id,'created_at'=>$created,'amount'=>$amount,'refunded_payment'=>$refunded_payment,
			'items_complete'=>$items_complete,'items'=>$refund_items);
		$position++;
	}
	return $out;
}

function hitsteps_commerce_woo_privacy_version($order_id) {
	global $wpdb;
	$table=hitsteps_commerce_woo_table('privacy');
	$value=$wpdb->get_var($wpdb->prepare("SELECT privacy_version FROM {$table} WHERE order_id=%d LIMIT 1",(int)$order_id));
	return $value===null?0:max(0,(int)$value);
}

function hitsteps_commerce_woo_order_payload($order,$signal_kind,$refund_id=0,$deleted=false,$privacy_updated=false,$privacy_version=0) {
	$config=hitsteps_commerce_woo_config();
	if ($config===false || !is_object($order) || !method_exists($order,'get_id')) return array('ok'=>false,'reason'=>'not_ready');
	$order_id=hitsteps_commerce_woo_ascii_id($order->get_id());
	$created=hitsteps_commerce_woo_time($order->get_date_created());
	$updated=hitsteps_commerce_woo_time($order->get_date_modified());
	if ($updated===null) $updated=$created;
	$paid=hitsteps_commerce_woo_time($order->get_date_paid());
	$currency=strtoupper((string)$order->get_currency());
	if ($order_id===null || $created===null || $updated===null || !preg_match('/^[A-Z]{3}$/D',$currency)) return array('ok'=>false,'reason'=>'order_identity_invalid');
	/* Woo is_paid() tests status only: cash-on-delivery may already be
	 * processing while no payment date exists. Keep that order snapshot and
	 * its linkage, without inventing payment evidence or a paid timestamp. */
	$is_paid=(bool)$order->is_paid() && $paid!==null;
	$items_complete=true;
	$items=hitsteps_commerce_woo_order_items($order,$items_complete);
	$returns_complete=true;
	$latest=$updated;
	$refunds=hitsteps_commerce_woo_refunds($order,$returns_complete,$latest);
	if (strcmp($latest,$updated)>0) $updated=$latest;
	$display=hitsteps_commerce_woo_ascii_id('#'.$order->get_order_number(),64);
	$linkage=array('journey_reference'=>null,'checkout_reference'=>null,'inherited'=>false);
	if (!$privacy_updated && $privacy_version===0 && method_exists($order,'get_meta')) {
		$linkage['journey_reference']=hitsteps_commerce_woo_ascii_id($order->get_meta('_hitsteps_commerce_journey_reference',true),96);
		$linkage['checkout_reference']=hitsteps_commerce_woo_ascii_id($order->get_meta('_hitsteps_commerce_checkout_reference',true));
		$linkage['inherited']=$linkage['checkout_reference']!==null && (string)$order->get_meta('_hitsteps_commerce_linkage_inherited',true)==='1';
	}
	$totals=array(
		'order_value'=>hitsteps_commerce_woo_decimal($order->get_total(),true,false),
		'subtotal'=>hitsteps_commerce_woo_decimal($order->get_subtotal(),true,false),'item_total'=>null,
		'discount'=>hitsteps_commerce_woo_decimal($order->get_discount_total(),true,false),
		'tax'=>hitsteps_commerce_woo_decimal($order->get_total_tax(),true,false),
		'shipping'=>hitsteps_commerce_woo_decimal($order->get_shipping_total(),true,false),'duties'=>null,
		'recorded_refunds'=>hitsteps_commerce_woo_decimal($order->get_total_refunded(),true,true)
	);
	if ($totals['order_value']===null || $totals['recorded_refunds']===null) return array('ok'=>false,'reason'=>'order_total_invalid');
	$test=(bool)apply_filters('hitsteps_commerce_woocommerce_order_is_test',false,$order);
	$snapshot=array(
		'contract_version'=>'commerce-woocommerce.v1','mapping_version'=>'woocommerce-adapter-v1',
		'provider_account_id'=>$config['provider_account_id'],'signal_kind'=>$signal_kind,'occurred_at'=>$updated,
		'trigger_refund_id'=>$refund_id>0?(string)$refund_id:null,
		'order'=>array(
			'provider_order_id'=>$order_id,'display_reference'=>$display,'created_at'=>$created,'updated_at'=>$updated,
			'paid_at'=>$paid,'status'=>strtolower((string)$order->get_status()),'is_paid'=>$is_paid,
			'channel'=>(string)$order->get_created_via(),'test'=>$test,'deleted'=>(bool)$deleted,'currency'=>$currency,
			'tender_type'=>hitsteps_commerce_woo_tender($order),'totals'=>$totals,'items_complete'=>$items_complete,
			'returns_complete'=>$returns_complete,'items'=>$items,'refunds'=>$refunds,'linkage'=>$linkage
		)
	);
	$seed=hitsteps_commerce_woo_json($snapshot);
	if (!is_string($seed)) return array('ok'=>false,'reason'=>'json_invalid');
	$event_id='woo/'.hitsteps_commerce_woo_blog_id().'/'.$signal_kind.'/'.$order_id.'/'.hash('sha256',$seed);
	$snapshot=array_merge(array('event_id'=>$event_id),$snapshot);
	$body=hitsteps_commerce_woo_json($snapshot);
	if (!is_string($body) || strlen($body)>HITSTEPS_COMMERCE_WOO_MAX_BODY) return array('ok'=>false,'reason'=>'payload_too_large');
	return array('ok'=>true,'event_id'=>$event_id,'body'=>$body,'body_hash'=>hash('sha256',$body),
		'order_id'=>(int)$order->get_id(),'refund_id'=>(int)$refund_id,'signal_kind'=>$signal_kind,'privacy_version'=>(int)$privacy_version);
}

function hitsteps_commerce_woo_dead_letter($order_id,$signal_kind,$reason,$privacy_version=0) {
	global $wpdb;
	$table=hitsteps_commerce_woo_table('outbox');
	$now=time();
	$reason=preg_replace('/[^a-z0-9_]/','',strtolower((string)$reason));
	if ($reason==='') $reason='serialization_failed';
	$seed='dead|'.hitsteps_commerce_woo_blog_id().'|'.(int)$order_id.'|'.$signal_kind.'|'.$reason.'|'.(int)$privacy_version;
	$hash=hash('sha256',$seed);
	$event='woo/dead/'.hitsteps_commerce_woo_blog_id().'/'.(int)$order_id.'/'.$hash;
	$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$table} (event_id,body_hash,signal_kind,order_id,privacy_version,payload,state,attempts,available_at,last_error,created_at) VALUES (%s,%s,%s,%d,%d,%s,3,0,0,%s,%d)",
		$event,$hash,$signal_kind,(int)$order_id,(int)$privacy_version,'{}',$reason,$now));
}

/* A Woo modified date has whole-second resolution. Distinct hook snapshots
 * need an observation clock, not altered Woo creation/payment/update facts.
 * This function runs under the per-order capture lock. Its finalized bytes
 * are persisted once; delivery/retries never restamp them. */
function hitsteps_commerce_woo_observe_payload($payload,$previous,$observed_us=null) {
	if (empty($payload['ok']) || PHP_INT_SIZE<8) return array('ok'=>false,'reason'=>'observation_clock_unavailable');
	$snapshot=json_decode($payload['body'],true);
	if (!is_array($snapshot)) return array('ok'=>false,'reason'=>'json_invalid');
	$semantic_hash=substr($payload['event_id'],strrpos($payload['event_id'],'/')+1);
	if (is_array($previous) && isset($previous['event_id'],$previous['privacy_version'],$previous['state'])
		&& (int)$previous['privacy_version']===(int)$payload['privacy_version'] && (int)$previous['state']!==3
		&& substr($previous['event_id'],strrpos($previous['event_id'],'/')+1)===$semantic_hash) return array('ok'=>true,'duplicate'=>true);
	$observed_us=$observed_us===null?(int)floor(microtime(true)*1000000):(int)$observed_us;
	$provider_us=(int)strtotime($snapshot['occurred_at'])*1000000;
	$observed_us=max($observed_us,$provider_us);
	if (is_array($previous) && isset($previous['payload'])) {
		$prior=json_decode($previous['payload'],true);
		if (is_array($prior) && isset($prior['occurred_at'])) {
			$fraction=array();
			$previous_us=(int)strtotime($prior['occurred_at'])*1000000;
			if (preg_match('/\.([0-9]{1,6})Z$/D',$prior['occurred_at'],$fraction)) $previous_us+=(int)str_pad($fraction[1],6,'0');
			$observed_us=max($observed_us,$previous_us+1);
		}
	}
	if ($observed_us<=0) return array('ok'=>false,'reason'=>'observation_clock_invalid');
	$snapshot['occurred_at']=gmdate('Y-m-d\TH:i:s',(int)floor($observed_us/1000000)).'.'.sprintf('%06d',$observed_us%1000000).'Z';
	$base=substr($payload['event_id'],0,strrpos($payload['event_id'],'/'));
	$payload['event_id']=$base.'/p'.(int)$payload['privacy_version'].'/o'.$observed_us.'/'.$semantic_hash;
	$snapshot['event_id']=$payload['event_id'];
	$payload['body']=hitsteps_commerce_woo_json($snapshot);
	if (!is_string($payload['body']) || strlen($payload['body'])>HITSTEPS_COMMERCE_WOO_MAX_BODY || strlen($payload['event_id'])>191) return array('ok'=>false,'reason'=>'payload_too_large');
	$payload['body_hash']=hash('sha256',$payload['body']);
	return $payload;
}

function hitsteps_commerce_woo_fresh_object($order) {
	global $wpdb;
	if (!is_object($order) || !method_exists($order,'get_id')) return false;
	$order_id=(int)$order->get_id();
		// wc_get_order may return a request-local object from before another
		// request's save. Build a new CRUD object after targeted cache eviction.
		if (function_exists('clean_post_cache')) clean_post_cache((int)$order_id);
		$store=method_exists($order,'get_data_store')?$order->get_data_store():false;
		$store_class=$store && method_exists($store,'get_current_class_name')?$store->get_current_class_name():'';
		// HPOS cache support varies by Woo version; do not assume it exists on
		// legacy CPT stores or invalidate unrelated orders/store-wide caches.
		if ($store_class!=='' && method_exists($store_class,'clear_cached_data')) $store->clear_cached_data(array((int)$order_id));
		if (function_exists('wp_cache_delete')) {
			wp_cache_delete('order-items-'.(int)$order_id,'orders');
			// Both CPT and HPOS use Woo's line-item tables. Evict only the
			// bounded current line items that order_items() will serialize.
			$item_ids=$wpdb->get_col($wpdb->prepare("SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id=%d AND order_item_type='line_item' ORDER BY order_item_id LIMIT %d",(int)$order_id,HITSTEPS_COMMERCE_WOO_MAX_ITEMS));
			if ($wpdb->last_error!=='') return false;
			foreach ((array)$item_ids as $item_id) {
				wp_cache_delete((int)$item_id,'order_item_meta');
				wp_cache_delete('item-'.(int)$item_id,'order-items');
			}
		}
		$order_class=get_class($order);
		$order=new $order_class((int)$order_id);
	return $order;
}

function hitsteps_commerce_woo_queue_order_locked($order_id,$signal_kind,$refund_id,$order_object,$deleted,$privacy_updated,$capture_lock) {
	global $wpdb;
	// Preserve explicitly supplied pre-delete/erasure objects; otherwise read
	// current CRUD facts, including on a deferred privacy replacement capture.
	$supplied=($deleted||$privacy_updated)&&is_object($order_object);
	$order=$supplied?$order_object:wc_get_order((int)$order_id);
	if (!$order) return false;
	if (!$supplied) $order=hitsteps_commerce_woo_fresh_object($order);
	if (!$order) return false;
	$privacy_version=hitsteps_commerce_woo_privacy_version((int)$order_id);
	$payload=hitsteps_commerce_woo_order_payload($order,$signal_kind,$refund_id,$deleted,$privacy_updated,$privacy_version);
	if (empty($payload['ok'])) {
		hitsteps_commerce_woo_dead_letter($order_id,$signal_kind,$payload['reason'],$privacy_version);
		return false;
	}
	$table=hitsteps_commerce_woo_table('outbox');
	$previous=$wpdb->get_row($wpdb->prepare("SELECT event_id,privacy_version,state,payload FROM {$table} WHERE order_id=%d AND payload<>'{}' ORDER BY id DESC LIMIT 1",(int)$order_id),ARRAY_A);
	if ($wpdb->last_error!=='') return false;
	$payload=hitsteps_commerce_woo_observe_payload($payload,$previous);
	if (empty($payload['ok'])) {
		hitsteps_commerce_woo_dead_letter($order_id,$signal_kind,$payload['reason'],$privacy_version);
		return false;
	}
	if (!empty($payload['duplicate'])) return true;
	$now=time();
	$privacy_table=hitsteps_commerce_woo_table('privacy');
	// An erasure may finish after snapshot construction. Check its generation
	// in the INSERT itself so an already-fenced payload cannot reappear.
	$inserted=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$table} (event_id,body_hash,signal_kind,order_id,refund_id,privacy_version,payload,state,attempts,available_at,created_at) SELECT %s,%s,%s,%d,%d,%d,%s,0,0,%d,%d WHERE IS_USED_LOCK(%s)=CONNECTION_ID() AND COALESCE((SELECT privacy_version FROM {$privacy_table} WHERE order_id=%d),0)=%d",
		$payload['event_id'],$payload['body_hash'],$payload['signal_kind'],$payload['order_id'],$payload['refund_id'],
		$payload['privacy_version'],$payload['body'],$now,$now,$capture_lock,(int)$order_id,$payload['privacy_version']));
	if ($inserted!==1) return false;
	hitsteps_commerce_woo_schedule_recurring();
	if (function_exists('as_enqueue_async_action')) as_enqueue_async_action('hitsteps_commerce_woo_process_outbox',array(),'hitsteps-commerce',true);
	return $inserted!==false;
}

function hitsteps_commerce_woo_queue_order($order_id,$signal_kind='updated',$refund_id=0,$order_object=null,$deleted=false,$privacy_updated=false) {
	global $wpdb;
	if ((int)$order_id<=0 || hitsteps_commerce_woo_config()===false || !function_exists('wc_get_order')) return false;
	if ((string)get_option('hitsteps_commerce_woo_schema_version','')!==HITSTEPS_COMMERCE_WOO_SCHEMA_VERSION) hitsteps_commerce_woo_install_blog();
	$lock='hswoo-capture-'.md5(DB_NAME.'|'.$wpdb->prefix.'|'.(int)$order_id);
	if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$lock))!=='1') {
		hitsteps_commerce_woo_dead_letter($order_id,$signal_kind,'capture_lock_unavailable',hitsteps_commerce_woo_privacy_version((int)$order_id));
		if ($privacy_updated) {
			$table=hitsteps_commerce_woo_table('outbox');
			// State 4 is a capture retry, never a deliverable private payload.
			$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=4,available_at=%d WHERE order_id=%d AND signal_kind='privacy_updated' AND state=3 AND last_error='capture_lock_unavailable' AND payload='{}'",time()+60,(int)$order_id));
			hitsteps_commerce_woo_schedule_recurring();
		}
		return false;
	}
	try {
		$result=hitsteps_commerce_woo_queue_order_locked($order_id,$signal_kind,$refund_id,$order_object,$deleted,$privacy_updated,$lock);
	} catch (Exception $error) {
		$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
		throw $error;
	}
	$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
	return $result;
}

function hitsteps_commerce_woo_hook_created($order_id) { hitsteps_commerce_woo_queue_order($order_id,'created'); }
function hitsteps_commerce_woo_hook_updated($order_id) { hitsteps_commerce_woo_queue_order($order_id,'updated'); }
function hitsteps_commerce_woo_hook_status($order_id,$old_status,$new_status,$order) { hitsteps_commerce_woo_queue_order($order_id,'updated',0,$order); }
function hitsteps_commerce_woo_hook_paid($order_id) { hitsteps_commerce_woo_queue_order($order_id,'paid'); }
function hitsteps_commerce_woo_hook_cancelled($order_id) { hitsteps_commerce_woo_queue_order($order_id,'cancelled'); }
function hitsteps_commerce_woo_hook_refunded($order_id,$refund_id) { hitsteps_commerce_woo_queue_order($order_id,'refund_created',$refund_id); }
function hitsteps_commerce_woo_hook_refund_created($refund_id,$args=array()) {
	$refund=function_exists('wc_get_order')?wc_get_order((int)$refund_id):false;
	if ($refund && method_exists($refund,'get_parent_id')) hitsteps_commerce_woo_queue_order($refund->get_parent_id(),'refund_created',$refund_id);
}
function hitsteps_commerce_woo_hook_before_delete($order_id,$order=null) { hitsteps_commerce_woo_queue_order($order_id,'deleted',0,$order,true,false); }
add_action('woocommerce_new_order','hitsteps_commerce_woo_hook_created',40,1);
add_action('woocommerce_update_order','hitsteps_commerce_woo_hook_updated',40,1);
add_action('woocommerce_order_status_changed','hitsteps_commerce_woo_hook_status',40,4);
add_action('woocommerce_payment_complete','hitsteps_commerce_woo_hook_paid',40,1);
add_action('woocommerce_order_status_cancelled','hitsteps_commerce_woo_hook_cancelled',40,1);
add_action('woocommerce_order_refunded','hitsteps_commerce_woo_hook_refunded',40,2);
add_action('woocommerce_refund_created','hitsteps_commerce_woo_hook_refund_created',40,2);
add_action('woocommerce_before_delete_order','hitsteps_commerce_woo_hook_before_delete',40,2);

function hitsteps_commerce_woo_privacy_fence($order) {
	static $handled=array();
	global $wpdb;
	if (!is_object($order) || !method_exists($order,'get_id')) return;
	$order_id=(int)$order->get_id();
	if ($order_id<=0 || isset($handled[$order_id])) return;
	$handled[$order_id]=true;
	if ((string)get_option('hitsteps_commerce_woo_schema_version','')!==HITSTEPS_COMMERCE_WOO_SCHEMA_VERSION) {
		if (method_exists($order,'delete_meta_data')) {
			$order->delete_meta_data('_hitsteps_commerce_journey_reference');
			$order->delete_meta_data('_hitsteps_commerce_checkout_reference');
			$order->delete_meta_data('_hitsteps_commerce_linkage_inherited');
			if (method_exists($order,'save_meta_data')) $order->save_meta_data();
		}
		return;
	}
	$privacy=hitsteps_commerce_woo_table('privacy');
	$outbox=hitsteps_commerce_woo_table('outbox');
	$now=time();
	$wpdb->query('START TRANSACTION');
	$current=$wpdb->get_var($wpdb->prepare("SELECT privacy_version FROM {$privacy} WHERE order_id=%d FOR UPDATE",$order_id));
	$version=$current===null?1:(int)$current+1;
	$written=$wpdb->query($wpdb->prepare("INSERT INTO {$privacy} (order_id,privacy_version,fenced_at) VALUES (%d,%d,%d) ON DUPLICATE KEY UPDATE privacy_version=VALUES(privacy_version),fenced_at=VALUES(fenced_at)",$order_id,$version,$now));
	if ($written===false) {
		$wpdb->query('ROLLBACK');
		return;
	}
	$redacted='{}';
	$redacted_hash=hash('sha256',$redacted);
	$scrubbed=$wpdb->query($wpdb->prepare("UPDATE {$outbox} SET payload=%s,body_hash=%s,state=3,locked_until=0,lock_token='',last_error='privacy_fenced' WHERE order_id=%d AND privacy_version<%d",
		$redacted,$redacted_hash,$order_id,$version));
	if ($scrubbed===false) {
		$wpdb->query('ROLLBACK');
		return;
	}
	$wpdb->query('COMMIT');
	if (method_exists($order,'delete_meta_data')) {
		$order->delete_meta_data('_hitsteps_commerce_journey_reference');
		$order->delete_meta_data('_hitsteps_commerce_checkout_reference');
		$order->delete_meta_data('_hitsteps_commerce_linkage_inherited');
		if (method_exists($order,'save_meta_data')) $order->save_meta_data();
	}
	hitsteps_commerce_woo_queue_order($order_id,'privacy_updated',0,$order,false,true);
}
add_action('woocommerce_privacy_before_remove_order_personal_data','hitsteps_commerce_woo_privacy_fence',5,1);

function hitsteps_commerce_woo_backoff($attempt) {
	$attempt=max(1,min(12,(int)$attempt));
	$seconds=min(21600,60*(1<<min(8,$attempt-1)));
	return $seconds+wp_rand(0,max(1,(int)floor($seconds/5)));
}

function hitsteps_commerce_woo_claim() {
	global $wpdb;
	$table=hitsteps_commerce_woo_table('outbox');
	$now=time();
	$row=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$table} WHERE state=0 AND available_at<=%d AND (locked_until=0 OR locked_until<%d) ORDER BY available_at,id LIMIT 1",$now,$now),ARRAY_A);
	if (!$row) return false;
	$token=md5(uniqid((string)wp_rand(0,2147483647),true));
	$updated=$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=1,locked_until=%d,lock_token=%s WHERE id=%d AND state=0 AND (locked_until=0 OR locked_until<%d) LIMIT 1",$now+90,$token,(int)$row['id'],$now));
	if ($updated!==1) return false;
	return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND state=1 AND lock_token=%s LIMIT 1",(int)$row['id'],$token),ARRAY_A);
}

function hitsteps_commerce_woo_canonical($config,$timestamp,$event_id,$digest) {
	return "HITSTEPS-COMMERCE-HMAC-SHA256\nhmac-sha256.v1\nPOST\n".HITSTEPS_COMMERCE_WOO_PATH."\nsite:".$config['site_id']."\nkey:".$config['key_id']."\ntimestamp:".$timestamp."\nevent:".$event_id."\nbody-sha256:".$digest."\n";
}

function hitsteps_commerce_woo_deliver($row,$config) {
	$current=hitsteps_commerce_woo_privacy_version((int)$row['order_id']);
	if ($current!==(int)$row['privacy_version']) return array('kind'=>'dead','error'=>'privacy_fenced','scrub'=>true);
	$timestamp=time();
	$digest=hash('sha256',$row['payload']);
	if (!hitsteps_commerce_woo_equals($row['body_hash'],$digest)) return array('kind'=>'dead','error'=>'body_hash_conflict','scrub'=>false);
	$signature='sha256='.hash_hmac('sha256',hitsteps_commerce_woo_canonical($config,$timestamp,$row['event_id'],$digest),$config['secret']);
	$response=wp_remote_post(HITSTEPS_COMMERCE_WOO_ENDPOINT,array(
		'timeout'=>12,'redirection'=>0,'sslverify'=>true,'data_format'=>'body','body'=>$row['payload'],
		'headers'=>array(
			'Content-Type'=>'application/json','X-Hitsteps-Commerce-Version'=>'hmac-sha256.v1',
			'X-Hitsteps-Commerce-Site'=>(string)$config['site_id'],'X-Hitsteps-Commerce-Key-Id'=>$config['key_id'],
			'X-Hitsteps-Commerce-Timestamp'=>(string)$timestamp,'X-Hitsteps-Commerce-Event-Id'=>$row['event_id'],
			'X-Hitsteps-Content-Sha256'=>$digest,'X-Hitsteps-Commerce-Signature'=>$signature
		)
	));
	if (is_wp_error($response)) return array('kind'=>'retry','error'=>'transport_failed','scrub'=>false);
	$status=(int)wp_remote_retrieve_response_code($response);
	$response_body=wp_remote_retrieve_body($response);
	if (!is_string($response_body) || strlen($response_body)>HITSTEPS_COMMERCE_WOO_MAX_RESPONSE) return array('kind'=>'retry','error'=>'unexpected_response','scrub'=>false);
	$decoded=json_decode($response_body,true);
	$result=is_array($decoded) && isset($decoded['result'])?(string)$decoded['result']:'';
	if (($status===200 || $status===202) && in_array($result,array('accepted','duplicate'),true)) return array('kind'=>'delivered','error'=>'','scrub'=>false);
	if ($status===409 || $result==='conflict') return array('kind'=>'dead','error'=>'provider_conflict','scrub'=>false);
	if (in_array($status,array(400,401,403,405,413,415,422),true)) return array('kind'=>'dead','error'=>'request_rejected','scrub'=>false);
	if ($status===429 || $status===404 || $status>=500 || $status===0) return array('kind'=>'retry','error'=>$status===429?'rate_limited':'service_unavailable','scrub'=>false);
	return array('kind'=>'retry','error'=>'unexpected_response','scrub'=>false);
}

function hitsteps_commerce_woo_finish($row,$result) {
	global $wpdb;
	$table=hitsteps_commerce_woo_table('outbox');
	$now=time();
	$attempt=(int)$row['attempts']+1;
	$id=(int)$row['id'];
	$token=(string)$row['lock_token'];
	if (!empty($result['scrub'])) {
		$redacted='{}';
		$wpdb->query($wpdb->prepare("UPDATE {$table} SET payload=%s,body_hash=%s,state=3,attempts=%d,locked_until=0,lock_token='',last_error=%s WHERE id=%d AND state=1 AND lock_token=%s LIMIT 1",
			$redacted,hash('sha256',$redacted),$attempt,$result['error'],$id,$token));
	} elseif ($result['kind']==='delivered') {
		$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=2,attempts=%d,delivered_at=%d,locked_until=0,lock_token='',last_error='' WHERE id=%d AND state=1 AND lock_token=%s LIMIT 1",$attempt,$now,$id,$token));
	} elseif ($result['kind']==='dead' || $attempt>=HITSTEPS_COMMERCE_WOO_MAX_ATTEMPTS) {
		$error=$result['kind']==='dead'?$result['error']:'retry_exhausted';
		$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=3,attempts=%d,locked_until=0,lock_token='',last_error=%s WHERE id=%d AND state=1 AND lock_token=%s LIMIT 1",$attempt,$error,$id,$token));
	} else {
		$available=$now+hitsteps_commerce_woo_backoff($attempt);
		$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=0,attempts=%d,available_at=%d,locked_until=0,lock_token='',last_error=%s WHERE id=%d AND state=1 AND lock_token=%s LIMIT 1",$attempt,$available,$result['error'],$id,$token));
	}
}

function hitsteps_commerce_woo_recover_privacy_captures() {
	global $wpdb;
	if (hitsteps_commerce_woo_config()===false) return;
	$table=hitsteps_commerce_woo_table('outbox');
	$now=time();
	// Reclaim only interrupted capture work, independently of HTTP delivery.
	$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=4,lock_token='',locked_until=0 WHERE state=5 AND locked_until<%d",$now));
	$rows=$wpdb->get_results($wpdb->prepare("SELECT id,order_id,attempts FROM {$table} WHERE state=4 AND available_at<=%d ORDER BY available_at,id LIMIT 2",$now),ARRAY_A);
	foreach ((array)$rows as $row) {
		$token=md5(uniqid((string)wp_rand(0,2147483647),true));
		if ($wpdb->query($wpdb->prepare("UPDATE {$table} SET state=5,lock_token=%s,locked_until=%d WHERE id=%d AND state=4",$token,$now+90,(int)$row['id']))!==1) continue;
		$ok=hitsteps_commerce_woo_queue_order((int)$row['order_id'],'privacy_updated',0,null,false,true);
		$attempt=(int)$row['attempts']+1;
		$state=$ok?2:($attempt>=HITSTEPS_COMMERCE_WOO_MAX_ATTEMPTS?3:4);
		$error=$ok?'privacy_capture_recovered':($state===3?'capture_retry_exhausted':'capture_lock_unavailable');
		$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=%d,attempts=%d,available_at=%d,delivered_at=%d,last_error=%s,lock_token='',locked_until=0 WHERE id=%d AND state=5 AND lock_token=%s",
			$state,$attempt,$now+hitsteps_commerce_woo_backoff($attempt),$ok?$now:0,$error,(int)$row['id'],$token));
	}
}

function hitsteps_commerce_woo_process_outbox() {
	global $wpdb;
	$config=hitsteps_commerce_woo_config();
	if ($config===false) return;
	hitsteps_commerce_woo_recover_privacy_captures();
	$table=hitsteps_commerce_woo_table('outbox');
	$now=time();
	$wpdb->query($wpdb->prepare("UPDATE {$table} SET state=0,lock_token='',locked_until=0,last_error='stale_claim' WHERE state=1 AND locked_until<%d",$now));
	for ($index=0;$index<10;$index++) {
		$row=hitsteps_commerce_woo_claim();
		if (!$row) break;
		hitsteps_commerce_woo_finish($row,hitsteps_commerce_woo_deliver($row,$config));
	}
	$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE state=2 AND delivered_at>0 AND delivered_at<%d ORDER BY id LIMIT 100",$now-604800));
	$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE state=3 AND created_at<%d ORDER BY id LIMIT 100",$now-2592000));
}
add_action('hitsteps_commerce_woo_process_outbox','hitsteps_commerce_woo_process_outbox');

function hitsteps_commerce_woo_dead_letter_notice() {
	if (!current_user_can('manage_options') || hitsteps_commerce_woo_config()===false) return;
	global $wpdb;
	$table=hitsteps_commerce_woo_table('outbox');
	$count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE state=3 AND last_error<>'privacy_fenced'");
	if ($count<=0) return;
	/* translators: %d: Number of order events that need attention. */
	$message = function_exists('_n') ? _n('Hitsteps Commerce has %d order event that needs attention.', 'Hitsteps Commerce has %d order events that need attention.', $count, 'hitsteps-visitor-manager') : '';
	if ($message === '') {
		/* translators: %d: Number of order events that need attention. */
		$message = __('Hitsteps Commerce has %d order events that need attention.', 'hitsteps-visitor-manager');
	}
	echo '<div class="notice notice-error"><p>' . hitsteps_wp_escape_text(sprintf($message, $count)) . '</p></div>';
}
add_action('admin_notices','hitsteps_commerce_woo_dead_letter_notice');

?>
