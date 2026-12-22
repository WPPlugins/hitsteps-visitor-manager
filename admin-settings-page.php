<?php
if (!defined('ABSPATH')) {
	exit;
}
// The compatibility escapers apply the same output-context filtering on older WordPress releases.
// phpcs:set WordPress.Security.EscapeOutput customEscapingFunctions[] hitsteps_wp_escape_attr,hitsteps_wp_escape_text,hitsteps_wp_escape_url,hitsteps_wp_javascript_string,hitsteps_wp_safe_post,hitsteps_commerce_woo_browser_inline_json,hitsteps_wordpress_dimensions_json
require_once dirname(__FILE__) . '/wordpress-compat.php';


if (isset($saved) && $saved==1) {
	hst_clean_cache();
}

$hitsteps_connected=($option['code']!='');
$hitsteps_pending_trial=$hitsteps_connected && function_exists('hitsteps_trial_prompt_needed') && hitsteps_trial_prompt_needed($option['code']);
if ($hitsteps_connected) {
	$magicable=0;
}
// HIT-18595: 'unknown' when the saved key matched no Hitsteps website, 'partial' for the 32-character part.
$hitsteps_key_problem=($hitsteps_connected && function_exists('hitsteps_api_key_problem')) ? hitsteps_api_key_problem($option['code']) : '';

$hitsteps_dashboard_url='';
if ($hitsteps_connected) {
	$hitsteps_dashboard_url='https://www.hitsteps.com/login-code.php?code='.rawurlencode($option['code']);
}
$hitsteps_dashboard_preview_url=$hitsteps_connected ? $hitsteps_dashboard_url : 'https://www.hitsteps.com/features.php';

$hitsteps_settings_action=admin_url('options-general.php?page=hitsteps-visitor-manager/hitsteps.php');
$hitsteps_lang=get_bloginfo('language');
if (strpos($hitsteps_lang,'-')>0) {
	$hitsteps_split_lang=explode('-',$hitsteps_lang);
	$hitsteps_lang=$hitsteps_split_lang[0];
}
if ($hitsteps_lang=='') {
	$hitsteps_lang='en';
}
?>

