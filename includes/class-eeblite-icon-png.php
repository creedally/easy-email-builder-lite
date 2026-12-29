<?php
/**
 * Draws Lucide-style SVG icons to small PNG files with PHP GD.
 *
 * Gmail and Outlook do not show inline SVG, so icon-list icons are sent as
 * PNG images. No Imagick or SVG renderer is needed: the SVG shapes are parsed
 * and stroked directly with GD, then saved once to uploads and reused.
 *
 * @package EasyEmailBuilder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws icon shapes with GD and caches them as PNG files in uploads.
 */
class EEBLite_Icon_PNG {

	const SIZE  = 48;  // Final PNG size in px (shown at 16px for sharpness).
	const SCALE = 4;   // Supersampling factor for smooth edges.

	/**
	 * Returns the URL of a PNG for the icon, making the file when missing.
	 *
	 * @param string $inner SVG inner markup (shapes) on a 24x24 grid.
	 * @param string $name  Icon name (used in the file name).
	 * @param string $hex   Six-digit hex colour without '#'.
	 * @return string URL, or empty string when it cannot be made.
	 */
	public static function url( $inner, $name, $hex ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagepng' ) ) {
			return '';
		}
		$slug = preg_replace( '/[^a-z0-9_-]/i', '', (string) $name );
		$hex  = strtolower( (string) $hex );
		if ( '' === $slug || ! preg_match( '/^[0-9a-f]{6}$/', $hex ) ) {
			return '';
		}
		$up = wp_upload_dir();
		if ( ! empty( $up['error'] ) ) {
			return '';
		}
		$file = $slug . '-' . $hex . '-' . self::SIZE . '.png';
		$dir  = trailingslashit( $up['basedir'] ) . 'easy-email-builder-lite/icons/';
		$url  = trailingslashit( $up['baseurl'] ) . 'easy-email-builder-lite/icons/' . $file;
		if ( file_exists( $dir . $file ) && filesize( $dir . $file ) > 0 ) {
			return $url;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! self::render_file( (string) $inner, $hex, $dir . $file ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Draws the icon and writes the PNG.
	 *
	 * @param string $inner SVG inner markup.
	 * @param string $hex   Colour hex without '#'.
	 * @param string $path  Output file path.
	 * @return bool True when the file was written.
	 */
	public static function render_file( $inner, $hex, $path ) {
		$paths = self::shapes_to_polylines( $inner );
		if ( empty( $paths ) ) {
			return false;
		}
		$big_px = self::SIZE * self::SCALE;
		$k      = $big_px / 24;       // SVG unit -> big pixel.
		$w      = 2 * $k;             // Lucide stroke width = 2 units.

		$big   = imagecreatetruecolor( $big_px, $big_px );
		$black = imagecolorallocate( $big, 0, 0, 0 );
		$white = imagecolorallocate( $big, 255, 255, 255 );
		imagefilledrectangle( $big, 0, 0, $big_px, $big_px, $black );

		foreach ( $paths as $poly ) {
			$pts = $poly['pts'];
			$n   = count( $pts );
			if ( 0 === $n ) {
				continue;
			}
			$last = $poly['closed'] ? $n : $n - 1;
			if ( 1 === $n ) {
				self::dot( $big, $pts[0][0] * $k, $pts[0][1] * $k, $w, $white );
				continue;
			}
			for ( $i = 0; $i < $last; $i++ ) {
				$a = $pts[ $i ];
				$b = $pts[ ( $i + 1 ) % $n ];
				self::segment( $big, $a[0] * $k, $a[1] * $k, $b[0] * $k, $b[1] * $k, $w, $white );
			}
		}

		$small = imagecreatetruecolor( self::SIZE, self::SIZE );
		imagecopyresampled( $small, $big, 0, 0, 0, 0, self::SIZE, self::SIZE, $big_px, $big_px );
		imagedestroy( $big );

		$out = imagecreatetruecolor( self::SIZE, self::SIZE );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		for ( $y = 0; $y < self::SIZE; $y++ ) {
			for ( $x = 0; $x < self::SIZE; $x++ ) {
				$lum = imagecolorat( $small, $x, $y ) & 0xFF;             // 0..255 coverage.
				$a   = 127 - (int) round( $lum * 127 / 255 );             // GD alpha: 0 opaque.
				imagesetpixel( $out, $x, $y, imagecolorallocatealpha( $out, $r, $g, $b, $a ) );
			}
		}
		imagedestroy( $small );
		$ok = imagepng( $out, $path );
		imagedestroy( $out );
		return $ok && file_exists( $path ) && filesize( $path ) > 0;
	}

	/**
	 * Draws a filled dot: a stroke end or joint.
	 *
	 * @param GdImage|resource $im Canvas.
	 * @param float            $x  Centre X.
	 * @param float            $y  Centre Y.
	 * @param float            $w  Diameter.
	 * @param int              $c  Colour index.
	 * @return void
	 */
	private static function dot( $im, $x, $y, $w, $c ) {
		imagefilledellipse( $im, (int) round( $x ), (int) round( $y ), (int) round( $w ), (int) round( $w ), $c );
	}

	/**
	 * Draws one straight stroke as a filled polygon.
	 *
	 * @param GdImage|resource $im Canvas.
	 * @param float            $x1 Start X.
	 * @param float            $y1 Start Y.
	 * @param float            $x2 End X.
	 * @param float            $y2 End Y.
	 * @param float            $w  Stroke width.
	 * @param int              $c  Colour index.
	 * @return void
	 */
	private static function segment( $im, $x1, $y1, $x2, $y2, $w, $c ) {
		$dx  = $x2 - $x1;
		$dy  = $y2 - $y1;
		$len = sqrt( $dx * $dx + $dy * $dy );
		if ( $len > 0.01 ) {
			$h   = $w / 2;
			$nx  = -$dy / $len * $h;
			$ny  = $dx / $len * $h;
			$pts = array(
				(int) round( $x1 + $nx ),
				(int) round( $y1 + $ny ),
				(int) round( $x2 + $nx ),
				(int) round( $y2 + $ny ),
				(int) round( $x2 - $nx ),
				(int) round( $y2 - $ny ),
				(int) round( $x1 - $nx ),
				(int) round( $y1 - $ny ),
			);
			if ( PHP_VERSION_ID >= 80100 ) {
				imagefilledpolygon( $im, $pts, $c );
			} else {
				imagefilledpolygon( $im, $pts, 4, $c ); // phpcs:ignore PHPCompatibility.FunctionUse.ArgumentFunctionsReportCurrentValue
			}
		}
		self::dot( $im, $x1, $y1, $w, $c );
		self::dot( $im, $x2, $y2, $w, $c );
	}

	/**
	 * Turns SVG shape tags into polylines on the 24x24 grid.
	 *
	 * @param string $inner SVG inner markup.
	 * @return array<int, array{pts: array<int, array{0: float, 1: float}>, closed: bool}>
	 */
	private static function shapes_to_polylines( $inner ) {
		$out = array();
		if ( ! preg_match_all( '/<(path|circle|ellipse|rect|line|polyline|polygon)\b([^>]*?)\/?>/i', $inner, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $tag ) {
			$attr = array();
			if ( preg_match_all( '/([a-zA-Z_:][\w:.-]*)\s*=\s*"([^"]*)"/', $tag[2], $am, PREG_SET_ORDER ) ) {
				foreach ( $am as $a ) {
					$attr[ strtolower( $a[1] ) ] = $a[2];
				}
			}
			$f = function ( $key, $def = 0.0 ) use ( $attr ) {
				return isset( $attr[ $key ] ) ? (float) $attr[ $key ] : $def;
			};
			switch ( strtolower( $tag[1] ) ) {
				case 'path':
					foreach ( self::parse_path( isset( $attr['d'] ) ? $attr['d'] : '' ) as $sub ) {
						$out[] = $sub;
					}
					break;
				case 'circle':
					$out[] = self::ellipse( $f( 'cx' ), $f( 'cy' ), $f( 'r' ), $f( 'r' ) );
					break;
				case 'ellipse':
					$out[] = self::ellipse( $f( 'cx' ), $f( 'cy' ), $f( 'rx' ), $f( 'ry' ) );
					break;
				case 'line':
					$out[] = array(
						'pts'    => array( array( $f( 'x1' ), $f( 'y1' ) ), array( $f( 'x2' ), $f( 'y2' ) ) ),
						'closed' => false,
					);
					break;
				case 'polyline':
				case 'polygon':
					$nums = array();
					if ( preg_match_all( '/-?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', isset( $attr['points'] ) ? $attr['points'] : '', $nm ) ) {
						$nums = array_map( 'floatval', $nm[0] );
					}
					$pts  = array();
					$last = count( $nums ) - 1;
					for ( $i = 0; $i < $last; $i += 2 ) {
						$pts[] = array( $nums[ $i ], $nums[ $i + 1 ] );
					}
					$out[] = array(
						'pts'    => $pts,
						'closed' => 'polygon' === strtolower( $tag[1] ),
					);
					break;
				case 'rect':
					$x  = $f( 'x' );
					$y  = $f( 'y' );
					$rw = $f( 'width' );
					$rh = $f( 'height' );
					$rx = isset( $attr['rx'] ) ? $f( 'rx' ) : $f( 'ry' );
					$ry = isset( $attr['ry'] ) ? $f( 'ry' ) : $rx;
					$rx = min( $rx, $rw / 2 );
					$ry = min( $ry, $rh / 2 );
					if ( $rx <= 0 || $ry <= 0 ) {
						$out[] = array(
							'pts'    => array( array( $x, $y ), array( $x + $rw, $y ), array( $x + $rw, $y + $rh ), array( $x, $y + $rh ) ),
							'closed' => true,
						);
					} else {
						$pts = array();
						$cs  = array(
							array( $x + $rw - $rx, $y + $ry, -90 ),
							array( $x + $rw - $rx, $y + $rh - $ry, 0 ),
							array( $x + $rx, $y + $rh - $ry, 90 ),
							array( $x + $rx, $y + $ry, 180 ),
						);
						foreach ( $cs as $c ) {
							for ( $d = 0; $d <= 90; $d += 7.5 ) {
								$t     = deg2rad( $c[2] + $d );
								$pts[] = array( $c[0] + $rx * cos( $t ), $c[1] + $ry * sin( $t ) );
							}
						}
						$out[] = array(
							'pts'    => $pts,
							'closed' => true,
						);
					}
					break;
			}
		}
		return $out;
	}

	/**
	 * Turns an ellipse into a list of points.
	 *
	 * @param float $cx Centre X.
	 * @param float $cy Centre Y.
	 * @param float $rx Horizontal radius.
	 * @param float $ry Vertical radius.
	 * @return array<int, array{0: float, 1: float}>
	 */
	private static function ellipse( $cx, $cy, $rx, $ry ) {
		$pts = array();
		for ( $i = 0; $i < 72; $i++ ) {
			$t     = 2 * M_PI * $i / 72;
			$pts[] = array( $cx + $rx * cos( $t ), $cy + $ry * sin( $t ) );
		}
		return array(
			'pts'    => $pts,
			'closed' => true,
		);
	}

	/**
	 * Parses an SVG path "d" string into flattened polylines.
	 *
	 * @param string $d Path data.
	 * @return array<int, array{pts: array, closed: bool}>
	 */
	private static function parse_path( $d ) {
		$len  = strlen( $d );
		$i    = 0;
		$subs = array();
		$cur  = null;
		$x    = 0.0;
		$y    = 0.0;
		$sx   = 0.0;
		$sy   = 0.0;
		$cmd  = '';
		$pcx  = 0.0; // Previous control point (S/T).
		$pcy  = 0.0;
		$prev = '';

		$skip = function () use ( &$i, $len, $d ) {
			while ( $i < $len && ( ctype_space( $d[ $i ] ) || ',' === $d[ $i ] ) ) {
				++$i;
			}
		};
		$num  = function () use ( &$i, $len, $d, $skip ) {
			$skip();
			if ( ! preg_match( '/\G[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/', $d, $mm, 0, $i ) ) {
				return null;
			}
			$i += strlen( $mm[0] );
			return (float) $mm[0];
		};
		$flag = function () use ( &$i, $len, $d, $skip ) {
			$skip();
			if ( $i < $len && ( '0' === $d[ $i ] || '1' === $d[ $i ] ) ) {
				return (int) $d[ $i++ ];
			}
			return null;
		};

		while ( true ) {
			$skip();
			if ( $i >= $len ) {
				break;
			}
			if ( ctype_alpha( $d[ $i ] ) ) {
				$cmd = $d[ $i++ ];
			} elseif ( '' === $cmd ) {
				break;
			} elseif ( 'M' === $cmd ) {
				$cmd = 'L';
			} elseif ( 'm' === $cmd ) {
				$cmd = 'l';
			}
			$rel = ( strtolower( $cmd ) === $cmd );
			$up  = strtoupper( $cmd );

			if ( 'Z' === $up ) {
				if ( $cur ) {
					$cur['closed'] = true;
					$subs[]        = $cur;
				}
				$cur  = null;
				$x    = $sx;
				$y    = $sy;
				$prev = 'Z';
				continue;
			}

			$ok = true;
			switch ( $up ) {
				case 'M':
					$nx = $num();
					$ny = $num();
					if ( null === $ny ) {
						$ok = false;
						break; }
					if ( $cur ) {
						$subs[] = $cur; }
					$x   = $rel ? $x + $nx : $nx;
					$y   = $rel ? $y + $ny : $ny;
					$sx  = $x;
					$sy  = $y;
					$cur = array(
						'pts'    => array( array( $x, $y ) ),
						'closed' => false,
					);
					break;
				case 'L':
				case 'H':
				case 'V':
					if ( 'H' === $up ) {
						$nx = $num();
						if ( null === $nx ) {
							$ok = false;
							break; }
						$nx = $rel ? $x + $nx : $nx;
						$ny = $y;
					} elseif ( 'V' === $up ) {
						$ny = $num();
						if ( null === $ny ) {
							$ok = false;
							break; }
						$ny = $rel ? $y + $ny : $ny;
						$nx = $x;
					} else {
						$nx = $num();
						$ny = $num();
						if ( null === $ny ) {
							$ok = false;
							break; }
						$nx = $rel ? $x + $nx : $nx;
						$ny = $rel ? $y + $ny : $ny;
					}
					if ( ! $cur ) {
						$cur = array(
							'pts'    => array( array( $x, $y ) ),
							'closed' => false,
						); }
					$cur['pts'][] = array( $nx, $ny );
					$x            = $nx;
					$y            = $ny;
					break;
				case 'C':
				case 'S':
					if ( 'C' === $up ) {
						$x1 = $num();
						$y1 = $num();
					}
					$x2 = $num();
					$y2 = $num();
					$ex = $num();
					$ey = $num();
					if ( null === $ey ) {
						$ok = false;
						break; }
					if ( 'C' === $up ) {
						if ( $rel ) {
							$x1 += $x;
							$y1 += $y; }
					} else {
						$x1 = ( 'C' === $prev || 'S' === $prev ) ? 2 * $x - $pcx : $x;
						$y1 = ( 'C' === $prev || 'S' === $prev ) ? 2 * $y - $pcy : $y;
					}
					if ( $rel ) {
						$x2 += $x;
						$y2 += $y;
						$ex += $x;
						$ey += $y; }
					if ( ! $cur ) {
						$cur = array(
							'pts'    => array( array( $x, $y ) ),
							'closed' => false,
						); }
					for ( $s = 1; $s <= 16; $s++ ) {
						$t            = $s / 16;
						$u            = 1 - $t;
						$cur['pts'][] = array(
							$u * $u * $u * $x + 3 * $u * $u * $t * $x1 + 3 * $u * $t * $t * $x2 + $t * $t * $t * $ex,
							$u * $u * $u * $y + 3 * $u * $u * $t * $y1 + 3 * $u * $t * $t * $y2 + $t * $t * $t * $ey,
						);
					}
					$pcx = $x2;
					$pcy = $y2;
					$x   = $ex;
					$y   = $ey;
					break;
				case 'Q':
				case 'T':
					if ( 'Q' === $up ) {
						$x1 = $num();
						$y1 = $num();
					}
					$ex = $num();
					$ey = $num();
					if ( null === $ey ) {
						$ok = false;
						break; }
					if ( 'Q' === $up ) {
						if ( $rel ) {
							$x1 += $x;
							$y1 += $y; }
					} else {
						$x1 = ( 'Q' === $prev || 'T' === $prev ) ? 2 * $x - $pcx : $x;
						$y1 = ( 'Q' === $prev || 'T' === $prev ) ? 2 * $y - $pcy : $y;
					}
					if ( $rel ) {
						$ex += $x;
						$ey += $y; }
					if ( ! $cur ) {
						$cur = array(
							'pts'    => array( array( $x, $y ) ),
							'closed' => false,
						); }
					for ( $s = 1; $s <= 12; $s++ ) {
						$t            = $s / 12;
						$u            = 1 - $t;
						$cur['pts'][] = array(
							$u * $u * $x + 2 * $u * $t * $x1 + $t * $t * $ex,
							$u * $u * $y + 2 * $u * $t * $y1 + $t * $t * $ey,
						);
					}
					$pcx = $x1;
					$pcy = $y1;
					$x   = $ex;
					$y   = $ey;
					break;
				case 'A':
					$rx  = $num();
					$ry  = $num();
					$rot = $num();
					$fa  = $flag();
					$fs  = $flag();
					$ex  = $num();
					$ey  = $num();
					if ( null === $ey || null === $fs ) {
						$ok = false;
						break; }
					if ( $rel ) {
						$ex += $x;
						$ey += $y; }
					if ( ! $cur ) {
						$cur = array(
							'pts'    => array( array( $x, $y ) ),
							'closed' => false,
						); }
					foreach ( self::arc_points( $x, $y, $rx, $ry, $rot, $fa, $fs, $ex, $ey ) as $p ) {
						$cur['pts'][] = $p;
					}
					$x = $ex;
					$y = $ey;
					break;
				default:
					$ok = false;
			}
			if ( ! $ok ) {
				break;
			}
			$prev = $up;
		}
		if ( $cur ) {
			$subs[] = $cur;
		}
		return $subs;
	}

	/**
	 * Flattens an SVG elliptical arc (endpoint form) into points.
	 *
	 * @param float $x1  Start X.
	 * @param float $y1  Start Y.
	 * @param float $rx  Horizontal radius.
	 * @param float $ry  Vertical radius.
	 * @param float $rot Rotation in degrees.
	 * @param int   $fa  Large-arc flag.
	 * @param int   $fs  Sweep flag.
	 * @param float $x2  End X.
	 * @param float $y2  End Y.
	 * @return array<int, array{0: float, 1: float}>
	 */
	private static function arc_points( $x1, $y1, $rx, $ry, $rot, $fa, $fs, $x2, $y2 ) {
		if ( ( $x1 == $x2 && $y1 == $y2 ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			return array();
		}
		$rx = abs( $rx );
		$ry = abs( $ry );
		if ( $rx < 1e-9 || $ry < 1e-9 ) {
			return array( array( $x2, $y2 ) );
		}
		$phi = deg2rad( fmod( $rot, 360 ) );
		$cp  = cos( $phi );
		$sp  = sin( $phi );
		$dx  = ( $x1 - $x2 ) / 2;
		$dy  = ( $y1 - $y2 ) / 2;
		$x1p = $cp * $dx + $sp * $dy;
		$y1p = -$sp * $dx + $cp * $dy;
		$lam = ( $x1p * $x1p ) / ( $rx * $rx ) + ( $y1p * $y1p ) / ( $ry * $ry );
		if ( $lam > 1 ) {
			$sq  = sqrt( $lam );
			$rx *= $sq;
			$ry *= $sq;
		}
		$num  = $rx * $rx * $ry * $ry - $rx * $rx * $y1p * $y1p - $ry * $ry * $x1p * $x1p;
		$den  = $rx * $rx * $y1p * $y1p + $ry * $ry * $x1p * $x1p;
		$coef = ( $den > 0 ) ? sqrt( max( 0, $num / $den ) ) : 0;
		if ( $fa === $fs ) {
			$coef = -$coef;
		}
		$cxp = $coef * ( $rx * $y1p / $ry );
		$cyp = $coef * -( $ry * $x1p / $rx );
		$cx  = $cp * $cxp - $sp * $cyp + ( $x1 + $x2 ) / 2;
		$cy  = $sp * $cxp + $cp * $cyp + ( $y1 + $y2 ) / 2;
		$ang = function ( $ux, $uy, $vx, $vy ) {
			$dot = $ux * $vx + $uy * $vy;
			$l   = sqrt( ( $ux * $ux + $uy * $uy ) * ( $vx * $vx + $vy * $vy ) );
			$a   = acos( max( -1, min( 1, $dot / $l ) ) );
			return ( $ux * $vy - $uy * $vx < 0 ) ? -$a : $a;
		};
		$th1 = $ang( 1, 0, ( $x1p - $cxp ) / $rx, ( $y1p - $cyp ) / $ry );
		$dth = $ang( ( $x1p - $cxp ) / $rx, ( $y1p - $cyp ) / $ry, ( -$x1p - $cxp ) / $rx, ( -$y1p - $cyp ) / $ry );
		if ( ! $fs && $dth > 0 ) {
			$dth -= 2 * M_PI;
		} elseif ( $fs && $dth < 0 ) {
			$dth += 2 * M_PI;
		}
		$steps = max( 6, (int) ceil( abs( $dth ) / ( M_PI / 24 ) ) );
		$pts   = array();
		for ( $s = 1; $s <= $steps; $s++ ) {
			$t     = $th1 + $dth * $s / $steps;
			$pts[] = array(
				$cp * $rx * cos( $t ) - $sp * $ry * sin( $t ) + $cx,
				$sp * $rx * cos( $t ) + $cp * $ry * sin( $t ) + $cy,
			);
		}
		return $pts;
	}
}
