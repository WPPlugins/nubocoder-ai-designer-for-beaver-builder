<?php
/**
 * What Beaver Builder needs so the IR's CSS keeps its meaning: BB's auto
 * spacing on phones, its row side padding, node CSS that must beat BB's own
 * selectors on inner elements, breakpoint CSS and the menu's gap. Pure
 * functions over settings and CSS strings (knowledge/gotchas.md).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Bb_Fixes {

	/**
	 * Menu `gap`: BB's Menu has no spacing between items (only link padding);
	 * the design's gap becomes a margin between items. Horizontal menus only
	 * above the width where BB switches to the mobile toggle.
	 *
	 * @param array      $settings The menu's expanded settings.
	 * @param int|string $gap      Pixels.
	 * @return string
	 */
	public static function menu_gap_css( array $settings, $gap ) {
		$gap = (float) $gap;
		if ( isset( $settings['menu_layout'] ) && 'vertical' === $settings['menu_layout'] ) {
			return ".menu.fl-menu-vertical > li + li { margin-top: {$gap}px; }";
		}
		$rule   = ".menu.fl-menu-horizontal > li + li { margin-left: {$gap}px; }";
		$toggle = isset( $settings['mobile_toggle'] ) ? $settings['mobile_toggle'] : 'hamburger';
		if ( 'expanded' === $toggle ) {
			return $rule;
		}
		$global = FLBuilderModel::get_global_settings();
		$sizes  = array(
			'large-mobile'  => (int) $global->large_breakpoint,
			'medium-mobile' => (int) $global->medium_breakpoint,
			'mobile'        => (int) $global->responsive_breakpoint,
		);
		$point  = isset( $settings['mobile_breakpoint'] ) ? $settings['mobile_breakpoint'] : 'mobile';
		if ( 'always' === $point ) {
			return '';
		}
		$px = isset( $sizes[ $point ] ) ? $sizes[ $point ] : $sizes['mobile'];
		return '@media (min-width: ' . ( $px + 1 ) . "px) { {$rule} }";
	}

	/**
	 * BB styles the descendants of some modules with selectors stronger than
	 * the node's own CSS (`.fl-node-x a`): rich-text puts its typography and
	 * color on every descendant (`.fl-node-x.fl-module-rich-text *`), heading
	 * its color on links. So in rules with a selector (not the node's bare
	 * declarations) those properties get `!important`, as a user would add.
	 *
	 * @param string $node_type Module type.
	 * @param string $css       The node's CSS.
	 * @return string
	 */
	public static function win_descendants( $node_type, $css ) {
		$props = array(
			'rich-text' => 'color|font-size|font-weight|font-family|font-style|line-height|letter-spacing|text-transform|text-decoration',
			'heading'   => 'color',
		);
		if ( ! isset( $props[ $node_type ] ) || false === strpos( $css, '{' ) ) {
			return $css;
		}
		$pattern = '/(^|[;{\s])(' . $props[ $node_type ] . ')(\s*:)([^;{}]*?)(\s*)(?=;|$)/';
		return preg_replace_callback(
			'/([^{};]+)\{([^{}]*)\}/',
			function ( $rule ) use ( $pattern ) {
				if ( 0 === strpos( ltrim( $rule[1] ), '@' ) ) {
					return $rule[0];
				}
				$body = preg_replace_callback(
					$pattern,
					function ( $d ) {
						return false !== stripos( $d[4], '!important' ) ? $d[0] : $d[1] . $d[2] . $d[3] . $d[4] . ' !important' . $d[5];
					},
					$rule[2]
				);
				return $rule[1] . '{' . $body . '}';
			},
			$css
		);
	}

	/**
	 * A node's `style@lg/@md/@sm` → `css`, each wrapped in a `@media` rule at
	 * the site's BB breakpoint (Global Settings), largest first so the phone
	 * rule wins.
	 *
	 * @param array $node IR node.
	 * @return string
	 */
	public static function breakpoint_css( array $node ) {
		$by = array();
		foreach ( array( 'lg', 'md', 'sm' ) as $sfx ) {
			$by[ $sfx ] = isset( $node[ "style@{$sfx}" ]['css'] ) ? (string) $node[ "style@{$sfx}" ]['css'] : '';
		}
		return self::at_breakpoints( $by );
	}

	/**
	 * CSS per breakpoint ('lg', 'md', 'sm' => css), each wrapped in a
	 * `@media` rule at the site's BB breakpoint, largest first so the phone
	 * rule wins.
	 */
	public static function at_breakpoints( array $by ): string {
		$global = FLBuilderModel::get_global_settings();
		$sizes  = array(
			'lg' => isset( $global->large_breakpoint ) ? (int) $global->large_breakpoint : 1200,
			'md' => isset( $global->medium_breakpoint ) ? (int) $global->medium_breakpoint : 992,
			'sm' => isset( $global->responsive_breakpoint ) ? (int) $global->responsive_breakpoint : 768,
		);
		$out    = array();
		foreach ( $sizes as $sfx => $px ) {
			$css = isset( $by[ $sfx ] ) ? trim( (string) $by[ $sfx ] ) : '';
			if ( '' !== $css ) {
				$out[] = "@media (max-width: {$px}px) { {$css} }";
			}
		}
		return implode( ' ', $out );
	}

	/**
	 * In CSS, mobile inherits desktop spacing unless a media query changes it.
	 * BB's auto spacing (on by default) instead zeroes row/column side
	 * padding and margins and caps module margins at ≤768px. To keep the IR's
	 * CSS meaning, copy each padding/margin side down to the mobile key when
	 * the IR didn't set one (knowledge/gotchas.md, "Auto spacing").
	 */
	public static function pin_mobile_spacing( array $settings ) {
		foreach ( array( 'padding', 'margin' ) as $field ) {
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$mobile = "{$field}_{$side}_responsive";
				if ( isset( $settings[ $mobile ] ) && '' !== $settings[ $mobile ] ) {
					continue;
				}
				foreach ( array( '_medium', '_large', '' ) as $sfx ) {
					if ( isset( $settings[ "{$field}_{$side}{$sfx}" ] ) && '' !== $settings[ "{$field}_{$side}{$sfx}" ] ) {
						$settings[ $mobile ] = $settings[ "{$field}_{$side}{$sfx}" ];
						if ( ! isset( $settings[ "{$field}_responsive_unit" ] ) && isset( $settings[ "{$field}{$sfx}_unit" ] ) ) {
							$settings[ "{$field}_responsive_unit" ] = $settings[ "{$field}{$sfx}_unit" ];
						}
						break;
					}
				}
			}
		}
		return $settings;
	}

	/**
	 * A row without side padding of its own takes the site's (Global
	 * Settings), which BB's auto spacing drops at ≤768px unless the site sets
	 * a phone value: text would touch the screen edge. Pin the site's side
	 * padding on such a row's phone keys.
	 */
	public static function pin_row_sides( array $settings ) {
		$global = FLBuilderModel::get_global_settings();
		if ( empty( $global->auto_spacing ) ) {
			return $settings;
		}
		foreach ( array( 'left', 'right' ) as $side ) {
			$mobile = "padding_{$side}_responsive";
			$site   = isset( $global->{"row_padding_{$side}"} ) ? (string) $global->{"row_padding_{$side}"} : '';
			$site_m = isset( $global->{"row_padding_{$side}_responsive"} ) ? (string) $global->{"row_padding_{$side}_responsive"} : '';
			if ( ( isset( $settings[ $mobile ] ) && '' !== $settings[ $mobile ] ) || '' !== $site_m || '' === $site ) {
				continue;
			}
			$settings[ $mobile ] = $site;
			if ( ! isset( $settings['padding_responsive_unit'] ) ) {
				$settings['padding_responsive_unit'] = isset( $global->row_padding_unit ) ? $global->row_padding_unit : 'px';
			}
		}
		return $settings;
	}

	/**
	 * A module centered by its own CSS (`max-width` + auto side margins) sits in
	 * BB's flex column, where auto margins turn off stretching: the module
	 * shrinks to its content (an accordion changes width as items open).
	 * `width: 100%` first keeps it at its max-width; a width of its own wins.
	 *
	 * @param string $node_type Node type.
	 * @param string $css       Its own node CSS.
	 */
	private static function centered_width_css( string $node_type, string $css ): string {
		if ( in_array( $node_type, array( 'row', 'column', 'column-group' ), true ) || false === stripos( $css, 'max-width' ) ) {
			return $css;
		}
		// The node's own declarations: drop nested blocks.
		$top = $css;
		do {
			$top = preg_replace( '/\{[^{}]*\}/', ';', $top, -1, $count );
		} while ( $count && null !== $top );
		$top  = (string) $top;
		$auto = preg_match( '/(?:^|;)\s*margin-(?:left|right)\s*:\s*auto\b/i', $top )
			|| preg_match( '/(?:^|;)\s*margin(?:-inline)?\s*:\s*[^;]*\bauto\b/i', $top );
		if ( ! $auto
			|| ! preg_match( '/(?:^|;)\s*max-width\s*:/i', $top )
			|| preg_match( '/(?:^|;)\s*width\s*:/i', $top ) ) {
			return $css;
		}
		return 'width: 100%; ' . $css;
	}

	/**
	 * Node CSS a module type needs so the IR's style keeps its meaning,
	 * put before the node's own CSS.
	 *
	 * @param string $node_type Module slug.
	 * @param array  $node      The IR node.
	 * @param array  $settings  Its settings so far.
	 * @param string $css       Its own node CSS.
	 * @throws InvalidArgumentException A bad link color.
	 */
	public static function module_css( string $node_type, array $node, array $settings, string $css ): string {
		$css = self::centered_width_css( $node_type, $css );
		// An icon module sits in a line box of the theme's body text, ~5px
		// taller than the glyph; line-height 0 makes it the glyph's size
		// (knowledge/gotchas.md). Not with text next to the icon.
		if ( 'icon' === $node_type && empty( $node['text'] ) ) {
			// Square glyph box (as icon sets drawn on a square, e.g. SVG icons),
			// unless it's a badge (bg), which BB sizes itself.
			$square = empty( $node['style']['bg'] ) ? ' i { width: 1em; text-align: center; }' : '';
			$css    = trim( 'line-height: 0;' . $square . ' ' . $css );
		}
		// Rich-text links: BB colors every descendant of the module with a
		// strong selector (`.fl-node-x.fl-module-rich-text *`), so link colors
		// need !important to win.
		if ( 'rich-text' === $node_type ) {
			$links = array();
			if ( isset( $node['style']['link_color'] ) ) {
				$links[] = 'a { color: ' . NBAI_Css_Value::css_color( $node['style']['link_color'] ) . ' !important; }';
			}
			if ( isset( $node['style']['link_hover_color'] ) ) {
				$links[] = 'a:hover { color: ' . NBAI_Css_Value::css_color( $node['style']['link_hover_color'] ) . ' !important; }';
			}
			$css = trim( implode( ' ', $links ) . ' ' . $css );
		}
		// BB Global Styles' focus outline (2px, offset 2px) uses :focus, so a mouse
		// click on an accordion/tab label draws it tight around the text; keep it
		// for the keyboard (:focus-visible) only.
		if ( 'accordion' === $node_type ) {
			$css = trim( '.fl-accordion-button:focus:not(:focus-visible) { outline: none; } ' . $css );
		} elseif ( 'tabs' === $node_type ) {
			$css = trim( '.fl-tabs-label:focus:not(:focus-visible) { outline: none; } ' . $css );
		}
		if ( 'menu' === $node_type ) {
			// BB makes .fl-menu a size container (for menus under 250px), so it
			// adds no width to a box that sizes to its content (a footer
			// column, logo + menu in a row): the links wrap to nothing.
			$menu = '.fl-menu { container-type: normal !important; }';
			$all  = array_replace( $settings, isset( $node['settings'] ) ? (array) $node['settings'] : array() );
			// BB's invisible 1px separators between items (also in dropdowns)
			// would add to the design's spacing; kept when they are shown.
			if ( ! isset( $all['show_separator'] ) || 'yes' !== $all['show_separator'] ) {
				$menu .= ' .menu li { border-top-width: 0 !important; border-left-width: 0 !important; }';
			}
			if ( isset( $node['style']['gap'] ) ) {
				$menu .= ' ' . self::menu_gap_css( $all, $node['style']['gap'] );
			}
			$css = trim( $menu . ' ' . $css );
		}
		return $css;
	}
}
