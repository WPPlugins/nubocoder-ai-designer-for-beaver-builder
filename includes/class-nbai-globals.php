<?php
/**
 * The site's defaults for modules that don't set their own style: BB Global
 * Styles in the IR's "globals" format (docs/GLOBALS.md), read, validated,
 * written as the Global Styles panel saves them, snapshotted and restored.
 * Colors and the palette: NBAI_Global_Colors; a design's proposal:
 * NBAI_Globals_Proposal; the panel's stored shape: NBAI_Globals_Form; the
 * site's defaults read back: NBAI_Globals_Export.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Globals {

	/** BB Global Styles groups, by the settings keys that set them. */
	const GROUPS = array(
		'text'    => '/^text_/',
		'heading' => '/^h[1-6_]/',
		'link'    => '/^link_/',
		'button'  => '/^button_/',
	);

	/**
	 * Configuration: the BB Global Styles that are set, the palette and the
	 * Design System state.
	 */
	public static function config() {
		$settings = FLBuilderGlobalStyles::get_settings( false );
		$defaults = FLBuilderModel::get_settings_form_defaults( 'styles' );
		$set      = array();
		foreach ( (array) $settings as $key => $value ) {
			if ( in_array( $key, array( 'colors', 'prefix', 'h_groups' ), true ) || 0 === strpos( $key, 'outlines_' ) ) {
				continue;
			}
			if ( self::is_set( $value ) && ( ! isset( $defaults->$key ) || $defaults->$key !== $value ) ) {
				foreach ( self::GROUPS as $group => $pattern ) {
					if ( preg_match( $pattern, $key ) ) {
						$set[ $group ][ $key ] = $value;
						continue 2;
					}
				}
				$set['other'][ $key ] = $value;
			}
		}

		$prefix  = ! empty( $settings->prefix ) ? FLBuilderGlobalStyles::label_to_key( $settings->prefix ) : 'fl-global';
		$palette = array();
		foreach ( NBAI_Global_Colors::all() as $color ) {
			$palette[] = array(
				'ir'    => '@global:' . $color['label'],
				'color' => FLBuilderColor::hex_or_rgb( $color['color'] ),
				'css'   => 'var(--' . $prefix . '-' . FLBuilderGlobalStyles::label_to_key( $color['label'] ) . ')',
			);
		}

		$ds = post_type_exists( 'fl-design-system' )
			? array(
				'design_systems' => (int) array_sum( (array) wp_count_posts( 'fl-design-system' ) ),
				'site_default'   => get_option( 'fl_ds_site_default', '' ),
			)
			: null;

		return array(
			'global_styles' => $set,
			'palette'       => $palette,
			'design_system' => $ds,
			'theme'         => get_stylesheet(),
		);
	}

	/**
	 * The "globals" format (docs/GLOBALS.md) per group: key => BB setting.
	 * Kinds as in NBAI_Style::MAP; every group also takes @lg/@md/@sm.
	 */
	const STYLE_GROUPS = array(
		'text'     => array(
			'color' => 'color:text_color',
			'font'  => 'typography:text_typography',
		),
		'headings' => array(
			'color' => 'color:h_color',
			'font'  => 'typography:h_typography',
		),
		'h1'       => array(
			'color' => 'color:h1_color',
			'font'  => 'typography:h1_typography',
		),
		'h2'       => array(
			'color' => 'color:h2_color',
			'font'  => 'typography:h2_typography',
		),
		'h3'       => array(
			'color' => 'color:h3_color',
			'font'  => 'typography:h3_typography',
		),
		'h4'       => array(
			'color' => 'color:h4_color',
			'font'  => 'typography:h4_typography',
		),
		'h5'       => array(
			'color' => 'color:h5_color',
			'font'  => 'typography:h5_typography',
		),
		'h6'       => array(
			'color' => 'color:h6_color',
			'font'  => 'typography:h6_typography',
		),
		'link'     => array(
			'color'       => 'color:link_color',
			'hover_color' => 'color:link_hover_color',
			'font'        => 'typography:link_typography',
		),
		'button'   => array(
			'color'              => 'color:button_color',
			'hover_color'        => 'color:button_hover_color',
			'bg'                 => 'color:button_background',
			'hover_bg'           => 'color:button_hover_background',
			'font'               => 'typography:button_typography',
			'padding'            => 'dimension:button_padding',
			'border'             => 'border:button_border',
			'radius'             => 'border:button_border',
			'hover_border_color' => 'color:button_border_hover_color',
			'width'              => 'width',
		),
		// BB Global Settings (not Global Styles): what a new row, column or module gets.
		'layout'   => array(
			'row_width'      => 'choice:row_width_default',
			'content'        => 'choice:row_content_width_default',
			'content_width'  => 'unit:row_width',
			'row_padding'    => 'dimension:row_padding',
			'row_margin'     => 'dimension:row_margins',
			'column_padding' => 'dimension:column_padding',
			'column_margin'  => 'dimension:column_margins',
			'module_margin'  => 'dimension:module_margins',
		),
	);

	/** Settings that only exist on desktop (no _large/_medium/_responsive twin). */
	const DESKTOP_ONLY = array( 'color', 'hover_color', 'bg', 'hover_bg', 'hover_border_color', 'width' );

	/**
	 * A "globals" object → BB Global Styles settings, a palette and BB Global
	 * Settings (layout).
	 *
	 * @param array $globals { text, headings, h1…h6, link, button, layout, palette } (+ "@sm" variants).
	 * @return array [ styles settings, palette or null, errors, global settings ]
	 */
	public static function to_settings( array $globals ) {
		$settings = array();
		$layout   = array();
		$errors   = array();
		$palette  = null;
		foreach ( $globals as $group => $values ) {
			if ( 'fonts' === $group ) {
				foreach ( (array) $values as $url ) {
					if ( ! is_string( $url ) || ! preg_match( '#^https://fonts\.googleapis\.com/css2\?#', html_entity_decode( $url ) ) ) {
						$errors[] = '"fonts": Google Fonts css2 URLs only (https://fonts.googleapis.com/css2?…)';
					}
				}
				continue;
			}
			if ( 'palette' === $group ) {
				$palette = $values;
				continue;
			}
			list( $name, $bp ) = array_pad( explode( '@', $group, 2 ), 2, '' );
			if ( ! isset( self::STYLE_GROUPS[ $name ] ) || ! isset( NBAI_Style::BREAKPOINTS[ $bp ] ) ) {
				$errors[] = "\"{$group}\": unknown group (" . implode( ', ', array_merge( array_keys( self::STYLE_GROUPS ), array( 'palette' ) ) ) . '; add @lg, @md or @sm for smaller screens)';
				continue;
			}
			if ( ! is_array( $values ) ) {
				$errors[] = "\"{$group}\": must be an object";
				continue;
			}
			$sfx = NBAI_Style::BREAKPOINTS[ $bp ];
			foreach ( $values as $key => $value ) {
				if ( ! isset( self::STYLE_GROUPS[ $name ][ $key ] ) ) {
					$errors[] = "\"{$group}\": unknown key \"{$key}\" (" . implode( ', ', array_keys( self::STYLE_GROUPS[ $name ] ) ) . ')';
					continue;
				}
				if ( '' !== $sfx && in_array( $key, self::DESKTOP_ONLY, true ) ) {
					$errors[] = "\"{$group}\": BB has no per-device \"{$key}\" in Global Styles";
					continue;
				}
				list( $kind, $target ) = array_pad( explode( ':', self::STYLE_GROUPS[ $name ][ $key ], 2 ), 2, null );
				try {
					if ( 'layout' === $name ) {
						if ( 'choice' === $kind ) {
							if ( '' !== $sfx || ! in_array( $value, array( 'full', 'fixed' ), true ) ) {
								throw new InvalidArgumentException( 'full or fixed, desktop only' );
							}
							$layout[ $target ] = $value;
						} elseif ( 'unit' === $kind ) {
							list( $n, $unit )                   = NBAI_Css_Value::length( $value );
							$layout[ $target . $sfx ]           = $n;
							$layout[ $target . $sfx . '_unit' ] = $unit;
						} else {
							$layout = array_merge( $layout, NBAI_Css_Value::dimension( $target, $value, $sfx ) );
						}
						continue;
					}
					switch ( $kind ) {
						case 'color':
							$settings[ $target ] = NBAI_Css_Value::color( $value );
							break;
						case 'typography':
							$settings[ $target . $sfx ] = NBAI_Css_Value::typography( $value );
							break;
						case 'dimension':
							// Global button padding is px only and stores no unit.
							$dims = NBAI_Css_Value::dimension( $target, $value, $sfx );
							if ( 'px' !== $dims[ $target . $sfx . '_unit' ] ) {
								throw new InvalidArgumentException( 'px only' );
							}
							unset( $dims[ $target . $sfx . '_unit' ] );
							$settings = array_merge( $settings, $dims );
							break;
						case 'border':
							$current                    = isset( $settings[ $target . $sfx ] ) ? $settings[ $target . $sfx ] : array();
							$settings[ $target . $sfx ] = array_replace_recursive( $current, NBAI_Css_Value::border_part( $key, $value ) );
							break;
						case 'width':
							if ( 'auto' === $value || 'full' === $value ) {
								$settings['button_width'] = $value;
							} else {
								list( $n, $unit )                     = NBAI_Css_Value::length( $value );
								$settings['button_width']             = 'custom';
								$settings['button_custom_width']      = $n;
								$settings['button_custom_width_unit'] = $unit;
							}
							break;
					}
				} catch ( InvalidArgumentException $e ) {
					$errors[] = "\"{$group}.{$key}\": " . $e->getMessage();
				}
			}
		}
		if ( null !== $palette ) {
			try {
				NBAI_Global_Colors::palette_colors( $palette );
			} catch ( InvalidArgumentException $e ) {
				$errors[] = '"palette": ' . $e->getMessage();
			}
		}
		return array( $settings, $palette, $errors, $layout );
	}

	/**
	 * Writes a "globals" object to BB Global Styles the way the panel's Save
	 * does (`FLBuilderGlobalStyles::save_settings()`, AJAX save_global_styles):
	 * merged over what is stored. With $replace, the styles groups the object
	 * names are cleared first, so nothing old survives in them.
	 *
	 * @return string[] What changed.
	 */
	public static function write( array $globals, $replace = false, $update_palette = false ) {
		list( $settings, $palette, $errors, $layout ) = self::to_settings( $globals );
		if ( $errors ) {
			throw new InvalidArgumentException( implode( "\n", $errors ) );
		}
		$changes = array();
		if ( null !== $palette ) {
			$changes = NBAI_Global_Colors::ensure_palette( $palette, $update_palette );
		}
		if ( $layout ) {
			$changes = array_merge( $changes, self::write_layout( $layout ) );
		}
		foreach ( isset( $globals['fonts'] ) ? (array) $globals['fonts'] : array() as $url ) {
			foreach ( NBAI_Fonts::install_google( $url ) as $face ) {
				$changes[] = "font {$face} (WordPress Font Library)";
			}
		}
		unset( $globals['layout'], $globals['palette'], $globals['fonts'] );
		foreach ( array_keys( $globals ) as $group ) {
			if ( 0 === strpos( $group, 'layout@' ) ) {
				unset( $globals[ $group ] );
			}
		}
		$stored   = (array) FLBuilderGlobalStyles::get_settings( false );
		$defaults = (array) FLBuilderModel::get_settings_form_defaults( 'styles' );
		$new      = $settings;
		if ( $replace ) {
			// Every key of the groups given, back to its default, then the new values.
			$prefixes = array();
			foreach ( array_keys( $globals ) as $group ) {
				$name = explode( '@', $group )[0];
				foreach ( self::STYLE_GROUPS[ $name ] ?? array() as $target ) {
					$prefixes[] = substr( $target, strpos( $target, ':' ) + 1 );
				}
			}
			foreach ( $defaults as $key => $default ) {
				foreach ( $prefixes as $prefix ) {
					if ( 0 === strpos( $key, $prefix ) && ! array_key_exists( $key, $new ) ) {
						$new[ $key ] = $default;
					}
				}
			}
		}
		// The whole form as the panel's Save stores it (complete typography and
		// border objects, "#" colors…): partial objects make BB's font loader
		// warn on every page, and an editor save would rewrite them anyway.
		$full = NBAI_Globals_Form::complete( array_merge( $stored, $new ) );
		foreach ( $new as $key => $value ) {
			$before = isset( $stored[ $key ] ) ? $stored[ $key ] : null;
			if ( wp_json_encode( NBAI_Globals_Form::complete( array( $key => $before ) ) ) !== wp_json_encode( NBAI_Globals_Form::complete( array( $key => $value ) ) ) ) {
				$changes[] = "{$key}: " . wp_json_encode( $before ) . ' → ' . wp_json_encode( $value );
			}
		}
		if ( $changes || wp_json_encode( $full ) !== wp_json_encode( array_intersect_key( $stored, $full ) ) ) {
			FLBuilderGlobalStyles::save_settings( $full );
		}
		return $changes;
	}


	/** The stored Global Styles and Global Settings, to put back with restore(). */
	public static function snapshot() {
		return array(
			'_fl_builder_styles'   => get_option( '_fl_builder_styles', null ),
			'_fl_builder_settings' => get_option( '_fl_builder_settings', null ),
		);
	}

	public static function restore( array $snapshot ) {
		foreach ( $snapshot as $option => $value ) {
			if ( null === $value ) {
				delete_option( $option );
			} else {
				update_option( $option, $value, true );
			}
		}
		// Both classes cache the merged settings for the request.
		foreach ( array(
			'FLBuilderGlobalStyles' => 'settings',
			'FLBuilderModel'        => 'global_settings',
		) as $class => $property ) {
			$ref = new ReflectionProperty( $class, $property );
			$ref->setAccessible( true );
			$ref->setValue( null, null );
		}
		self::reload_forms();
		FLBuilderModel::delete_asset_cache_for_all_posts();
	}

	/**
	 * Saves BB Global Settings (Tools → Global Settings) as its form does.
	 * BB checks the user can edit others' posts: the admin applying the proposal.
	 */
	private static function write_layout( array $layout ) {
		$stored  = (array) FLBuilderModel::get_global_settings( false );
		$changes = array();
		foreach ( $layout as $key => $value ) {
			if ( ! isset( $stored[ $key ] ) || (string) $stored[ $key ] !== (string) $value ) {
				$changes[] = "{$key}: " . wp_json_encode( isset( $stored[ $key ] ) ? $stored[ $key ] : null ) . ' → ' . wp_json_encode( $value );
			}
		}
		if ( $changes ) {
			FLBuilderModel::save_global_settings( $layout );
			self::reload_forms();
		}
		return $changes;
	}

	/**
	 * BB bakes Global Settings into the row, column and module forms when it
	 * loads them (a new row's width is row_width_default): register them again
	 * so rows written later in this request get the new defaults.
	 */
	private static function reload_forms() {
		foreach ( array( 'row', 'column', 'module' ) as $form ) {
			require FL_BUILDER_DIR . "includes/{$form}-settings.php";
		}
		$ref = new ReflectionProperty( 'FLBuilderModel', 'settings_form_defaults' );
		$ref->setAccessible( true );
		$ref->setValue( null, array() );
	}


	private static function is_set( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $k => $v ) {
				// A unit alone ("px") is not a value.
				if ( 'unit' !== $k && self::is_set( $v ) ) {
					return true;
				}
			}
			return false;
		}
		return '' !== $value && null !== $value;
	}
}
