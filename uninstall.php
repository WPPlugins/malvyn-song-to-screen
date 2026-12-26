<?php
/**
 * Malvyn Song to Screen — uninstall cleanup.
 *
 * Removes the plugin's options, cached account transient, scheduled
 * polling event, and all local job records. Imported media files
 * (the finished music videos, and the owner's own songs and
 * photos) are the site owner's property and are deliberately NOT
 * deleted.
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Options and transients.
delete_option( 'msts_options' );
delete_transient( 'msts_account_cache' );

// Scheduled polling event.
$msts_timestamp = wp_next_scheduled( 'msts_poll_jobs' );
if ( $msts_timestamp ) {
	wp_unschedule_event( $msts_timestamp, 'msts_poll_jobs' );
}
wp_clear_scheduled_hook( 'msts_poll_jobs' );

// Local job records (posts + their meta). Media Library attachments
// created from finished jobs are left untouched on purpose.
$msts_jobs = get_posts(
	array(
		'post_type'      => 'msts_job',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $msts_jobs as $msts_job_id ) {
	wp_delete_post( (int) $msts_job_id, true );
}
