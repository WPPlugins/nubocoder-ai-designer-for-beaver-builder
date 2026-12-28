<?php
/**
 * Templates: validate IR, build, rewrite, delete; read (outline, export); change (patch); preview, backups, restore, description.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Templates_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/validate', 'POST', 'validate' ),
			array( '/templates', 'GET', 'templates' ),
			array( '/templates', 'POST', 'create' ),
			array( '/templates/(?P<id>\d+)', 'PUT', 'rewrite' ),
			array( '/templates/(?P<id>\d+)', 'DELETE', 'delete' ),
			array( '/templates/(?P<id>\d+)/outline', 'GET', 'outline' ),
			array( '/templates/(?P<id>\d+)/export', 'GET', 'export' ),
			array( '/templates/(?P<id>\d+)/patch', 'POST', 'patch' ),
			array( '/templates/(?P<id>\d+)/preview', 'GET', 'preview' ),
			array( '/templates/(?P<id>\d+)/backups', 'GET', 'backups' ),
			array( '/templates/(?P<id>\d+)/restore', 'POST', 'restore' ),
			array( '/templates/(?P<id>\d+)/describe', 'POST', 'describe' ),
			array( '/templates/(?P<id>\d+)/thumbnail', 'POST', 'thumbnail' ),
		);
	}

	public static function validate( WP_REST_Request $r ) {
		$p                       = self::params( $r, array( 'ir' ) );
		list( $tree, $warnings ) = self::expand( $p['ir'] );
		$as                      = isset( $p['as'] ) ? $p['as'] : 'layout';
		self::fits( $as, $tree );
		return array(
			'valid'    => true,
			'warnings' => $warnings,
		);
	}
	public static function templates() {
		return NBAI_Owner::editable();
	}
	/** POST /templates { ir, as, title, description, dry_run, confirm, update_palette } */
	public static function create( WP_REST_Request $r ) {
		return self::write( $r, 0 );
	}
	/** PUT /templates/{id}: rewrites a plain template the plugin created (same type). */
	public static function rewrite( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		self::editable( $id );
		return self::write( $r, $id );
	}
	private static function write( WP_REST_Request $r, $post_id ) {
		$p                       = self::params( $r, array( 'ir' ) );
		$as                      = isset( $p['as'] ) ? $p['as'] : 'layout';
		$dry                     = ! empty( $p['dry_run'] );
		$ir                      = $p['ir'];
		list( $tree, $warnings ) = self::expand( $ir );
		self::fits( $as, $tree );
		if ( $post_id ) {
			$error = NBAI_Templates::can_rewrite( $post_id, $as );
			if ( $error ) {
				throw new NBAI_Http_Error( NBAI_Error::NotRewritable, $error . ' (change it with a patch instead).' );
			}
		}
		$components = isset( $tree['components'] ) ? $tree['components'] : array();
		$impact     = NBAI_Impact::components( $components, ! empty( $p['confirm'] ), (int) $post_id );
		$palette    = isset( $ir['palette'] ) ? NBAI_Impact::palette( $ir['palette'], ! empty( $p['update_palette'] ), ! empty( $p['confirm'] ) ) : array();
		$title      = isset( $p['title'] ) ? sanitize_text_field( $p['title'] ) : ( isset( $tree['title'] ) ? $tree['title'] : ( $post_id ? get_the_title( $post_id ) : 'Design' ) );
		if ( $dry ) {
			return array(
				'dry_run'    => true,
				'would'      => $post_id ? "rewrite {$as} template {$post_id}" : "create {$as} template \"{$title}\"",
				'components' => $impact,
				'palette'    => $palette,
				'warnings'   => $warnings,
			);
		}

		$backup = $post_id ? NBAI_Backups::save( $post_id, 'rewrite' ) : 0;
		// A failed step undoes the earlier ones: no components or template half written.
		$undo = new NBAI_Undo();
		try {
			$undo->palette();
			$changes = isset( $ir['palette'] ) ? NBAI_Global_Colors::ensure_palette( $ir['palette'], ! empty( $p['update_palette'] ) ) : array();
			$written = NBAI_Impact::write_components( $components, $undo );
			$id      = NBAI_Templates::write( $post_id, $as, $tree, $title, $undo );
		} catch ( Throwable $e ) {
			$undo->rollback();
			NBAI_Backups::drop( $backup );
			throw $e;
		}
		NBAI_Owner::label( $id, isset( $p['description'] ) ? $p['description'] : null );
		if ( $post_id ) {
			NBAI_Backups::done( $post_id );
		}
		NBAI_Log::add( $post_id ? NBAI_Log_Action::Rewrite : NBAI_Log_Action::Build, $id, sprintf( '%s %s template "%s"%s%s', $post_id ? 'Rewrote' : 'Built', $as, $title, $written ? '; components ' . implode( ', ', array_keys( $written ) ) : '', $changes ? '; colors ' . implode( ', ', $changes ) : '' ) );
		return array(
			'id'         => $id,
			'title'      => get_the_title( $id ),
			'type'       => $as,
			'preview'    => NBAI_Preview::url( $id ),
			'components' => $written,
			'palette'    => $changes,
			'backup'     => $backup ? $backup : null,
			'warnings'   => $warnings,
		);
	}
	public static function delete( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( ! NBAI_Owner::is_own( $id ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NotAllowed, "Only templates this plugin created can be deleted ({$id} isn't)." );
		}
		if ( get_post_meta( $id, NBAI_Components::META, true ) && NBAI_Impact::using( $id ) ) {
			throw new NBAI_Http_Error( NBAI_Error::InUse, 'This component is used on pages; it is not deleted.' );
		}
		$title = get_the_title( $id );
		wp_trash_post( $id );
		NBAI_Log::add( NBAI_Log_Action::Delete, $id, "Moved \"{$title}\" to the trash" );
		return array( 'trashed' => $id );
	}
	/** POST /templates/{id}/thumbnail: multipart `file` (a shot of the preview) → the template's thumbnail in BB's Saved templates. */
	public static function thumbnail( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		self::editable( $id );
		$f     = NBAI_Media_Controller::uploaded_image( $r );
		$thumb = NBAI_Media::set_thumbnail( $id, $f['tmp_name'], sanitize_file_name( $f['name'] ) );
		NBAI_Log::add( NBAI_Log_Action::Media, $id, 'Thumbnail for "' . get_the_title( $id ) . '"' );
		return array(
			'id'        => $id,
			'thumbnail' => $thumb,
			'url'       => wp_get_attachment_image_url( $thumb, 'medium_large' ),
		);
	}
	public static function outline( WP_REST_Request $r ) {
		$id = self::readable( (int) $r['id'] );
		return array(
			'lines' => NBAI_Layout_Tree::outline( $id, self::query( $r, 'at' ), $r['depth'] ? absint( $r['depth'] ) : null, self::query( $r, 'grep' ) ),
		);
	}
	public static function export( WP_REST_Request $r ) {
		$id = self::readable( (int) $r['id'] );
		$at = self::query( $r, 'at' );
		if ( $at ) {
			$data = FLBuilderModel::get_layout_data( 'published', $id );
			return NBAI_Export::node_of( $id, NBAI_Layout_Tree::resolve( $at, $data ), 'published' );
		}
		return NBAI_Export::post( $id, 'published' );
	}
	/** POST /templates/{id}/patch { patch: { ops, components?, palette? }, dry_run, confirm } */
	public static function patch( WP_REST_Request $r ) {
		$id   = (int) $r['id'];
		$p    = self::params( $r, array( 'patch' ) );
		$file = $p['patch'];
		self::editable( $id );
		$patch  = new NBAI_Patch( $file );
		$errors = $patch->validate();
		if ( $errors ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, implode( "\n", $errors ), array( 'errors' => $errors ) );
		}
		$impact = isset( $file['components'] ) ? NBAI_Impact::components( $file['components'], ! empty( $p['confirm'] ), $id ) : array();
		if ( ! empty( $p['dry_run'] ) ) {
			// The operations run on an in-memory copy: a target not found or
			// ambiguous, or an operation a node refuses, fails here too.
			try {
				$patch->apply( $id, true );
			} catch ( Exception $e ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, $e->getMessage() . ' (dry run: nothing was changed)' );
			}
			$ops = isset( $file['ops'] ) ? count( $file['ops'] ) : 0;
			return array(
				'dry_run'    => true,
				'would'      => sprintf( 'apply %d operations to template %d', $ops, $id ),
				'checked'    => empty( $file['components'] ) ? 'every operation ran on a copy' : 'operations not run: the patch also writes components',
				'components' => $impact,
			);
		}
		$backup = NBAI_Backups::save( $id, 'patch' );
		$undo   = new NBAI_Undo();
		try {
			if ( isset( $file['palette'] ) ) {
				$undo->palette();
				NBAI_Global_Colors::ensure_palette( $file['palette'], false );
			}
			$patch->apply( $id, false, $undo );
		} catch ( Throwable $e ) {
			// The template is saved only if every operation ran; components were written first.
			$undo->rollback();
			NBAI_Backups::drop( $backup );
			throw new NBAI_Http_Error( NBAI_Error::Failed, $e->getMessage() . ' The template was not changed.', array( 'log' => $patch->log ) );
		}
		NBAI_Backups::done( $id );
		NBAI_Log::add( NBAI_Log_Action::Patch, $id, implode( '; ', $patch->log ) );
		$unknown = NBAI_Fonts::unknown_in( FLBuilderModel::get_layout_data( 'published', $id ) );
		return array(
			'id'       => $id,
			'log'      => $patch->log,
			'backup'   => $backup ? $backup : null,
			'preview'  => NBAI_Preview::url( $id ),
			'warnings' => $unknown ? array( NBAI_Fonts::warning( $unknown ) ) : array(),
		);
	}
	public static function preview( WP_REST_Request $r ) {
		$id = self::readable( (int) $r['id'] );
		return array(
			'url'           => NBAI_Preview::url( $id ),
			'measure'       => NBAI_Preview::url( $id, array( 'measure' => 1 ) ),
			'type'          => FLBuilderModel::get_user_template_type( $id ), // layout, row, column, module.
			// Named in the layout but unknown to BB (it writes no CSS for them): for client-side measuring.
			'unknown_fonts' => NBAI_Fonts::unknown_in( FLBuilderModel::get_layout_data( 'published', $id ) ),
			'note'          => 'Valid while this design session is open.',
		);
	}
	public static function backups( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		self::editable( $id );
		return array_map(
			function ( $b ) {
				$b['preview'] = NBAI_Preview::url( $b['id'] );
				return $b;
			},
			NBAI_Backups::of( $id )
		);
	}
	/** POST /templates/{id}/restore { backup }: the current state is backed up first. */
	public static function restore( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		self::editable( $id );
		$p = self::params( $r, array( 'backup' ) );
		NBAI_Backups::restore( $id, (int) $p['backup'] );
		NBAI_Log::add( NBAI_Log_Action::Restore, $id, 'Restored from backup ' . (int) $p['backup'] );
		return array(
			'id'      => $id,
			'preview' => NBAI_Preview::url( $id ),
		);
	}
	/** POST /templates/{id}/describe { description }: what the template is, for later sessions. */
	public static function describe( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		self::editable( $id );
		$p = self::params( $r, array( 'description' ) );
		NBAI_Owner::label( $id, $p['description'] );
		return NBAI_Owner::summary( get_post( $id ) );
	}
}
