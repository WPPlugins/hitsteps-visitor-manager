<?php
if (!defined('ABSPATH')) {
	exit;
}

// Optional site-brand context: standalone WordPress has no website bootstrap.
function hitsteps_demo_welcome_available($option) {
	global $rebranding, $rebrand;
	if (!current_user_can('manage_options') || !empty($option['code']) || !empty($rebranding)) {
		return false;
	}
	$signup_disabled = function_exists('hitsteps_rebrand_value')
		? hitsteps_rebrand_value($rebrand, 'disablesignup', 0)
		: (is_array($rebrand) && isset($rebrand['disablesignup']) ? $rebrand['disablesignup'] : 0);
	return round((float) $signup_disabled) == 0;
}

function hitsteps_demo_welcome($option) {
	if (!hitsteps_demo_welcome_available($option)) {
		return;
	}
	?>
	<div class="hitsteps-demo-welcome">
		<p><?php echo wp_kses(__('Explore a made-up shop with example visitors. No signup needed. This demo does not show traffic from your website.', 'hitsteps-visitor-manager'), array()); ?></p>
		<p><a class="button" href="https://www.hitsteps.com/godview/demo/" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__('Try Godview with example data', 'hitsteps-visitor-manager'), array()); ?></a></p>
	</div>
	<?php
}
