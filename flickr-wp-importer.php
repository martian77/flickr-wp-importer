<?php
/**
 * Plugin Name: Flickr WP Importer
 * Description: Imports Flickr photos with a configurable tag and creates WordPress image posts.
 * Version:     1.0.1
 * Author:      Ellie Martin
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: flickr-wp-importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLICKR_WP_IMPORTER_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLICKR_WP_IMPORTER_URL', plugin_dir_url( __FILE__ ) );

require_once FLICKR_WP_IMPORTER_DIR . 'includes/class-flickr-api.php';
require_once FLICKR_WP_IMPORTER_DIR . 'includes/class-importer.php';
require_once FLICKR_WP_IMPORTER_DIR . 'includes/class-settings.php';

register_activation_hook( __FILE__, 'flickr_wp_importer_activate' );
register_deactivation_hook( __FILE__, 'flickr_wp_importer_deactivate' );

function flickr_wp_importer_activate() {
	if ( ! wp_next_scheduled( 'flickr_wp_importer_cron' ) ) {
		wp_schedule_event( time(), 'hourly', 'flickr_wp_importer_cron' );
	}
}

function flickr_wp_importer_deactivate() {
	wp_clear_scheduled_hook( 'flickr_wp_importer_cron' );
}

add_action( 'flickr_wp_importer_cron', 'flickr_wp_importer_run_cron' );

function flickr_wp_importer_run_cron() {
	$options = get_option( 'flickr_importer_options', array() );
	if ( empty( $options['api_key'] ) || empty( $options['user_id'] ) || empty( $options['watch_tag'] ) ) {
		return;
	}
	$api      = new Flickr_API( $options['api_key'] );
	$importer = new Flickr_Importer( $api, $options );
	$importer->run();
}

if ( is_admin() ) {
	new Flickr_Importer_Settings();
}

add_action( 'init', 'flickr_wp_importer_register_blocks' );

function flickr_wp_importer_register_blocks() {
	register_block_type(
		FLICKR_WP_IMPORTER_DIR . 'blocks/source-link',
		array(
			'render_callback' => 'flickr_wp_importer_render_source_link',
		)
	);
}

function flickr_wp_importer_render_source_link() {
	$url = get_post_meta( get_the_ID(), 'flickr_photo_url', true );
	if ( ! $url ) {
		return '';
	}
	return '<p class="flickr-source-link">Originally posted at: <a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>';
}
