<?php
/**
 * BB Components (2.10+, "dynamic globals"): a saved global node whose marked
 * fields each instance fills in. The plugin writes them from the IR's "components"
 * and places instances with `{ "component": name, "fields": {...} }`, the way
 * the editor does (knowledge/bb-templates-globals.md, "Components").
 *
 * Template node ids are derived from the component name and each node's path,
 * so rewriting a component keeps the instances on other pages linked (their
 * values are keyed by the template's child node ids).
 *
 * The root is a module (usually a box) or a row (a whole section: header,
 * footer, CTA band). A component may hold instances of other components;
 * those keep their own template and values, as the editor stores them.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Components {

	/** Settings that are BB dimension fields (one value per side). */
	const DIMENSIONS = array( 'margin', 'padding' );

	/** Template post meta: the IR name of a component written by this plugin. */
	const META = '_nbai_component';

	/** Template post meta: instance field name => { node, setting }. */
	const FIELDS_META = '_nbai_component_fields';

	/**
	 * The component template post for a name: written by this plugin, or a
	 * Component made in the editor whose slug is the name.
	 *
	 * @return int Post id, 0 if none.
	 */
	public static function find( $name ) {
		$ids = get_posts(
			array(
				'post_type'   => 'fl-builder-template',
				'post_status' => 'any',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $name, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		if ( $ids ) {
			return (int) $ids[0];
		}
		$post = get_page_by_path( sanitize_title( $name ), OBJECT, 'fl-builder-template' );
		return $post && FLBuilderModel::is_post_dynamic_editing_node_template( $post->ID ) ? (int) $post->ID : 0;
	}

	/**
	 * Writes (or rewrites) a component template.
	 *
	 * @param string $name IR name.
	 * @param array  $def  { title, tree } from NBAI_Ir: tree is one module
	 *                     item or one row, whose modules may carry "editable".
	 * @return int Template post id.
	 */
	public static function write( $name, array $def ) {
		$tree = $def['tree'];
		$root = isset( $tree['groups'] ) ? 'row' : ( ! empty( $tree['column'] ) ? 'column' : 'module' );
		unset( $tree['column'] );
		$post_id     = self::template_post( $name, $def['title'], $root, $tree );
		$template_id = self::stable_id( "component:{$name}" );
		$start       = 'column' === $root ? 'r0.g0.c0' : 'r0';

		FLBuilderModel::set_post_id( $post_id );
		try {
			list( $nodes, $map ) = self::component_nodes( $name, $post_id, $template_id, $root, $tree );
			$fields              = self::editable_fields( $name, $tree, $start, $map, $nodes );
			if ( 'column' === $root ) {
				self::column_size_field( $nodes[ $map[ $start ] ] );
			}
			// Before writing the layout: BB caches template id → post lookups per
			// request while it cleans layout data (see save_node_template()).
			update_post_meta( $post_id, '_fl_builder_template_id', $template_id );
			update_post_meta( $post_id, '_fl_builder_template_global', true );
			update_post_meta( $post_id, '_fl_builder_template_dynamic_editing', true );
			update_post_meta( $post_id, '_fl_builder_enabled', true );
			FLBuilderModel::update_layout_data( $nodes, 'published', $post_id );
			FLBuilderModel::update_layout_data( $nodes, 'draft', $post_id );
		} finally {
			FLBuilderModel::reset_post_id();
		}

		update_post_meta( $post_id, self::FIELDS_META, $fields );
		if ( 'column' === $root ) {
			wp_set_post_terms( $post_id, 'column', 'fl-builder-template-type' );
			NBAI_Templates::forget_type( $post_id );
		}
		// Every page showing an instance renders the template: refresh them.
		FLBuilderModel::delete_asset_cache_for_all_posts();
		return $post_id;
	}

	/**
	 * The component's template post, created (and marked as ours) or retitled,
	 * with its BB template type.
	 *
	 * @return int Post id.
	 */
	private static function template_post( string $name, string $title, string $root, array $tree ): int {
		$post_id = self::find( $name );
		if ( $post_id && ! get_post_meta( $post_id, self::META, true ) ) {
			// Its instances keep values under its own (random) node ids; a rewrite would orphan them.
			throw new RuntimeException( "Component \"{$name}\" was made in the editor: change it there, or give the IR's component another name." );
		}
		if ( $post_id ) {
			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => $title,
				)
			);
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'      => 'fl-builder-template',
					'post_status'    => 'publish',
					'post_title'     => $title,
					'post_name'      => sanitize_title( $name ),
					'ping_status'    => 'closed',
					'comment_status' => 'closed',
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				throw new RuntimeException( "Component \"{$name}\": " . $post_id->get_error_message() );
			}
			NBAI_Owner::mark( $post_id );
			NBAI_Backups::created( $post_id );
			update_post_meta( $post_id, self::META, $name );
		}
		// A column is built in a row: BB renders a "column" template from its root column, so the type comes after.
		wp_set_post_terms( $post_id, 'column' === $root ? 'row' : $root, 'fl-builder-template-type' );
		if ( 'module' === $root ) {
			update_post_meta( $post_id, '_fl_builder_template_module_type', $tree['type'] );
		} else {
			delete_post_meta( $post_id, '_fl_builder_template_module_type' );
		}
		return (int) $post_id;
	}

	/**
	 * Builds the component's nodes with stable ids and the global/component
	 * flags the editor stores after "Save As → Component" and a publish.
	 *
	 * @return array { nodes by new id, IR path → new id }
	 */
	private static function component_nodes( string $name, int $post_id, string $template_id, string $root, array $tree ): array {
		// A column is built in a one-column row, then the row and group are dropped.
		$built = 'column' === $root ? array(
			'settings' => array(),
			'groups'   => array( array( $tree ) ),
		) : $tree;
		$ids   = NBAI_Builder::build( $post_id, array( 'rows' => array( self::without_editable( $built ) ) ), false );
		$drop  = array();
		if ( 'column' === $root ) {
			$drop = array( $ids['r0'], $ids['r0.g0'] );
			unset( $ids['r0'], $ids['r0.g0'] );
		}
		$by_old = array();
		$paths  = array();
		foreach ( $ids as $path => $old ) {
			$by_old[ $old ] = self::stable_id( "component:{$name}:{$path}" );
			$paths[ $path ] = $by_old[ $old ];
		}
		$title = get_the_title( $post_id );
		$url   = get_permalink( $post_id );
		$nodes = array();
		foreach ( FLBuilderModel::get_layout_data( 'published', $post_id ) as $old => $node ) {
			if ( in_array( $old, $drop, true ) ) {
				continue;
			}
			if ( in_array( $node->parent, $drop, true ) ) {
				// The column: BB stores a column template at 100%, at the top.
				$node->parent         = null;
				$node->position       = 0;
				$node->settings->size = 100;
			}
			if ( ! isset( $by_old[ $old ] ) ) {
				throw new RuntimeException( "Component {$name}: unexpected node {$old} ({$node->type})" );
			}
			$node->node   = $by_old[ $old ];
			$node->parent = $node->parent ? $by_old[ $node->parent ] : null;
			if ( isset( $node->template_id ) ) {
				// An instance of another component: it keeps its own template;
				// its values name its node id, which changed.
				$dns = isset( $node->settings->dynamic_node_settings ) ? $node->settings->dynamic_node_settings : null;
				if ( $dns ) {
					$dns->root_node_id = $node->node;
					$dns->root         = (object) array( $node->node => isset( $dns->root->$old ) ? $dns->root->$old : new stdClass() );
				}
				$nodes[ $node->node ] = $node;
				continue;
			}
			$node->global           = true;
			$node->dynamic          = true;
			$node->template_id      = $template_id;
			$node->template_node_id = $node->node;
			if ( null === $node->parent ) {
				$node->template_root_node = true;
			}
			// What an editor publish of the template adds (BB's
			// append_layout_data_template_details() and module type).
			if ( 'module' === $node->type ) {
				$node->moduleType = $node->settings->type; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			}
			$node->template_title = $title;
			$node->template_url   = $url;
			$nodes[ $node->node ] = $node;
		}
		return array( $nodes, $paths );
	}

	/**
	 * The instance form's fields: each IR "editable" becomes the node's
	 * dynamic_fields; fields of a component inside this one point at its node.
	 *
	 * @param array $map   IR path → node id.
	 * @param array $nodes Nodes by id (their dynamic_fields and labels are set here).
	 * @return array field → { node: 'root'|node id, setting }
	 */
	private static function editable_fields( string $name, array $tree, string $start, array $map, array $nodes ): array {
		$fields = array();
		$add    = function ( $field, $node, $setting ) use ( &$fields, $name ) {
			if ( isset( $fields[ $field ] ) ) {
				throw new RuntimeException( "Component {$name}: field \"{$field}\" is defined twice" );
			}
			$fields[ $field ] = array(
				'node'    => $node,
				'setting' => $setting,
			);
		};
		self::walk(
			$tree,
			$start,
			function ( $item, $path ) use ( $map, $nodes, $name, $start, $add ) {
				if ( empty( $item['editable'] ) ) {
					return;
				}
				$node_id = $map[ $path ];
				if ( isset( $item['component'] ) ) {
					// A field of a component inside this one: BB keeps it in this
					// instance's overrides, under the inner node it sets.
					$inner = self::fields( self::find( $item['component'] ) );
					foreach ( $item['editable'] as $field => $inner_field ) {
						if ( ! isset( $inner[ $inner_field ] ) ) {
							throw new RuntimeException( "Component {$name}: component \"{$item['component']}\" has no field \"{$inner_field}\" (has: " . implode( ', ', array_keys( $inner ) ) . ')' );
						}
						$add( $field, 'root' === $inner[ $inner_field ]['node'] ? $node_id : $inner[ $inner_field ]['node'], $inner[ $inner_field ]['setting'] );
					}
					return;
				}
				$node                           = $nodes[ $node_id ];
				$node->settings->dynamic_fields = (object) array(
					'nodeId'   => $node_id,
					'nodeType' => 'module' === $node->type ? $node->settings->type : $node->type,
					'fields'   => self::bb_field_names( array_values( $item['editable'] ) ),
				);
				// BB titles each section of the instance form with the node's label
				// ("Heading", "Heading"… otherwise): name it after its fields.
				if ( $start !== $path && empty( $node->settings->node_label ) ) {
					$node->settings->node_label = self::field_label( array_keys( $item['editable'] ) );
				}
				foreach ( $item['editable'] as $field => $setting ) {
					// Root fields are sent without the "__<node>__" prefix.
					$add( $field, $start === $path ? 'root' : $node_id, $setting );
				}
			}
		);
		return $fields;
	}

	/**
	 * A column instance with any override renders from the template's root
	 * settings (size 100) unless "size" is one of the root's dynamic fields;
	 * each instance then stores its width as a root override (builder).
	 */
	private static function column_size_field( stdClass $root ): void {
		$dyn                            = isset( $root->settings->dynamic_fields ) ? $root->settings->dynamic_fields : (object) array(
			'nodeId'   => $root->node,
			'nodeType' => 'column',
			'fields'   => array(),
		);
		$dyn->fields                    = array_values( array_unique( array_merge( array( 'size' ), (array) $dyn->fields ) ) );
		$root->settings->dynamic_fields = $dyn;
	}

	/**
	 * What placing an instance needs: the template id and the settings the
	 * editor's instance form would send (`__<template node>__<setting>`).
	 *
	 * @return array [ template_id, settings ]
	 */
	public static function instance( $name, array $values ) {
		$post_id = self::find( $name );
		if ( ! $post_id ) {
			throw new RuntimeException( "No component \"{$name}\": define it in the IR's \"components\" or create it in BB." );
		}
		$fields   = self::fields( $post_id );
		$settings = array();
		// The template's field order, whatever order the IR gives (stored overrides compare exactly).
		uksort(
			$values,
			function ( $a, $b ) use ( $fields ) {
				$keys = array_keys( $fields );
				return array_search( $a, $keys, true ) - array_search( $b, $keys, true );
			}
		);
		foreach ( $values as $field => $value ) {
			if ( ! isset( $fields[ $field ] ) ) {
				throw new RuntimeException( "Component \"{$name}\" has no field \"{$field}\" (has: " . implode( ', ', array_keys( $fields ) ) . ')' );
			}
			$setting = $fields[ $field ]['setting'];
			$key     = 'root' === $fields[ $field ]['node'] ? $setting : "__{$fields[ $field ]['node']}__{$setting}";
			// Colors as everywhere in the IR ("#fff" → "ffffff").
			if ( is_string( $value ) && false !== strpos( $setting, 'color' ) && preg_match( '/^#|^rgba?\(/', $value ) ) {
				$value = NBAI_Css_Value::color( $value );
			}
			// A global color: the value as fallback plus a link under the form key,
			// as the instance form saves it (merge_connections_for_save()).
			if ( is_string( $value ) && 0 === strpos( $value, '@global:' ) ) {
				list( $linked, $errors ) = NBAI_Global_Colors::link( array( $setting => $value ) );
				if ( $errors ) {
					throw new RuntimeException( "Component \"{$name}\", field \"{$field}\": " . implode( '; ', $errors ) );
				}
				$value                           = $linked[ $setting ];
				$settings['connections'][ $key ] = $linked['connections'][ $setting ];
			} elseif ( self::template_linked( $post_id, $fields[ $field ]['node'], $setting ) ) {
				// The template's value is linked (a global color): the instance's
				// own value only shows with an empty link of its own, as the
				// instance form sends it (BB merges links per key, template first).
				$settings['connections'][ $key ] = '';
			}
			// A dimension ("0 0 24 0") is stored per side, as the form sends it.
			if ( in_array( $setting, self::DIMENSIONS, true ) && ! is_array( $value ) ) {
				try {
					$sides = NBAI_Css_Value::dimension( $setting, $value, '' );
				} catch ( InvalidArgumentException $e ) {
					throw new RuntimeException( "Component \"{$name}\", field \"{$field}\": " . $e->getMessage() );
				}
				$prefix = 'root' === $fields[ $field ]['node'] ? '' : "__{$fields[ $field ]['node']}__";
				foreach ( $sides as $k => $v ) {
					$settings[ $prefix . $k ] = $v;
				}
				continue;
			}
			foreach ( NBAI_Builder::resolve_media( array( 'v' => $value ) ) as $k => $v ) {
				// A photo's "@image:" also fills its "_src" twin.
				$settings[ 'v' === $k ? $key : $key . substr( $k, 1 ) ] = $v;
			}
		}
		if ( $settings ) {
			// BB renders the components inside this one with this instance's
			// overrides, not their own: carry their values over (knowledge/bb-templates-globals.md, "Components").
			$settings = array_merge( self::nested_values( $post_id ), $settings );
		}
		return array( get_post_meta( $post_id, '_fl_builder_template_id', true ), $settings );
	}

	/**
	 * Whether a template node's setting is linked (field connection). A node of
	 * a component placed inside this one lives in that component's layout.
	 */
	private static function template_linked( $post_id, $node_id, $setting, $depth = 0 ) {
		$nested = array();
		foreach ( FLBuilderModel::get_layout_data( 'published', $post_id ) as $id => $node ) {
			if ( ( 'root' === $node_id && ! $node->parent ) || $id === $node_id ) {
				$links = isset( $node->settings->connections ) ? (array) $node->settings->connections : array();
				return ! empty( $links[ $setting ] );
			}
			if ( ! empty( $node->template_root_node ) && isset( $node->template_id ) ) {
				$nested[ $node->template_id ] = true;
			}
		}
		if ( 'root' !== $node_id && $depth < 5 ) {
			foreach ( array_keys( $nested ) as $template_id ) {
				$inner = (int) FLBuilderModel::get_node_template_post_id( $template_id );
				if ( $inner && $inner !== (int) $post_id && self::template_linked( $inner, $node_id, $setting, $depth + 1 ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The values the components placed inside a component set, as instance
	 * form keys (`__<node>__<setting>`).
	 */
	public static function nested_values( $post_id ) {
		$own    = get_post_meta( $post_id, '_fl_builder_template_id', true );
		$values = array();
		foreach ( FLBuilderModel::get_layout_data( 'published', $post_id ) as $node ) {
			if ( empty( $node->template_root_node ) || ! isset( $node->template_id ) || $node->template_id === $own || empty( $node->settings->dynamic_node_settings ) ) {
				continue;
			}
			$dns = $node->settings->dynamic_node_settings;
			foreach ( isset( $dns->root ) ? (array) $dns->root : array() as $set ) {
				foreach ( (array) $set as $setting => $value ) {
					$values[ "__{$node->node}__{$setting}" ] = $value;
				}
			}
			foreach ( isset( $dns->child ) ? (array) $dns->child : array() as $child => $set ) {
				foreach ( (array) $set as $setting => $value ) {
					$values[ "__{$child}__{$setting}" ] = $value;
				}
			}
		}
		return $values;
	}

	/**
	 * A component's instance fields. Components made in the editor have no
	 * bbgen map: their fields are named by setting, or "<node>.<setting>" when
	 * two nodes expose the same setting.
	 *
	 * @return array field => { node, setting }
	 */
	public static function fields( $post_id ) {
		$fields = get_post_meta( $post_id, self::FIELDS_META, true );
		if ( is_array( $fields ) ) {
			return $fields;
		}
		$found = array();
		foreach ( FLBuilderModel::get_layout_data( 'published', $post_id ) as $node ) {
			$listed = isset( $node->settings->dynamic_fields->fields ) ? (array) $node->settings->dynamic_fields->fields : array();
			foreach ( $listed as $setting ) {
				// A dimension's sides and units come with it: one field.
				if ( preg_match( '/^(' . implode( '|', self::DIMENSIONS ) . ')_/', $setting, $m ) && in_array( $m[1], $listed, true ) ) {
					continue;
				}
				$found[] = array(
					'node'    => empty( $node->template_root_node ) ? $node->node : 'root',
					'setting' => $setting,
				);
			}
		}
		$count  = array_count_values( wp_list_pluck( $found, 'setting' ) );
		$fields = array();
		foreach ( $found as $f ) {
			$fields[ 1 === $count[ $f['setting'] ] ? $f['setting'] : "{$f['node']}.{$f['setting']}" ] = $f;
		}
		return $fields;
	}

	/**
	 * Every component on the site: name, title, root module, instance fields
	 * and the posts that place it.
	 *
	 * @return array[] { name, post_id, title, type, fields, used: { post id: instances } }
	 */
	public static function all() {
		$ids = get_posts(
			array(
				'post_type'   => 'fl-builder-template',
				'post_status' => 'publish',
				'meta_key'    => '_fl_builder_template_dynamic_editing', // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'      => 'ids',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$out = array();
		foreach ( $ids as $post_id ) {
			if ( ! FLBuilderModel::is_post_dynamic_editing_node_template( $post_id ) ) {
				continue;
			}
			$name  = get_post_meta( $post_id, self::META, true );
			$name  = $name ? $name : get_post_field( 'post_name', $post_id );
			$root  = self::root_type( $name );
			$out[] = array(
				'name'    => $name,
				'post_id' => $post_id,
				'title'   => get_the_title( $post_id ),
				'type'    => in_array( $root, array( 'row', 'column' ), true ) ? $root : get_post_meta( $post_id, '_fl_builder_template_module_type', true ),
				'fields'  => self::fields( $post_id ),
				'used'    => self::usage( $post_id ),
			);
		}
		return $out;
	}

	/**
	 * Where one component is used: posts and templates (not revisions, not
	 * backups) that hold an instance of it. Templates count: a template using
	 * the component changes with it.
	 *
	 * @return int[] Post id => number of instances.
	 */
	public static function usage( int $post_id ): array {
		global $wpdb;
		$template_id = get_post_meta( $post_id, '_fl_builder_template_id', true );
		$used        = array();
		if ( ! $template_id ) {
			return $used;
		}
		$posts = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_fl_builder_data' AND m.post_id != %d AND p.post_type NOT IN ( 'revision', 'nbai_backup' ) AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND m.meta_value LIKE %s", $post_id, '%' . $wpdb->esc_like( $template_id ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $posts as $page ) {
			$n = 0;
			foreach ( (array) get_post_meta( (int) $page, '_fl_builder_data', true ) as $node ) {
				$n += ( ! empty( $node->template_root_node ) && isset( $node->template_id ) && $node->template_id === $template_id ) ? 1 : 0;
			}
			if ( $n ) {
				$used[ (int) $page ] = $n;
			}
		}
		return $used;
	}


	/**
	 * A component as the IR's "components" entry { title, node }, with its
	 * "editable" marks: edit it and pass it to `wp bbgen patch` to change the
	 * design on every page.
	 */
	public static function definition( $name ) {
		$post_id = self::find( $name );
		if ( ! $post_id ) {
			throw new RuntimeException( "No component \"{$name}\"." );
		}
		$editable = array();
		$own      = get_post_meta( $post_id, '_fl_builder_template_id', true );
		$nodes    = FLBuilderModel::get_layout_data( 'published', $post_id );
		foreach ( self::fields( $post_id ) as $field => $f ) {
			$editable[ $f['node'] ][ $field ] = $f['setting'];
		}
		// Fields of a component placed inside this one: { outer field: its field }, on that instance.
		foreach ( $nodes as $id => $node ) {
			if ( empty( $node->template_root_node ) || ! isset( $node->template_id ) || $node->template_id === $own ) {
				continue;
			}
			foreach ( self::fields( FLBuilderModel::is_node_global( $node ) ) as $inner_field => $inner ) {
				$key = 'root' === $inner['node'] ? $id : $inner['node'];
				if ( isset( $editable[ $key ] ) ) {
					foreach ( $editable[ $key ] as $field => $setting ) {
						if ( $setting === $inner['setting'] ) {
							$editable[ $id ]['@nested'][ $field ] = $inner_field;
						}
					}
				}
			}
		}
		$tree = NBAI_Export::post(
			$post_id,
			'published',
			function ( $node, $item ) use ( $editable ) {
				// The editable marks say what dynamic_fields stores.
				unset( $item['settings']['dynamic_fields'] );
				if ( isset( $item['settings'] ) && ! $item['settings'] ) {
					unset( $item['settings'] );
				}
				if ( isset( $item['component'] ) ) {
					if ( isset( $editable[ $node->node ]['@nested'] ) ) {
						$item['editable'] = $editable[ $node->node ]['@nested'];
					}
					return $item;
				}
				$key = empty( $node->template_root_node ) ? $node->node : 'root';
				if ( isset( $editable[ $key ] ) ) {
					$item['editable'] = $editable[ $key ];
					// The label write() gave it from the fields: not part of the design.
					if ( isset( $item['settings']['node_label'] ) && self::field_label( array_keys( $editable[ $key ] ) ) === $item['settings']['node_label'] ) {
						unset( $item['settings']['node_label'] );
						if ( ! $item['settings'] ) {
							unset( $item['settings'] );
						}
					}
				}
				return $item;
			},
			get_post_meta( $post_id, '_fl_builder_template_id', true )
		);
		return array(
			'title' => get_the_title( $post_id ),
			'node'  => $tree['rows'][0],
		);
	}

	/**
	 * The keys BB lists in dynamic_fields for these settings: a dimension takes
	 * its sides, their breakpoints and its units too, or the instance's values
	 * are not merged (fl-builder-dynamic-global.js, _getDimensionFieldNameList).
	 */
	private static function bb_field_names( array $settings ): array {
		$out = array();
		foreach ( $settings as $setting ) {
			$out[] = $setting;
			if ( in_array( $setting, self::DIMENSIONS, true ) ) {
				foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
					foreach ( array( '', '_large', '_medium', '_responsive' ) as $size ) {
						$out[] = "{$setting}_{$side}{$size}";
					}
				}
				foreach ( array( '', '_large', '_medium', '_responsive' ) as $size ) {
					$out[] = "{$setting}{$size}_unit";
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** An instance form section title from field names: "button_text", "button_url" → "Button text / Button url". */
	private static function field_label( array $fields ): string {
		return implode(
			' / ',
			array_map(
				function ( $field ) {
					return ucfirst( str_replace( array( '_', '-' ), ' ', (string) $field ) );
				},
				$fields
			)
		);
	}

	/** A 12-character node id ([0-9a-f]) derived from a seed. */
	private static function stable_id( $seed ) {
		// The seed's prefix must never change: instances keep their values under these ids.
		return substr( md5( 'bbgen:' . $seed ), 0, 12 );
	}

	private static function without_editable( array $item ) {
		unset( $item['editable'] );
		foreach ( array( 'items', 'cols' ) as $key ) {
			if ( isset( $item[ $key ] ) ) {
				$item[ $key ] = array_map( array( __CLASS__, 'without_editable' ), $item[ $key ] );
			}
		}
		if ( isset( $item['groups'] ) ) {
			foreach ( $item['groups'] as $g => $cols ) {
				$item['groups'][ $g ] = array_map( array( __CLASS__, 'without_editable' ), $cols );
			}
		}
		return $item;
	}

	/**
	 * Visits a tree (a module, or a row with groups) with NBAI_Builder's
	 * paths: r0, r0.g0, r0.g0.c1, r0.g0.c1.i0 (module or nested group),
	 * r0.g0.c1.i0.c0 (its columns), r0.i0.i1 (modules in a box).
	 */
	public static function walk( array $item, $path, callable $visit ) {
		$visit( $item, $path );
		if ( isset( $item['groups'] ) ) {
			foreach ( $item['groups'] as $g => $cols ) {
				foreach ( $cols as $c => $col ) {
					self::walk( $col, "{$path}.g{$g}.c{$c}", $visit );
				}
			}
		}
		if ( isset( $item['cols'] ) ) {
			foreach ( $item['cols'] as $c => $col ) {
				self::walk( $col, "{$path}.c{$c}", $visit );
			}
		}
		foreach ( isset( $item['items'] ) ? $item['items'] : array() as $j => $child ) {
			self::walk( $child, "{$path}.i{$j}", $visit );
		}
	}

	/**
	 * Component names in the order to write them: a component placed inside
	 * another is written first.
	 *
	 * @param array $defs name => { title, tree }
	 * @return string[]
	 */
	public static function order( array $defs ) {
		$order = array();
		$visit = function ( $name, $stack ) use ( &$visit, &$order, $defs ) {
			if ( in_array( $name, $order, true ) || ! isset( $defs[ $name ] ) ) {
				return;
			}
			if ( in_array( $name, $stack, true ) ) {
				throw new RuntimeException( 'Components contain each other: ' . implode( ' → ', array_merge( $stack, array( $name ) ) ) );
			}
			foreach ( self::uses( $defs[ $name ]['tree'] ) as $inner ) {
				$visit( $inner, array_merge( $stack, array( $name ) ) );
			}
			$order[] = $name;
		};
		foreach ( array_keys( $defs ) as $name ) {
			$visit( $name, array() );
		}
		return $order;
	}

	/** Names of the components placed inside a tree. */
	public static function uses( array $tree ) {
		$names = array();
		self::walk(
			$tree,
			'r0',
			function ( $item ) use ( &$names ) {
				if ( isset( $item['component'] ) ) {
					$names[] = $item['component'];
				}
			}
		);
		return array_values( array_unique( $names ) );
	}

	/** "row" or "module": what a component's root is. */
	public static function root_type( $name ) {
		$post_id = self::find( $name );
		$terms   = $post_id ? wp_get_post_terms( $post_id, 'fl-builder-template-type', array( 'fields' => 'slugs' ) ) : array();
		return $terms && ! is_wp_error( $terms ) ? $terms[0] : 'module';
	}
}
