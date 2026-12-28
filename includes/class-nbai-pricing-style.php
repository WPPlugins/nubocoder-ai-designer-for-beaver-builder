<?php
/**
 * The Pricing Table module's per-column style (IR `pricing_columns[].style`)
 * as BB's column keys: BB keeps colors and typography on each column.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Pricing_Style {

	/**
	 * A pricing column's "style" → its BB keys (colors and typography live on
	 * each column). Keys the column also sets directly win.
	 *
	 *   bg, color (duration), title_color, price_color, title_font, price_font,
	 *   button: { bg, hover_bg, color, hover_color, font, padding, radius, width }
	 *
	 * @throws InvalidArgumentException An unknown key or a bad value.
	 */
	public static function column( $column ) {
		if ( ! is_array( $column ) || ! isset( $column['style'] ) ) {
			return $column;
		}
		$style = $column['style'];
		unset( $column['style'] );
		$out = array();
		foreach ( (array) $style as $key => $value ) {
			switch ( $key ) {
				case 'bg':
					$bg                       = NBAI_Css_Value::color( $value );
					$out['background']        = $bg;
					$out['foreground']        = $bg;
					$out['column_background'] = $bg;
					break;
				case 'color':
					$out['column_color'] = NBAI_Css_Value::color( $value );
					break;
				case 'title_color':
				case 'price_color':
					$out[ $key ] = NBAI_Css_Value::color( $value );
					break;
				case 'title_font':
				case 'price_font':
					$out[ substr( $key, 0, -5 ) . '_typography' ] = NBAI_Css_Value::typography( $value );
					break;
				case 'button':
					$out = array_merge( $out, self::button( (array) $value ) );
					break;
				default:
					throw new InvalidArgumentException( "unknown key \"{$key}\" (bg, color, title_color, price_color, title_font, price_font, button)" );
			}
		}
		return array_merge( $out, $column );
	}

	private static function button( array $button ) {
		$out = array();
		foreach ( $button as $key => $value ) {
			switch ( $key ) {
				case 'bg':
					$out['btn_bg_color'] = NBAI_Css_Value::color( $value );
					if ( ! isset( $button['hover_bg'] ) ) {
						$out['btn_bg_hover_color'] = $out['btn_bg_color'];
					}
					break;
				case 'hover_bg':
					$out['btn_bg_hover_color'] = NBAI_Css_Value::color( $value );
					break;
				case 'color':
					$out['btn_text_color'] = NBAI_Css_Value::color( $value );
					break;
				case 'hover_color':
					$out['btn_text_hover_color'] = NBAI_Css_Value::color( $value );
					break;
				case 'font':
					$out['btn_typography'] = NBAI_Css_Value::typography( $value );
					break;
				case 'padding':
					$out = array_merge( $out, NBAI_Css_Value::dimension( 'btn_padding', $value, '' ) );
					break;
				case 'radius':
					list( $r )         = NBAI_Css_Value::length( $value );
					$out['btn_border'] = array(
						'style'  => 'none',
						'color'  => '',
						'width'  => array(
							'top'    => '',
							'right'  => '',
							'bottom' => '',
							'left'   => '',
						),
						'radius' => array(
							'top_left'     => $r,
							'top_right'    => $r,
							'bottom_left'  => $r,
							'bottom_right' => $r,
						),
					);
					break;
				case 'width':
					$out['btn_width'] = (string) $value;
					break;
				default:
					throw new InvalidArgumentException( "unknown button key \"{$key}\" (bg, hover_bg, color, hover_color, font, padding, radius, width)" );
			}
		}
		return $out;
	}
}
