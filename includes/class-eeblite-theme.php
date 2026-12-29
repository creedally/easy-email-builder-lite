<?php
/**
 * Manages the plugin's UI color themes, including Sunrise and Custom schemes,
 * with support for deriving accent colors from the WordPress admin color scheme.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the plugin's UI color themes and branding settings.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Theme {

	const OPTION_KEY = 'eeblite_theme';

	/**
	 * Initializes the branding class and registers WordPress hooks.
	 *
	 * Registers the branding settings and schedules the theme CSS output
	 * during admin stylesheet enqueueing.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'print_theme_css' ), 20 );
	}

	/**
	 * Returns the predefined branding schemes available in the settings.
	 *
	 * Each scheme contains a display label, a color palette, and an accent color.
	 *
	 * @return array<string, array{label: string, palette: array<int, string>, accent: string}> Available branding schemes.
	 */
	public static function schemes() {
		return array(
			'sunrise' => array(
				'label'   => __( 'Sunrise', 'easy-email-builder-lite' ),
				'palette' => array( '#b43c38', '#cf4944', '#dd823b', '#ccaf0b' ),
				'accent'  => '#cf4944',
			),
		);
	}

	/**
	 * Returns the default branding settings.
	 *
	 * @return array{scheme: string, custom_color: string, custom_text_color: string} Default branding settings.
	 */
	public static function defaults() {
		return array(
			'scheme'            => 'custom',
			'custom_color'      => '#0E7C66',
			'custom_text_color' => '#FFFFFF',
		);
	}

	/**
	 * Retrieves the saved branding settings merged with the defaults.
	 *
	 * Uses the default settings when the saved option is missing or is not an array.
	 *
	 * @return array{scheme: string, custom_color: string, custom_text_color: string} Current branding settings.
	 */
	public static function get_theme() {
		$saved = get_option( self::OPTION_KEY, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Retrieves the main accent color for the current branding scheme.
	 *
	 * Selects an accent from the WordPress admin palette for the WordPress
	 * scheme, uses the predefined accent for a registered scheme, or returns
	 * the saved custom accent color.
	 *
	 * @return string Accent color in hexadecimal format.
	 */
	public static function get_accent() {
		$theme   = self::get_theme();
		$schemes = self::schemes();

		if ( 'wp' === $theme['scheme'] ) {
			return self::pick_accent( self::wp_palette()['colors'] );
		}

		if ( isset( $schemes[ $theme['scheme'] ] ) ) {
			return $schemes[ $theme['scheme'] ]['accent'];
		}

		return $theme['custom_color'];
	}

	/**
	 * Retrieves the text color for the current branding scheme.
	 *
	 * Returns the configured custom text color for the Custom scheme and
	 * white for other schemes.
	 *
	 * @return string Text color in hexadecimal format.
	 */
	public static function get_text_color() {
		$theme = self::get_theme();

		if ( 'custom' === $theme['scheme'] ) {
			return $theme['custom_text_color'];
		}

		if ( 'wp' === $theme['scheme'] ) {
			return '#FFFFFF';
		}

		return '#FFFFFF';
	}

	/**
	 * Retrieves the current WordPress admin color palette.
	 *
	 * Registers admin color schemes when necessary and returns the active
	 * scheme's label and colors, falling back to the default palette.
	 *
	 * @return array{label: string, colors: array<int, string>} Admin palette label and colors.
	 */
	public static function wp_palette() {
		global $_wp_admin_css_colors;
		if ( empty( $_wp_admin_css_colors ) && function_exists( 'register_admin_color_schemes' ) ) {
			register_admin_color_schemes();
		}

		$slug   = get_user_option( 'admin_color' );
		$slug   = $slug ? $slug : 'fresh';
		$scheme = isset( $_wp_admin_css_colors[ $slug ] ) ? $_wp_admin_css_colors[ $slug ] : null;

		return array(
			'label'  => ( $scheme && isset( $scheme->name ) ) ? $scheme->name : __( 'Default', 'easy-email-builder-lite' ),
			'colors' => ( $scheme && ! empty( $scheme->colors ) )
				? array_values( (array) $scheme->colors )
				: array( '#1d2327', '#2c3338', '#2271b1', '#72aee6' ),
		);
	}

	/**
	 * Registers the plugin's branding settings.
	 *
	 * Defines the settings option, its sanitization callback, expected data type,
	 * and default values.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			EEBLite_Branding::GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitizes submitted branding settings.
	 *
	 * Validates the selected color scheme and custom accent and text colors,
	 * falling back to the default colors when the supplied values are invalid.
	 *
	 * @param mixed $input Submitted branding settings.
	 * @return array{scheme: string, custom_color: string, custom_text_color: string} Sanitized branding settings.
	 */
	public function sanitize( $input ) {
		$input      = is_array( $input ) ? $input : array();
		$schemes    = self::schemes();
		$scheme     = isset( $input['scheme'] ) ? sanitize_key( $input['scheme'] ) : 'custom';
		$scheme     = ( 'wp' === $scheme || isset( $schemes[ $scheme ] ) ) ? $scheme : 'custom';
		$color      = sanitize_hex_color( isset( $input['custom_color'] ) ? $input['custom_color'] : '' );
		$text_color = sanitize_hex_color( isset( $input['custom_text_color'] ) ? $input['custom_text_color'] : '' );

		return array(
			'scheme'            => $scheme,
			'custom_color'      => $color ? $color : self::defaults()['custom_color'],
			'custom_text_color' => $text_color ? $text_color : self::defaults()['custom_text_color'],
		);
	}

	/**
	 * Outputs inline CSS variables for the active branding settings.
	 *
	 * Builds accent, dark accent, soft accent, and text color variables, then
	 * attaches the CSS to the first matching enqueued plugin stylesheet.
	 *
	 * @return void
	 */
	public function print_theme_css() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			return;
		}

		$accent     = self::get_accent();
		$theme      = self::get_theme();
		$text_color = self::get_text_color();

		$css = sprintf(
			':root{--accent:%1$s;--accent-dark:%2$s;--accent-soft:%3$s;--accent-text:%4$s;}',
			$accent,
			self::mix( $accent, '#000000', 0.25 ),
			self::mix( $accent, '#FFFFFF', 0.88 ),
			$text_color
		);

		foreach ( array( 'eeblite-builder', 'eeblite-settings', 'eeblite-email-settings' ) as $handle ) {
			if ( wp_style_is( $handle, 'enqueued' ) ) {
				wp_add_inline_style( $handle, $css );
				return;
			}
		}
	}

	/**
	 * Seeds the default branding option when the plugin is activated.
	 *
	 * Adds the initial WordPress color scheme and default custom accent color
	 * only when the branding option does not already exist.
	 *
	 * @return void
	 */
	public static function seed_on_activation() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option(
				self::OPTION_KEY,
				array(
					'scheme'       => 'wp',
					'custom_color' => self::defaults()['custom_color'],
				)
			);
		}
	}

	/**
	 * Selects an accent color from the supplied palette.
	 *
	 * Checks preferred palette positions in order and returns the first valid
	 * color that meets the minimum contrast ratio against white. Falls back to
	 * the default accent color when no suitable color is found.
	 *
	 * @param array<int, string> $palette Candidate palette colors.
	 * @return string Selected accent color in uppercase hexadecimal format.
	 */
	private static function pick_accent( $palette ) {
		foreach ( array( 2, 1, 3, 0 ) as $i ) {
			$hex = isset( $palette[ $i ] ) ? sanitize_hex_color( $palette[ $i ] ) : '';
			if ( $hex && self::contrast( $hex, '#FFFFFF' ) >= 3 ) {
				return strtoupper( $hex );
			}
		}
		return self::defaults()['custom_color'];
	}

	/**
	 * Expands a three-digit hexadecimal color to six-digit format.
	 *
	 * Removes the leading hash and duplicates each character when the supplied
	 * hexadecimal value contains three digits.
	 *
	 * @param string $hex Hexadecimal color value.
	 * @return string Expanded hexadecimal color without the leading hash.
	 */
	private static function expand( $hex ) {
		$hex = ltrim( $hex, '#' );
		return 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
	}

	/**
	 * Calculates the relative luminance of a hexadecimal color.
	 *
	 * Expands shorthand hexadecimal values and applies the sRGB linearization
	 * formula to calculate luminance using the standard RGB channel weights.
	 *
	 * @param string $hex Hexadecimal color value.
	 * @return float Relative luminance of the color.
	 */
	private static function luminance( $hex ) {
		$hex = self::expand( $hex );
		$out = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$c     = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$out[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $out[0] + 0.7152 * $out[1] + 0.0722 * $out[2];
	}

	/**
	 * Calculates the contrast ratio between two hexadecimal colors.
	 *
	 * Uses the relative luminance of each color to calculate their contrast
	 * ratio according to the WCAG contrast formula.
	 *
	 * @param string $a First hexadecimal color.
	 * @param string $b Second hexadecimal color.
	 * @return float Contrast ratio between the two colors.
	 */
	private static function contrast( $a, $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Blends a hexadecimal color with a target color.
	 *
	 * Interpolates each RGB channel by the specified amount and returns the
	 * resulting color in uppercase six-digit hexadecimal format.
	 *
	 * @param string $hex    Source hexadecimal color.
	 * @param string $target Target hexadecimal color.
	 * @param float  $amount Blend amount between the source and target colors.
	 * @return string Blended color in uppercase hexadecimal format.
	 */
	private static function mix( $hex, $target, $amount ) {
		$hex    = self::expand( $hex );
		$target = self::expand( $target );
		$res    = '#';
		foreach ( array( 0, 2, 4 ) as $i ) {
			$a    = hexdec( substr( $hex, $i, 2 ) );
			$b    = hexdec( substr( $target, $i, 2 ) );
			$res .= str_pad( dechex( (int) round( $a + ( $b - $a ) * $amount ) ), 2, '0', STR_PAD_LEFT );
		}
		return strtoupper( $res );
	}
}
