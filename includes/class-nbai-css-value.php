<?php
/**
 * CSS-like values of the IR read into what Beaver Builder stores: colors,
 * lengths, per-side dimensions, typography, border parts and animations.
 * Pure functions: they validate and convert, and never touch WordPress data.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Css_Value {

	/** A color for node CSS: hex with "#", a global color as its variable. */
	public static function css_color( $value ) {
		$c = self::color( $value );
		if ( 0 === strpos( $c, '@global:' ) ) {
			return 'var(--fl-global-' . FLBuilderGlobalStyles::label_to_key( substr( $c, 8 ) ) . ')';
		}
		return preg_match( '/^[0-9a-f]{6}$/', $c ) ? '#' . $c : $c;
	}

	/** BB's animation styles (includes/ui-field-animation.php). */
	const ANIMATIONS = array(
		'fade-in',
		'fade-left',
		'fade-right',
		'fade-up',
		'fade-down',
		'slide-in-left',
		'slide-in-right',
		'slide-in-up',
		'slide-in-down',
		'zoom-in',
		'zoom-left',
		'zoom-right',
		'zoom-up',
		'zoom-down',
		'bounce',
		'bounce-in',
		'bounce-left',
		'bounce-right',
		'bounce-up',
		'bounce-down',
		'rotate-in',
		'rotate-down-left',
		'rotate-down-right',
		'rotate-up-left',
		'rotate-up-right',
		'flip-vertical',
		'flip-horizontal',
		'fancy-flash',
		'fancy-pulse',
		'fancy-rubber-band',
		'fancy-shake',
		'fancy-swing',
		'fancy-tada',
		'fancy-wobble',
		'fancy-jello',
		'fancy-light-speed',
		'fancy-jack-box',
		'fancy-roll-in',
	);

	/**
	 * "fade-up", "fade-up 0.8s", "fade-up 0.8s 0.3s" (CSS order: name,
	 * duration, delay; s or ms) or { style, duration, delay } → BB's
	 * animation setting as the editor stores it: seconds, as strings
	 * (default duration 1, delay 0).
	 */
	public static function animation( $value ) {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/\s+/', trim( $value ) );
			$value = array( 'style' => $parts[0] );
			if ( isset( $parts[1] ) ) {
				$value['duration'] = $parts[1];
			}
			if ( isset( $parts[2] ) ) {
				$value['delay'] = $parts[2];
			}
			if ( count( $parts ) > 3 ) {
				throw new InvalidArgumentException( 'expected "<name> [duration] [delay]"' );
			}
		}
		if ( ! is_array( $value ) || empty( $value['style'] ) || array_diff( array_keys( $value ), array( 'style', 'duration', 'delay' ) ) ) {
			throw new InvalidArgumentException( 'a name ("fade-up 0.8s 0.3s") or { style, duration, delay }' );
		}
		if ( ! in_array( $value['style'], self::ANIMATIONS, true ) ) {
			throw new InvalidArgumentException( "unknown animation \"{$value['style']}\" (BB has: " . implode( ', ', self::ANIMATIONS ) . ')' );
		}
		$seconds = function ( $t ) {
			if ( ! preg_match( '/^([\d.]+)(ms|s)?$/', trim( (string) $t ), $m ) ) {
				throw new InvalidArgumentException( "not a time: {$t}" );
			}
			return (string) ( 'ms' === ( isset( $m[2] ) ? $m[2] : '' ) ? (float) $m[1] / 1000 : 0 + $m[1] );
		};
		return array(
			'style'    => $value['style'],
			'delay'    => isset( $value['delay'] ) ? $seconds( $value['delay'] ) : '0',
			'duration' => isset( $value['duration'] ) ? $seconds( $value['duration'] ) : '1',
		);
	}

	/**
	 * "#FFF", "#ffffff", "ffffff" → "ffffff"; rgba()/rgb()/var() unchanged.
	 */
	public static function color( $value ) {
		$value = trim( (string) $value );
		// A BB global color, linked by NBAI_Ir::link_global_colors().
		if ( 0 === strpos( $value, '@global:' ) ) {
			return $value;
		}
		if ( preg_match( '/^#?([0-9a-f]{3})$/i', $value, $m ) ) {
			return strtolower( $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] );
		}
		if ( preg_match( '/^#?([0-9a-f]{6})$/i', $value, $m ) ) {
			return strtolower( $m[1] );
		}
		// The whole value must be the function: numbers, %, deg, commas, "/" (no other CSS can ride along).
		if ( preg_match( '/^(rgba?|hsla?)\(\s*[-\d.%deg\s,\/]+\)$/i', $value ) || preg_match( '/^var\(\s*--[\w-]+\s*\)$/', $value ) ) {
			return preg_replace( array( '/\s*([,\/()])\s*/', '/\s+/' ), array( '$1', ' ' ), $value );
		}
		if ( 'transparent' === $value ) {
			return 'rgba(0,0,0,0)';
		}
		throw new InvalidArgumentException( "not a color: {$value}" );
	}

	/**
	 * A color function → the same color as hex ("#rrggbb", or "#rrggbbaa" when
	 * not opaque): rgb()/rgba()/hsl()/hsla(), comma or space syntax, numbers
	 * and % only. Null when it isn't one. WordPress's filter for inline styles
	 * (safecss_filter_attr()) drops color functions but keeps hex.
	 */
	public static function to_hex( string $value ): ?string {
		if ( ! preg_match( '/^\s*(rgba?|hsla?)\(\s*([-\d.%deg\s,\/]+)\)\s*$/i', $value, $m ) ) {
			return null;
		}
		$parts = preg_split( '/[\s,\/]+/', trim( $m[2] ) );
		if ( count( $parts ) < 3 || count( $parts ) > 4 ) {
			return null;
		}
		$num   = static function ( string $p, float $scale ): ?float {
			if ( ! preg_match( '/^-?(\d+\.?\d*|\.\d+)(%|deg)?$/', $p, $n ) ) {
				return null;
			}
			$v = (float) $n[1] * ( '-' === $p[0] ? -1 : 1 );
			return '%' === ( $n[2] ?? '' ) ? $v / 100 * $scale : $v;
		};
		$alpha = isset( $parts[3] ) ? $num( $parts[3], 1 ) : 1.0;
		if ( 0 === stripos( $m[1], 'rgb' ) ) {
			$rgb = array( $num( $parts[0], 255 ), $num( $parts[1], 255 ), $num( $parts[2], 255 ) );
		} else {
			$h = $num( $parts[0], 360 );
			$l = $num( $parts[2], 1 );
			$s = $num( $parts[1], 1 );
			if ( null === $h || null === $s || null === $l || ! str_ends_with( $parts[1], '%' ) || ! str_ends_with( $parts[2], '%' ) ) {
				return null;
			}
			$h   = fmod( fmod( $h, 360 ) + 360, 360 ) / 360;
			$q   = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
			$p   = 2 * $l - $q;
			$hue = static function ( float $t ) use ( $p, $q ): float {
				$t = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );
				if ( $t < 1 / 6 ) {
					return $p + ( $q - $p ) * 6 * $t;
				}
				if ( $t < 1 / 2 ) {
					return $q;
				}
				return $t < 2 / 3 ? $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6 : $p;
			};
			$rgb = array( $hue( $h + 1 / 3 ) * 255, $hue( $h ) * 255, $hue( $h - 1 / 3 ) * 255 );
		}
		if ( in_array( null, $rgb, true ) || null === $alpha ) {
			return null;
		}
		$hex = '#';
		foreach ( $rgb as $c ) {
			$hex .= sprintf( '%02x', (int) round( max( 0, min( 255, $c ) ) ) );
		}
		$alpha = max( 0, min( 1, $alpha ) );
		return $alpha < 1 ? $hex . sprintf( '%02x', (int) round( $alpha * 255 ) ) : $hex;
	}

	/**
	 * "80px" → ["80", "px"]; 80 → ["80", "px"]; "2.5em" → ["2.5", "em"].
	 */
	public static function length( $value, $default_unit = 'px' ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return array( self::number( $value ), $default_unit );
		}
		if ( preg_match( '/^(-?[\d.]+)(px|em|rem|%|vw|vh)?$/', trim( (string) $value ), $m ) ) {
			return array( self::number( $m[1] ), isset( $m[2] ) && '' !== $m[2] ? $m[2] : $default_unit );
		}
		throw new InvalidArgumentException( "not a length: {$value}" );
	}

	public static function number( $value ) {
		if ( ! is_numeric( $value ) ) {
			throw new InvalidArgumentException( "not a number: {$value}" );
		}
		return (string) ( 0 + $value );
	}

	public static function choice( $value, array $allowed ) {
		if ( ! in_array( $value, $allowed, true ) ) {
			throw new InvalidArgumentException( "\"{$value}\" is not one of " . implode( ', ', $allowed ) );
		}
		return $value;
	}

	/**
	 * CSS shorthand ("80 40", "10px 20px 30px", 0) → BB dimension keys. BB has
	 * one unit per breakpoint, so mixed units are an error.
	 */
	public static function dimension( $field, $value, $sfx ) {
		$parts = is_array( $value ) ? $value : preg_split( '/\s+/', trim( (string) $value ) );
		if ( count( $parts ) < 1 || count( $parts ) > 4 ) {
			throw new InvalidArgumentException( 'expected 1 to 4 values' );
		}
		$values = array();
		$units  = array();
		foreach ( $parts as $part ) {
			list( $n, $unit ) = self::length( $part );
			$values[]         = $n;
			if ( '0' !== $n ) {
				$units[ $unit ] = true;
			}
		}
		if ( count( $units ) > 1 ) {
			throw new InvalidArgumentException( 'BB allows one unit for all sides; got ' . implode( ', ', array_keys( $units ) ) . ' (write every side in one unit: the computed px of the extraction)' );
		}
		// CSS order: 1 → all, 2 → v h, 3 → t h b, 4 → t r b l.
		switch ( count( $values ) ) {
			case 1:
				$sides = array( $values[0], $values[0], $values[0], $values[0] );
				break;
			case 2:
				$sides = array( $values[0], $values[1], $values[0], $values[1] );
				break;
			case 3:
				$sides = array( $values[0], $values[1], $values[2], $values[1] );
				break;
			default:
				$sides = $values;
		}
		// The unit key has no side: padding_unit, padding_medium_unit.
		$out = array( $field . $sfx . '_unit' => $units ? key( $units ) : 'px' );
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $i => $side ) {
			$out[ "{$field}_{$side}{$sfx}" ] = $sides[ $i ];
		}
		return $out;
	}

	/**
	 * IR font → BB typography array.
	 *
	 * IR: { family, weight, size, line_height, letter_spacing, align,
	 *       transform, decoration, style }  with CSS values ("48px", "1.2").
	 */
	public static function typography( $font ) {
		if ( ! is_array( $font ) ) {
			throw new InvalidArgumentException( 'font must be an object' );
		}
		$out = array();
		foreach ( $font as $key => $value ) {
			switch ( $key ) {
				case 'family':
					$family = trim( preg_replace( '/,.*$/', '', (string) $value ), " '\"" );
					if ( ! preg_match( '/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,80}$/u', $family ) ) {
						throw new InvalidArgumentException( "not a font family: {$family}" );
					}
					$out['font_family'] = $family;
					break;
				case 'weight':
					$out['font_weight'] = self::choice( (string) $value, array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold', 'default' ) );
					break;
				case 'size':
					list( $n, $unit ) = self::length( $value );
					$out['font_size'] = array(
						'length' => $n,
						'unit'   => $unit,
					);
					break;
				case 'line_height':
					// Unitless stays unitless (CSS multiplier).
					$out['line_height'] = is_numeric( $value )
						? array(
							'length' => self::number( $value ),
							'unit'   => '',
						)
						: array_combine( array( 'length', 'unit' ), self::length( $value ) );
					break;
				case 'letter_spacing':
					list( $n, $unit )      = self::length( $value );
					$out['letter_spacing'] = array(
						'length' => $n,
						'unit'   => $unit,
					);
					break;
				case 'align':
					$out['text_align'] = self::choice( (string) $value, array( 'left', 'center', 'right', 'justify', 'start', 'end' ) );
					break;
				case 'transform':
					$out['text_transform'] = self::choice( (string) $value, array( 'none', 'uppercase', 'lowercase', 'capitalize' ) );
					break;
				case 'decoration':
					$out['text_decoration'] = self::choice( (string) $value, array( 'none', 'underline', 'overline', 'line-through' ) );
					break;
				case 'style':
					$out['font_style'] = self::choice( (string) $value, array( 'normal', 'italic', 'oblique' ) );
					break;
				default:
					throw new InvalidArgumentException( "unknown font key \"{$key}\" (family, weight, size, line_height, letter_spacing, align, transform, decoration, style)" );
			}
		}
		return $out;
	}

	/**
	 * One of border ("1px solid #ddd"), radius ("8" or "8 8 0 0") or shadow
	 * ("0 4px 12px 0 rgba(...)") → the matching part of BB's border array.
	 */
	public static function border_part( $key, $value ) {
		if ( 'radius' === $key ) {
			$parts = is_array( $value ) ? $value : preg_split( '/\s+/', trim( (string) $value ) );
			$px    = array_map(
				function ( $p ) {
					list( $n, $unit ) = NBAI_Css_Value::length( $p );
					// 50% or more rounds a square into a circle and a wider box
					// into a pill: a radius beyond any side does the same in px
					// (an ellipse on a non-square box can't be stored in BB).
					if ( '%' === $unit && (float) $n >= 50 ) {
						return '9999';
					}
					if ( 'px' !== $unit ) {
						throw new InvalidArgumentException( 'BB border radius is px only (50% or more becomes a circle/pill radius); write the computed px' );
					}
					return $n;
				},
				$parts
			);
			// CSS order: 1 → all, 2 → TL/BR TR/BL, 3 → TL, TR/BL, BR, 4 → TL TR BR BL.
			switch ( count( $px ) ) {
				case 1:
					$px = array( $px[0], $px[0], $px[0], $px[0] );
					break;
				case 2:
					$px = array( $px[0], $px[1], $px[0], $px[1] );
					break;
				case 3:
					$px = array( $px[0], $px[1], $px[2], $px[1] );
					break;
			}
			return array(
				'radius' => array(
					'top_left'     => $px[0],
					'top_right'    => $px[1],
					'bottom_right' => $px[2],
					'bottom_left'  => $px[3],
				),
			);
		}
		if ( 'shadow' === $key ) {
			if ( 'none' === $value ) {
				return array( 'shadow' => array( 'color' => '' ) );
			}
			if ( ! preg_match( '/^(-?[\d.]+)(?:px)?\s+(-?[\d.]+)(?:px)?\s+([\d.]+)(?:px)?(?:\s+(-?[\d.]+)(?:px)?)?\s+(.+)$/', trim( (string) $value ), $m ) ) {
				throw new InvalidArgumentException( 'expected "x y blur [spread] color"' );
			}
			return array(
				'shadow' => array(
					'color'      => self::color( $m[5] ),
					'horizontal' => self::number( $m[1] ),
					'vertical'   => self::number( $m[2] ),
					'blur'       => self::number( $m[3] ),
					'spread'     => isset( $m[4] ) && '' !== $m[4] ? self::number( $m[4] ) : '0',
				),
			);
		}
		// border
		if ( 'none' === $value ) {
			return array( 'style' => 'none' );
		}
		// One width, or 1–4 widths in CSS order for single sides ("0 0 1px 0 solid #ddd").
		if ( ! preg_match( '/^((?:[\d.]+(?:px)?\s+){1,4})(solid|dashed|dotted|double)\s+(.+)$/', trim( (string) $value ), $m ) ) {
			throw new InvalidArgumentException( 'expected "<width>px <solid|dashed|dotted|double> <color>" (per side: "0 0 1px 0 solid #ddd") or "none"' );
		}
		$w = array_map(
			function ( $p ) {
				return (string) (int) $p;
			},
			preg_split( '/\s+/', trim( $m[1] ) )
		);
		$w = array_pad( $w, 4, null );
		$w = array(
			$w[0],
			isset( $w[1] ) ? $w[1] : $w[0],
			isset( $w[2] ) ? $w[2] : $w[0],
			isset( $w[3] ) ? $w[3] : ( isset( $w[1] ) ? $w[1] : $w[0] ),
		);
		return array(
			'style' => $m[2],
			'color' => self::color( $m[3] ),
			'width' => array(
				'top'    => $w[0],
				'right'  => $w[1],
				'bottom' => $w[2],
				'left'   => $w[3],
			),
		);
	}
}
