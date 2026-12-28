<?php
/**
 * Backgrounds from the IR's style: a color, a "linear-gradient(…)" or an
 * image object, as BB's row/column background settings or the Box module's
 * background layers.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Background {

	/**
	 * Row/column background: a color, a "linear-gradient(...)", or an object
	 * { image, size, position, repeat, overlay }.
	 */
	public static function background( $value, $sfx ) {
		if ( '' !== $sfx ) {
			throw new InvalidArgumentException( 'responsive backgrounds are not supported in v1' );
		}
		if ( is_array( $value ) ) {
			if ( empty( $value['image'] ) ) {
				throw new InvalidArgumentException( 'background object needs "image"' );
			}
			$out = array(
				'bg_type'     => 'photo',
				'bg_image'    => $value['image'],
				'bg_size'     => isset( $value['size'] ) ? NBAI_Css_Value::choice( $value['size'], array( 'cover', 'contain', 'auto' ) ) : 'cover',
				'bg_position' => isset( $value['position'] ) ? self::position( $value['position'] ) : 'center center',
				'bg_repeat'   => isset( $value['repeat'] ) ? self::repeat( $value['repeat'] ) : 'no-repeat',
			);
			if ( ! empty( $value['overlay'] ) ) {
				$out['bg_overlay_type']  = 'color';
				$out['bg_overlay_color'] = NBAI_Css_Value::color( $value['overlay'] );
			}
			if ( ! empty( $value['color'] ) ) {
				$out['bg_color'] = NBAI_Css_Value::color( $value['color'] );
			}
			return $out;
		}
		$value = trim( (string) $value );
		if ( preg_match( '/^(linear|radial)-gradient\((.*)\)$/i', $value, $m ) ) {
			return array(
				'bg_type'     => 'gradient',
				'bg_gradient' => self::gradient( strtolower( $m[1] ), $m[2] ),
			);
		}
		return array(
			'bg_type'  => 'color',
			'bg_color' => NBAI_Css_Value::color( $value ),
		);
	}

	/**
	 * Box background. A plain color is the basic bg_color; a gradient or an
	 * image uses BB's layered background (bg_type advanced): the layers as the
	 * editor's form sends them (JSON) plus the CSS its control computes
	 * (js/build/fl-controls.bundle.js: getCSSForLayers, getGradientString,
	 * getImageLayerCSS). BB renders only that CSS. Verified against a
	 * background set in the editor (knowledge/bb-internals.md).
	 */
	public static function box_background( $value, $sfx ) {
		$is_gradient = is_string( $value ) && preg_match( '/^(linear|radial)-gradient\(/i', trim( $value ) );
		if ( ! $is_gradient && ! is_array( $value ) ) {
			return array( 'bg_color' . $sfx => NBAI_Css_Value::color( $value ) );
		}

		$layers    = array();
		$css       = array();
		$id        = 1;
		$add       = function ( $type, $state, $layer_css ) use ( &$layers, &$css, &$id ) {
			$layers[] = array(
				'id'    => $id++,
				'type'  => $type,
				'state' => $state,
			);
			$css[]    = $layer_css;
		};
		$css_color = function ( $c ) {
			$c = NBAI_Css_Value::color( $c );
			// A global color in a layer: its live CSS variable, as the editor's
			// layer picker stores it (layers have no field connections).
			if ( 0 === strpos( $c, '@global:' ) ) {
				$var = NBAI_Global_Colors::css_var( substr( $c, 8 ) );
				if ( ! $var ) {
					throw new InvalidArgumentException( 'no global color "' . substr( $c, 8 ) . '"' );
				}
				return $var;
			}
			return preg_match( '/^[0-9a-f]{6}$/', $c ) ? '#' . $c : $c;
		};

		if ( $is_gradient ) {
			preg_match( '/^(linear|radial)-gradient\((.*)\)$/i', trim( $value ), $m );
			$g     = self::gradient( strtolower( $m[1] ), $m[2] );
			$stops = array();
			foreach ( $g['colors'] as $i => $c ) {
				$stops[] = array(
					'color' => $css_color( $c ),
					'from'  => (float) $g['stops'][ $i ],
					'to'    => null,
				);
			}
			$state = array(
				'type'       => $g['type'],
				'colorSpace' => '',
				'angle'      => (float) $g['angle'],
				'stops'      => $stops,
			);
			$add( 'gradient', $state, self::layer_gradient_css( $state ) );
		} else {
			if ( empty( $value['image'] ) ) {
				throw new InvalidArgumentException( 'background object needs "image"' );
			}
			// Top to bottom: overlay, image, color.
			if ( ! empty( $value['overlay'] ) ) {
				$c = $css_color( $value['overlay'] );
				$add( 'color', array( 'color' => $c ), "linear-gradient({$c}, {$c})" );
			}
			$url      = self::image_url( $value['image'] );
			$repeat   = isset( $value['repeat'] ) ? self::repeat( $value['repeat'] ) : 'no-repeat';
			$position = isset( $value['position'] ) ? self::position( $value['position'] ) : 'center center';
			$size     = isset( $value['size'] ) ? NBAI_Css_Value::choice( (string) $value['size'], array( 'cover', 'contain', 'auto' ) ) : 'cover';
			$state    = array(
				'sourceType'      => 'url',
				'mediaAttachment' => array(
					'id'  => null,
					'url' => '',
				),
				'svg'             => '',
				'url'             => $url,
				'repeat'          => $repeat,
				'position'        => $position,
				'size'            => $size,
				'clip'            => '',
				'attachment'      => '',
			);
			$add( 'image', $state, 'url(' . self::css_url( $url ) . ") {$repeat} {$position} / {$size}" );
			if ( ! empty( $value['color'] ) ) {
				$c = $css_color( $value['color'] );
				$add( 'color', array( 'color' => $c ), "linear-gradient({$c}, {$c})" );
			}
		}

		return array(
			'bg_type'           => 'advanced',
			'background' . $sfx => array(
				'layers' => wp_json_encode( $layers ),
				'css'    => implode( ', ', $css ),
			),
		);
	}

	/**
	 * "135deg, #111 0%, #222 100%" → BB gradient (two colors, as BB supports).
	 */
	private static function gradient( $type, $args ) {
		$parts = preg_split( '/,(?![^(]*\))/', $args );
		$parts = array_map( 'trim', $parts );
		$angle = '90';
		$pos   = 'center center';
		if ( 'linear' === $type && preg_match( '/^(-?[\d.]+)deg$/', $parts[0], $m ) ) {
			$angle = $m[1];
			array_shift( $parts );
		} elseif ( 'linear' === $type && preg_match( '/^to (.+)$/', $parts[0], $m ) ) {
			$angle = array(
				'top'    => '0',
				'right'  => '90',
				'bottom' => '180',
				'left'   => '270',
			)[ $m[1] ] ?? '180';
			array_shift( $parts );
		} elseif ( 'radial' === $type && preg_match( '/^(?:circle |ellipse )?at (.+)$/', $parts[0], $m ) ) {
			$pos = self::position( $m[1] );
			array_shift( $parts );
		}
		if ( 2 !== count( $parts ) ) {
			throw new InvalidArgumentException( 'BB gradients have exactly two color stops' );
		}
		$colors = array();
		$stops  = array();
		foreach ( $parts as $i => $part ) {
			if ( preg_match( '/^(.*?)\s+([\d.]+)%$/', $part, $m ) ) {
				$colors[] = NBAI_Css_Value::color( $m[1] );
				$stops[]  = NBAI_Css_Value::number( $m[2] );
			} else {
				$colors[] = NBAI_Css_Value::color( $part );
				$stops[]  = 0 === $i ? '0' : '100';
			}
		}
		return array(
			'type'     => $type,
			'angle'    => $angle,
			'position' => $pos,
			'colors'   => $colors,
			'stops'    => $stops,
		);
	}

	/** "center center", "left top", "30% 70%", "right 20px bottom 10px": keywords and lengths only. */
	private static function position( $value ): string {
		$value = trim( preg_replace( '/\s+/', ' ', (string) $value ) );
		if ( ! preg_match( '/^((left|center|right|top|bottom|-?[\d.]+(px|%|em|rem)?)( |$)){1,4}$/', $value ) ) {
			throw new InvalidArgumentException( "background position \"{$value}\": keywords (left, center, right, top, bottom) and lengths only" );
		}
		return $value;
	}

	private static function repeat( $value ): string {
		return NBAI_Css_Value::choice( (string) $value, array( 'no-repeat', 'repeat', 'repeat-x', 'repeat-y', 'space', 'round' ) );
	}

	/** A URL safe inside url(): characters that would end it are percent-encoded. */
	private static function css_url( string $url ): string {
		return str_replace( array( '(', ')', '"', "'", ' ', '\\' ), array( '%28', '%29', '%22', '%27', '%20', '%5C' ), $url );
	}

	/**
	 * getGradientString() from BB's controls bundle.
	 */
	private static function layer_gradient_css( array $state ) {
		$stops = array();
		foreach ( $state['stops'] as $stop ) {
			$stops[] = $stop['color'] . ' ' . ( 0 + $stop['from'] ) . '%';
		}
		if ( 'radial' === $state['type'] ) {
			return 'radial-gradient( circle, ' . implode( ', ', $stops ) . ' )';
		}
		return 'linear-gradient( ' . ( 0 + $state['angle'] ) . 'deg, ' . implode( ', ', $stops ) . ' )';
	}

	/**
	 * "@image:<slug>" or a URL → URL.
	 */
	private static function image_url( $image ) {
		if ( 0 === strpos( $image, '@image:' ) ) {
			$ids = get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'inherit',
					'name'        => substr( $image, 7 ),
					'fields'      => 'ids',
					'numberposts' => 1,
				)
			);
			if ( ! $ids ) {
				throw new InvalidArgumentException( "no attachment named {$image}" );
			}
			return wp_get_attachment_url( $ids[0] );
		}
		return esc_url_raw( $image );
	}
}
