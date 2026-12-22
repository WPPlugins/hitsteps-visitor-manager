<?php

if (!defined('ABSPATH')) {
    exit;
}


add_action( 'woocommerce_email_after_order_table', 'add_hitsteps_analytics_to_woo_email', 10, 4 );
add_filter( 'woocommerce_after_order_notes', 'add_hitsteps_analytics_woo_checkout_field' );
add_filter( 'woocommerce_pay_order_after_submit', 'add_hitsteps_analytics_woo_checkout_field' );
add_action( 'woocommerce_checkout_create_order', 'hitsteps_capture_woocommerce_visitor_uid', 10, 2 );
add_action( 'woocommerce_checkout_update_order_meta', 'hitsteps_capture_woocommerce_visitor_uid_legacy', 10, 1 );
add_action( 'woocommerce_before_pay_action', 'hitsteps_capture_woocommerce_pay_visitor_uid', 10, 1 );
add_action( 'woocommerce_blocks_loaded', 'hitsteps_register_woocommerce_blocks_visitor_uid' );
add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'hitsteps_capture_woocommerce_blocks_visitor_uid', 10, 2 );
add_filter( 'rest_pre_dispatch', 'hitsteps_woocommerce_store_api_extension_defaults', 10, 3 );
add_action( 'wp_enqueue_scripts', 'hitsteps_woocommerce_blocks_visitor_uid_assets', 30 );
add_action( 'woocommerce_payment_complete', 'hitsteps_record_woocommerce_conversion', 20, 1 );
add_action( 'woocommerce_order_status_processing', 'hitsteps_record_woocommerce_conversion', 20, 1 );
add_action( 'woocommerce_order_status_completed', 'hitsteps_record_woocommerce_conversion', 20, 1 );

$is_hs_checkout_uid_shown=0;

function hitsteps_capture_woocommerce_visitor_uid( $order, $data=array() ) {
 if (!is_object($order)||!method_exists($order,'update_meta_data')) return;
 if (isset($_POST['_hs_uid_data'])) {
  $uid=round((int)$_POST['_hs_uid_data']);
  if ($uid>0) $order->update_meta_data('_hs_uid_data',$uid);
 }
}

function hitsteps_capture_woocommerce_visitor_uid_legacy( $order_id ) {
 if (isset($_POST['_hs_uid_data'])) {
  $uid=round((int)$_POST['_hs_uid_data']);
  if ($uid>0) update_post_meta($order_id,'_hs_uid_data',$uid);
 }
}

function hitsteps_woocommerce_visitor_uid_value( $value ) {
 if (!is_scalar($value)) return 0;
 $value=trim((string)$value);
 if (!preg_match('/^[0-9]{1,18}$/D',$value)) return 0;
 return (int)$value>0?(int)$value:0;
}

function hitsteps_woocommerce_stored_visitor_uid( $order ) {
 if (!is_object($order)) return 0;
 $uid=0;
 if (method_exists($order,'get_meta')) $uid=hitsteps_woocommerce_visitor_uid_value($order->get_meta('_hs_uid_data',true));
 if ($uid<=0&&method_exists($order,'get_id')&&$order->get_id()>0) $uid=hitsteps_woocommerce_visitor_uid_value(get_post_meta($order->get_id(),'_hs_uid_data',true));
 return $uid;
}

// Orders whose Checkout block submission came from the shopper's browser in
// this request, the Blocks counterpart of the classic _hs_post_data field.
// Bound to the request, should a persistent PHP worker serve several.
function hitsteps_woocommerce_shopper_checkout_order( $order_id, $mark=false ) {
 static $orders=array();
 $order_id=(int)$order_id;
 if ($order_id<=0) return false;
 $request=isset($_SERVER['REQUEST_TIME_FLOAT'])?(string)$_SERVER['REQUEST_TIME_FLOAT']:(isset($_SERVER['REQUEST_TIME'])?(string)$_SERVER['REQUEST_TIME']:'');
 if ($mark) $orders[$order_id]=$request;
 return isset($orders[$order_id])&&$orders[$order_id]===$request;
}

function hitsteps_capture_woocommerce_pay_visitor_uid( $order ) {
 if (!is_object($order)||!method_exists($order,'update_meta_data')||!method_exists($order,'save')||!isset($_POST['_hs_uid_data'])) return;
 $uid=hitsteps_woocommerce_visitor_uid_value($_POST['_hs_uid_data']);
 if ($uid<=0||hitsteps_woocommerce_stored_visitor_uid($order)>0) return;
 $order->update_meta_data('_hs_uid_data',$uid);
 $order->save();
}

function hitsteps_woocommerce_blocks_visitor_uid_schema() {
 return array(
  'post_data'=>array('type'=>'string','readonly'=>false),
  'uid'=>array('type'=>'string','readonly'=>false)
 );
}

function hitsteps_woocommerce_blocks_visitor_uid_data() {
 return array('post_data'=>'','uid'=>'');
}

