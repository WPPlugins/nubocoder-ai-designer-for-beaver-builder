<?php
/**
 * What a change reaches beyond one template, before it is made: components
 * that other pages and templates use, global colors whose value changes. Stops
 * with `nbai_confirm` (the user must agree) or `nbai_pro` (components need the
 * add-on); writes components once allowed.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Impact {

	/**
	 * What writing these components would do; stops for a confirm when a
	 * changed component is used on other pages.
	 *
	 * @param array $components IR components by name.
	 * @param bool  $confirmed  The user agreed.
	 * @param int   $self       The template being written: its own use of a
	 *                          component doesn't need a confirm.
	 * @return array[] { name, action, pages, dropped }
	 */
	public static function components( array $components, bool $confirmed, int $self = 0 ): array {
		if ( ! $components ) {
			return array();
		}
		$out   = array();
		$asked = array();
		// The template being written and the components written with it
		// (one placed inside another) don't count as other users.
		$own = array_filter( array( $self ) );
		foreach ( array_keys( $components ) as $name ) {
			$own[] = (int) NBAI_Components::find( $name );
		}
		foreach ( array_keys( $components ) as $name ) {
			$existing = NBAI_Components::find( $name );
			$pages    = $existing ? self::using( $existing, $own ) : array();
			$dropped  = $existing ? self::dropped_fields( $existing, (array) $components[ $name ] ) : array();
			$out[]    = array(
				'name'    => $name,
				'action'  => $existing ? 'change' : 'create',
				'pages'   => $pages,
				'dropped' => $dropped,
			);
			if ( $pages ) {
				$asked[] = $name . ' (' . count( $pages ) . ' pages/templates' . ( $dropped ? '; their values of ' . implode( ', ', $dropped ) . ' are lost' : '' ) . ')';
			}
		}
		if ( $asked && ! $confirmed ) {
			throw new NBAI_Http_Error( NBAI_Error::Confirm, 'These components already exist on the site and other pages or templates use them: ' . implode( ', ', $asked ) . '. Writing them changes those too. For a new component, choose a name that isn\'t in env → components; to change the existing one, ask the user, then send confirm: true.', array( 'components' => $out ) );
		}
		return $out;
	}

	/**
	 * Fields of a component that a new definition removes or points at another
	 * setting: the values its instances stored for them are dropped.
	 *
	 * @param int   $component_id The existing component.
	 * @param array $definition   Its new definition (IR or expanded: both carry "editable").
	 * @return string[] e.g. "badge" (removed), "title" (heading → text).
	 */
	private static function dropped_fields( int $component_id, array $definition ): array {
		$after = array();
		self::editable_maps( $definition, $after );
		$out = array();
		foreach ( NBAI_Components::fields( $component_id ) as $field => $f ) {
			if ( 'margin' === $field ) {
				continue; // Every module root has it.
			}
			if ( ! array_key_exists( $field, $after ) ) {
				$out[] = "\"{$field}\" (removed)";
			} elseif ( is_string( $after[ $field ] ) && $after[ $field ] !== $f['setting'] ) {
				$out[] = "\"{$field}\" ({$f['setting']} → {$after[ $field ]})";
			}
		}
		return $out;
	}

	/**
	 * Every "editable" map in a definition: field => setting (null for a
	 * field passed on from a nested component: it names that component's field).
	 */
	private static function editable_maps( array $node, array &$fields ): void {
		foreach ( $node as $key => $value ) {
			if ( 'editable' === $key && is_array( $value ) ) {
				$fields += isset( $node['component'] ) ? array_fill_keys( array_keys( $value ), null ) : $value;
			} elseif ( is_array( $value ) ) {
				self::editable_maps( $value, $fields );
			}
		}
	}

	/** Pages and templates using a component, but $except: { id, title, type }. */
	public static function using( int $component_id, $except = array() ): array {
		$except = array_map( 'intval', (array) $except );
		$ids    = array_filter(
			array_keys( NBAI_Components::usage( $component_id ) ),
			function ( $id ) use ( $except ) {
				return ! in_array( (int) $id, $except, true );
			}
		);
		return self::describe( $ids );
	}

	/**
	 * Posts as the API lists them: { id, title, type } ("template" for BB templates).
	 *
	 * @param int[] $ids
	 * @return array[]
	 */
	public static function describe( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'    => $id,
				'title' => get_the_title( $id ),
				'type'  => 'fl-builder-template' === get_post_type( $id ) ? 'template' : get_post_type( $id ),
			);
		}
		return $out;
	}
	/**
	 * What a palette would change; a new value for an existing global color
	 * changes the whole site and needs update_palette + confirm.
	 *
	 * @return string[]
	 */
	public static function palette( $palette, $update, $confirmed ) {
		$wanted  = NBAI_Global_Colors::palette_colors( $palette );
		$current = array();
		foreach ( (array) FLBuilderGlobalStyles::get_settings( false )->colors as $c ) {
			if ( isset( $c['label'] ) ) {
				$current[ FLBuilderGlobalStyles::label_to_key( $c['label'] ) ] = strtolower( ltrim( $c['color'], '#' ) );
			}
		}
		$out     = array();
		$clashes = array();
		foreach ( $wanted as $label => $color ) {
			$key = FLBuilderGlobalStyles::label_to_key( $label );
			if ( ! isset( $current[ $key ] ) ) {
				$out[] = "{$label}: added #{$color}";
			} elseif ( strtolower( $color ) !== $current[ $key ] ) {
				$out[]     = "{$label}: #{$current[ $key ]} → #{$color} (site-wide)";
				$clashes[] = $label;
			}
		}
		if ( $clashes && ! $update ) {
			throw new NBAI_Http_Error( NBAI_Error::Palette, 'These global colors exist with another value: ' . implode( ', ', $clashes ) . '. Rename them, or send update_palette to change them site-wide' . ( $confirmed ? ' (part of the proposal: the admin sees each color before applying it).' : ' + confirm (after the user agrees).' ), array( 'palette' => $out ) );
		}
		if ( $clashes && ! $confirmed ) {
			throw new NBAI_Http_Error( NBAI_Error::Confirm, 'Changing a global color changes every page that uses it: ask the user, then send confirm: true.', array( 'palette' => $out ) );
		}
		return $out;
	}
	/**
	 * Writes the components an IR defines, each existing one backed up first
	 * (once per session, as a direct component change is).
	 *
	 * @param array          $components IR components by name.
	 * @param NBAI_Undo|null $undo       Notes their state first, for the write's undo.
	 * @return int[] name => template post id
	 */
	public static function write_components( array $components, ?NBAI_Undo $undo = null ) {
		if ( $undo ) {
			$undo->components( array_keys( $components ) );
		}
		$backups = array();
		foreach ( array_keys( $components ) as $name ) {
			$existing = NBAI_Components::find( $name );
			if ( $existing ) {
				$backups[ $existing ] = NBAI_Backups::save( $existing, 'component change' );
			}
		}
		$written = array();
		try {
			foreach ( NBAI_Components::order( $components ) as $name ) {
				$written[ $name ] = NBAI_Components::write( $name, $components[ $name ] );
				NBAI_Owner::label( $written[ $name ] );
			}
		} catch ( Throwable $e ) {
			array_map( array( 'NBAI_Backups', 'drop' ), $backups );
			throw $e;
		}
		array_map( array( 'NBAI_Backups', 'done' ), array_keys( $backups ) );
		return $written;
	}
}
