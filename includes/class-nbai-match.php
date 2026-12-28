<?php
/**
 * Compares two measurements of a page (NBAIMeasure.fingerprint() of the
 * design and of the BB template): pairs every text, button, image, icon,
 * border and line and reports the differences. The measuring runs in a
 * browser (assets/measure-core.js); this only matches the results.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Match {

	/**
	 * Matches items and lists differences.
	 *
	 * @return array { rows: [ {key, status, delta, notes} ], max_delta, matched, missing, extra }
	 */
	public static function diff( array $data, $tolerance ) {
		$design = $data['design']['items'];
		$page   = $data['page']['items'];
		$rows   = array();
		$max    = 0;

		// Same content first: items with the same key (a text, an image file,
		// an icon, "border"…) pair nearest first, so one extra copy early on
		// doesn't shift the pairs after it (keys are numbered "#2"… in page
		// order). Then leftover images, icons, borders and lines by position
		// (an image under another file name, an SVG icon drawn as Font Awesome).
		$pairs  = self::pair_same_key( $design, $page );
		$pairs += self::pair_by_position( array_diff_key( $design, $pairs ), array_diff_key( $page, array_flip( $pairs ) ) );

		foreach ( $design as $key => $d ) {
			if ( ! isset( $pairs[ $key ] ) ) {
				$rows[] = array(
					'key'    => $key,
					'status' => 'missing',
					'delta'  => null,
					'notes'  => 'not on the page',
					'y'      => self::top_of( $d ),
				);
				continue;
			}
			$p     = $page[ $pairs[ $key ] ];
			$notes = array();
			$delta = 0;
			foreach ( array( 'box', 'ink' ) as $box ) {
				if ( isset( $d[ $box ], $p[ $box ] ) ) {
					$dd    = array_map(
						function ( $a, $b ) {
							return $b - $a;
						},
						$d[ $box ],
						$p[ $box ]
					);
					$delta = max( $delta, max( array_map( 'abs', $dd ) ) );
					if ( max( array_map( 'abs', $dd ) ) > $tolerance ) {
						$notes[] = sprintf( '%s Δx%+d Δy%+d Δw%+d Δh%+d', $box, $dd[0], $dd[1], $dd[2], $dd[3] );
					}
				}
			}
			foreach ( array( 'font', 'color', 'bg', 'radius', 'size', 'line' ) as $prop ) {
				if ( isset( $d[ $prop ], $p[ $prop ] ) && $d[ $prop ] !== $p[ $prop ] && ! ( 'font' === $prop && self::same_font( $d[ $prop ], $p[ $prop ] ) ) ) {
					$notes[] = "{$prop} {$d[ $prop ]} → {$p[ $prop ]}";
				}
			}
			$max    = max( $max, $delta );
			$rows[] = array(
				'key'    => $pairs[ $key ] === $key ? $key : "{$key} = {$pairs[ $key ]}",
				'status' => $notes ? 'off' : 'ok',
				'delta'  => $delta,
				'notes'  => implode( '; ', $notes ),
				'y'      => self::top_of( $d ),
			);
		}
		foreach ( array_diff_key( $page, array_flip( $pairs ) ) as $key => $p ) {
			$rows[] = array(
				'key'    => $key,
				'status' => 'extra',
				'delta'  => null,
				'notes'  => 'not in the design',
				'y'      => self::top_of( $p ),
			);
		}

		$count = array_count_values( array_column( $rows, 'status' ) );
		return array(
			'rows'          => $rows,
			'max_delta'     => $max,
			'ok'            => isset( $count['ok'] ) ? $count['ok'] : 0,
			'off'           => isset( $count['off'] ) ? $count['off'] : 0,
			'missing'       => isset( $count['missing'] ) ? $count['missing'] : 0,
			'extra'         => isset( $count['extra'] ) ? $count['extra'] : 0,
			'height_design' => $data['design']['height'],
			'height_page'   => $data['page']['height'],
		);
	}

	/** An item's top (page y), from its box or its ink. */
	public static function top_of( array $item ) {
		$box = isset( $item['box'] ) ? $item['box'] : ( isset( $item['ink'] ) ? $item['ink'] : array( 0, 0 ) );
		return (int) round( $box[1] );
	}

	/**
	 * The vertical shift of a row that is only moved up or down (right size
	 * and x, nothing else off; its cause is above it), or null.
	 *
	 * @return int|null
	 */
	public static function shift_of( array $row, $tolerance = 2 ) {
		if ( 'off' !== $row['status']
			|| ! preg_match_all( '/(?:box|ink) Δx([+-]\d+) Δy([+-]\d+) Δw([+-]\d+) Δh([+-]\d+)/', $row['notes'], $m, PREG_SET_ORDER )
			|| preg_replace( '/(?:box|ink) Δx[+-]\d+ Δy[+-]\d+ Δw[+-]\d+ Δh[+-]\d+(; )?/', '', $row['notes'] ) !== '' ) {
			return null;
		}
		foreach ( $m as $box ) {
			if ( max( abs( (int) $box[1] ), abs( (int) $box[3] ), abs( (int) $box[4] ) ) > $tolerance ) {
				return null;
			}
		}
		return (int) $m[0][2];
	}

	/**
	 * One line of counts: "— 1195px: 74 ok, 199 off (132 only moved by a
	 * shift above), …". Moved rows are counted in off.
	 */
	public static function summary( array $diff, $width, $tolerance = 2 ) {
		$moved = self::moved_count( $diff, $tolerance );
		return sprintf(
			'— %dpx: %d ok, %d off%s, %d missing, %d extra; max Δ %dpx; height %d → %d',
			$width,
			$diff['ok'],
			$diff['off'],
			$moved ? sprintf( ' (%d only moved by a shift above)', $moved ) : '',
			$diff['missing'],
			$diff['extra'],
			$diff['max_delta'],
			$diff['height_design'],
			$diff['height_page']
		);
	}

	/**
	 * How much a line moves what is below it: its largest height change, or
	 * its own y change beyond the offset carried from above. Null when it is
	 * missing or extra (size unknown).
	 *
	 * @return int|null
	 */
	private static function change_of( $notes, $level ) {
		if ( ! preg_match_all( '/Δy([+-]\d+) Δw[+-]\d+ Δh([+-]\d+)/', $notes, $m, PREG_SET_ORDER ) ) {
			return null;
		}
		$size = 0;
		foreach ( $m as $box ) {
			$size = max( $size, abs( (int) $box[2] ), abs( (int) $box[1] - $level ) );
		}
		return $size;
	}

	/** How many "off" rows are only moved vertically (see shift_of()). */
	public static function moved_count( array $diff, $tolerance = 2 ) {
		$n = 0;
		foreach ( $diff['rows'] as $row ) {
			if ( null !== self::shift_of( $row, $tolerance ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * The differences of diff() as few lines as possible, top to bottom: each
	 * with its y, consecutive items with the same notes (one shift carried down
	 * the page, the same wrong font…) on one line with their count, items
	 * only moved vertically as one "moved" line, at most $max lines.
	 *
	 * @return string[]
	 */
	public static function brief( array $diff, $max = 25, $tolerance = 2 ) {
		$rows = array_values(
			array_filter(
				$diff['rows'],
				function ( $row ) {
					return 'ok' !== $row['status'];
				}
			)
		);
		usort(
			$rows,
			function ( $a, $b ) {
				return $a['y'] - $b['y'];
			}
		);
		$groups = array();
		foreach ( $rows as $row ) {
			$sign  = $row['status'] . '|' . preg_replace( '/^(box|ink) /', '', $row['notes'] );
			$shift = self::shift_of( $row, $tolerance );
			if ( null !== $shift ) {
				$sign = 'shift';
			}
			$last = count( $groups ) - 1;
			// A shift that grows by more than the tolerance starts a new line: a new cause.
			$same = $last >= 0 && $groups[ $last ]['sign'] === $sign
				&& ( 'shift' !== $sign || abs( $shift - end( $groups[ $last ]['dy'] ) ) <= $tolerance );
			if ( $same ) {
				++$groups[ $last ]['n'];
				$groups[ $last ]['to']   = $row['key'];
				$groups[ $last ]['y_to'] = $row['y'];
				$groups[ $last ]['dy'][] = $shift;
				continue;
			}
			$groups[] = array(
				'sign' => $sign,
				'row'  => $row,
				'n'    => 1,
				'to'   => '',
				'dy'   => array( $shift ),
				'y_to' => $row['y'],
			);
		}
		$lines = array();
		$cause = null;
		$level = 0;   // The vertical offset carried down to this point.
		$prev  = 0;   // The y of the line above.
		foreach ( array_slice( $groups, 0, $max ) as $g ) {
			$key = mb_substr( $g['row']['key'], 0, 36 );
			if ( 'shift' === $g['sign'] ) {
				$jump = min( $g['dy'] ) - $level;
				// The line above explains the jump only if it changes by about as much.
				$size = $cause ? self::change_of( $cause['row']['notes'], $level ) : null;
				if ( $cause && ( null === $size || abs( abs( $jump ) - $size ) <= $tolerance + 1 ) ) {
					$why = 'likely cause: y' . $cause['row']['y'] . ' ' . mb_substr( $cause['row']['key'], 0, 24 );
				} elseif ( abs( $jump ) > $tolerance ) {
					$why = sprintf( 'a %+dpx jump between y%d and y%d: spacing (padding, margin, gap) or a part compare doesn\'t measure', $jump, $prev, $g['row']['y'] );
				} else {
					$why = 'the cause is above';
				}
				$lines[] = sprintf( '  y%-6d moved   ×%-3d %s%s: only Δy, %+d…%+d (%s)', $g['row']['y'], $g['n'], $key, $g['n'] > 1 ? ' … ' . mb_substr( $g['to'], 0, 24 ) : '', min( $g['dy'] ), max( $g['dy'] ), $why );
				$level   = max( $g['dy'] );
				$cause   = null;
				$prev    = $g['y_to'];
				continue;
			}
			// The nearest line above a shift that changes a height or a y.
			if ( preg_match( '/Δy[+-][1-9]|Δh[+-][1-9]|font /', $g['row']['notes'] ) || 'missing' === $g['row']['status'] || 'extra' === $g['row']['status'] ) {
				$cause = $g;
			}
			$prev    = $g['y_to'];
			$lines[] = $g['n'] > 1
				? sprintf( '  y%-6d %-7s ×%-3d %s … %s: %s', $g['row']['y'], $g['row']['status'], $g['n'], $key, mb_substr( $g['to'], 0, 24 ), $g['row']['notes'] )
				: sprintf( '  y%-6d %-7s      %s: %s', $g['row']['y'], $g['row']['status'], $key, $g['row']['notes'] );
		}
		if ( count( $groups ) > $max ) {
			$lines[] = sprintf( '  … %d more lines (--max=<n> for more)', count( $groups ) - $max );
		}
		return $lines;
	}

	/**
	 * Pairs items whose keys are the same without their "#n" number, nearest
	 * first (position, and size for borders and lines).
	 *
	 * @return array Design key => page key.
	 */
	public static function pair_same_key( array $design, array $page ) {
		$base   = function ( $key ) {
			return preg_replace( '/ #\d+$/', '', $key );
		};
		$groups = array();
		foreach ( $page as $pk => $p ) {
			$groups[ $base( $pk ) ][] = $pk;
		}
		$distances = array();
		foreach ( $design as $dk => $d ) {
			foreach ( isset( $groups[ $base( $dk ) ] ) ? $groups[ $base( $dk ) ] : array() as $pk ) {
				$a    = self::box_of( $d );
				$b    = self::box_of( $page[ $pk ] );
				$dist = $a && $b ? max( array_map( 'abs', array( $a[0] - $b[0], $a[1] - $b[1], $a[2] - $b[2], $a[3] - $b[3] ) ) ) : 0;
				// Borders and lines say nothing but where they are: far apart
				// they are different ones (missing + extra), not one "off".
				if ( $dist > 64 && preg_match( '/^(border|[hv]line)( |$)/', $dk ) ) {
					continue;
				}
				// Same number in page order wins a tie.
				$distances[] = array( $dist, $dk === $pk ? 0 : 1, $dk, $pk );
			}
		}
		sort( $distances );
		$pairs = array();
		$taken = array();
		foreach ( $distances as list( , , $dk, $pk ) ) {
			if ( ! isset( $pairs[ $dk ] ) && ! isset( $taken[ $pk ] ) ) {
				$pairs[ $dk ] = $pk;
				$taken[ $pk ] = true;
			}
		}
		return $pairs;
	}

	public static function box_of( array $item ) {
		return isset( $item['box'] ) ? $item['box'] : ( isset( $item['ink'] ) ? $item['ink'] : null );
	}

	/**
	 * Pairs unmatched images with images, icons with icons, borders with
	 * borders and lines with lines of the same direction, nearest box first,
	 * within 16px (borders and lines: also by size).
	 *
	 * @return array Design key => page key.
	 */
	public static function pair_by_position( array $design, array $page ) {
		$kind      = function ( $key ) {
			return preg_match( '/^(img|icon|border|[hv]line)( |$)/', $key, $m ) ? $m[1] : null;
		};
		$distances = array();
		foreach ( $design as $dk => $d ) {
			foreach ( $page as $pk => $p ) {
				if ( $kind( $dk ) && $kind( $dk ) === $kind( $pk ) && isset( $d['box'], $p['box'] ) ) {
					$dist = max( abs( $d['box'][0] - $p['box'][0] ), abs( $d['box'][1] - $p['box'][1] ) );
					if ( preg_match( '/^(border|[hv]line)( |$)/', $dk ) ) {
						$dist = max( $dist, abs( $d['box'][2] - $p['box'][2] ), abs( $d['box'][3] - $p['box'][3] ) );
					}
					if ( $dist <= 16 ) {
						$distances[] = array( $dist, $dk, $pk );
					}
				}
			}
		}
		sort( $distances );
		$pairs = array();
		foreach ( $distances as list( $dist, $dk, $pk ) ) {
			if ( ! isset( $pairs[ $dk ] ) && ! in_array( $pk, $pairs, true ) ) {
				$pairs[ $dk ] = $pk;
			}
		}
		return $pairs;
	}

	/**
	 * Fonts match when family, weight and size match and line heights are
	 * within 1px ("normal" can't be stored in BB; 1.2 is used instead).
	 */
	public static function same_font( $a, $b ) {
		$pa = explode( '/', $a );
		$pb = explode( '/', $b );
		if ( $pa[0] !== $pb[0] ) {
			return false;
		}
		if ( 'normal' === $pa[1] || 'normal' === $pb[1] ) {
			return true;
		}
		return abs( (float) $pa[1] - (float) $pb[1] ) <= 1;
	}
}
