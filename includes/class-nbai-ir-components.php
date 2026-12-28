<?php
/**
 * Pure helpers for the IR's component definitions (NBAI_Ir::components()):
 * the root's kind and margin field, the instance fields a node declares, and
 * the nested-copies check.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Ir_Components {

	/**
	 * A module root (a box, a heading…) takes BB's default module margin (20px
	 * a side) around every instance: 0 unless the design gives one, and a
	 * "margin" field so each instance can set its own spacing.
	 */
	public static function module_root( array $node ): array {
		if ( isset( $node['cols'] ) || isset( $node['groups'] ) || isset( $node['component'] ) || ! isset( $node['type'] ) ) {
			return $node;
		}
		if ( ! isset( $node['style'] ) || is_array( $node['style'] ) ) {
			$node['style']           = isset( $node['style'] ) ? $node['style'] : array();
			$node['style']['margin'] = isset( $node['style']['margin'] ) ? $node['style']['margin'] : 0;
		}
		$editable = isset( $node['editable'] ) && is_array( $node['editable'] ) ? $node['editable'] : array();
		if ( ( ! isset( $node['editable'] ) || is_array( $node['editable'] ) ) && ! isset( $editable['margin'] ) && ! in_array( 'margin', $editable, true ) ) {
			$node['editable'] = $editable + array( 'margin' => 'margin' );
		}
		return $node;
	}

	/** What a raw component node's root is: "row" (cols/groups), "column" (items only) or "module". */
	public static function root_kind( array $node ): string {
		if ( isset( $node['cols'] ) || isset( $node['groups'] ) ) {
			return 'row';
		}
		return ! isset( $node['type'] ) && ! isset( $node['component'] ) && isset( $node['items'] ) ? 'column' : 'module';
	}

	/** Instance field names a raw IR component node declares in "editable". */
	public static function fields( array $node ): array {
		$fields = array();
		array_walk(
			$node,
			function ( $value, $key ) use ( &$fields ) {
				if ( 'editable' === $key && is_array( $value ) ) {
					$fields = array_merge( $fields, array_keys( $value ) );
				} elseif ( is_array( $value ) ) {
					$fields = array_merge( $fields, self::fields( $value ) );
				}
			}
		);
		return $fields;
	}


	/**
	 * A component placed more than once inside another can't take per-copy
	 * values for fields below its root: BB stores an instance's values for a
	 * nested component by the inner template's node id, shared by the copies.
	 *
	 * @param string $name Outer component.
	 * @param array  $node Its raw IR node.
	 * @param array  $defs The IR's component definitions.
	 * @return string[] Errors.
	 */
	public static function shared_field_errors( string $name, array $node, array $defs ): array {
		$placed = array();
		$edits  = array();
		$walk   = function ( $item ) use ( &$walk, &$placed, &$edits ) {
			if ( ! is_array( $item ) ) {
				return;
			}
			if ( isset( $item['component'] ) && is_string( $item['component'] ) ) {
				$placed[ $item['component'] ] = isset( $placed[ $item['component'] ] ) ? $placed[ $item['component'] ] + 1 : 1;
				if ( ! empty( $item['editable'] ) && is_array( $item['editable'] ) ) {
					$edits[] = $item;
				}
			}
			foreach ( $item as $value ) {
				if ( is_array( $value ) ) {
					$walk( $value );
				}
			}
		};
		$walk( $node );
		$said   = array();
		$errors = array();
		foreach ( $edits as $item ) {
			$inner = $item['component'];
			if ( $placed[ $inner ] < 2 ) {
				continue;
			}
			if ( isset( $defs[ $inner ]['node'] ) && is_array( $defs[ $inner ]['node'] ) ) {
				$root = isset( $defs[ $inner ]['node']['editable'] ) && is_array( $defs[ $inner ]['node']['editable'] ) ? array_keys( $defs[ $inner ]['node']['editable'] ) : array();
			} else {
				$id   = NBAI_Components::find( $inner );
				$root = array();
				foreach ( $id ? NBAI_Components::fields( $id ) : array() as $field => $f ) {
					if ( 'root' === $f['node'] ) {
						$root[] = $field;
					}
				}
			}
			foreach ( $item['editable'] as $inner_field ) {
				if ( is_string( $inner_field ) && ! in_array( $inner_field, $root, true ) && ! isset( $said[ "{$inner}.{$inner_field}" ] ) ) {
					$said[ "{$inner}.{$inner_field}" ] = true;
					$errors[]                          = "components.{$name}: \"{$inner}\" is placed {$placed[ $inner ]} times, so its field \"{$inner_field}\" can't be editable per copy (BB stores it by the inner node, shared by the copies). Make that field's module the root of \"{$inner}\" (its node), or don't nest it.";
				}
			}
		}
		return $errors;
	}
}
