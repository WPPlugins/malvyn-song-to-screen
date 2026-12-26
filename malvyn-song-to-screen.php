<?php
/**
 * Plugin Name:       Malvyn Song to Screen
 * Plugin URI:        https://malvyn.ai/song-to-screen/
 * Description:       Turn one of your songs and one performer photo into a finished music video: pick a style, submit, and the MP4 lands in your own Media Library. One performer, no lyric subtitles, no revisions. Failed jobs are refunded in full, automatically.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Malvyn
 * Author URI:        https://malvyn.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       malvyn-song-to-screen
 * Domain Path:       /languages
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MSTS_VERSION', '1.0.0' );
define( 'MSTS_PLUGIN_FILE', __FILE__ );
define( 'MSTS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MSTS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MSTS_OPTION_KEY', 'msts_options' );
define( 'MSTS_DEFAULT_API_BASE', 'https://store.malvyn.ai/api/v1' );
define( 'MSTS_CRON_HOOK', 'msts_poll_jobs' );
define( 'MSTS_CRON_SCHEDULE', 'msts_every_two_minutes' );

/**
 * Product caps for one Song to Screen job (contract v1.4): a song
 * of 10 seconds to 6 minutes, up to 100 MB of audio, and lyrics
 * capped at 10,000 characters. The plugin refuses out-of-range
 * input at the form, before any charge; the service probes the
 * actual bytes and enforces the same limits again on its side.
 */
define( 'MSTS_MIN_DURATION_S', 10 );
define( 'MSTS_MAX_DURATION_S', 360 );
define( 'MSTS_MAX_AUDIO_BYTES', 100 * 1024 * 1024 );
define( 'MSTS_MAX_LYRICS_CHARS', 10000 );

/**
 * Launch scope (contract v1.4): 720p, 16:9 only. 1080p exists in
 * the contract and on the service, but it is not sold through
 * this plugin at launch.
 */
define( 'MSTS_LAUNCH_RESOLUTION', '720p' );

/**
 * THE RATE CONSTANT — the single place the plugin-side fallback
 * rate lives. Song to Screen charges per 10 seconds of song at
 * 720p, computed by the service from the probed song length; the
 * service is the source of truth and reports the live rate on
 * GET /account (`musicvideo_720p_per_10s`). This constant is only
 * the fallback the plugin displays and estimates with when the
 * service has not been asked yet. Its value is the Plugins room's
 * on-record recommendation (1 credit per 10 s at 720p, recorded
 * 2026-12-10 with contract v1.4) and matches the rate the live
 * service reports today. The step-3 pricing ruling is Henry's;
 * if it changes the rate, it changes HERE and nowhere else.
 */
define( 'MSTS_RATE_720P_PER_10S', 1 );

require_once MSTS_PLUGIN_DIR . 'includes/class-msts-api.php';
require_once MSTS_PLUGIN_DIR . 'includes/class-msts-pricing.php';
require_once MSTS_PLUGIN_DIR . 'includes/class-msts-admin.php';
require_once MSTS_PLUGIN_DIR . 'includes/class-msts-jobs.php';
require_once MSTS_PLUGIN_DIR . 'includes/class-msts-widget.php';

/**
 * Add the two-minute cron schedule used for job polling.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function msts_add_cron_schedule( $schedules ) {
	if ( ! isset( $schedules[ MSTS_CRON_SCHEDULE ] ) ) {
		$schedules[ MSTS_CRON_SCHEDULE ] = array(
			'interval' => 120,
			'display'  => __( 'Every Two Minutes (Malvyn Song to Screen)', 'malvyn-song-to-screen' ),
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'msts_add_cron_schedule' );

/**
 * Activation: seed default options and schedule the polling event.
 */
function msts_activate() {
	if ( false === get_option( MSTS_OPTION_KEY ) ) {
		add_option( MSTS_OPTION_KEY, Msts_Admin::default_options() );
	}
	// Make sure the custom post type exists before any flush.
	Msts_Jobs::register_post_type();
	flush_rewrite_rules();
	if ( ! wp_next_scheduled( MSTS_CRON_HOOK ) ) {
		wp_schedule_event( time(), MSTS_CRON_SCHEDULE, MSTS_CRON_HOOK );
	}
}
register_activation_hook( __FILE__, 'msts_activate' );

/**
 * Deactivation: stop the polling event. Options and jobs are kept
 * (uninstall.php is responsible for full cleanup).
 */
function msts_deactivate() {
	$timestamp = wp_next_scheduled( MSTS_CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, MSTS_CRON_HOOK );
	}
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'msts_deactivate' );

/**
 * Wire up the plugin's components.
 */
function msts_init() {
	Msts_Jobs::init();
	Msts_Widget::init();
	if ( is_admin() ) {
		Msts_Admin::init();
	}
}
add_action( 'plugins_loaded', 'msts_init' );
