<?php
/**
 * Pricing helper for Malvyn Song to Screen.
 *
 * ONE pricing path, per the family rule: the service is the
 * source of truth for the rate (GET /account reports
 * `musicvideo_720p_per_10s`), the service computes the actual
 * charge from the PROBED song length at submit time, and this
 * helper only (a) resolves which rate to DISPLAY and estimate
 * with — the service-reported rate when an account payload is at
 * hand, the MSTS_RATE_720P_PER_10S constant otherwise — and
 * (b) turns a song length into an estimated charge with the
 * contract's formula: rate × ceil(duration_s / 10). Estimates
 * are labelled as estimates everywhere they appear; the number
 * that settles is always the service's own credits_charged.
 *
 * @package Malvyn_Song_To_Screen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate resolution, charge estimates, and the launch style list.
 */
class Msts_Pricing {

	/**
	 * The 720p rate to display/estimate with, in credits per 10
	 * seconds of song.
	 *
	 * @param array|null $account A GET /account payload, when one
	 *                            has already been fetched; null to
	 *                            use the fallback constant.
	 * @return int
	 */
	public static function rate_720p_per_10s( $account = null ) {
		if ( is_array( $account ) && isset( $account['rates']['musicvideo_720p_per_10s'] ) ) {
			return (int) $account['rates']['musicvideo_720p_per_10s'];
		}
		return (int) MSTS_RATE_720P_PER_10S;
	}

	/**
	 * Estimated charge for a song of the given length, in credits:
	 * rate × ceil(duration / 10), the contract v1.4 formula. The
	 * service recomputes this from its own probe at submit time;
	 * its figure is the one that settles.
	 *
	 * @param int        $duration_s Song length in seconds.
	 * @param array|null $account    Account payload (see rate_720p_per_10s()).
	 * @return int
	 */
	public static function estimate_credits( $duration_s, $account = null ) {
		$duration_s = (int) $duration_s;
		if ( $duration_s <= 0 ) {
			return 0;
		}
		return self::rate_720p_per_10s( $account ) * (int) ceil( $duration_s / 10 );
	}

	/**
	 * The launch style presets, keyed by the exact preset string
	 * the service validates (contract v1.4: the launch list freezes
	 * from PROVEN values only). The proving run used one combined
	 * preset — a Cinematic visual style with a Pop musical genre —
	 * and the live service's launch list carries exactly that one
	 * string, "Cinematic/Pop". There is deliberately no free-text
	 * style field: an unknown preset is a 422 at the service, so
	 * the plugin offers only what the service accepts.
	 *
	 * @return array preset string => display label
	 */
	public static function style_presets() {
		return array(
			'Cinematic/Pop' => __( 'Cinematic / Pop', 'malvyn-song-to-screen' ),
		);
	}

	/**
	 * The preset a job uses when the form's choice is missing or
	 * not on the launch list.
	 *
	 * @return string
	 */
	public static function default_style() {
		$presets = self::style_presets();
		return (string) key( $presets );
	}

	/**
	 * Whether a preset string is on the launch list.
	 *
	 * @param string $style Preset string to check.
	 * @return bool
	 */
	public static function is_valid_style( $style ) {
		return isset( self::style_presets()[ (string) $style ] );
	}
}
