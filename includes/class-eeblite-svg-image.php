<?php
/**
 * Swaps SVG images in rendered emails for cached PNG copies, because Gmail and Outlook do not show SVG.
 *
 * Needs the PHP Imagick extension with SVG support. Without it, or for files
 * outside the uploads folder, the original image URL is left unchanged.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SVG to PNG conversion for email <img> tags.
 */
class EEBLite_Svg_Image {

	const WIDTH     = 1200;    // Twice the 600px email width, so images stay sharp.
	const MAX_BYTES = 1048576; // Largest SVG file converted.

	/**
	 * Replaces the src of every SVG <img> that can be converted.
	 *
	 * @param string $html Rendered email HTML.
	 * @return string
	 */
	public static function convert_html( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '.svg' ) || ! class_exists( 'Imagick' ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'/(<img\b[^>]*?\ssrc=)(["\'])([^"\']+?\.svg(?:\?[^"\']*)?)\2/i',
			function ( $m ) {
				$png = self::png_url( html_entity_decode( $m[3], ENT_QUOTES, 'UTF-8' ) );
				return '' === $png ? $m[0] : $m[1] . $m[2] . esc_url( $png ) . $m[2];
			},
			$html
		);
		return null === $out ? $html : $out;
	}

	/**
	 * Returns the PNG URL for an SVG in the uploads folder, creating it on first use.
	 *
	 * @param string $url SVG URL.
	 * @return string PNG URL, or an empty string when it cannot be made.
	 */
	private static function png_url( $url ) {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}

		// Local files only: never fetch remote SVGs.
		$strip = function ( $u ) {
			return preg_replace( '#^https?:#i', '', strtok( $u, '?#' ) );
		};
		$base  = $strip( $uploads['baseurl'] ) . '/';
		$clean = $strip( $url );
		if ( 0 !== strpos( $clean, $base ) ) {
			return '';
		}
		$root = realpath( $uploads['basedir'] );
		$path = realpath( $uploads['basedir'] . '/' . rawurldecode( substr( $clean, strlen( $base ) ) ) );
		if ( ! $root || ! $path || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || filesize( $path ) > self::MAX_BYTES ) {
			return '';
		}

		$name = md5( $path . '|' . filemtime( $path ) . '|' . self::WIDTH ) . '.png';
		$dir  = $uploads['basedir'] . '/easy-email-builder-lite/svg/';
		$png  = $uploads['baseurl'] . '/easy-email-builder-lite/svg/' . $name;
		if ( file_exists( $dir . $name ) ) {
			return $png;
		}

		$svg = (string) file_get_contents( $path ); // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Local file inside uploads, checked above.
		// Illustrator and similar add a plain DOCTYPE; drop it. One with entity definitions is still rejected.
		$svg = (string) preg_replace( '/<!DOCTYPE[^>\[]*>/i', '', $svg );
		if ( ! self::is_safe( $svg ) || ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		return self::convert( $svg, $dir . $name ) ? $png : '';
	}

	/**
	 * Rejects SVGs that could make ImageMagick read other files or URLs.
	 *
	 * @param string $svg SVG source.
	 * @return bool
	 */
	private static function is_safe( $svg ) {
		if ( false === stripos( $svg, '<svg' ) || preg_match( '/<!DOCTYPE|<!ENTITY|@import|<\?xml-stylesheet|<(?:\w+:)?include\b/i', $svg ) ) {
			return false;
		}
		// Links and url() may only point inside the file or to embedded raster data.
		return ! preg_match( '/(?:href\s*=\s*["\']|url\(\s*+["\']?+)(?!\s*(?:#|data:image\/(?:png|jpe?g|gif);))/i', $svg );
	}

	/**
	 * Rasterizes the SVG with a transparent background.
	 *
	 * @param string $svg  SVG source.
	 * @param string $file Target PNG path.
	 * @return bool
	 */
	private static function convert( $svg, $file ) {
		try {
			$probe = new Imagick();
			$probe->setFormat( 'svg' );
			$probe->readImageBlob( $svg );
			$width = max( 1, $probe->getImageWidth() );
			$probe->clear();

			$image = new Imagick();
			$image->setBackgroundColor( new ImagickPixel( 'transparent' ) );
			$image->setResolution( 96 * self::WIDTH / $width, 96 * self::WIDTH / $width );
			$image->setFormat( 'svg' );
			$image->readImageBlob( $svg );
			if ( $image->getImageWidth() > self::WIDTH ) {
				$image->thumbnailImage( self::WIDTH, 0 );
			}
			$image->setImageFormat( 'png32' );
			$image->setFormat( 'png32' ); // Overrides the 'svg' input format set above.
			$ok = false !== file_put_contents( $file, $image->getImageBlob() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- Writes a cached image inside uploads.
			$image->clear();
			return $ok;
		} catch ( Exception $e ) {
			return false;
		}
	}
}
