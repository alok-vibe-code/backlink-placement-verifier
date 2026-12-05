<?php
/**
 * Plugin Name: Backlink Placement Verifier for AlokBlog
 * Description: Verify a published backlink, its anchor text, destination, and link attributes.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Alok Kumar
 * License: GPL-2.0-or-later
 * Text Domain: backlink-placement-verifier
 */

namespace Alok\BacklinkVerifier;

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/includes/class-public-web.php';
require_once __DIR__ . '/includes/class-article.php';
require_once __DIR__ . '/includes/class-verifier.php';

const VERSION = '0.1.0';
const PLUGIN_FILE = __FILE__;
const ROUTE = 'alok-backlink-verifier/v1';
const OPTION = 'alok_backlink_verifier_public';
const SHORTCODE = 'alok_backlink_placement_verifier';

function runtime_ready(): bool {
	return PHP_VERSION_ID >= 80200 && class_exists('\DOMDocument') && function_exists('curl_init') &&
		function_exists('mb_convert_case') && function_exists('dns_get_record');
}

register_activation_hook(__FILE__, static function () {
	if (!runtime_ready()) {
		wp_die('Backlink Placement Verifier requires PHP 8.2 or newer with cURL, DOM, mbstring, and DNS.', 'Plugin requirements', array('back_link' => true));
	}
});

function can_verify(): bool {
	return (bool) get_option(OPTION, false) || current_user_can('manage_options');
}

add_action('rest_api_init', static function () {
	register_rest_route(ROUTE, '/check', array(
		'methods' => 'POST',
		'permission_callback' => __NAMESPACE__ . '\can_verify',
		'callback' => __NAMESPACE__ . '\check_placement',
	));
});

add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
	if ($request->get_route() === '/' . ROUTE . '/check') {
		do_action('litespeed_control_set_nocache', 'Backlink Placement Verifier');
	}
	return $result;
}, 10, 3);

add_filter('rest_post_dispatch', static function ($response, $server, $request) {
	if ($request->get_route() === '/' . ROUTE . '/check') {
		$response->header('Cache-Control', 'private, no-store');
		$response->header('X-Robots-Tag', 'noindex');
	}
	return $response;
}, 10, 3);

function check_placement($request) {
	if (!runtime_ready()) {
		return new \WP_Error('verifier_unavailable', 'The verifier is temporarily unavailable.', array('status' => 503));
	}
	$source = Public_Web::url($request->get_param('article'));
	$target = Public_Web::url($request->get_param('destination'));
	$raw_anchor = $request->get_param('anchor') ?? '';
	if (!$source || !$target || !is_string($raw_anchor) || strlen($raw_anchor) > 640 || mb_strlen($raw_anchor) > 160) {
		return new \WP_Error('verifier_input', 'Enter two public HTTP or HTTPS URLs and an optional anchor of up to 160 characters.', array('status' => 400));
	}

	$visitor = $_SERVER['REMOTE_ADDR'] ?? '';
	$key = 'alok_bpv_' . hash_hmac('sha256', $visitor, wp_salt('nonce'));
	$attempts = (int) get_transient($key);
	if ($attempts >= 6) {
		return new \WP_Error('verifier_rate', 'Too many checks. Please wait a minute and try again.', array('status' => 429));
	}

	global $wpdb;
	$prefix = 'alok_bpv_' . substr(hash('sha256', DB_NAME . $wpdb->prefix), 0, 28);
	$lock = '';
	foreach (array($prefix . '_1', $prefix . '_2') as $name) {
		if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name)) === '1') {
			$lock = $name;
			break;
		}
	}
	if ($lock === '') {
		return new \WP_Error('verifier_busy', 'The verifier is busy. Please try again shortly.', array('status' => 429));
	}

	try {
		set_transient($key, $attempts + 1, MINUTE_IN_SECONDS);
		$web = new Checked_Web();
		$verifier = new Verifier(array($web, 'fetch'));
		return rest_ensure_response($verifier->verify($source, $target, Article::text($raw_anchor)));
	} finally {
		$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
	}
}

require_once __DIR__ . '/includes/interface.php';
