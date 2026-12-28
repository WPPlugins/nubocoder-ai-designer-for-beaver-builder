<?php
/**
 * The site's defaults read back in the "globals" format (docs/GLOBALS.md):
 * Global Styles, the layout part of Global Settings that differs from BB's
 * defaults, and the palette. Only what is set.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Globals_Export {

	/**
	 * The site's Global Styles in the "globals" format (only what is set).
	 */
	public static function read( bool $with_defaults = false ) {
		$stored = (array) FLBuilderGlobalStyles::get_settings( false );
		$out    = array();
		foreach ( NBAI_Globals::STYLE_GROUPS as $group => $keys ) {
			foreach ( NBAI_Style::BREAKPOINTS as $bp => $sfx ) {
				$name = '' === $bp ? $group : "{$group}@{$bp}";
				foreach ( $keys as $key => $map ) {
					list( $kind, $target ) = array_pad( explode( ':', $map, 2 ), 2, null );
					if ( '' !== $sfx && in_array( $key, NBAI_Globals::DESKTOP_ONLY, true ) ) {
						continue;
					}
					$value = self::export_value( $kind, $target, $key, $sfx, $stored );
					if ( null !== $value ) {
						$out[ $name ][ $key ] = $value;
					}
				}
			}
		}
		// Layout: what differs from BB's defaults (or every value, $with_defaults: what the site uses now).
		$global   = (array) FLBuilderModel::get_global_settings( false );
		$defaults = (array) FLBuilderModel::get_settings_form_defaults( 'global' );
		foreach ( NBAI_Style::BREAKPOINTS as $bp => $sfx ) {
			$name = '' === $bp ? 'layout' : "layout@{$bp}";
			foreach ( NBAI_Globals::STYLE_GROUPS['layout'] as $key => $map ) {
				list( $kind, $target ) = explode( ':', $map, 2 );
				if ( 'choice' === $kind ) {
					if ( '' === $sfx && isset( $global[ $target ] ) && ( $with_defaults || $global[ $target ] !== $defaults[ $target ] ) ) {
						$out[ $name ][ $key ] = $global[ $target ];
					}
					continue;
				}
				if ( 'unit' === $kind ) {
					$value   = isset( $global[ $target . $sfx ] ) ? (string) $global[ $target . $sfx ] : '';
					$default = isset( $defaults[ $target . $sfx ] ) ? (string) $defaults[ $target . $sfx ] : '';
					if ( '' !== $value && ( $with_defaults || $value !== $default ) ) {
						$out[ $name ][ $key ] = $value . $global[ $target . $sfx . '_unit' ];
					}
					continue;
				}
				$sides = array();
				$same  = true;
				foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
					$k       = "{$target}_{$side}{$sfx}";
					$value   = isset( $global[ $k ] ) ? (string) $global[ $k ] : '';
					$sides[] = $value;
					$same    = $same && ( isset( $defaults[ $k ] ) ? (string) $defaults[ $k ] : '' ) === $value;
				}
				if ( ( $with_defaults || ! $same ) && implode( '', $sides ) !== '' ) {
					$unit                 = isset( $global[ $target . $sfx . '_unit' ] ) ? $global[ $target . $sfx . '_unit' ] : 'px';
					$out[ $name ][ $key ] = implode(
						' ',
						array_map(
							function ( $v ) use ( $unit ) {
								return '' === $v || '0' === $v ? '0' : $v . $unit;
							},
							$sides
						)
					);
				}
			}
		}
		$palette = array();
		foreach ( NBAI_Global_Colors::all() as $color ) {
			$palette[ $color['label'] ] = '#' . ltrim( FLBuilderColor::hex_or_rgb( $color['color'] ), '#' );
		}
		if ( $palette ) {
			$out['palette'] = $palette;
		}
		return $out;
	}

	private static function export_value( $kind, $target, $key, $sfx, array $s ) {
		switch ( $kind ) {
			case 'color':
				return isset( $s[ $target ] ) && '' !== $s[ $target ] ? ( preg_match( '/^[0-9a-f]{3,8}$/i', $s[ $target ] ) ? '#' . $s[ $target ] : $s[ $target ] ) : null;
			case 'typography':
				$t     = isset( $s[ $target . $sfx ] ) && is_array( $s[ $target . $sfx ] ) ? $s[ $target . $sfx ] : array();
				$f     = array();
				$names = array(
					'font_family'     => 'family',
					'font_weight'     => 'weight',
					'text_align'      => 'align',
					'text_transform'  => 'transform',
					'text_decoration' => 'decoration',
					'font_style'      => 'style',
				);
				foreach ( $t as $k => $v ) {
					if ( isset( $names[ $k ] ) && '' !== $v && 'Default' !== $v && 'default' !== $v ) {
						$f[ $names[ $k ] ] = (string) $v;
					} elseif ( in_array( $k, array( 'font_size', 'letter_spacing' ), true ) && isset( $v['length'] ) && '' !== $v['length'] ) {
						$f[ 'font_size' === $k ? 'size' : 'letter_spacing' ] = $v['length'] . $v['unit'];
					} elseif ( 'line_height' === $k && isset( $v['length'] ) && '' !== $v['length'] ) {
						$f['line_height'] = '' === $v['unit'] ? ( is_numeric( $v['length'] ) ? $v['length'] + 0 : $v['length'] ) : $v['length'] . $v['unit'];
					}
				}
				return $f ? $f : null;
			case 'dimension':
				$sides = array();
				foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
					$sides[] = isset( $s[ "{$target}_{$side}{$sfx}" ] ) ? (string) $s[ "{$target}_{$side}{$sfx}" ] : '';
				}
				return implode( '', $sides ) === '' ? null : implode(
					' ',
					array_map(
						function ( $v ) {
							return '' === $v ? '0' : $v;
						},
						$sides
					)
				);
			case 'border':
				$b = isset( $s[ $target . $sfx ] ) && is_array( $s[ $target . $sfx ] ) ? $s[ $target . $sfx ] : array();
				if ( 'radius' === $key ) {
					$r = isset( $b['radius'] ) ? array_map( 'strval', array_values( (array) $b['radius'] ) ) : array();
					return $r && implode( '', $r ) !== '' ? ( 1 === count( array_unique( $r ) ) ? $r[0] . 'px' : implode( 'px ', $r ) . 'px' ) : null;
				}
				if ( empty( $b['style'] ) ) {
					return null;
				}
				if ( 'none' === $b['style'] ) {
					return 'none';
				}
				$w = isset( $b['width']['top'] ) ? $b['width']['top'] : '1';
				$c = ltrim( isset( $b['color'] ) && '' !== $b['color'] ? $b['color'] : '000000', '#' );
				return "{$w}px {$b['style']} " . ( preg_match( '/^[0-9a-f]{3,8}$/i', $c ) ? '#' . $c : $c );
			case 'width':
				$w = isset( $s['button_width'] ) ? $s['button_width'] : 'auto';
				return 'auto' === $w ? null : ( 'custom' === $w ? $s['button_custom_width'] . $s['button_custom_width_unit'] : $w );
		}
		return null;
	}
}
