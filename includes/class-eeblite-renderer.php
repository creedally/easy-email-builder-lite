<?php
/**
 * Server-side, authoritative HTML renderer used at actual send time.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders saved email templates as table-based, inline-styled HTML.
 *
 * Supports server-side rendering for transactional emails, WooCommerce
 * notifications, scheduled digests, and other email delivery workflows
 * without requiring a browser.
 *
 * Supports two template modes:
 * - `blocks`: Renders the block tree created with the drag-and-drop builder.
 * - `html`: Preserves imported HTML as provided, processing only merge tags
 *   and conditional markers.
 *
 * Text values are processed through {@see EEBLite_Merge_Tags} to ensure
 * appropriate HTML escaping, URL escaping, and removal of unresolved tags.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Renderer {

	/**
	 * Renderable email width in pixels.
	 *
	 * @var int
	 */
	private static $design_width = 600;

	/**
	 * Current brand accent color.
	 *
	 * @var string
	 */
	private static $accent = '#0E7C66';

	/**
	 * Whether the current render is the mobile conversion pass.
	 *
	 * @var bool
	 */
	private static $mobile_pass = false;

	/**
	 * Escapes a value for safe use in HTML output.
	 *
	 * @param mixed $s Value to escape.
	 * @return string HTML-escaped string.
	 */
	private static function e( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Safely retrieves a property from a template properties array.
	 *
	 * Returns the supplied default when the properties are not an array,
	 * the key does not exist, or the stored value is null. This supports
	 * templates saved by older plugin versions that may lack newer keys.
	 *
	 * @param array  $props   Template properties.
	 * @param string $key     Property key to retrieve.
	 * @param mixed  $fallback Default value when the property is unavailable.
	 * @return mixed Property value or the default.
	 */
	private static function p( $props, $key, $fallback = '' ) {
		return ( is_array( $props ) && array_key_exists( $key, $props ) && null !== $props[ $key ] ) ? $props[ $key ] : $fallback;
	}

	/**
	 * Retrieves and caches the global branding settings.
	 *
	 * Loads settings through EEBLite_Branding when the class is available.
	 * Returns an empty array if the class is unavailable or its settings
	 * are not returned as an array.
	 *
	 * @return array<string, mixed> Global branding settings.
	 */
	private static function branding_settings() {
		static $branding = null;

		if ( null === $branding ) {
			$branding = class_exists( 'EEBLite_Branding' )
				? EEBLite_Branding::get_branding()
				: array();

			if ( ! is_array( $branding ) ) {
				$branding = array();
			}
		}

		return $branding;
	}

	/**
	 * Retrieves the first non-empty scalar value from branding key aliases.
	 *
	 * Checks the supplied keys in order and returns the first value that
	 * is scalar and contains non-whitespace characters. The aliases should
	 * remain aligned with the fields saved by EEBLite_Branding.
	 *
	 * @param string[] $keys    Branding keys to check, in priority order.
	 * @param string   $fallback Value to return when no matching value exists.
	 * @return string|mixed First matching trimmed value, or the default.
	 */
	private static function brand_value( $keys, $fallback = '' ) {
		$branding = self::branding_settings();

		foreach ( (array) $keys as $key ) {
			if (
				isset( $branding[ $key ] ) &&
				is_scalar( $branding[ $key ] ) &&
				'' !== trim( (string) $branding[ $key ] )
			) {
				return trim( (string) $branding[ $key ] );
			}
		}

		return $fallback;
	}

	/**
	 * Returns the template's own text, or the first Global Branding value when it is blank.
	 *
	 * @param mixed    $own  Text saved on the template block.
	 * @param string[] $keys Branding keys to fall back to.
	 * @return string
	 */
	private static function own_or_brand_text( $own, $keys ) {
		$own   = is_scalar( $own ) ? (string) $own : '';
		$plain = str_replace( array( '&nbsp;', "\xc2\xa0" ), ' ', wp_strip_all_tags( $own ) );

		return '' !== trim( $plain ) ? $own : (string) self::brand_value( $keys );
	}

	/**
	 * Combines logo and brand name according to the selected layout.
	 *
	 * @param string $layout none, text_only, logo_only or logo_text.
	 * @param string $logo   Logo markup.
	 * @param string $name   Brand name markup.
	 * @return string
	 */
	private static function logo_name_html( $layout, $logo, $name ) {
		if ( 'logo_only' === $layout ) {
			return $logo;
		}
		if ( 'text_only' === $layout ) {
			return $name;
		}
		if ( 'logo_text' === $layout ) {
			return $logo . ( '' !== $logo && '' !== $name ? '&nbsp;&nbsp;' : '' ) . $name;
		}
		return '';
	}

	/**
	 * Retrieves a branding color and validates it before returning it.
	 *
	 * @param string|string[] $keys    Branding key or ordered list of key aliases.
	 * @param string          $fallback Fallback color when the configured value is invalid or unavailable.
	 * @return string Validated color value or the fallback color.
	 */
	private static function brand_color( $keys, $fallback ) {
		return self::color(
			self::brand_value( $keys, $fallback ),
			$fallback
		);
	}

	/**
	 * Returns the colour chosen in the builder, or the Global Branding colour when none is set.
	 *
	 * @param mixed    $own      Colour saved on the template block.
	 * @param string[] $keys     Branding keys to fall back to.
	 * @param string   $fallback Last-resort colour.
	 * @return string
	 */
	private static function own_or_brand_color( $own, $keys, $fallback ) {
		$own = self::color( $own, '' );

		return '' !== $own ? $own : self::brand_color( $keys, $fallback );
	}

	/**
	 * Retrieves and sanitizes the global brand logo URL.
	 *
	 * Checks supported branding key aliases in priority order and returns
	 * an empty string when no logo URL is configured.
	 *
	 * @return string Sanitized logo URL, or an empty string if unavailable.
	 */
	private static function brand_logo_url() {
		$logo = self::brand_value(
			array(
				'logo',
				'logo_url',
				'logoUrl',
				'brand_logo',
				'brand_logo_url',
				'company_logo',
				'company_logo_url',
			)
		);

		if ( '' === $logo ) {
			return '';
		}

		return self::is_placeholder( $logo ) ? '' : esc_url( $logo );
	}

	/**
	 * Validates a CSS color value against the supported color formats.
	 *
	 * Accepts hexadecimal, RGB/RGBA, HSL/HSLA, transparent, and named colors.
	 * Returns the fallback when the supplied value does not match an accepted
	 * format.
	 *
	 * @param string $value    Color value to validate.
	 * @param string $fallback Fallback color for invalid values.
	 * @return string Validated color or the fallback color.
	 */
	private static function color( $value, $fallback = '#000000' ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[\d.\s,%\/]+\)|hsla?\(\s*[\d.\s,%deg\/]+\)|transparent|[a-zA-Z]{3,20})$/', $value ) ) {
			return $value;
		}
		return $fallback;
	}

	/**
	 * Returns a simple block background declaration when a color is set.
	 *
	 * @param array<string, mixed> $p Block properties.
	 * @return string Inline background CSS, or an empty string.
	 */
	private static function plain_bg_style( $p ) {
		$bg = self::p( $p, 'bg', 'transparent' );
		if ( ! $bg || 'transparent' === strtolower( (string) $bg ) ) {
			return '';
		}
		return 'background:' . self::color( $bg, '' ) . ';';
	}

	/**
	 * Retrieves a valid vertical alignment value for a column.
	 *
	 * Defaults to top alignment when the property is missing or invalid,
	 * including in sections saved by older versions of the builder.
	 *
	 * @param array $p Column properties.
	 * @return string Valid vertical alignment: top, middle, or bottom.
	 */
	private static function valign( $p ) {
		$v = self::p( $p, 'valign', 'top' );
		return in_array( $v, array( 'top', 'middle', 'bottom' ), true ) ? $v : 'top';
	}

	/**
	 * Validates a horizontal text or element alignment value.
	 *
	 * @param string $value Requested alignment value.
	 * @return string Valid alignment: left, center, or right.
	 */
	private static function align( $value ) {
		return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : 'left';
	}

	/**
	 * Returns a CSS margin value appropriate for the specified alignment.
	 *
	 * @param string $align Horizontal alignment value.
	 * @return string CSS margin declaration value.
	 */
	private static function margin_for( $align ) {
		return 'center' === $align ? '0 auto' : ( 'right' === $align ? '0 0 0 auto' : '0' );
	}

	/**
	 * Blends a six-digit hexadecimal color with white to create a lighter tint.
	 *
	 * Returns a neutral light gray when the input is not a valid #rrggbb color.
	 *
	 * @param string $hex    Six-digit hexadecimal color.
	 * @param float  $amount Blend amount between 0 and 1, where 1 produces white.
	 * @return string Blended hexadecimal color or the default light gray.
	 */
	private static function tint( $hex, $amount = 0.88 ) {
		if ( ! preg_match( '/^#([0-9a-f]{6})$/i', $hex, $m ) ) {
			return '#F3F4F6';
		}
		$out = '#';
		foreach ( str_split( $m[1], 2 ) as $c ) {
			$out .= str_pad( dechex( (int) round( hexdec( $c ) + ( 255 - hexdec( $c ) ) * $amount ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * Resolves merge tags without HTML-escaping the replacement values.
	 *
	 * Intended for URLs and attribute values that are escaped by the caller
	 * according to their output context.
	 *
	 * @param string               $s       String containing merge tags.
	 * @param array<string, mixed> $context Data context used to resolve merge tags.
	 * @return string String with resolved merge tags and unresolved tags removed.
	 */
	private static function t( $s, $context ) {
		return EEBLite_Merge_Tags::resolve( $s, $context, true );
	}

	/**
	 * Resolves merge tags in a link or image address and escapes it for output.
	 *
	 * @param string               $url     URL that may contain merge tags.
	 * @param array<string, mixed> $context Data context used to resolve merge tags.
	 * @return string Escaped URL, or an empty string.
	 */
	private static function u( $url, $context ) {
		return EEBLite_Merge_Tags::resolve_url( $url, $context );
	}

	/**
	 * Same as u(), for images: the builder's "Choose Image" placeholder counts as no image.
	 *
	 * @param string               $url     Image URL that may contain merge tags.
	 * @param array<string, mixed> $context Data context used to resolve merge tags.
	 * @return string Escaped URL, or an empty string when no real image is set.
	 */
	private static function image_url( $url, $context ) {
		return self::is_placeholder( $url ) ? '' : self::u( $url, $context );
	}

	/**
	 * Whether an image address is one of the builder's own placeholder pictures.
	 *
	 * @param string $url Image URL.
	 * @return bool
	 */
	private static function is_placeholder( $url ) {
		return (bool) preg_match( '#(?:assets/images/(?:placeholder|broken)\.svg|^data:image/svg)#i', trim( (string) $url ) );
	}

	/**
	 * Plain text for an attribute such as alt, with merge tags resolved.
	 *
	 * @param string               $text    Template text, plain or with inline HTML.
	 * @param array<string, mixed> $context Data context used to resolve merge tags.
	 * @return string Escaped attribute value.
	 */
	private static function attr_text( $text, $context ) {
		$plain = EEBLite_Sanitizer::plain_text( wp_strip_all_tags( str_replace( '**', '', (string) $text ) ) );
		return esc_attr( trim( preg_replace( '/\s+/', ' ', self::t( $plain, $context ) ) ) );
	}

	/**
	 * Converts template text into safe HTML and resolves merge tags.
	 *
	 * Escapes plain text or sanitizes trusted inline formatting HTML,
	 * converts double-asterisk text into strong emphasis, preserves line
	 * breaks, and resolves merge-tag values using context-aware escaping.
	 *
	 * @param string               $text    Template text or sanitized inline HTML.
	 * @param array<string, mixed> $context Data context used to resolve merge tags.
	 * @return string Safe HTML with formatting and resolved merge-tag values.
	 */
	private static function rich( $text, $context ) {
		$text = is_scalar( $text ) ? (string) $text : '';
		if ( EEBLite_Sanitizer::has_markup( $text ) ) {
			$safe = EEBLite_Sanitizer::sanitize_html( $text );
			$safe = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $safe );
			if ( ! preg_match( '/<(?:br|p|div|table|ul|ol|li|h[1-6])\b/i', $safe ) ) {
				$safe = nl2br( $safe, false );
			}
		} else {
			$safe = self::e( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$safe = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $safe );
			$safe = nl2br( $safe, false );
		}
		return EEBLite_Merge_Tags::resolve_escaped( $safe, $context, true, true );
	}

	/**
	 * Selects and sanitizes a font family for the rendered email.
	 *
	 * Uses the theme font when the requested font is empty or set to inherit.
	 *
	 * @param string $ff         Requested font family.
	 * @param string $theme_font Theme-level fallback font family.
	 * @return string Sanitized font family or the sanitizer's default.
	 */
	private static function font_or_theme( $ff, $theme_font ) {
		return EEBLite_Sanitizer::font_or_default( ( empty( $ff ) || 'inherit' === $ff ) ? $theme_font : $ff );
	}

	/**
	 * Builds inline CSS declarations for supported typography properties.
	 *
	 * Supports letter spacing and validated text-transform values.
	 * Unsupported or empty properties are omitted.
	 *
	 * @param array<string, mixed> $p Element properties containing typography settings.
	 * @return string Concatenated inline CSS declarations.
	 */
	private static function typography( $p ) {
		$style = '';
		if ( ! empty( $p['letterSpacing'] ) ) {
			$style .= 'letter-spacing:' . floatval( $p['letterSpacing'] ) . 'px;';
		}
		if ( ! empty( $p['textTransform'] ) && in_array( $p['textTransform'], array( 'uppercase', 'capitalize', 'lowercase' ), true ) ) {
			$style .= 'text-transform:' . $p['textTransform'] . ';';
		}
		return $style;
	}

	/**
	 * Builds background attributes and inline CSS for container-style blocks.
	 *
	 * Supports solid colors, linear gradients, and background images. Returns
	 * a three-element array containing the background color attribute for
	 * Outlook compatibility, CSS declarations, and the background image URL.
	 * Merge tags in background image values are resolved before URL sanitization.
	 *
	 * @param array<string, mixed> $p       Block properties containing background settings.
	 * @param string               $fallback Default background color.
	 * @param array<string, mixed> $context Merge-tag context used to resolve dynamic values.
	 * @return array{0: string, 1: string, 2: string} Background color attribute,
	 *     inline CSS declarations, and background image URL, respectively.
	 */
	private static function bg_style( $p, $fallback = 'transparent', $context = array() ) {
		$g = self::p( $p, 'gradient', null );

		$img = EEBLite_Sanitizer::url_value( self::t( (string) self::p( $p, 'bgImage', '' ), $context ) );
		if ( '' !== $img ) {
			$fx = self::p( $p, 'bgPositionX', null );
			$fy = self::p( $p, 'bgPositionY', null );
			if ( null !== $fx || null !== $fy ) {
				$pos = max( 0, min( 100, intval( null === $fx ? 50 : $fx ) ) ) . '% ' . max( 0, min( 100, intval( null === $fy ? 50 : $fy ) ) ) . '%';
			} else {
				$map    = array(
					'center' => array( 50, 50 ),
					'top'    => array( 50, 0 ),
					'bottom' => array( 50, 100 ),
					'left'   => array( 0, 50 ),
					'right'  => array( 100, 50 ),
				);
				$legacy = self::p( $p, 'bgPosition', 'center' );
				$pair   = isset( $map[ $legacy ] ) ? $map[ $legacy ] : $map['center'];
				$pos    = $pair[0] . '% ' . $pair[1] . '%';
			}
			if ( is_array( $g ) && ! empty( $g['enabled'] ) ) {
				$color = self::color( self::p( $g, 'from', '#111827' ), '#111827' );
			} else {
				$color = self::color( self::p( $p, 'bg', $fallback ), $fallback );
			}
			$attr = ( 'transparent' === strtolower( $color ) ) ? '' : $color;
			$css  = 'background-color:' . $color . ';'
				. 'background-image:url(\'' . esc_attr( str_replace( array( '"', "'" ), array( '%22', '%27' ), $img ) ) . '\');'
				. 'background-position:' . $pos . ';background-repeat:no-repeat;background-size:cover;';
			return array( $attr, $css, $img );
		}

		if ( is_array( $g ) && ! empty( $g['enabled'] ) ) {
			$from  = self::color( self::p( $g, 'from', '#111827' ), '#111827' );
			$to    = self::color( self::p( $g, 'to', '#000000' ), '#000000' );
			$angle = intval( self::p( $g, 'angle', 180 ) );
			return array( $from, 'background-color:' . $from . ';background-image:linear-gradient(' . $angle . 'deg,' . $from . ' 0%,' . $to . ' 100%);', '' );
		}
		$bg = self::color( self::p( $p, 'bg', $fallback ), $fallback );
		if ( 'transparent' === strtolower( $bg ) ) {
			return array( '', '', '' );
		}
		return array( $bg, 'background:' . $bg . ';', '' );
	}

	/**
	 * Builds inline CSS for the configured corner radius.
	 *
	 * Returns an empty string when the radius is zero or negative. Supports
	 * rounding all corners, only the top corners, or only the bottom corners.
	 * Uses separate border collapsing for rounded-corner rendering.
	 *
	 * @param array<string, mixed> $p Block properties containing radius and corner settings.
	 * @return string Inline CSS declarations for the corner radius, or an empty string.
	 */
	private static function corner_radius( $p ) {
		$r = max( 0, intval( self::p( $p, 'radius', 0 ) ) );
		if ( ! $r ) {
			return '';
		}
		$mode = self::p( $p, 'roundCorners', 'all' );
		if ( 'bottom' === $mode ) {
			return 'border-radius:0 0 ' . $r . 'px ' . $r . 'px;border-collapse:separate;';
		}
		if ( 'top' === $mode ) {
			return 'border-radius:' . $r . 'px ' . $r . 'px 0 0;border-collapse:separate;';
		}
		return 'border-radius:' . $r . 'px;border-collapse:separate;';
	}

	/**
	 * Checks whether a block or any of its nested blocks has mobile-specific properties.
	 *
	 * @param array $block Block data to inspect.
	 * @return bool True if mobile-specific properties are found, otherwise false.
	 */
	private static function has_mobile( $block ) {
		if ( ! is_array( $block ) ) {
			return false;
		}
		$p = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();
		if ( ! empty( $p['mobile'] ) && is_array( $p['mobile'] ) ) {
			return true;
		}
		if ( ! empty( self::p( $p, 'blocks', array() ) ) ) {
			foreach ( (array) self::p( $p, 'blocks', array() ) as $child ) {
				if ( self::has_mobile( $child ) ) {
					return true;
				}
			}
		}
		if ( ! empty( self::p( $p, 'columns', array() ) ) ) {
			foreach ( (array) self::p( $p, 'columns', array() ) as $col ) {
				if ( ! empty( self::p( $col, 'blocks', array() ) ) ) {
					foreach ( (array) self::p( $col, 'blocks', array() ) as $child ) {
						if ( self::has_mobile( $child ) ) {
							return true;
						}
					}
				}
			}
		}
		return false;
	}

	/**
	 * Applies mobile-specific properties to a block.
	 *
	 * @param array $block Block data.
	 * @return array Block data with mobile properties applied.
	 */
	private static function mobile_block( $block ) {
		if ( ! is_array( $block ) ) {
			return $block;
		}
		$p = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();
		if ( ! empty( $p['mobile'] ) && is_array( $p['mobile'] ) ) {
			$block['props'] = array_merge( $p, $p['mobile'] );
		}
		return $block;
	}

	/**
	 * Retrieves a spacing property as a normalized four-sided box.
	 *
	 * Reads the specified padding or margin property and clamps each side
	 * to an integer between 0 and 200. Returns null when the property is
	 * missing or is not an array.
	 *
	 * @param array<string, mixed> $props Block properties containing spacing settings.
	 * @param string               $key   Spacing property key, such as padding or margin.
	 * @return array{top: int, right: int, bottom: int, left: int}|null Normalized spacing values, or null if unset.
	 */
	private static function spacing_box( $props, $key ) {
		if ( ! is_array( $props ) || ! isset( $props[ $key ] ) || ! is_array( $props[ $key ] ) ) {
			return null;
		}
		$out = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$out[ $side ] = max( 0, min( 200, intval( self::p( $props[ $key ], $side, 0 ) ) ) );
		}
		return $out;
	}

	/**
	 * Builds a CSS declaration for a four-sided spacing box.
	 *
	 * Formats the supplied values as top, right, bottom, and left pixel values.
	 *
	 * @param string               $prop CSS property name, such as padding or margin.
	 * @param array<string, mixed> $b    Spacing values keyed by top, right, bottom, and left.
	 * @return string CSS declaration for the specified spacing property.
	 */
	private static function box_css( $prop, $b ) {
		return $prop . ':' . $b['top'] . 'px ' . $b['right'] . 'px ' . $b['bottom'] . 'px ' . $b['left'] . 'px;';
	}

	/**
	 * Renders a Lucide icon to a cached PNG in uploads and returns its URL.
	 *
	 * Draws the PNG with PHP GD (see EEBLite_Icon_PNG) and caches it in uploads. Returns an empty string
	 * when a PNG cannot be made so the caller can fall back to inline SVG.
	 *
	 * @param string $inner SVG inner markup (paths).
	 * @param string $name  Icon name.
	 * @param string $color Hex colour such as #3A4048.
	 * @return string PNG URL or empty string.
	 */
	private static function icon_list_png_url( $inner, $name, $color ) {
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', (string) $color ) ) {
			return '';
		}
		$hex = strtolower( ltrim( $color, '#' ) );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return EEBLite_Icon_PNG::url( $inner, $name, $hex );
	}

	/**
	 * Returns the markup for one icon-list icon.
	 *
	 * @param string $icon  Emoji, symbol or "lucide:name".
	 * @param string $color Icon colour.
	 * @return string Image, inline SVG or escaped text.
	 */
	private static function icon_list_icon_html( $icon, $color = '#333333' ) {
		$icon = trim( (string) $icon );
		if ( 0 === strpos( $icon, 'lucide:' ) ) {
			static $lucide = null;
			$name          = substr( $icon, 7 );
			if ( null === $lucide ) {
				$path   = dirname( __DIR__ ) . '/assets/data/lucide-icons.json';
				$lucide = file_exists( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : array(); // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- File shipped with the plugin.
				if ( ! is_array( $lucide ) ) {
					$lucide = array(); }
			}
			if ( ! isset( $lucide[ $name ] ) ) {
				$name = str_replace( '-', '', ucwords( $name, '-' ) );
			}
			$inner = isset( $lucide[ $name ] ) ? (string) $lucide[ $name ] : '';
			if ( '' !== $inner ) {
				$color = self::color( $color, '#333333' );
				// Gmail/Outlook drop inline SVG, so send a PNG image when one can be made.
				$png = self::icon_list_png_url( $inner, $name, $color );
				if ( '' !== $png ) {
					return '<img src="' . esc_url( $png ) . '" width="16" height="16" alt="" style="display:block;border:0;width:16px;height:16px;">';
				}
				// Fallback: inline SVG (works in Apple Mail, Thunderbird, etc.).
				return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:block;">' . $inner . '</svg>';
			}
			return '&#8226;';
		}
		return esc_html( $icon ? $icon : '•' );
	}

	/**
	 * Retrieves icon-list items from structured properties or legacy raw text.
	 *
	 * When structured items are unavailable, parses each non-empty line from
	 * the raw text using a pipe separator. The text before the separator is
	 * treated as the icon, and the text after it is treated as the item label.
	 *
	 * @param array<string, mixed> $p Icon-list block properties.
	 * @return array<int, array<string, mixed>> Icon-list items.
	 */
	private static function icon_list_items( $p ) {
		if ( isset( $p['items'] ) && is_array( $p['items'] ) ) {
			$items = array();
			foreach ( $p['items'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue; }
				$icon = trim( (string) ( $item['icon'] ?? '' ) );
				$text = (string) ( $item['text'] ?? '' );
				$link = (string) ( $item['link'] ?? '' );
				if ( '' === $icon && '' === trim( wp_strip_all_tags( $text ) ) && '' === trim( $link ) ) {
					continue; }
				$items[] = array(
					'icon' => $icon,
					'text' => $text,
					'link' => $link,
				);
			}
			if ( ! empty( $items ) ) {
				return $items;
			}
		}
		$items = array();
		foreach ( explode( "\n", (string) ( $p['raw'] ?? '' ) ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$parts   = explode( '|', $line, 2 );
			$items[] = array(
				'icon' => trim( $parts[0] ?? '•' ),
				'text' => trim( $parts[1] ?? '' ),
				'link' => '',
			);
		}
		return $items;
	}

	/**
	 * Loads a saved email template by post ID and renders its content.
	 *
	 * Retrieves the template post, verifies its post type, decodes the saved
	 * JSON template data, and passes the data and rendering context to the
	 * renderer. Returns a WP_Error if the template cannot be found or its
	 * saved data is invalid.
	 *
	 * @param int                  $template_id WordPress post ID of the template.
	 * @param array<string, mixed> $context     Optional context values for merge-tag resolution.
	 * @return string|WP_Error Rendered HTML email content, or an error if loading or decoding fails.
	 */
	public static function render_by_id( $template_id, $context = array() ) {
		$post = get_post( $template_id );
		if ( ! $post || EEBLITE_POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'eeblite_not_found', __( 'Template not found.', 'easy-email-builder-lite' ) );
		}
		$data = json_decode( $post->post_content, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'eeblite_invalid_data', __( 'Template data could not be read.', 'easy-email-builder-lite' ) );
		}
		return self::render( $data, $context, $post->post_title );
	}

	/**
	 * Render template data to a full HTML document.
	 *
	 * @param array  $data    { mode?, blocks, design } or { mode: 'html', html }.
	 * @param array  $context Nested merge-tag context.
	 * @param string $title   <title> for block templates.
	 */
	public static function render( $data, $context = array(), $title = 'Email' ) {
		$data = EEBLite_Sanitizer::template_data( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( isset( $data['mode'] ) && 'html' === $data['mode'] ) {
			return self::render_html_document( (string) ( $data['html'] ?? '' ), $context );
		}

		$blocks = isset( $data['blocks'] ) && is_array( $data['blocks'] ) ? $data['blocks'] : array();
		$design = isset( $data['design'] ) && is_array( $data['design'] ) ? $data['design'] : array();
		$width  = isset( $design['width'] ) ? max( 320, intval( $design['width'] ) ) : 600;
		$font   = EEBLite_Sanitizer::font_or_default( isset( $design['font'] ) ? $design['font'] : '' );
		$bg     = self::color( isset( $design['bg'] ) ? $design['bg'] : '#F0F2F5', '#F0F2F5' );

		self::$design_width = $width;

		$branding = self::branding_settings();

		self::$accent = self::brand_color(
			array(
				'button_bg',
				'button_color',
				'primary_color',
				'brand_color',
				'accent_color',
			),
			'#0E7C66'
		);

		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', self::$accent ) ) {
			self::$accent = '#0E7C66';
		}

		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', self::$accent ) ) {
			self::$accent = '#0E7C66';
		}

		$full_context = array_replace_recursive( EEBLite_Merge_Tags::default_context(), $context );

		$mobile_css = array();
		$rows       = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) || empty( $block['type'] ) ) {
				continue;
			}
			$rows[] = self::render_row( $block, $full_context, $mobile_css, $font );
		}
		$rows_html = implode( "\n", $rows );
		$lang      = self::e( str_replace( '_', '-', get_bloginfo( 'language' ) ? get_bloginfo( 'language' ) : 'en' ) );

		$html  = '<!DOCTYPE html>' . "\n";
		$html .= '<html lang="' . $lang . '" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">' . "\n";
		$html .= '<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta http-equiv="X-UA-Compatible" content="IE=edge"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">';
		$html .= '<title>' . esc_html( $title ) . '</title>';
		$html .= '<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->';
		$html .= '<style>
			:root{ color-scheme:light; supported-color-schemes:light; }
			body,table,td,a{ -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%; }
			table,td{ mso-table-lspace:0pt; mso-table-rspace:0pt; }
			img{ -ms-interpolation-mode:bicubic; border:0; height:auto; line-height:100%; outline:none; text-decoration:none; }
			body{ height:100% !important; margin:0 !important; padding:0 !important; width:100% !important; background:' . esc_attr( $bg ) . '; font-family:' . esc_attr( $font ) . '; }
			a[x-apple-data-detectors]{ color:inherit !important; text-decoration:none !important; }
			.hide-on-desktop{ display:none !important; }
			@media screen and (max-width:' . $width . 'px){
			.email-container{ width:100% !important; }
			.hide-on-mobile{ display:none !important; }
				.hide-on-desktop{ display:table-cell !important; }
			.eb-stack{ display:block !important; width:100% !important; box-sizing:border-box; }
			' . implode( "\n  ", $mobile_css ) . '
			}
			</style></head>';
		$html .= '<body style="margin:0;padding:0;background:' . esc_attr( $bg ) . ';">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . esc_attr( $bg ) . ';"><tr><td align="center" style="padding:24px 12px;">';
		$html .= '<table role="presentation" class="email-container" width="' . $width . '" cellpadding="0" cellspacing="0" border="0" style="width:' . $width . 'px;max-width:' . $width . 'px;background:#FFFFFF;color:#171B21;font-family:' . esc_attr( $font ) . ';">';
		$html .= $rows_html;
		$html .= '</table></td></tr></table></body></html>';

		return EEBLite_Svg_Image::convert_html( $html );
	}

	/**
	 * Renders an imported HTML email template while preserving its markup.
	 *
	 * Sanitizes the supplied HTML, enforces the maximum allowed template size,
	 * evaluates supported conditional comment blocks, and resolves merge tags
	 * using the provided context combined with the default merge-tag context.
	 * Conditional processing is limited to 20 passes to prevent unbounded
	 * processing of nested or repeated conditional blocks.
	 *
	 * Returns a WP_Error if the template exceeds the size limit or conditional
	 * expressions cannot be processed. Unresolved merge tags are removed.
	 *
	 * @param string               $html    Imported HTML document to render.
	 * @param array<string, mixed> $context Optional context values for merge-tag resolution.
	 * @return string|WP_Error Rendered HTML document, or an error if rendering fails.
	 */
	public static function render_html_document( $html, $context = array() ) {
		$html = EEBLite_Sanitizer::sanitize_html( (string) $html, true );
		if ( strlen( $html ) > EEBLite_Sanitizer::MAX_BYTES ) {
			return new WP_Error( 'eeblite_html_too_large', __( 'The HTML template is too large to render.', 'easy-email-builder-lite' ) );
		}
		$full_context = array_replace_recursive( EEBLite_Merge_Tags::default_context(), $context );

		$pattern = '/<!--\s*IF\s+(.+?)\s*-->((?:(?!<!--\s*IF\s).)*?)<!--\s*ENDIF\s*-->/s';
		for ( $guard = 0; $guard < 20; $guard++ ) {
			$has_condition = preg_match( $pattern, $html );
			if ( false === $has_condition || PREG_NO_ERROR !== preg_last_error() ) {
				return new WP_Error( 'eeblite_invalid_condition', __( 'The HTML contains an invalid conditional expression.', 'easy-email-builder-lite' ) );
			}
			if ( 0 === $has_condition ) {
				break;
			}
			$html = preg_replace_callback(
				$pattern,
				function ( $m ) use ( $full_context ) {
					return EEBLite_Merge_Tags::evaluate_condition( trim( $m[1] ), $full_context ) ? $m[2] : '';
				},
				$html
			);
			if ( null === $html || PREG_NO_ERROR !== preg_last_error() ) {
				return new WP_Error( 'eeblite_invalid_condition', __( 'The HTML contains an invalid conditional expression.', 'easy-email-builder-lite' ) );
			}
		}

		return EEBLite_Svg_Image::convert_html( EEBLite_Merge_Tags::resolve_escaped( $html, $full_context, true, false ) );
	}

	/**
	 * Renders a row with responsive desktop and mobile layouts.
	 *
	 * @param array  $block      Block data to render.
	 * @param array  $context    Rendering context.
	 * @param string &$mobile_css Mobile-specific CSS output.
	 * @param string $theme_font Theme font settings.
	 * @return string Rendered row HTML.
	 */
	private static function render_row( $block, $context, &$mobile_css, $theme_font ) {
		$props = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();

		if ( ! self::has_mobile( $block ) ) {
			return self::render_row_core( $block, $context, $mobile_css, $theme_font, '' );
		}

		$desktop           = self::render_row_core( $block, $context, $mobile_css, $theme_font, 'hide-on-mobile' );
		self::$mobile_pass = true;
		$mobile            = self::render_row_core( self::mobile_block( $block ), $context, $mobile_css, $theme_font, 'hide-on-desktop' );
		self::$mobile_pass = false;

		return $desktop . "\n" . $mobile;
	}

	/**
	 * Renders a block as a table row and collects its responsive CSS rules.
	 *
	 * Resolves block properties and responsive classes, renders the block's
	 * cell content, applies configured padding and margin, and generates
	 * mobile-specific CSS rules when required. Evaluates the block's display
	 * condition before returning the resulting table row.
	 *
	 * @param array<string, mixed> $block      Block data, including its type, ID, and properties.
	 * @param array<string, mixed> $context    Merge-tag context for rendering dynamic values.
	 * @param array<int, string>   $mobile_css CSS rules collected for mobile rendering.
	 * @param string               $theme_font Default font family for the template.
	 * @param string               $extra_cls  Optional additional CSS classes.
	 * @return string Rendered table row, or an empty string when its condition is false.
	 */
	private static function render_row_core( $block, $context, &$mobile_css, $theme_font, $extra_cls = '' ) {
		$type     = $block['type'];
		$props    = isset( $block['props'] ) && is_array( $block['props'] ) ? $block['props'] : array();
		$cls      = $extra_cls;
		$cls_attr = $cls ? ' class="' . esc_attr( $cls ) . '"' : '';

		$inner = self::render_cell( $type, $props, $context, $theme_font, $cls_attr );
		if ( '' === $inner ) {
			return '';
		}
		$is_container = ( 'section' === $type || 'group' === $type );
		$pad_box      = self::spacing_box( $props, 'padding' );
		$mar_box      = self::spacing_box( $props, 'margin' );
		$collapsed    = ( 'woo' === $type && false !== strpos( $inner, 'line-height:0;height:0' ) );
		if ( ! $is_container && $pad_box && 'spacer' !== $type && ! $collapsed ) {
			$inner = preg_replace( '/padding:[^;"]*;/', self::box_css( 'padding', $pad_box ), $inner, 1 );
		}
		if ( ! $is_container && $mar_box && ! $collapsed ) {
			$inner = '<td' . ( $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . ' style="' . self::box_css( 'padding', $mar_box ) . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $inner . '</tr></table></td>';
		}
		$row = '          <tr>' . "\n            " . $inner . "\n          </tr>";
		return self::maybe_wrap_condition( $props, $row, $context );
	}

	/**
	 * Evaluates the optional display condition configured for a block.
	 *
	 * Returns an empty string when the block has an enabled condition whose
	 * expression evaluates to false. Otherwise, returns the supplied row
	 * markup unchanged.
	 *
	 * @param array<string, mixed> $props   Block properties containing condition settings.
	 * @param string               $row     Rendered row markup.
	 * @param array<string, mixed> $context Merge-tag context used to evaluate the condition.
	 * @return string Row markup when visible, or an empty string when hidden.
	 */
	private static function maybe_wrap_condition( $props, $row, $context ) {
		if ( ! empty( $props['condition']['enabled'] ) && ! empty( $props['condition']['expr'] ) ) {
			if ( ! EEBLite_Merge_Tags::evaluate_condition( $props['condition']['expr'], $context ) ) {
				return '';
			}
		}
		return $row;
	}

	/**
	 * Renders a block's content as an HTML table cell.
	 *
	 * Dispatches rendering according to the block type and generates the
	 * appropriate email-compatible markup using the block properties,
	 * merge-tag context, theme font, and optional CSS class attribute.
	 * Supports content, layout, branding, WooCommerce, and other builder blocks.
	 *
	 * @param string               $type       Block type identifier.
	 * @param array<string, mixed> $p          Block properties.
	 * @param array<string, mixed> $context    Merge-tag context for dynamic values.
	 * @param string               $theme_font Default font family for the template.
	 * @param string               $cls_attr   Optional escaped HTML class attribute.
	 * @return string Rendered HTML table-cell markup.
	 */
	private static function render_cell( $type, $p, $context, $theme_font, $cls_attr ) {
		$t = function ( $s ) use ( $context ) {
			return self::t( $s, $context );
		};
		$r = function ( $s ) use ( $context ) {
			return self::rich( $s, $context );
		};
		$u = function ( $s ) use ( $context ) {
			return self::u( $s, $context );
		};

		switch ( $type ) {

			case 'header':
				$header_bg = self::own_or_brand_color(
					self::p( $p, 'bg', '' ),
					array(
						'header_bg',
						'header_background',
						'header_bg_color',
						'primary_color',
						'brand_color',
					),
					'#0E7C66'
				);

				$header_color = self::own_or_brand_color(
					self::p( $p, 'color', '' ),
					array(
						'header_text_color',
						'header_text',
						'header_color',
					),
					'#FFFFFF'
				);

				$block_logo = self::image_url( self::p( $p, 'logo', '' ), $context );
				$logo_url   = '' !== $block_logo ? $block_logo : self::brand_logo_url();

				$logo_h = max(
					16,
					min( 200, intval( self::p( $p, 'logoHeight', 40 ) ) )
				);

				$logo_img = '';
				if ( '' !== $logo_url ) {
					$logo_img = '<img src="' . $logo_url . '" alt="' .
						esc_attr( self::brand_value( array( 'company_name', 'brand_name', 'site_name' ), get_bloginfo( 'name' ) ) ) .
						'" height="' . $logo_h .
						'" style="display:inline-block;height:' . $logo_h .
						'px;width:auto;max-width:100%;vertical-align:middle;border:0;">';
				}

				$header_text = self::own_or_brand_text( self::p( $p, 'text', '' ), array( 'header_text', 'company_name', 'brand_name', 'site_name' ) );

				$text_span = '' !== trim( $header_text )
					? '<span style="vertical-align:middle;">' . $r( $header_text ) . '</span>'
					: '';

				// Show exactly what the selected layout asks for.
				$content = self::logo_name_html( self::p( $p, 'layout', 'text_only' ), $logo_img, $text_span );

				$align     = self::align( self::p( $p, 'align', 'center' ) );
				$font_size = max( 10, min( 72, intval( self::p( $p, 'fontSize', 22 ) ) ) );
				$pad_y     = max( 0, min( 100, intval( self::p( $p, 'padY', 28 ) ) ) );

				list( $bg_attr, $bg_css, $bg_img ) = self::bg_style( array_merge( $p, array( 'bg' => $header_bg ) ), $header_bg, $context );

				return '<td align="' . $align . '"' .
					( $bg_attr ? ' bgcolor="' . esc_attr( $bg_attr ) . '"' : '' ) .
					( $bg_img ? ' background="' . esc_url( $bg_img ) . '"' : '' ) .
					$cls_attr .
					' style="' . $bg_css .
					'color:' . esc_attr( $header_color ) .
					';font-family:Arial,Helvetica,sans-serif;font-size:' . $font_size .
					'px;font-weight:700;padding:' . $pad_y .
					'px 24px;">' . $content . '</td>';

			case 'brandlogo':
				$align = self::align( self::p( $p, 'align', 'center' ) );
				$h     = intval( self::p( $p, 'width', 40 ) );
				$src   = self::image_url( self::p( $p, 'src', '' ), $context );
				$src   = '' !== $src ? $src : self::brand_logo_url();
				if ( '' === $src ) {
					return '';
				}
				$img = '<img src="' . $src . '" alt="Logo" height="' . $h . '" style="height:' . $h . 'px;width:auto;display:block;margin:' . self::margin_for( $align ) . ';">';
				if ( ! empty( $p['link'] ) ) {
					$img = '<a href="' . $u( $p['link'] ) . '" target="_blank">' . $img . '</a>';
				}
				return '<td align="' . $align . '"' . $cls_attr . ' style="padding:' . intval( self::p( $p, 'padY', 16 ) ) . 'px 24px;">' . $img . '</td>';
			case 'heading':
				$weight = intval( self::p( $p, 'fontWeight', 0 ) );
				if ( ! $weight ) {
					$weight = ! empty( $p['bold'] ) ? 800 : 600;
				}
				$style = self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 12 ) ) . 'px 24px 0;font-family:' . esc_attr( self::font_or_theme( self::p( $p, 'fontFamily', '' ), $theme_font ) ) . ';font-size:' . intval( self::p( $p, 'fontSize', 26 ) ) . 'px;font-weight:' . $weight . ';color:' . self::color( self::p( $p, 'color', '#171B21' ), '#171B21' ) . ';line-height:' . floatval( self::p( $p, 'lineHeight', 1.25 ) ) . ';' . self::typography( $p );
				return '<td align="' . self::align( self::p( $p, 'align', 'left' ) ) . '"' . $cls_attr . ' style="' . $style . '">' . $r( self::p( $p, 'text', '' ) ) . '</td>';
			case 'text':
				$weight = intval( self::p( $p, 'fontWeight', 0 ) );
				if ( ! $weight ) {
					$weight = 400;
				}
				$style = self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 10 ) ) . 'px 24px;font-family:' . esc_attr( self::font_or_theme( self::p( $p, 'fontFamily', '' ), $theme_font ) ) . ';font-size:' . intval( self::p( $p, 'fontSize', 15 ) ) . 'px;font-weight:' . $weight . ';color:' . self::color( self::p( $p, 'color', '#3A4048' ), '#3A4048' ) . ';line-height:' . floatval( self::p( $p, 'lineHeight', 1.6 ) ) . ';' . self::typography( $p );
				return '<td align="' . self::align( self::p( $p, 'align', 'left' ) ) . '"' . $cls_attr . ' style="' . $style . '">' . $r( self::p( $p, 'text', '' ) ) . '</td>';
			case 'image':
				$src = self::image_url( self::p( $p, 'src', '' ), $context );
				if ( '' === $src ) {
					return '';
				}
				$align  = self::align( self::p( $p, 'align', 'center' ) );
				$bleed  = ! empty( $p['fullBleed'] );
				$avail  = self::$design_width - ( $bleed ? 0 : 48 );
				$img_w  = (int) round( $avail * max( 10, min( 100, intval( self::p( $p, 'width', 100 ) ) ) ) / 100 );
				$radius = intval( self::p( $p, 'radius', 0 ) );
				$img    = '<img src="' . $src . '" alt="' . esc_attr( $t( self::p( $p, 'alt', '' ) ) ) . '" width="' . $img_w . '" style="width:' . $img_w . 'px;max-width:100%;height:auto;border-radius:' . $radius . 'px;display:block;margin:' . self::margin_for( $align ) . ';">';
				if ( ! empty( $p['link'] ) ) {
					$img = '<a href="' . $u( $p['link'] ) . '" target="_blank">' . $img . '</a>';
				}
				return '<td align="' . $align . '"' . $cls_attr . ' style="padding:' . intval( self::p( $p, 'padY', 0 ) ) . 'px ' . ( $bleed ? 0 : 24 ) . 'px;font-size:0;line-height:0;">' . $img . '</td>';
			case 'button':
				$align        = self::align( self::p( $p, 'align', 'center' ) );
				$bg           = self::own_or_brand_color( self::p( $p, 'bg', '' ), array( 'button_bg' ), self::$accent );
				$button_color = self::own_or_brand_color( self::p( $p, 'color', '' ), array( 'button_color' ), '#FFFFFF' );
				$radius       = intval( self::p( $p, 'radius', 6 ) );
				$border       = ! empty( $p['borderWidth'] ) ? 'border:' . intval( $p['borderWidth'] ) . 'px solid ' . self::color( self::p( $p, 'borderColor', $bg ), $bg ) . ';' : '';
				$shadow       = ! empty( $p['shadow'] ) ? 'box-shadow:0 4px 10px rgba(0,0,0,.18);' : '';
				$w            = ! empty( $p['fullWidth'] ) ? 'width:100%;' : '';
				$link         = $u( self::p( $p, 'link', '' ) );

				return '<td align="' . $align . '"' . $cls_attr . ' style="padding:' . intval( self::p( $p, 'padY', 20 ) ) . 'px 24px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="' . $w . 'margin:' . self::margin_for( $align ) . ';border-collapse:separate;"><tr><td align="center" bgcolor="' . esc_attr( $bg ) . '" style="background:' . esc_attr( $bg ) . ';border-radius:' . $radius . 'px;' . $border . $shadow . '"><a href="' . $link . '" target="_blank" style="display:inline-block;padding:12px 26px;font-family:Arial,Helvetica,sans-serif;font-size:' . intval( self::p( $p, 'fontSize', 15 ) ) . 'px;font-weight:700;color:' . esc_attr( self::color( $button_color, '#FFFFFF' ) ) . ';text-decoration:none;border-radius:' . $radius . 'px;' . ( ! empty( $p['uppercase'] ) ? 'text-transform:uppercase;' : '' ) . '">' . $r( self::p( $p, 'text', '' ) ) . '</a></td></tr></table></td>';
			case 'divider':
				return '<td' . $cls_attr . ' style="' . self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 16 ) ) . 'px 24px;"><div style="border-top:' . intval( self::p( $p, 'thickness', 1 ) ) . 'px solid ' . self::color( self::p( $p, 'color', '#E2E5EA' ), '#E2E5EA' ) . ';line-height:0;font-size:0;">&nbsp;</div></td>';
			case 'spacer':
				return '<td' . $cls_attr . ' style="font-size:0;line-height:' . intval( self::p( $p, 'height', 24 ) ) . 'px;height:' . intval( self::p( $p, 'height', 24 ) ) . 'px;">&nbsp;</td>';
			case 'html':
				return '<td' . $cls_attr . ' style="padding:10px 24px;">' . EEBLite_Merge_Tags::resolve_escaped( (string) self::p( $p, 'code', '' ), $context, true ) . '</td>';
			case 'section':
				list( $sec_bgcolor, $sec_bg_css, $sec_bg_img ) = self::bg_style( $p, 'transparent', $context );
				$stack     = ! empty( $p['stackOnMobile'] );
				$valign    = self::valign( $p );
				$cols_html = '';
				foreach ( (array) self::p( $p, 'columns', array() ) as $col ) {
					$col_inner = '';
					foreach ( (array) self::p( $col, 'blocks', array() ) as $nb ) {
						$col_inner .= self::render_nested( $nb, $context, $theme_font );
					}
					$cols_html .= '<td' . ( $stack ? ' class="eb-stack"' : '' ) . ' width="' . intval( self::p( $col, 'width', 50 ) ) . '%" valign="' . $valign . '" style="padding:0 8px 14px;">' . $col_inner . '</td>';
				}
				$pad_x                 = intval( self::p( $p, 'padX', 16 ) );
								$pad_x = intval( self::p( $p, 'padX', 16 ) );
				$mar                   = self::spacing_box( $p, 'margin' );
				if ( ! $mar ) {
					$my  = intval( self::p( $p, 'marginY', 0 ) );
					$mar = array(
						'top'    => $my,
						'right'  => 0,
						'bottom' => $my,
						'left'   => 0,
					);
				}
				$pad = self::spacing_box( $p, 'padding' );
				if ( ! $pad ) {
					$py  = intval( self::p( $p, 'padY', 14 ) );
					$pad = array(
						'top'    => $py,
						'right'  => $pad_x,
						'bottom' => 0,
						'left'   => $pad_x,
					);
				}
				return '<td' . $cls_attr . ' style="' . self::box_css( 'padding', $mar ) . '">
					<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"' . ( $sec_bgcolor ? ' bgcolor="' . esc_attr( $sec_bgcolor ) . '"' : '' ) . ( $sec_bg_img ? ' background="' . esc_url( $sec_bg_img ) . '"' : '' ) . ( $sec_bg_css ? ' style="' . $sec_bg_css . '"' : '' ) . '><tr><td style="' . self::box_css( 'padding', $pad ) . '">
					<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $cols_html . '</tr></table>
					</td></tr></table>
				</td>';
			case 'group':
				list( $grp_bgcolor, $grp_bg_css, $grp_bg_img ) = self::bg_style( $p, 'transparent', $context );
				$children                                      = '';
				foreach ( (array) self::p( $p, 'blocks', array() ) as $nb ) {
					$children .= self::render_nested( $nb, $context, $theme_font );
				}
				$full                = 'full' === self::p( $p, 'widthMode', 'container' );
				$side_pad            = $full ? 0 : 24;
								$mar = self::spacing_box( $p, 'margin' );
				if ( ! $mar ) {
					$my  = intval( self::p( $p, 'marginY', 0 ) );
					$mar = array(
						'top'    => $my,
						'right'  => $side_pad,
						'bottom' => $my,
						'left'   => $side_pad,
					);
				}
				$pad = self::spacing_box( $p, 'padding' );
				if ( ! $pad ) {
					$py  = intval( self::p( $p, 'padY', 16 ) );
					$px  = intval( self::p( $p, 'padX', 16 ) );
					$pad = array(
						'top'    => $py,
						'right'  => $px,
						'bottom' => $py,
						'left'   => $px,
					);
				}
				return '<td' . $cls_attr . ' style="' . self::box_css( 'padding', $mar ) . '">
					<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"' . ( $grp_bgcolor ? ' bgcolor="' . esc_attr( $grp_bgcolor ) . '"' : '' ) . ( $grp_bg_img ? ' background="' . esc_url( $grp_bg_img ) . '"' : '' ) . ' style="' . $grp_bg_css . ( $full ? '' : self::corner_radius( $p ) ) . '"><tr><td style="' . self::box_css( 'padding', $pad ) . '">
					' . $children . '
					</td></tr></table>
				</td>';

			case 'footer':
				$footer_bg = self::own_or_brand_color(
					self::p( $p, 'bg', '' ),
					array(
						'footer_bg',
						'footer_background',
						'footer_bg_color',
					),
					'#F7F8F9'
				);

				$footer_color = self::own_or_brand_color(
					self::p( $p, 'color', '' ),
					array(
						'footer_text_color',
						'footer_color',
					),
					'#9AA1AC'
				);

				// Template text wins; Global Branding is only the fallback.
				$footer_text = self::own_or_brand_text( self::p( $p, 'text', '' ), array( 'footer_text', 'company_footer_text' ) );

				$company_name = self::brand_value(
					array( 'company_name', 'brand_name', 'site_name' ),
					get_bloginfo( 'name' )
				);

				$company_email = self::brand_value(
					array( 'company_email', 'contact_email', 'email' )
				);

				$company_phone = self::brand_value(
					array( 'company_phone', 'contact_phone', 'phone' )
				);

				$company_address = self::brand_value(
					array( 'company_address', 'business_address', 'address' )
				);

				$layout     = self::p( $p, 'layout', 'none' );
				$block_logo = self::image_url( self::p( $p, 'logo', '' ), $context );
				$logo_url   = '' !== $block_logo ? $block_logo : self::brand_logo_url();
				$brand_name = self::own_or_brand_text( self::p( $p, 'brandName', '' ), array( 'brand_name', 'company_name', 'site_name' ) );
				$logo_img   = '';

				if ( '' !== $logo_url ) {
					$logo_height = max( 16, min( 120, intval( self::p( $p, 'logoHeight', 32 ) ) ) );
					$logo_img    = '<img src="' . $logo_url .
						'" alt="' . self::attr_text( $brand_name, $context ) .
						'" height="' . $logo_height .
						'" style="display:inline-block;height:' . $logo_height .
						'px;width:auto;max-width:100%;vertical-align:middle;border:0;">';
				}

				$name_span = '' !== $brand_name
					? '<span style="vertical-align:middle;font-weight:700;">' . $r( $brand_name ) . '</span>'
					: '';
				$brand_row = self::logo_name_html( $layout, $logo_img, $name_span );
				$logo_html = '' !== $brand_row ? '<div style="margin-bottom:12px;">' . $brand_row . '</div>' : '';

				$company_details = array();

				if ( '' !== $company_email ) {
					$company_details[] = '<a href="mailto:' . esc_attr( sanitize_email( $company_email ) ) .
						'" style="color:' . esc_attr( $footer_color ) .
						';text-decoration:none;">' . self::e( $company_email ) . '</a>';
				}

				if ( '' !== $company_phone ) {
					$company_details[] = self::e( $company_phone );
				}

				if ( '' !== $company_address ) {
					$company_details[] = self::e( $company_address );
				}

				$details_html = ! empty( $company_details )
					? '<div style="margin-top:8px;">' . implode( ' &nbsp;|&nbsp; ', $company_details ) . '</div>'
					: '';

				$unsubscribe_label = self::p( $p, 'unsub', '' );
				$unsubscribe_url   = $u( self::p( $p, 'unsubUrl', '#' ) );

				$unsubscribe_html = '';
				if ( '' !== trim( (string) $unsubscribe_label ) ) {
					$unsubscribe_html = '<div style="margin-top:10px;">' .
						'<a href="' . ( '' !== $unsubscribe_url ? $unsubscribe_url : '#' ) .
						'" style="color:' . esc_attr( $footer_color ) .
						';text-decoration:underline;">' . $r( $unsubscribe_label ) . '</a>' .
						'</div>';
				}

				$font_size = max( 10, min( 24, intval( self::p( $p, 'fontSize', 12 ) ) ) );
				$pad_y     = max( 0, min( 100, intval( self::p( $p, 'padY', 24 ) ) ) );

				list( $bg_attr, $bg_css, $bg_img ) = self::bg_style( array_merge( $p, array( 'bg' => $footer_bg ) ), $footer_bg, $context );

				return '<td align="center"' .
					( $bg_attr ? ' bgcolor="' . esc_attr( $bg_attr ) . '"' : '' ) .
					( $bg_img ? ' background="' . esc_url( $bg_img ) . '"' : '' ) .
					$cls_attr .
					' style="' . $bg_css .
					'padding:' . $pad_y .
					'px 24px;font-family:Arial,Helvetica,sans-serif;font-size:' .
					$font_size . 'px;color:' . esc_attr( $footer_color ) .
					';line-height:1.6;">' .
					$logo_html .
					( '' !== trim( $footer_text ) ? $r( $footer_text ) : '' ) .
					$details_html .
					$unsubscribe_html .
					'</td>';

			case 'woo':
				$card = self::woo_html( $p, $context );
				if ( '' === $card ) {
					return '<td' . $cls_attr . ' style="padding:0;font-size:0;line-height:0;height:0;">&nbsp;</td>';
				}
				return '<td' . $cls_attr . ' style="padding:14px 24px;">' . $card . '</td>';
			case 'rating':
				return '<td align="' . self::align( self::p( $p, 'align', 'center' ) ) . '"' . $cls_attr . ' style="' . self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 14 ) ) . 'px 24px;">
					<div style="font-size:' . intval( self::p( $p, 'fontSize', 24 ) ) . 'px;color:' . self::color( self::p( $p, 'color', '#E8A33D' ), '#E8A33D' ) . ';letter-spacing:3px;">' . self::stars( self::p( $p, 'value', 5 ), self::p( $p, 'max', 5 ) ) . '</div>
					<div style="margin-top:6px;font-family:Arial,sans-serif;font-size:13px;color:#6B7280;">' . $r( self::p( $p, 'label', '' ) ) . '</div></td>';
			case 'iconlist':
				$rows   = '';
				$weight = intval( self::p( $p, 'fontWeight', 0 ) );
				if ( ! $weight ) {
					$weight = 400; }
				$list_color = self::color( self::p( $p, 'color', '#3A4048' ), '#3A4048' );
				foreach ( self::icon_list_items( $p ) as $it ) {
					$text = $r( self::p( $it, 'text', '' ) );
					$link = trim( (string) self::p( $it, 'link', '' ) );
					if ( '' !== $link ) {
						$text = '<a href="' . $u( $link ) . '" style="color:' . $list_color . ';text-decoration:underline;">' . $text . '</a>';
					}
					$rows .= '<tr><td valign="top" style="padding:4px 10px 4px 0;width:22px;line-height:1.4;">' . self::icon_list_icon_html( (string) self::p( $it, 'icon', '•' ), $list_color ) . '</td><td valign="top" style="padding:4px 0;font-weight:' . $weight . ';">' . $text . '</td></tr>';
				}
				return '<td' . $cls_attr . ' style="' . self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 14 ) ) . 'px 24px;font-family:Arial,sans-serif;font-size:' . intval( self::p( $p, 'fontSize', 14 ) ) . 'px;line-height:1.5;color:' . $list_color . ';"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table></td>';
			case 'gallery':
				$gallery = self::gallery_html( $p, $context );
				if ( '' === $gallery ) {
					return '';
				}
				return '<td' . $cls_attr . ' style="' . self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 14 ) ) . 'px 24px;">' . $gallery . '</td>';
			case 'progress':
				$pct = max( 0, min( 100, intval( self::p( $p, 'percent', 0 ) ) ) );
				return '<td' . $cls_attr . ' style="' . self::plain_bg_style( $p ) . 'padding:' . intval( self::p( $p, 'padY', 14 ) ) . 'px 24px;font-family:Arial,sans-serif;">
					<div style="font-size:13px;font-weight:600;color:#171B21;margin-bottom:6px;">' . $r( self::p( $p, 'label', '' ) ) . '</div>
					<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::color( self::p( $p, 'track', '#E2E5EA' ), '#E2E5EA' ) . ';border-radius:20px;"><tr><td style="background:' . self::color( self::p( $p, 'color', self::$accent ), self::$accent ) . ';width:' . $pct . '%;height:12px;border-radius:20px;font-size:0;line-height:0;">&nbsp;</td><td></td></tr></table>
					<div style="font-size:11.5px;color:#6B7280;margin-top:4px;">' . $pct . '%</div></td>';
			default:
				return '<td></td>';
		}
	}

	/**
	 * Generates a string of filled and empty star symbols.
	 *
	 * Converts the supplied rating value and maximum number of stars to
	 * integers, then returns filled stars up to the rating value and empty
	 * stars for the remaining positions.
	 *
	 * @param int|string $value Rating value indicating the number of filled stars.
	 * @param int|string $max   Maximum number of stars to generate.
	 * @return string HTML entity string containing filled and empty stars.
	 */
	private static function stars( $value, $max ) {
		$value = intval( $value );
		$max   = max( 1, intval( $max ) );
		$s     = '';
		for ( $i = 1; $i <= $max; $i++ ) {
			$s .= $i <= $value ? '&#9733;' : '&#9734;';
		}
		return $s;
	}

	/**
	 * Returns the gallery image URLs, including templates saved with the older three-image layout.
	 *
	 * @param array<string, mixed> $p Gallery block properties.
	 * @return string[]
	 */
	private static function gallery_images( $p ) {
		if ( isset( $p['images'] ) && is_array( $p['images'] ) ) {
			$out = array();
			foreach ( $p['images'] as $v ) {
				$v = trim( (string) $v );
				if ( '' !== $v ) {
					$out[] = $v; } 
			}
			if ( $out ) {
				return $out; }
		}
		$out = array();
		foreach ( array( 'image1', 'image2', 'image3' ) as $k ) {
			$v = trim( (string) self::p( $p, $k, '' ) );
			if ( '' !== $v ) {
				$out[] = $v; } 
		}
		return $out;
	}

	/**
	 * Renders the gallery as an email-safe table.
	 *
	 * @param array<string, mixed> $p       Gallery block properties.
	 * @param array<string, mixed> $context Merge-tag context.
	 * @param bool                 $compact Whether the gallery is inside a column or group.
	 * @return string Gallery markup, or an empty string without images.
	 */
	private static function gallery_html( $p, $context, $compact = false ) {
		$imgs = array();
		$alts = isset( $p['alts'] ) && is_array( $p['alts'] ) ? $p['alts'] : array();
		foreach ( self::gallery_images( $p ) as $i => $image ) {
			$src = self::image_url( $image, $context );
			if ( '' !== $src ) {
				$imgs[] = array( $src, self::attr_text( isset( $alts[ $i ] ) ? $alts[ $i ] : '', $context ) );
			}
		}
		if ( empty( $imgs ) ) {
			return ''; }
		$cols   = max( 1, min( 4, intval( self::p( $p, 'columns', min( count( $imgs ), 3 ) ) ) ) );
		$gap    = max( 0, intval( self::p( $p, 'gap', 8 ) ) );
		$radius = intval( self::p( $p, 'radius', 6 ) );
		$rows   = array_chunk( $imgs, $cols );
		$html   = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="' . ( $compact ? 'margin-bottom:8px;' : '' ) . 'border-collapse:separate;border-spacing:0;">';
		foreach ( $rows as $ri => $row ) {
			$html .= '<tr>';
			foreach ( $row as $ci => $src ) {
				$pt    = 0 === $ri ? 0 : (int) floor( $gap / 2 );
				$pb    = count( $rows ) - 1 === $ri ? 0 : (int) ceil( $gap / 2 );
				$pl    = 0 === $ci ? 0 : (int) floor( $gap / 2 );
				$pr    = count( $row ) - 1 === $ci ? 0 : (int) ceil( $gap / 2 );
				$html .= '<td width="' . floor( 100 / $cols ) . '%" style="padding:' . $pt . 'px ' . $pr . 'px ' . $pb . 'px ' . $pl . 'px;vertical-align:top;"><img src="' . $src[0] . '" alt="' . $src[1] . '" width="' . (int) floor( ( self::$design_width - 48 - ( $gap * ( $cols - 1 ) ) ) / $cols ) . '" style="width:100%;max-width:100%;height:auto;border-radius:' . $radius . 'px;display:block;"></td>';
			}
			$html .= '</tr>';
		}
		return $html . '</table>';
	}

	/**
	 * Renders a nested block and applies its spacing settings.
	 *
	 * Converts the block for mobile rendering when the mobile rendering pass
	 * is active, delegates content generation to the nested-block renderer,
	 * and wraps the resulting markup with padding and margin containers when
	 * those spacing values are configured.
	 *
	 * @param array<string, mixed> $nb         Nested block data, including its properties.
	 * @param array<string, mixed> $context    Merge-tag context for dynamic values.
	 * @param string               $theme_font Default font family for the template.
	 * @return string Rendered nested block HTML.
	 */
	private static function render_nested( $nb, $context, $theme_font ) {
		if ( self::$mobile_pass ) {
			$nb = self::mobile_block( $nb );
		}
		$html = self::render_nested_inner( $nb, $context, $theme_font );
		if ( '' === $html || ! is_array( $nb ) ) {
			return $html;
		}
		$p   = isset( $nb['props'] ) && is_array( $nb['props'] ) ? $nb['props'] : array();
		$pad = self::spacing_box( $p, 'padding' );
		$mar = self::spacing_box( $p, 'margin' );
		if ( $pad ) {
			$html = '<div style="' . self::box_css( 'padding', $pad ) . '">' . $html . '</div>';
		}
		if ( $mar ) {
			$html = '<div style="' . self::box_css( 'margin', $mar ) . '">' . $html . '</div>';
		}
		return $html;
	}

	/**
	 * Renders the inner content of a nested email builder block.
	 *
	 * Validates the nested block structure, prepares dynamic text and rich-text
	 * rendering callbacks, and generates email-compatible HTML according to
	 * the block type. Supports typography, media, buttons, social icons, tables,
	 * layouts, WooCommerce content, and other supported nested blocks.
	 *
	 * @param array<string, mixed> $nb         Nested block data, including its type and properties.
	 * @param array<string, mixed> $context    Merge-tag context for dynamic values.
	 * @param string               $theme_font Default font family for the template.
	 * @return string Rendered HTML for the nested block, or an empty string for invalid or unsupported blocks.
	 */
	private static function render_nested_inner( $nb, $context, $theme_font ) {
		if ( ! is_array( $nb ) || empty( $nb['type'] ) ) {
			return '';
		}
		$t = function ( $s ) use ( $context ) {
			return self::t( $s, $context );
		};
		$r = function ( $s ) use ( $context ) {
			return self::rich( $s, $context );
		};
		$u = function ( $s ) use ( $context ) {
			return self::u( $s, $context );
		};
		$p = isset( $nb['props'] ) && is_array( $nb['props'] ) ? $nb['props'] : array();

		switch ( $nb['type'] ) {
			case 'heading':
				$weight = intval( self::p( $p, 'fontWeight', 0 ) );
				if ( ! $weight ) {
					$weight = ! empty( $p['bold'] ) ? 800 : 600;
				}
				return '<div style="' . self::plain_bg_style( $p ) . 'font-family:' . esc_attr( self::font_or_theme( self::p( $p, 'fontFamily', '' ), $theme_font ) ) . ';font-weight:' . $weight . ';font-size:' . intval( self::p( $p, 'fontSize', 20 ) ) . 'px;line-height:' . floatval( self::p( $p, 'lineHeight', 1.25 ) ) . ';color:' . self::color( self::p( $p, 'color', '#171B21' ), '#171B21' ) . ';text-align:' . self::align( self::p( $p, 'align', 'left' ) ) . ';padding-bottom:8px;' . self::typography( $p ) . '">' . $r( self::p( $p, 'text', '' ) ) . '</div>';
			case 'text':
				$weight = intval( self::p( $p, 'fontWeight', 0 ) );
				if ( ! $weight ) {
					$weight = 400;
				}
				return '<div style="' . self::plain_bg_style( $p ) . 'font-family:' . esc_attr( self::font_or_theme( self::p( $p, 'fontFamily', '' ), $theme_font ) ) . ';font-size:' . intval( self::p( $p, 'fontSize', 14 ) ) . 'px;font-weight:' . $weight . ';color:' . self::color( self::p( $p, 'color', '#3A4048' ), '#3A4048' ) . ';text-align:' . self::align( self::p( $p, 'align', 'left' ) ) . ';line-height:' . floatval( self::p( $p, 'lineHeight', 1.6 ) ) . ';padding-bottom:8px;' . self::typography( $p ) . '">' . $r( self::p( $p, 'text', '' ) ) . '</div>';
			case 'image':
				$src = self::image_url( self::p( $p, 'src', '' ), $context );
				if ( '' === $src ) {
					return '';
				}
				$align = self::align( self::p( $p, 'align', 'center' ) );
				$img   = '<img src="' . $src . '" alt="' . esc_attr( $t( self::p( $p, 'alt', '' ) ) ) . '" style="width:' . intval( self::p( $p, 'width', 100 ) ) . '%;max-width:100%;height:auto;border-radius:' . intval( self::p( $p, 'radius', 0 ) ) . 'px;display:block;margin:' . self::margin_for( $align ) . ';margin-bottom:8px;">';
				if ( ! empty( $p['link'] ) ) {
					$img = '<a href="' . $u( $p['link'] ) . '" target="_blank">' . $img . '</a>';
				}
				return $img;
			case 'button':
				$align  = self::align( self::p( $p, 'align', 'left' ) );
				$bg     = self::color( self::p( $p, 'bg', '#0E7C66' ), '#0E7C66' );
				$radius = intval( self::p( $p, 'radius', 6 ) );
				$border = ! empty( $p['borderWidth'] ) ? 'border:' . intval( $p['borderWidth'] ) . 'px solid ' . self::color( self::p( $p, 'borderColor', $bg ), $bg ) . ';' : '';
				return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="' . $align . '" style="margin:0 ' . ( 'center' === $align ? 'auto' : '0' ) . ' 8px;border-collapse:separate;"><tr><td align="center" bgcolor="' . esc_attr( $bg ) . '" style="background:' . $bg . ';border-radius:' . $radius . 'px;' . $border . '"><a href="' . $u( self::p( $p, 'link', '' ) ) . '" style="display:inline-block;padding:10px 20px;font-family:Arial,sans-serif;font-size:' . intval( self::p( $p, 'fontSize', 14 ) ) . 'px;font-weight:700;color:' . self::color( self::p( $p, 'color', '#FFFFFF' ), '#FFFFFF' ) . ';text-decoration:none;border-radius:' . $radius . 'px;' . ( ! empty( $p['uppercase'] ) ? 'text-transform:uppercase;' : '' ) . '">' . $r( self::p( $p, 'text', '' ) ) . '</a></td></tr></table>';
			case 'divider':
				return '<div style="' . self::plain_bg_style( $p ) . 'border-top:' . intval( self::p( $p, 'thickness', 1 ) ) . 'px solid ' . self::color( self::p( $p, 'color', '#E2E5EA' ), '#E2E5EA' ) . ';margin-bottom:8px;line-height:0;font-size:0;">&nbsp;</div>';
			case 'html':
				return EEBLite_Merge_Tags::resolve_escaped( (string) self::p( $p, 'code', '' ), $context, true );
			case 'rating':
				return '<div style="' . self::plain_bg_style( $p ) . 'margin-bottom:8px;"><div style="font-size:' . min( intval( self::p( $p, 'fontSize', 20 ) ), 20 ) . 'px;color:' . self::color( self::p( $p, 'color', '#E8A33D' ), '#E8A33D' ) . ';letter-spacing:2px;">' . self::stars( self::p( $p, 'value', 5 ), self::p( $p, 'max', 5 ) ) . '</div><div style="font-family:Arial,sans-serif;font-size:11px;color:#6B7280;margin-top:2px;">' . $r( self::p( $p, 'label', '' ) ) . '</div></div>';
			case 'iconlist':
				$rows   = '';
				$weight = intval( self::p( $p, 'fontWeight', 0 ) );
				if ( ! $weight ) {
					$weight = 400; }
				$list_color = self::color( self::p( $p, 'color', '#3A4048' ), '#3A4048' );
				foreach ( self::icon_list_items( $p ) as $it ) {
					$text = $r( self::p( $it, 'text', '' ) );
					$link = trim( (string) self::p( $it, 'link', '' ) );
					if ( '' !== $link ) {
						$text = '<a href="' . $u( $link ) . '" style="color:' . $list_color . ';text-decoration:underline;">' . $text . '</a>';
					}
					$rows .= '<tr><td valign="top" style="padding:2px 8px 2px 0;width:18px;line-height:1.4;">' . self::icon_list_icon_html( (string) self::p( $it, 'icon', '•' ), $list_color ) . '</td><td valign="top" style="padding:2px 0;font-weight:' . $weight . ';">' . $text . '</td></tr>';
				}
				return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="' . self::plain_bg_style( $p ) . 'margin-bottom:8px;font-family:Arial,sans-serif;font-size:' . intval( self::p( $p, 'fontSize', 13 ) ) . 'px;line-height:1.5;color:' . $list_color . ';">' . $rows . '</table>';
			case 'gallery':
				return self::gallery_html( $p, $context, true );
			case 'progress':
				$pct = max( 0, min( 100, intval( self::p( $p, 'percent', 0 ) ) ) );
				return '<div style="' . self::plain_bg_style( $p ) . 'margin-bottom:8px;font-family:Arial,sans-serif;"><div style="font-size:12px;font-weight:600;color:#171B21;margin-bottom:4px;">' . $r( self::p( $p, 'label', '' ) ) . '</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::color( self::p( $p, 'track', '#E2E5EA' ), '#E2E5EA' ) . ';border-radius:20px;"><tr><td style="background:' . self::color( self::p( $p, 'color', self::$accent ), self::$accent ) . ';width:' . $pct . '%;height:8px;border-radius:20px;font-size:0;line-height:0;">&nbsp;</td><td></td></tr></table></div>';
			case 'spacer':
				return '<div style="height:' . intval( self::p( $p, 'height', 24 ) ) . 'px;line-height:' . intval( self::p( $p, 'height', 24 ) ) . 'px;font-size:0;">&nbsp;</div>';
			case 'brandlogo':
				$align = self::align( self::p( $p, 'align', 'center' ) );
				$h     = intval( self::p( $p, 'width', 40 ) );
				$src   = self::image_url( self::p( $p, 'src', '' ), $context );
				$src   = '' !== $src ? $src : self::brand_logo_url();
				if ( '' === $src ) {
					return '';
				}
				$img = '<img src="' . $src . '" alt="Logo" style="height:' . $h . 'px;width:auto;display:block;margin:' . self::margin_for( $align ) . ';">';
				if ( ! empty( $p['link'] ) ) {
					$img = '<a href="' . $u( $p['link'] ) . '">' . $img . '</a>';
				}
				return '<div style="margin-bottom:8px;">' . $img . '</div>';
			case 'section':
				list( $sec_bgcolor, $sec_bg_css, $sec_bg_img ) = self::bg_style( $p, 'transparent', $context );
				$cols = '';
				foreach ( (array) self::p( $p, 'columns', array() ) as $col ) {
					$col_inner = '';
					foreach ( (array) self::p( $col, 'blocks', array() ) as $cnb ) {
						$col_inner .= self::render_nested( $cnb, $context, $theme_font );
					}
					$cols .= '<td' . ( ! empty( $p['stackOnMobile'] ) ? ' class="eb-stack"' : '' ) . ' width="' . intval( self::p( $col, 'width', 50 ) ) . '%" valign="' . self::valign( $p ) . '" style="padding:0 6px;">' . $col_inner . '</td>';
				}
				return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;' . $sec_bg_css . '"' . ( $sec_bgcolor ? ' bgcolor="' . esc_attr( $sec_bgcolor ) . '"' : '' ) . ( $sec_bg_img ? ' background="' . esc_url( $sec_bg_img ) . '"' : '' ) . '><tr><td style="padding:' . intval( self::p( $p, 'padY', 14 ) ) . 'px 8px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $cols . '</tr></table></td></tr></table>';
			case 'group':
				list( $grp_bgcolor, $grp_bg_css, $grp_bg_img ) = self::bg_style( $p, 'transparent', $context );
				$children                                      = '';
				foreach ( (array) self::p( $p, 'blocks', array() ) as $gnb ) {
					$children .= self::render_nested( $gnb, $context, $theme_font );
				}
				return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;' . $grp_bg_css . '"' . ( $grp_bgcolor ? ' bgcolor="' . esc_attr( $grp_bgcolor ) . '"' : '' ) . ( $grp_bg_img ? ' background="' . esc_url( $grp_bg_img ) . '"' : '' ) . '><tr><td style="padding:' . intval( self::p( $p, 'padY', 16 ) ) . 'px ' . intval( self::p( $p, 'padX', 16 ) ) . 'px;">' . $children . '</td></tr></table>';
			case 'woo':
				return self::woo_html( $p, $context );
			default:
				return '';
		}
	}

	/**
	 * Returns the configured WooCommerce card title.
	 *
	 * Uses the explicitly configured title when the property exists and is
	 * not null. Otherwise, returns the supplied default title.
	 *
	 * @param array<string, mixed> $p       Block properties containing the optional title.
	 * @param string               $fallback Default title to use when no title is configured.
	 * @return string Trimmed configured title or the default title.
	 */
	private static function woo_title( $p, $fallback ) {
		$title = array_key_exists( 'title', $p ) && null !== $p['title'] ? trim( (string) $p['title'] ) : $fallback;
		return EEBLite_Sanitizer::plain_text( wp_strip_all_tags( $title ) );
	}

	/**
	 * Renders a WooCommerce card with an optional title.
	 *
	 * Builds an email-compatible table card with rounded corners and
	 * configurable alignment. Supports a dashed border for coupon-style
	 * cards and displays the title in a small-caps heading when provided.
	 *
	 * @param string $title  Optional card heading.
	 * @param string $body   HTML content to display inside the card.
	 * @param bool   $dashed Whether to use a dashed accent-colored border.
	 * @param string $align  Horizontal alignment for the card content.
	 * @return string Rendered HTML table for the WooCommerce card.
	 */
	private static function woo_card( $title, $body, $dashed = false, $align = 'left' ) {
		$border = $dashed ? '2px dashed ' . self::$accent : '1px solid #E5E7EB';
		$head   = '' !== $title
			? '<tr><td align="' . $align . '" style="padding:16px 20px 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:' . self::$accent . ';">' . self::e( $title ) . '</td></tr>'
			: '';
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:' . $border . ';border-radius:12px;border-collapse:separate;background:#FFFFFF;">' . $head . '<tr><td align="' . $align . '" style="padding:' . ( '' !== $title ? '10px' : '18px' ) . ' 20px 18px;">' . $body . '</td></tr></table>';
	}

	/**
	 * Label / value rows. Rows whose value is empty after merge-tag
	 * resolution are dropped, so "Discount" or "Card ending" simply
	 * disappear when there is nothing to show.
	 *
	 * @param array $rows Each: array( label, html value, bold? ).
	 */
	private static function kv_table( $rows ) {
		$out = '';
		foreach ( $rows as $row ) {
			if ( '' === trim( html_entity_decode( wp_strip_all_tags( (string) $row[1] ) ) ) ) {
				continue;
			}
			$bold = ! empty( $row[2] ) ? 'font-weight:700;' : '';
			$out .= '<tr><td valign="top" style="padding:6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#6B7280;">' . self::e( $row[0] ) . '</td><td valign="top" align="right" style="padding:6px 0 6px 16px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.5;color:#111827;text-align:right;' . $bold . '">' . $row[1] . '</td></tr>';
		}
		return '' === $out ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $out . '</table>';
	}

	/**
	 * Renders a styled call-to-action button as an HTML table.
	 *
	 * Uses the configured accent color for the button background and
	 * applies email-compatible inline styles for consistent rendering.
	 *
	 * @param string $href  Escaped URL to open when the button is clicked.
	 * @param string $label Text or HTML content displayed inside the button.
	 * @return string Rendered HTML table containing the call-to-action button.
	 */
	private static function link_button( $href, $label ) {
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;margin-top:12px;"><tr><td bgcolor="' . self::$accent . '" style="background:' . self::$accent . ';border-radius:8px;"><a href="' . $href . '" target="_blank" style="display:inline-block;padding:10px 18px;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:700;color:#FFFFFF;text-decoration:none;">' . $label . '</a></td></tr></table>';
	}

	/**
	 * Styled line-items table for {{order.items_html}} — thumbnail, name,
	 * options, quantity and line total. Public because the WooCommerce
	 * context builder and the sample-data generator both produce it.
	 *
	 * @param array $items Each: name, meta, qty, total, image, url.
	 */
	public static function items_table_html( $items ) {
		if ( empty( $items ) || ! is_array( $items ) ) {
			return '';
		}
		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';
		$i    = 0;
		foreach ( $items as $it ) {
			$border = $i > 0 ? 'border-top:1px solid #EEF0F3;' : '';
			$img    = ! empty( $it['image'] )
				? '<img src="' . esc_url( $it['image'] ) . '" width="52" height="52" alt="" style="display:block;width:52px;height:52px;border-radius:8px;object-fit:cover;">'
				: '';
			$name   = self::e( self::p( $it, 'name', '' ) );
			if ( ! empty( $it['url'] ) ) {
				$name = '<a href="' . esc_url( $it['url'] ) . '" style="color:#111827;text-decoration:none;">' . $name . '</a>';
			}
			$sub = array();
			if ( ! empty( $it['meta'] ) ) {
				$sub[] = self::e( $it['meta'] );
			}
			$sub[] = self::e( __( 'Qty', 'easy-email-builder-lite' ) ) . ': ' . intval( self::p( $it, 'qty', 1 ) );
			$html .= '<tr>'
				. '<td width="66" valign="top" style="padding:12px 14px 12px 0;' . $border . '">' . $img . '</td>'
				. '<td valign="top" style="padding:12px 0;' . $border . 'font-family:Arial,Helvetica,sans-serif;"><div style="font-size:14px;font-weight:700;line-height:1.4;color:#111827;">' . $name . '</div><div style="font-size:12px;line-height:1.5;color:#6B7280;margin-top:2px;">' . implode( ' &middot; ', $sub ) . '</div></td>'
				. '<td valign="top" align="right" style="padding:12px 0 12px 14px;' . $border . 'font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#111827;white-space:nowrap;">' . self::e( self::p( $it, 'total', '' ) ) . '</td>'
				. '</tr>';
			++$i;
		}
		return $html . '</table>';
	}

	/**
	 * Renders WooCommerce block content with an optional custom accent color.
	 *
	 * Temporarily applies the configured accent color when it is a valid
	 * six-digit hexadecimal color, delegates rendering to the inner WooCommerce
	 * renderer, and restores the original accent color afterward.
	 *
	 * @param array<string, mixed> $p       WooCommerce block properties.
	 * @param array<string, mixed> $context Merge-tag context for dynamic values.
	 * @return string Rendered WooCommerce block HTML.
	 */
	private static function woo_html( $p, $context ) {
		$previous = self::$accent;
		$custom   = trim( (string) self::p( $p, 'accent', '' ) );
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $custom ) ) {
			self::$accent = $custom;
		}
		$html         = self::woo_html_inner( $p, $context );
		self::$accent = $previous;
		return $html;
	}

	/**
	 * Renders WooCommerce content according to the configured block subtype.
	 *
	 * Prepares helpers for resolving dynamic values, rendering rich text,
	 * retrieving block properties, and checking whether content is empty.
	 * Generates email-compatible HTML for supported WooCommerce content,
	 * including products, orders, customer details, coupons, shipping,
	 * payments, subscriptions, and store contact information.
	 *
	 * @param array<string, mixed> $p       WooCommerce block properties, including its subtype.
	 * @param array<string, mixed> $context Merge-tag context containing dynamic WooCommerce data.
	 * @return string Rendered WooCommerce HTML, or an empty string when the content is unavailable or unsupported.
	 */
	private static function woo_html_inner( $p, $context ) {
		$t      = function ( $s ) use ( $context ) {
			return self::t( $s, $context );
		};
		$r      = function ( $s ) use ( $context ) {
			return self::rich( $s, $context );
		};
		$g      = function ( $key, $fallback = '' ) use ( $p ) {
			return self::p( $p, $key, $fallback );
		};
		$accent = self::$accent;
		$blank  = function ( $html ) {
			return '' === trim( html_entity_decode( wp_strip_all_tags( (string) $html ) ) );
		};

		switch ( self::p( $p, 'subtype', '' ) ) {
			case 'product':
				$name = $r( $g( 'name' ) );
				if ( $blank( $name ) ) {
					return '';
				}
				$image = trim( (string) $g( 'image' ) );
				if ( '' === $image || self::is_placeholder( $image ) ) {
					$image = '{{product.image}}';
				}
				$image_url = self::image_url( $image, $context );
				$link      = trim( (string) $g( 'link' ) );
				$link_url  = self::u( '' !== $link ? $link : '{{product.url}}', $context );
				$btn_text  = $r( $g( 'buttonText', __( 'View product', 'easy-email-builder-lite' ) ) );
				$desc      = $r( $g( 'description' ) );
				$price     = $r( $g( 'price' ) );

				$img_cell = $image_url
					? '<td width="136" valign="middle" style="padding:16px 0 16px 16px;"><img src="' . $image_url . '" width="120" alt="' . self::attr_text( $g( 'name' ), $context ) . '" style="display:block;width:120px;max-width:100%;height:auto;border-radius:10px;"></td>'
					: '';
				$details  = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:17px;font-weight:700;line-height:1.3;color:#111827;">' . $name . '</div>';
				if ( ! $blank( $price ) ) {
					$details .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:700;color:' . $accent . ';margin:6px 0 0;">' . $price . '</div>';
				}
				if ( ! $blank( $desc ) ) {
					$details .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.55;color:#6B7280;margin-top:8px;">' . $desc . '</div>';
				}
				if ( ! $blank( $btn_text ) && $link_url ) {
					$details .= self::link_button( $link_url, $btn_text );
				}
				return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E5E7EB;border-radius:12px;border-collapse:separate;background:#FFFFFF;"><tr>' . $img_cell . '<td valign="middle" style="padding:16px 20px;">' . $details . '</td></tr></table>';

			case 'order':
				$title = self::woo_title( $p, __( 'Order summary', 'easy-email-builder-lite' ) );
				$body  = self::kv_table(
					array(
						array( __( 'Order number', 'easy-email-builder-lite' ), $r( $g( 'number' ) ), true ),
						array( __( 'Date', 'easy-email-builder-lite' ), $r( $g( 'date' ) ) ),
					)
				);
				if ( '' === $body ) {
					return '';
				}
				$items_raw = trim( (string) $g( 'items' ) );
				if ( '' !== $items_raw ) {
					if ( preg_match( '/^\{\{\s*order\.items_(table|html)\s*\}\}$/i', $items_raw ) && ! empty( $context['order']['items_html'] ) ) {
						$body .= '<div style="height:8px;line-height:8px;font-size:0;">&nbsp;</div><div style="border-top:1px solid #E5E7EB;">' . $context['order']['items_html'] . '</div>';
					} else {
						$body .= self::kv_table( array( array( __( 'Items', 'easy-email-builder-lite' ), $r( $items_raw ) ) ) );
					}
				}
				$body .= self::kv_table(
					array(
						array( __( 'Subtotal', 'easy-email-builder-lite' ), $r( $g( 'subtotal' ) ) ),
						array( __( 'Shipping', 'easy-email-builder-lite' ), $r( $g( 'shipping' ) ) ),
						array( __( 'Discount', 'easy-email-builder-lite' ), $r( $g( 'discount' ) ) ),
						array( __( 'Tax', 'easy-email-builder-lite' ), $r( $g( 'tax' ) ) ),
					)
				);
				$total = $r( $g( 'total' ) );
				if ( ! $blank( $total ) ) {
					$body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #E5E7EB;margin-top:8px;"><tr><td style="padding:12px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;color:#111827;">' . self::e( __( 'Total', 'easy-email-builder-lite' ) ) . '</td><td align="right" style="padding:12px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:800;color:' . $accent . ';text-align:right;">' . $total . '</td></tr></table>';
				}
				return self::woo_card( $title, $body );

			case 'customer':
				$title = self::woo_title( $p, __( 'Customer details', 'easy-email-builder-lite' ) );
				$name  = $r( $g( 'name' ) );
				$lines = '';
				if ( ! $blank( $name ) ) {
					$lines .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;color:#111827;">' . $name . '</div>';
				}
				$email = trim( EEBLite_Sanitizer::plain_text( wp_strip_all_tags( $t( $g( 'email' ) ) ) ) );
				if ( '' !== $email ) {
					$lines .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6;color:#6B7280;"><a href="mailto:' . esc_attr( $email ) . '" style="color:#6B7280;text-decoration:none;">' . self::e( $email ) . '</a></div>';
				}
				foreach ( array( 'phone', 'address' ) as $key ) {
					$val = $r( $g( $key ) );
					if ( ! $blank( $val ) ) {
						$lines .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6;color:' . ( 'address' === $key ? '#374151' : '#6B7280' ) . ';' . ( 'address' === $key ? 'margin-top:6px;' : '' ) . '">' . $val . '</div>';
					}
				}
				if ( '' === $lines ) {
					return '';
				}
				$plain   = trim( html_entity_decode( wp_strip_all_tags( $name ) ) );
				$initial = '' !== $plain ? ( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $plain, 0, 1 ) ) : strtoupper( substr( $plain, 0, 1 ) ) ) : '';
				$avatar  = '' !== $initial
					? '<td width="56" valign="top" style="padding-right:14px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" valign="middle" width="42" height="42" bgcolor="' . self::tint( $accent ) . '" style="width:42px;height:42px;border-radius:21px;background:' . self::tint( $accent ) . ';font-family:Arial,Helvetica,sans-serif;font-size:17px;font-weight:700;color:' . $accent . ';">' . self::e( $initial ) . '</td></tr></table></td>'
					: '';
				return self::woo_card( $title, '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $avatar . '<td valign="top">' . $lines . '</td></tr></table>' );

			case 'coupon':
				$code = $r( $g( 'code' ) );
				if ( $blank( $code ) ) {
					return '';
				}
				$title  = self::woo_title( $p, '' );
				$body   = '';
				$amount = $r( $g( 'amount' ) );
				if ( ! $blank( $amount ) ) {
					$body .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:24px;font-weight:800;line-height:1.2;color:#111827;margin-bottom:14px;">' . $amount . '</div>';
				}
				$body .= '<table role="presentation" align="center" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;border-collapse:separate;"><tr><td align="center" bgcolor="' . self::tint( $accent ) . '" style="background:' . self::tint( $accent ) . ';border:2px dashed ' . $accent . ';border-radius:10px;padding:12px 26px;font-family:\'Courier New\',Courier,monospace;font-size:22px;font-weight:700;letter-spacing:3px;color:' . $accent . ';">' . $code . '</td></tr></table>';
				$note  = $r( $g( 'note' ) );
				if ( ! $blank( $note ) ) {
					$body .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.5;color:#374151;margin-top:14px;">' . $note . '</div>';
				}
				$expiry = $r( $g( 'expiry' ) );
				if ( ! $blank( $expiry ) ) {
					$body .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#9CA3AF;margin-top:6px;">' . $expiry . '</div>';
				}
				return self::woo_card( $title, $body, false, 'center' );

			case 'shipping':
				$title    = self::woo_title( $p, __( 'Shipping', 'easy-email-builder-lite' ) );
				$tracking = trim( (string) $t( $g( 'tracking' ) ) );
				$track    = '';
				if ( preg_match( '#^https?://#i', $tracking ) ) {
					$track = '<a href="' . self::u( $g( 'tracking' ), $context ) . '" target="_blank" style="color:' . $accent . ';font-weight:700;text-decoration:none;">' . self::e( __( 'Track your package', 'easy-email-builder-lite' ) ) . ' &rarr;</a>';
				} elseif ( '' !== $tracking ) {
					$track = self::e( $tracking );
				}
				$body = self::kv_table(
					array(
						array( __( 'Method', 'easy-email-builder-lite' ), $r( $g( 'method' ) ) ),
						array( __( 'Address', 'easy-email-builder-lite' ), $r( $g( 'address' ) ) ),
						array( __( 'Tracking', 'easy-email-builder-lite' ), $track ),
					)
				);
				return '' === $body ? '' : self::woo_card( $title, $body );

			case 'payment':
				$title = self::woo_title( $p, __( 'Payment', 'easy-email-builder-lite' ) );
				$last4 = trim( (string) $t( $g( 'last4' ) ) );
				$body  = self::kv_table(
					array(
						array( __( 'Method', 'easy-email-builder-lite' ), $r( $g( 'method' ) ) ),
						array( __( 'Card ending', 'easy-email-builder-lite' ), '' !== $last4 ? '&bull;&bull;&bull;&bull; ' . self::e( $last4 ) : '' ),
					)
				);
				return '' === $body ? '' : self::woo_card( $title, $body );

			case 'store_address':
				$title = self::woo_title( $p, __( 'Contact us', 'easy-email-builder-lite' ) );
				$lines = '';
				$name  = $r( $g( 'name' ) );
				if ( ! $blank( $name ) ) {
					$lines .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;color:#111827;">' . $name . '</div>';
				}
				$addr = $r( $g( 'address' ) );
				if ( ! $blank( $addr ) ) {
					$lines .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6;color:#374151;margin-top:4px;">' . $addr . '</div>';
				}
				$contact = array();
				$phone   = $r( $g( 'phone' ) );
				if ( ! $blank( $phone ) ) {
					$contact[] = $phone;
				}
				$email = trim( EEBLite_Sanitizer::plain_text( wp_strip_all_tags( $t( $g( 'email' ) ) ) ) );
				if ( '' !== $email ) {
					$contact[] = '<a href="mailto:' . esc_attr( $email ) . '" style="color:#6B7280;text-decoration:none;">' . self::e( $email ) . '</a>';
				}
				if ( $contact ) {
					$lines .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:12.5px;line-height:1.6;color:#6B7280;margin-top:8px;">' . implode( ' &middot; ', $contact ) . '</div>';
				}
				return '' === $lines ? '' : self::woo_card( $title, $lines );

			default:
				return '';
		}
	}
}
