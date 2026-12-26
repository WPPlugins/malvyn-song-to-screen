<?php
/**
 * Creation form for Malvyn Song to Screen.
 *
 * One renderer serves the wp-admin Studio page, the
 * [malvyn_song_to_screen] shortcode and the Gutenberg block.
 * Layout: a left-hand column carries the plain-English guidance
 * (what the service makes, and its honest limits — one performer,
 * no lyric subtitles, no revisions, 720p at launch); beside it
 * sits the form — a song and ONE performer photo, both picked
 * from the Media Library (the media-id transport needs the files
 * on this site; there is no paste-a-URL route), a style preset,
 * an optional song title and lyrics, and the disclosure +
 * consent line the family pattern requires — and below, the
 * signed-in user's job list with live status and the finished
 * video. All appearance choices come from the plugin's design
 * settings (accent colour, layout, button label).
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Song to Screen form renderer.
 */
class Msts_Widget {

	/**
	 * Whether assets have been enqueued for this request already.
	 *
	 * @var bool
	 */
	protected static $assets_enqueued = false;

	/**
	 * Number of widgets rendered in this request (for unique ids).
	 *
	 * @var int
	 */
	protected static $instance_count = 0;

	/**
	 * Register the shortcode and the block.
	 */
	public static function init() {
		add_shortcode( 'malvyn_song_to_screen', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the Gutenberg block from block.json, rendering on the
	 * server through the same code path as the shortcode.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			MSTS_PLUGIN_DIR . 'block',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes (unused in v1).
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		return self::render();
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes (unused in v1).
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return self::render();
	}

	/**
	 * Enqueue the form's CSS/JS once per request. Public: the
	 * wp-admin Studio page enqueues through here too.
	 */
	public static function enqueue_assets() {
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		wp_enqueue_style(
			'msts-widget',
			MSTS_PLUGIN_URL . 'assets/css/widget.css',
			array(),
			MSTS_VERSION
		);
		wp_enqueue_script(
			'msts-widget',
			MSTS_PLUGIN_URL . 'assets/js/widget.js',
			array(),
			MSTS_VERSION,
			true
		);
		// The media modal powers the form's upload / Media Library
		// pick buttons. Only users who may upload get the stack.
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		$account = Msts_API::is_connected() ? Msts_Admin::get_account_cached() : null;
		$rate    = Msts_Pricing::rate_720p_per_10s( is_array( $account ) ? $account : null );

		wp_localize_script(
			'msts-widget',
			'mstsWidget',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'msts_widget_nonce' ),
				'rate720'      => $rate,
				'pollInterval' => 15000,
				'strings'      => array(
					'working'      => __( 'Working…', 'malvyn-song-to-screen' ),
					'submitting'   => __( 'Submitting…', 'malvyn-song-to-screen' ),
					'queued'       => __( 'Queued', 'malvyn-song-to-screen' ),
					'running'      => __( 'Making your video…', 'malvyn-song-to-screen' ),
					'completed'    => __( 'Importing…', 'malvyn-song-to-screen' ),
					'imported'     => __( 'Ready', 'malvyn-song-to-screen' ),
					'failed'       => __( 'Failed', 'malvyn-song-to-screen' ),
					'importFailed' => __( 'Import failed', 'malvyn-song-to-screen' ),
					/* translators: %d: number of credits refunded. */
					'refunded'     => __( 'Refunded in full: %d credits.', 'malvyn-song-to-screen' ),
					'needAudio'    => __( 'Please provide your song first.', 'malvyn-song-to-screen' ),
					'needImage'    => __( 'Please provide one performer photo.', 'malvyn-song-to-screen' ),
					'needConsent'  => __( 'Please tick the box so we can send your song and photo to the service.', 'malvyn-song-to-screen' ),
					'networkError' => __( 'Something went wrong. Please try again.', 'malvyn-song-to-screen' ),
					'pickAudioTitle'  => __( 'Choose your song', 'malvyn-song-to-screen' ),
					'pickAudioButton' => __( 'Use this song', 'malvyn-song-to-screen' ),
					'pickImageTitle'  => __( 'Choose your performer photo', 'malvyn-song-to-screen' ),
					'pickImageButton' => __( 'Use this photo', 'malvyn-song-to-screen' ),
				),
			)
		);
	}

	/**
	 * Render the creation form + the user's job list.
	 *
	 * @return string HTML.
	 */
	public static function render() {
		if ( ! is_user_logged_in() ) {
			return '<div class="msts-widget msts-notice"><p>' . esc_html__( 'Please sign in to use Malvyn Song to Screen.', 'malvyn-song-to-screen' ) . '</p></div>';
		}
		if ( ! Msts_Admin::current_user_can_generate() ) {
			return '<div class="msts-widget msts-notice"><p>' . esc_html__( 'Your account does not have access to Song to Screen. Please ask a site administrator if you need access.', 'malvyn-song-to-screen' ) . '</p></div>';
		}
		if ( ! Msts_API::is_connected() ) {
			$message = current_user_can( 'manage_options' )
				? __( 'Malvyn Song to Screen is not connected yet. Add your API key in the plugin settings to start creating.', 'malvyn-song-to-screen' )
				: __( 'Malvyn Song to Screen is not available right now. Please check back shortly.', 'malvyn-song-to-screen' );
			return '<div class="msts-widget msts-notice"><p>' . esc_html( $message ) . '</p></div>';
		}

		self::enqueue_assets();
		self::$instance_count++;

		$options = Msts_Admin::get_options();
		$accent  = sanitize_hex_color( $options['accent_color'] );
		if ( ! $accent ) {
			$accent = Msts_Admin::default_options()['accent_color'];
		}
		$account = Msts_Admin::get_account_cached();
		$rate    = Msts_Pricing::rate_720p_per_10s( is_array( $account ) ? $account : null );

		ob_start();
		?>
		<div class="msts-widget msts-layout-<?php echo esc_attr( $options['layout'] ); ?>" style="--msts-accent: <?php echo esc_attr( $accent ); ?>;">
			<div class="msts-columns">
				<aside class="msts-guide" aria-label="<?php esc_attr_e( 'How Song to Screen works', 'malvyn-song-to-screen' ); ?>">
					<h3 class="msts-guide-heading"><?php esc_html_e( 'Your song, on screen', 'malvyn-song-to-screen' ); ?></h3>
					<p><?php esc_html_e( 'Give it a recording of your song and one photo of your performer. Our proprietary production engine builds a finished music video around them — scenes chosen to fit your song — and the MP4 lands in your Media Library.', 'malvyn-song-to-screen' ); ?></p>
					<p><strong><?php esc_html_e( 'One performer, one photo.', 'malvyn-song-to-screen' ); ?></strong> <?php esc_html_e( 'The video stars the one person in your photo. There is no cast, no second performer, and no group shot — pick the face the song belongs to.', 'malvyn-song-to-screen' ); ?></p>
					<p><strong><?php esc_html_e( 'No lyric subtitles.', 'malvyn-song-to-screen' ); ?></strong> <?php esc_html_e( 'The finished video carries no subtitles or captions, ever. Lyrics you paste in are a production input only — they help shape the video — and they never appear as text on screen.', 'malvyn-song-to-screen' ); ?></p>
					<p><strong><?php esc_html_e( 'No revisions.', 'malvyn-song-to-screen' ); ?></strong> <?php esc_html_e( 'One job buys one render: there are no re-takes, edits or variants. If you want a different result, that is a new job with a new charge.', 'malvyn-song-to-screen' ); ?></p>
					<p>
					<?php
					printf(
						/* translators: %d: rate in credits per 10 seconds of song. */
						esc_html__( '720p, widescreen (16:9). Songs from 10 seconds to 6 minutes, up to 100 MB. Cost: %d credit(s) per 10 seconds of song — the exact charge follows your song\'s length, and a video takes minutes to make, roughly in proportion to the song.', 'malvyn-song-to-screen' ),
						(int) $rate
					);
					?>
					</p>
					<p><?php esc_html_e( 'If a job fails for any reason, its credits are refunded in full, automatically.', 'malvyn-song-to-screen' ); ?></p>
				</aside>

				<div class="msts-main">
					<form class="msts-form msts-form-musicvideo" novalidate>
						<?php $can_upload = current_user_can( 'upload_files' ); ?>
						<label class="msts-field-label" for="<?php echo esc_attr( self::uid( 'audio' ) ); ?>"><?php esc_html_e( 'Your song', 'malvyn-song-to-screen' ); ?></label>
						<div class="msts-field-row">
							<input type="text" class="msts-audio-name" id="<?php echo esc_attr( self::uid( 'audio' ) ); ?>" placeholder="<?php esc_attr_e( 'No song chosen yet', 'malvyn-song-to-screen' ); ?>" readonly />
							<input type="hidden" class="msts-audio-attachment" value="" />
							<?php if ( $can_upload ) : ?>
								<button type="button" class="msts-pick-button" data-msts-pick="audio"><?php esc_html_e( 'Upload or pick', 'malvyn-song-to-screen' ); ?></button>
							<?php endif; ?>
						</div>
						<p class="msts-form-note"><?php esc_html_e( 'An MP3 or WAV recording of your song, 10 seconds to 6 minutes, up to 100 MB. The song must already be on this site — upload it or pick it from your Media Library.', 'malvyn-song-to-screen' ); ?></p>

						<label class="msts-field-label" for="<?php echo esc_attr( self::uid( 'image' ) ); ?>"><?php esc_html_e( 'Your performer photo (one person)', 'malvyn-song-to-screen' ); ?></label>
						<div class="msts-field-row">
							<input type="text" class="msts-image-name" id="<?php echo esc_attr( self::uid( 'image' ) ); ?>" placeholder="<?php esc_attr_e( 'No photo chosen yet', 'malvyn-song-to-screen' ); ?>" readonly />
							<input type="hidden" class="msts-image-attachment" value="" />
							<?php if ( $can_upload ) : ?>
								<button type="button" class="msts-pick-button" data-msts-pick="image"><?php esc_html_e( 'Upload or pick', 'malvyn-song-to-screen' ); ?></button>
							<?php endif; ?>
						</div>
						<p class="msts-form-note"><?php esc_html_e( 'One clear photo of the one performer — JPG, PNG or WebP. This is the person your video stars.', 'malvyn-song-to-screen' ); ?></p>

						<label class="msts-field-label" for="<?php echo esc_attr( self::uid( 'style' ) ); ?>"><?php esc_html_e( 'Style', 'malvyn-song-to-screen' ); ?></label>
						<select class="msts-style" id="<?php echo esc_attr( self::uid( 'style' ) ); ?>">
							<?php foreach ( Msts_Pricing::style_presets() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>

						<label class="msts-field-label" for="<?php echo esc_attr( self::uid( 'title' ) ); ?>"><?php esc_html_e( 'Song title (optional)', 'malvyn-song-to-screen' ); ?></label>
						<input type="text" class="msts-song-title" id="<?php echo esc_attr( self::uid( 'title' ) ); ?>" maxlength="200" />
						<p class="msts-form-note"><?php esc_html_e( 'Names your video in the job list and the Media Library.', 'malvyn-song-to-screen' ); ?></p>

						<label class="msts-field-label" for="<?php echo esc_attr( self::uid( 'lyrics' ) ); ?>"><?php esc_html_e( 'Lyrics (optional)', 'malvyn-song-to-screen' ); ?></label>
						<textarea class="msts-lyrics" id="<?php echo esc_attr( self::uid( 'lyrics' ) ); ?>" rows="5" maxlength="<?php echo esc_attr( (string) MSTS_MAX_LYRICS_CHARS ); ?>"></textarea>
						<p class="msts-form-note"><?php esc_html_e( 'Lyrics help shape the video\'s scenes. They are a production input only: the finished video carries no lyric subtitles or captions. Up to 10,000 characters.', 'malvyn-song-to-screen' ); ?></p>

						<p class="msts-disclosure"><?php esc_html_e( 'What happens when you submit: your song and your photo are uploaded to the Malvyn generation service, which makes your video. The files are sent before the job runs — that is how the service checks them and works out the exact charge from your song\'s length — and the finished video is downloaded back into your Media Library. The uploaded copies are kept only while your job runs and are then deleted.', 'malvyn-song-to-screen' ); ?></p>
						<label class="msts-consent">
							<input type="checkbox" class="msts-media-consent" name="media_consent" value="1" />
							<?php esc_html_e( 'I understand my song and photo are sent to the Malvyn service to make my video.', 'malvyn-song-to-screen' ); ?>
						</label>

						<p class="msts-form-note">
						<?php
						printf(
							/* translators: %d: rate in credits per 10 seconds of song. */
							esc_html__( 'This video costs %d credit(s) per 10 seconds of song. If it fails, every credit comes back in full, automatically.', 'malvyn-song-to-screen' ),
							(int) $rate
						);
						?>
						</p>
						<button type="submit" class="msts-submit"><?php echo esc_html( $options['button_label'] ); ?></button>
					</form>

					<div class="msts-message" role="status" aria-live="polite"></div>

					<div class="msts-jobs">
						<h3 class="msts-jobs-heading"><?php esc_html_e( 'Your music videos', 'malvyn-song-to-screen' ); ?></h3>
						<ul class="msts-job-list">
							<?php
							$jobs = self::current_user_jobs();
							if ( ! $jobs ) {
								echo '<li class="msts-job-empty">' . esc_html__( 'Nothing yet — your finished music videos will appear here and in your Media Library.', 'malvyn-song-to-screen' ) . '</li>';
							}
							foreach ( $jobs as $job ) {
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_job_item escapes all dynamic values.
								echo self::render_job_item( $job );
							}
							?>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Unique-ish element id suffix per widget instance, so multiple
	 * widgets on one page keep their labels valid.
	 *
	 * @param string $part Element name.
	 * @return string
	 */
	protected static function uid( $part ) {
		return 'msts-' . $part . '-' . max( 1, self::$instance_count );
	}

	/**
	 * The current user's most recent jobs.
	 *
	 * @param int $limit Max jobs to return.
	 * @return WP_Post[]
	 */
	public static function current_user_jobs( $limit = 10 ) {
		$query = new WP_Query(
			array(
				'post_type'      => Msts_Jobs::POST_TYPE,
				'post_status'    => 'publish',
				'author'         => get_current_user_id(),
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		return $query->posts;
	}

	/**
	 * Render one job list item. Used by the widget, and returned by the
	 * submit AJAX handler so the new job appears without a page reload.
	 *
	 * @param WP_Post $post Job post.
	 * @return string HTML.
	 */
	public static function render_job_item( $post ) {
		$payload = Msts_Jobs::job_payload( $post );
		$status  = $payload['status'];
		$labels  = array(
			'queued'        => __( 'Queued', 'malvyn-song-to-screen' ),
			'running'       => __( 'Making your video…', 'malvyn-song-to-screen' ),
			'completed'     => __( 'Importing…', 'malvyn-song-to-screen' ),
			'imported'      => __( 'Ready', 'malvyn-song-to-screen' ),
			'failed'        => __( 'Failed', 'malvyn-song-to-screen' ),
			'import_failed' => __( 'Import failed', 'malvyn-song-to-screen' ),
		);
		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;

		ob_start();
		?>
		<li class="msts-job msts-job-<?php echo esc_attr( $status ); ?>" data-local-id="<?php echo esc_attr( (string) $payload['local_id'] ); ?>" data-status="<?php echo esc_attr( $status ); ?>">
			<div class="msts-job-head">
				<span class="msts-job-title"><?php echo esc_html( $payload['title'] ); ?></span>
				<span class="msts-job-status"><?php echo esc_html( $label ); ?></span>
			</div>
			<div class="msts-job-meta">
				<?php esc_html_e( 'Song to Screen', 'malvyn-song-to-screen' ); ?>
				· <?php echo esc_html( $payload['date'] ); ?>
				<?php if ( $payload['credits_charged'] ) : ?>
					· <?php
					printf(
						/* translators: %d: credits charged. */
						esc_html__( '%d credit(s)', 'malvyn-song-to-screen' ),
						(int) $payload['credits_charged']
					);
					?>
				<?php endif; ?>
			</div>
			<?php if ( 'failed' === $status ) : ?>
				<p class="msts-job-refund">
					<?php
					printf(
						/* translators: %d: credits refunded. */
						esc_html__( 'This video failed and was refunded in full: %d credit(s) back on your account.', 'malvyn-song-to-screen' ),
						(int) $payload['credits_refunded']
					);
					?>
				</p>
				<?php if ( $payload['error'] ) : ?>
					<p class="msts-job-error"><?php echo esc_html( $payload['error'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( 'imported' === $status ) : ?>
				<p class="msts-job-files">
					<?php foreach ( $payload['files'] as $file ) : ?>
						<?php if ( $file['url'] ) : ?>
							<a class="msts-job-file" href="<?php echo esc_url( $file['url'] ); ?>" download><?php echo esc_html( $file['label'] ); ?></a>
						<?php endif; ?>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
		</li>
		<?php
		return ob_get_clean();
	}
}
