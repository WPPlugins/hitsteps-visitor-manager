<?php

if (!defined('ABSPATH')) {
    exit;
}
// The compatibility escapers apply the same output-context filtering on older WordPress releases.
// phpcs:set WordPress.Security.EscapeOutput customEscapingFunctions[] hitsteps_wp_escape_attr,hitsteps_wp_escape_text,hitsteps_wp_escape_url
require_once dirname(__FILE__) . '/wordpress-compat.php';



/*
 * HIT-19001: "One step left" banner for a new account that still has to
 * choose a plan and add a card to start its 7-day free trial.
 *
 * The state is the "trial_activation" field of the authorized site-code
 * endpoint api/wp-has-data.php, the same answer the expired notice already
 * reads, so this adds no request of its own: the one cached call fills both.
 * The server sends the field only for "pending", "active" or "ended";
 * without it the state is "none" and nothing changes. An error or timeout
 * keeps the last known state for the same API key.
 *
 * Scope (WordPress.org guideline 11): administrators only, only on the
 * Dashboard and the Hitsteps settings page, one notice. It is not dismissible
 * because it resolves itself: once the trial is active the next check hides
 * it for good. While pending the state is rechecked every 10 minutes on those
 * two screens (otherwise every 12 hours, as before).
 */

if (!defined('HITSTEPS_TRIAL_ACTIVATION_OPTION')) define('HITSTEPS_TRIAL_ACTIVATION_OPTION', 'hst_trial_activation');
if (!defined('HITSTEPS_TRIAL_ACTIVATION_TTL')) define('HITSTEPS_TRIAL_ACTIVATION_TTL', 12 * 3600);
if (!defined('HITSTEPS_TRIAL_ACTIVATION_PENDING_TTL')) define('HITSTEPS_TRIAL_ACTIVATION_PENDING_TTL', 600);

// 'pending', 'active', 'ended' or 'none' from a wp-has-data.php answer; null when the answer is unusable.
if (!function_exists('hitsteps_trial_activation_from_response')) {
function hitsteps_trial_activation_from_response($status, $body)
{
	if ((int) $status !== 200 || !is_string($body)) return null;
	$json = json_decode($body, true);
	if (!is_array($json) || !array_key_exists('has_data', $json)) return null;
	if (!array_key_exists('trial_activation', $json)) return 'none';
	$state = $json['trial_activation'];
	return in_array($state, array('pending', 'active', 'ended'), true) ? $state : 'none';
}
}

if (!function_exists('hitsteps_trial_activation_record')) {
function hitsteps_trial_activation_record($code, $status, $body)
{
	$code = (string) $code;
	if ($code === '') return;
	$state = hitsteps_trial_activation_from_response($status, $body);
	if ($state === null) {
		$previous = get_option(HITSTEPS_TRIAL_ACTIVATION_OPTION);
		$state = (is_array($previous) && isset($previous['code'], $previous['state']) && $previous['code'] === $code) ? (string) $previous['state'] : 'none';
	}
	update_option(HITSTEPS_TRIAL_ACTIVATION_OPTION, array('code' => $code, 'state' => $state, 'checked' => time()), false);
}
}

// Cached state for this API key; never makes a remote call.
if (!function_exists('hitsteps_trial_activation_cached')) {
function hitsteps_trial_activation_cached($code)
{
	$saved = get_option(HITSTEPS_TRIAL_ACTIVATION_OPTION);
	if (!is_array($saved) || !isset($saved['code'], $saved['state']) || $saved['code'] !== (string) $code) return 'none';
	return in_array($saved['state'], array('pending', 'active', 'ended'), true) ? $saved['state'] : 'none';
}
}

// True when the cached state is missing, belongs to another key or is older than its TTL.
if (!function_exists('hitsteps_trial_activation_due')) {
function hitsteps_trial_activation_due($code)
{
	$saved = get_option(HITSTEPS_TRIAL_ACTIVATION_OPTION);
	if (!is_array($saved) || !isset($saved['code'], $saved['checked']) || $saved['code'] !== (string) $code) return true;
	$ttl = hitsteps_trial_activation_cached($code) === 'pending' ? HITSTEPS_TRIAL_ACTIVATION_PENDING_TTL : HITSTEPS_TRIAL_ACTIVATION_TTL;
	return time() - (int) $saved['checked'] >= $ttl;
}
}

