<?php
/**
 * Inline SVG icons for the settings screen.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'eeblite_render_icon' ) ) :

	/**
	 * Icon path data keyed by icon slug, drawn on a 24x24 grid.
	 *
	 * Stroke-based, matching the icons already inlined in
	 * templates/builder-page.php, so the plugin ships no icon font and makes
	 * no CDN request from wp-admin. Deliberately minimal paths — anything more
	 * detailed turns to mush at the 24px this screen renders them at.
	 *
	 * @return array<string, string[]>
	 */
	function eeblite_icon_paths() {
		return array(
			'user-plus'    => array(
				'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>',
				'<circle cx="9" cy="7" r="4"></circle>',
				'<line x1="19" y1="8" x2="19" y2="14"></line>',
				'<line x1="22" y1="11" x2="16" y2="11"></line>',
			),
			'key'          => array(
				'<circle cx="7.5" cy="15.5" r="4.5"></circle>',
				'<path d="M10.7 12.3 21 2"></path>',
				'<path d="M17 6l2.5 2.5"></path>',
				'<path d="M14.5 8.5 17 11"></path>',
			),
			'shield-check' => array(
				'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
				'<polyline points="9 12 11 14 15 10"></polyline>',
			),
			'cart'         => array(
				'<circle cx="9" cy="20" r="1.5"></circle>',
				'<circle cx="18" cy="20" r="1.5"></circle>',
				'<path d="M2 3h2.5l2.2 11.2a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 2-1.6L22 7H5.5"></path>',
			),
			'mail'         => array(
				'<rect x="2" y="4" width="20" height="16" rx="2"></rect>',
				'<path d="m22 7-10 6L2 7"></path>',
			),
			'chevron-down' => array(
				'<polyline points="6 9 12 15 18 9"></polyline>',
			),
		);
	}

	/**
	 * Echo an icon as inline SVG.
	 *
	 * Presentation only, so this echoes rather than returns. The path data is
	 * a literal in this file and the other arguments are escaped, so the
	 * assembled string is safe by construction.
	 *
	 * @param string $name Icon slug. An unknown slug renders nothing, so a
	 *                     missing entry degrades to no icon rather than broken
	 *                     markup.
	 * @param int    $size Rendered width/height in pixels.
	 * @return void
	 */
	function eeblite_render_icon( $name, $size = 24 ) {
		$paths = eeblite_icon_paths();

		if ( empty( $paths[ $name ] ) ) {
			return;
		}

		$eeblite_svg_allowed = array(
			'path'     => array(
				'd'            => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
				'transform'    => true,
			),
			'circle'   => array(
				'cx'     => true,
				'cy'     => true,
				'r'      => true,
				'fill'   => true,
				'stroke' => true,
			),
			'ellipse'  => array(
				'cx'   => true,
				'cy'   => true,
				'rx'   => true,
				'ry'   => true,
				'fill' => true,
			),
			'line'     => array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'polyline' => array(
				'points' => true,
				'fill'   => true,
			),
			'polygon'  => array(
				'points' => true,
				'fill'   => true,
			),
			'rect'     => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
				'fill'   => true,
			),
			'g'        => array(
				'fill'      => true,
				'stroke'    => true,
				'transform' => true,
			),
		);

		printf(
			'<svg class="eb-icon eb-icon--%1$s" width="%2$d" height="%2$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%3$s</svg>',
			esc_attr( $name ),
			absint( $size ),
			wp_kses( implode( '', $paths[ $name ] ), $eeblite_svg_allowed )
		);
	}

endif;
