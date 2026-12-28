<?php
/**
 * The Box module's layout from the IR's style: display flex or grid, gap,
 * direction, wrap, alignment, grid columns and areas, as BB's Box settings.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Box_Layout {

	/**
	 * Box layout keys → BB settings. CSS meaning, BB storage:
	 * - justify/align are justify-content/align-items; BB stores them as
	 *   place_content {horizontal, vertical}, swapped for column direction.
	 * - columns/rows: a count (equal tracks) or a CSS track list; BB stores
	 *   grid_tracks with the CSS its editor computes ("repeat(3,1fr)").
	 * - width…max_height: BB's size {width: {length, unit}, …}.
	 * - place: where the box sits in its parent (margin-inline).
	 */
	public static function box( array $style, $sfx ) {
		$out = array();
		if ( isset( $style['layout'] ) ) {
			$out[ 'layout' . $sfx ] = NBAI_Css_Value::choice( $style['layout'], array( 'flex', 'grid' ) );
		}
		if ( isset( $style['direction'] ) ) {
			$out[ 'flex_direction' . $sfx ] = NBAI_Css_Value::choice( $style['direction'], array( 'row', 'column', 'row-reverse', 'column-reverse' ) );
		}
		if ( isset( $style['wrap'] ) ) {
			$out[ 'flex_wrap' . $sfx ] = NBAI_Css_Value::choice( $style['wrap'], array( 'nowrap', 'wrap', 'wrap-reverse' ) );
		}
		if ( isset( $style['gap'] ) ) {
			// "24 16" = row column (CSS order). Grids store both; BB's flex gap is
			// one value: the main axis's (column gap in a row, row gap in a
			// column); the other needs node CSS (row-gap) when the row wraps.
			$parts                              = preg_split( '/\s+/', trim( (string) $style['gap'] ) );
			list( $r, $unit )                   = NBAI_Css_Value::length( $parts[0] );
			list( $c )                          = NBAI_Css_Value::length( isset( $parts[1] ) ? $parts[1] : $parts[0] );
			$vertical                           = isset( $style['direction'] ) && 0 === strpos( $style['direction'], 'column' );
			$out[ 'gap' . $sfx ]                = $vertical ? $r : $c;
			$out[ 'gap' . $sfx . '_unit' ]      = $unit;
			$out[ 'grid_gap_row' . $sfx ]       = $r;
			$out[ 'grid_gap_column' . $sfx ]    = $c;
			$out[ 'grid_gap' . $sfx . '_unit' ] = $unit;
		}
		if ( isset( $style['justify'] ) || isset( $style['align'] ) ) {
			$column                        = isset( $style['direction'] ) && 0 === strpos( $style['direction'], 'column' );
			$grid                          = isset( $style['layout'] ) && 'grid' === $style['layout'];
			$main                          = isset( $style['justify'] ) ? self::flex_value( $style['justify'] ) : '';
			$cross                         = isset( $style['align'] ) ? self::flex_value( $style['align'] ) : '';
			$out[ 'place_content' . $sfx ] = $column && ! $grid
				? array(
					'horizontal' => $cross,
					'vertical'   => $main,
				)
				: array(
					'horizontal' => $main,
					'vertical'   => $cross,
				);
		}
		foreach ( array( 'columns', 'rows' ) as $axis ) {
			if ( isset( $style[ $axis ] ) ) {
				$tracks = isset( $out[ 'grid_tracks' . $sfx ] ) ? $out[ 'grid_tracks' . $sfx ] : array(
					'columns'      => array(),
					'rows'         => array(),
					'auto_columns' => array(),
					'auto_rows'    => array(),
				);
				$value  = $style[ $axis ];
				// Same rule as BB's editor (fl-grid-tracklist.js getCSS()).
				$tracks[ $axis ]             = is_numeric( $value )
					? array(
						array(
							'type'  => 'basic-track',
							'value' => (string) (int) $value,
						),
					)
					: array(
						array(
							'type'  => 'text',
							'value' => (string) $value,
						),
					);
				$tracks[ "{$axis}_css" ]     = is_numeric( $value ) ? 'repeat(' . (int) $value . ',1fr)' : (string) $value;
				$out[ 'grid_tracks' . $sfx ] = $tracks;
			}
		}
		foreach ( array( 'width', 'min_width', 'max_width', 'height', 'min_height', 'max_height' ) as $dim ) {
			if ( isset( $style[ $dim ] ) ) {
				list( $n, $unit )     = NBAI_Css_Value::length( $style[ $dim ] );
				$size                 = isset( $out[ 'size' . $sfx ] ) ? $out[ 'size' . $sfx ] : array();
				$size[ $dim ]         = array(
					'length' => $n,
					'unit'   => $unit,
				);
				$out[ 'size' . $sfx ] = $size;
			}
		}
		// Where this box sits in a grid parent: "span 4", "2 / span 3", "1 / 3".
		foreach ( array( 'grid_col', 'grid_row' ) as $key ) {
			if ( isset( $style[ $key ] ) ) {
				$out[ $key . $sfx ] = self::grid_area( $style[ $key ] );
			}
		}
		if ( isset( $style['place'] ) ) {
			$map = array(
				'left'   => '0 auto',
				'center' => 'auto',
				'right'  => 'auto 0',
			);
			if ( ! isset( $map[ $style['place'] ] ) ) {
				throw new InvalidArgumentException( 'style "place" must be left, center or right' );
			}
			$out[ 'margin_inline' . $sfx ] = $map[ $style['place'] ];
			// "max-width + margin auto" (a centered content column): inside a flex column (BB's
			// column content) auto margins shrink the box to its content, so its width follows what
			// is open inside (an accordion). Fill up to max_width, as in normal flow. Boxes without
			// max_width keep their content's width (a centered badge or button group).
			if ( isset( $style['max_width'] ) && ! isset( $style['width'] ) ) {
				$size                 = isset( $out[ 'size' . $sfx ] ) ? $out[ 'size' . $sfx ] : array();
				$size['width']        = array(
					'length' => '100',
					'unit'   => '%',
				);
				$out[ 'size' . $sfx ] = $size;
			}
		}
		foreach ( array(
			'flex'       => 'flex',
			'child_flex' => 'child_flex',
		) as $key => $target ) {
			if ( isset( $style[ $key ] ) ) {
				// CSS keywords: none = "0 0 auto", auto = "1 1 auto".
				$flex  = array(
					'none' => '0 0 auto',
					'auto' => '1 1 auto',
				);
				$value = trim( (string) $style[ $key ] );
				$parts = preg_split( '/\s+/', isset( $flex[ $value ] ) ? $flex[ $value ] : $value );
				// BB stores basis as a unit value {length, unit}; "auto" = empty.
				$basis                 = isset( $parts[2] ) ? $parts[2] : '0';
				list( $n, $unit )      = 'auto' === $basis ? array( '', 'px' ) : NBAI_Css_Value::length( $basis );
				$out[ $target . $sfx ] = array(
					'grow'   => NBAI_Css_Value::number( $parts[0] ),
					'shrink' => isset( $parts[1] ) ? NBAI_Css_Value::number( $parts[1] ) : '1',
					'basis'  => array(
						'length' => $n,
						'unit'   => $unit,
					),
				);
			}
		}
		return $out;
	}

	/**
	 * CSS justify/align keywords as BB stores them (start → flex-start…).
	 */
	private static function flex_value( $value ) {
		$map = array(
			'start'         => 'flex-start',
			'end'           => 'flex-end',
			'left'          => 'flex-start',
			'right'         => 'flex-end',
			'top'           => 'flex-start',
			'bottom'        => 'flex-end',
			'center'        => 'center',
			'stretch'       => 'stretch',
			'space-between' => 'space-between',
			'space-around'  => 'space-around',
			'space-evenly'  => 'space-evenly',
			'flex-start'    => 'flex-start',
			'flex-end'      => 'flex-end',
		);
		if ( ! isset( $map[ $value ] ) ) {
			throw new InvalidArgumentException( "unknown alignment \"{$value}\"" );
		}
		return $map[ $value ];
	}

	/**
	 * CSS grid-column/grid-row → BB's grid-area field as the box form stores
	 * it: { start, span, end, css } (css as its control formats it:
	 * modules/box/fields/ui-field-grid-area.php).
	 */
	public static function grid_area( $value ) {
		$parts = array_map( 'trim', explode( '/', (string) $value ) );
		$area  = array(
			'start' => '',
			'span'  => '',
			'end'   => '',
		);
		foreach ( $parts as $i => $part ) {
			if ( preg_match( '/^span\s+(\d+)$/', $part, $m ) ) {
				$area['span'] = $m[1];
			} elseif ( preg_match( '/^-?\d+$/', $part ) ) {
				$area[ 0 === $i ? 'start' : 'end' ] = $part;
			} else {
				throw new InvalidArgumentException( "grid position \"{$value}\": expected \"span 4\", \"2 / span 3\" or \"1 / 3\"" );
			}
		}
		if ( count( $parts ) > 2 || ( '' !== $area['span'] && '' !== $area['end'] ) ) {
			throw new InvalidArgumentException( "grid position \"{$value}\": a start with a span or an end" );
		}
		$css = array();
		if ( '' !== $area['start'] ) {
			$css[] = $area['start'];
		}
		if ( '' !== $area['span'] ) {
			$css[] = 'span ' . $area['span'];
		}
		if ( '' !== $area['end'] && ( '' === $area['start'] || '' === $area['span'] ) ) {
			$css[] = $area['end'];
		}
		return $area + array( 'css' => implode( ' / ', $css ) );
	}
}
