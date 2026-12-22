<?php

if (!defined('ABSPATH')) {
    exit;
}
// The compatibility escapers apply the same output-context filtering on older WordPress releases.
// phpcs:set WordPress.Security.EscapeOutput customEscapingFunctions[] hitsteps_wp_escape_attr,hitsteps_wp_escape_text,hitsteps_wp_escape_url,hitsteps_wp_javascript_string,hitsteps_wp_safe_post,hitsteps_commerce_woo_browser_inline_json,hitsteps_wordpress_dimensions_json
require_once dirname(__FILE__) . '/wordpress-compat.php';
require_once dirname(__FILE__) . '/wordpress-trial-banner.php';



/*
 * HIT-15300/HIT-15394: one dismissible "installed but not recording" notice
 * for a site whose linked Hitsteps account has expired.
 *
 * The state comes from the authorized site-code endpoint api/wp-has-data.php
 * (the same call the review notice makes). The notice appears only when that
 * answer carries "recording":false. A server without that field, an error or
 * a timeout keeps the notice hidden, so this module stays dormant until the
 * server field exists.
 *
 * Scope (WordPress.org guideline 11): administrators only, only on the
 * Dashboard and the Hitsteps settings page, one notice, "Dismiss" remembered
 * for good per user, and the notice removes itself once the account records
 * again. The state is cached for 12 hours, so admin page loads make at most
 * one remote call per cache period.
 */

// Dismissals need core user metadata and a modern current_screen hook.
function hitsteps_expired_notice_available()
{
    return function_exists('get_current_user_id') && function_exists('get_user_meta')
        && function_exists('update_user_meta') && function_exists('delete_metadata');
}

if (!defined('HITSTEPS_EXPIRED_NOTICE_TTL')) define('HITSTEPS_EXPIRED_NOTICE_TTL', 12 * 3600);
if (!defined('HITSTEPS_EXPIRED_NOTICE_USER_KEY')) define('HITSTEPS_EXPIRED_NOTICE_USER_KEY', 'hst_expired_notice_dismissed');

if (!function_exists('hitsteps_expired_notice_state_from_response')) {
function hitsteps_expired_notice_state_from_response($status, $body)
{
	if ((int) $status !== 200 || !is_string($body)) return 'unknown';
	$json = json_decode($body, true);
	if (!is_array($json) || !array_key_exists('recording', $json)) return 'unknown';
	if ($json['recording'] === false) return 'expired';
	if ($json['recording'] === true) return 'recording';
	return 'unknown';
}
}

if (!function_exists('hitsteps_expired_notice_screen_allowed')) {
function hitsteps_expired_notice_screen_allowed($screen_id)
{
	if (!is_string($screen_id)) return false;
	if ($screen_id === 'dashboard') return true;
	return strpos($screen_id, 'settings_page_hitsteps-visitor-manager') === 0;
}
}

if (!function_exists('hitsteps_expired_notice_reactivate_url')) {
function hitsteps_expired_notice_reactivate_url($code)
{
	return 'https://www.hitsteps.com/login-code.php?code=' . rawurlencode((string) $code) . '&page=license&license_source=wordpress_expired_notice';
}
}

if (!function_exists('hitsteps_expired_notice_state')) {
function hitsteps_expired_notice_state($code)
{
	$state = hitsteps_wp_get_transient('hst_expired_notice_state');
	// HIT-19001: the same answer carries the trial state, so one call refreshes both.
	if (($state === 'expired' || $state === 'recording' || $state === 'unknown') && !hitsteps_trial_activation_due($code)) return $state;
	$res = wp_remote_get('https://www.hitsteps.com/api/wp-has-data.php?code=' . rawurlencode((string) $code), array('timeout' => 5));
	$status = is_wp_error($res) ? 0 : wp_remote_retrieve_response_code($res);
	$body = is_wp_error($res) ? '' : wp_remote_retrieve_body($res);
	$state = hitsteps_expired_notice_state_from_response($status, $body);
	hitsteps_wp_set_transient('hst_expired_notice_state', $state, HITSTEPS_EXPIRED_NOTICE_TTL);
	hitsteps_trial_activation_record($code, $status, $body);
	return $state;
}
}

