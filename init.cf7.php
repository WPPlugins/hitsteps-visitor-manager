<?php

if (!defined('ABSPATH')) {
    exit;
}
// The compatibility escapers apply the same output-context filtering on older WordPress releases.
// phpcs:set WordPress.Security.EscapeOutput customEscapingFunctions[] hitsteps_wp_escape_attr,hitsteps_wp_escape_text,hitsteps_wp_escape_url,hitsteps_wp_javascript_string,hitsteps_wp_safe_post,hitsteps_commerce_woo_browser_inline_json,hitsteps_wordpress_dimensions_json
require_once dirname(__FILE__) . '/wordpress-compat.php';



// Register with the form-tag API after Contact Form 7 initializes its manager.
// Earlier Contact Form 7 releases expose the shortcode API instead.
add_action('wpcf7_init', 'contact_form_7_hitsteps_fields');
add_action('plugins_loaded', 'hitsteps_cf7_register_legacy_fields', 11);

function contact_form_7_hitsteps_fields() {
    if (function_exists('wpcf7_add_form_tag')) {
        wpcf7_add_form_tag(array('hitsteps_cf7', 'hitsteps_cf7*'), 'wpcf7_hitsteps_cf7_shortcode_handler', array('name-attr' => true));
    }
}

function hitsteps_cf7_register_legacy_fields() {
    if (!function_exists('wpcf7_add_form_tag') && function_exists('wpcf7_add_shortcode')) {
        wpcf7_add_shortcode(array('hitsteps_cf7', 'hitsteps_cf7*'), 'wpcf7_hitsteps_cf7_shortcode_handler', true);
    }
}

/* Shortcode handler */
function wpcf7_hitsteps_cf7_shortcode_handler( $tag ) {
    if (!$tag) {
        return '';
    }
    $tag = class_exists('WPCF7_FormTag') ? new WPCF7_FormTag($tag) : new WPCF7_Shortcode($tag);
    $html = '<input type="hidden" name="' . hitsteps_wp_escape_attr($tag->name) . '" value="[hitsteps_analytics]" />';

    $vi = $tag->has_option( 'disable_visitor_ip' ) ? '0' : '1';    
    $vb = $tag->has_option( 'disable_visitor_base' ) ? '0' : '1';    
    $vp = $tag->has_option( 'disable_visitor_path' ) ? '0' : '1';    
    $vl = $tag->has_option( 'disable_visitor_link' ) ? '0' : '1';    
    
    $def = 0 ;
    if(isset($tag->values) && is_array($tag->values) && count($tag->values)>0) {
        $def = $tag->values[0];
    }
           
    $atts['class'] = ' hitsteps_cf7' ;
    
    
    $option=get_hst_conf();
	if ($option['code'] !='') {
    $html .= "<input type='hidden' name='_hs_post_data' value='1' />
    <input type='hidden' value='' name='_hs_uid_data' id='_hs_data_uid_auto_fill' />
    <script>
	//Load hitsteps script once page fully loaded.
	function _hs_data_uid_auto_fill_func(){ _hs_uidset=0;var _hs_uid_data_fields = document.getElementsByName('_hs_uid_data');for (_hs_uid_data_i = 0; _hs_uid_data_i < _hs_uid_data_fields.length; _hs_uid_data_i++) {if (_hs_uid_data_fields[_hs_uid_data_i].value !='') {_hs_uidset=1;}}
	if (_hs_uidset==0){var hstc=document.createElement('script');hstc.src='//edgecdn.dev/api/getUID.php?code=".rawurlencode(substr($option['code'],0,32))."'; var htssc = document.getElementsByTagName('script')[0];htssc.parentNode.insertBefore(hstc, htssc);}}
	(function(){setTimeout(function(){ _hs_data_uid_auto_fill_func(); }, 1000);setTimeout(function(){ _hs_data_uid_auto_fill_func(); }, 5000);setTimeout(function(){ _hs_data_uid_auto_fill_func(); }, 10000);})();
	_hs_data_uid_auto_fill_func();
    </script>
                
    ";
    
    

                $html.= "<input type='hidden' name='_hs_data_output_visitor_ip' value='".$vi."' />";
                $html.= "<input type='hidden' name='_hs_data_output_visitor_path' value='".$vp."' />";
                $html.= "<input type='hidden' name='_hs_data_output_visitor_link' value='".$vl."' />";
                $html.= "<input type='hidden' name='_hs_data_output_visitor_base' value='".$vb."' />";
        
     }
     
    return $html ;
}


/* Tag generator */
add_action( 'admin_init', 'wpcf7_add_tag_generator_hitsteps_cf7', 30 );
function wpcf7_add_tag_generator_hitsteps_cf7() {
	if(function_exists('wpcf7_add_tag_generator')) {
	
		wpcf7_add_tag_generator( 'hitsteps_cf7', __( 'Hitsteps Analytics',  'hitsteps-visitor-manager' ), 'wpcf7-tg-pane-hitsteps_cf7', 'wpcf7_tg_pane_hitsteps_cf7' );
	}
}


