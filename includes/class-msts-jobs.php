<?php
/**
 * Job lifecycle for Malvyn Song to Screen.
 *
 * Local job records live in a private custom post type (`msts_job`).
 * Submission goes through AJAX: the owner's song and performer
 * photo — both already in this site's Media Library — are uploaded
 * to the service with POST /media (contract v1.3), then the job is
 * submitted with the two media ids (contract v1.4). The service
 * never fetches media from this site. WP-Cron polls pending jobs
 * every two minutes; a completed job's single deliverable (the
 * finished music video MP4) is sideloaded into the site's own
 * Media Library; failed jobs record the automatic full refund
 * reported by the service.
 *
 * The product caps (10 seconds to 6 minutes, 100 MB of audio,
 * 10,000 lyric characters) are enforced at the form, before any
 * upload or charge, whenever WordPress can read the local file's
 * metadata; the service probes the actual bytes again on its
 * side and refuses with the same limits, so an out-of-range song
 * is never charged either way.
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job submission, polling, import, and the admin Jobs list.
 */
class Msts_Jobs {

	const POST_TYPE = 'msts_job';

	/**
	 * Deliverable kinds, in the contract's order, with the file
	 * extension and display label each one imports under. A music
	 * video job delivers exactly one file.
	 *
	 * @return array kind => array( ext, suffix, label )
	 */
	public static function file_kinds() {
		return array(
			'music_video_mp4' => array(
				'ext'    => 'mp4',
				'suffix' => '-music-video',
				'label'  => __( 'Music video (MP4)', 'malvyn-song-to-screen' ),
			),
		);
	}

