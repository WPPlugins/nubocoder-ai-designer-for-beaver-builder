<?php
/**
 * Style keys that BB has no setting for, turned into node CSS by the plugin
 * itself: every value is validated (lengths, colors, numbers, fixed words),
 * so no CSS of the request's own reaches a template. What these keys can't
 * express goes in the user's Additional CSS (the Skill writes that file).
 *
 * Keys (any node unless noted; also in style@lg/@md/@sm):
 *   text_wrap   balance|pretty|nowrap|wrap
 *   nowrap      true                      white-space: nowrap
 *   clamp       1–20                      cut the text after N lines
 *   grow        true                      flex-grow: 1 (fills a box or column)
 *   flex        "none"|"auto"|"1"|"0 0 240px"  (modules; a box has its own "flex")
 *   push        top|bottom|left|right|x   margin auto on that side (button at a card's bottom)
 *   order       integer                   flex/grid order (reorder on phones)
 *   position    relative|absolute|fixed|sticky|static
 *   offset      { top, right, bottom, left } lengths
 *   z           integer                   z-index
 *   rotate      "1.5deg"                  transform: rotate()
 *   opacity     0–1
 *   clip        "polygon(0 48px, 100% 0, 100% 100%, 0 100%)"  (rows clip their background)
 *   hover       { color, bg, border_color, shadow, lift, scale }  (box and modules)
 *   dividers    { color, width, side }    lines between a box's children (box)
 *   p_margin    "0" or a margin shorthand  margins of the paragraphs (rich-text)
 *   link_weight 100–900                   links' font weight (rich-text)
 *   list        { style, gap, indent }    lists inside the text (rich-text)
 *   icon_size   length                    the button's icon (button)
 *   tight_line  true                      line-height 0 around a button or icon in a text column
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Style_Css {

	/** Key => node types it is limited to (null: any). */
	const KEYS = array(
		'text_wrap'   => null,
		'nowrap'      => null,
		'clamp'       => null,
		'grow'        => null,
		'flex'        => null,
		'push'        => null,
		'order'       => null,
		'position'    => null,
		'offset'      => null,
		'z'           => null,
		'rotate'      => null,
		'opacity'     => null,
		'clip'        => null,
		'hover'       => null,
		'dividers'    => array( 'box' ),
		'p_margin'    => array( 'rich-text' ),
		'link_weight' => array( 'rich-text' ),
		'list'        => array( 'rich-text' ),
		'icon_size'   => array( 'button' ),
		'tight_line'  => null,
	);

	/** Whether NBAI_Style should leave this key to css(). */
	public static function handles( string $node_type, string $key ): bool {
		if ( ! array_key_exists( $key, self::KEYS ) ) {
			return false;
		}
		// A box lays out "flex" itself (NBAI_Box_Layout).
		return ! ( 'flex' === $key && 'box' === $node_type );
	}

	/**
	 * The node CSS for one style object (declarations for the node, nested
	 * rules for its parts), or '' when it has none of these keys.
	 *
	 * @param string $node_type   Row, column or module type.
	 * @param array  $style       The IR style (style or style@<bp>).
	 * @param bool   $breakpoint  Whether this is a style@<bp> (dividers reset the other side).
	 * @param array  $base_style  The node's base style (dividers read its direction).
	 * @return string
	 * @throws InvalidArgumentException With the key in the message.
	 */
	public static function css( string $node_type, array $style, bool $breakpoint = false, array $base_style = array() ): string {
		$decl  = array();
		$rules = array();
		foreach ( $style as $key => $value ) {
			if ( ! self::handles( $node_type, (string) $key ) ) {
				continue;
			}
			$only = self::KEYS[ $key ];
			if ( $only && ! in_array( $node_type, $only, true ) ) {
				throw new InvalidArgumentException( "style \"{$key}\" is for " . implode( ', ', $only ) . " only, not {$node_type}" );
			}
			try {
				self::one( $node_type, (string) $key, $value, $decl, $rules, $breakpoint, $base_style + $style );
			} catch ( InvalidArgumentException $e ) {
				throw new InvalidArgumentException( "style \"{$key}\": " . $e->getMessage() );
			}
		}
		$css = $decl ? implode( ' ', $decl ) : '';
		foreach ( $rules as $selector => $body ) {
			$css .= ' ' . $selector . ' { ' . implode( ' ', $body ) . ' }';
		}
		return trim( $css );
	}

	/**
	 * The CSS of each key apart: key => css (css() of that key alone), so a
	 * patch can replace one key's CSS and keep the others (segment()).
	 */
	public static function by_key( string $node_type, array $style, bool $breakpoint = false, array $base_style = array() ): array {
		$out = array();
		foreach ( $style as $key => $value ) {
			if ( self::handles( $node_type, (string) $key ) ) {
				$css = self::css( $node_type, array( $key => $value ), $breakpoint, $base_style + $style );
				if ( '' !== $css ) {
					$out[ $key ] = $css;
				}
			}
		}
		return $out;
	}

	/** CSS the plugin wrote, marked with what wrote it: "/*nbai:<name>*\/ … /*\/nbai:<name>*\/". */
	public static function segment( string $name, string $css ): string {
		$css = trim( $css );
		return '' === $css ? '' : "/*nbai:{$name}*/ {$css} /*/nbai:{$name}*/";
	}

	/**
	 * A node's CSS after a patch: the new CSS's segments replace the stored
	 * ones of the same name (others stay), the rest of the stored CSS (the
	 * user's own, written in BB) stays, and new unmarked CSS is added once.
	 */
	public static function merge( string $stored, string $new ): string {
		preg_match_all( '#/\*nbai:([\w@-]+)\*/.*?/\*/nbai:\1\*/#s', $new, $m, PREG_SET_ORDER );
		$rest = trim( (string) preg_replace( '#/\*nbai:([\w@-]+)\*/.*?/\*/nbai:\1\*/#s', '', $new ) );
		foreach ( $m as $seg ) {
			$stored = (string) preg_replace( '#\s*/\*nbai:' . preg_quote( $seg[1], '#' ) . '\*/.*?/\*/nbai:' . preg_quote( $seg[1], '#' ) . '\*/#s', '', $stored );
		}
		$out = trim( $stored );
		foreach ( $m as $seg ) {
			$out .= ' ' . $seg[0];
		}
		if ( '' !== $rest && false === strpos( $out, $rest ) ) {
			$out .= ' ' . $rest;
		}
		return trim( $out );
	}

	private static function one( string $type, string $key, $value, array &$decl, array &$rules, bool $breakpoint, array $style ): void {
		switch ( $key ) {
			case 'text_wrap':
				$decl[] = 'text-wrap: ' . NBAI_Css_Value::choice( $value, array( 'balance', 'pretty', 'nowrap', 'wrap' ) ) . ';';
				return;
			case 'nowrap':
				$decl[] = true === $value ? 'white-space: nowrap;' : 'white-space: normal;';
				return;
			case 'clamp':
				$n      = self::int( $value, 1, 20 );
				$decl[] = "display: -webkit-box; -webkit-line-clamp: {$n}; -webkit-box-orient: vertical; overflow: hidden;";
				return;
			case 'grow':
				$decl[] = true === $value ? 'flex-grow: 1;' : 'flex-grow: 0;';
				return;
			case 'flex':
				$decl[] = 'flex: ' . self::flex( $value ) . ';';
				return;
			case 'push':
				$sides = 'x' === $value ? array( 'left', 'right' ) : array( NBAI_Css_Value::choice( $value, array( 'top', 'bottom', 'left', 'right', 'x' ) ) );
				foreach ( $sides as $side ) {
					$decl[] = "margin-{$side}: auto !important;"; // BB writes every module's margins.
				}
				return;
			case 'order':
				$decl[] = 'order: ' . self::int( $value, -99, 99 ) . ';';
				return;
			case 'position':
				$decl[] = 'position: ' . NBAI_Css_Value::choice( $value, array( 'relative', 'absolute', 'fixed', 'sticky', 'static' ) ) . ';';
				return;
			case 'offset':
				if ( ! is_array( $value ) || ! $value || array_diff( array_keys( $value ), array( 'top', 'right', 'bottom', 'left' ) ) ) {
					throw new InvalidArgumentException( 'an object with top, right, bottom and/or left' );
				}
				foreach ( $value as $side => $length ) {
					$decl[] = "{$side}: " . self::length( $length ) . ';';
				}
				return;
			case 'z':
				$decl[] = 'z-index: ' . self::int( $value, -10, 9999 ) . ';';
				return;
			case 'rotate':
				$decl[] = 'transform: rotate(' . self::angle( $value ) . ');';
				return;
			case 'opacity':
				$decl[] = 'opacity: ' . self::fraction( $value ) . ';';
				return;
			case 'clip':
				$clip = 'clip-path: ' . self::polygon( $value ) . ';';
				$part = array(
					'row'    => '.fl-row-content-wrap',
					'column' => '.fl-col-content',
				);
				if ( isset( $part[ $type ] ) ) {
					$rules[ $part[ $type ] ][] = $clip;
				} else {
					$decl[] = $clip;
				}
				return;
			case 'hover':
				self::hover( $type, $value, $decl, $rules );
				return;
			case 'dividers':
				self::dividers( $value, $rules, $breakpoint, $style );
				return;
			case 'p_margin':
				$rules['p'][] = 'margin: ' . self::lengths( $value ) . ';';
				return;
			case 'link_weight':
				$rules['a'][] = 'font-weight: ' . self::int( $value, 100, 900 ) . ' !important;';
				return;
			case 'list':
				self::list_css( $value, $rules );
				return;
			case 'icon_size':
				$rules['.fl-button-icon'][] = 'font-size: ' . self::length( $value ) . ' !important;';
				return;
			case 'tight_line':
				$decl[] = true === $value ? 'line-height: 0;' : 'line-height: normal;';
				return;
		}
	}

	/** Hover state with a short transition; lift moves it up, scale grows it. */
	private static function hover( string $type, $value, array &$decl, array &$rules ): void {
		if ( in_array( $type, array( 'row', 'column' ), true ) ) {
			throw new InvalidArgumentException( 'on a box or a module (put the row\'s content in a box)' );
		}
		$allowed = array( 'color', 'bg', 'border_color', 'shadow', 'lift', 'scale' );
		if ( ! is_array( $value ) || ! $value || array_diff( array_keys( $value ), $allowed ) ) {
			throw new InvalidArgumentException( 'an object with ' . implode( ', ', $allowed ) );
		}
		$body = array();
		if ( isset( $value['color'] ) ) {
			$body[] = 'color: ' . NBAI_Css_Value::css_color( $value['color'] ) . ';';
		}
		if ( isset( $value['bg'] ) ) {
			$body[] = 'background-color: ' . NBAI_Css_Value::css_color( $value['bg'] ) . ';';
		}
		if ( isset( $value['border_color'] ) ) {
			$body[] = 'border-color: ' . NBAI_Css_Value::css_color( $value['border_color'] ) . ';';
		}
		if ( isset( $value['shadow'] ) ) {
			$body[] = 'box-shadow: ' . self::shadow( $value['shadow'] ) . ';';
		}
		$transform = array();
		if ( isset( $value['lift'] ) ) {
			$transform[] = 'translateY(-' . ltrim( self::length( $value['lift'] ), '-' ) . ')';
		}
		if ( isset( $value['scale'] ) ) {
			$scale = (float) NBAI_Css_Value::number( $value['scale'] );
			if ( $scale < 0.5 || $scale > 2 ) {
				throw new InvalidArgumentException( 'scale between 0.5 and 2' );
			}
			$transform[] = 'scale(' . NBAI_Css_Value::number( $value['scale'] ) . ')';
		}
		if ( $transform ) {
			$body[] = 'transform: ' . implode( ' ', $transform ) . ';';
		}
		$decl[]           = 'transition: color .2s, background-color .2s, border-color .2s, box-shadow .2s, transform .2s;';
		$rules['&:hover'] = array_merge( $rules['&:hover'] ?? array(), $body );
	}

	/** Lines between a box's children: left of each one after the first in a row, top in a column. */
	private static function dividers( $value, array &$rules, bool $breakpoint, array $style ): void {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'color', 'width', 'side' ) ) ) {
			throw new InvalidArgumentException( 'an object with color, width and side (left or top)' );
		}
		$side  = isset( $value['side'] ) ? NBAI_Css_Value::choice( $value['side'], array( 'left', 'top', 'none' ) )
			: ( isset( $style['direction'] ) && 'column' === $style['direction'] ? 'top' : 'left' );
		$body  = array();
		$width = isset( $value['width'] ) ? self::length( $value['width'] ) : '1px';
		if ( $breakpoint || 'none' === $side ) {
			// This breakpoint's lines replace the larger one's.
			$body[] = 'border-left-width: 0; border-top-width: 0;';
		}
		if ( 'none' !== $side ) {
			if ( empty( $value['color'] ) ) {
				throw new InvalidArgumentException( 'needs "color"' );
			}
			$body[] = "border-{$side}: {$width} solid " . NBAI_Css_Value::css_color( $value['color'] ) . ';';
		}
		$rules['& > * + *'] = $body;
	}

	/** Lists in a text: marker style, space between items, indent. */
	private static function list_css( $value, array &$rules ): void {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'style', 'gap', 'indent' ) ) ) {
			throw new InvalidArgumentException( 'an object with style (none, disc, circle, square, decimal), gap and indent' );
		}
		$list = array( 'margin: 0;' );
		if ( isset( $value['style'] ) ) {
			$list[] = 'list-style: ' . NBAI_Css_Value::choice( $value['style'], array( 'none', 'disc', 'circle', 'square', 'decimal' ) ) . ';';
		}
		$list[]          = 'padding-left: ' . ( isset( $value['indent'] ) ? self::length( $value['indent'] ) : ( isset( $value['style'] ) && 'none' === $value['style'] ? '0' : '1.25em' ) ) . ';';
		$rules['ul, ol'] = $list;
		$rules['li']     = array( 'padding: 0;', 'margin: 0 0 ' . ( isset( $value['gap'] ) ? self::length( $value['gap'] ) : '0' ) . ';' );
	}

	private static function int( $value, int $min, int $max ): int {
		if ( ! ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^-?\d+$/', $value ) ) ) ) {
			throw new InvalidArgumentException( "a whole number from {$min} to {$max}" );
		}
		$n = (int) $value;
		if ( $n < $min || $n > $max ) {
			throw new InvalidArgumentException( "a whole number from {$min} to {$max}" );
		}
		return $n;
	}

	private static function fraction( $value ): string {
		$n = NBAI_Css_Value::number( $value );
		if ( (float) $n < 0 || (float) $n > 1 ) {
			throw new InvalidArgumentException( 'a number from 0 to 1' );
		}
		return $n;
	}

	/** A length ("12px", 0, "1.5em", "50%"). */
	private static function length( $value ): string {
		if ( 0 === $value || '0' === $value ) {
			return '0';
		}
		list( $n, $unit ) = NBAI_Css_Value::length( $value );
		return $n . $unit;
	}

	/** Up to four lengths (a margin shorthand). */
	private static function lengths( $value ): string {
		$parts = preg_split( '/\s+/', trim( (string) $value ) );
		if ( count( $parts ) > 4 ) {
			throw new InvalidArgumentException( 'one to four lengths' );
		}
		return implode( ' ', array_map( array( __CLASS__, 'length' ), $parts ) );
	}

	private static function angle( $value ): string {
		if ( ! preg_match( '/^(-?\d+(?:\.\d+)?)(deg|turn)$/', trim( (string) $value ), $m ) ) {
			throw new InvalidArgumentException( 'an angle like "1.5deg" or "-0.25turn"' );
		}
		return NBAI_Css_Value::number( $m[1] ) . $m[2];
	}

	/** "none", "auto", a grow number, or grow shrink basis. */
	private static function flex( $value ): string {
		$value = trim( (string) $value );
		if ( in_array( $value, array( 'none', 'auto' ), true ) ) {
			return $value;
		}
		$parts = preg_split( '/\s+/', $value );
		if ( 1 === count( $parts ) ) {
			return NBAI_Css_Value::number( $parts[0] );
		}
		if ( 3 === count( $parts ) ) {
			return NBAI_Css_Value::number( $parts[0] ) . ' ' . NBAI_Css_Value::number( $parts[1] ) . ' ' . ( 'auto' === $parts[2] ? 'auto' : self::length( $parts[2] ) );
		}
		throw new InvalidArgumentException( '"none", "auto", a number or "grow shrink basis" ("0 0 240px")' );
	}

	/** polygon( x y, … ) with lengths only. */
	private static function polygon( $value ): string {
		if ( ! preg_match( '/^polygon\((.+)\)$/i', trim( (string) $value ), $m ) ) {
			throw new InvalidArgumentException( 'polygon(x y, x y, …) with lengths or %' );
		}
		$points = array();
		foreach ( explode( ',', $m[1] ) as $point ) {
			$xy = preg_split( '/\s+/', trim( $point ) );
			if ( 2 !== count( $xy ) ) {
				throw new InvalidArgumentException( "point \"{$point}\" needs x and y" );
			}
			$points[] = self::length( $xy[0] ) . ' ' . self::length( $xy[1] );
		}
		if ( count( $points ) < 3 || count( $points ) > 20 ) {
			throw new InvalidArgumentException( '3 to 20 points' );
		}
		return 'polygon(' . implode( ', ', $points ) . ')';
	}

	/** One or more shadows: [inset] x y [blur [spread]] color. */
	private static function shadow( $value ): string {
		if ( 'none' === $value ) {
			return 'none';
		}
		$out = array();
		foreach ( preg_split( '/,(?![^(]*\))/', (string) $value ) as $one ) {
			$tokens = preg_split( '/\s+(?![^(]*\))/', trim( $one ) );
			$inset  = 'inset' === $tokens[0] ? array_shift( $tokens ) . ' ' : '';
			$color  = array_pop( $tokens );
			if ( count( $tokens ) < 2 || count( $tokens ) > 4 ) {
				throw new InvalidArgumentException( 'shadow as "x y blur spread color" (blur and spread optional)' );
			}
			$out[] = $inset . implode( ' ', array_map( array( __CLASS__, 'length' ), $tokens ) ) . ' ' . NBAI_Css_Value::css_color( $color );
		}
		return implode( ', ', $out );
	}
}
