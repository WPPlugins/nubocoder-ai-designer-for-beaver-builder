<?php
/**
 * BB Global Styles values in the exact shape the Global Styles panel's Save
 * stores them: complete typography and border objects, "#" colors and one
 * "connections" entry per linkable field.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Globals_Form {

	/** The Global Styles fields whose value BB links (the panel stores one "" per field in "connections"). */
	const CONNECTABLE = '/^(text|h[1-6]?|link|button)_(color|hover_color|typography(_large|_medium|_responsive)?|background(_gradient)?|hover_background(_gradient)?|border(_large|_medium|_responsive)?|border_hover_color)$|^outlines_color$/';

	/**
	 * Global Styles values in the shape the panel's Save gives them
	 * (verified: write → panel save → stored option identical).
	 */
	public static function complete( array $s ) {
		$typography = function ( $value, $desktop ) {
			$out = $desktop ? array(
				'font_family' => 'Default',
				'font_weight' => 'default',
			) : array();
			$out = array_merge(
				$out,
				array(
					'font_size'       => array(
						'length' => '',
						'unit'   => 'px',
					),
					'line_height'     => array(
						'length' => '',
						'unit'   => '',
					),
					'text_align'      => '',
					'letter_spacing'  => array(
						'length' => '',
						'unit'   => 'px',
					),
					'text_transform'  => '',
					'text_decoration' => '',
					'font_style'      => '',
					'font_variant'    => '',
					'text_shadow'     => array(
						'color'      => '',
						'horizontal' => '',
						'vertical'   => '',
						'blur'       => '',
					),
				)
			);
			foreach ( is_array( $value ) ? $value : array() as $k => $v ) {
				$out[ $k ] = is_array( $v ) && isset( $out[ $k ] ) && is_array( $out[ $k ] ) ? array_merge( $out[ $k ], $v ) : $v;
			}
			return $out;
		};
		$border     = function ( $value ) {
			$out = array(
				'style'  => '',
				'color'  => '',
				'width'  => array(
					'top'    => '',
					'right'  => '',
					'bottom' => '',
					'left'   => '',
				),
				'radius' => array(
					'top_left'     => '',
					'top_right'    => '',
					'bottom_left'  => '',
					'bottom_right' => '',
				),
				'shadow' => array(
					'color'      => '',
					'horizontal' => '',
					'vertical'   => '',
					'blur'       => '',
					'spread'     => '',
				),
			);
			foreach ( is_array( $value ) ? $value : array() as $k => $v ) {
				$out[ $k ] = is_array( $v ) && is_array( $out[ $k ] ) ? array_merge( $out[ $k ], array_intersect_key( $v, $out[ $k ] ) ) : $v;
			}
			return $out;
		};
		$out        = array();
		foreach ( $s as $key => $value ) {
			if ( preg_match( '/_typography(_large|_medium|_responsive)?$/', $key, $m ) ) {
				$value = $typography( $value, empty( $m[1] ) );
			} elseif ( preg_match( '/^button_border(_large|_medium|_responsive)?$/', $key ) ) {
				$value = $border( $value );
			} elseif ( preg_match( '/_gradient$/', $key ) && ! is_array( $value ) ) {
				$value = array(
					'type'     => 'linear',
					'angle'    => '90',
					'position' => 'center center',
					'colors'   => array( '', '' ),
					'stops'    => array( '0', '100' ),
				);
			} elseif ( ( preg_match( '/_color$|^button_(hover_)?background$/', $key ) ) && is_string( $value ) && preg_match( '/^[0-9a-f]{3,8}$/i', $value ) ) {
				$value = '#' . $value;
			} elseif ( in_array( $key, array( 'outlines_width', 'outlines_offset' ), true ) ) {
				$value = (string) $value;
			}
			$out[ $key ] = $value;
		}
		if ( count( $s ) > 1 ) {
			$connections        = isset( $s['connections'] ) ? (array) $s['connections'] : array();
			$out['connections'] = array();
			foreach ( array_keys( $out ) as $key ) {
				if ( preg_match( self::CONNECTABLE, $key ) ) {
					$out['connections'][ $key ] = isset( $connections[ $key ] ) ? $connections[ $key ] : '';
				}
			}
		}
		return $out;
	}
}