function hitsteps_register_woocommerce_blocks_visitor_uid() {
 $schema='Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\CheckoutSchema';
 if (!function_exists('woocommerce_store_api_register_endpoint_data')||!class_exists($schema)) return;
 woocommerce_store_api_register_endpoint_data(array(
  'endpoint'=>constant($schema.'::IDENTIFIER'),
  'namespace'=>'hitsteps-visitor','data_callback'=>'hitsteps_woocommerce_blocks_visitor_uid_data',
  'schema_callback'=>'hitsteps_woocommerce_blocks_visitor_uid_schema','schema_type'=>ARRAY_A
 ));
}

// WooCommerce before 8.5 rejects a Store API checkout when a registered
// extension namespace is missing from the request ("extensions >
// hitsteps-commerce is not of type object"), so no Checkout block order can
// be placed. The browser sends Hitsteps' namespaces only when their scripts
// ran; add their empty defaults before WooCommerce validates the request.
// Empty values mean "nothing captured" to both Hitsteps lanes.
function hitsteps_woocommerce_store_api_extension_defaults( $result, $server, $request ) {
 if (!is_object($request)||!method_exists($request,'get_route')||!method_exists($request,'set_param')) return $result;
 if ($request->get_method()==='GET'||!preg_match('#^/wc/store(/v[0-9]+)?/checkout(/|$)#',(string)$request->get_route())) return $result;
 $defaults=array();
 if (function_exists('hitsteps_woocommerce_blocks_visitor_uid_data')) $defaults['hitsteps-visitor']=hitsteps_woocommerce_blocks_visitor_uid_data();
 if (function_exists('hitsteps_commerce_woo_blocks_data')) $defaults['hitsteps-commerce']=hitsteps_commerce_woo_blocks_data();
 $extensions=$request->get_param('extensions');
 if (!is_array($extensions)) $extensions=array();
 $changed=false;
 foreach ($defaults as $namespace=>$data) {
  if (!isset($extensions[$namespace])||!is_array($extensions[$namespace])) {
   $extensions[$namespace]=$data;
   $changed=true;
   continue;
  }
  foreach ($data as $key=>$value) {
   if (!isset($extensions[$namespace][$key])) {
    $extensions[$namespace][$key]=$value;
    $changed=true;
   }
  }
 }
 if ($changed) $request->set_param('extensions',$extensions);
 return $result;
}

function hitsteps_capture_woocommerce_blocks_visitor_uid( $order, $request ) {
 if (!is_object($order)||!method_exists($order,'update_meta_data')||!method_exists($order,'get_id')) return;
 if (!is_object($request)&&!is_array($request)) return;
 $extensions=isset($request['extensions'])?$request['extensions']:array();
 $data=is_array($extensions)&&isset($extensions['hitsteps-visitor'])&&is_array($extensions['hitsteps-visitor'])?$extensions['hitsteps-visitor']:array();
 if (!isset($data['post_data'])||(string)$data['post_data']!=='1') return;
 $option=get_hst_conf();
 if ($option['woo']==2||$option['code']=='') return;
 hitsteps_woocommerce_shopper_checkout_order($order->get_id(),true);
 $uid=isset($data['uid'])?hitsteps_woocommerce_visitor_uid_value($data['uid']):0;
 if ($uid>0) $order->update_meta_data('_hs_uid_data',$uid);
}

function hitsteps_woocommerce_blocks_visitor_uid_assets() {
 if (!function_exists('is_checkout')||!is_checkout()||!function_exists('wp_add_inline_script')) return;
 if ((function_exists('is_order_received_page')&&is_order_received_page())||(function_exists('is_checkout_pay_page')&&is_checkout_pay_page())) return;
 $option=get_hst_conf();
 if ($option['woo']==2||$option['code']=='') return;
 wp_enqueue_script('hitsteps-woocommerce-checkout-visitor',plugins_url('woocommerce-checkout-visitor.js',__FILE__),array(),'6.0.8',true);
 wp_add_inline_script('hitsteps-woocommerce-checkout-visitor','window.hitstepsWooCheckoutVisitor='.json_encode(array('code'=>substr($option['code'],0,32))).';','before');
}

function hitsteps_record_woocommerce_conversion( $order_id ) {
 static $seen=array();
 // An int, not round()'s float: with HPOS, wc_get_order() rejects a float id
 // by throwing inside WooCommerce's status transition, which then skips the
 // New Order and other status emails and every later status hook.
 $order_id=is_scalar($order_id)?(int)$order_id:0;
 if ($order_id<=0||isset($seen[$order_id])) return;
 $seen[$order_id]=1;
 if (!function_exists('hitsteps_wordpress_conversion_event')||!function_exists('get_hst_conf')) return;
 $option=get_hst_conf();
 if ($option['woo']==2||$option['code']=='') return;

 // This optional report must never interrupt WooCommerce's order processing.
 try {
  hitsteps_record_woocommerce_conversion_order($order_id);
 } catch (Exception $e) {
 } catch (Throwable $e) {
 }
}

