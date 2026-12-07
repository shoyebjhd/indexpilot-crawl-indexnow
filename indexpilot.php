<?php
/**
 * Plugin Name:       IndexPilot
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Instant IndexNow search pinging on post publish/update with verified key-file serving, HTTP 410 Gone crawl-budget cleaner for deleted spam URLs, archive X-Robots-Tag hygiene, and live XML sitemap indexability auditor.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       indexpilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'INDEXPILOT_VERSION', '1.0.0' );
define( 'INDEXPILOT_PATH', plugin_dir_path( __FILE__ ) );
define( 'INDEXPILOT_URL', plugin_dir_url( __FILE__ ) );
define( 'INDEXPILOT_BASENAME', plugin_basename( __FILE__ ) );
define( 'INDEXPILOT_OPT_SETTINGS', 'indexpilot_settings' );
define( 'INDEXPILOT_OPT_GONE', 'indexpilot_gone_rules' );
define( 'INDEXPILOT_OPT_LOG', 'indexpilot_ping_log' );

require_once INDEXPILOT_PATH . 'includes/class-indexpilot-crawler.php';
require_once INDEXPILOT_PATH . 'includes/class-indexpilot-admin.php';

/**
 * Return merged IndexPilot settings safely.
 *
 * @return array<string, mixed>
 */
function indexpilot_get_settings() {
	$defaults = array(
		'api_key'            => '',
		'auto_ping_publish'  => 1,
		'ping_types'         => 'post,page,product,case_study',
		'noindex_feeds'      => 1,
		'noindex_search'     => 1,
		'noindex_author'     => 1,
		'noindex_date'       => 1,
	);
	$saved = get_option( INDEXPILOT_OPT_SETTINGS, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$merged = wp_parse_args( $saved, $defaults );
	if ( '' === trim( (string) $merged['api_key'] ) ) {
		$merged['api_key'] = strtolower( wp_generate_password( 32, false, false ) );
		update_option( INDEXPILOT_OPT_SETTINGS, $merged, false );
	}
	return $merged;
}

/**
 * Retrieve stored 410 Gone de-index path rules cleanly.
 *
 * @return array<int, string>
 */
function indexpilot_get_gone_rules() {
	$raw = get_option( INDEXPILOT_OPT_GONE, array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$clean = array();
	foreach ( $raw as $row ) {
		$p = '/' . ltrim( sanitize_text_field( (string) $row ), '/' );
		if ( strlen( $p ) > 1 && ! in_array( $p, $clean, true ) ) {
			$clean[] = $p;
		}
	}
	return $clean;
}

/**
 * Initialize default plugin options with autoload disabled.
 */
function indexpilot_activate() {
	indexpilot_get_settings();
	if ( false === get_option( INDEXPILOT_OPT_GONE, false ) ) {
		add_option( INDEXPILOT_OPT_GONE, array(), '', 'no' );
	}
	if ( false === get_option( INDEXPILOT_OPT_LOG, false ) ) {
		add_option( INDEXPILOT_OPT_LOG, array(), '', 'no' );
	}
}
register_activation_hook( __FILE__, 'indexpilot_activate' );

/**
 * Add direct Studio action link in Plugins table.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function indexpilot_action_links( $links ) {
	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=indexpilot' ) ),
			esc_html__( 'IndexPilot Studio', 'indexpilot' )
		)
	);
	return $links;
}
add_filter( 'plugin_action_links_' . INDEXPILOT_BASENAME, 'indexpilot_action_links' );

IndexPilot_Crawler::init();
if ( is_admin() ) {
	IndexPilot_Admin::init();
}
