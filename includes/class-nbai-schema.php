<?php
/**
 * Extracts the settings schema of rows, columns and modules from BB's own
 * settings forms, so nothing about the format is guessed.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;
class NBAI_Schema {

	/** Module types the IR supports in v1. */
	const V1_MODULES = array( 'heading', 'rich-text', 'photo', 'button', 'icon', 'separator', 'html', 'cta', 'callout', 'list', 'video' );

	/** Modules added after v1 (layout containers). */
	const V2_MODULES = array( 'box', 'accordion', 'tabs', 'pricing-table', 'testimonials', 'gallery', 'button-group', 'icon-group', 'menu', 'contact-form' );

	/** Suffixes BB adds to responsive fields, in order. */
	const BREAKPOINTS = array( 'large', 'medium', 'responsive' );

	/**
	 * Schema for every v1/v2 node type and the site's SMC modules, keyed by node type (row, column, modules).
	 *
	 * @return array
	 */
	public static function all() {
		$schema = array(
			'row'    => self::node( FLBuilderModel::$settings_forms['row']['tabs'], FLBuilderModel::get_row_defaults() ),
			'column' => self::node( FLBuilderModel::$settings_forms['col']['tabs'], FLBuilderModel::get_col_defaults() ),
		);
		foreach ( array_merge( self::V1_MODULES, self::V2_MODULES, self::companion_types() ) as $type ) {
			if ( isset( FLBuilderModel::$modules[ $type ] ) ) {
				$module          = FLBuilderModel::$modules[ $type ];
				$schema[ $type ] = self::node( $module->form, FLBuilderModel::get_module_defaults( $type ) );

				$schema[ $type ]['name']    = $module->name;
				$schema[ $type ]['version'] = FLBuilderModuleDeprecations::get_module_version( $type );
			}
		}
		return $schema;
	}

	/**
	 * Module types from César's companion plugins, validated like BB's own:
	 * the NuboCoder Carousel and the site's SMC modules.
	 *
	 * @return string[]
	 */
	public static function companion_types(): array {
		$types = array_values( array_filter( array_keys( FLBuilderModel::$modules ), array( 'NBAI_Smc', 'is_type' ) ) );
		if ( isset( FLBuilderModel::$modules['carousel'] ) && FLBuilderModel::$modules['carousel'] instanceof Nubocoder_Bb_Carousel_Module_Carousel ) {
			$types[] = 'carousel';
		}
		return $types;
	}

	/**
	 * Keys of the nested form fields (repeaters) of a node type.
	 *
	 * @param string $type 'row', 'column' or a module type.
	 * @return string[]
	 */
	public static function form_fields( $type ) {
		return self::keys_of_type( $type, 'form' );
	}

	/**
	 * Keys of the photo fields of a node type (each has a "<key>_src" twin).
	 *
	 * @param string $type 'row', 'column' or a module type.
	 * @return string[]
	 */
	public static function photo_fields( $type ) {
		return self::keys_of_type( $type, 'photo' );
	}

	/**
	 * Keys of a node type's fields of one field type.
	 *
	 * @param string $type       'row', 'column' or a module type.
	 * @param string $field_type BB field type ('form', 'photo'…).
	 * @return string[]
	 */
	private static function keys_of_type( $type, $field_type ) {
		static $cache = array();
		if ( ! isset( $cache[ $type ] ) ) {
			if ( 'row' === $type ) {
				$tabs = FLBuilderModel::$settings_forms['row']['tabs'];
			} elseif ( 'column' === $type ) {
				$tabs = FLBuilderModel::$settings_forms['col']['tabs'];
			} else {
				$tabs = isset( FLBuilderModel::$modules[ $type ] ) ? FLBuilderModel::$modules[ $type ]->form : array();
			}
			$cache[ $type ] = array();
			foreach ( self::walk( $tabs ) as $key => $field ) {
				$cache[ $type ][ $field['type'] ?? '' ][] = $key;
			}
		}
		return $cache[ $type ][ $field_type ] ?? array();
	}

	/**
	 * Builds the schema of one node from its form tabs and its flat defaults.
	 *
	 * @param array  $tabs     Form tabs.
	 * @param object $defaults Flat default settings as BB stores them.
	 * @return array
	 */
	public static function node( $tabs, $defaults ) {
		$defaults = (array) $defaults;
		$fields   = array();
		$forms    = array();

		foreach ( self::walk( $tabs ) as $key => $field ) {
			$fields[ $key ] = self::field( $field );
			if ( 'form' === $field['type'] && isset( $field['form'] ) && ! isset( $forms[ $field['form'] ] ) ) {
				$forms[ $field['form'] ] = self::nested_form( $field['form'] );
			}
		}

		// Assign each stored key to the field that produces it (longest prefix).
		$names = array_keys( $fields );
		usort(
			$names,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$unmapped = array();
		foreach ( $defaults as $stored => $value ) {
			$owner = null;
			foreach ( $names as $name ) {
				if ( $stored === $name || 0 === strpos( $stored, $name . '_' ) ) {
					$owner = $name;
					break;
				}
			}
			if ( $owner ) {
				$fields[ $owner ]['keys'][ $stored ] = $value;
			} else {
				$unmapped[ $stored ] = $value;
			}
		}

		return array(
			'fields'   => $fields,
			'forms'    => $forms,
			'unmapped' => $unmapped,
		);
	}

	/**
	 * Yields every field in a form, with its tab and section.
	 */
	private static function walk( $tabs ) {
		$out = array();
		foreach ( (array) $tabs as $tab_key => $tab ) {
			if ( ! is_array( $tab ) || empty( $tab['sections'] ) ) {
				continue;
			}
			foreach ( $tab['sections'] as $section_key => $section ) {
				foreach ( isset( $section['fields'] ) ? $section['fields'] : array() as $key => $field ) {
					$field['_tab']     = $tab_key;
					$field['_section'] = $section_key;
					$out[ $key ]       = $field;
				}
			}
		}
		return $out;
	}

	/**
	 * Keeps the parts of a field definition that matter for writing data.
	 */
	private static function field( array $field ) {
		$out = array(
			'type'       => $field['type'],
			'label'      => isset( $field['label'] ) ? wp_strip_all_tags( $field['label'] ) : '',
			'tab'        => $field['_tab'],
			'section'    => $field['_section'],
			'responsive' => ! empty( $field['responsive'] ),
		);
		foreach ( array( 'options', 'units', 'default_unit', 'form', 'multiple', 'show_alpha', 'show_reset', 'connections', 'keys' ) as $prop ) {
			if ( isset( $field[ $prop ] ) ) {
				$out[ $prop ] = $field[ $prop ];
			}
		}
		if ( isset( $out['options'] ) ) {
			$out['options'] = self::flatten_options( $out['options'] );
		}
		if ( isset( $field['toggle'] ) ) {
			$out['toggle'] = array_map(
				function ( $t ) {
					return array_intersect_key( (array) $t, array_flip( array( 'fields', 'sections', 'tabs' ) ) );
				},
				$field['toggle']
			);
		}
		$out['keys'] = array();
		return $out;
	}

	/**
	 * Select options may be grouped (optgroups); returns value => label.
	 */
	private static function flatten_options( $options ) {
		$flat = array();
		foreach ( (array) $options as $value => $label ) {
			if ( is_array( $label ) && isset( $label['options'] ) ) {
				$flat += self::flatten_options( $label['options'] );
			} elseif ( is_array( $label ) ) {
				$flat[ $value ] = isset( $label['label'] ) ? $label['label'] : $value;
			} else {
				$flat[ $value ] = wp_strip_all_tags( $label );
			}
		}
		return $flat;
	}

	private static function nested_form( $name ) {
		if ( ! isset( FLBuilderModel::$settings_forms[ $name ] ) ) {
			return null;
		}
		$form = FLBuilderModel::$settings_forms[ $name ];
		$tabs = isset( $form['tabs'] ) ? $form['tabs'] : array();
		return self::node( $tabs, FLBuilderModel::get_settings_form_defaults( $name ) );
	}
}
