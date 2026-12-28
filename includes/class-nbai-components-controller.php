<?php
/**
 * Components: read one as IR (any plan); write or change them (a change reaching other pages or templates needs confirm).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Components_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/components/(?P<name>[a-z0-9_-]+)', 'GET', 'component' ),
			array( '/components', 'POST', 'components' ),
		);
	}

	/** GET /components/{name}: a component's definition as IR (reading is free). */
	public static function component( WP_REST_Request $r ) {
		return array( 'components' => array( $r['name'] => NBAI_Components::definition( $r['name'] ) ) );
	}
	/** POST /components { components: {...}, dry_run, confirm }: write or change components. */
	public static function components( WP_REST_Request $r ) {
		$p      = self::params( $r, array( 'components' ) );
		$file   = array( 'components' => $p['components'] );
		$patch  = new NBAI_Patch( $file );
		$errors = $patch->validate();
		if ( $errors ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, implode( "\n", $errors ), array( 'errors' => $errors ) );
		}
		$impact = NBAI_Impact::components( $p['components'], ! empty( $p['confirm'] ) );
		if ( ! empty( $p['dry_run'] ) ) {
			return array(
				'dry_run'    => true,
				'components' => $impact,
			);
		}
		$backups = array();
		foreach ( array_keys( $p['components'] ) as $name ) {
			$existing = NBAI_Components::find( $name );
			if ( $existing ) {
				$backups[ $existing ] = NBAI_Backups::save( $existing, 'component change' );
			}
		}
		$undo = new NBAI_Undo();
		try {
			$patch->apply( 0, false, $undo );
		} catch ( Throwable $e ) {
			$undo->rollback();
			array_map( array( 'NBAI_Backups', 'drop' ), $backups );
			throw $e;
		}
		array_map( array( 'NBAI_Backups', 'done' ), array_keys( $backups ) );
		foreach ( array_keys( $p['components'] ) as $name ) {
			NBAI_Owner::label( NBAI_Components::find( $name ) );
		}
		NBAI_Log::add( NBAI_Log_Action::Components, null, 'Wrote components ' . implode( ', ', array_keys( $p['components'] ) ) );
		return array(
			'components' => $impact,
			'log'        => $patch->log,
		);
	}
}
