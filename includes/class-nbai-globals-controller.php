<?php
/**
 * Site defaults (Global Styles, global colors, Global Settings): read, a
 * proposal from the design's measurements, and write/restore as proposals the
 * admin applies (NBAI_Proposals).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Globals_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/globals', 'GET', 'globals' ),
			array( '/globals', 'PUT', 'write_globals' ),
			array( '/globals/restore', 'POST', 'restore_globals' ),
			array( '/globals/from-design', 'POST', 'globals_from_design' ),
		);
	}

	public static function globals() {
		return NBAI_Globals_Export::read();
	}
	/**
	 * PUT /globals { globals, replace?, update_palette?, dry_run? } — site-wide:
	 * checked here, then proposed; the admin applies it in wp-admin.
	 */
	public static function write_globals( WP_REST_Request $r ) {
		$p                  = self::params( $r, array( 'globals' ) );
		$g                  = $p['globals'];
		list( , , $errors ) = NBAI_Globals::to_settings( $g ); // Validates the format; writes nothing.
		if ( $errors ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, implode( "\n", $errors ) );
		}
		$palette = isset( $g['palette'] ) ? NBAI_Impact::palette( $g['palette'], ! empty( $p['update_palette'] ), true ) : array();
		$plan    = NBAI_Proposals::describe_globals( $g );
		if ( ! empty( $p['dry_run'] ) ) {
			return array(
				'dry_run' => true,
				'groups'  => array_keys( $g ),
				'palette' => $palette,
				'changes' => $plan,
				'note'    => 'Site defaults change the whole site: without dry_run this becomes a proposal the admin applies in wp-admin.',
			);
		}
		$fonts = isset( $g['fonts'] ) ? array_values( (array) $g['fonts'] ) : array();
		return NBAI_Proposals::add(
			'globals',
			array(
				'globals'        => $g,
				'replace'        => ! empty( $p['replace'] ),
				'update_palette' => ! empty( $p['update_palette'] ),
			),
			$plan,
			$fonts
		) + array( 'palette' => $palette );
	}
	/**
	 * POST /globals/from-design { desktop, phone? }: NBAIDefaults.read()
	 * results measured by the client tool → a "globals" proposal to review
	 * (nothing is written).
	 */
	public static function globals_from_design( WP_REST_Request $r ) {
		$p = self::params( $r, array( 'desktop' ) );
		$g = NBAI_Globals_Proposal::from_measurements( $p['desktop'], isset( $p['phone'] ) ? $p['phone'] : null );
		return array(
			'globals'  => $g,
			'warnings' => NBAI_Globals_Proposal::$warnings,
		);
	}
	/** POST /globals/restore: proposed, the admin applies it. */
	public static function restore_globals() {
		if ( ! get_option( 'nbai_globals_backup' ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoBackup, 'No saved site defaults to restore.' );
		}
		return NBAI_Proposals::add( 'globals_restore', array(), array( 'Site defaults back to how they were before the last applied change.' ) );
	}
}
