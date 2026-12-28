<?php
/**
 * The session's own routes: what the site has (GET /environment) and closing
 * the session when the work is done (POST /session/close), and the design
 * CSS block the user pasted in Additional CSS (GET /site-css, read only).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Session_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/environment', 'GET', 'environment' ),
			array( '/session/close', 'POST', 'close' ),
			array( '/site-css', 'GET', 'site_css' ),
		);
	}

	/** GET /site-css: the design CSS block as pasted in Additional CSS (read only), to rebuild a lost local file. */
	public static function site_css(): array {
		return NBAI_Site_Css::status() + array( 'block' => NBAI_Site_Css::block() );
	}

	public static function environment(): array {
		return NBAI_Environment::report();
	}

	public static function close(): array {
		NBAI_Access::close();
		return array( 'closed' => true );
	}
}
