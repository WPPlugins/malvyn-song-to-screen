<?php
/**
 * API client for the Malvyn generation service.
 *
 * Implements the plugin side of API contract v1 + the v1.3 media
 * upload addendum + the v1.4 music video (Song to Screen)
 * addendum: Bearer key auth, idempotency keys on every POST, and
 * WP_Error values shaped after the service's error responses
 * (401 / 402 / 409 / 413 / 422). For 422s the service's machine
 * error code (e.g. media_unavailable) rides along in the WP_Error
 * data so the UI can speak precisely about what was refused.
 *
 * Song to Screen jobs are submitted in the MEDIA-ID form only
 * (v1.4, normative for plugins): the song and the performer photo
 * are uploaded to the service with POST /media first, and the job
 * references the returned media ids. The plugin never asks the
 * service to fetch media from this site by URL — shared hosting
 * of a common class refuses those fetches outright (the 403 field
 * finding behind contract v1.3), which would strand a paid job.
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin client over wp_remote_* for the generation service.
 */
class Msts_API {

	/**
	 * Get the configured API base URL (no trailing slash).
	 *
	 * @return string
	 */
	public static function base_url() {
		$options = get_option( MSTS_OPTION_KEY, array() );
		$base    = isset( $options['api_base_url'] ) && '' !== $options['api_base_url']
			? $options['api_base_url']
			: MSTS_DEFAULT_API_BASE;
		return untrailingslashit( $base );
	}

	/**
	 * Get the stored API key, or an empty string when not connected.
	 *
	 * @return string
	 */
	public static function api_key() {
		$options = get_option( MSTS_OPTION_KEY, array() );
		return isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
	}

	/**
	 * Whether an API key has been saved.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::api_key();
	}

	/**
	 * Perform a request against the service.
	 *
	 * @param string     $method HTTP method (GET, POST or DELETE).
	 * @param string     $path   Path relative to the base URL, e.g. "/account".
	 * @param array|null $body   JSON body for POSTs, or null.
	 * @param array|null $raw    Optional raw request instead of a JSON
	 *                           body: array( 'body' => string,
	 *                           'content_type' => string,
	 *                           'timeout' => int ). Used by the
	 *                           multipart media upload (v1.3); a raw
	 *                           POST still carries an Idempotency-Key.
	 * @return array|WP_Error Decoded response body on success, WP_Error on failure.
	 *                        For 402 responses the WP_Error data carries
	 *                        array( 'balance' => int, 'required' => int );
	 *                        for 422 / 409 responses it carries
	 *                        array( 'service_error' => string ).
	 */
	protected static function request( $method, $path, $body = null, $raw = null ) {
		$key = self::api_key();
		if ( '' === $key ) {
			return new WP_Error(
				'msts_no_api_key',
				__( 'No API key is configured. An administrator can connect one under Malvyn Song to Screen settings.', 'malvyn-song-to-screen' )
			);
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Accept'        => 'application/json',
		);

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);

		if ( null !== $raw ) {
			$headers['Content-Type'] = (string) $raw['content_type'];
			if ( 'POST' === $method ) {
				$headers['Idempotency-Key'] = wp_generate_uuid4();
			}
			$args['headers'] = $headers;
			$args['body']    = (string) $raw['body'];
			if ( isset( $raw['timeout'] ) ) {
				$args['timeout'] = (int) $raw['timeout'];
			}
		} elseif ( 'POST' === $method ) {
			$headers['Content-Type']    = 'application/json';
			$headers['Idempotency-Key'] = wp_generate_uuid4();
			$args['headers']            = $headers;
			$args['body']               = wp_json_encode( null === $body ? new stdClass() : $body );
		}