<div class="wrap hitsteps-admin-page">
	<div class="hs-shell">
		<h1 class="screen-reader-text"><?php echo wp_kses(__("Hitsteps settings",'hitsteps-visitor-manager'), array());?></h1>
		<header class="hs-hero">
			<div class="hs-brand">
				<img class="hs-brand-mark" src="<?php echo hitsteps_wp_escape_attr($x.'hitsteps-mark.png'); ?>" width="68" height="68" alt="Hitsteps">
				<div>
					<span class="hs-eyebrow"><?php echo wp_kses(__("Hitsteps for WordPress",'hitsteps-visitor-manager'), array());?></span>
					<h2><?php echo wp_kses(__("See who is on your site right now",'hitsteps-visitor-manager'), array());?></h2>
					<?php if (!$hitsteps_connected) { ?>
					<p><?php echo wp_kses(__("Connect your site in one step. Create your account below and Hitsteps installs the tracking for you. Start a 7-day free trial. Cancel anytime before it ends.",'hitsteps-visitor-manager'), array());?></p>
					<?php } elseif (!$hitsteps_pending_trial && $hitsteps_key_problem==='' && !(isset($saved) && $saved==1) && !(function_exists('hitsteps_expired_notice_not_recording') && hitsteps_expired_notice_not_recording())) { ?>
					<p><?php echo wp_kses(__("Tracking is connected and your dashboard widgets are ready.",'hitsteps-visitor-manager'), array());?></p>
					<?php } ?>
				</div>
			</div>
			<div class="hs-hero-actions">
				<span class="hs-version">v6.0.8</span>
				<?php if ($hitsteps_connected && !$hitsteps_pending_trial) { ?>
					<a class="button hs-hero-button" href="<?php echo hitsteps_wp_escape_attr($hitsteps_dashboard_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Open dashboard",'hitsteps-visitor-manager'), array());?></a>
				<?php } ?>
			</div>
		</header>

		<div class="hs-notices" aria-live="polite">
			<?php if ($hitsteps_key_problem!=='') { ?>
				<div id="hitsteps-key-problem" class="hs-alert hs-alert-error" role="alert">
					<p><?php if (isset($saved) && $saved==1) { ?><strong><?php echo wp_kses(__("Hitsteps settings saved.",'hitsteps-visitor-manager'), array());?></strong> <?php } echo $hitsteps_key_problem==='partial' ? wp_kses(__("This is only the first part of your API key. Paste the full 37-character key from your website settings in Hitsteps to see your visitor stats in WordPress.",'hitsteps-visitor-manager'), array()) : wp_kses(__("We couldn't find a Hitsteps website for this API key, so no visits are recorded yet. Copy the API key from your website settings in Hitsteps and paste it again.",'hitsteps-visitor-manager'), array()); ?></p>
				</div>
			<?php } elseif ($hitsteps_pending_trial) { ?>
				<?php hitsteps_trial_banner(); ?>
			<?php } elseif (isset($saved) && $saved==1) { ?>
				<div id="hitsteps-saved" class="hs-alert hs-alert-success" role="status">
					<p><strong><?php echo wp_kses(__("Hitsteps settings saved.",'hitsteps-visitor-manager'), array());?></strong> <?php if ($hitsteps_connected) { echo wp_kses(__("Tracking is connected and your dashboard widgets are ready.",'hitsteps-visitor-manager'), array()); } else { echo wp_kses(__("Connect your site to start tracking.",'hitsteps-visitor-manager'), array()); } ?></p>
				</div>
			<?php } ?>

			<?php if (isset($error_msg) && is_array($error_msg) && count($error_msg)>0) { ?>
				<?php foreach ($error_msg as $errmsg) { ?>
					<div class="hs-alert hs-alert-error" role="alert"><p><?php echo hitsteps_wp_escape_attr(strip_tags((string) $errmsg)); ?></p></div>
				<?php } ?>
			<?php } ?>
		</div>

		<div class="hs-layout">
			<main class="hs-primary">
				<?php if ($magicable==1 && !$hitsteps_connected) { ?>
					<section class="hs-card" aria-labelledby="hs-connect-title">
						<div class="hs-card-header">
							<h2 id="hs-connect-title"><?php echo wp_kses(__("Connect Hitsteps automatically",'hitsteps-visitor-manager'), array());?></h2>
							<p><?php echo wp_kses(__("Create an account, or log in to the one you have. We install the API key for you: no code and no theme edits.",'hitsteps-visitor-manager'), array());?></p>
						</div>
						<div class="hs-card-body" data-hs-auth-switch>
							<div class="hs-auth-tabs" role="tablist" aria-label="<?php echo hitsteps_wp_escape_attr(__("Choose how to connect",'hitsteps-visitor-manager')); ?>">
								<button id="hs-signup-tab" type="button" class="hs-auth-tab<?php if ($hitsteps_posted_mode!='loyal') { ?> is-active<?php } ?>" role="tab" tabindex="<?php echo $hitsteps_posted_mode!='loyal' ? '0' : '-1'; ?>" aria-selected="<?php echo $hitsteps_posted_mode!='loyal' ? 'true' : 'false'; ?>" aria-controls="hs-signup-panel" data-hs-auth-tab="signup"><?php echo wp_kses(__("Create account",'hitsteps-visitor-manager'), array());?></button>
								<button id="hs-login-tab" type="button" class="hs-auth-tab<?php if ($hitsteps_posted_mode=='loyal') { ?> is-active<?php } ?>" role="tab" tabindex="<?php echo $hitsteps_posted_mode=='loyal' ? '0' : '-1'; ?>" aria-selected="<?php echo $hitsteps_posted_mode=='loyal' ? 'true' : 'false'; ?>" aria-controls="hs-login-panel" data-hs-auth-tab="login"><?php echo wp_kses(__("Existing account",'hitsteps-visitor-manager'), array());?></button>
							</div>

							<form method="POST" id="hs-signup-panel" class="hitmagicauto" role="tabpanel" aria-labelledby="hs-signup-tab" data-hs-auth-panel="signup"<?php if ($hitsteps_posted_mode=='loyal') { ?> hidden<?php } ?>>
								<input type="hidden" name="_wpnonce" value="<?php echo hitsteps_wp_escape_attr($nonce); ?>">
								<input type="hidden" name="hitmagic" value="do">
								<input type="hidden" name="hitmode" value="new">
								<input type="hidden" name="magic[wname]" value="<?php echo hitsteps_wp_escape_attr(get_bloginfo('name')); ?>">
								<input type="hidden" name="magic[summary]" value="<?php echo hitsteps_wp_escape_attr(get_bloginfo('description')); ?>">
								<input type="hidden" name="magic[site]" value="<?php echo hitsteps_wp_escape_attr(get_bloginfo('url')); ?>">
								<input type="hidden" name="magic[fname]" value="<?php echo hitsteps_wp_escape_attr($current_user->user_firstname); ?>">
								<input type="hidden" name="magic[lname]" value="<?php echo hitsteps_wp_escape_attr($current_user->user_lastname); ?>">
								<input type="hidden" name="magic[lang]" value="<?php echo hitsteps_wp_escape_attr($hitsteps_lang); ?>">

								<div class="hs-field-grid">
									<div class="hs-field">
										<label for="hs-signup-email"><?php echo wp_kses(__("Email",'hitsteps-visitor-manager'), array());?></label>
										<input id="hs-signup-email" type="email" name="magic[email]" autocomplete="email" required value="<?php if (isset($submitted_magic['email'])) { echo hitsteps_wp_escape_attr(stripslashes($submitted_magic['email'])); } else { echo hitsteps_wp_escape_attr($current_user->user_email); } ?>">
									</div>
									<div class="hs-field">
										<label for="hs-signup-password"><?php echo wp_kses(__("Password",'hitsteps-visitor-manager'), array());?></label>
									<input id="hs-signup-password" type="password" name="magic[password]" autocomplete="new-password" required>
									</div>
									<div class="hs-field">
										<label for="hs-signup-nickname"><?php echo wp_kses(__("Nickname",'hitsteps-visitor-manager'), array());?></label>
										<input id="hs-signup-nickname" type="text" name="magic[nickname]" autocomplete="nickname" required value="<?php if (isset($submitted_magic['nickname'])) { echo hitsteps_wp_escape_attr(stripslashes($submitted_magic['nickname'])); } else { echo hitsteps_wp_escape_attr($current_user->display_name); } ?>">
									</div>
									<div class="hs-field">
										<label for="hs-signup-referrer"><?php echo wp_kses(__("How did you hear about Hitsteps?",'hitsteps-visitor-manager'), array());?></label>
										<input id="hs-signup-referrer" type="text" name="magic[refhow]" value="<?php if (isset($submitted_magic['refhow'])) { echo hitsteps_wp_escape_attr(stripslashes($submitted_magic['refhow'])); } ?>">
									</div>
								</div>

								<label class="hs-terms" for="hs-terms">
									<input id="hs-terms" type="checkbox" value="1" name="terms" required<?php if ($hitsteps_posted_mode==='new' && isset($_POST['terms']) && $_POST['terms']==='1') { ?> checked<?php } ?>>
									<span><?php echo wp_kses(__("I agree to the <a href=\"https://www.hitsteps.com/terms.php\" target=\"_blank\" rel=\"noopener noreferrer\">Hitsteps terms</a> and <a href=\"https://www.hitsteps.com/privacy.php\" target=\"_blank\" rel=\"noopener noreferrer\">privacy policy</a>. I also agree to let Hitsteps send me emails about my website and service, and I want to create a Hitsteps account and get this website's API key automatically from Hitsteps servers.",'hitsteps-visitor-manager'), array('a' => array('href' => true, 'target' => true, 'rel' => true)));?></span>
								</label>

								<div class="hs-form-actions">
									<span class="hs-description"><?php echo wp_kses(__("No tracking starts until the API key is installed.",'hitsteps-visitor-manager'), array());?></span>
									<button type="submit" class="button button-primary"><?php echo wp_kses(__("Create account and connect",'hitsteps-visitor-manager'), array());?></button>
								</div>
							</form>

							<form method="POST" id="hs-login-panel" class="hitmagicloyal" role="tabpanel" aria-labelledby="hs-login-tab" data-hs-auth-panel="login"<?php if ($hitsteps_posted_mode!='loyal') { ?> hidden<?php } ?>>
								<input type="hidden" name="_wpnonce" value="<?php echo hitsteps_wp_escape_attr($nonce); ?>">
								<input type="hidden" name="hitmagic" value="do">
								<input type="hidden" name="hitmode" value="loyal">
								<input type="hidden" name="magic[wname]" value="<?php echo hitsteps_wp_escape_attr(get_bloginfo('name')); ?>">
								<input type="hidden" name="magic[summary]" value="<?php echo hitsteps_wp_escape_attr(get_bloginfo('description')); ?>">
								<input type="hidden" name="magic[site]" value="<?php echo hitsteps_wp_escape_attr(get_bloginfo('url')); ?>">

								<div class="hs-field-grid">
									<div class="hs-field">
										<label for="hs-login-email"><?php echo wp_kses(__("Email",'hitsteps-visitor-manager'), array());?></label>
										<input id="hs-login-email" type="email" name="magic[email]" autocomplete="username" required value="<?php if (isset($submitted_magic['email'])) { echo hitsteps_wp_escape_attr(stripslashes($submitted_magic['email'])); } else { echo hitsteps_wp_escape_attr($current_user->user_email); } ?>">
									</div>
									<div class="hs-field">
										<label for="hs-login-password"><?php echo wp_kses(__("Password",'hitsteps-visitor-manager'), array());?></label>
									<input id="hs-login-password" type="password" name="magic[password]" autocomplete="current-password" required>
									</div>
								</div>

								<div class="hs-form-actions">
									<a href="https://www.hitsteps.com/login.php?action=lost" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Forgot password?",'hitsteps-visitor-manager'), array());?></a>
									<button type="submit" class="button button-primary"><?php echo wp_kses(__("Log in and connect",'hitsteps-visitor-manager'), array());?></button>
								</div>
							</form>
							<?php if (hitsteps_demo_welcome_available($option)) { ?><p class="hs-description"><a href="https://www.hitsteps.com/register.php?utm_source=wordpress&amp;utm_medium=plugin&amp;utm_campaign=wordpress_plugin_signup" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Start your 7-day Pro trial on hitsteps.com",'hitsteps-visitor-manager'), array());?></a></p><?php } ?>
						</div>
					</section>
				<?php } ?>

				<?php if (hitsteps_demo_welcome_available($option)) { ?>
					<section class="hs-card">
						<div class="hs-card-body"><?php hitsteps_demo_welcome($option); ?></div>
					</section>
				<?php } ?>
				<form method="POST" action="<?php echo hitsteps_wp_escape_url($hitsteps_settings_action); ?>">
					<input type="hidden" name="_wpnonce" value="<?php echo hitsteps_wp_escape_attr($nonce); ?>">
					<input type="hidden" name="action" value="do">
					<input type="hidden" name="iga" value="<?php echo hitsteps_wp_escape_attr($option['iga']); ?>">
					<input type="hidden" name="stats" value="<?php echo hitsteps_wp_escape_attr($option['stats']); ?>">

					<section class="hs-card" aria-labelledby="hs-connection-title">
						<div class="hs-card-header">
							<h2 id="hs-connection-title"><?php echo $hitsteps_connected ? wp_kses(__("Website connection",'hitsteps-visitor-manager'), array()) : wp_kses(__("Connect with an API key",'hitsteps-visitor-manager'), array());?></h2>
							<p><?php echo $hitsteps_connected ? wp_kses(__("Your API key is installed. You can replace it here if this WordPress site should report to another Hitsteps website.",'hitsteps-visitor-manager'), array()) : wp_kses(__("Already have a website in Hitsteps? Paste its API key below instead of using automatic connection.",'hitsteps-visitor-manager'), array());?></p>
						</div>
						<div class="hs-card-body">
							<?php if ($hitsteps_connected && $hitsteps_key_problem!=='') { ?><div class="hs-connection-state hs-connection-state-off"><?php echo $hitsteps_key_problem==='partial' ? wp_kses(__("API key incomplete",'hitsteps-visitor-manager'), array()) : wp_kses(__("API key not recognized",'hitsteps-visitor-manager'), array());?></div><?php } elseif ($hitsteps_connected) { $hitsteps_not_recording=function_exists('hitsteps_expired_notice_not_recording')&&hitsteps_expired_notice_not_recording(); ?><div class="hs-connection-state<?php echo $hitsteps_not_recording ? ' hs-connection-state-off' : ''; ?>"><?php echo $hitsteps_not_recording ? wp_kses(__("Connected, but not recording visits",'hitsteps-visitor-manager'), array()) : wp_kses(__("Connected and tracking",'hitsteps-visitor-manager'), array());?></div><?php } ?>
							<label class="hs-key-label" for="hs-api-key"><?php echo wp_kses(__("Website API key",'hitsteps-visitor-manager'), array());?></label>
							<div class="hs-key-row">
								<input id="hs-api-key" type="text" name="code" size="40" spellcheck="false" autocomplete="off" placeholder="<?php echo hitsteps_wp_escape_attr(__("Enter your website's Hitsteps API key",'hitsteps-visitor-manager')); ?>" value="<?php echo hitsteps_wp_escape_attr(isset($hitsteps_rejected_code) ? $hitsteps_rejected_code : $option['code']); ?>">
								<a href="https://www.hitsteps.com/register.php?tag=wp-getyourcodebtn" class="button" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Find API key",'hitsteps-visitor-manager'), array());?></a>
							</div>
							<p class="hs-description"><?php echo wp_kses(__("Find the key under Tracking Code in your Hitsteps website settings. Each website has its own key.",'hitsteps-visitor-manager'), array());?> <a href="https://www.hitsteps.com/plugin/?type=wordpress" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Open setup guide",'hitsteps-visitor-manager'), array());?></a></p>
						</div>

						<details class="hs-details">
							<summary><?php echo wp_kses(__("Advanced settings",'hitsteps-visitor-manager'), array());?></summary>
							<div class="hs-settings-list">
								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Dashboard summary",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Show the Hitsteps analytics summary on the WordPress dashboard.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Dashboard summary",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="wgd" <?php if ($option['wgd']!=2) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="wgd" <?php if ($option['wgd']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong id="hs-list-pageviews-label"><?php echo wp_kses(__("Show daily pageviews graph in post, page and product lists", 'hitsteps-visitor-manager'), array()); ?></strong></div>
									<fieldset class="hs-segmented" aria-labelledby="hs-list-pageviews-label">
										<label><input type="radio" name="list_pageviews_graph" value="1" <?php checked($option['list_pageviews_graph'], 1); ?>><span><?php echo wp_kses(__("On", 'hitsteps-visitor-manager'), array()); ?></span></label>
										<label><input type="radio" name="list_pageviews_graph" value="2" <?php checked($option['list_pageviews_graph'], 2); ?>><span><?php echo wp_kses(__("Off", 'hitsteps-visitor-manager'), array()); ?></span></label>
									</fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong id="hs-admin-bar-pageviews-label"><?php echo wp_kses(__("Show the last 48 hours pageviews graph in the WordPress admin bar", 'hitsteps-visitor-manager'), array()); ?></strong></div>
									<fieldset class="hs-segmented" aria-labelledby="hs-admin-bar-pageviews-label">
										<label><input type="radio" name="admin_bar_pageviews_graph" value="1" <?php checked($option['admin_bar_pageviews_graph'], 1); ?>><span><?php echo wp_kses(__("On", 'hitsteps-visitor-manager'), array()); ?></span></label>
										<label><input type="radio" name="admin_bar_pageviews_graph" value="2" <?php checked($option['admin_bar_pageviews_graph'], 2); ?>><span><?php echo wp_kses(__("Off", 'hitsteps-visitor-manager'), array()); ?></span></label>
									</fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Recent visitors widget",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Show recent visitor activity on the WordPress dashboard.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Recent visitors widget",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="2" name="wpdash" <?php if ($option['wpdash']!=1) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="1" name="wpdash" <?php if ($option['wpdash']==1) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Online Visual widget",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Live visitor paths are available alongside summary, recent visitors, and map.",'hitsteps-visitor-manager'), array());?></p></div>
									<span class="hs-inline-badge"><?php echo wp_kses(__("Enabled",'hitsteps-visitor-manager'), array());?></span>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Administrator-only widgets",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Recommended because dashboard widgets contain your private Hitsteps API key.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Administrator-only widgets",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="2" name="wgl" <?php if ($option['wgl']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="1" name="wgl" <?php if ($option['wgl']!=2) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Visitor identity",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Use logged-in names or comment emails to recognize visitors when permitted.",'hitsteps-visitor-manager'), array());?></p></div>
									<div class="hs-control-stack"><fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Visitor identity",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="tkn" <?php if ($option['tkn']!=2) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="tkn" <?php if ($option['tkn']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset><label class="screen-reader-text" for="hs-focus"><?php echo wp_kses(__("Identity focus",'hitsteps-visitor-manager'), array());?></label><select id="hs-focus" name="focus"><option value="1" <?php if ($option['focus']!=2) echo 'selected'; ?>><?php echo wp_kses(__("Prefer name",'hitsteps-visitor-manager'), array());?></option><option value="2" <?php if ($option['focus']==2) echo 'selected'; ?>><?php echo wp_kses(__("Prefer email",'hitsteps-visitor-manager'), array());?></option></select></div>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Ignore administrator activity",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Use the dashboard cookie method to keep administrator visits out of reports.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Ignore administrator activity",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="igac" <?php if (round($option['igac'])==1) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="igac" <?php if (round($option['igac'])!=1) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Heatmaps and Page Analysis",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Count clicks so Hitsteps can build heatmaps and page interaction reports.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Heatmaps and Page Analysis",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="allowchat" <?php if ($option['allowchat']!=2) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="allowchat" <?php if ($option['allowchat']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("WooCommerce revenue and visitor context",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Record paid order revenue and include buyer details and recent page paths in New Order emails.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("WooCommerce context",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="woo" <?php if ($option['woo']!=2) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="woo" <?php if ($option['woo']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Form conversions and visitor context",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Record successful supported form submissions and add visitor details to notifications. Contact Form 7, Ninja Forms, and Gravity Forms can enable Hitsteps in their builders.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented"><legend class="screen-reader-text"><?php echo wp_kses(__("Contact-form context",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="jetpack" <?php if ($option['jetpack']!=2) echo 'checked'; ?>><span><?php echo wp_kses(__("On",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="jetpack" <?php if ($option['jetpack']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>

								<div class="hs-setting-row">
									<div class="hs-setting-copy"><strong><?php echo wp_kses(__("Visitor map widget",'hitsteps-visitor-manager'), array());?></strong><p><?php echo wp_kses(__("Choose the map shown on the WordPress dashboard.",'hitsteps-visitor-manager'), array());?></p></div>
									<fieldset class="hs-segmented hs-map-options"><legend class="screen-reader-text"><?php echo wp_kses(__("Visitor map widget",'hitsteps-visitor-manager'), array());?></legend><label><input type="radio" value="1" name="wpmap" <?php if ($option['wpmap']==1) echo 'checked'; ?>><span><?php echo wp_kses(__("Online",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="2" name="wpmap" <?php if ($option['wpmap']==2) echo 'checked'; ?>><span><?php echo wp_kses(__("Today",'hitsteps-visitor-manager'), array());?></span></label><label><input type="radio" value="3" name="wpmap" <?php if ($option['wpmap']==3) echo 'checked'; ?>><span><?php echo wp_kses(__("Off",'hitsteps-visitor-manager'), array());?></span></label></fieldset>
								</div>
							</div>
						</details>

						<div class="hs-save-row"><button type="submit" class="button button-primary"><?php echo wp_kses(__("Save changes",'hitsteps-visitor-manager'), array());?></button></div>
					</section>
				</form>

				<?php if (!$hitsteps_connected) { ?>
					<section class="hs-card" aria-labelledby="hs-setup-title">
						<div class="hs-card-header"><h2 id="hs-setup-title"><?php echo wp_kses(__("Three steps to your first live visit",'hitsteps-visitor-manager'), array());?></h2></div>
						<div class="hs-card-body">
							<ol>
								<li><?php echo wp_kses(__("Click \"Create account and connect\" (or log in).",'hitsteps-visitor-manager'), array());?></li>
								<li><?php echo wp_kses(__("Open your own site once in a private window.",'hitsteps-visitor-manager'), array());?></li>
								<li><?php echo wp_kses(__("Come back and open the dashboard: your visit shows as a live visitor.",'hitsteps-visitor-manager'), array());?></li>
							</ol>
						</div>
						<div class="hs-card-note"><a href="https://www.hitsteps.com/plugin/?type=wordpress" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Read the complete WordPress setup guide",'hitsteps-visitor-manager'), array());?></a></div>
					</section>
				<?php } ?>

				<?php if ($hitsteps_connected) { ?>
					<section class="hs-card" aria-labelledby="hs-tracking-code-title">
						<div class="hs-card-header"><h2 id="hs-tracking-code-title"><?php echo wp_kses(__("Tracking non-WordPress pages?",'hitsteps-visitor-manager'), array());?></h2><p><?php echo wp_kses(__("Use this snippet only on pages that are not already covered by this WordPress plugin.",'hitsteps-visitor-manager'), array());?></p></div>
						<div class="hs-card-body">
							<label class="screen-reader-text" for="hs-tracking-code"><?php echo wp_kses(__("JavaScript tracking code",'hitsteps-visitor-manager'), array());?></label>
							<textarea id="hs-tracking-code" class="hs-code-box" rows="6" readonly>&lt;!-- Hitsteps TRACKING CODE - DO NOT CHANGE --&gt;
&lt;script src="https://hitsteps.dev/code?code=<?php echo rawurlencode(substr($option['code'],0,32)); ?>" type="text/javascript"&gt;&lt;/script&gt;
&lt;noscript&gt;&lt;a href="https://www.hitsteps.com/"&gt;&lt;img src="https://hitsteps.dev/code?mode=img&amp;code=<?php echo rawurlencode(substr($option['code'],0,32)); ?>" alt="<?php echo hitsteps_wp_escape_attr(__("Real-time website statistics",'hitsteps-visitor-manager')); ?>" border="0" height="0" width="0"&gt;<?php echo hitsteps_wp_escape_attr(__("real-time web visitor analytics and chat support",'hitsteps-visitor-manager')); ?>&lt;/a&gt;&lt;/noscript&gt;
&lt;!-- Hitsteps TRACKING CODE - DO NOT CHANGE --&gt;</textarea>
						</div>
					</section>
				<?php } ?>
			</main>

			<aside class="hs-sidebar">
				<section class="hs-card" aria-labelledby="hs-value-title">
					<div class="hs-card-header"><h2 id="hs-value-title"><?php echo wp_kses(__("What you get",'hitsteps-visitor-manager'), array());?></h2></div>
					<div class="hs-card-body">
						<ul class="hs-feature-list">
							<li><?php echo wp_kses(__("Live visitor journeys and recent activity",'hitsteps-visitor-manager'), array());?></li>
							<li><?php echo wp_kses(__("Online Visual visitor paths",'hitsteps-visitor-manager'), array());?></li>
							<li><?php echo wp_kses(__("Visitor map and traffic context",'hitsteps-visitor-manager'), array());?></li>
								<li><?php echo wp_kses(__("Heatmaps and Page Analysis",'hitsteps-visitor-manager'), array());?></li>
									<li><?php echo wp_kses(__("WooCommerce revenue and form conversions",'hitsteps-visitor-manager'), array());?></li>
						</ul>
					</div>
				</section>

				<div class="hs-dashboard-promo">
					<a class="hs-dashboard-preview" href="<?php echo hitsteps_wp_escape_attr($hitsteps_dashboard_preview_url); ?>" target="_blank" rel="noopener noreferrer">
						<img src="<?php echo hitsteps_wp_escape_attr($x.'dashboard-preview.png'); ?>" width="1271" height="553" loading="lazy" alt="<?php echo hitsteps_wp_escape_attr(__("Hitsteps analytics dashboard preview",'hitsteps-visitor-manager')); ?>">
					</a>
					<nav class="hs-mobile-app-links" aria-label="<?php echo hitsteps_wp_escape_attr(__("Hitsteps mobile apps",'hitsteps-visitor-manager')); ?>">
						<a class="hs-store-badge hs-store-badge-apple" href="https://apps.apple.com/us/app/hitsteps-web-analytics/id6780132209" target="_blank" rel="noopener noreferrer" aria-label="<?php echo hitsteps_wp_escape_attr(__("Download Hitsteps on the App Store",'hitsteps-visitor-manager')); ?>">
							<svg viewBox="0 0 1408 1536" aria-hidden="true" focusable="false"><g transform="translate(0 1536) scale(1 -1)"><path fill="currentColor" d="M1393 321q-39-125-123-250-129-196-257-196-49 0-140 32-86 32-151 32-61 0-142-33-81-34-132-34-152 0-301 259Q0 392 0 634q0 228 113 374 113 144 284 144 72 0 177-30 104-30 138-30 45 0 143 34 102 34 173 34 119 0 213-65 52-36 104-100-79-67-114-118-65-94-65-207 0-124 69-223t158-126zm-376 1173q0-61-29-136-30-75-93-138-54-54-108-72-37-11-104-17 3 149 78 257 74 107 250 148 1-3 2.5-11t2.5-11q0-4 .5-10t.5-10z"/></g></svg>
							<span><small><?php echo wp_kses(__("Download on the",'hitsteps-visitor-manager'), array());?></small><strong><?php echo wp_kses(__("App Store",'hitsteps-visitor-manager'), array());?></strong></span>
						</a>
						<a class="hs-store-badge hs-store-badge-google" href="https://play.google.com/store/apps/details?id=com.hitsteps.mobile" target="_blank" rel="noopener noreferrer" aria-label="<?php echo hitsteps_wp_escape_attr(__("Get Hitsteps on Google Play",'hitsteps-visitor-manager')); ?>">
							<svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#00d6d9" d="M5.1 3.8C4.4 4.7 4 5.9 4 7.3v33.4c0 1.4.4 2.6 1.1 3.5L27.5 24 5.1 3.8z"/><path fill="#00ef7b" d="M6.8 3 32.3 17.5 27.5 24 5.1 3.8C5.6 3.3 6.2 3 6.8 3z"/><path fill="#ffcf3f" d="m32.3 17.5 9 5.1c2.3 1.3 2.3 3.5 0 4.8l-9 5.1-4.8-8.5 4.8-6.5z"/><path fill="#ff4556" d="M6.8 45c-.6 0-1.2-.3-1.7-.8L27.5 24l4.8 8.5L6.8 45z"/></svg>
							<span><small><?php echo wp_kses(__("Get it on",'hitsteps-visitor-manager'), array());?></small><strong><?php echo wp_kses(__("Google Play",'hitsteps-visitor-manager'), array());?></strong></span>
						</a>
					</nav>
				</div>

				<section class="hs-card" aria-labelledby="hs-help-title">
					<div class="hs-card-header"><h2 id="hs-help-title"><?php echo wp_kses(__("Help and resources",'hitsteps-visitor-manager'), array());?></h2></div>
					<div class="hs-card-body">
						<ul class="hs-link-list">
								<li><a href="https://www.hitsteps.com/plugin/?type=wordpress" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("WordPress setup guide",'hitsteps-visitor-manager'), array());?></a></li>
									<?php if ($hitsteps_connected) { ?><li><a href="<?php echo hitsteps_wp_escape_attr($hitsteps_dashboard_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Open dashboard",'hitsteps-visitor-manager'), array());?></a></li><?php } ?>
								<li><a href="https://www.hitsteps.com/blog/how-include-your-visitors-details-when-they-send-you-an-email/" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Contact-form analytics",'hitsteps-visitor-manager'), array());?></a></li>
							<li><a href="https://www.hitsteps.com/plugin/" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Other integrations",'hitsteps-visitor-manager'), array());?></a></li>
							<li><a href="https://www.hitsteps.com/contact.php" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Contact support",'hitsteps-visitor-manager'), array());?></a></li>
						</ul>
					</div>
					<div class="hs-card-note"><?php echo wp_kses(__("Enjoying Hitsteps?",'hitsteps-visitor-manager'), array());?> <a href="https://wordpress.org/support/plugin/hitsteps-visitor-manager/reviews/" target="_blank" rel="noopener noreferrer"><?php echo wp_kses(__("Leave a WordPress.org review",'hitsteps-visitor-manager'), array());?></a>.</div>
				</section>
			</aside>
		</div>
	</div>
</div>