// The plugin's one-click sign-in. A pending account lands on hitsteps.com/activate-trial.php.
if (!function_exists('hitsteps_trial_banner_url')) {
function hitsteps_trial_banner_url($code)
{
	return 'https://www.hitsteps.com/login-code.php?code=' . rawurlencode((string) $code) . '&page=dashboard&license_source=wordpress_trial_banner';
}
}

if (!function_exists('hitsteps_trial_registration_saved')) {
function hitsteps_trial_registration_saved($code, $response)
{
	if (!is_array($response) || !isset($response['error'], $response['code']) || (string) $response['error'] !== '0'
		|| !is_string($code) || strlen($code) !== 37 || $code !== $response['code']) return;
	// Bind the state to the exact key that was just saved. No URLs or HTML
	// from the registration service are used in WordPress admin.
	$state = isset($response['trial_activation']) ? $response['trial_activation'] : 'none';
	if (!in_array($state, array('none', 'pending', 'active', 'ended'), true)) return;
	update_option(HITSTEPS_TRIAL_ACTIVATION_OPTION, array('code' => $code, 'state' => $state, 'checked' => time()), false);
}
}

if (!function_exists('hitsteps_trial_prompt_needed')) {
function hitsteps_trial_prompt_needed($code)
{
	global $rebranding;
	return empty($rebranding) && current_user_can('manage_options') && hitsteps_trial_activation_cached($code) === 'pending';
}
}

if (!function_exists('hitsteps_trial_banner_screen')) {
function hitsteps_trial_banner_screen($screen)
{
	global $rebranding;
	if (!empty($rebranding)) return;
	if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
	if (!is_object($screen) || !isset($screen->id) || !function_exists('hitsteps_expired_notice_screen_allowed') || !hitsteps_expired_notice_screen_allowed($screen->id)) return;
	$option = get_hst_conf();
	if (empty($option['code'])) return;
	// Shared cached call; refreshes this state when it is due.
	if (function_exists('hitsteps_expired_notice_state')) hitsteps_expired_notice_state($option['code']);
	if (hitsteps_trial_activation_cached($option['code']) !== 'pending') return;
	add_action('admin_enqueue_scripts', 'hitsteps_trial_banner_assets');
	add_action('admin_notices', 'hitsteps_trial_banner');
}
}

if (!function_exists('hitsteps_trial_banner_assets')) {
function hitsteps_trial_banner_assets()
{
	wp_enqueue_style('hitsteps-trial-banner', plugins_url('admin-trial-banner.css', __FILE__), array(), '6.0.8');
}
}

if (!function_exists('hitsteps_trial_banner')) {
function hitsteps_trial_banner()
{
	static $shown = false;
	$option = get_hst_conf();
	if ($shown || empty($option['code']) || !hitsteps_trial_prompt_needed($option['code'])) return;
	$shown = true;
	echo "<div id='hitsteps-trial-banner' class='notice hitsteps-trial-banner' role='region' aria-labelledby='hitsteps-trial-banner-title'>"
		. "<img class='hitsteps-trial-banner-mark' src='" . hitsteps_wp_escape_url(plugins_url('hitsteps-mark.png', __FILE__)) . "' width='48' height='48' alt=''>"
		. "<div class='hitsteps-trial-banner-text'>"
		. "<p class='hitsteps-trial-banner-title' id='hitsteps-trial-banner-title'>" . wp_kses(__('One step left', 'hitsteps-visitor-manager'), array()) . "</p>"
		. "<p class='hitsteps-trial-banner-body'>" . wp_kses(__("Choose your plan and add a card to start your 7-day free trial. You won't be charged during the trial.", 'hitsteps-visitor-manager'), array()) . "</p>"
		. "<ul class='hitsteps-trial-banner-done'><li>" . wp_kses(__('Account created', 'hitsteps-visitor-manager'), array()) . "</li><li>" . wp_kses(__('Tracking code installed', 'hitsteps-visitor-manager'), array()) . "</li></ul>"
		. "</div>"
		. "<p class='hitsteps-trial-banner-action'><a class='button button-primary' target='_blank' rel='noopener noreferrer' href='" . hitsteps_wp_escape_url(hitsteps_trial_banner_url($option['code'])) . "'>" . wp_kses(__('Choose plan and start trial', 'hitsteps-visitor-manager'), array()) . " <span aria-hidden='true'>&#8599;</span></a></p>"
		. "</div>";
}
}

if (function_exists('add_action')) {
	add_action('current_screen', 'hitsteps_trial_banner_screen');
}
