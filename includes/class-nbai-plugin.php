<?php
/**
 * Bootstrap: wires the plugin's parts to WordPress. Access checks are always
 * on (they keep the plugin's Application Passwords to its API and to open
 * sessions); the API, backups, preview and the admin screen need Beaver
 * Builder.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Plugin {

	public static function init(): void {
		NBAI_Access::init();
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 20 );
	}

	/** After every plugin is loaded: Beaver Builder's classes exist, add-ons have hooked in. */
	public static function boot(): void {
		if ( ! self::bb_active() ) {
			// No API and no building; the admin screen stays (session off, log, reports) and says why.
			add_action( 'admin_notices', array( __CLASS__, 'notice_no_bb' ) );
			NBAI_Reports::init();
			if ( is_admin() ) {
				NBAI_Admin::init();
			}
			return;
		}
		NBAI_Features::boot();
		NBAI_Rest::init();
		NBAI_Backups::init();
		NBAI_Preview::init();
		NBAI_Smc::init();
		NBAI_Reports::init();
		add_action( 'before_delete_post', array( 'NBAI_Media', 'drop_thumbnail' ) );
		if ( is_admin() ) {
			NBAI_Admin::init();
		}
	}

	public static function bb_active(): bool {
		return class_exists( 'FLBuilderModel' ) && class_exists( 'FLBuilder' );
	}

	public static function notice_no_bb(): void {
		if ( ! current_user_can( 'activate_plugins' ) || NBAI_Admin::on_screen() ) {
			return; // The plugin's own screen says it in its own words.
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'NuboCoder BB AI Designer needs Beaver Builder (Lite or Pro) to be active.', 'nubocoder-ai-designer-for-beaver-builder' ) . '</p></div>';
	}
}