function hitsteps_record_woocommerce_conversion_order( $order_id ) {
 $order=function_exists('wc_get_order')?wc_get_order($order_id):false;
 if (!$order) return;
 $status=method_exists($order,'get_status')?$order->get_status():'';
 if ($status!='processing'&&$status!='completed') return;
 $uid=0;
 if (method_exists($order,'get_meta')) $uid=round((int)$order->get_meta('_hs_uid_data',true));
 if ($uid<=0) $uid=round((int)get_post_meta($order_id,'_hs_uid_data',true));
 $total=method_exists($order,'get_total')?$order->get_total():0;
 $label='WooCommerce order #'.$order_id;
 hitsteps_wordpress_conversion_event('woocommerce_order','order:'.$order_id,$uid,$total,$label,'woocommerce');
}

 function add_hitsteps_analytics_woo_checkout_field( $fields ) {
 global $is_hs_checkout_uid_shown;
 if ($is_hs_checkout_uid_shown==0){
 	$is_hs_checkout_uid_shown=1;
$option=get_hst_conf();
if ($option['woo']!=2){

if ($option['code'] !='') {

echo  "<input type='hidden' name='_hs_post_data' value='1' />
<input type='hidden' value='' name='_hs_uid_data' id='_hs_data_uid_auto_fill' />
    <script>
                //Load hitsteps script once page fully loaded.
                function _hs_data_uid_auto_fill_func(){
                _hs_uidset=0;
                var _hs_uid_data_fields = document.getElementsByName('_hs_uid_data');
                for (_hs_uid_data_i = 0; _hs_uid_data_i < _hs_uid_data_fields.length; _hs_uid_data_i++) {
				if (_hs_uid_data_fields[_hs_uid_data_i].value !='') {_hs_uidset=1;}
				}
                if (_hs_uidset==0){
                var hstc=document.createElement('script');
				hstc.src='//edgecdn.dev/api/getUID.php?code=".rawurlencode(substr($option['code'],0,32))."';
				var htssc = document.getElementsByTagName('script')[0];
				htssc.parentNode.insertBefore(hstc, htssc);        
				}        
                }
                //load it after 1 second
				(function(){
				setTimeout(function(){ _hs_data_uid_auto_fill_func(); }, 1000);
				})();
                //load it after 3 second
				(function(){
				setTimeout(function(){ _hs_data_uid_auto_fill_func(); }, 3000);
				})();
				//load it after 9 second
				(function(){
				setTimeout(function(){ _hs_data_uid_auto_fill_func(); }, 9000);
				})();
				//load it now first, maybe user is already registered.
				_hs_data_uid_auto_fill_func();
    </script>
    ";

}
}
}
}


function hitsteps_woocommerce_email_context_input( $order, $email=null ) {
 $outputs=array("output_visitor_ip"=>1,	"output_visitor_path"=>1,	"output_visitor_base"=>1,	"output_visitor_link"=>1);
 $order_id=is_object($order)&&method_exists($order,'get_id')?$order->get_id():0;
 $stored=hitsteps_woocommerce_stored_visitor_uid($order);
 $classic=isset($_POST['_hs_post_data'])&&is_scalar($_POST['_hs_post_data'])&&(int)$_POST['_hs_post_data']>0;
 if ($classic||hitsteps_woocommerce_shopper_checkout_order($order_id)) {
  // The shopper's own checkout request: the posted visitor ID, else the one
  // stored on the order, else Hitsteps matches this request's IP and browser.
  $uid=$classic&&isset($_POST['_hs_uid_data'])?hitsteps_woocommerce_visitor_uid_value($_POST['_hs_uid_data']):0;
  if ($uid<=0) $uid=$stored;
  // The classic checkout keeps its 5.98 timing; the Checkout block waits at
  // most 5 s in all, as the shopper is waiting for the Store API response.
  return array("input_UID"=>$uid)+($classic?array():array("query_timeout"=>5,"query_budget"=>5))+$outputs;
 }
 // A later request (payment webhook, return from an off-site gateway, admin
 // resend) is not the shopper's: only the visitor ID stored on the order may
 // identify them, never this request's IP or browser. At most 5 s in all, so
 // a slow Hitsteps API cannot stall a gateway's webhook.
 if ($stored<=0||!is_object($email)||!isset($email->id)||$email->id!=='new_order') return false;
 return array("input_UID"=>$stored,"user_ip"=>'',"user_agent"=>'',"query_timeout"=>5,"query_budget"=>5)+$outputs;
}

function add_hitsteps_analytics_to_woo_email( $order, $is_admin, $plain_text=false, $email=null ) {

 $option=get_hst_conf();
 if ($option['woo']==2) return;

	if ( ! $is_admin ) return;

 if ($option['code']==''){
 echo wp_kses(__("Please enable the Hitsteps API code on the WordPress settings page to enable WooCommerce email analytics.",'hitsteps-visitor-manager'), array());
 return;
 }

	// Optional context must never break WooCommerce's email.
	try {
	$input=hitsteps_woocommerce_email_context_input($order,$email);
	if ($input===false) return;

	if ($plain_text) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce sends this renderer's plain text in a text/plain email.
        echo "\n" . _hs_contact_form_query_plain($input) . "\n";
    }
	else echo "<br>" . hitsteps_wp_safe_post(_hs_contact_form_query($input));
	} catch (Exception $e) {
	} catch (Throwable $e) {
	}
}


?>
