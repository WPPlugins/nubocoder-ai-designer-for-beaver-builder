<?php
/**
 * Plain BB saved templates (not components): a whole layout, a row (a section
 * such as a header or footer), a column or a module, for the user to insert
 * from BB's template library. Unlike a component, an inserted copy is
 * independent: editing the template later doesn't change pages.
 *
 * Written the way BB stores them (FLBuilderModel::save_node_template() with
 * type "template", save_user_template() for layouts): a fl-builder-template
 * post, its type term, and for node templates a template id with global and
 * dynamic editing off. A column or module is built inside a row like any IR
 * section, then the wrappers are dropped and it becomes the root, as BB does.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Templates {

	/** Template post meta: the template type, on templates written by this plugin. */
	const META = '_nbai_template';

	const TYPES = array( 'layout', 'row', 'column', 'module' );

	/**
	 * Checks that an expanded tree fits a template type.
	 *
	 * row: one top-level row. column: one row with one column. module: one
	 * row with one column holding one module, or one top-level box.
	 *
	 * @return string|null Error, null if it fits.
	 */
	public static function check( $type, array $tree ) {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return "Unknown template type \"{$type}\" (use " . implode( ', ', self::TYPES ) . ')';
		}
		if ( 'layout' === $type ) {
			return null;
		}
		$rows = isset( $tree['rows'] ) ? $tree['rows'] : array();
		if ( 1 !== count( $rows ) ) {
			return "A {$type} template needs exactly one entry in \"rows\" (has " . count( $rows ) . ')';
		}
		$row = $rows[0];
		if ( isset( $row['component'] ) ) {
			return 'A template\'s root can\'t be a component instance; write the component itself (IR "components")';
		}
		if ( 'module' === $type && isset( $row['type'] ) ) {
			return null;
		}
		if ( isset( $row['type'] ) ) {
			return "A {$type} template needs a row, not a top-level \"{$row['type']}\"";
		}
		if ( 'row' === $type ) {
			return null;
		}
		$col = self::only_col( $row );
		if ( ! $col ) {
			return "A {$type} template needs a row with one column";
		}
		if ( isset( $col['component'] ) ) {
			return 'A template\'s root can\'t be a component instance; write the component itself (IR "components")';
		}
		if ( 'column' === $type ) {
			return null;
		}
		$items = isset( $col['items'] ) ? $col['items'] : array();
		if ( 1 !== count( $items ) || ! isset( $items[0]['type'] ) ) {
			return 'A module template needs one module in its column (or a top-level box)';
		}
		return null;
	}

	/**
	 * Writes (or rewrites) a plain template.
	 *
	 * @param int    $post_id 0 for a new template, else a template this plugin wrote.
	 * @param string $type    layout, row, column or module.
	 * @param array  $tree    Expanded IR (NBAI_Ir), checked with check().
	 * @param string $title   Template title.
	 * @return int Template post id.
	 */
	public static function write( $post_id, $type, array $tree, $title, ?NBAI_Undo $undo = null ) {
		$error = self::check( $type, $tree );
		if ( $error ) {
			throw new RuntimeException( $error );
		}
		if ( $undo && $post_id ) {
			$undo->template( (int) $post_id );
		}
		$new     = ! $post_id;
		$post_id = self::template_post( (int) $post_id, $type, $title );
		if ( $undo && $new ) {
			$undo->created( $post_id );
		}

		// The root: what stays of the built row.
		$row  = isset( $tree['rows'][0] ) ? $tree['rows'][0] : array();
		$root = 'r0';
		if ( 'column' === $type || ( 'module' === $type && ! isset( $row['type'] ) ) ) {
			$root = 'r0.g0.c0' . ( 'module' === $type ? '.i0' : '' );
		}
		if ( 'module' === $type ) {
			$module = 'r0' === $root ? $row : self::only_col( $row )['items'][0];
			update_post_meta( $post_id, '_fl_builder_template_module_type', $module['type'] );
		} else {
			delete_post_meta( $post_id, '_fl_builder_template_module_type' );
		}
		self::node_template_meta( $post_id, $type );

		$ids = NBAI_Builder::build( $post_id, $tree, false );
		if ( 'r0' !== $root && 'layout' !== $type ) {
			self::keep_only( $post_id, $ids[ $root ], 'column' === $type );
		}
		if ( 'column' === $type ) {
			wp_set_post_terms( $post_id, 'column', 'fl-builder-template-type' );
			self::forget_type( $post_id );
		}
		FLBuilderModel::delete_all_asset_cache( $post_id );
		return $post_id;
	}

	/**
	 * The template post: a new one (marked as the plugin's) or the one being
	 * rewritten (checked, retitled), with its template type.
	 *
	 * @return int Post id.
	 */
	private static function template_post( int $post_id, string $type, string $title ): int {
		if ( $post_id ) {
			$error = self::can_rewrite( $post_id, $type );
			if ( $error ) {
				throw new RuntimeException( $error );
			}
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
					'ping_status'    => 'closed',
					'comment_status' => 'closed',
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				throw new RuntimeException( $post_id->get_error_message() );
			}
			NBAI_Owner::mark( $post_id );
			NBAI_Backups::created( $post_id );
		}
		update_post_meta( $post_id, self::META, $type );
		return (int) $post_id;
	}

	/**
	 * Node templates: id, global and dynamic editing off, before the layout
	 * is written (see save_node_template()). A column is built in a row.
	 */
	private static function node_template_meta( int $post_id, string $type ): void {
		wp_set_post_terms( $post_id, 'column' === $type ? 'row' : $type, 'fl-builder-template-type' );
		if ( 'layout' !== $type ) {
			if ( ! get_post_meta( $post_id, '_fl_builder_template_id', true ) ) {
				update_post_meta( $post_id, '_fl_builder_template_id', FLBuilderModel::generate_node_id() );
			}
			update_post_meta( $post_id, '_fl_builder_template_global', 0 );
			update_post_meta( $post_id, '_fl_builder_template_dynamic_editing', 0 );
		} else {
			delete_post_meta( $post_id, '_fl_builder_template_id' );
		}
		update_post_meta( $post_id, '_fl_builder_enabled', true );
	}

	/**
	 * Drops the wrappers a column or module template was built in: the root
	 * goes to the top, a column at 100% (what save_node_template() stores).
	 */
	private static function keep_only( int $post_id, string $keep, bool $column ): void {
		FLBuilderModel::set_post_id( $post_id );
		try {
			$data = FLBuilderModel::get_layout_data( 'published', $post_id );
		} finally {
			FLBuilderModel::reset_post_id();
		}
		$new = array();
		foreach ( $data as $node_id => $node ) {
			if ( $node_id === $keep || self::is_under( $node_id, $keep, $data ) ) {
				$new[ $node_id ] = $node;
			}
		}
		$new[ $keep ]->parent   = null;
		$new[ $keep ]->position = 0;
		if ( $column ) {
			$new[ $keep ]->settings->size = 100;
		}
		FLBuilderModel::update_layout_data( $new, 'published', $post_id );
		FLBuilderModel::update_layout_data( $new, 'draft', $post_id );
	}

	/** BB caches each template's type for the request (get_user_template_type()): forget this one's after a change. */
	public static function forget_type( int $post_id ): void {
		$ref = new ReflectionProperty( 'FLBuilderModel', 'node_template_types' );
		$ref->setAccessible( true );
		$types = (array) $ref->getValue();
		unset( $types[ $post_id ] );
		$ref->setValue( null, $types );
	}

	/**
	 * Why a post can't be rewritten as a plain template of this type.
	 *
	 * @return string|null Error, null if it can.
	 */
	public static function can_rewrite( $post_id, $type ) {
		if ( 'fl-builder-template' !== get_post_type( $post_id ) ) {
			return "Post {$post_id} is not a BB template";
		}
		$own = get_post_meta( $post_id, self::META, true );
		if ( ! $own ) {
			return "Template {$post_id} wasn't created by this plugin as a plain template";
		}
		if ( $own !== $type ) {
			return "Template {$post_id} is a {$own} template, not a {$type} one";
		}
		return null;
	}

	/**
	 * A template's state (NBAI_Backups): layout, layout settings, type and
	 * template meta. Node ids are kept, so a restore gives the template back
	 * its exact nodes.
	 */
	public static function state( $post_id ) {
		$meta = array();
		// A component's editable fields too: a restore must not keep the newer version's.
		foreach ( array( self::META, NBAI_Components::FIELDS_META, '_fl_builder_template_module_type', '_fl_builder_template_global', '_fl_builder_template_dynamic_editing' ) as $key ) {
			$meta[ $key ] = get_post_meta( $post_id, $key, true );
		}
		return array(
			'title'    => get_the_title( $post_id ),
			'terms'    => wp_get_post_terms( $post_id, 'fl-builder-template-type', array( 'fields' => 'slugs' ) ),
			'meta'     => $meta,
			'data'     => FLBuilderModel::get_layout_data( 'published', $post_id ),
			'settings' => FLBuilderModel::get_layout_settings( 'published', $post_id ),
		);
	}

	/**
	 * Writes a state() to a template post (its own title and template id stay).
	 */
	public static function put( array $state, $to ) {
		wp_set_post_terms( $to, $state['terms'], 'fl-builder-template-type' );
		foreach ( $state['meta'] as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $to, $key );
			} else {
				update_post_meta( $to, $key, $value );
			}
		}
		// Each node template keeps its own template id.
		if ( 'layout' !== $state['meta'][ self::META ] && ! get_post_meta( $to, '_fl_builder_template_id', true ) ) {
			update_post_meta( $to, '_fl_builder_template_id', FLBuilderModel::generate_node_id() );
		}
		update_post_meta( $to, '_fl_builder_enabled', true );

		// BB 2.12 mirrors post fields (title, slug…) in layout settings: the target's own.
		$settings = clone $state['settings'];
		foreach ( NBAI_Builder::post_fields( $to ) as $key => $value ) {
			$settings->$key = $value;
		}
		foreach ( array( 'published', 'draft' ) as $status ) {
			FLBuilderModel::update_layout_data( $state['data'], $status, $to );
			FLBuilderModel::update_layout_settings( $settings, $status, $to );
		}
		FLBuilderModel::delete_all_asset_cache( $to );
	}

	private static function only_col( array $row ) {
		$groups = isset( $row['groups'] ) ? $row['groups'] : array( isset( $row['cols'] ) ? $row['cols'] : array() );
		return 1 === count( $groups ) && 1 === count( $groups[0] ) ? $groups[0][0] : null;
	}

	private static function is_under( $node_id, $ancestor, array $data ) {
		$parent = $data[ $node_id ]->parent;
		while ( $parent ) {
			if ( $parent === $ancestor ) {
				return true;
			}
			$parent = isset( $data[ $parent ] ) ? $data[ $parent ]->parent : null;
		}
		return false;
	}
}