// The settings page status line reads the cached state only (no remote call).
// It states a fact, so a dismissed notice does not hide it.
if (!function_exists('hitsteps_expired_notice_not_recording')) {
function hitsteps_expired_notice_not_recording()
{
	global $rebranding;
	if (!empty($rebranding)) return false;
	return hitsteps_wp_get_transient('hst_expired_notice_state') === 'expired';
}
}

if (!function_exists('hitsteps_expired_notice_dismiss')) {
function hitsteps_expired_notice_dismiss()
{
	if (!hitsteps_expired_notice_available() || !isset($_GET['hst_expired_notice_dismiss']) || !function_exists('current_user_can') || !current_user_can('manage_options')) return;
	if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'hst_expired_notice_dismiss')) return;
	$user_id = (int) get_current_user_id();
	if ($user_id <= 0) return;
	update_user_meta($user_id, HITSTEPS_EXPIRED_NOTICE_USER_KEY, time());
	// Site flag: lets a later "recording" answer clear every user's dismissal.
	update_option('hst_expired_notice', array('dismissed' => time()), false);
}
}

if (!function_exists('hitsteps_expired_notice_screen')) {
function hitsteps_expired_notice_screen($screen)
{
	global $rebranding;
	if (!empty($rebranding)) return;
	if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
	if (!hitsteps_expired_notice_available() || !is_object($screen) || !isset($screen->id) || !hitsteps_expired_notice_screen_allowed($screen->id)) return;
	$option = get_hst_conf();
	if (empty($option['code'])) return;
	$notice = get_option('hst_expired_notice');
	$state = hitsteps_expired_notice_state($option['code']);
	if ($state === 'recording' && !empty($notice)) {
		// Reactivated: a later lapse may show the notice once more.
		delete_metadata('user', 0, HITSTEPS_EXPIRED_NOTICE_USER_KEY, '', true);
		delete_option('hst_expired_notice');
		return;
	}
	if ($state !== 'expired') return;
	// A new account waiting to start its trial gets the trial banner instead.
	if (hitsteps_trial_activation_cached($option['code']) === 'pending') return;
	if (get_user_meta((int) get_current_user_id(), HITSTEPS_EXPIRED_NOTICE_USER_KEY, true)) return;
	add_action('admin_notices', 'hitsteps_expired_notice');
}
}

if (!function_exists('hitsteps_expired_notice')) {
function hitsteps_expired_notice()
{
	$option = get_hst_conf();
	if (empty($option['code'])) return;
	$dismiss = wp_nonce_url(add_query_arg('hst_expired_notice_dismiss', '1'), 'hst_expired_notice_dismiss');
	/* translators: 1: opening link to Plugins, 2: closing link. */
	$plugins_help = __('No longer using Hitsteps? You can remove it on the %1$sPlugins%2$s screen.', 'hitsteps-visitor-manager');
	echo "<div id='hitsteps-expired-notice' class='notice notice-warning'><p><strong>" . wp_kses(__('Hitsteps is installed on this site but is not recording visits.', 'hitsteps-visitor-manager'), array()) . "</strong> " . wp_kses(__('Reactivate your Hitsteps plan to see your visitors, live activity and reports again.', 'hitsteps-visitor-manager'), array()) . "</p><p><a class='button button-primary' target='_blank' rel='noopener noreferrer' href='" . hitsteps_wp_escape_url(hitsteps_expired_notice_reactivate_url($option['code'])) . "'>" . wp_kses(__('Reactivate Hitsteps', 'hitsteps-visitor-manager'), array()) . "</a> <a class='button' href='" . hitsteps_wp_escape_url($dismiss) . "'>" . wp_kses(__('Dismiss', 'hitsteps-visitor-manager'), array()) . "</a></p><p>" . sprintf(hitsteps_wp_escape_text($plugins_help), "<a href='" . hitsteps_wp_escape_url(admin_url('plugins.php')) . "'>", '</a>') . "</p></div>";
}
}

