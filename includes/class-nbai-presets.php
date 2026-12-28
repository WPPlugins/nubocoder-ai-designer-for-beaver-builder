<?php
/**
 * Module presets: the node-CSS recipes of docs/STYLE-MAP.md ("Matching a
 * design's look", "Phone width") as named, parameterized expansions, so the IR
 * says `"preset": {"underline": {"active": "#1d4ed8"}}` instead of carrying the
 * CSS. Each preset gives module settings, IR style keys and CSS; the module's
 * own keys win, and its own `css` comes after the presets'.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Presets {

	/**
	 * Preset name => [module type, default params, builder]. A builder takes
	 * the params and returns [ settings, style, css ].
	 */
	public static function all() {
		return array(
			'underline'   => array(
				'tabs',
				array(
					'line'   => '#e5e7eb',
					'active' => '#1d4ed8',
					'width'  => 2,
				),
				array( __CLASS__, 'underline' ),
			),
			'phone-tabs'  => array(
				'tabs',
				array(
					'padding'    => '10px 15px',
					'breakpoint' => 768,
				),
				array( __CLASS__, 'phone_tabs' ),
			),
			'cards'       => array(
				'pricing-table',
				array(
					'gap'             => 24,
					'padding'         => 32,
					'border'          => '#e5e7eb',
					'radius'          => 16,
					'title_gap'       => 12,
					'duration'        => 'font-size: 14px; line-height: 17px; font-weight: 400; color: #6b7280;',
					'duration_margin' => '4px 0 24px',
					'features_margin' => '0 0 28px',
					'feature_padding' => '8px 0',
					'icon_gap'        => 10,
				),
				array( __CLASS__, 'cards' ),
			),
			'phone-stack' => array(
				'pricing-table',
				array(
					'gap'        => 16,
					'padding'    => 24,
					'price_size' => null,
					'breakpoint' => 768,
				),
				array( __CLASS__, 'phone_stack' ),
			),
			'plain'       => array(
				'testimonials',
				array(
					'max_width' => 720,
					'who'       => null,
					'dots_gap'  => 24,
					'dot'       => '#cbd5e1',
					'active'    => '#1d4ed8',
				),
				array( __CLASS__, 'plain' ),
			),
			'lines'       => array(
				'accordion',
				array(
					'color'      => '#e5e7eb',
					'icon_color' => null,
					'icon_size'  => null,
				),
				array( __CLASS__, 'lines' ),
			),
			'cover'       => array(
				'photo',
				array(
					'height'       => 200,
					'phone_height' => null,
					'breakpoint'   => 768,
				),
				array( __CLASS__, 'cover' ),
			),
			'cropped'     => array( 'gallery', array( 'height' => 200 ), array( __CLASS__, 'cropped' ) ),
		);
	}

	/**
	 * Applies a module's presets.
	 *
	 * @param array  $item  IR module with "preset": a name, a list of names,
	 *                      or { name: params }.
	 * @param string $where Path for errors.
	 * @return array [ item without "preset", errors ]
	 */
	public static function apply( array $item, $where ) {
		$errors = array();
		$spec   = $item['preset'];
		unset( $item['preset'] );
		if ( is_string( $spec ) ) {
			$spec = array( $spec => array() );
		} elseif ( is_array( $spec ) && array_keys( $spec ) === range( 0, count( $spec ) - 1 ) ) {
			$spec = array_fill_keys( $spec, array() );
		}
		if ( ! is_array( $spec ) ) {
			return array( $item, array( "{$where}.preset: a name, a list of names, or { name: params }" ) );
		}

		$all      = self::all();
		$settings = array();
		$style    = array();
		$css      = array();
		foreach ( $spec as $name => $params ) {
			if ( ! isset( $all[ $name ] ) || $all[ $name ][0] !== $item['type'] ) {
				$have     = array_keys(
					array_filter(
						$all,
						function ( $p ) use ( $item ) {
							return $p[0] === $item['type'];
						}
					)
				);
				$errors[] = "{$where}.preset: no preset \"{$name}\" for {$item['type']}" . ( $have ? ' (have: ' . implode( ', ', $have ) . ')' : '' );
				continue;
			}
			list( , $defaults, $builder ) = $all[ $name ];
			$unknown                      = array_diff( array_keys( (array) $params ), array_keys( $defaults ) );
			if ( $unknown ) {
				$errors[] = "{$where}.preset.{$name}: unknown parameter \"" . implode( '", "', $unknown ) . '" (' . implode( ', ', array_keys( $defaults ) ) . ')';
				continue;
			}
			try {
				$params = self::check_params( (array) $params );
			} catch ( InvalidArgumentException $e ) {
				$errors[] = "{$where}.preset.{$name}: " . $e->getMessage();
				continue;
			}
			list( $s, $st, $c ) = call_user_func( $builder, array_merge( $defaults, $params ) );
			$settings           = array_replace( $settings, $s );
			$style              = array_replace( $style, $st );
			$css[]              = $c;
		}

		$own    = isset( $item['style'] ) ? (array) $item['style'] : array();
		$css[]  = isset( $own['css'] ) ? $own['css'] : '';
		$item   = array_replace( $settings, $item );
		$merged = array_replace( $style, $own );
		$css    = implode( "\n", array_filter( $css, 'strlen' ) );
		if ( '' !== $css ) {
			$merged['css'] = $css;
		}
		if ( $merged ) {
			$item['style'] = $merged;
		}
		return array( $item, $errors );
	}

	/** Parameter => kind of value (every value is checked before it reaches the CSS). */
	const PARAM_KINDS = array(
		'line'            => 'color',
		'active'          => 'color',
		'border'          => 'color',
		'dot'             => 'color',
		'color'           => 'color',
		'icon_color'      => 'color',
		'width'           => 'length',
		'gap'             => 'length',
		'radius'          => 'length',
		'title_gap'       => 'length',
		'icon_gap'        => 'length',
		'max_width'       => 'length',
		'dots_gap'        => 'length',
		'height'          => 'length',
		'phone_height'    => 'length',
		'price_size'      => 'length',
		'icon_size'       => 'length',
		'breakpoint'      => 'int',
		'padding'         => 'lengths',
		'duration_margin' => 'lengths',
		'features_margin' => 'lengths',
		'feature_padding' => 'lengths',
		'duration'        => 'text',
		'who'             => 'text',
	);

	/** Text style properties a "text" parameter may set, => kind. */
	const TEXT_PROPS = array(
		'font-size'      => 'length',
		'line-height'    => 'line',
		'font-weight'    => 'weight',
		'font-style'     => 'style',
		'letter-spacing' => 'length',
		'text-transform' => 'transform',
		'color'          => 'color',
		'opacity'        => 'number',
		'margin'         => 'lengths',
		'margin-top'     => 'length',
		'margin-bottom'  => 'length',
	);

	/**
	 * Checks and normalizes preset parameters (colors, lengths, numbers, and
	 * text styles as "property: value;" from TEXT_PROPS only).
	 *
	 * @throws InvalidArgumentException With the parameter in the message.
	 */
	private static function check_params( array $params ): array {
		foreach ( $params as $key => $value ) {
			if ( null === $value ) {
				continue;
			}
			try {
				$params[ $key ] = self::param_value( self::PARAM_KINDS[ $key ] ?? 'none', $value );
			} catch ( InvalidArgumentException $e ) {
				throw new InvalidArgumentException( "{$key}: " . $e->getMessage() );
			}
		}
		return $params;
	}

	private static function param_value( string $kind, $value ) {
		switch ( $kind ) {
			case 'color':
				return NBAI_Css_Value::css_color( $value );
			case 'int':
				if ( ! is_numeric( $value ) || (int) $value < 1 || (int) $value > 4000 ) {
					throw new InvalidArgumentException( 'a width in px (a number)' );
				}
				return (int) $value;
			case 'length':
				if ( 0 === $value || '0' === $value ) {
					return 0;
				}
				list( $n, $unit ) = NBAI_Css_Value::length( $value );
				return $n . $unit;
			case 'lengths':
				$parts = preg_split( '/\s+/', trim( (string) $value ) );
				if ( count( $parts ) > 4 ) {
					throw new InvalidArgumentException( 'one to four lengths' );
				}
				return implode( ' ', array_map( fn( $v ) => self::param_value( 'length', $v ), $parts ) );
			case 'text':
				$out = array();
				foreach ( array_filter( array_map( 'trim', explode( ';', (string) $value ) ), 'strlen' ) as $decl ) {
					$pair = array_map( 'trim', explode( ':', $decl, 2 ) );
					$prop = strtolower( $pair[0] );
					if ( 2 !== count( $pair ) || ! isset( self::TEXT_PROPS[ $prop ] ) ) {
						throw new InvalidArgumentException( 'text styles as "property: value;" with ' . implode( ', ', array_keys( self::TEXT_PROPS ) ) . " only (\"{$decl}\")" );
					}
					$out[] = $prop . ': ' . self::text_value( self::TEXT_PROPS[ $prop ], $pair[1] ) . ';';
				}
				return implode( ' ', $out );
		}
		throw new InvalidArgumentException( 'unknown parameter' );
	}

	private static function text_value( string $kind, string $value ): string {
		switch ( $kind ) {
			case 'line':
				return is_numeric( $value ) ? NBAI_Css_Value::number( $value ) : (string) self::param_value( 'length', $value );
			case 'weight':
				return (string) NBAI_Css_Value::choice( $value, array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' ) );
			case 'style':
				return (string) NBAI_Css_Value::choice( $value, array( 'normal', 'italic' ) );
			case 'transform':
				return (string) NBAI_Css_Value::choice( $value, array( 'none', 'uppercase', 'lowercase', 'capitalize' ) );
			case 'number':
				return NBAI_Css_Value::number( $value );
			case 'color':
				return (string) NBAI_Css_Value::css_color( $value );
			case 'lengths':
				return (string) self::param_value( 'lengths', $value );
		}
		return (string) self::param_value( 'length', $value );
	}

	private static function px( $v ) {
		return is_numeric( $v ) ? ( 0 + $v ) . 'px' : (string) $v;
	}

	private static function media( $breakpoint, $comment, array $lines ) {
		return "@media (max-width: {$breakpoint}px) {\n  // {$comment}\n  " . implode( "\n  ", $lines ) . "\n}";
	}

	/** Tabs as an underlined row of labels (no folder borders). */
	public static function underline( array $p ) {
		$w = self::px( $p['width'] );
		return array(
			array( 'layout' => 'horizontal' ),
			array(
				'label_bg'     => 'transparent',
				'active_color' => $p['active'],
				'active_bg'    => 'transparent',
				'border_color' => $p['line'],
				'border_width' => 0,
				'bg'           => 'transparent',
			),
			implode(
				"\n",
				array(
					".fl-tabs-labels { border-bottom: {$w} solid {$p['line']}; }",
					".fl-tabs-labels .fl-tabs-label, .fl-tabs-labels .fl-tabs-label.fl-tab-active { border: 0; border-bottom: {$w} solid transparent !important; margin-bottom: -{$w}; }",
					".fl-tabs-labels .fl-tabs-label.fl-tab-active { border-bottom-color: {$p['active']} !important; }",
					'.fl-tabs-labels .fl-tabs-label.fl-tab-active:after { display: none; }',
					'.fl-tabs-panels { border: 0; }',
				)
			),
		);
	}

	/** Keep tabs as tabs at phone width (BB turns them into an accordion). */
	public static function phone_tabs( array $p ) {
		return array(
			array(),
			array(),
			self::media(
				$p['breakpoint'],
				'Keep the tabs (BB turns them into an accordion at this width).',
				array(
					'.fl-tabs .fl-tabs-labels { display: block; }',
					'.fl-tabs.fl-tabs-horizontal .fl-tabs-labels .fl-tabs-label { float: left; }',
					'.fl-tabs .fl-tabs-panels .fl-tabs-label.fl-tabs-panel-label { display: none; }',
					'.fl-tabs .fl-tabs-panels .fl-tabs-panel { border-bottom: 0; }',
					".fl-tabs.fl-tabs-horizontal .fl-tabs-labels .fl-tabs-label.fl-tab-active { padding: {$p['padding']}; }",
				)
			),
		);
	}

	/** Pricing columns as plain cards: a gap, inner padding, BB's spacing zeroed. */
	public static function cards( array $p ) {
		$half = ( 0 + $p['gap'] ) / 2;
		$r    = (string) ( 0 + $p['radius'] );
		return array(
			array(
				'column_height'          => 'equalize',
				'border_type'            => 'standard',
				'standard_border'        => array(
					'style'  => 'solid',
					'color'  => NBAI_Css_Value::color( $p['border'] ),
					'width'  => array(
						'top'    => '1',
						'right'  => '1',
						'bottom' => '1',
						'left'   => '1',
					),
					'radius' => array(
						'top_left'     => $r,
						'top_right'    => $r,
						'bottom_left'  => $r,
						'bottom_right' => $r,
					),
				),
				'show_list_separator'    => 'no',
				'highlight'              => 'none',
				'advanced_spacing_left'  => (string) $half,
				'advanced_spacing_right' => (string) $half,
			),
			array(),
			implode(
				"\n",
				array(
					".fl-pricing-table { margin: 0 -{$half}px; }",
					'.fl-pricing-box { padding: ' . self::px( $p['padding'] ) . '; }',
					'.fl-pricing-table .fl-pricing-table-column h2.fl-pricing-table-title { padding: 0; margin: 0 0 ' . self::px( $p['title_gap'] ) . '; }',
					'.fl-pricing-table .fl-pricing-table-column .fl-pricing-table-price { padding: 0; margin: 0; }',
					".fl-pricing-table .fl-pricing-table-wrap .fl-pricing-table-column .fl-pricing-table-price span.fl-pricing-table-duration { display: block; position: static; {$p['duration']} opacity: 1; margin: {$p['duration_margin']}; }",
					".fl-pricing-table .fl-pricing-table-column .fl-pricing-table-features { margin: {$p['features_margin']}; padding: 0; }",
					'.fl-pricing-table .fl-pricing-table-features .fl-pricing-table-feature-item .fl-feature-icon { width: auto; padding: 0; margin-right: ' . self::px( $p['icon_gap'] ) . '; }',
					'.fl-pricing-table .fl-pricing-table-column .fl-button-wrap { padding-bottom: 0; }',
					'.fl-pricing-table .fl-pricing-table-column .fl-button-wrap .fl-button:is(a, button) { margin: 0; }',
					".fl-pricing-table .fl-pricing-table-column .fl-pricing-table-features li { padding: {$p['feature_padding']}; }",
				)
			),
		);
	}

	/** Pricing cards stacked full width at phone width (BB: 90% width, 35px margins). */
	public static function phone_stack( array $p ) {
		$gap   = self::px( $p['gap'] );
		$lines = array(
			'.fl-pricing-table { margin: 0; }',
			".fl-pricing-table .fl-pricing-table-wrap { width: 100%; margin: 0 0 {$gap}; padding: 0; }",
			'.fl-pricing-table .fl-pricing-table-wrap:last-child { margin-bottom: 0; }',
			'.fl-pricing-box { padding: ' . self::px( $p['padding'] ) . '; }',
		);
		if ( null !== $p['price_size'] ) {
			$lines[] = '.fl-pricing-table .fl-pricing-table-column .fl-pricing-table-price { font-size: ' . self::px( $p['price_size'] ) . '; }';
		}
		return array( array(), array(), self::media( $p['breakpoint'], "Stack the cards full width with a {$gap} gap (BB: 90% width, 35px margins).", $lines ) );
	}

	/** Testimonials without the theme's blockquote box, dots below. */
	public static function plain( array $p ) {
		$lines = array(
			'.fl-testimonials-wrap { max-width: ' . self::px( $p['max_width'] ) . '; margin: 0 auto; }',
			'.fl-testimonial blockquote { padding: 0; border: 0; }',
			'.fl-testimonial p { margin: 0; }',
		);
		if ( null !== $p['who'] ) {
			// text_typography hits every descendant at 0,4,0.
			$lines[] = ".fl-testimonials .fl-testimonial blockquote p.who { {$p['who']} }";
		}
		$lines[] = '.fl-testimonials-wrap .bx-wrapper { margin-bottom: 0; }';
		$lines[] = '.fl-testimonials-wrap .bx-wrapper .bx-pager { position: static; padding-top: ' . self::px( $p['dots_gap'] ) . '; line-height: 0; }';
		$lines[] = ".fl-testimonials-wrap .bx-wrapper .bx-pager.bx-default-pager button { margin: 0 4px; background: {$p['dot']}; opacity: 1; }";
		$lines[] = ".fl-testimonials-wrap .bx-wrapper .bx-pager.bx-default-pager button.active { background: {$p['active']}; }";
		return array( array( 'layout' => 'wide' ), array( 'dot_color' => $p['active'] ), implode( "\n", $lines ) );
	}

	/**
	 * FAQ lines: one line above the first item and under each item. BB has no
	 * setting for the open/close icon's color or size: icon_color and
	 * icon_size set them with node CSS.
	 */
	public static function lines( array $p ) {
		$css  = '.fl-accordion-button i.fl-accordion-button-icon { width: auto; }';
		$icon = array();
		if ( null !== $p['icon_size'] ) {
			$size   = self::px( $p['icon_size'] );
			$icon[] = "font-size: {$size}; width: {$size}; line-height: 1; text-align: center;";
		}
		if ( null !== $p['icon_color'] ) {
			$color = (string) $p['icon_color'];
			// In CSS a global color is its variable.
			$icon[] = 'color: ' . ( 0 === strpos( $color, '@global:' ) ? 'var(--fl-global-' . FLBuilderGlobalStyles::label_to_key( substr( $color, 8 ) ) . ')' : $color ) . ';';
		}
		if ( $icon ) {
			$css .= "\n.fl-accordion-item .fl-accordion-button i.fl-accordion-button-icon { " . implode( ' ', $icon ) . ' }';
		}
		return array(
			array(
				'item_spacing' => '0',
				// Top and bottom: with item_spacing 0 BB drops every bottom border but the last.
				'item_border'  => array(
					'style' => 'solid',
					'color' => NBAI_Css_Value::color( $p['color'] ),
					'width' => array(
						'top'    => '1',
						'right'  => '0',
						'bottom' => '1',
						'left'   => '0',
					),
				),
			),
			array(),
			$css,
		);
	}

	/** A photo cropped to a fixed height (object-fit: cover). */
	public static function cover( array $p ) {
		$css = ".fl-photo-content { display: block; }\n.fl-photo-content .fl-photo-img { width: 100%; height: " . self::px( $p['height'] ) . '; object-fit: cover; }';
		if ( null !== $p['phone_height'] ) {
			$css .= "\n@media (max-width: {$p['breakpoint']}px) {\n  .fl-photo-content .fl-photo-img { height: " . self::px( $p['phone_height'] ) . "; }\n}";
		}
		return array( array(), array(), $css );
	}

	/** A collage gallery cropped to equal heights. */
	public static function cropped( array $p ) {
		return array(
			array( 'layout' => 'collage' ),
			array(),
			implode(
				"\n",
				array(
					'.fl-mosaicflow-col .fl-mosaicflow-item:last-child { margin-bottom: 0; }',
					'.fl-mosaicflow .fl-photo { margin: 0; }',
					'.fl-mosaicflow .fl-photo-content { display: block; }',
					'.fl-mosaicflow .fl-photo-img { width: 100%; height: ' . self::px( $p['height'] ) . '; object-fit: cover; }',
				)
			),
		);
	}
}
