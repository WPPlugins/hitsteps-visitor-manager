<?php

if (!defined('ABSPATH')) {
    exit;
}

/* Keep WordPress 2.7 support while using core's current escaping on newer sites. */
function hitsteps_wp_escape_text($value)
{
    if (function_exists('esc_html')) {
        return esc_html($value);
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8', false);
}

function hitsteps_wp_escape_attr($value)
{
    if (function_exists('esc_attr')) {
        return esc_attr($value);
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8', false);
}

function hitsteps_wp_escape_url($value)
{
    if (function_exists('esc_url')) {
        return esc_url($value);
    }
    $value = preg_replace('/[\x00-\x20\x7f]+/', '', (string)$value);
    if (wp_kses_bad_protocol($value, array('http', 'https')) !== $value) {
        return '';
    }
    return hitsteps_wp_escape_attr($value);
}

function hitsteps_wp_get_transient($key)
{
    if (function_exists('get_transient')) {
        return get_transient($key);
    }
    $entry = get_option('hst_legacy_transient_' . $key);
    return is_array($entry) && isset($entry['expires'], $entry['value']) && $entry['expires'] > time() ? $entry['value'] : false;
}

function hitsteps_wp_set_transient($key, $value, $ttl)
{
    if (function_exists('set_transient')) {
        return set_transient($key, $value, $ttl);
    }
    return update_option('hst_legacy_transient_' . $key, array('value' => $value, 'expires' => time() + $ttl));
}

function hitsteps_wp_javascript_string($value)
{
    $result = json_encode((string)$value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return $result === false ? '""' : $result;
}

function hitsteps_wp_safe_post($value)
{
    if (function_exists('wp_kses_post')) {
        return wp_kses_post($value);
    }
    global $allowedposttags;
    return wp_kses($value, $allowedposttags);
}
