<?php
/**
 * Local image validation utilities.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Bounded local image decoder.
 *
 * @since 1.0.0
 */
class RSISSLOCAL_Image {
	/**
	 * Validate and convert a browser image to bounded JPEG.
	 *
	 * @since 1.0.0
	 * @param string $encoded Base64 JPEG.
	 * @return string
	 */
	public static function decode( $encoded ) {
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 1400000 ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required binary image transport for the browser upload protocol.
		$bytes = base64_decode( $encoded, true );
		if ( ! $bytes || ! function_exists( 'getimagesizefromstring' ) ) {
			return '';
		} $info = self::image_info( $bytes );
		if ( ! $info || 'image/jpeg' !== $info['mime'] || $info[0] * $info[1] > 1500000 ) {
			return '';
		} return $bytes;
	}
	/**
	 * Inspect untrusted image data without emitting decoder warnings to the AJAX response.
	 *
	 * @since 1.1.4
	 * @param string $bytes Binary image data.
	 * @return array|false
	 */
	public static function image_info( $bytes ) {
		if ( ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > 8 * 1024 * 1024 ) {
			return false;
		}
		// Invalid image input is an expected validation failure; restore the handler immediately.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Scoped decoder validation for untrusted images; restored in finally, never debug logging.
		set_error_handler(
			static function () {
				return true;
			},
			E_WARNING | E_NOTICE
		);
		try {
			return getimagesizefromstring( $bytes );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Decode a supported, bounded raster image for local GD processing.
	 *
	 * @since 1.1.4
	 * @param string $bytes Binary image data.
	 * @return resource|\GdImage|false
	 */
	public static function open_image( $bytes ) {
		$info = self::image_info( $bytes );
		if ( ! function_exists( 'imagecreatefromstring' ) || ! $info || $info[0] * $info[1] > 16000000 || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Scoped decoder validation for untrusted images; restored in finally, never debug logging.
		set_error_handler(
			static function () {
				return true;
			},
			E_WARNING | E_NOTICE
		);
		try {
			return imagecreatefromstring( $bytes );
		} finally {
			restore_error_handler();
		}
	}
}
