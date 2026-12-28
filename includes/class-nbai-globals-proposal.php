<?php
/**
 * The "globals" proposal from a design: the style most of its body text,
 * each heading level, its links and buttons have, read from measurements
 * (assets/design-defaults.js) and given in the "globals" format
 * (docs/GLOBALS.md) for NBAI_Globals::write() once the user agrees.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Globals_Proposal {

	/** @var string[] What from_measurements() could not read with confidence. */
	public static $warnings = array();

	/**
	 * The "globals" proposal from a design's measured defaults
	 * (assets/design-defaults.js, NBAIDefaults.read()) at desktop width and,
	 * optionally, at phone width: measured on the user's machine by the
	 * Skill's client tool, or here by `wp bbgen globals --from-design`.
	 */
	public static function from_measurements( array $desk, $phone_m = null ) {
		$out            = self::defaults_groups( $desk );
		self::$warnings = array();
		foreach ( isset( $desk['fonts_missing'] ) ? $desk['fonts_missing'] : array() as $family ) {
			self::$warnings[] = "Font \"{$family}\" is named but not loaded in the design: its sizes were measured on a fallback font. Load it in the design (or install it through the globals' \"fonts\" list) and read again.";
		}
		if ( ! empty( $desk['google_fonts'] ) ) {
			$out['fonts'] = array_values( $desk['google_fonts'] );
		}
		foreach ( array(
			'text'   => 'body text',
			'button' => 'buttons',
			'link'   => 'text links',
		) as $key => $what ) {
			if ( ! empty( $desk[ $key ]['share'] ) && $desk[ $key ]['share'] < 0.5 ) {
				self::$warnings[] = sprintf( 'The %s style covers only %d%% of the %s: check it against the design.', $key, $desk[ $key ]['share'] * 100, $what );
			}
		}
		if ( isset( $desk['smoothing'] ) && 'antialiased' === $desk['smoothing'] ) {
			self::$warnings[] = 'The design smooths its text (body -webkit-font-smoothing: antialiased): without it the site\'s text looks heavier on Macs. Add body{-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale} to the site\'s CSS.';
		}
		if ( is_array( $phone_m ) ) {
			$phone = self::defaults_groups( $phone_m );
			foreach ( $phone as $group => $values ) {
				if ( 'palette' === $group || ! isset( $out[ $group ] ) ) {
					continue;
				}
				$diff = array();
				foreach ( array( 'size', 'line_height', 'letter_spacing' ) as $k ) {
					if ( isset( $values['font'][ $k ] ) && ( ! isset( $out[ $group ]['font'][ $k ] ) || $values['font'][ $k ] !== $out[ $group ]['font'][ $k ] ) ) {
						$diff['font'][ $k ] = $values['font'][ $k ];
					}
				}
				foreach ( array( 'padding', 'row_padding', 'module_margin' ) as $k ) {
					if ( isset( $values[ $k ] ) && ( ! isset( $out[ $group ][ $k ] ) || $values[ $k ] !== $out[ $group ][ $k ] ) ) {
						$diff[ $k ] = $values[ $k ];
					}
				}
				if ( $diff ) {
					$out[ "{$group}@sm" ] = $diff;
				}
			}
		}
		// Fluid headings: the design's largest size as the base, this width's at @lg.
		for ( $i = 1; $i <= 6; $i++ ) {
			$h = isset( $desk[ "h{$i}" ] ) ? $desk[ "h{$i}" ] : null;
			if ( empty( $h['fluid']['max'] ) || ! isset( $out[ "h{$i}" ]['font']['size'] ) ) {
				continue;
			}
			$f                              = $h['fluid'];
			$lg                             = ! empty( $f['lg'] ) ? $f['lg'] : ( $h['size'] < $f['max'] ? $h['size'] : null );
			$out[ "h{$i}" ]['font']['size'] = $f['max'] . 'px';
			$say                            = array( "base {$f['max']}px" );
			foreach ( array(
				'lg' => $lg,
				'md' => isset( $f['md'] ) ? $f['md'] : null,
			) as $bp => $v ) {
				if ( $v && $v < $f['max'] ) {
					$out[ "h{$i}@{$bp}" ]['font']['size'] = $v . 'px';
					$say[]                                = "{$v}px at @{$bp}";
				}
			}
			self::$warnings[] = "h{$i} is fluid in the design ({$f['min']}–{$f['max']}px): " . implode( ', ', $say ) . '; BB steps between them where the design scales smoothly.';
		}
		return $out;
	}

	/** Measured defaults (tools/design-defaults.html) → "globals" groups. */
	private static function defaults_groups( array $m ) {
		$font = function ( array $s, array $keys ) {
			$f = array();
			foreach ( $keys as $k ) {
				if ( ! isset( $s[ $k ] ) ) {
					continue;
				}
				$v = $s[ $k ];
				if ( 'size' === $k ) {
					$f['size'] = $v . 'px';
				} elseif ( 'line_height' === $k ) {
					$f['line_height'] = 'normal' === $v ? 1.2 : round( $v, 3 );
				} elseif ( 'letter_spacing' === $k ) {
					if ( $v ) {
						$f['letter_spacing'] = $v . 'px';
					}
				} elseif ( 'transform' === $k ) {
					if ( 'none' !== $v ) {
						$f['transform'] = $v;
					}
				} else {
					$f[ $k ] = (string) $v;
				}
			}
			return $f;
		};
		$out  = array();
		if ( ! empty( $m['text'] ) ) {
			$out['text'] = array_filter(
				array(
					'font'  => $font( $m['text'], array( 'family', 'weight', 'size', 'line_height', 'letter_spacing' ) ),
					'color' => isset( $m['text']['color'] ) ? $m['text']['color'] : null,
				)
			);
		}
		// What every heading level shares goes to "headings"; the rest per level.
		$levels = array();
		for ( $i = 1; $i <= 6; $i++ ) {
			if ( ! empty( $m[ "h{$i}" ] ) ) {
				$levels[ "h{$i}" ] = $m[ "h{$i}" ];
			}
		}
		$shared = array();
		foreach ( array( 'family', 'weight', 'color', 'transform', 'letter_spacing' ) as $k ) {
			$values = array_unique( array_map( 'strval', wp_list_pluck( $levels, $k ) ) );
			if ( $levels && 1 === count( $values ) && count( wp_list_pluck( $levels, $k ) ) === count( $levels ) ) {
				$shared[ $k ] = reset( $levels )[ $k ];
			}
		}
		// A color is only read from headings on light backgrounds; levels seen
		// only on dark ones have none and don't stop the others sharing theirs.
		$colors = array_filter( wp_list_pluck( $levels, 'color' ) );
		if ( $colors && 1 === count( array_unique( $colors ) ) ) {
			$shared['color'] = reset( $colors );
		}
		if ( $shared ) {
			$out['headings'] = array_filter(
				array(
					'font'  => $font( $shared, array( 'family', 'weight', 'letter_spacing', 'transform' ) ),
					'color' => isset( $shared['color'] ) ? $shared['color'] : null,
				)
			);
		}
		foreach ( $levels as $tag => $s ) {
			$own   = array_diff( array( 'family', 'weight', 'letter_spacing', 'transform' ), array_keys( $shared ) );
			$group = array( 'font' => $font( $s, array_merge( array_values( $own ), array( 'size', 'line_height' ) ) ) );
			if ( ! isset( $shared['color'] ) && ! empty( $s['color'] ) ) {
				$group['color'] = $s['color'];
			}
			$out[ $tag ] = $group;
		}
		if ( ! empty( $m['link'] ) ) {
			$out['link'] = array( 'color' => $m['link']['color'] );
			if ( ! empty( $m['link']['hover']['color'] ) && $m['link']['hover']['color'] !== $m['link']['color'] ) {
				$out['link']['hover_color'] = $m['link']['hover']['color'];
			}
			$out['link']['font'] = array( 'decoration' => $m['link']['decoration'] );
			if ( ! empty( $m['text']['weight'] ) && $m['link']['weight'] !== $m['text']['weight'] ) {
				$out['link']['font']['weight'] = $m['link']['weight'];
			}
		}
		if ( ! empty( $m['button'] ) ) {
			$b             = $m['button'];
			$out['button'] = array(
				'bg'      => $b['bg'],
				'color'   => $b['color'],
				'font'    => $font( $b, array( 'family', 'weight', 'size', 'line_height', 'letter_spacing', 'transform' ) ),
				'padding' => $b['padding'],
				'radius'  => $b['radius'] . 'px',
				'border'  => $b['border'],
			);
			foreach ( array(
				'bg'           => 'hover_bg',
				'color'        => 'hover_color',
				'border_color' => 'hover_border_color',
			) as $from => $to ) {
				if ( ! empty( $b['hover'][ $from ] ) ) {
					$out['button'][ $to ] = $b['hover'][ $from ];
				}
			}
		}
		if ( ! empty( $m['layout'] ) ) {
			$l             = $m['layout'];
			$dim           = function ( $v ) {
				return implode(
					' ',
					array_map(
						function ( $n ) {
							return is_numeric( $n ) && 0.0 === (float) $n ? '0' : $n . 'px';
						},
						explode( ' ', $v )
					)
				); // phpcs:ignore Universal.Operators.StrictComparisons
			};
			$out['layout'] = array_filter(
				array(
					// Full-bleed sections with a centered content box: BB's full-width row, fixed content.
					'row_width'     => ! empty( $l['full_bleed'] ) ? 'full' : null,
					'content'       => ! empty( $l['full_bleed'] ) && $l['content_width'] ? 'fixed' : null,
					'content_width' => $l['content_width'] ? $l['content_width'] . 'px' : null,
					'row_padding'   => $l['row_padding'] ? $dim( self::with_side_padding( $l['row_padding'], isset( $l['content_padding'] ) ? $l['content_padding'] : 0 ) ) : null,
					'module_margin' => $l['module_margin'] ? $dim( $l['module_margin'] ) : null,
				)
			);
		}
		if ( ! empty( $m['palette'] ) ) {
			$out['palette'] = array();
			foreach ( $m['palette'] as $name => $color ) {
				$out['palette'][ ucwords( str_replace( array( '-', '_' ), ' ', $name ) ) ] = $color;
			}
		}
		return $out;
	}

	/**
	 * Section padding "top right bottom left" with the content container's
	 * side padding where the section has none (BB puts both on the row).
	 */
	private static function with_side_padding( $padding, $side ) {
		$p = explode( ' ', $padding );
		if ( 4 === count( $p ) && $side && 0 == $p[1] && 0 == $p[3] ) { // phpcs:ignore Universal.Operators.StrictComparisons
			$p[1] = $side;
			$p[3] = $side;
		}
		return implode( ' ', $p );
	}
}
