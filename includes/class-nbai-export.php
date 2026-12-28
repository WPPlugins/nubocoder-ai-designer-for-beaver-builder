<?php
/**
 * Turns a stored BB layout into the compact tree NBAI_Builder takes: only
 * settings that differ from BB's defaults, media as @image refs.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Export {

	/** Keys BB adds or derives on its own; never part of the compact tree. */
	const INTERNAL_KEYS = array( 'type', 'responsive_display_filtered', 'connections', 'exclude_self' );

	/** @var array Nodes keyed by id. */
	private $data;

	/** @var callable|null Called with ( stored node, exported item ); returns the item. */
	private $annotate;

	/** @var string|null A component template's own id: its nodes are exported as nodes, not as an instance. */
	private $own_template;

	/**
	 * @param int           $post_id
	 * @param string        $status   published or draft.
	 * @param callable|null $annotate Adds to each exported item: fn( $node, $item ) → $item.
	 * @param string|null   $own_template Exporting a component template: its id (instances of other components stay instances).
	 * @return array Tree: { rows: [...] }
	 */
	public static function post( $post_id, $status = 'published', $annotate = null, $own_template = null ) {
		$export               = new self();
		$export->data         = FLBuilderModel::get_layout_data( $status, $post_id );
		$export->annotate     = $annotate;
		$export->own_template = $own_template;
		// Root nodes are rows or container modules (box).
		$rows = $export->children_of( null );
		// A plain column or module template: its root in the row it is
		// written from (NBAI_Templates::write()).
		$type = get_post_meta( $post_id, NBAI_Templates::META, true );
		if ( 'column' === $type && isset( $rows[0] ) ) {
			$rows = array( array( 'cols' => array( $rows[0] ) ) );
		} elseif ( 'module' === $type && isset( $rows[0] ) && ! FLBuilderModel::get_module( self::root_of( $export->data ) )->accepts_children() ) {
			$rows = array( array( 'cols' => array( array( 'items' => array( $rows[0] ) ) ) ) );
		}
		return array( 'rows' => $rows );
	}

	private static function root_of( array $data ) {
		foreach ( $data as $node ) {
			if ( ! $node->parent ) {
				return $node;
			}
		}
		return null;
	}

	/**
	 * One node of a post and its children, as the item the IR takes in that
	 * place (a row, a column, a nested group `{ cols }`, a module).
	 */
	public static function node_of( $post_id, $node_id, $status = 'published' ) {
		$export       = new self();
		$export->data = FLBuilderModel::get_layout_data( $status, $post_id );
		if ( ! isset( $export->data[ $node_id ] ) ) {
			throw new RuntimeException( "No node {$node_id} in post {$post_id}." );
		}
		return $export->node( $export->data[ $node_id ] );
	}

	/**
	 * Child nodes of a parent, in order, already exported.
	 */
	private function children_of( $parent_id, $type = null ) {
		$children = array_filter(
			$this->data,
			function ( $node ) use ( $parent_id, $type ) {
				return $node->parent === $parent_id && ( ! $type || $node->type === $type );
			}
		);
		uasort(
			$children,
			function ( $a, $b ) {
				return $a->position - $b->position;
			}
		);

		$out = array();
		foreach ( $children as $node ) {
			$out[] = $this->annotate ? call_user_func( $this->annotate, $node, $this->node( $node ) ) : $this->node( $node );
		}
		return $out;
	}

	private function node( $node ) {
		if ( ! empty( $node->template_root_node ) && FLBuilderModel::is_node_dynamic( $node ) && $node->template_id !== $this->own_template ) {
			// A column instance keeps its own width.
			return 'column' === $node->type ? self::instance( $node ) + array( 'size' => $node->settings->size ) : self::instance( $node );
		}
		switch ( $node->type ) {
			case 'row':
				$out    = self::with_settings( array(), 'row', $node->settings );
				$groups = $this->children_of( $node->node, 'column-group' );
				if ( 1 === count( $groups ) ) {
					$out['cols'] = $groups[0]['cols'];
				} elseif ( $groups ) {
					$out['groups'] = array_column( $groups, 'cols' );
				}
				return $out;

			case 'column-group':
				return array( 'cols' => $this->children_of( $node->node, 'column' ) );

			case 'column':
				$settings = clone $node->settings;
				// Exact value and type (BB stores numbers or strings).
				$out = array( 'size' => $settings->size );
				unset( $settings->size );
				$out   = self::with_settings( $out, 'column', $settings );
				$items = $this->children_of( $node->node );
				if ( $items ) {
					$out['items'] = $items;
				}
				return $out;

			default:
				$type = $node->settings->type;
				$out  = array( 'type' => $type );
				// Modules older than the current version render legacy markup.
				$version = isset( $node->version ) ? (int) $node->version : 1;
				if ( FLBuilderModuleDeprecations::get_module_version( $type ) !== $version ) {
					$out['version'] = $version;
				}
				$out   = self::with_settings( $out, $type, $node->settings );
				$items = $this->children_of( $node->node );
				if ( $items ) {
					$out['items'] = $items;
				}
				return $out;
		}
	}

	/**
	 * A component instance as IR: its component and the values it sets.
	 */
	public static function instance( $node ) {
		$post_id = FLBuilderModel::is_node_global( $node );
		$name    = get_post_meta( $post_id, NBAI_Components::META, true );
		$name    = $name ? $name : get_post_field( 'post_name', $post_id );
		$dns     = isset( $node->settings->dynamic_node_settings ) ? $node->settings->dynamic_node_settings : new stdClass();
		$child   = isset( $dns->child ) ? $dns->child : new stdClass();
		$root    = isset( $dns->root->{ $node->node } ) ? $dns->root->{ $node->node } : new stdClass();
		$fields  = array();
		// Values of components inside this one, copied into every instance that sets fields.
		$nested = NBAI_Components::nested_values( $post_id );
		foreach ( NBAI_Components::fields( $post_id ) as $field => $f ) {
			$from = 'root' === $f['node'] ? $root : ( isset( $child->{ $f['node'] } ) ? $child->{ $f['node'] } : null );
			$copy = "__{$f['node']}__{$f['setting']}";
			if ( $from && isset( $from->{ $f['setting'] }, $nested[ $copy ] ) && $nested[ $copy ] === $from->{ $f['setting'] } ) {
				continue;
			}
			$links = $from && isset( $from->connections ) ? (array) $from->connections : array();
			$ref   = isset( $links[ $f['setting'] ] ) ? self::color_ref( $links[ $f['setting'] ] ) : null;
			if ( $ref ) {
				$fields[ $field ] = $ref;
			} elseif ( $from && isset( $from->{ $f['setting'] } ) ) {
				$value            = $from->{ $f['setting'] };
				$fields[ $field ] = is_numeric( $value ) && isset( $from->{ $f['setting'] . '_src' } )
					? self::media_ref( (int) $value, $from->{ $f['setting'] . '_src' } )
					: $value;
			}
		}
		$out = array( 'component' => $name );
		if ( $fields ) {
			$out['fields'] = $fields;
		}
		return $out;
	}

	/** An attachment id as "@image:<slug>" when it is that local file. */
	private static function media_ref( $id, $src ) {
		$post = get_post( $id );
		return $post && 'attachment' === $post->post_type && wp_get_attachment_url( $id ) === $src ? '@image:' . $post->post_name : $id;
	}

	private static function with_settings( array $out, $node_type, $settings ) {
		$diff = self::settings_diff( $node_type, $settings );
		$kept = NBAI_Sanitizer::split_code( $diff );
		if ( $diff ) {
			$out['settings'] = $diff;
		}
		if ( $kept ) {
			$out['kept'] = $kept; // The node's code (node CSS, layered background), signed: see NBAI_Sanitizer::split_code().
		}
		return $out;
	}

	/**
	 * Settings that differ from the node type's defaults, as plain arrays.
	 */
	public static function settings_diff( $node_type, $settings ) {
		$defaults = (array) self::defaults( $node_type );
		$settings = json_decode( wp_json_encode( $settings ), true );
		$forms    = NBAI_Schema::form_fields( $node_type );
		$out      = array();

		foreach ( $settings as $key => $value ) {
			if ( in_array( $key, self::INTERNAL_KEYS, true ) ) {
				continue;
			}
			// BB loads a repeater stored as '' as one default item, not a list:
			// it was empty, so export it as ''.
			if ( in_array( $key, $forms, true ) && is_array( $value ) && $value && ! array_is_list( $value ) ) {
				$value = '';
			}
			$default = array_key_exists( $key, $defaults ) ? json_decode( wp_json_encode( $defaults[ $key ] ), true ) : null;
			if ( ! self::same( $value, $default ) ) {
				$out[ $key ] = $value;
			}
		}
		return self::global_color_refs( self::media_refs( $out ), $settings );
	}

	/**
	 * Colors linked to a BB global color → "@global:<label>" (the IR form,
	 * which NBAI_Ir links again). Other field connections are not exported.
	 */
	private static function global_color_refs( array $out, array $settings ) {
		if ( empty( $settings['connections'] ) || ! is_array( $settings['connections'] ) ) {
			return $out;
		}
		foreach ( $settings['connections'] as $key => $connection ) {
			$ref = self::color_ref( $connection );
			if ( $ref ) {
				$out[ $key ] = $ref;
			} elseif ( isset( $out[ $key ] ) && is_array( $out[ $key ] ) && ( is_object( $connection ) || is_array( $connection ) ) ) {
				// A compound value (border, shadow, gradient): its colors' links nest like the value.
				$out[ $key ] = self::nested_color_refs( $out[ $key ], json_decode( wp_json_encode( $connection ), true ) );
			}
		}
		return $out;
	}

	private static function nested_color_refs( array $value, $links ) {
		foreach ( is_array( $links ) ? $links : array() as $k => $link ) {
			if ( ! array_key_exists( $k, $value ) ) {
				continue;
			}
			$ref = self::color_ref( $link );
			if ( $ref ) {
				$value[ $k ] = $ref;
			} elseif ( is_array( $value[ $k ] ) ) {
				$value[ $k ] = self::nested_color_refs( $value[ $k ], $link );
			}
		}
		return $value;
	}

	/** A connection to a global color that still exists → "@global:<label>", else null. */
	public static function color_ref( $connection ) {
		$connection = is_string( $connection ) ? json_decode( $connection, true ) : json_decode( wp_json_encode( $connection ), true );
		if ( ! is_array( $connection ) || ! isset( $connection['property'] ) || 0 !== strpos( $connection['property'], 'global_color_' ) ) {
			return null;
		}
		$labels = wp_list_pluck( NBAI_Global_Colors::all(), 'label', 'uid' );
		$uid    = substr( $connection['property'], 13 );
		return isset( $labels[ $uid ] ) ? '@global:' . $labels[ $uid ] : null;
	}

	private static function defaults( $node_type ) {
		if ( 'row' === $node_type ) {
			return FLBuilderModel::get_row_defaults();
		}
		if ( 'column' === $node_type ) {
			return FLBuilderModel::get_col_defaults();
		}
		return FLBuilderModel::get_module_defaults( $node_type );
	}

	/**
	 * Equality as BB means it: '' / [] / null are all "not set", and numbers
	 * compare as strings.
	 */
	private static function same( $a, $b ) {
		return self::normalize( $a ) === self::normalize( $b );
	}

	private static function normalize( $value ) {
		if ( is_array( $value ) ) {
			$value = array_map( array( __CLASS__, 'normalize' ), $value );
			$value = array_filter(
				$value,
				function ( $v ) {
					return null !== $v;
				}
			);
			return $value ? $value : null;
		}
		if ( null === $value || '' === $value ) {
			return null;
		}
		return is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
	}

	/**
	 * Replaces attachment ids that have a matching "<key>_src" with
	 * "@image:<slug>" and drops the _src (NBAI_Builder restores it).
	 *
	 * Only when the local attachment's URL is that _src: ids from other sites
	 * (BB templates) can collide with unrelated local attachments.
	 */
	private static function media_refs( array $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( is_numeric( $value ) && array_key_exists( "{$key}_src", $settings ) ) {
				$post = get_post( (int) $value );
				if ( $post && 'attachment' === $post->post_type && wp_get_attachment_url( $post->ID ) === $settings[ "{$key}_src" ] ) {
					$settings[ $key ] = '@image:' . $post->post_name;
					unset( $settings[ "{$key}_src" ] );
				}
			}
		}
		return $settings;
	}
}
