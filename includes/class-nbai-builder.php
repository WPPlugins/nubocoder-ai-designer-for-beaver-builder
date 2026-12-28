<?php
/**
 * Builds a Beaver Builder layout from a node tree, the same way the editor does.
 *
 * Tree shape (the expanded IR, see docs/IR.md):
 *
 *   page:   { rows: [row|module] }                                // a top-level module is a container (box)
 *   row:    { settings?: {}, cols?: [col], groups?: [[col]] }   // cols = one group
 *   col:    { size?: number|string, settings?: {}, items?: [module|group] }
 *   group:  { cols: [col] }                                      // nested, one level
 *   module: { type: string, version?: int, settings?: {}, items?: [module] }   // version only if not the latest; items in containers
 *
 * Settings use BB's own keys. Only values that differ from BB's defaults are
 * needed; BB fills the rest. See knowledge/bb-internals.md for why each step
 * exists.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Builder {

	/**
	 * Select defaults that are not among their own options. The editor's
	 * form shows (and saves) the first option instead; left as is, these
	 * break the frontend (bxSlider gets mode "slide" and stacks the slides).
	 */
	const SELECT_FIXES = array(
		'testimonials'   => array( 'transition' => 'horizontal' ),
		'content-slider' => array( 'transition' => 'horizontal' ),
	);

	/** @var int */
	private $post_id;

	/** @var string[] Node ids keyed by tree path: r0, r0.g0, r0.g0.c1, r0.g0.c1.i0… */
	private $ids = array();

	/** @var array Column sizes to set at the end, keyed by node id. */
	private $sizes = array();

	/** @var array|null The draft layout while building (in memory), see run(). */
	private $draft = null;

	/**
	 * Replaces the layout of a post with the given tree and saves it like the
	 * editor's Publish button.
	 *
	 * @param int   $post_id Target post.
	 * @param array $page    Tree as decoded JSON (associative arrays).
	 * @param bool  $publish Also set the WP post status to publish.
	 * @return string[] Node ids keyed by tree path.
	 */
	public static function build( $post_id, array $page, $publish = false ) {
		$builder          = new self();
		$builder->post_id = $post_id;
		$builder->run(
			function () use ( $builder, $page ) {
				// Each top-level entry is built on its own empty layout, so BB's
				// operations (which process the whole layout every time) only
				// see that row; then the rows are put together in order.
				$layout = array();
				foreach ( isset( $page['rows'] ) ? $page['rows'] : array() as $i => $row ) {
					// Empties the draft through BB, which also drops its static
					// copy of the layout (the in-memory store catches the write).
					FLBuilderModel::update_layout_data( array(), 'draft', $builder->post_id );
					// A top-level entry is a row, or a container module (box).
					if ( isset( $row['type'] ) || isset( $row['component'] ) ) {
						$builder->ids[ "r{$i}" ] = $builder->add_module( null, $row, "r{$i}" );
					} else {
						$builder->add_row( $row, "r{$i}" );
					}
					foreach ( $builder->draft as $node_id => $node ) {
						if ( null === $node->parent ) {
							$node->position = $i;
						}
						$layout[ $node_id ] = $node;
					}
				}
				FLBuilderModel::update_layout_data( $layout, 'draft', $builder->post_id );
			},
			$publish
		);
		return $builder->ids;
	}

	/**
	 * Replaces the layout of a post with BB core templates, stacked in order,
	 * as if a user inserted them in the editor and published.
	 *
	 * @param int   $post_id
	 * @param array $templates List of [ type, index ], type 'layout' or 'row'.
	 * @param bool  $publish
	 */
	public static function from_templates( $post_id, array $templates, $publish = false ) {
		$builder          = new self();
		$builder->post_id = $post_id;
		$builder->run(
			function () use ( $templates ) {
				foreach ( $templates as $template ) {
					FLBuilderModel::apply_template( $template[1], true, $template[0] );
				}
			},
			$publish
		);
	}

	/**
	 * Edits a post's published layout in place, as a user would in the editor:
	 * opens it as the draft, lets $edit change it through BB's own node
	 * operations (or this builder's place()), then publishes. Nodes the edit
	 * doesn't touch keep their ids and settings.
	 *
	 * @param int      $post_id
	 * @param callable $edit    Receives this builder; BB's post context is set.
	 * @param bool     $publish Also set the WP post status to publish.
	 */
	public static function patch( $post_id, callable $edit, $publish = false, bool $dry = false ) {
		$builder          = new self();
		$builder->post_id = $post_id;
		$builder->run(
			function () use ( $builder, $edit ) {
				$edit( $builder );
			},
			$publish,
			true,
			$dry
		);
	}

	/**
	 * Adds an expanded IR item (NBAI_Ir output) under a parent at a position,
	 * for patch(). $parent_id null places it at the top level.
	 *
	 * @return string Node id of the new node.
	 */
	public function place( array $item, $parent_id, $position ) {
		$path = 'p' . count( $this->ids );
		if ( null === $parent_id && ! isset( $item['type'] ) && ! isset( $item['component'] ) ) {
			$this->add_row( $item, $path, $position );
		} elseif ( isset( $item['cols'] ) ) {
			$this->add_group( $parent_id, $item['cols'], $path, $position );
		} else {
			$this->ids[ $path ] = $this->add_module( $parent_id, $item, $path, $position );
		}
		return $this->ids[ $path ];
	}

	/** Saves expanded IR settings on a node, as add_module() does, for patch(). */
	public function update( $node_id, $node_type, array $settings ) {
		$this->save_settings( $node_id, $node_type, $settings );
	}

	/** A column size to set when the patch is saved (see add_group()). */
	public function size( $node_id, $size ) {
		$this->sizes[ $node_id ] = $size;
	}

	/**
	 * Fills the draft with $fill (an empty one, or the published layout when
	 * $from_published), then normalizes and publishes it the way the editor
	 * does. $dry: fill the in-memory draft only (every operation runs and can
	 * fail), then drop it: nothing is written.
	 */
	private function run( callable $fill, $publish, $from_published = false, bool $dry = false ) {
		$force_draft = function () {
			return 'draft';
		};

		// While filling, the draft layout lives in memory: every BB operation
		// reads and rewrites the whole layout, which in the database grows with
		// the square of the page size. BB's code runs unchanged; it only sees a
		// faster meta store. Written once, below, by update_layout_data().
		$builder   = $this;
		$read      = function ( $value, $object_id, $key ) use ( $builder ) {
			return (int) $object_id === $builder->post_id && '_fl_builder_draft' === $key && null !== $builder->draft ? array( $builder->draft ) : $value;
		};
		$write     = function ( $check, $object_id, $key, $value ) use ( $builder ) {
			if ( (int) $object_id === $builder->post_id && '_fl_builder_draft' === $key ) {
				$builder->draft = $value;
				return true;
			}
			return $check;
		};
		$in_memory = function ( $on ) use ( $read, $write ) {
			$fn = $on ? 'add_filter' : 'remove_filter';
			$fn( 'get_post_metadata', $read, 10, 3 );
			$fn( 'update_post_metadata', $write, 10, 4 );
			$fn( 'add_post_metadata', $write, 10, 4 );
		};

		FLBuilderModel::set_post_id( $this->post_id );
		add_filter( 'fl_builder_node_status', $force_draft );

		try {
			if ( $from_published ) {
				// What opening the editor does: the draft starts as the published layout.
				$this->draft = FLBuilderModel::get_layout_data( 'published', $this->post_id );
			} else {
				FLBuilderModel::delete_layout_data( 'draft', $this->post_id );
				$this->draft = array();
			}
			$in_memory( true );
			$fill();
			if ( $dry ) {
				return;
			}

			// What the editor does when it loads a layout.
			$data = FLBuilderModel::get_layout_data( 'draft', $this->post_id );
			$in_memory( false );
			foreach ( $this->sizes as $node_id => $size ) {
				if ( ! isset( $data[ $node_id ] ) ) {
					continue;
				}
				$data[ $node_id ]->settings->size = $size;
				// A column component instance keeps its width as a root override too.
				$dns = isset( $data[ $node_id ]->settings->dynamic_node_settings ) ? $data[ $node_id ]->settings->dynamic_node_settings : null;
				if ( $dns && isset( $dns->root->{$node_id} ) ) {
					if ( is_array( $dns->root->{$node_id} ) ) {
						$dns->root->{$node_id}['size'] = $size;
					} else {
						$dns->root->{$node_id}->size = $size;
					}
				}
			}
			$data = FLBuilderSettingsCompat::filter_layout_data( $data );
			FLBuilderModel::update_layout_data( $data, 'draft', $this->post_id );

			// What the Publish button does.
			remove_filter( 'fl_builder_node_status', $force_draft );
			FLBuilderModel::save_layout( $publish );

			// BB 2.12 keeps post fields (slug, status…) in the layout settings;
			// save_layout() stored them as they were before publishing. The
			// editor sends the current ones, so store those.
			foreach ( array( 'published', 'draft' ) as $status ) {
				FLBuilderModel::update_layout_settings( self::post_fields( $this->post_id ), $status, $this->post_id );
			}

			// The CSS save_layout() caches misses module CSS when rendered in the
			// same request as the post content (see knowledge/gotchas.md). Drop
			// it so BB renders it fresh on the next page view.
			FLBuilderModel::delete_all_asset_cache( $this->post_id );
		} finally {
			$in_memory( false );
			remove_filter( 'fl_builder_node_status', $force_draft );
			if ( $dry ) {
				// BB keeps the draft it last read in a private cache: drop the dry run's.
				$cache = new ReflectionProperty( 'FLBuilderModel', 'draft_layout_data' );
				$cache->setAccessible( true );
				$all = $cache->getValue();
				unset( $all[ $this->post_id ] );
				$cache->setValue( null, $all );
			}
			FLBuilderModel::reset_post_id();
		}
	}

	/**
	 * The post fields BB 2.12 mirrors in layout settings, built like
	 * FLBuilderLayoutPostSettings::build_post_data() (private in BB).
	 */
	public static function post_fields( $post_id ) {
		$post     = get_post( $post_id );
		$template = get_post_meta( $post_id, '_wp_page_template', true );
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		return array(
			'title'              => $post->post_title,
			'excerpt'            => $post->post_excerpt,
			'slug'               => $post->post_name,
			'status'             => $post->post_status,
			'comment_status'     => $post->comment_status,
			'ping_status'        => $post->ping_status,
			'parent'             => $post->post_parent ? (string) $post->post_parent : '',
			'menu_order'         => (string) (int) $post->menu_order,
			'page_template'      => $template ? $template : 'default',
			'featured_image'     => $thumb_id ? (string) $thumb_id : '',
			'featured_image_src' => $thumb_id ? (string) wp_get_attachment_url( $thumb_id ) : '',
		);
	}

	private function add_row( array $row, $path, $position = false ) {
		$groups = isset( $row['groups'] ) ? $row['groups'] : array( isset( $row['cols'] ) ? $row['cols'] : array() );

		// add_row() always creates one group; extra groups are added after it.
		$node               = FLBuilderModel::add_row( false, $position );
		$this->ids[ $path ] = $node->node;
		$this->save_settings( $node->node, 'row', isset( $row['settings'] ) ? $row['settings'] : array() );

		foreach ( $groups as $i => $cols ) {
			$this->add_group( $node->node, $cols, "{$path}.g{$i}" );
		}
	}

	/**
	 * Adds a column group under a row or (nested) a column.
	 */
	private function add_group( $parent_id, array $cols, $path, $position = false ) {
		$count              = max( 1, count( $cols ) );
		$preset             = 1 === $count ? '1-col' : "{$count}-cols";
		$sizes              = FLBuilderModel::$row_layouts[ $preset ];
		$group              = FLBuilderModel::add_col_group( $parent_id, $preset, $position );
		$nodes              = array_values( FLBuilderModel::get_nodes( 'column', $group->node ) );
		$this->ids[ $path ] = $group->node;

		$instances = false;
		foreach ( $cols as $i => $col ) {
			$col_path = "{$path}.c{$i}";
			if ( isset( $col['component'] ) ) {
				// A column component takes the place of the preset's column. BB
				// makes the group's columns equal when it applies one: the sizes
				// are set again at the end, and the instance keeps its own as a
				// root override (NBAI_Components::write(), column templates).
				FLBuilderModel::delete_node( $nodes[ $i ]->node );
				$col['root']            = array( 'size' => isset( $col['size'] ) ? $col['size'] : $sizes[ $i ] );
				$this->ids[ $col_path ] = $this->add_component( $group->node, $col, $i );
				$instances              = true;
				continue;
			}
			$this->ids[ $col_path ] = $nodes[ $i ]->node;
			$settings               = isset( $col['settings'] ) ? $col['settings'] : array();
			// BB's preset is kept when identical; anything else is set at the
			// end exactly as given (number or string: BB stores both). Setting it
			// through save_settings() would make BB resize the sibling columns.
			if ( isset( $col['size'] ) && $col['size'] !== $sizes[ $i ] ) {
				$this->sizes[ $nodes[ $i ]->node ] = $col['size'];
			}
			$this->fill_col( $nodes[ $i ]->node, $col, $col_path );
		}
		if ( $instances ) {
			foreach ( $cols as $i => $col ) {
				$this->sizes[ $this->ids[ "{$path}.c{$i}" ] ] = isset( $col['size'] ) ? $col['size'] : $sizes[ $i ];
			}
		}
	}

	/** A column's settings (not its size) and items. */
	private function fill_col( $node_id, array $col, $col_path ) {
		$settings = isset( $col['settings'] ) ? $col['settings'] : array();
		unset( $settings['size'] );
		$this->save_settings( $node_id, 'column', $settings );

		foreach ( isset( $col['items'] ) ? $col['items'] : array() as $j => $item ) {
			if ( isset( $item['cols'] ) ) {
				$this->add_group( $node_id, $item['cols'], "{$col_path}.i{$j}" );
			} else {
				$this->ids[ "{$col_path}.i{$j}" ] = $this->add_module( $node_id, $item, "{$col_path}.i{$j}" );
			}
		}
	}

	/**
	 * Adds an expanded column (or column component instance) to a group at
	 * a position, for patch(). BB evens out the group's widths: set them
	 * with size() afterwards.
	 *
	 * @return string Node id of the new column.
	 */
	public function place_col( array $col, $group_id, $position ) {
		$path = 'p' . count( $this->ids );
		if ( isset( $col['component'] ) ) {
			$col['root']        = array( 'size' => isset( $col['size'] ) ? $col['size'] : 100 );
			$this->ids[ $path ] = $this->add_component( $group_id, $col, $position );
			return $this->ids[ $path ];
		}
		$node               = FLBuilderModel::add_col( $group_id, $position );
		$this->ids[ $path ] = $node->node;
		$this->fill_col( $node->node, $col, $path );
		return $node->node;
	}

	/**
	 * Adds a module with its defaults, then applies the overrides through the
	 * settings panel path, as a user would.
	 */
	private function add_module( $parent_id, array $module, $path, $position = false ) {
		if ( isset( $module['component'] ) ) {
			return $this->add_component( $parent_id, $module, $position );
		}
		$type     = $module['type'];
		$defaults = FLBuilderModel::get_module_defaults( $type );
		$version  = isset( $module['version'] ) ? (int) $module['version'] : null;
		$node     = FLBuilderModel::add_module( $type, $defaults, $parent_id, $position, $version );

		if ( ! $node ) {
			throw new RuntimeException( "Unknown module type: {$type}" );
		}

		$settings = isset( $module['settings'] ) ? $module['settings'] : array();
		if ( isset( self::SELECT_FIXES[ $type ] ) ) {
			$settings = array_merge( self::SELECT_FIXES[ $type ], $settings );
		}
		$this->save_settings( $node->node, $type, $settings );

		// Container modules (box) hold other modules.
		foreach ( isset( $module['items'] ) ? $module['items'] : array() as $j => $child ) {
			$this->ids[ "{$path}.i{$j}" ] = $this->add_module( $node->node, $child, "{$path}.i{$j}" );
		}
		return $node->node;
	}

	/**
	 * Places a component instance as the editor does: applies the global
	 * template (only its root node lands in the layout), then saves the
	 * instance form's values (`__<template node>__<setting>`), which BB turns
	 * into the root's dynamic_node_settings.
	 */
	private function add_component( $parent_id, array $item, $position = false ) {
		list( $template_id, $settings ) = NBAI_Components::instance( $item['component'], isset( $item['fields'] ) ? $item['fields'] : array() );
		// Root settings that aren't instance fields (a column instance's width).
		if ( isset( $item['root'] ) ) {
			$settings = array_merge( $settings, $item['root'] );
		}
		if ( false === $position ) {
			$position = $parent_id ? count( FLBuilderModel::get_nodes( null, $parent_id ) ) : 0;
		}
		$root = FLBuilderModel::apply_node_template( $template_id, $parent_id, $position );
		if ( ! $root ) {
			throw new RuntimeException( "Component \"{$item['component']}\" could not be placed." );
		}
		if ( $settings ) {
			FLBuilderModel::save_settings( $root->node, (object) $settings );
		}
		return $root->node;
	}

	private function save_settings( $node_id, $node_type, array $settings ) {
		if ( ! empty( $settings ) ) {
			list( $settings, $errors ) = NBAI_Global_Colors::link( $settings );
			if ( $errors ) {
				throw new RuntimeException( implode( "\n", $errors ) );
			}
			$settings = self::photo_src( $node_type, self::resolve_media( $settings ) );
			FLBuilderModel::save_settings( $node_id, self::to_settings( $node_type, $settings ) );
		}
	}

	/**
	 * Replaces "@image:<name>" with the attachment id and fills "<key>_src"
	 * with its URL, as the editor's photo field does.
	 */
	public static function resolve_media( array $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( is_string( $value ) && 0 === strpos( $value, '@image:' ) ) {
				$id               = self::attachment_id( substr( $value, 7 ) );
				$settings[ $key ] = (string) $id;
				// Only named fields have a _src twin (not items of a list of photos).
				if ( is_string( $key ) && ! isset( $settings[ "{$key}_src" ] ) ) {
					$settings[ "{$key}_src" ] = wp_get_attachment_url( $id );
				}
			} elseif ( is_array( $value ) ) {
				$settings[ $key ] = self::resolve_media( $value );
			}
		}
		return $settings;
	}

	/**
	 * Fills "<key>_src" for photo fields given as an attachment id, as the
	 * editor does. Modules that print the photo from "_src" (SMC's `{photo_src}`)
	 * otherwise render no image.
	 *
	 * @param string $node_type Node type.
	 * @param array  $settings  Settings with media already resolved.
	 * @return array
	 */
	public static function photo_src( $node_type, array $settings ) {
		foreach ( NBAI_Schema::photo_fields( $node_type ) as $key ) {
			if ( isset( $settings[ $key ] ) && is_numeric( $settings[ $key ] ) && empty( $settings[ "{$key}_src" ] ) ) {
				$url = wp_get_attachment_url( (int) $settings[ $key ] );
				if ( $url ) {
					$settings[ "{$key}_src" ] = $url;
				}
			}
		}
		return $settings;
	}

	private static function attachment_id( $name ) {
		$ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'name'        => $name,
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		if ( ! $ids ) {
			throw new RuntimeException( "No attachment named {$name}." );
		}
		return (int) $ids[0];
	}

	/**
	 * Gives settings the PHP types BB uses: the settings themselves are an
	 * object, compound fields (typography, border, gradient…) stay associative
	 * arrays, and nested form fields (list items, custom attributes) are lists
	 * of objects.
	 */
	public static function to_settings( $node_type, array $settings ) {
		$forms = NBAI_Schema::form_fields( $node_type );
		foreach ( $settings as $key => $value ) {
			// Layered backgrounds: the editor's form sends the layers as JSON
			// and BB stores them decoded, as objects.
			if ( is_array( $value ) && isset( $value['layers'] ) && array_key_exists( 'css', $value ) ) {
				$decoded                    = json_decode( is_string( $value['layers'] ) ? $value['layers'] : wp_json_encode( $value['layers'] ) );
				$settings[ $key ]['layers'] = is_array( $decoded ) ? $decoded : array();
			}
			$field = preg_replace( '/_(large|medium|responsive)$/', '', $key );
			if ( in_array( $field, $forms, true ) && is_array( $value ) ) {
				if ( $value && ! array_is_list( $value ) ) {
					$value = array( $value ); // One item given as an object, not a list.
				}
				$settings[ $key ] = array_map(
					function ( $item ) {
						// Repeaters inside an item (pricing features…) are lists of
						// objects too; compound fields (typography…) stay arrays.
						foreach ( (array) $item as $k => $v ) {
							if ( is_array( $v ) && $v && array_keys( $v ) === range( 0, count( $v ) - 1 ) && is_array( $v[0] ) ) {
								$item[ $k ] = array_map(
									function ( $sub ) {
										return (object) $sub;
									},
									$v
								);
							}
						}
						return (object) $item;
					},
					array_values( $value )
				);
			}
		}
		return (object) $settings;
	}
}