function wpcf7_tg_pane_hitsteps_cf7( $type = 'hitsteps_cf7' ) {

	if ( ! in_array( $type, array() ) )
		$type = 'hitsteps_cf7';

?>
<div id="wpcf7-tg-pane-<?php echo hitsteps_wp_escape_attr($type); ?>" >
<form action="">
<table>

<tr><td><input type="hidden" name="name" class="tg-name oneline" value='' /></td><td></td></tr>
</table>

<table>


<tr><td><input type="checkbox" name="disable_visitor_ip" class="option" />&nbsp;<?php echo hitsteps_wp_escape_text( __( 'Disable Visitor IP, Name, ISP and Country information', 'hitsteps-visitor-manager' ) ); ?></td></tr>
<tr><td><input type="checkbox" name="disable_visitor_path" class="option" />&nbsp;<?php echo hitsteps_wp_escape_text( __( 'Disable Visitor Viewed Pages Path', 'hitsteps-visitor-manager' ) ); ?></td></tr>
<tr><td><input type="checkbox" name="disable_visitor_link" class="option" />&nbsp;<?php echo hitsteps_wp_escape_text( __( 'Disable Visitor More Information Link', 'hitsteps-visitor-manager' ) ); ?></td></tr>
<tr><td><input type="checkbox" name="disable_visitor_base" class="option" />&nbsp;<?php echo hitsteps_wp_escape_text( __( 'Disable Visitor Base Visits', 'hitsteps-visitor-manager' ) ); ?></td></tr>

<tr><td>
    <?php
    /* translators: %s: The Contact Form 7 mail tag. */
    $mail_tag_help = __( "To use the value input through this field in a mail field, you need to insert the corresponding mail-tag %s into the field on the Mail tab.", 'hitsteps-visitor-manager' );
    ?>
	<p class="description mail-tag" style="background: yellow;"><label for="<?php echo hitsteps_wp_escape_attr( $args['content'] . '-mailtag' ); ?>"><?php echo sprintf( hitsteps_wp_escape_text( $mail_tag_help ), '<strong>[hitsteps_analytics]</strong>' ); ?><input type="text" class="mail-tag code hidden" readonly="readonly" id="<?php echo hitsteps_wp_escape_attr( $args['content'] . '-mailtag' ); ?>" /></label></p>

</td></tr>
</table>






<div class="insert-box">
	<input type="text" name="<?php echo hitsteps_wp_escape_attr($type); ?>" class="tag code" readonly="readonly" onfocus="this.select()" />

	<div class="submitbox">
	<input type="button" class="button button-primary insert-tag" value="<?php echo hitsteps_wp_escape_attr( __( 'Insert Tag', 'hitsteps-visitor-manager' ) ); ?>" />
	</div>


</div>





</form>
</div>
<?php
}






// Add the info to the email
	function hitsteps_wpcf7_before_send_mail($array) {
	global $_POST,$wpdb;

	$_hs_tracking_info='';
	
	 $option=get_hst_conf();
	 
	if (!isset($hitsteps['code'])) $hitsteps['code']='';
	 
	if ($option['code']!=''){
	if (isset($_POST['_hs_post_data'])&&round($_POST['_hs_post_data'])>0){
	
	
	
	$input=array("input_UID"=>round((int)$_POST['_hs_uid_data']),
	"output_visitor_ip"=>round($_POST['_hs_data_output_visitor_ip']),
	"output_visitor_path"=>round($_POST['_hs_data_output_visitor_path']),
	"output_visitor_base"=>round($_POST['_hs_data_output_visitor_base']),
	"output_visitor_link"=>round($_POST['_hs_data_output_visitor_link'])
	);

		if(wpautop($array['body']) == $array['body']) // The email is of HTML type
			$_hs_tracking_info = _hs_contact_form_query($input);
		else
			$_hs_tracking_info = _hs_contact_form_query_plain($input);
			
	
	}
	
	}else{
	$_hs_tracking_info=__("Please enable the Hitsteps API code on the WordPress settings page to enable contact form analytics.",'hitsteps-visitor-manager');
	}

	
		$array['body'] = str_replace('[hitsteps_analytics]', $_hs_tracking_info, $array['body']);
		return $array;
	
	}


add_filter('wpcf7_mail_components', 'hitsteps_wpcf7_before_send_mail');

add_action('wpcf7_mail_sent', 'hitsteps_record_cf7_conversion', 20, 1);

function hitsteps_record_cf7_conversion($contact_form) {
 global $_POST;
 if (!function_exists('hitsteps_wordpress_conversion_event')) return;
 $option=get_hst_conf();
 if ($option['code']=='') return;
 $form_id=(is_object($contact_form)&&method_exists($contact_form,'id'))?round($contact_form->id()):0;
 $uid=isset($_POST['_hs_uid_data'])?round((int)$_POST['_hs_uid_data']):0;
 $unit=isset($_POST['_wpcf7_unit_tag'])?$_POST['_wpcf7_unit_tag']:'';
 $event_key='cf7:'.$form_id.':'.md5($unit.'|'.$uid.'|'.gmdate('YmdHi'));
 hitsteps_wordpress_conversion_event('form_submission',$event_key,$uid,0,'Contact Form 7 form #'.$form_id,'contact-form-7');
}

?>