	/**
	 * Plain-language messages for the service's refusal codes, so
	 * every refusal — at upload or at submit — reaches the owner in
	 * words, with the no-charge line stated where it holds.
	 *
	 * @return array service error code => message
	 */
	protected static function refusal_messages() {
		return array(
			'audio_too_short'   => __( 'That song is under 10 seconds. One job needs a song of at least 10 seconds — and no charge was made.', 'malvyn-song-to-screen' ),
			'audio_too_long'    => __( 'That song runs over 6 minutes. One job covers up to 6 minutes per song — trim it or split it, and no charge was made.', 'malvyn-song-to-screen' ),
			'audio_too_large'   => __( 'That song file is over 100 MB. Please use a smaller file (an MP3 export is ideal), and no charge was made.', 'malvyn-song-to-screen' ),
			'audio_unreadable'  => __( 'The service could not read that song. Please check the file plays and is a music recording (MP3 or WAV), and no charge was made.', 'malvyn-song-to-screen' ),
			'image_unreadable'  => __( 'The service could not read that photo. Please use a clear JPG, PNG or WebP photo of your performer, and no charge was made.', 'malvyn-song-to-screen' ),
			'media_wrong_type'  => __( 'One of those files is not the kind of media it was sent as — the song must be an audio recording and the photo must be an image. Nothing was charged.', 'malvyn-song-to-screen' ),
			'media_unreadable'  => __( 'The service could not read one of those files. Please check both files open correctly, and no charge was made.', 'malvyn-song-to-screen' ),
			'media_too_large'   => __( 'One of those files is too large for the upload path. Please use a smaller file (an MP3 export of the song is ideal), and no charge was made.', 'malvyn-song-to-screen' ),
			'media_too_long'    => __( 'That song runs over 6 minutes. One job covers up to 6 minutes per song — trim it or split it, and no charge was made.', 'malvyn-song-to-screen' ),
			'media_unavailable' => __( 'The uploaded files could not be found by the service — they may have expired. Please submit again; no charge was made.', 'malvyn-song-to-screen' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_jobs_menu' ), 11 );
		add_action( 'wp_ajax_msts_submit_job', array( __CLASS__, 'ajax_submit_job' ) );
		add_action( 'wp_ajax_msts_job_status', array( __CLASS__, 'ajax_job_status' ) );
		add_action( MSTS_CRON_HOOK, array( __CLASS__, 'poll_pending_jobs' ) );
	}

	/**
	 * The private job post type. Not public, no rewrite, no own UI —
	 * the Jobs list under the plugin menu is rendered by this class.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Malvyn Song to Screen Jobs', 'malvyn-song-to-screen' ),
					'singular_name' => __( 'Malvyn Song to Screen Job', 'malvyn-song-to-screen' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Jobs submenu under the plugin's top-level menu.
	 */
	public static function register_jobs_menu() {
		add_submenu_page(
			'malvyn-song-to-screen',
			__( 'Malvyn Song to Screen Jobs', 'malvyn-song-to-screen' ),
			__( 'Jobs', 'malvyn-song-to-screen' ),
			'manage_options',
			'malvyn-song-to-screen-jobs',
			array( __CLASS__, 'render_jobs_page' )
		);
	}

	// -----------------------------------------------------------------
	// Submission (AJAX)
	// -----------------------------------------------------------------

	/**
	 * Probe a local song file for the form-side cap checks.
	 * Returns array( 'duration' => int|null, 'size' => int|null ) —
	 * nulls when WordPress cannot read the metadata, in which case
	 * the service's own probe is the enforcement.
	 *
	 * @param string $path Absolute path to the song file.
	 * @return array
	 */
	protected static function probe_local_audio( $path ) {
		$probe = array(
			'duration' => null,
			'size'     => null,
		);
		if ( ! $path || ! file_exists( $path ) ) {
			return $probe;
		}
		$probe['size'] = (int) filesize( $path );
		if ( ! function_exists( 'wp_read_audio_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		$metadata = wp_read_audio_metadata( $path );
		if ( is_array( $metadata ) && isset( $metadata['length'] ) && $metadata['length'] ) {
			$probe['duration'] = (int) $metadata['length'];
		}
		return $probe;
	}

	/**
	 * Send a service refusal (upload or submit) back to the form,
	 * in plain language. Releases nothing — callers release any
	 * uploaded media BEFORE calling this.
	 *
	 * @param WP_Error $error Error from the API client.
	 */
	protected static function send_service_error( $error ) {
		if ( 'msts_insufficient_credits' === $error->get_error_code() ) {
			$data = $error->get_error_data();
			wp_send_json_error(
				array(
					'code'     => 'insufficient_credits',
					'message'  => $error->get_error_message(),
					'balance'  => is_array( $data ) && isset( $data['balance'] ) ? (int) $data['balance'] : 0,
					'required' => is_array( $data ) && isset( $data['required'] ) ? (int) $data['required'] : 0,
				)
			);
		}
		if ( 'msts_invalid_request' === $error->get_error_code() ) {
			$data         = $error->get_error_data();
			$service_code = is_array( $data ) && isset( $data['service_error'] ) ? (string) $data['service_error'] : '';
			$messages     = self::refusal_messages();
			wp_send_json_error(
				array(
					'code'    => '' !== $service_code ? $service_code : 'invalid_request',
					'message' => isset( $messages[ $service_code ] ) ? $messages[ $service_code ] : $error->get_error_message(),
				)
			);
		}
		wp_send_json_error( array( 'message' => $error->get_error_message() ) );
	}

	/**
	 * Release uploaded media after a failed submission (contract
	 * v1.3): a refused job leaves nothing behind on the service.
	 * Best effort — a release failure never masks the real error.
	 *
	 * @param string[] $media_ids Media ids to release.
	 */
	protected static function release_media( $media_ids ) {
		foreach ( $media_ids as $media_id ) {
			if ( '' !== (string) $media_id ) {
				Msts_API::delete_media( (string) $media_id );
			}
		}
	}

	/**
	 * AJAX: validate + upload + submit a Song to Screen job, then
	 * store the local job record.
	 *
	 * Order of operations, deliberately:
	 *  1. Consent gate — the form's disclosure must be ticked
	 *     before ANY file leaves this site (no tick, no transfer,
	 *     no service contact at all).
	 *  2. Form-side caps on the local files (no service contact).
	 *  3. Upload the song, then the photo, via POST /media. A
	 *     refusal here happens before any job or charge; the
	 *     already-uploaded file is released.
	 *  4. Submit the job with the two media ids. A refusal here
	 *     (402 included) releases both uploads — nothing is
	 *     charged and nothing is left behind.
	 */
	public static function ajax_submit_job() {
		if ( ! Msts_Admin::current_user_can_generate() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to create videos.', 'malvyn-song-to-screen' ) ), 403 );
		}
		check_ajax_referer( 'msts_widget_nonce', 'nonce' );

		// 1. The consent gate (the family's disclosure pattern from
		// plugins #5/#6): the form explains that the song and photo
		// are sent to the Malvyn service, and the box is unticked by
		// default. Without the tick, nothing is sent anywhere.
		$consent = isset( $_POST['media_consent'] ) ? sanitize_text_field( wp_unslash( $_POST['media_consent'] ) ) : '';
		if ( '1' !== $consent ) {
			wp_send_json_error(
				array(
					'code'    => 'consent_required',
					'message' => __( 'Please tick the box confirming you understand your song and photo are sent to the Malvyn service to make your video. Nothing has been sent and no charge was made.', 'malvyn-song-to-screen' ),
				)
			);
		}

		$audio_attach_id = isset( $_POST['audio_attachment_id'] ) ? absint( $_POST['audio_attachment_id'] ) : 0;
		$image_attach_id = isset( $_POST['image_attachment_id'] ) ? absint( $_POST['image_attachment_id'] ) : 0;
		$song_title      = isset( $_POST['song_title'] ) ? sanitize_text_field( wp_unslash( $_POST['song_title'] ) ) : '';
		$style           = isset( $_POST['style'] ) ? sanitize_text_field( wp_unslash( $_POST['style'] ) ) : '';
		$lyrics          = isset( $_POST['lyrics'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lyrics'] ) ) : '';

		if ( ! $audio_attach_id ) {
			wp_send_json_error( array( 'message' => __( 'Please provide your song: upload one or pick one from your Media Library.', 'malvyn-song-to-screen' ) ) );
		}
		if ( ! $image_attach_id ) {
			wp_send_json_error( array( 'message' => __( 'Please provide one performer photo: upload one or pick one from your Media Library.', 'malvyn-song-to-screen' ) ) );
		}

		$audio_path = get_attached_file( $audio_attach_id );
		$image_path = get_attached_file( $image_attach_id );
		if ( ! $audio_path || ! file_exists( (string) $audio_path ) ) {
			wp_send_json_error( array( 'message' => __( 'That song file could not be found on this site. Please pick it again.', 'malvyn-song-to-screen' ) ) );
		}
		if ( ! $image_path || ! file_exists( (string) $image_path ) ) {
			wp_send_json_error( array( 'message' => __( 'That photo file could not be found on this site. Please pick it again.', 'malvyn-song-to-screen' ) ) );
		}

		// The photo must be an image — checked against the
		// attachment's own mime type before anything is sent.
		$image_mime = (string) get_post_mime_type( $image_attach_id );
		if ( 0 !== strpos( $image_mime, 'image/' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'image_unreadable',
					'message' => __( 'That photo is not an image file. Please pick a JPG, PNG or WebP photo of your performer — and no charge was made.', 'malvyn-song-to-screen' ),
				)
			);
		}

		// 2. Form-side cap enforcement, before any upload or charge:
		// when the song is a local file, its own metadata decides.
		$probe = self::probe_local_audio( (string) $audio_path );
		if ( null !== $probe['duration'] && $probe['duration'] < MSTS_MIN_DURATION_S ) {
			wp_send_json_error(
				array(
					'code'    => 'audio_too_short',
					'message' => __( 'That song is under 10 seconds. One job needs a song of at least 10 seconds — and no charge was made.', 'malvyn-song-to-screen' ),
				)
			);
		}
		if ( null !== $probe['duration'] && $probe['duration'] > MSTS_MAX_DURATION_S ) {
			wp_send_json_error(
				array(
					'code'    => 'audio_too_long',
					'message' => __( 'That song runs over 6 minutes. One job covers up to 6 minutes per song — trim it or split it, and no charge was made.', 'malvyn-song-to-screen' ),
				)
			);
		}
		if ( null !== $probe['size'] && $probe['size'] > MSTS_MAX_AUDIO_BYTES ) {
			wp_send_json_error(
				array(
					'code'    => 'audio_too_large',
					'message' => __( 'That song file is over 100 MB. Please use a smaller file (an MP3 export is ideal), and no charge was made.', 'malvyn-song-to-screen' ),
				)
			);
		}

		// Style: the launch list only. A tampered value is refused
		// here rather than sent to a certain 422.
		if ( ! Msts_Pricing::is_valid_style( $style ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_style',
					'message' => __( 'Please pick one of the available styles.', 'malvyn-song-to-screen' ),
				)
			);
		}

		// Lyrics mirror the contract's 10,000-character cap.
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $lyrics ) > MSTS_MAX_LYRICS_CHARS ) {
			$lyrics = mb_substr( $lyrics, 0, MSTS_MAX_LYRICS_CHARS );
		} elseif ( strlen( $lyrics ) > MSTS_MAX_LYRICS_CHARS ) {
			$lyrics = substr( $lyrics, 0, MSTS_MAX_LYRICS_CHARS );
		}

		// 3. Upload both files (media-id form, contract v1.3/v1.4).
		$audio_upload = Msts_API::upload_media( (string) $audio_path, 'musicvideo', 'audio' );
		if ( is_wp_error( $audio_upload ) ) {
			self::send_service_error( $audio_upload );
		}
		$audio_media_id = isset( $audio_upload['media_id'] ) ? (string) $audio_upload['media_id'] : '';

		$image_upload = Msts_API::upload_media( (string) $image_path, 'musicvideo', 'image' );
		if ( is_wp_error( $image_upload ) ) {
			self::release_media( array( $audio_media_id ) );
			self::send_service_error( $image_upload );
		}
		$image_media_id = isset( $image_upload['media_id'] ) ? (string) $image_upload['media_id'] : '';

		// 4. Submit the job with the media ids — one form, never a
		// mix, and no duration figure (the service charges from its
		// own probe of the song).
		$body = array(
			'service'        => 'musicvideo',
			'audio_media_id' => $audio_media_id,
			'image_media_id' => $image_media_id,
			'resolution'     => MSTS_LAUNCH_RESOLUTION,
			'style'          => $style,
		);
		if ( '' !== $lyrics ) {
			$body['lyrics'] = $lyrics;
		}

		$title = '' !== $song_title
			? $song_title
			/* translators: %s: song file name. */
			: sprintf( __( 'Music Video — %s', 'malvyn-song-to-screen' ), basename( (string) $audio_path ) );

		$result = Msts_API::submit_job( $body );

		if ( is_wp_error( $result ) ) {
			// Nothing was charged (refusals precede reservation);
			// release both uploads so nothing is left behind.
			self::release_media( array( $audio_media_id, $image_media_id ) );
			self::send_service_error( $result );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
				'post_title'  => wp_trim_words( $title, 12, '…' ),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The job was accepted by the service but could not be recorded locally. Please check the Jobs list shortly.', 'malvyn-song-to-screen' ) ) );
		}

		update_post_meta( $post_id, '_msts_job_id', isset( $result['job_id'] ) ? sanitize_text_field( (string) $result['job_id'] ) : '' );
		update_post_meta( $post_id, '_msts_service', 'musicvideo' );
		update_post_meta( $post_id, '_msts_audio_attachment_id', $audio_attach_id );
		update_post_meta( $post_id, '_msts_image_attachment_id', $image_attach_id );
		update_post_meta( $post_id, '_msts_audio_media_id', $audio_media_id );
		update_post_meta( $post_id, '_msts_image_media_id', $image_media_id );
		update_post_meta( $post_id, '_msts_song_title', $song_title );
		update_post_meta( $post_id, '_msts_style', $style );
		update_post_meta( $post_id, '_msts_resolution', MSTS_LAUNCH_RESOLUTION );
		update_post_meta( $post_id, '_msts_has_lyrics', '' !== $lyrics ? 1 : 0 );
		update_post_meta( $post_id, '_msts_credits_charged', isset( $result['credits_charged'] ) ? (int) $result['credits_charged'] : 0 );
		update_post_meta( $post_id, '_msts_credits_refunded', 0 );
		update_post_meta( $post_id, '_msts_status', isset( $result['status'] ) ? sanitize_key( (string) $result['status'] ) : 'queued' );
		update_post_meta( $post_id, '_msts_files', array() );
		update_post_meta( $post_id, '_msts_result_files', '' );
		update_post_meta( $post_id, '_msts_import_attempts', 0 );
		update_post_meta( $post_id, '_msts_error', '' );

		// Fresh balance for the UI after a successful charge.
		delete_transient( Msts_Admin::ACCOUNT_TRANSIENT );

		wp_send_json_success(
			array(
				'local_id'        => $post_id,
				'job_id'          => isset( $result['job_id'] ) ? (string) $result['job_id'] : '',
				'status'          => isset( $result['status'] ) ? (string) $result['status'] : 'queued',
				'credits_charged' => isset( $result['credits_charged'] ) ? (int) $result['credits_charged'] : 0,
				'html'            => Msts_Widget::render_job_item( get_post( $post_id ) ),
			)
		);
	}

	/**
	 * AJAX: local status for a set of the current user's jobs. The
	 * front end polls this; the actual service polling happens in
	 * WP-Cron, so this endpoint only reads local records.
	 */
	public static function ajax_job_status() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in.', 'malvyn-song-to-screen' ) ), 401 );
		}
		check_ajax_referer( 'msts_widget_nonce', 'nonce' );

		$ids = array();
		if ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cast to int below.
			$ids = array_map( 'absint', wp_unslash( $_POST['ids'] ) );
		}
		$ids = array_slice( array_filter( $ids ), 0, 25 );

