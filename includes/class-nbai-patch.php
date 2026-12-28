<?php
/**
 * Small edits to an existing template (docs/PATCH.md): operations applied
 * node by node through BB's own operations, as a user would in the editor.
 * Nodes an operation doesn't touch keep their ids and settings, so edits
 * made in the editor survive.
 *
 * Targets (NBAI_Layout_Tree): a path from the outline (r3.g0.c1.i0), a node
 * id, "~text" (the one node whose own text contains it) or "page" (the top
 * level, for into).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Patch {

	/** Operation names: the key that names the operation and its target. */
	const OPS = array( 'set', 'text', 'insert', 'replace', 'move', 'delete' );

	/** @var array The patch file: base, palette, components, ops. */
	private $file;

	/** @var NBAI_Builder */
	private $builder;

	/** @var string[] What each operation did. */
	public $log = array();

	/** @var int The post being patched. */
	private $post_id = 0;

	public function __construct( array $file ) {
		$this->file = $file;
	}

	/**
	 * Checks the file's shape and expands every item and value that doesn't
	 * depend on where it goes, so IR errors stop the patch before anything
	 * is written. Targets are resolved when applying.
	 *
	 * @return string[] Errors.
	 */
	public function validate() {
		$errors = array();
		$this->check_keys( $this->file, array( 'base', 'palette', 'components', 'ops' ), 'patch', $errors );
		if ( isset( $this->file['components'] ) ) {
			$errors = array_merge( $errors, $this->expand_errors( array( 'rows' => array( array( 'cols' => array( array() ) ) ) ), 'components' ) );
		}
		$ops = isset( $this->file['ops'] ) ? $this->file['ops'] : array();
		if ( ! is_array( $ops ) || ( $ops && array_keys( $ops ) !== range( 0, count( $ops ) - 1 ) ) ) {
			return array_merge( $errors, array( 'ops: must be a list of operations' ) );
		}
		foreach ( $ops as $i => $op ) {
			$where = "ops[{$i}]";
			$name  = is_array( $op ) ? self::op_name( $op ) : null;
			if ( ! $name ) {
				$errors[] = "{$where}: one of " . implode( ', ', self::OPS ) . ' is needed';
				continue;
			}
			$allowed = array(
				'set'     => array( 'set', 'to' ),
				'text'    => array( 'text', 'to', 'in' ),
				'insert'  => array( 'insert', 'before', 'after', 'into', 'at', 'widths' ),
				'replace' => array( 'replace', 'with', 'widths' ),
				'move'    => array( 'move', 'before', 'after', 'into', 'at', 'widths' ),
				'delete'  => array( 'delete', 'widths' ),
			);
			$this->check_keys( $op, $allowed[ $name ], $where, $errors );
			if ( in_array( $name, array( 'insert', 'move' ), true ) && 1 !== count( array_intersect_key( $op, array_flip( array( 'before', 'after', 'into' ) ) ) ) ) {
				$errors[] = "{$where}: say where with one of before, after, into";
			}
			if ( 'text' === $name && ( ! is_string( $op['text'] ) || '' === $op['text'] || ! isset( $op['to'] ) || ! is_string( $op['to'] ) ) ) {
				$errors[] = "{$where}: { \"text\": \"old\", \"to\": \"new\" }";
			}
			if ( 'set' === $name && ( empty( $op['to'] ) || ! is_array( $op['to'] ) ) ) {
				$errors[] = "{$where}: \"to\" must be an object of IR keys (or { \"fields\": {...} } for a component instance)";
			}
			$item = 'insert' === $name ? $op['insert'] : ( 'replace' === $name && isset( $op['with'] ) ? $op['with'] : null );
			if ( 'replace' === $name && ! is_array( $item ) ) {
				$errors[] = "{$where}: \"with\" must be the new item";
			}
			if ( isset( $op['widths'] ) && ( ! is_array( $op['widths'] ) || ! $op['widths'] || array_filter(
				$op['widths'],
				function ( $w ) {
					return ! is_numeric( $w ) || $w <= 0; }
			) || abs( array_sum( $op['widths'] ) - 100 ) > 0.1 ) ) {
				$errors[] = "{$where}: \"widths\" is the column widths in % of the group the column ends in (or is left, for delete), adding up to 100";
			}
			if ( is_array( $item ) ) {
				// A column checks in a row; a row, a box or an instance as top-level; a module or a nested group as a column item.
				$top = ! isset( $item['type'] ) || 'box' === $item['type'];
				if ( 'column' === $this->item_kind( $item ) ) {
					$ir = array( 'rows' => array( array( 'cols' => array( self::without_width( $item ) ) ) ) );
				} else {
					$ir = $top ? array( 'rows' => array( $item ) ) : array( 'rows' => array( array( 'cols' => array( array( 'items' => array( $item ) ) ) ) ) );
				}
				$errors = array_merge( $errors, $this->expand_errors( $ir, $where ) );
			} elseif ( 'insert' === $name ) {
				$errors[] = "{$where}: \"insert\" must be the new item";
			}
		}
		return $errors;
	}

	/**
	 * Writes the file's components, then applies its operations in order to
	 * the post and publishes it. Nothing is saved to the post if an
	 * operation fails. $dry: runs the operations on an in-memory copy (targets
	 * found, each operation allowed) and saves nothing; components are not
	 * written, so a dry run doesn't run the operations of a file that has some.
	 */
	public function apply( $post_id, bool $dry = false, ?NBAI_Undo $undo = null ) {
		$this->post_id = (int) $post_id;
		if ( $dry && ! empty( $this->file['components'] ) ) {
			return;
		}
		$ir         = $this->expand( array( 'rows' => array( array( 'cols' => array( array() ) ) ) ), 'components' );
		$components = isset( $ir['components'] ) ? $ir['components'] : array();
		if ( $undo ) {
			$undo->components( array_keys( $components ) );
		}
		foreach ( NBAI_Components::order( $components ) as $name ) {
			$this->log[] = "component {$name}: template post " . NBAI_Components::write( $name, $components[ $name ] );
		}
		$ops = isset( $this->file['ops'] ) ? $this->file['ops'] : array();
		if ( ! $ops ) {
			return;
		}
		if ( ! $post_id ) {
			throw new RuntimeException( 'The patch has operations: pass --post=<id>.' );
		}
		$draft = get_post_meta( $post_id, '_fl_builder_draft', true );
		// Equality of two layouts (never unserialized).
		if ( $draft && serialize( $draft ) !== serialize( get_post_meta( $post_id, '_fl_builder_data', true ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			throw new RuntimeException( "Post {$post_id} has changes not yet published in the editor: publish or discard them first." );
		}
		NBAI_Builder::patch(
			$post_id,
			function ( $builder ) use ( $ops ) {
				$this->builder = $builder;
				foreach ( $ops as $i => $op ) {
					$name = self::op_name( $op );
					try {
						$this->{ 'op_' . $name }( $op, "ops[{$i}]" );
					} catch ( RuntimeException $e ) {
						// Errors from the IR check already start with "ops[i]".
						$message = preg_replace( '/^ops\[' . $i . '\][.:]\s*/', '', $e->getMessage() );
						throw new RuntimeException( "ops[{$i}] ({$name}): " . $message );
					}
				}
			},
			'publish' === get_post_status( $post_id ),
			$dry
		);
	}

	/**
	 * A target resolved to a node id, refused inside a classic BB global row or
	 * module saved elsewhere: BB writes a change there back to that saved
	 * template (every page using it), past the plugin's ownership, backup and
	 * confirm. Components (dynamic) are changed through their definitions.
	 */
	private function target( $target, array $data ) {
		$id = NBAI_Layout_Tree::resolve( $target, $data );
		$this->not_in_global( $data, $id, (string) $target );
		return $id;
	}

	private function not_in_global( array $data, $id, string $label ) {
		for ( $n = $id; $n && isset( $data[ $n ] ); $n = $data[ $n ]->parent ) {
			$owner = FLBuilderModel::is_node_global( $data[ $n ] );
			if ( $owner && (int) $owner !== $this->post_id && ! FLBuilderModel::is_node_dynamic( $data[ $n ] ) ) {
				throw new RuntimeException( "{$label} is part of the saved global \"" . get_the_title( (int) $owner ) . "\" (template {$owner}), used on other pages: change it in Beaver Builder, or ask the user to allow that template and patch it there" );
			}
		}
	}

	// Operations ------------------------------------------------------------

	/** { "set": target, "to": { IR keys } } or, on an instance, { "to": { "fields": {...} } }. */
	private function op_set( array $op, $where ) {
		$data = FLBuilderModel::get_layout_data();
		$id   = $this->target( $op['set'], $data );
		$node = $data[ $id ];
		$to   = $op['to'];

		if ( NBAI_Layout_Tree::is_instance( $node ) ) {
			if ( array_keys( $to ) !== array( 'fields' ) || ! is_array( $to['fields'] ) ) {
				throw new RuntimeException( 'a component instance takes { "fields": {...} } (change its design with the component)' );
			}
			$instance = NBAI_Export::instance( $node );
			$this->save_fields( $id, $instance['component'], $to['fields'] );
			$this->log[] = "set {$id} component:{$instance['component']} fields " . implode( ', ', array_keys( $to['fields'] ) );
			return;
		}
		foreach ( array( 'cols', 'groups', 'items', 'type', 'component' ) as $key ) {
			if ( isset( $to[ $key ] ) ) {
				throw new RuntimeException( "\"to\" changes settings only; \"{$key}\" needs replace, insert or move" );
			}
		}
		switch ( $node->type ) {
			case 'row':
				$type     = 'row';
				$expanded = $this->expand( array( 'rows' => array( $to + array( 'cols' => array( array() ) ) ) ), $where )['rows'][0];
				break;
			case 'column':
				$type     = 'column';
				$expanded = $this->expand( array( 'rows' => array( array( 'cols' => array( $to ) ) ) ), $where )['rows'][0]['groups'][0][0];
				if ( isset( $expanded['size'] ) ) {
					// Set when saving, like a write: through save_settings BB
					// would resize the sibling columns.
					$this->builder->size( $id, $expanded['size'] );
				}
				break;
			case 'module':
				$type     = $node->settings->type;
				$expanded = $this->expand( array( 'rows' => array( array( 'cols' => array( array( 'items' => array( array( 'type' => $type ) + $to ) ) ) ) ) ), $where )['rows'][0]['groups'][0][0]['items'][0];
				break;
			default:
				throw new RuntimeException( "a {$node->type} has no settings; target its columns or row" );
		}
		$settings = isset( $expanded['settings'] ) ? $expanded['settings'] : array();
		if ( $settings ) {
			$this->builder->update( $id, $type, self::merge_settings( $node->settings, $settings ) );
		}
		$this->log[] = "set {$id} {$type}: " . implode( ', ', array_merge( array_keys( $settings ), isset( $expanded['size'] ) && 'column' === $type ? array( 'size' ) : array() ) );
	}

	/** { "text": "old", "to": "new", "in"?: target }: every occurrence, in every node's own settings. */
	private function op_text( array $op, $where ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- every op takes ( $op, $where ).
		$data  = FLBuilderModel::get_layout_data();
		$scope = isset( $op['in'] ) ? NBAI_Layout_Tree::subtree( $data, $this->target( $op['in'], $data ) ) : array_keys( NBAI_Layout_Tree::paths( $data ) );
		$count = 0;
		foreach ( $scope as $id ) {
			$node = $data[ $id ];
			if ( NBAI_Layout_Tree::is_instance( $node ) ) {
				$instance = NBAI_Export::instance( $node );
				$changed  = array();
				foreach ( isset( $instance['fields'] ) ? $instance['fields'] : array() as $field => $value ) {
					$new = self::replace( $value, $op['text'], $op['to'], $count );
					if ( $new !== $value ) {
						$changed[ $field ] = $new;
					}
				}
				if ( $changed ) {
					$this->not_in_global( $data, $id, "text \"{$op['text']}\"" );
					$this->save_fields( $id, $instance['component'], $changed );
					$this->log[] = "text {$id} component:{$instance['component']} fields " . implode( ', ', array_keys( $changed ) );
				}
				continue;
			}
			if ( ! is_object( $node->settings ) ) {
				continue;
			}
			$changed = array();
			foreach ( (array) $node->settings as $key => $value ) {
				if ( in_array( $key, NBAI_Layout_Tree::TEXT_SKIP, true ) ) {
					continue;
				}
				$new = self::replace( $value, $op['text'], $op['to'], $count );
				if ( $new != $value ) { // phpcs:ignore Universal.Operators.StrictComparisons -- objects compare by value.
					$changed[ $key ] = $new;
				}
			}
			if ( $changed ) {
				$this->not_in_global( $data, $id, "text \"{$op['text']}\"" );
				FLBuilderModel::save_settings( $id, (object) $changed );
				$this->log[] = "text {$id} " . implode( ', ', array_keys( $changed ) );
			}
		}
		if ( ! $count ) {
			throw new RuntimeException( "text not found: \"{$op['text']}\"" );
		}
	}

	/** { "insert": item, "before"|"after"|"into": target, "at"?: n } */
	private function op_insert( array $op, $where ) {
		list( $parent, $position ) = $this->destination( $op, null, 'column' === $this->item_kind( $op['insert'] ) );
		$id                        = $this->place( $op['insert'], $parent, $position, $where );
		if ( 'column' === FLBuilderModel::get_node( $id )->type ) {
			$this->widths( $parent, isset( $op['widths'] ) ? $op['widths'] : null, self::own_width( $op['insert'], $id ) );
		}
		$this->log[] = "insert {$id} at " . NBAI_Layout_Tree::paths( FLBuilderModel::get_layout_data() )[ $id ];
	}

	/** { "replace": target, "with": item }: the new item takes the old one's place. */
	private function op_replace( array $op, $where ) {
		$data     = FLBuilderModel::get_layout_data();
		$old      = $this->target( $op['replace'], $data );
		$parent   = $data[ $old ]->parent;
		$position = array_search( $old, array_keys( NBAI_Layout_Tree::children( $data, $parent, true ) ), true );
		// Read before placing: BB evens out the group's widths in the same objects.
		$old_sizes = array();
		if ( 'column' === $data[ $old ]->type ) {
			foreach ( NBAI_Layout_Tree::children( $data, $parent, true ) as $col_id => $col ) {
				$old_sizes[ $col_id ] = $col->settings->size;
			}
		}
		$id = $this->place( $op['with'], $parent, $position, $where );
		FLBuilderModel::delete_node( $old );
		if ( 'column' === $data[ $old ]->type ) {
			// Every column keeps its width; the new one takes the old one's unless it gives its own.
			$keep        = $old_sizes;
			$keep[ $id ] = $keep[ $old ];
			unset( $keep[ $old ] );
			$own = self::own_width( $op['with'], $id );
			if ( $own ) {
				$keep = $own;
			}
			$this->widths( $parent, isset( $op['widths'] ) ? $op['widths'] : null, $keep );
		}
		$this->log[] = "replace {$old} with {$id}";
	}

	/** { "move": target, "before"|"after"|"into": target, "at"?: n } */
	private function op_move( array $op, $where ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- every op takes ( $op, $where ).
		$data                      = FLBuilderModel::get_layout_data();
		$id                        = $this->target( $op['move'], $data );
		$node                      = $data[ $id ];
		list( $parent, $position ) = $this->destination( $op, $id, 'column' === $node->type );
		self::check_fits( $node->type, 'module' === $node->type ? $node->settings->type : null, $parent, $data );
		for ( $p = $parent; $p; $p = $data[ $p ]->parent ) {
			if ( $p === $id ) {
				throw new RuntimeException( 'a node can\'t move into itself' );
			}
		}
		$old_parent = $node->parent;
		if ( 'column' === $node->type && $old_parent !== $parent && 1 === count( NBAI_Layout_Tree::children( $data, $old_parent, true ) ) ) {
			throw new RuntimeException( 'that is its group\'s only column: move the row or group instead' );
		}
		self::position( $id, $parent, $position );
		self::renumber( $old_parent );
		if ( 'column' === $node->type ) {
			if ( $old_parent === $parent ) {
				// Reordered in its group: each column keeps its width.
				if ( isset( $op['widths'] ) ) {
					$this->widths( $parent, $op['widths'], null );
				}
			} else {
				$this->widths( $parent, isset( $op['widths'] ) ? $op['widths'] : null, null );
				$this->widths( $old_parent, null, null );
			}
		}
		$this->log[] = "move {$id} to " . NBAI_Layout_Tree::paths( FLBuilderModel::get_layout_data() )[ $id ];
	}

	/** { "delete": target } */
	private function op_delete( array $op, $where ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- every op takes ( $op, $where ).
		$data = FLBuilderModel::get_layout_data();
		$id   = $this->target( $op['delete'], $data );
		$path = NBAI_Layout_Tree::paths( $data )[ $id ];
		if ( 'column' === $data[ $id ]->type ) {
			$group = $data[ $id ]->parent;
			if ( 1 === count( NBAI_Layout_Tree::children( $data, $group, true ) ) ) {
				throw new RuntimeException( 'that is its group\'s only column: delete the row (or the nested group) instead' );
			}
			FLBuilderModel::delete_node( $id );
			self::renumber( $group );
			$this->widths( $group, isset( $op['widths'] ) ? $op['widths'] : null, null );
			$this->log[] = "delete {$id} ({$path})";
			return;
		}
		FLBuilderModel::delete_node( $id );
		// BB numbers root rows only; boxes at the top level count too.
		self::renumber( $data[ $id ]->parent );
		$this->log[] = "delete {$id} ({$path})";
	}

	// Helpers ---------------------------------------------------------------

	/**
	 * Where an insert or move goes: [ parent id or null, position among the
	 * parent's children without the node being moved ].
	 */
	private function destination( array $op, $moving, $column = false ) {
		$data = FLBuilderModel::get_layout_data();
		if ( isset( $op['into'] ) ) {
			$parent = 'page' === $op['into'] ? null : $this->target( $op['into'], $data );
			if ( $column && $parent && 'row' === $data[ $parent ]->type ) {
				// A column goes into the row's (only) group of columns.
				$groups = array_keys( NBAI_Layout_Tree::children( $data, $parent, true ) );
				if ( 1 !== count( $groups ) ) {
					throw new RuntimeException( 'the row has several groups of columns: put the column before or after one of them' );
				}
				$parent = $groups[0];
			}
			$siblings = array_keys( NBAI_Layout_Tree::children( $data, $parent, true ) );
			$siblings = array_values( array_diff( $siblings, array( $moving ) ) );
			$position = isset( $op['at'] ) ? max( 0, min( (int) $op['at'], count( $siblings ) ) ) : count( $siblings );
			return array( $parent, $position );
		}
		$key      = isset( $op['before'] ) ? 'before' : 'after';
		$target   = $this->target( $op[ $key ], $data );
		$parent   = $data[ $target ]->parent;
		$siblings = array_values( array_diff( array_keys( NBAI_Layout_Tree::children( $data, $parent, true ) ), array( $moving ) ) );
		$index    = array_search( $target, $siblings, true );
		if ( false === $index ) {
			throw new RuntimeException( 'a node can\'t go before or after itself' );
		}
		return array( $parent, $index + ( 'after' === $key ? 1 : 0 ) );
	}

	/** Expands an IR item for its place, adds it at the end and moves it to $position. */
	private function place( array $item, $parent, $position, $where ) {
		$data = FLBuilderModel::get_layout_data();
		$type = isset( $item['type'] ) ? $item['type'] : null;
		$kind = $this->item_kind( $item );
		if ( 'row' === $kind && $parent ) {
			$kind = 'column-group';
		}
		self::check_fits( $kind, $type, $parent, $data );

		if ( 'column' === $kind ) {
			$tree = $this->expand( array( 'rows' => array( array( 'cols' => array( self::without_width( $item ) ) ) ) ), $where )['rows'][0]['groups'][0][0];
			$id   = $this->builder->place_col( $tree, $parent, $position );
			self::position( $id, $parent, $position );
			return $id;
		}
		if ( null === $parent ) {
			$tree = $this->expand( array( 'rows' => array( $item ) ), $where, true )['rows'][0];
		} elseif ( 'column' === $data[ $parent ]->type ) {
			$tree = $this->expand( array( 'rows' => array( array( 'cols' => array( array( 'items' => array( $item ) ) ) ) ) ), $where )['rows'][0]['groups'][0][0]['items'][0];
		} else {
			$tree = $this->expand(
				array(
					'rows' => array(
						array(
							'cols' => array(
								array(
									'items' => array(
										array(
											'type'  => 'box',
											'items' => array( $item ),
										),
									),
								),
							),
						),
					),
				),
				$where
			)['rows'][0]['groups'][0][0]['items'][0]['items'][0];
		}
		$id = $this->builder->place( $tree, $parent, false );
		self::position( $id, $parent, $position );
		return $id;
	}

	/**
	 * Can a node of this kind go under $parent? Rows and boxes at the top,
	 * modules and (one level of) nested groups in columns, modules in boxes.
	 */
	private static function check_fits( $node_type, $module_type, $parent, array $data ) {
		$where = null === $parent ? 'the page' : ( 'module' === $data[ $parent ]->type ? $data[ $parent ]->settings->type : $data[ $parent ]->type );
		if ( 'column' === $node_type ) {
			$ok = null !== $parent && 'column-group' === $data[ $parent ]->type;
			if ( ! $ok ) {
				throw new RuntimeException( "a column goes next to a column (before/after) or into a row with one group of columns, not in {$where}" );
			}
			return;
		}
		if ( null === $parent ) {
			$ok = 'row' === $node_type || ( 'module' === $node_type && ( ! $module_type || FLBuilderModel::$modules[ $module_type ]->accepts_children() ) );
		} elseif ( 'column' === $data[ $parent ]->type ) {
			$nested = 'column' === $data[ $data[ $data[ $parent ]->parent ]->parent ]->type;
			$ok     = 'module' === $node_type || ( 'column-group' === $node_type && ! $nested );
		} elseif ( 'module' === $data[ $parent ]->type && FLBuilderModel::$modules[ $data[ $parent ]->settings->type ]->accepts_children() ) {
			$ok = 'module' === $node_type;
		} else {
			$ok = false;
		}
		if ( ! $ok ) {
			throw new RuntimeException( ( $module_type ? $module_type : $node_type ) . " can't go in {$where} (rows and boxes at the top, modules and one level of nested columns in a column, modules in a box)" );
		}
	}

	/** What an IR item is: row (cols/groups), column (items or w without a type) or module; components by their root. */
	private function item_kind( array $item ) {
		if ( isset( $item['component'] ) ) {
			$root = $this->root_type( $item['component'] );
			return in_array( $root, array( 'row', 'column' ), true ) ? $root : 'module';
		}
		if ( isset( $item['cols'] ) || isset( $item['groups'] ) ) {
			return 'row';
		}
		return isset( $item['type'] ) ? 'module' : 'column';
	}

	/** A column item without its width (checked alone, it would have to be 100). */
	private static function without_width( array $item ) {
		unset( $item['w'], $item['size'] );
		return $item;
	}

	/** A new column's own width ("w"), as widths()'s $keep. */
	private static function own_width( array $item, $id ) {
		$w = isset( $item['w'] ) ? $item['w'] : ( isset( $item['size'] ) ? $item['size'] : null );
		return null === $w ? null : array( $id => $w );
	}

	/**
	 * Sets a group's column widths when the patch is saved: the given list,
	 * else $keep (node id => width) with the rest sharing what is left, else
	 * equal widths (what the editor does when a group gains or loses one).
	 */
	private function widths( $group, $widths, $keep ) {
		$cols = array_keys( NBAI_Layout_Tree::children( FLBuilderModel::get_layout_data(), $group, true ) );
		if ( null !== $widths ) {
			if ( count( $widths ) !== count( $cols ) ) {
				throw new RuntimeException( sprintf( '"widths" has %d values; the group has %d columns', count( $widths ), count( $cols ) ) );
			}
			$sizes = array_combine( $cols, array_values( $widths ) );
		} else {
			$keep  = $keep ? $keep : array();
			$rest  = array_diff( $cols, array_keys( $keep ) );
			$share = $rest ? round( ( 100 - array_sum( $keep ) ) / count( $rest ), 3 ) : 0;
			$sizes = array();
			foreach ( $cols as $col ) {
				$sizes[ $col ] = isset( $keep[ $col ] ) ? $keep[ $col ] : $share;
			}
		}
		foreach ( $sizes as $col => $size ) {
			$this->builder->size( $col, $size );
		}
	}

	/** A component's root ("row", "column" or "module"), from the patch's own definitions first. */
	private function root_type( $name ) {
		if ( isset( $this->file['components'][ $name ]['node'] ) ) {
			$node = $this->file['components'][ $name ]['node'];
			if ( isset( $node['cols'] ) || isset( $node['groups'] ) ) {
				return 'row';
			}
			return isset( $node['type'] ) ? 'module' : 'column';
		}
		return NBAI_Components::root_type( $name );
	}

	/** Puts a node at $position under $parent and numbers the siblings 0…n. */
	private static function position( $node_id, $parent, $position ) {
		$data     = FLBuilderModel::get_layout_data();
		$siblings = array_values( array_diff( array_keys( NBAI_Layout_Tree::children( $data, $parent, true ) ), array( $node_id ) ) );
		array_splice( $siblings, $position, 0, array( $node_id ) );
		$data[ $node_id ]->parent = $parent;
		foreach ( $siblings as $i => $id ) {
			$data[ $id ]->position = $i;
		}
		FLBuilderModel::update_layout_data( $data );
	}

	/** Numbers a parent's children 0…n in their current order. */
	private static function renumber( $parent ) {
		$data = FLBuilderModel::get_layout_data();
		$i    = 0;
		foreach ( NBAI_Layout_Tree::children( $data, $parent, true ) as $id => $node ) {
			$data[ $id ]->position = $i++;
		}
		FLBuilderModel::update_layout_data( $data );
	}

	/** Saves instance fields like the instance form (only the given ones change). */
	private function save_fields( $node_id, $component, array $fields ) {
		list( , $settings ) = NBAI_Components::instance( $component, $fields );
		FLBuilderModel::save_settings( $node_id, (object) $settings );
	}

	/**
	 * Expanded IR settings on top of what the node stores: compound values
	 * (typography, border…) merge key by key, so setting a font size keeps
	 * the family; lists replace. A color set plainly drops its global link.
	 *
	 * @return array Only the keys to save.
	 */
	private static function merge_settings( $stored, array $settings ) {
		$stored = json_decode( wp_json_encode( $stored ), true );
		$out    = array();
		foreach ( $settings as $key => $value ) {
			if ( 'connections' === $key ) {
				continue;
			}
			if ( 'bb_css_code' === $key ) {
				// Only the plugin's segments the patch rewrites change; the user's own CSS stays.
				$out[ $key ] = NBAI_Style_Css::merge( isset( $stored[ $key ] ) ? (string) $stored[ $key ] : '', (string) $value );
				continue;
			}
			$out[ $key ] = isset( $stored[ $key ] ) ? self::merge_value( $stored[ $key ], $value ) : $value;
		}
		$links = isset( $stored['connections'] ) && is_array( $stored['connections'] ) ? $stored['connections'] : array();
		$new   = isset( $settings['connections'] ) ? (array) $settings['connections'] : array();
		$kept  = array_diff_key( $links, $settings );
		if ( $new || count( $kept ) !== count( $links ) ) {
			$connections = array();
			foreach ( $kept + $new as $key => $link ) {
				$connections[ $key ] = is_array( $link ) ? (object) $link : $link;
			}
			ksort( $connections );
			$out['connections'] = $connections;
		}
		return $out;
	}

	private static function merge_value( $stored, $value ) {
		$is_map = function ( $v ) {
			return is_array( $v ) && $v && array_keys( $v ) !== range( 0, count( $v ) - 1 );
		};
		if ( ! $is_map( $stored ) || ! $is_map( $value ) ) {
			return $value;
		}
		foreach ( $value as $k => $v ) {
			$stored[ $k ] = isset( $stored[ $k ] ) ? self::merge_value( $stored[ $k ], $v ) : $v;
		}
		return $stored;
	}

	/** Replaces in strings at any depth; objects are copied, not changed in place. */
	private static function replace( $value, $find, $to, &$count ) {
		if ( is_string( $value ) ) {
			$n = substr_count( $value, $find );
			if ( $n ) {
				$count += $n;
				return str_replace( $find, $to, $value );
			}
			return $value;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$copy = is_object( $value ) ? clone $value : $value;
			foreach ( $value as $k => $v ) {
				$new = self::replace( $v, $find, $to, $count );
				if ( is_object( $copy ) ) {
					$copy->$k = $new;
				} else {
					$copy[ $k ] = $new;
				}
			}
			return $copy;
		}
		return $value;
	}

	/**
	 * Expands an IR fragment with the file's palette and components (and its
	 * base for top-level items), or throws its errors.
	 */
	private function expand( array $ir, $where, $top = false ) {
		$errors = $this->expand_errors( $ir, $where, $top, $tree );
		if ( $errors ) {
			throw new RuntimeException( implode( "\n", $errors ) );
		}
		return $tree;
	}

	private function expand_errors( array $ir, $where, $top = false, &$tree = null ) {
		foreach ( array( 'palette', 'components' ) as $key ) {
			if ( isset( $this->file[ $key ] ) ) {
				$ir[ $key ] = $this->file[ $key ];
			}
		}
		if ( $top && isset( $this->file['base'] ) ) {
			$ir['base'] = $this->file['base'];
		}
		$expander = new NBAI_Ir();
		$tree     = $expander->expand( $ir );
		// The wrapper an item was expanded in is not the user's: name the operation.
		return array_map(
			function ( $error ) use ( $where ) {
				return 0 === strpos( $error, 'components' ) || 0 === strpos( $error, 'palette' ) ? $error : preg_replace( '/^rows\[0\](\.cols\[0\]\.items\[0\](\.items\[0\])?)?/', $where, $error );
			},
			$expander->errors
		);
	}

	private function check_keys( array $object, array $allowed, $where, array &$errors ) {
		foreach ( array_diff( array_keys( $object ), $allowed ) as $key ) {
			$errors[] = "{$where}: unknown key \"{$key}\" (allowed: " . implode( ', ', $allowed ) . ')';
		}
	}

	private static function op_name( array $op ) {
		foreach ( self::OPS as $name ) {
			if ( array_key_exists( $name, $op ) ) {
				return $name;
			}
		}
		return null;
	}
}
