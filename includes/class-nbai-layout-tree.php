<?php
/**
 * Reading a BB layout by address: paths like "r0.g0.c1.m2" (row, column
 * group, column, module), what a target ("r0.g0.c1", a node id, a label…)
 * points at, and the outline the agent reads before a patch (docs/PATCH.md).
 * Read only: NBAI_Patch changes layouts with these addresses.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Layout_Tree {

	/** Settings the text operation and "~text" targets never look at. */
	const TEXT_SKIP = array( 'type', 'connections', 'dynamic_fields', 'dynamic_node_settings', 'bb_css_code' );

	/** Settings that name a node in the outline, in order of preference. */
	const LABEL_KEYS = array( 'heading', 'title', 'text', 'html', 'content', 'caption', 'photo', 'icon' );

	/**
	 * The page as one line per node: path, type, label, node id. Paths are
	 * the targets patch takes (a nested group's path is its columns' without
	 * the last ".c<n>").
	 *
	 * @param int         $post_id
	 * @param string|null $at    Only this node's subtree.
	 * @param int|null    $depth Levels to show; deeper nodes are counted.
	 * @return string[]
	 */
	public static function outline( $post_id, $at = null, $depth = null, $grep = null ) {
		$data  = FLBuilderModel::get_layout_data( 'published', $post_id );
		$paths = self::paths( $data );
		$lines = array();
		$roots = $at ? array( $data[ self::resolve( $at, $data, $paths ) ] ) : self::children( $data, null );
		foreach ( $roots as $root ) {
			self::outline_node( $data, $paths, $root, 0, null === $grep ? $depth : null, $lines );
		}
		if ( null === $grep ) {
			return array_values( $lines );
		}
		// Only the nodes whose own text has it, with their rows and columns above.
		// An instance also matches on its component's fixed text (not a field),
		// which only a change of the component reaches: the line says so.
		$keep = array();
		foreach ( array_keys( $lines ) as $id ) {
			$found = false !== mb_stripos( self::own_text( $data[ $id ] ), $grep );
			if ( ! $found && self::is_instance( $data[ $id ] ) && false !== mb_stripos( self::definition_text( $data[ $id ] ), $grep ) ) {
				$found         = true;
				$lines[ $id ] .= ' (in the component\'s own text, not a field: change the component)';
			}
			if ( $found ) {
				for ( $n = $id; $n; $n = $data[ $n ]->parent ) {
					$keep[ $n ] = true;
				}
			}
		}
		return array_values( array_intersect_key( $lines, $keep ) );
	}

	/** All the text of an instance's component definition (its template), tags removed. */
	private static function definition_text( $node ) {
		static $cache = array();
		$instance     = NBAI_Export::instance( $node );
		$name         = isset( $instance['component'] ) ? $instance['component'] : '';
		if ( ! isset( $cache[ $name ] ) ) {
			// Set first: the definition's own root reads as an instance of it.
			$cache[ $name ] = '';
			$post_id        = '' !== $name ? NBAI_Components::find( $name ) : 0;
			$texts          = array();
			$def            = $post_id ? FLBuilderModel::get_layout_data( 'published', $post_id ) : array();
			foreach ( (array) $def as $child ) {
				$texts[] = self::own_text( $child );
				if ( self::is_instance( $child ) ) {
					$texts[] = self::definition_text( $child );
				}
			}
			$cache[ $name ] = implode( ' ', $texts );
		}
		return $cache[ $name ];
	}

	private static function outline_node( array $data, array $paths, $node, $level, $depth, array &$lines ) {
		$children = self::is_instance( $node ) ? array() : self::children( $data, $node->node );
		// Groups add a path segment but say nothing: their columns are listed.
		if ( 'column-group' === $node->type ) {
			foreach ( $children as $child ) {
				self::outline_node( $data, $paths, $child, $level, $depth, $lines );
			}
			return;
		}
		$s     = $node->settings;
		$parts = array( $paths[ $node->node ] );
		if ( self::is_instance( $node ) ) {
			$instance = NBAI_Export::instance( $node );
			$parts[]  = 'component:' . $instance['component'];
			$label    = self::instance_label( isset( $instance['fields'] ) ? $instance['fields'] : array() );
		} elseif ( 'row' === $node->type ) {
			$parts[] = 'row';
			$label   = self::first_label( $data, $node->node );
		} elseif ( 'column' === $node->type ) {
			$parts[] = 'col ' . round( (float) $s->size, 2 ) . '%';
			$label   = '';
		} else {
			$parts[] = $s->type;
			$label   = self::label( $s );
		}
		foreach ( array(
			'id'    => '#',
			'class' => '.',
		) as $key => $mark ) {
			if ( ! empty( $s->$key ) && is_string( $s->$key ) ) {
				$parts[] = $mark . $s->$key;
			}
		}
		if ( '' !== $label ) {
			$parts[] = '"' . $label . '"';
		}
		if ( null !== $depth && $level + 1 >= $depth && $children ) {
			$parts[]  = '(+' . self::count_below( $data, $node->node ) . ')';
			$children = array();
		}
		$parts[]              = '[' . $node->node . ']';
		$lines[ $node->node ] = str_repeat( '  ', $level ) . implode( ' ', $parts );
		foreach ( $children as $child ) {
			self::outline_node( $data, $paths, $child, $level + 1, $depth, $lines );
		}
	}

	/**
	 * A target → node id: an outline path, a node id, or "~text".
	 */
	public static function resolve( $target, array $data, $paths = null ) {
		$paths = null === $paths ? self::paths( $data ) : $paths;
		if ( ! is_string( $target ) || '' === $target ) {
			throw new RuntimeException( 'a target is a path (r0.g0.c1.i0), a node id or "~text"' );
		}
		if ( '~' === $target[0] ) {
			$find  = substr( $target, 1 );
			$found = array();
			foreach ( $paths as $id => $path ) {
				if ( false !== mb_stripos( self::own_text( $data[ $id ] ), $find ) ) {
					$found[ $id ] = $path;
				}
			}
			if ( 1 !== count( $found ) ) {
				throw new RuntimeException( $found ? "\"{$target}\" is in " . count( $found ) . ' nodes: ' . implode( ', ', $found ) . '; use a path or a longer text' : "no node has the text \"{$find}\"" );
			}
			return key( $found );
		}
		if ( preg_match( '/^r\d+(\.[gci]\d+)*$/', $target ) ) {
			$id = array_search( $target, $paths, true );
			if ( false === $id ) {
				throw new RuntimeException( "no node at {$target} (see the outline)" );
			}
			return $id;
		}
		if ( ! isset( $data[ $target ] ) ) {
			throw new RuntimeException( "no node {$target}" );
		}
		return $target;
	}

	/** Node id → outline path, for every node in the layout (not inside instances). */
	public static function paths( array $data ) {
		$paths = array();
		$walk  = function ( $parent, $prefix ) use ( &$walk, &$paths, $data ) {
			$letter = null === $parent ? 'r' : array(
				'row'          => 'g',
				'column-group' => 'c',
			);
			foreach ( array_values( self::children( $data, $parent ) ) as $i => $node ) {
				if ( null === $parent ) {
					$path = "r{$i}";
				} else {
					$type = $data[ $parent ]->type;
					$path = $prefix . '.' . ( isset( $letter[ $type ] ) ? $letter[ $type ] : 'i' ) . $i;
				}
				$paths[ $node->node ] = $path;
				if ( ! self::is_instance( $node ) ) {
					$walk( $node->node, $path );
				}
			}
		};
		$walk( null, '' );
		return $paths;
	}

	/**
	 * A parent's children in order (keyed by id when $keyed).
	 */
	public static function children( array $data, $parent, $keyed = false ) {
		$children = array_filter(
			$data,
			function ( $node ) use ( $parent ) {
				return $node->parent === $parent;
			}
		);
		uasort(
			$children,
			function ( $a, $b ) {
				return $a->position - $b->position;
			}
		);
		return $keyed ? $children : array_values( $children );
	}

	public static function subtree( array $data, $id ) {
		$ids = array( $id );
		if ( ! self::is_instance( $data[ $id ] ) ) {
			foreach ( self::children( $data, $id ) as $child ) {
				$ids = array_merge( $ids, self::subtree( $data, $child->node ) );
			}
		}
		return $ids;
	}

	private static function count_below( array $data, $id ) {
		return count( self::subtree( $data, $id ) ) - 1;
	}

	public static function is_instance( $node ) {
		return ! empty( $node->template_root_node ) && FLBuilderModel::is_node_dynamic( $node );
	}

	/** The text a "~text" target searches: the node's own strings, tags removed. */
	private static function own_text( $node ) {
		if ( self::is_instance( $node ) ) {
			$instance = NBAI_Export::instance( $node );
			$values   = isset( $instance['fields'] ) ? $instance['fields'] : array();
		} else {
			$values = is_object( $node->settings ) ? array_diff_key( (array) $node->settings, array_flip( self::TEXT_SKIP ) ) : array();
		}
		$strings = array();
		array_walk_recursive(
			$values,
			function ( $v ) use ( &$strings ) {
				if ( is_string( $v ) ) {
					$strings[] = $v;
				}
			}
		);
		return html_entity_decode( wp_strip_all_tags( implode( ' ', $strings ) ) );
	}

	/** A module's label: its first content setting, as plain text. */
	private static function label( $settings ) {
		foreach ( self::LABEL_KEYS as $key ) {
			if ( empty( $settings->$key ) || ! is_string( $settings->$key ) ) {
				continue;
			}
			if ( 'photo' === $key ) {
				return isset( $settings->photo_src ) ? basename( $settings->photo_src ) : '';
			}
			return self::clip( $settings->$key );
		}
		return '';
	}

	/** Values that name nothing a person reads: icon classes, images, colors, links, numbers. */
	const NOT_A_LABEL = '/^((fa[a-z]*|dashicons) |@image:|@global:|#|https?:|\/|rgba?\(|hsla?\(|-?[\d.]+(px|em|%)?( |$))/';

	/** An instance's label: its first text field (not an icon class, image, color or link). */
	private static function instance_label( array $fields ) {
		foreach ( $fields as $value ) {
			if ( is_string( $value ) && '' !== trim( wp_strip_all_tags( $value ) ) && ! preg_match( self::NOT_A_LABEL, $value ) ) {
				return self::clip( $value );
			}
		}
		return '';
	}

	/** A row's label: the first label inside it. */
	private static function first_label( array $data, $id ) {
		foreach ( self::children( $data, $id ) as $child ) {
			if ( self::is_instance( $child ) ) {
				$instance = NBAI_Export::instance( $child );
				$label    = self::instance_label( isset( $instance['fields'] ) ? $instance['fields'] : array() );
				if ( '' !== $label ) {
					return $label;
				}
				continue;
			}
			$label = 'module' === $child->type ? self::label( $child->settings ) : '';
			// A row is named by its first words, not by an icon class.
			$label = preg_match( self::NOT_A_LABEL, $label ) ? '' : $label;
			$label = '' !== $label ? $label : self::first_label( $data, $child->node );
			if ( '' !== $label ) {
				return $label;
			}
		}
		return '';
	}

	private static function clip( $text ) {
		$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $text ) ) ) );
		return mb_strlen( $text ) > 48 ? mb_substr( $text, 0, 47 ) . '…' : $text;
	}
}
