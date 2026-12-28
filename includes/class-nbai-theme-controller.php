<?php
/**
 * The site's header and footer from the Beaver Builder Theme (feature
 * "site-header-footer"): read; write and restore are proposals the admin
 * applies (NBAI_Proposals).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Theme_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/theme', 'GET', 'theme' ),
			array( '/theme', 'PUT', 'write_theme' ),
			array( '/theme/restore', 'POST', 'restore_theme' ),
		);
	}

	public static function theme() {
		self::need_theme();
		$state            = NBAI_Theme_Site::read();
		$state['options'] = NBAI_Theme_Site::allowed_mods();
		$state['choices'] = NBAI_Theme_Site::choices();
		return $state;
	}

	/** PUT /theme { site: { mods?, menus?, footer_columns? }, dry_run? } — site-wide: proposed, the admin applies it. */
	public static function write_theme( WP_REST_Request $r ) {
		self::need_theme();
		$p    = self::params( $r, array( 'site' ) );
		$site = NBAI_Theme_Site::check( $p['site'] );
		$plan = NBAI_Theme_Site::plan( $site );
		if ( ! empty( $p['dry_run'] ) ) {
			return array(
				'dry_run' => true,
				'changes' => $plan,
				'note'    => 'This changes the header and footer of every page on the default page template: without dry_run it becomes a proposal the admin applies in wp-admin.',
			);
		}
		return NBAI_Proposals::add( 'theme', array( 'site' => $site ), $plan );
	}

	/** POST /theme/restore: proposed, the admin applies it. */
	public static function restore_theme() {
		self::need_theme();
		if ( ! get_option( NBAI_Theme_Site::BACKUP ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoBackup, 'No saved header/footer state to restore.' );
		}
		return NBAI_Proposals::add( 'theme_restore', array(), array( 'Header and footer back to how they were before the first applied change of the session.' ) );
	}

	private static function need_theme(): void {
		if ( ! NBAI_Theme_Site::available() ) {
			throw new NBAI_Http_Error( NBAI_Error::NoTheme, 'The site\'s theme is not the Beaver Builder Theme: build the header and footer as components instead.' );
		}
	}
}
