<?php
/**
 * Expands the IR's CSS-like "style" into Beaver Builder settings.
 *
 * This is docs/STYLE-MAP.md as code: every mapping here was verified with a
 * probe. Unknown keys raise errors instead of being guessed.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Style {

	/** IR breakpoint suffix => BB settings suffix. */
	const BREAKPOINTS = array(
		''   => '',
		'lg' => '_large',
		'md' => '_medium',
		'sm' => '_responsive',
	);

	/**
	 * Per node type: style key => BB target. Targets:
	 *   'color:<key>'      color value into <key>
	 *   'typography:<key>' font object into <key>
	 *   'dimension:<key>'  CSS shorthand into <key>_top/right/bottom/left + unit
	 *   'border:<key>'     merges border/radius/shadow into the <key> array
	 *   other              handled by name in expand()
	 */
	const MAP = array(
		'row'           => array(
			'padding'       => 'dimension:padding',
			'margin'        => 'dimension:margin',
			'bg'            => 'background',
			'color'         => 'color:text_color',
			'link_color'    => 'color:link_color',
			'hover_color'   => 'color:hover_color',
			'heading_color' => 'color:heading_color',
			'border'        => 'border:border',
			'radius'        => 'border:border',
			'shadow'        => 'border:border',
			'width'         => 'row_width',
			'content_width' => 'row_content_width',
			'min_height'    => 'row_min_height',
			'valign'        => 'row_valign',
		),
		'column'        => array(
			'padding'       => 'dimension:padding',
			'margin'        => 'dimension:margin',
			'bg'            => 'background',
			'color'         => 'color:text_color',
			'link_color'    => 'color:link_color',
			'hover_color'   => 'color:hover_color',
			'heading_color' => 'color:heading_color',
			'border'        => 'border:border',
			'radius'        => 'border:border',
			'shadow'        => 'border:border',
			'min_height'    => 'unit:min_height',
			'valign'        => 'column_valign',
		),
		'heading'       => array(
			'margin' => 'dimension:margin',
			'color'  => 'color:color',
			'font'   => 'typography:typography',
			'align'  => 'font_align:typography',
		),
		'rich-text'     => array(
			'margin'           => 'dimension:margin',
			'color'            => 'color:color',
			'font'             => 'typography:typography',
			'align'            => 'font_align:typography',
			// BB's text color reaches every descendant: links need node CSS (NBAI_Bb_Fixes::module_css()).
			'link_color'       => 'nodecss',
			'link_hover_color' => 'nodecss',
		),
		'button'        => array(
			'margin'      => 'dimension:margin',
			'padding'     => 'dimension:padding',
			'color'       => 'color:text_color',
			'hover_color' => 'color:text_hover_color',
			'bg'          => 'color:bg_color',
			'hover_bg'    => 'color:bg_hover_color',
			'font'        => 'typography:typography',
			'align'       => 'plain:align',
			'border'      => 'border:border',
			'radius'      => 'border:border',
			'shadow'      => 'border:border',
			'width'       => 'button_width',
		),
		'photo'         => array(
			'margin' => 'dimension:margin',
			'align'  => 'plain:align',
			'width'  => 'unit:width',
			'border' => 'border:border',
			'radius' => 'border:border',
			'shadow' => 'border:border',
		),
		'icon'          => array(
			'margin'      => 'dimension:margin',
			'color'       => 'color:color',
			'hover_color' => 'color:hover_color',
			'bg'          => 'color:bg_color',
			'size'        => 'number:size',
			'align'       => 'plain:align',
		),
		'separator'     => array(
			'margin' => 'dimension:margin',
			'color'  => 'color:color',
			'height' => 'number:height',
			'width'  => 'unit:width',
			'align'  => 'plain:align',
			'style'  => 'plain:style',
		),
		'html'          => array(
			'margin' => 'dimension:margin',
		),
		'cta'           => array(
			'margin' => 'dimension:margin',
			'bg'     => 'color:bg_color',
			'border' => 'border:border',
			'radius' => 'border:border',
			'shadow' => 'border:border',
			'align'  => 'plain:alignment',
		),
		'callout'       => array(
			'margin'  => 'dimension:margin',
			'padding' => 'dimension:padding',
			'bg'      => 'color:bg_color',
			'border'  => 'border:border',
			'radius'  => 'border:border',
			'shadow'  => 'border:border',
			'align'   => 'plain:align',
		),
		'list'          => array(
			'margin' => 'dimension:margin',
		),
		'accordion'     => array(
			'margin'          => 'dimension:margin',
			'label_font'      => 'typography:label_typography',
			'label_color'     => 'color:label_text_color',
			'label_bg'        => 'color:label_bg_color',
			'label_padding'   => 'dimension:label_padding',
			'content_font'    => 'typography:content_typography',
			'content_color'   => 'color:content_text_color',
			'content_bg'      => 'color:content_bg_color',
			'content_padding' => 'dimension:content_padding',
			'border'          => 'border:item_border',
		),
		'video'         => array(
			'margin' => 'dimension:margin',
		),
		// Complex modules (docs/probes/complex.results.json). Per-item styling
		// (pricing columns, testimonials) stays in the items' raw settings.
		'tabs'          => array(
			'margin'          => 'dimension:margin',
			'bg'              => 'color:bg_color',
			'border_color'    => 'color:border_color',
			'border_width'    => 'number:border_width',
			'label_color'     => 'color:label_text_color',
			'label_bg'        => 'color:label_bg_color',
			'active_color'    => 'color:label_active_color',
			'active_bg'       => 'color:label_active_bg_color',
			'label_font'      => 'typography:label_typography',
			'label_padding'   => 'dimension:label_padding',
			'content_color'   => 'color:content_text_color',
			'content_font'    => 'typography:content_typography',
			'content_padding' => 'dimension:content_padding',
		),
		'testimonials'  => array(
			'margin'        => 'dimension:margin',
			'color'         => 'color:text_color',
			'font'          => 'typography:text_typography',
			'heading_color' => 'color:heading_color',
			'heading_font'  => 'typography:heading_typography',
			'arrow_color'   => 'color:arrow_color',
			'dot_color'     => 'color:dot_color',
		),
		'gallery'       => array(
			'margin'  => 'dimension:margin',
			'spacing' => 'number:photo_spacing',
			'border'  => 'border:photo_border',
			'radius'  => 'border:photo_border',
			'shadow'  => 'border:photo_border',
		),
		'icon-group'    => array(
			'margin' => 'dimension:margin',
			'size'   => 'number:size',
			'color'  => 'color:color',
			'gap'    => 'number:spacing',
			'align'  => 'plain:align',
		),
		// Menu: a WordPress menu (setting "menu" = its slug) styled to the design.
		'menu'          => array(
			'margin'               => 'dimension:margin',
			'layout'               => 'plain:menu_layout',
			'gap'                  => 'nodecss',
			'align'                => 'plain:menu_align',
			'font'                 => 'typography:typography',
			'color'                => 'color:link_color',
			'hover_color'          => 'color:link_hover_color',
			'hover_bg'             => 'color:link_hover_bg_color',
			'bg'                   => 'color:menu_bg_color',
			'link_padding'         => 'dimension:link_padding',
			'submenu_font'         => 'typography:submenu_typography',
			'submenu_color'        => 'color:submenu_link_color',
			'submenu_hover_color'  => 'color:submenu_link_hover_color',
			'submenu_hover_bg'     => 'color:submenu_link_hover_bg_color',
			'submenu_bg'           => 'color:submenu_bg_color',
			'submenu_border'       => 'border:submenu_border',
			'submenu_padding'      => 'dimension:submenu_spacing',
			'submenu_link_padding' => 'dimension:submenu_link_spacing',
			'mobile_bg'            => 'color:mobile_menu_bg',
			'toggle_color'         => 'color:mobile_toggle_color',
			'toggle_hover_color'   => 'color:mobile_toggle_hover_color',
			'toggle_bg'            => 'color:mobile_toggle_bg_color',
			'toggle_padding'       => 'dimension:mobile_toggle_padding',
			'toggle_border'        => 'border:mobile_toggle_border',
		),
		'pricing-table' => array(
			'margin'             => 'dimension:margin',
			'feature_color'      => 'color:feature_text_color',
			'feature_icon_color' => 'color:feature_icon_color',
			'feature_font'       => 'typography:feature_text_typography',
		),
		// Box: a flex/grid container (BB 2.12). Layout keys need the whole
		// style (direction decides what justify/align mean), see box().
		'box'           => array(
			'padding'    => 'dimension:padding',
			'margin'     => 'dimension:margin',
			'bg'         => 'box_background',
			'color'      => 'color:color',
			'border'     => 'border:border',
			'radius'     => 'border:border',
			'shadow'     => 'border:border',
			'layout'     => 'box',
			'direction'  => 'box',
			'wrap'       => 'box',
			'gap'        => 'box',
			'justify'    => 'box',
			'align'      => 'box',
			'columns'    => 'box',
			'rows'       => 'box',
			'width'      => 'box',
			'min_width'  => 'box',
			'max_width'  => 'box',
			'height'     => 'box',
			'min_height' => 'box',
			'max_height' => 'box',
			'place'      => 'box',
			'flex'       => 'box',
			'child_flex' => 'box',
			'grid_col'   => 'box',
			'grid_row'   => 'box',
		),
	);

	/** @var string[] Errors from the last expand(). */
	public $errors = array();

	/** @var array Schema nodes (NBAI_Schema::all()), for units per field. */
	private $schema;

	public function __construct( array $schema ) {
		$this->schema = $schema;
	}

	/**
	 * Expands one style object into BB settings.
	 *
	 * @param string $node_type  'row', 'column' or a module type.
	 * @param array  $style      IR style.
	 * @param string $breakpoint '', 'lg', 'md' or 'sm'.
	 * @param string $where      Path for error messages.
	 * @return array BB settings.
	 */
	public function expand( $node_type, array $style, $breakpoint, $where ) {
		$map = isset( self::MAP[ $node_type ] ) ? self::MAP[ $node_type ] : array();
		// Every module BB knows has a margin field; map it even without a
		// module-specific map.
		if ( ! isset( $map['margin'] ) && isset( $this->schema[ $node_type ]['fields']['margin'] ) ) {
			$map['margin'] = 'dimension:margin';
		}
		$sfx = self::BREAKPOINTS[ $breakpoint ];
		$out = array();

		if ( 'box' === $node_type ) {
			try {
				$out = NBAI_Box_Layout::box( $style, $sfx );
			} catch ( InvalidArgumentException $e ) {
				$this->errors[] = "{$where}: " . $e->getMessage();
			}
		}

		// Device visibility, on every node: "desktop" (above 768px), "mobile",
		// or a list of BB's devices (desktop, large, medium, mobile).
		if ( isset( $style['show'] ) && '' !== $sfx ) {
			$this->errors[] = "{$where}: style \"show\" goes in \"style\" (it lists the devices that show the node): \"show\": \"desktop\" hides it at 768px and below";
		} elseif ( isset( $style['show'] ) ) {
			$devices = array(
				'desktop' => 'desktop,large,medium',
				'mobile'  => 'mobile',
			);
			$value   = is_array( $style['show'] ) ? implode( ',', $style['show'] ) : ( isset( $devices[ $style['show'] ] ) ? $devices[ $style['show'] ] : $style['show'] );
			if ( array_diff( explode( ',', $value ), array( 'desktop', 'large', 'medium', 'mobile' ) ) ) {
				$this->errors[] = "{$where}: style \"show\" must be desktop, mobile or a list of desktop, large, medium, mobile";
			}
			$out['responsive_display'] = $value;
		}

		// Entrance animation (BB's Advanced → Animation, played when the node
		// scrolls into view), on every node that has the field.
		if ( isset( $style['animation'] ) ) {
			try {
				if ( '' !== $sfx ) {
					throw new InvalidArgumentException( 'BB animations are not responsive: set it in "style" only' );
				}
				if ( ! isset( $this->schema[ $node_type ]['fields']['animation'] ) ) {
					throw new InvalidArgumentException( "{$node_type} has no animation in BB" );
				}
				$out['animation'] = NBAI_Css_Value::animation( $style['animation'] );
			} catch ( InvalidArgumentException $e ) {
				$this->errors[] = "{$where}: style \"animation\": " . $e->getMessage();
			}
		}

		foreach ( $style as $key => $value ) {
			if ( ( isset( $map[ $key ] ) && in_array( $map[ $key ], array( 'box', 'nodecss' ), true ) ) || in_array( $key, array( 'css', 'show', 'animation' ), true ) || NBAI_Style_Css::handles( $node_type, (string) $key ) ) {
				continue;
			}
			if ( ! isset( $map[ $key ] ) ) {
				$hint           = in_array( $key, array( 'link', 'editable' ), true )
					? "; \"{$key}\" is a node key: put it next to \"style\", not inside it"
					: ( in_array( $node_type, array( 'heading', 'rich-text' ), true ) && in_array( $key, array( 'padding', 'bg', 'border', 'radius', 'shadow' ), true )
						? '; wrap the text in a box with that style (a chip, pill or badge)'
						: '' );
				$this->errors[] = "{$where}: style \"{$key}\" is not supported on {$node_type} (supported: " . implode( ', ', array_keys( $map ) ) . '; on any node: ' . implode( ', ', array_keys( NBAI_Style_Css::KEYS ) ) . "){$hint}";
				continue;
			}
			list( $kind, $target ) = array_pad( explode( ':', $map[ $key ], 2 ), 2, null );
			try {
				$out = array_replace_recursive( $out, $this->expand_one( $node_type, $kind, $target, $key, $value, $sfx, $out ) );
			} catch ( InvalidArgumentException $e ) {
				$this->errors[] = "{$where}: style \"{$key}\": " . $e->getMessage();
			}
		}
		return $out;
	}

	private function expand_one( $node_type, $kind, $target, $key, $value, $sfx, array $current ) {
		switch ( $kind ) {
			case 'plain':
				return array( $target . $sfx => (string) $value );

			case 'number':
				return array( $target . $sfx => NBAI_Css_Value::number( $value ) );

			case 'color':
				return array( $target . $sfx => NBAI_Css_Value::color( $value ) );

			case 'unit':
				list( $n, $unit ) = NBAI_Css_Value::length( $value );
				$this->check_unit( $node_type, $target, $unit );
				return array(
					$target . $sfx           => $n,
					$target . $sfx . '_unit' => $unit,
				);

			case 'dimension':
				$out = NBAI_Css_Value::dimension( $target, $value, $sfx );
				$this->check_unit( $node_type, $target, $out[ $target . $sfx . '_unit' ] );
				// Some dimensions (button padding) are px only and store no unit.
				if ( ! $this->has_key( $node_type, $target, $target . '_unit' ) ) {
					unset( $out[ $target . $sfx . '_unit' ] );
				}
				return $out;

			case 'typography':
				return array( $target . $sfx => NBAI_Css_Value::typography( $value ) );

			case 'font_align':
				return array( $target . $sfx => array( 'text_align' => (string) $value ) );

			case 'border':
				$border = isset( $current[ $target . $sfx ] ) ? $current[ $target . $sfx ] : array();
				return array( $target . $sfx => array_replace_recursive( $border, NBAI_Css_Value::border_part( $key, $value ) ) );

			case 'background':
				return NBAI_Background::background( $value, $sfx );

			case 'row_width':
				return array( 'width' => NBAI_Css_Value::choice( $value, array( 'full', 'fixed' ) ) );

			case 'row_content_width':
				if ( 'full' === $value || 'fixed' === $value ) {
					return array( 'content_width' => $value );
				}
				list( $n, $unit ) = NBAI_Css_Value::length( $value );
				return array(
					'content_width'                      => 'fixed',
					'max_content_width' . $sfx           => $n,
					'max_content_width' . $sfx . '_unit' => $unit,
				);

			case 'row_min_height':
				if ( '100vh' === $value || 'full' === $value ) {
					return array( 'full_height' => 'full' );
				}
				list( $n, $unit ) = NBAI_Css_Value::length( $value );
				return array(
					'full_height'                 => 'custom',
					'min_height' . $sfx           => $n,
					'min_height' . $sfx . '_unit' => $unit,
				);

			case 'row_valign':
				return array( 'content_alignment' . $sfx => NBAI_Css_Value::choice( $value, array( 'top', 'center', 'bottom' ) ) );

			case 'column_valign':
				return array(
					'equal_height'      => 'yes',
					'content_alignment' => NBAI_Css_Value::choice( $value, array( 'top', 'center', 'bottom' ) ),
				);

			case 'box_background':
				return NBAI_Background::box_background( $value, $sfx );

			case 'button_width':
				if ( 'auto' === $value || 'full' === $value ) {
					return array( 'width' => $value );
				}
				list( $n, $unit ) = NBAI_Css_Value::length( $value );
				return array(
					'width'                         => 'custom',
					'custom_width' . $sfx           => $n,
					'custom_width' . $sfx . '_unit' => $unit,
				);
		}
		throw new InvalidArgumentException( "unknown mapping {$kind}" );
	}

	private function check_unit( $node_type, $field, $unit ) {
		$units = isset( $this->schema[ $node_type ]['fields'][ $field ]['units'] ) ? (array) $this->schema[ $node_type ]['fields'][ $field ]['units'] : null;
		if ( $units && ! in_array( $unit, $units, true ) ) {
			throw new InvalidArgumentException( "unit \"{$unit}\" not allowed here; BB allows " . implode( ', ', $units ) );
		}
	}

	private function has_key( $node_type, $field, $key ) {
		return isset( $this->schema[ $node_type ]['fields'][ $field ]['keys'] )
			&& array_key_exists( $key, $this->schema[ $node_type ]['fields'][ $field ]['keys'] );
	}
}