		$response = wp_remote_request( self::base_url() . $path, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'msts_http_error',
				sprintf(
					/* translators: %s: transport error message from WordPress. */
					__( 'Could not reach the generation service: %s', 'malvyn-song-to-screen' ),
					$response->get_error_message()
				)
			);
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$rawbody = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $rawbody, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}

		if ( 200 === $code || 201 === $code || 204 === $code ) {
			return $decoded;
		}

		switch ( $code ) {
			case 401:
				return new WP_Error(
					'msts_unauthorized',
					__( 'The API key was not accepted. Check the key in Malvyn Song to Screen settings and try again.', 'malvyn-song-to-screen' )
				);
			case 402:
				return new WP_Error(
					'msts_insufficient_credits',
					__( 'Not enough credits on your account for this video.', 'malvyn-song-to-screen' ),
					array(
						'balance'  => isset( $decoded['balance'] ) ? (int) $decoded['balance'] : 0,
						'required' => isset( $decoded['required'] ) ? (int) $decoded['required'] : 0,
					)
				);
			case 413:
				// The media transport ceiling (the web server in
				// front of the service) refused the upload before
				// the service could probe it. Surface it as the
				// too-large refusal it is, never as a bare HTTP
				// number — see PLUGIN-PLAN.md, transport ceiling.
				return new WP_Error(
					'msts_invalid_request',
					__( 'That file is too large for the upload path. Please use a smaller file (an MP3 export of the song is ideal), and no charge was made.', 'malvyn-song-to-screen' ),
					array( 'service_error' => 'media_too_large' )
				);
			case 422:
				$message = isset( $decoded['message'] ) && '' !== $decoded['message']
					? (string) $decoded['message']
					: __( 'The generation service rejected the request.', 'malvyn-song-to-screen' );
				return new WP_Error(
					'msts_invalid_request',
					$message,
					array(
						'service_error' => isset( $decoded['error'] ) ? (string) $decoded['error'] : '',
					)
				);
			case 409:
				// Deleting media that is bound to a live job is
				// refused (contract v1.3); the service's retention
				// rule governs bound media instead.
				$message = isset( $decoded['message'] ) && '' !== $decoded['message']
					? (string) $decoded['message']
					: __( 'That media is in use by a running job and cannot be released yet.', 'malvyn-song-to-screen' );
				return new WP_Error(
					'msts_media_bound',
					$message,
					array(
						'service_error' => isset( $decoded['error'] ) ? (string) $decoded['error'] : '',
					)
				);
			default:
				return new WP_Error(
					'msts_service_error',
					sprintf(
						/* translators: %d: HTTP status code returned by the service. */
						__( 'The generation service returned an unexpected response (HTTP %d). Please try again shortly.', 'malvyn-song-to-screen' ),
						$code
					)
				);
		}
	}

	/**
	 * GET /account — account name, credit balance, enabled services, rates.
	 *
	 * @return array|WP_Error
	 */
	public static function get_account() {
		return self::request( 'GET', '/account' );
	}

	/**
	 * POST /media — upload one media file to the service (contract
	 * v1.3, extended by v1.4 with the image kind). The file must
	 * already live on THIS site (the owner uploaded it to WordPress
	 * first); the plugin sends the bytes server-side with the
	 * owner's key — the key never reaches a browser. The service
	 * probes the actual bytes and refuses BEFORE storing or
	 * charging anything: a 422 here means the file was rejected
	 * before any job existed and any credit moved.
	 *
	 * @param string $file_path Path to the local file to forward.
	 * @param string $service   "musicvideo".
	 * @param string $kind      "audio" (the song) or "image" (the photo).
	 * @return array|WP_Error 201 body: media_id, service, kind,
	 *                        size_bytes, duration_s, expires_at.
	 */
	public static function upload_media( $file_path, $service, $kind ) {
		if ( ! is_string( $file_path ) || '' === $file_path || ! file_exists( $file_path ) ) {
			return new WP_Error(
				'msts_media_file_missing',
				__( 'The file could not be found on this site. Please try the upload again.', 'malvyn-song-to-screen' )
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, forwarded once.
		$contents = file_get_contents( $file_path );
		if ( false === $contents ) {
			return new WP_Error(
				'msts_media_file_missing',
				__( 'The file could not be read on this site. Please try the upload again.', 'malvyn-song-to-screen' )
			);
		}

		$boundary = 'msts-media-' . wp_generate_uuid4();
		$filename = str_replace( array( '"', "\r", "\n" ), '', basename( $file_path ) );
		$eol      = "\r\n";
		$body     = '--' . $boundary . $eol
			. 'Content-Disposition: form-data; name="service"' . $eol . $eol
			. (string) $service . $eol
			. '--' . $boundary . $eol
			. 'Content-Disposition: form-data; name="kind"' . $eol . $eol
			. (string) $kind . $eol
			. '--' . $boundary . $eol
			. 'Content-Disposition: form-data; name="file"; filename="' . $filename . '"' . $eol
			. 'Content-Type: application/octet-stream' . $eol . $eol
			. $contents . $eol
			. '--' . $boundary . '--' . $eol;

		return self::request(
			'POST',
			'/media',
			null,
			array(
				'body'         => $body,
				'content_type' => 'multipart/form-data; boundary=' . $boundary,
				'timeout'      => 300,
			)
		);
	}

	/**
	 * DELETE /media/{id} — release an unbound upload early
	 * (contract v1.3). The plugin calls this when a submission
	 * fails after one or both files were uploaded, so a refused
	 * job leaves nothing behind on the service. Bound media is
	 * refused (409) while its job is live; the retention rule
	 * governs it then.
	 *
	 * @param string $media_id Media identifier from upload_media().
	 * @return true|WP_Error True when released.
	 */
	public static function delete_media( $media_id ) {
		$result = self::request( 'DELETE', '/media/' . rawurlencode( (string) $media_id ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	/**
	 * POST /jobs — submit a Song to Screen job in the media-id
	 * form (contract v1.4): service "musicvideo", audio_media_id,
	 * image_media_id, resolution, style, optional lyrics. The
	 * service probes before reserving credits and computes the
	 * charge from the PROBED song length — the body carries no
	 * duration figure, ever.
	 *
	 * @param array $body Job body per the contract.
	 * @return array|WP_Error 201 body: job_id, status, credits_charged.
	 */
	public static function submit_job( array $body ) {
		return self::request( 'POST', '/jobs', $body );
	}

	/**
	 * GET /jobs/{id} — job status, deliverable files, charge and
	 * refund amounts. Music-video jobs carry a `files` list with
	 * one music_video_mp4 entry and never a result_url.
	 *
	 * @param string $job_id Service-side job identifier.
	 * @return array|WP_Error
	 */
	public static function get_job( $job_id ) {
		return self::request( 'GET', '/jobs/' . rawurlencode( $job_id ) );
	}

	/**
	 * Test the stored key by reading the account. Used by the settings
	 * screen's "Test connection" button.
	 *
	 * @return array|WP_Error Account payload on success.
	 */
	public static function test_connection() {
		return self::get_account();
	}
}
