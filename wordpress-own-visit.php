<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once dirname(__FILE__) . '/wordpress-compat.php';


/*
 * Own-visit exclusion for administrators (the plugin's igac setting,
 * "Ignore administrator activity").
 *
 * Until 6.0.2 the plugin embedded https://www.hitsteps.com/dontcountme?code=
 * and https://edgecdnplus.com/dontcountme?code= scripts for logged-in
 * administrators. Those endpoints set a cookie on the Hitsteps domains,
 * which current browsers never send from the customer's own pages (and the
 * `dontcount` cookie is read nowhere anymore), so the setting excluded
 * nothing. The tracker instead honors a first-party `blockip=<account id>`
 * cookie on the site's own domain (the same cookie the dashboard
 * "Exclude this browser" link writes through track-script.js).
 *
 * The plugin runs first-party, so it now writes that cookie itself on the
 * WordPress domain. It only needs the Hitsteps account id, resolved once
 * from the authorized site-code endpoint api/wp-own-visit.php (the site
 * code's private suffix authorizes the answer, exactly as in
 * forceblockcookie.php). The account id is not a secret - it is printed in
 * every public tracker embed - but resolution still fails closed: without
 * an authorized answer no cookie is written.
 */

if (!function_exists('hitsteps_own_visit_cookie_domain_for_host')) {
function hitsteps_own_visit_cookie_domain_for_host($host, $cookie_domain)
{
	if (is_string($cookie_domain) && trim($cookie_domain) !== '') {
		return ltrim(trim($cookie_domain), '.');
	}
	if (!is_string($host)) return '';
	$host = strtolower(trim($host));
	if ($host === '' || strpos($host, '.') === false) return '';
	if (preg_match('/^[0-9.]+$/', $host)) return '';
	if (strpos($host, 'www.') === 0) {
		$apex = substr($host, 4);
		return strpos($apex, '.') === false ? '' : $apex;
	}
	// Any other host stays host-only: guessing a registrable domain here
	// could aim at a public suffix, which browsers reject anyway.
	return '';
}
}

if (!function_exists('hitsteps_own_visit_cookie_args')) {
function hitsteps_own_visit_cookie_args($account_id, $now, $host, $cookie_domain, $secure)
{
	$account_id = (int) $account_id;
	if ($account_id <= 0) return false;
	return array(
		'name' => 'blockip',
		'value' => (string) $account_id,
		// 400 days matches track-script.js and the browser cookie cap;
		// every administrator page load refreshes it.
		'expires' => (int) $now + 400 * 86400,
		'path' => '/',
		'domain' => hitsteps_own_visit_cookie_domain_for_host($host, $cookie_domain),
		'secure' => (bool) $secure,
		// track-script.js reads blockip through document.cookie.
		'httponly' => false,
	);
}
}

if (!function_exists('hitsteps_own_visit_should_exclude')) {
function hitsteps_own_visit_should_exclude($option, $can_manage)
{
	if (!$can_manage || !is_array($option)) return false;
	if (!isset($option['igac']) || (int) $option['igac'] !== 1) return false;
	return isset($option['code']) && is_scalar($option['code']) && trim((string) $option['code']) !== '';
}
}

if (!function_exists('hitsteps_own_visit_parse_account_id')) {
function hitsteps_own_visit_parse_account_id($body)
{
	if (!is_string($body) || $body === '') return 0;
	$data = json_decode($body, true);
	if (!is_array($data) || !isset($data['account_id'])) return 0;
	$value = $data['account_id'];
	if (is_int($value)) return $value > 0 ? $value : 0;
	if (is_string($value) && preg_match('/^[0-9]+$/D', $value)) return (int) $value;
	return 0;
}
}

if (!function_exists('hitsteps_own_visit_account_id')) {
function hitsteps_own_visit_account_id()
{
	$option = get_hst_conf();
	$code = isset($option['code']) && is_scalar($option['code']) ? trim((string) $option['code']) : '';
	if ($code === '') return 0;

	// Keyed by the API code itself, so a changed key never reuses the old id.
	$transient = 'hst_own_visit_aid_' . md5($code);
	$cached = hitsteps_wp_get_transient($transient);
	if ($cached !== false) return (int) $cached;

	$account_id = 0;
	$endpoint = apply_filters('hitsteps_own_visit_endpoint', 'https://www.hitsteps.com/api/wp-own-visit.php');
	$res = wp_remote_get($endpoint . '?code=' . rawurlencode($code), array('timeout' => 5));
	if (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200) {
		$account_id = hitsteps_own_visit_parse_account_id(wp_remote_retrieve_body($res));
	}
	$day = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
	$hour = defined('HOUR_IN_SECONDS') ? HOUR_IN_SECONDS : 3600;
	hitsteps_wp_set_transient($transient, $account_id, $account_id > 0 ? $day : $hour);
	return $account_id;
}
}

if (!function_exists('hitsteps_own_visit_exclude_admin')) {
function hitsteps_own_visit_exclude_admin()
{
	if (!function_exists('current_user_can')) return;
	$option = get_hst_conf();
	if (!hitsteps_own_visit_should_exclude($option, current_user_can('manage_options'))) return;

	$host = '';
	if (function_exists('home_url')) {
		$host = parse_url(home_url('/'), PHP_URL_HOST);
		if (!is_string($host)) $host = '';
	}
	$args = hitsteps_own_visit_cookie_args(
		hitsteps_own_visit_account_id(),
		time(),
		$host,
		defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
		function_exists('is_ssl') ? is_ssl() : false
	);
	if ($args === false) return;
	setcookie($args['name'], $args['value'], $args['expires'], $args['path'], $args['domain'], $args['secure'], $args['httponly']);
	$_COOKIE['blockip'] = $args['value'];
}
}

if (function_exists('add_action')) {
	// init runs before any output, so the first-party cookie can be written
	// with setcookie() on every administrator page load (front end and
	// wp-admin), which also refreshes its expiry like the tracker does.
	add_action('init', 'hitsteps_own_visit_exclude_admin');
}
