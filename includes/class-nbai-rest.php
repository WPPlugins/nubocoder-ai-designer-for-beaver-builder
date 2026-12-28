<?php
/**
 * The design API (namespace nbai/v1): registers the controllers. Add-ons add
 * theirs through `nbai_rest_controllers` (class names extending
 * NBAI_Controller).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Rest {

	const NS = 'nbai/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$controllers = apply_filters(
			'nbai_rest_controllers',
			array(
				'NBAI_Session_Controller',
				'NBAI_Templates_Controller',
				'NBAI_Components_Controller',
				'NBAI_Modules_Controller',
				'NBAI_Globals_Controller',
				'NBAI_Theme_Controller',
				'NBAI_Media_Controller',
				'NBAI_Measure_Controller',
				'NBAI_Skill_Controller',
				'NBAI_Reports_Controller',
				'NBAI_Proposals_Controller',
			)
		);
		foreach ( $controllers as $controller ) {
			if ( is_subclass_of( $controller, 'NBAI_Controller' ) ) {
				$controller::register( self::NS );
			}
		}
	}
}
