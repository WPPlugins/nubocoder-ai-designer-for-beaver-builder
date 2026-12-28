<?php
/**
 * Expands the IR (docs/IR.md) into the tree NBAI_Builder takes, and
 * validates the result against the schema extracted from BB.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Ir {

	/** Module keys that are not settings. */
	const MODULE_RESERVED = array( 'type', 'version', 'settings', 'items', 'kept' );

	/** Max columns per group: BB's presets go up to 6. */
	const MAX_COLS = 6;

	/** @var string[] */
	public $errors = array();

	/** @var string[] */
	public $warnings = array();

	/** @var bool Expanding a component definition ("editable" allowed). */
	private $in_component = false;

	/** @var array Component name => instance field names, from the IR's "components". */
	private $component_fields = array();

	/** @var array Component name => "row" or "module" (its root), from the IR's "components". */
	private $component_roots = array();

	/** @var NBAI_Style */
	private $style;

	/** @var array Schema nodes from docs/schema.json, or built live. */
	private $schema;

	public function __construct() {
		$this->schema = NBAI_Schema::all();
		$this->style  = new NBAI_Style( $this->schema );
	}

	/**
	 * @param array $ir Decoded IR.
	 * @return array Tree for NBAI_Builder (only meaningful without errors).
	 */
	public function expand( array $ir ) {
		$tree = array();
		foreach ( array( 'title', 'template' ) as $key ) {
			if ( isset( $ir[ $key ] ) ) {
				$tree[ $key ] = $ir[ $key ];
			}
		}
		if ( empty( $ir['rows'] ) || ! is_array( $ir['rows'] ) ) {
			$this->errors[] = 'page: "rows" must be a non-empty list';
			return $tree;
		}
		// Colors of the IR's "palette" not yet on the site resolve against it
		// (`write` creates them first: NBAI_Global_Colors::ensure_palette()).
		NBAI_Global_Colors::pending( array() );
		if ( isset( $ir['palette'] ) ) {
			try {
				NBAI_Global_Colors::pending( NBAI_Global_Colors::palette_colors( $ir['palette'] ) );
			} catch ( InvalidArgumentException $e ) {
				$this->errors[] = 'palette: ' . $e->getMessage();
			}
		}
		$base = isset( $ir['base'] ) ? $this->base_css( $ir['base'] ) : '';
		if ( isset( $ir['components'] ) ) {
			$tree['components'] = $this->components( $ir['components'] );
			// A row component is a top-level section: it gets the page's base like any row.
			foreach ( $tree['components'] as $name => $def ) {
				$own = isset( $def['tree']['settings']['bb_css_code'] ) ? $def['tree']['settings']['bb_css_code'] : '';
				// An exported definition already has it.
				if ( '' !== $base && isset( $def['tree']['groups'] ) && 0 !== strpos( $own, $base ) ) {
					$tree['components'][ $name ]['tree']['settings']['bb_css_code'] = trim( $base . ' ' . $own );
				}
			}
		}
		$tree['rows'] = array();
		foreach ( array_values( $ir['rows'] ) as $i => $row ) {
			// A top-level entry is a row, or a container module (box).
			$node = is_array( $row ) && ( isset( $row['type'] ) || isset( $row['component'] ) )
				? $this->item( $row, "rows[{$i}]", false, true )
				: $this->row( $row, "rows[{$i}]" );
			if ( '' !== $base && isset( $node['settings'] ) ) {
				$own                             = isset( $node['settings']['bb_css_code'] ) ? $node['settings']['bb_css_code'] : '';
				$node['settings']['bb_css_code'] = trim( $base . ' ' . $own );
			}
			$tree['rows'][] = $node;
		}
		$this->errors = array_merge( $this->errors, $this->style->errors );
		return $tree;
	}

	/**
	 * IR "components": name => { title, node } → name => { title, tree }.
	 * The node is one module (usually a box) or one row (cols/groups), whose
	 * modules may declare "editable": { instance field: setting } and which
	 * may place other components.
	 */
	private function components( $defs ) {
		$out = array();
		if ( ! is_array( $defs ) ) {
			$this->errors[] = 'components: must be an object { name: { title, node } }';
			return $out;
		}
		// Fields and roots first, so a component can place one defined after it.
		foreach ( $defs as $name => $def ) {
			if ( is_array( $def ) && isset( $def['node'] ) && is_array( $def['node'] ) ) {
				$node                            = NBAI_Ir_Components::module_root( $def['node'] );
				$defs[ $name ]['node']           = $node;
				$this->component_roots[ $name ]  = NBAI_Ir_Components::root_kind( $node );
				$this->component_fields[ $name ] = NBAI_Ir_Components::fields( $node );
			}
		}
		foreach ( $defs as $name => $def ) {
			$where = "components.{$name}";
			if ( ! is_array( $def ) || empty( $def['node'] ) || ! is_array( $def['node'] ) ) {
				$this->errors[] = "{$where}: needs \"node\" (one module, usually a box, or one row)";
				continue;
			}
			$this->check_keys( $def, array( 'title', 'node' ), $where );
			$this->in_component = true;
			if ( 'row' === $this->component_roots[ $name ] ) {
				$tree = $this->row( $def['node'], "{$where}.node" );
			} elseif ( 'column' === $this->component_roots[ $name ] ) {
				// One column, built in a one-column row; BB stores it at 100%.
				$node = $def['node'];
				unset( $node['w'], $node['size'] );
				$cols = $this->cols( array( $node ), "{$where}.node", false );
				$tree = $cols ? $cols[0] + array( 'column' => true ) : array();
			} else {
				$tree = $this->item( $def['node'], "{$where}.node", false );
			}
			$this->in_component = false;
			if ( 'module' === $this->component_roots[ $name ] && empty( $tree['type'] ) ) {
				$this->errors[] = "{$where}.node: must be a module, a row or a column";
				continue;
			}
			if ( in_array( $name, NBAI_Components::uses( $tree ), true ) ) {
				$this->errors[] = "{$where}: places itself";
			}
			$this->errors = array_merge( $this->errors, NBAI_Ir_Components::shared_field_errors( $name, $def['node'], $defs ) );
			$out[ $name ] = array(
				'title' => isset( $def['title'] ) ? $def['title'] : ucwords( str_replace( '-', ' ', $name ) ),
				'tree'  => $tree,
			);
		}
		return $out;
	}

	/**
	 * "editable" on a row or column of a row component: { field: BB setting }.
	 * Settings are BB keys of that node (the row's "bg_color", a column's "bg_color"…).
	 */
	private function node_editable( $node_type, array $node, $where ) {
		if ( ! isset( $node['editable'] ) ) {
			return null;
		}
		$editable = $node['editable'];
		if ( ! $this->in_component ) {
			$this->errors[] = "{$where}: \"editable\" only works inside a component definition";
			return null;
		}
		if ( ! is_array( $editable ) || ! $editable || array_keys( $editable ) === range( 0, count( $editable ) - 1 ) ) {
			$this->errors[] = "{$where}: \"editable\" maps instance field names to this {$node_type}'s settings: { \"background\": \"bg_color\" }";
			return null;
		}
		foreach ( $editable as $field => $setting ) {
			if ( ! isset( $this->schema[ $node_type ]['fields'][ $setting ] ) ) {
				$this->errors[] = "{$where}.editable.{$field}: {$node_type} has no setting \"{$setting}\"";
			}
		}
		return $editable;
	}

	/**
	 * A component instance: { "component": name, "fields": { field: value } }.
	 * Fields are checked against the IR's definition, or the site's component.
	 * A row component goes at the top level only.
	 */
	private function instance( array $item, $where, $top = false, $place = 'item' ) {
		$this->check_keys( $item, $this->in_component ? array( 'component', 'fields', 'editable' ) : array( 'component', 'fields' ), $where );
		$name   = $item['component'];
		$values = isset( $item['fields'] ) ? $item['fields'] : array();
		if ( ! is_array( $values ) ) {
			$this->errors[] = "{$where}.fields: must be an object { field: value }";
			$values         = array();
		}
		if ( isset( $this->component_fields[ $name ] ) ) {
			$known = $this->component_fields[ $name ];
		} else {
			$post_id = NBAI_Components::find( $name );
			if ( ! $post_id ) {
				$this->errors[] = "{$where}: no component \"{$name}\" (define it in \"components\" or create it in BB)";
				return array();
			}
			$known = array_keys( NBAI_Components::fields( $post_id ) );
		}
		$root = isset( $this->component_roots[ $name ] ) ? $this->component_roots[ $name ] : NBAI_Components::root_type( $name );
		if ( 'row' === $root && ! $top ) {
			$this->errors[] = "{$where}: \"{$name}\" is a row component; place it at the top level (in \"rows\")";
		} elseif ( 'column' === $root && 'column' !== $place ) {
			$this->errors[] = "{$where}: \"{$name}\" is a column component; place it in a row's \"cols\"";
		} elseif ( 'column' === $place && 'column' !== $root ) {
			$this->errors[] = "{$where}: \"{$name}\" is not a column component; only columns go in \"cols\"";
		}
		$out = array(
			'component' => $name,
			'fields'    => $values,
		);
		// Inside a component: { outer field: field of this one } lets each outer instance set it.
		if ( isset( $item['editable'] ) ) {
			if ( ! is_array( $item['editable'] ) || ! $item['editable'] ) {
				$this->errors[] = "{$where}.editable: maps fields of the outer component to fields of \"{$name}\": { \"cta\": \"label\" }";
			} else {
				foreach ( $item['editable'] as $field => $inner ) {
					if ( ! in_array( $inner, $known, true ) ) {
						$this->errors[] = "{$where}.editable.{$field}: component \"{$name}\" has no field \"{$inner}\" (has: " . implode( ', ', $known ) . ')';
					}
				}
				$out['editable'] = $item['editable'];
			}
		}
		foreach ( $values as $field => $value ) {
			if ( ! in_array( $field, $known, true ) ) {
				$this->errors[] = "{$where}.fields: component \"{$name}\" has no field \"{$field}\" (has: " . implode( ', ', $known ) . ')';
			} elseif ( null !== $value && ! is_scalar( $value ) ) {
				// BB renders instance values as its settings: a link or text given as an object
				// breaks the module's render (a 500 on write, after a clean dry run).
				$this->errors[] = "{$where}.fields.{$field}: a field takes a string (text, HTML, a URL, a color, \"@image:…\"), not " . ( is_array( $value ) && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ? 'an object' : 'a list' ) . ': a link is "/signup", not {"url": …}';
			}
		}
		return $out;
	}

	/**
	 * The design's body text (IR "base") as node CSS for each top-level node.
	 * Wrappers BB adds around content (button wraps, icon cells, list items)
	 * inherit their line box from it; without it they inherit the theme's body
	 * text and BB's Global Styles text typography, which can change any site
	 * (knowledge/gotchas.md, "Site-wide text styles").
	 */
	private function base_css( $base ) {
		if ( ! is_array( $base ) ) {
			$this->errors[] = 'page: "base" must be an object ({ "font": {…}, "color": "#…" })';
			return '';
		}
		$this->check_keys( $base, array( 'font', 'color' ), 'base' );
		$props = array();
		try {
			if ( isset( $base['font'] ) ) {
				$props = FLBuilderCSS::typography_field_props( NBAI_Css_Value::typography( $base['font'] ) );
			}
			if ( isset( $base['color'] ) ) {
				$color = NBAI_Css_Value::color( $base['color'] );
				if ( 0 === strpos( $color, '@global:' ) ) {
					// Node CSS has no field connection: use BB's variable.
					$found = NBAI_Global_Colors::find( substr( $color, 8 ) );
					if ( ! $found ) {
						throw new InvalidArgumentException( 'no global color "' . substr( $color, 8 ) . '"' );
					}
					$prefix         = FLBuilderGlobalStyles::get_settings( false )->prefix;
					$prefix         = $prefix ? FLBuilderGlobalStyles::label_to_key( $prefix ) : 'fl-global';
					$props['color'] = 'var(--' . $prefix . '-' . FLBuilderGlobalStyles::label_to_key( $found['label'] ) . ')';
				} else {
					$props['color'] = FLBuilderColor::hex_or_rgb( $color );
				}
			}
		} catch ( InvalidArgumentException $e ) {
			$this->errors[] = 'base: ' . $e->getMessage();
			return '';
		}
		$css = '';
		foreach ( $props as $prop => $value ) {
			$css .= "{$prop}: {$value}; ";
		}
		return trim( $css );
	}

	private function row( $row, $where ) {
		if ( ! is_array( $row ) ) {
			$this->errors[] = "{$where}: must be an object";
			return array();
		}
		$this->check_keys( $row, array( 'settings', 'kept', 'class', 'cols', 'groups', 'style', 'style@lg', 'style@md', 'style@sm', 'editable' ), $where );
		$editable = $this->node_editable( 'row', $row, $where );
		unset( $row['editable'] );
		$out = array( 'settings' => $this->settings( 'row', $row, $where ) );
		if ( $editable ) {
			$out['editable'] = $editable;
		}

		if ( isset( $row['cols'] ) && isset( $row['groups'] ) ) {
			$this->errors[] = "{$where}: use \"cols\" or \"groups\", not both";
		}
		$groups = isset( $row['groups'] ) ? $row['groups'] : ( isset( $row['cols'] ) ? array( $row['cols'] ) : null );
		if ( ! $groups ) {
			$this->errors[] = "{$where}: needs \"cols\" (or \"groups\")";
			return $out;
		}
		$out['groups'] = array();
		foreach ( array_values( $groups ) as $g => $cols ) {
			$out['groups'][] = $this->cols( $cols, isset( $row['groups'] ) ? "{$where}.groups[{$g}]" : "{$where}.cols", false );
		}
		return $out;
	}

	private function cols( $cols, $where, $nested ) {
		if ( ! is_array( $cols ) || ! $cols ) {
			$this->errors[] = "{$where}: must be a non-empty list of columns";
			return array();
		}
		$max = $nested ? 4 : self::MAX_COLS;
		if ( count( $cols ) > $max ) {
			$this->errors[] = "{$where}: " . count( $cols ) . " columns; max {$max}" . ( $nested ? ' in a nested group' : '' );
		}

		$out   = array();
		$sizes = array();
		foreach ( array_values( $cols ) as $c => $col ) {
			$at = "{$where}[{$c}]";
			if ( ! is_array( $col ) ) {
				$this->errors[] = "{$at}: must be an object";
				continue;
			}
			if ( isset( $col['component'] ) ) {
				// A column component: { component, fields, w }.
				$size = isset( $col['w'] ) ? $col['w'] : ( isset( $col['size'] ) ? $col['size'] : null );
				unset( $col['w'], $col['size'] );
				$node = $this->instance( $col, $at, false, 'column' );
				if ( null !== $size ) {
					if ( ! is_numeric( $size ) || $size <= 0 || $size > 100 ) {
						$this->errors[] = "{$at}: width must be a number between 0 and 100";
					}
					$node['size'] = $size;
					$sizes[]      = (float) $size;
				}
				$out[] = $node;
				continue;
			}
			$this->check_keys( $col, array( 'w', 'size', 'settings', 'kept', 'class', 'items', 'style', 'style@lg', 'style@md', 'style@sm', 'editable' ), $at );
			$editable = $this->node_editable( 'column', $col, $at );
			unset( $col['editable'] );
			$node = array( 'settings' => $this->settings( 'column', $col, $at ) );
			if ( $editable ) {
				$node['editable'] = $editable;
			}
			$size = isset( $col['w'] ) ? $col['w'] : ( isset( $col['size'] ) ? $col['size'] : null );
			if ( null !== $size ) {
				if ( ! is_numeric( $size ) || $size <= 0 || $size > 100 ) {
					$this->errors[] = "{$at}: width must be a number between 0 and 100";
				}
				$node['size'] = $size;
				$sizes[]      = (float) $size;
			}
			$node['items'] = array();
			foreach ( isset( $col['items'] ) ? array_values( (array) $col['items'] ) : array() as $i => $item ) {
				$node['items'][] = $this->item( $item, "{$at}.items[{$i}]", $nested );
			}
			$out[] = $node;
		}

		// Sizes that match BB's preset stay numbers (BB keeps the preset);
		// custom sizes become strings, as the editor's settings panel stores them.
		$preset = 1 === count( $out ) ? '1-col' : count( $out ) . '-cols';
		foreach ( $out as $i => $node ) {
			if ( isset( $node['size'], FLBuilderModel::$row_layouts[ $preset ][ $i ] ) && is_numeric( $node['size'] )
				&& abs( $node['size'] - FLBuilderModel::$row_layouts[ $preset ][ $i ] ) < 0.001 ) {
				$out[ $i ]['size'] = FLBuilderModel::$row_layouts[ $preset ][ $i ];
			} elseif ( isset( $node['size'] ) ) {
				$out[ $i ]['size'] = (string) $node['size'];
			}
		}

		if ( $sizes && count( $sizes ) !== count( $out ) ) {
			$this->errors[] = "{$where}: give a width to every column or to none";
		} elseif ( $sizes && abs( array_sum( $sizes ) - 100 ) > 0.1 ) {
			$this->errors[] = "{$where}: column widths add up to " . array_sum( $sizes ) . ', not 100';
		}
		return $out;
	}

	private function item( $item, $where, $nested, $top = false ) {
		if ( ! is_array( $item ) ) {
			$this->errors[] = "{$where}: must be an object";
			return array();
		}
		if ( isset( $item['cols'] ) ) {
			if ( $nested ) {
				$this->errors[] = "{$where}: only one level of nested columns";
			}
			return array( 'cols' => $this->cols( $item['cols'], "{$where}.cols", true ) );
		}
		if ( isset( $item['component'] ) ) {
			return $this->instance( $item, $where, $top );
		}
		if ( empty( $item['type'] ) ) {
			$this->errors[] = "{$where}: a module needs \"type\" (or \"cols\" for a nested group)";
			return array();
		}
		$type = $item['type'];
		if ( ! isset( FLBuilderModel::$modules[ $type ] ) ) {
			$this->errors[] = "{$where}: unknown module type \"{$type}\"";
			return array();
		}
		if ( ! in_array( $type, array_merge( NBAI_Schema::V1_MODULES, NBAI_Schema::V2_MODULES ), true ) && ! in_array( $type, NBAI_Schema::companion_types(), true ) ) {
			$this->warnings[] = "{$where}: module \"{$type}\" is outside v1; settings are not validated";
		}
		$accepts = FLBuilderModel::$modules[ $type ]->accepts_children();
		if ( $top && ! $accepts ) {
			$this->errors[] = "{$where}: only rows and container modules (box) can be top-level; wrap \"{$type}\" in a row";
		}
		if ( isset( $item['preset'] ) ) {
			list( $item, $errors ) = NBAI_Presets::apply( $item, $where );
			$this->errors          = array_merge( $this->errors, $errors );
		}
		if ( 'pricing-table' === $type && isset( $item['pricing_columns'] ) && is_array( $item['pricing_columns'] ) ) {
			foreach ( $item['pricing_columns'] as $i => $column ) {
				try {
					$item['pricing_columns'][ $i ] = NBAI_Pricing_Style::column( $column );
				} catch ( InvalidArgumentException $e ) {
					$this->errors[] = "{$where}.pricing_columns[{$i}].style: " . $e->getMessage();
				}
			}
		}
		$editable = null;
		if ( isset( $item['editable'] ) ) {
			$editable = $item['editable'];
			unset( $item['editable'] );
			if ( ! $this->in_component ) {
				$this->errors[] = "{$where}: \"editable\" only works inside a component definition";
			} elseif ( ! is_array( $editable ) || ! $editable || array_keys( $editable ) === range( 0, count( $editable ) - 1 ) ) {
				$this->errors[] = "{$where}: \"editable\" maps instance field names to this module's settings: { \"title\": \"heading\" }";
				$editable       = null;
			}
		}
		$out = array(
			'type'     => $type,
			'settings' => $this->settings( $type, $item, $where ),
		);
		if ( $editable ) {
			foreach ( $editable as $field => $setting ) {
				if ( ! array_key_exists( $setting, $out['settings'] ) && ! isset( $this->schema[ $type ]['fields'][ $setting ] ) ) {
					$this->errors[] = "{$where}.editable.{$field}: {$type} has no setting \"{$setting}\"";
				}
			}
			$out['editable'] = $editable;
		}
		if ( isset( $item['version'] ) ) {
			$out['version'] = (int) $item['version'];
		}
		// BB's default "WordPress" is not an option and renders no video.
		if ( 'video' === $type && empty( $out['settings']['video_type'] ) ) {
			$this->errors[] = "{$where}: set \"video_type\" (embed with \"embed_code\", or media_library with \"video\"); BB's default renders nothing";
		}
		if ( isset( $item['items'] ) && $accepts ) {
			$out['items'] = array();
			foreach ( array_values( (array) $item['items'] ) as $i => $child ) {
				if ( is_array( $child ) && isset( $child['cols'] ) ) {
					$this->errors[] = "{$where}.items[{$i}]: columns can't go inside a box; use nested boxes";
					continue;
				}
				$out['items'][] = $this->item( $child, "{$where}.items[{$i}]", $nested );
			}
		}
		return $out;
	}

	/**
	 * Merges, in order: expanded style (base, then lg/md/sm), module
	 * shorthand keys, then raw "settings". Validates the result.
	 */
	private function settings( $node_type, array $node, $where ) {
		// Code the node already had (export's signed "kept", checked at the API's door): first, so style keys win.
		$out = isset( $node['kept']['code'] ) && is_array( $node['kept']['code'] ) ? $node['kept']['code'] : array();
		foreach ( NBAI_Style::BREAKPOINTS as $bp => $suffix ) {
			$key = '' === $bp ? 'style' : "style@{$bp}";
			if ( isset( $node[ $key ] ) ) {
				if ( ! is_array( $node[ $key ] ) ) {
					$this->errors[] = "{$where}: \"{$key}\" must be an object";
					continue;
				}
				$out = array_replace_recursive( $out, $this->style->expand( $node_type, $node[ $key ], $bp, "{$where}.{$key}" ) );
			}
		}
		if ( ! in_array( $node_type, array( 'row', 'column' ), true ) ) {
			// "items" is a container's children, but a setting of modules that
			// have an "items" field (accordion, tabs…).
			$reserved = isset( FLBuilderModel::$modules[ $node_type ] ) && FLBuilderModel::$modules[ $node_type ]->accepts_children()
				? self::MODULE_RESERVED
				: array_diff( self::MODULE_RESERVED, array( 'items' ) );
			foreach ( $node as $key => $value ) {
				if ( ! in_array( $key, $reserved, true ) && 0 !== strpos( $key, 'style' ) ) {
					$out[ $key ] = $value;
				}
			}
		}
		// BB's Advanced → Class: the hook for the user's own CSS (Additional CSS); names only.
		if ( isset( $node['class'] ) ) {
			if ( ! is_string( $node['class'] ) || ! preg_match( '/^-?[a-zA-Z_][\w-]*(\s+-?[a-zA-Z_][\w-]*)*$/', trim( $node['class'] ) ) ) {
				$this->errors[] = "{$where}: \"class\" must be class names separated by spaces (e.g. \"nbai-c-card\")";
			} else {
				$out['class'] = trim( preg_replace( '/\s+/', ' ', $node['class'] ) );
			}
		}
		$out = NBAI_Bb_Fixes::pin_mobile_spacing( $out );
		if ( 'row' === $node_type ) {
			$out = NBAI_Bb_Fixes::pin_row_sides( $out );
		}

		// Per-node CSS (BB's Advanced → CSS field, scoped to the node by BB),
		// all of it written by the plugin, each part marked (NBAI_Style_Css::segment())
		// so a patch replaces only what it changes. `css` in a style is the
		// plugin's own (presets, dev tools): requests can't carry it (NBAI_Sanitizer).
		$parts = array();
		try {
			$parts[] = NBAI_Style_Css::segment( 'fixes', NBAI_Bb_Fixes::module_css( $node_type, $node, $out, '' ) );
		} catch ( InvalidArgumentException $e ) {
			$this->errors[] = "{$where}.style: " . $e->getMessage();
		}
		if ( isset( $node['style']['css'] ) ) {
			$parts[] = NBAI_Style_Css::segment( 'css', NBAI_Bb_Fixes::win_descendants( $node_type, trim( $node['style']['css'] ) ) );
		}
		// `css` in style@lg/@md/@sm: the same CSS inside BB's breakpoint.
		$parts[] = NBAI_Style_Css::segment( 'css@bp', NBAI_Bb_Fixes::win_descendants( $node_type, NBAI_Bb_Fixes::breakpoint_css( $node ) ) );
		// Style keys BB has no setting for (text_wrap, hover, clip…): CSS from checked values.
		try {
			$base = isset( $node['style'] ) && is_array( $node['style'] ) ? $node['style'] : array();
			foreach ( NBAI_Style_Css::by_key( $node_type, $base ) as $key => $key_css ) {
				$parts[] = NBAI_Style_Css::segment( $key, NBAI_Bb_Fixes::win_descendants( $node_type, $key_css ) );
			}
			foreach ( array( 'lg', 'md', 'sm' ) as $bp ) {
				if ( isset( $node[ "style@{$bp}" ] ) && is_array( $node[ "style@{$bp}" ] ) ) {
					foreach ( NBAI_Style_Css::by_key( $node_type, $node[ "style@{$bp}" ], true, $base ) as $key => $key_css ) {
						$parts[] = NBAI_Style_Css::segment( "{$key}@{$bp}", NBAI_Bb_Fixes::win_descendants( $node_type, NBAI_Bb_Fixes::at_breakpoints( array( $bp => $key_css ) ) ) );
					}
				}
			}
		} catch ( InvalidArgumentException $e ) {
			$this->errors[] = "{$where}.style: " . $e->getMessage();
		}
		$css = trim( implode( ' ', array_filter( $parts, 'strlen' ) ) );
		// A raw `bb_css_code` key on the node (BB's own setting) is the node's own CSS: kept, last.
		$css = trim( $css . ' ' . ( isset( $out['bb_css_code'] ) ? (string) $out['bb_css_code'] : '' ) );
		if ( '' !== $css ) {
			$out['bb_css_code'] = $css;
		}
		if ( isset( $node['settings'] ) ) {
			$out = array_replace( $out, (array) $node['settings'] );
		}
		$out = $this->link_global_colors( $node_type, $out, $where );
		$this->validate_settings( $node_type, $out, $where );
		return $out;
	}

	/**
	 * "@global:<label>" colors → the color's value plus a field connection to
	 * the BB global color, as the editor stores a pick from Presets → Global
	 * Colors. BB then prints var(--fl-global-<label>), so editing the global
	 * color updates the page (knowledge/bb-templates-globals.md, "Global Styles").
	 */
	private function link_global_colors( $node_type, array $settings, $where ) {
		$fields                    = isset( $this->schema[ $node_type ] ) ? $this->schema[ $node_type ]['fields'] : null;
		list( $settings, $errors ) = NBAI_Global_Colors::link( $settings, $fields );
		foreach ( $errors as $error ) {
			$this->errors[] = "{$where}: {$error}";
		}
		return $settings;
	}

	/**
	 * Checks keys exist in BB's form and select values are allowed.
	 */
	private function validate_settings( $node_type, array $settings, $where ) {
		if ( ! isset( $this->schema[ $node_type ] ) ) {
			return;
		}
		$fields = $this->schema[ $node_type ]['fields'];
		$known  = array();
		foreach ( $fields as $name => $field ) {
			foreach ( array_keys( $field['keys'] ) as $stored ) {
				$known[ $stored ] = $name;
			}
			$known[ $name ] = $name;
		}
		foreach ( $settings as $key => $value ) {
			if ( 'connections' === $key ) {
				continue;
			}
			if ( ! isset( $known[ $key ] ) ) {
				// photo_src-like keys are filled by bbgen and BB.
				if ( preg_match( '/_src$/', $key ) && isset( $known[ substr( $key, 0, -4 ) ] ) ) {
					continue;
				}
				// IR style keys written next to the module's settings.
				$hint           = in_array( $key, array( 'css', 'padding', 'margin', 'bg', 'color', 'font', 'radius', 'border', 'shadow', 'gap', 'max_width', 'width', 'link_color', 'link_hover_color', 'hover_color', 'align' ), true )
					? " (an IR style key: put it inside \"style\", e.g. \"style\": { \"{$key}\": … })"
					: self::suggest( $key, array_keys( $known ) );
				$this->errors[] = "{$where}: unknown setting \"{$key}\" for {$node_type}{$hint}";
				continue;
			}
			$field = $fields[ $known[ $key ] ];
			if ( 'select' === $field['type'] && $key === $known[ $key ] && isset( $field['options'] ) && is_scalar( $value )
				&& ! array_key_exists( (string) $value, $field['options'] ) ) {
				$this->errors[] = "{$where}: \"{$key}\" is \"{$value}\"; allowed: " . self::option_list( $field['options'] );
			}
			// Fields BB prints into the page's CSS: the whole value must be one (no CSS can ride along).
			if ( $key === $known[ $key ] && is_scalar( $value ) && '' !== (string) $value ) {
				if ( 'color' === $field['type'] ) {
					try {
						NBAI_Css_Value::color( $value );
					} catch ( InvalidArgumentException $e ) {
						$this->errors[] = "{$where}: \"{$key}\": " . $e->getMessage();
					}
				} elseif ( 'unit' === $field['type'] && ! is_numeric( $value ) ) {
					$this->errors[] = "{$where}: \"{$key}\" is a number (its unit is a separate \"{$key}_unit\" setting)";
				}
			}
		}
	}

	/**
	 * A select's stored values, with the editor's label where it differs
	 * ("0 (No), 1 (Yes)"): agents read the labels in BB's form and send them.
	 */
	private static function option_list( array $options ): string {
		$list = array();
		foreach ( $options as $stored => $label ) {
			$label  = is_string( $label ) ? wp_strip_all_tags( $label ) : '';
			$list[] = '' !== $label && 0 !== strcasecmp( $label, (string) $stored ) ? "{$stored} ({$label})" : (string) $stored;
		}
		return implode( ', ', $list );
	}

	private function check_keys( array $node, array $allowed, $where ) {
		foreach ( array_keys( $node ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				$this->errors[] = "{$where}: unknown key \"{$key}\" (allowed: " . implode( ', ', $allowed ) . ')';
			}
		}
	}

	private static function suggest( $key, array $known ) {
		$best = null;
		$dist = 4;
		foreach ( $known as $candidate ) {
			$d = levenshtein( $key, $candidate );
			if ( $d < $dist ) {
				$dist = $d;
				$best = $candidate;
			}
		}
		return $best ? " (did you mean \"{$best}\"?)" : '';
	}
}