		$out = array();
		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				continue;
			}
			if ( (int) $post->post_author !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
				continue;
			}
			$out[] = self::job_payload( $post );
		}
		wp_send_json_success( array( 'jobs' => $out ) );
	}

	/**
	 * Normalized payload for one local job record (shared by AJAX
	 * responses and the widget renderer). `files` lists the imported
	 * deliverable; a kind not yet imported carries a zero attachment
	 * id and an empty URL.
	 *
	 * @param WP_Post $post Job post.
	 * @return array
	 */
	public static function job_payload( $post ) {
		$imported = get_post_meta( $post->ID, '_msts_files', true );
		if ( ! is_array( $imported ) ) {
			$imported = array();
		}
		$files = array();
		foreach ( self::file_kinds() as $kind => $info ) {
			$attachment_id = isset( $imported[ $kind ] ) ? (int) $imported[ $kind ] : 0;
			$files[]       = array(
				'kind'          => $kind,
				'label'         => $info['label'],
				'attachment_id' => $attachment_id,
				'url'           => $attachment_id ? (string) wp_get_attachment_url( $attachment_id ) : '',
			);
		}
		return array(
			'local_id'         => $post->ID,
			'title'            => $post->post_title,
			'service'          => (string) get_post_meta( $post->ID, '_msts_service', true ),
			'status'           => (string) get_post_meta( $post->ID, '_msts_status', true ),
			'credits_charged'  => (int) get_post_meta( $post->ID, '_msts_credits_charged', true ),
			'credits_refunded' => (int) get_post_meta( $post->ID, '_msts_credits_refunded', true ),
			'files'            => $files,
			'error'            => (string) get_post_meta( $post->ID, '_msts_error', true ),
			'date'             => get_the_date( '', $post ),
		);
	}

	// -----------------------------------------------------------------
	// Cron polling + import
	// -----------------------------------------------------------------

	/**
	 * WP-Cron: poll every locally pending job once.
	 */
	public static function poll_pending_jobs() {
		if ( ! Msts_API::is_connected() ) {
			return;
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => '_msts_status',
						'value'   => array( 'queued', 'running', 'completed' ),
						'compare' => 'IN',
					),
				),
				'no_found_rows'  => true,
			)
		);
		foreach ( $query->posts as $post ) {
			try {
				self::poll_one_job( $post );
			} catch ( Throwable $e ) {
				// One job's failure must never abort the whole run:
				// log it and continue with the remaining jobs.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( 'Malvyn Song to Screen: poll failed for job %d: %s', $post->ID, $e->getMessage() ) );
			}
		}
		wp_reset_postdata();
	}

	/**
	 * Poll one job against the service and apply the result locally.
	 *
	 * @param WP_Post $post Job post.
	 */
	protected static function poll_one_job( $post ) {
		$job_id = (string) get_post_meta( $post->ID, '_msts_job_id', true );
		if ( '' === $job_id ) {
			update_post_meta( $post->ID, '_msts_status', 'failed' );
			update_post_meta( $post->ID, '_msts_error', __( 'Missing service job reference.', 'malvyn-song-to-screen' ) );
			return;
		}

		$local_status = (string) get_post_meta( $post->ID, '_msts_status', true );

		// Locally "completed" here means the file is ready but the
		// Media Library import has not finished yet — retry the
		// import from the stored file list without asking the
		// service again.
		if ( 'completed' === $local_status ) {
			$files = json_decode( (string) get_post_meta( $post->ID, '_msts_result_files', true ), true );
			if ( is_array( $files ) && $files ) {
				self::import_files( $post, $files );
			}
			return;
		}

		$remote = Msts_API::get_job( $job_id );
		if ( is_wp_error( $remote ) ) {
			// Transient service problem: leave the job pending and let
			// the next cron run try again.
			return;
		}

		$status = isset( $remote['status'] ) ? sanitize_key( (string) $remote['status'] ) : $local_status;
		update_post_meta( $post->ID, '_msts_credits_charged', isset( $remote['credits_charged'] ) ? (int) $remote['credits_charged'] : (int) get_post_meta( $post->ID, '_msts_credits_charged', true ) );
		update_post_meta( $post->ID, '_msts_credits_refunded', isset( $remote['credits_refunded'] ) ? (int) $remote['credits_refunded'] : 0 );

		if ( 'failed' === $status ) {
			update_post_meta( $post->ID, '_msts_status', 'failed' );
			update_post_meta(
				$post->ID,
				'_msts_error',
				isset( $remote['error'] ) && $remote['error'] ? sanitize_text_field( (string) $remote['error'] ) : __( 'The music video failed.', 'malvyn-song-to-screen' )
			);
			delete_transient( Msts_Admin::ACCOUNT_TRANSIENT );
			return;
		}

		if ( 'completed' === $status ) {
			$files = isset( $remote['files'] ) && is_array( $remote['files'] ) ? $remote['files'] : array();
			if ( ! $files ) {
				update_post_meta( $post->ID, '_msts_status', 'failed' );
				update_post_meta( $post->ID, '_msts_error', __( 'The music video completed but no file was returned.', 'malvyn-song-to-screen' ) );
				return;
			}
			update_post_meta( $post->ID, '_msts_result_files', wp_json_encode( $files ) );
			update_post_meta( $post->ID, '_msts_status', 'completed' );
			self::import_files( $post, $files );
			return;
		}

		// queued / running — record progress and wait for the next run.
		update_post_meta( $post->ID, '_msts_status', $status );
	}

	/**
	 * Download a finished job's deliverable and sideload it into
	 * the Media Library. A kind already imported is skipped, so a
	 * retry only fetches what is missing. Bounded retries: after
	 * five incomplete passes the job is marked import_failed so it
	 * stops consuming cron runs. Music videos run long — a
	 * three-minute song took about twelve minutes in the proving
	 * run — so the download timeout is generous.
	 *
	 * @param WP_Post $post  Job post.
	 * @param array   $files The service's files list ({kind, url}).
	 */
	protected static function import_files( $post, $files ) {
		$imported = get_post_meta( $post->ID, '_msts_files', true );
		if ( ! is_array( $imported ) ) {
			$imported = array();
		}
		$kinds = self::file_kinds();

		$remote_by_kind = array();
		foreach ( $files as $file ) {
			if ( isset( $file['kind'], $file['url'] ) && isset( $kinds[ $file['kind'] ] ) ) {
				$remote_by_kind[ $file['kind'] ] = (string) $file['url'];
			}
		}
		$missing = array_diff_key( $remote_by_kind, $imported );
		if ( ! $missing ) {
			update_post_meta( $post->ID, '_msts_status', 'imported' );
			update_post_meta( $post->ID, '_msts_error', '' );
			return;
		}

		$attempts = (int) get_post_meta( $post->ID, '_msts_import_attempts', true );
		if ( $attempts >= 5 ) {
			update_post_meta( $post->ID, '_msts_status', 'import_failed' );
			update_post_meta( $post->ID, '_msts_error', __( 'The finished video could not be imported into the Media Library after several attempts.', 'malvyn-song-to-screen' ) );
			return;
		}
		update_post_meta( $post->ID, '_msts_import_attempts', $attempts + 1 );

		// wp_tempnam() and media_handle_sideload() live in wp-admin
		// includes, which WP-Cron never loads — require them up front,
		// before anything uses them.
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$song_title = (string) get_post_meta( $post->ID, '_msts_song_title', true );
		$base       = '' !== $song_title
			? sanitize_file_name( strtolower( $song_title ) )
			: 'malvyn-music-video-' . $post->ID;

		foreach ( $missing as $kind => $url ) {
			$info = $kinds[ $kind ];
			$name = $base . $info['suffix'] . '.' . $info['ext'];

			$response = wp_remote_get(
				$url,
				array(
					'timeout'  => 300,
					'stream'   => true,
					'filename' => wp_tempnam( $url ),
				)
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: download error message from WordPress. */
				self::record_import_error( $post, sprintf( __( 'Download failed: %s', 'malvyn-song-to-screen' ), $response->get_error_message() ) );
				continue;
			}
			$tmp = isset( $response['filename'] ) ? $response['filename'] : '';
			if ( ! $tmp || ! file_exists( $tmp ) ) {
				self::record_import_error( $post, __( 'A downloaded file could not be found on disk.', 'malvyn-song-to-screen' ) );
				continue;
			}

			$file = array(
				'name'     => sanitize_file_name( $name ),
				'tmp_name' => $tmp,
			);

			$attachment_id = media_handle_sideload( $file, $post->ID, $post->post_title . ' — ' . $info['label'] );
			if ( is_wp_error( $attachment_id ) ) {
				if ( file_exists( $tmp ) ) {
					// media_handle_sideload normally removes the temp
					// file; make sure we never leak one.
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					unlink( $tmp );
				}
				/* translators: %s: import error message from WordPress. */
				self::record_import_error( $post, sprintf( __( 'Media Library import failed: %s', 'malvyn-song-to-screen' ), $attachment_id->get_error_message() ) );
				continue;
			}

			$imported[ $kind ] = (int) $attachment_id;
			update_post_meta( $post->ID, '_msts_files', $imported );
		}

		if ( ! array_diff_key( $remote_by_kind, $imported ) ) {
			update_post_meta( $post->ID, '_msts_status', 'imported' );
			update_post_meta( $post->ID, '_msts_error', '' );
		}
	}

	/**
	 * Record why an import attempt failed — in the job record, so the
	 * failure is diagnosable from the Jobs list, and in the PHP error
	 * log. The job stays in its pending-import state; the attempt cap
	 * in import_files() still ends retries as import_failed.
	 *
	 * @param WP_Post $post    Job post.
	 * @param string  $message Failure reason.
	 */
	protected static function record_import_error( $post, $message ) {
		update_post_meta( $post->ID, '_msts_error', $message );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( 'Malvyn Song to Screen: import failed for job %d: %s', $post->ID, $message ) );
	}

	// -----------------------------------------------------------------
	// Admin Jobs list
	// -----------------------------------------------------------------

	/**
	 * Simple Jobs list under the plugin menu: status, refund state,
	 * and the delivered video for every job on the site
	 * (administrators only).
	 */
	public static function render_jobs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-song-to-screen' ) );
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		?>
		<div class="wrap msts-jobs-page">
			<h1><?php esc_html_e( 'Malvyn Song to Screen — Jobs', 'malvyn-song-to-screen' ); ?></h1>
			<p><?php esc_html_e( 'Music video jobs submitted from this site. Failed jobs are refunded in full, automatically — the refund column shows what the service returned.', 'malvyn-song-to-screen' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Job', 'malvyn-song-to-screen' ); ?></th>
						<th><?php esc_html_e( 'Status', 'malvyn-song-to-screen' ); ?></th>
						<th><?php esc_html_e( 'Charged', 'malvyn-song-to-screen' ); ?></th>
						<th><?php esc_html_e( 'Refunded', 'malvyn-song-to-screen' ); ?></th>
						<th><?php esc_html_e( 'Video', 'malvyn-song-to-screen' ); ?></th>
						<th><?php esc_html_e( 'Submitted by', 'malvyn-song-to-screen' ); ?></th>
						<th><?php esc_html_e( 'Date', 'malvyn-song-to-screen' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $query->have_posts() ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No jobs yet.', 'malvyn-song-to-screen' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $query->posts as $post ) :
					$payload = self::job_payload( $post );
					$author  = get_userdata( (int) $post->post_author );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $payload['title'] ); ?></strong>
							<?php if ( $payload['error'] ) : ?>
								<br /><span class="msts-job-error"><?php echo esc_html( $payload['error'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $payload['status'] ); ?></td>
						<td><?php echo esc_html( (string) $payload['credits_charged'] ); ?></td>
						<td><?php echo esc_html( (string) $payload['credits_refunded'] ); ?></td>
						<td>
							<?php
							$links = array();
							foreach ( $payload['files'] as $file ) {
								if ( $file['url'] ) {
									$links[] = '<a href="' . esc_url( $file['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $file['label'] ) . '</a>';
								}
							}
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- links are escaped above.
							echo $links ? implode( '<br />', $links ) : '—';
							?>
						</td>
						<td><?php echo esc_html( $author ? $author->display_name : '' ); ?></td>
						<td><?php echo esc_html( $payload['date'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		wp_reset_postdata();
	}
}
