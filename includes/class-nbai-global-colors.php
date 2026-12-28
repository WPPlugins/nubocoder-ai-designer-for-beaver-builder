<?php
/**
 * BB Global Styles colors as the IR uses them: "@global:<label>" values
 * become the color plus a field connection, as the editor stores a pick from
 * Presets → Global Colors. BB then prints var(--fl-global-<label>), so
 * editing the global color updates every page (knowledge/bb-templates-globals.md,
 * "Global Styles").
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Global_Colors {

	/** @var array Palette colors of the IR being expanded that the site doesn't have yet. */
	private static $pending = array();

	/**
	 * Sets the colors of the IR's "palette" that `write` will create first
	 * (NBAI_Global_Colors::ensure_palette()): they resolve until then.
	 *
	 * @param array $colors label => color.
	 */
	public static function pending( array $colors ): void {
		self::$pending = array();
		foreach ( $colors as $label => $color ) {
			self::$pending[] = array(
				'label' => $label,
				'color' => $color,
				'uid'   => 'pending',
			);
		}
	}

	/**
	 * "@global:<label>" colors in a node's settings → the color's value plus
	 * a field connection to the BB global color. Run by NBAI_Ir and by
	 * NBAI_Builder for trees that skip the IR (an export rebuilt by `roundtrip`).
	 *
	 * @param array      $settings Node settings.
	 * @param array|null $fields   Schema fields, to check a field accepts the link.
	 * @return array [ settings, errors ]
	 */
	public static function link( array $settings, $fields = null ) {
		$errors = array();
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( 'connections' === $key || false === strpos( wp_json_encode( $value ), '"@global:' ) ) {
					continue;
				}
				// Inside a compound value (border, its shadow, a text shadow, a
				// gradient's colors): the editor stores one connection per color,
				// nested like the value, under the setting's key.
				$type = isset( $fields[ $key ]['type'] ) ? $fields[ $key ]['type'] : null;
				if ( 'background' === $key || 'background' === $type ) {
					$errors[] = "\"{$key}\": global colors aren't supported in box background layers yet; use a plain color";
					continue;
				}
				if ( $type && ! in_array( $type, array( 'border', 'gradient', 'typography' ), true ) ) {
					$errors[] = "\"{$key}\" can't be linked to a global color in BB";
					continue;
				}
				$links            = array();
				$settings[ $key ] = self::link_nested( $value, $key, $links, $errors );
				if ( $links ) {
					$settings['connections'][ $key ] = self::to_object( $links );
				}
				continue;
			}
			if ( ! is_string( $value ) || 0 !== strpos( $value, '@global:' ) ) {
				continue;
			}
			$label = substr( $value, 8 );
			$color = self::find( $label );
			if ( ! $color ) {
				$errors[] = "\"{$key}\": no global color \"{$label}\" (have: " . implode( ', ', wp_list_pluck( self::all(), 'label' ) ) . ')';
				continue;
			}
			if ( isset( $fields[ $key ] ) && ! in_array( 'color', isset( $fields[ $key ]['connections'] ) ? (array) $fields[ $key ]['connections'] : array(), true ) ) {
				$errors[] = "\"{$key}\" can't be linked to a global color in BB";
				continue;
			}
			// The value stays as a fallback: BB renders it if the global color
			// is deleted (the link's uid no longer exists).
			$settings[ $key ] = $color['color'];
			// Stored like the editor's: an array of connection objects.
			$settings['connections'][ $key ] = (object) array(
				'property' => 'global_color_' . $color['uid'],
				'object'   => 'site',
				'field'    => 'color',
				'settings' => null,
			);
		}
		if ( isset( $settings['connections'] ) && is_array( $settings['connections'] ) ) {
			// One order whatever order the colors came in (IR or export).
			ksort( $settings['connections'] );
		}
		return array( $settings, $errors );
	}

	/**
	 * "@global:<label>" strings inside a compound value → the color, and the
	 * connection at the same path in $links.
	 */
	private static function link_nested( array $value, $where, array &$links, array &$errors ) {
		foreach ( $value as $k => $v ) {
			if ( is_array( $v ) ) {
				$sub         = array();
				$value[ $k ] = self::link_nested( $v, "{$where}.{$k}", $sub, $errors );
				if ( $sub ) {
					$links[ $k ] = $sub;
				}
			} elseif ( is_string( $v ) && 0 === strpos( $v, '@global:' ) ) {
				$label = substr( $v, 8 );
				$color = self::find( $label );
				if ( ! $color ) {
					$errors[] = "\"{$where}.{$k}\": no global color \"{$label}\" (have: " . implode( ', ', wp_list_pluck( self::all(), 'label' ) ) . ')';
					continue;
				}
				$value[ $k ] = $color['color'];
				$links[ $k ] = array(
					'property' => 'global_color_' . $color['uid'],
					'object'   => 'site',
					'field'    => 'color',
					'settings' => null,
				);
			}
		}
		return $value;
	}

	/** Nested arrays → objects, as the editor's JSON decodes (list indexes become "0", "1" properties). */
	private static function to_object( array $value ) {
		$out = new stdClass();
		foreach ( $value as $k => $v ) {
			$out->{$k} = is_array( $v ) ? self::to_object( $v ) : $v;
		}
		return $out;
	}

	/** BB Global Styles colors: [{label, color, uid}]. */
	public static function all() {
		$colors = FLBuilderGlobalStyles::get_settings( false )->colors;
		return array_values(
			array_filter(
				(array) $colors,
				function ( $c ) {
					return is_array( $c ) && ! empty( $c['label'] ) && ! empty( $c['color'] ) && ! empty( $c['uid'] );
				}
			)
		);
	}

	/**
	 * A global color as the CSS variable BB's background-layer picker stores
	 * (FLControls::format_colors() "cssVar": var(--fl-global-<key>, <value>)).
	 *
	 * @return string|null
	 */
	public static function css_var( $label ) {
		$color = self::find( $label );
		if ( ! $color ) {
			return null;
		}
		$formatted = FLControls::format_colors( array( $color ) );
		return isset( $formatted[0]['cssVar'] ) ? $formatted[0]['cssVar'] : null;
	}

	/** A global color by label or CSS key ("Accent Warm" = "accent-warm"), also one pending from the IR's palette. */
	public static function find( $label ) {
		$key = FLBuilderGlobalStyles::label_to_key( $label );
		foreach ( array_merge( self::all(), self::$pending ) as $color ) {
			if ( FLBuilderGlobalStyles::label_to_key( $color['label'] ) === $key ) {
				return $color;
			}
		}
		return null;
	}

	/**
	 * An IR "palette" ({ label: color }) checked and normalized.
	 *
	 * @return array label => hex without # (as BB stores it).
	 */
	public static function palette_colors( $palette ) {
		// An empty object ({} decodes to an empty array) means no palette.
		if ( array() === $palette ) {
			return array();
		}
		if ( ! is_array( $palette ) || array_keys( $palette ) === range( 0, count( $palette ) - 1 ) ) {
			throw new InvalidArgumentException( 'must be an object { "Label": "#hex" }' );
		}
		$out = array();
		foreach ( $palette as $label => $color ) {
			if ( '' === FLBuilderGlobalStyles::label_to_key( $label ) ) {
				throw new InvalidArgumentException( "\"{$label}\" is not a usable label (letters, digits, spaces, dashes)" );
			}
			$out[ $label ] = NBAI_Css_Value::color( $color );
		}
		return $out;
	}

	/**
	 * Makes the site's global colors include a palette: adds missing labels,
	 * keeps every existing color's uid (links point to uids). A label that
	 * exists with another value is an error unless $update, which changes the
	 * value site-wide (every linked color follows).
	 *
	 * @return string[] What changed, for the log.
	 */
	public static function ensure_palette( $palette, $update = false ) {
		$wanted  = self::palette_colors( $palette );
		$current = array_values( array_filter( (array) FLBuilderGlobalStyles::get_settings( false )->colors ) );
		$changes = array();
		$clashes = array();
		foreach ( $wanted as $label => $color ) {
			$key   = FLBuilderGlobalStyles::label_to_key( $label );
			$found = false;
			foreach ( $current as $i => $c ) {
				if ( isset( $c['label'] ) && FLBuilderGlobalStyles::label_to_key( $c['label'] ) === $key ) {
					$found = true;
					if ( strtolower( ltrim( $c['color'], '#' ) ) !== strtolower( $color ) ) {
						if ( $update ) {
							$changes[]              = "{$label}: #{$c['color']} → #{$color}";
							$current[ $i ]['color'] = $color;
						} else {
							$clashes[] = "{$label} is #{$c['color']} on the site, #{$color} in the IR";
						}
					}
				}
			}
			if ( ! $found ) {
				$current[] = array(
					'label' => $label,
					'color' => $color,
				);
				$changes[] = "{$label}: added #{$color}";
			}
		}
		if ( $clashes ) {
			throw new RuntimeException( 'Global colors differ (pass --update-palette to change them site-wide): ' . implode( '; ', $clashes ) );
		}
		if ( $changes ) {
			// save_settings() keeps the uids it gets and gives new colors one.
			FLBuilderGlobalStyles::save_settings( array( 'colors' => $current ) );
		}
		return $changes;
	}
}