/*
 * HIT-18595: a well-formed API key can still belong to no Hitsteps website.
 * Saving a key asks the same endpoint once (5 s). It answers "recording" or
 * has_data:true only for a key that authorizes a website; an unknown key, or
 * the 32-character public part, gets only {"has_data":false}. The 32-character
 * part never authorizes, so it is flagged without a call. An error, timeout or
 * unexpected answer is "unverified" and keeps the plain save, so offline hosts
 * are not blocked. The key is always kept; only the status wording changes.
 */
if (!function_exists('hitsteps_api_key_state_from_response')) {
function hitsteps_api_key_state_from_response($status, $body)
{
	if ((int) $status !== 200 || !is_string($body)) return 'unverified';
	$json = json_decode($body, true);
	if (!is_array($json) || !array_key_exists('has_data', $json)) return 'unverified';
	if (array_key_exists('recording', $json) || $json['has_data'] === true) return 'recognized';
	return 'unknown';
}
}

if (!function_exists('hitsteps_api_key_check')) {
function hitsteps_api_key_check($code)
{
	$code = (string) $code;
	if (strlen($code) !== 37) {
		delete_option('hst_api_key_check');
		delete_option(HITSTEPS_TRIAL_ACTIVATION_OPTION);
		if ($code === '') return '';
		// Same answers the endpoint gives for a 32-character key, without the call.
		hitsteps_wp_set_transient('hst_expired_notice_state', 'unknown', HITSTEPS_EXPIRED_NOTICE_TTL);
		hitsteps_wp_set_transient('hst_review_has_data', '0', 43200);
		return 'partial';
	}
	$res = wp_remote_get('https://www.hitsteps.com/api/wp-has-data.php?code=' . rawurlencode($code), array('timeout' => 5));
	$status = is_wp_error($res) ? 0 : wp_remote_retrieve_response_code($res);
	$body = is_wp_error($res) ? '' : wp_remote_retrieve_body($res);
	$state = hitsteps_api_key_state_from_response($status, $body);
	// The cached plan and first-data states belonged to the previous key: refill them from this answer.
	hitsteps_wp_set_transient('hst_expired_notice_state', hitsteps_expired_notice_state_from_response($status, $body), HITSTEPS_EXPIRED_NOTICE_TTL);
	hitsteps_trial_activation_record($code, $status, $body);
	$json = $state === 'unverified' ? null : json_decode($body, true);
	$has = (is_array($json) && !empty($json['has_data'])) ? '1' : '0';
	hitsteps_wp_set_transient('hst_review_has_data', $has, $has === '1' ? 86400 : 43200);
	update_option('hst_api_key_check', array('code' => $code, 'state' => $state), false);
	return $state;
}
}

// Settings page wording: 'unknown' (saved key matched no website), 'partial' (32 characters) or ''.
// Reads the stored save-time answer only; no remote call.
if (!function_exists('hitsteps_api_key_problem')) {
function hitsteps_api_key_problem($code)
{
	$code = (string) $code;
	if (strlen($code) === 32) return 'partial';
	if (strlen($code) !== 37) return '';
	$check = get_option('hst_api_key_check');
	if (is_array($check) && isset($check['code'], $check['state']) && $check['code'] === $code && $check['state'] === 'unknown') return 'unknown';
	return '';
}
}

if (function_exists('add_action')) {
	add_action('admin_init', 'hitsteps_expired_notice_dismiss');
	add_action('current_screen', 'hitsteps_expired_notice_screen');
}
