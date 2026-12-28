<?php
/**
 * Uninstall: removes what the plugin added to the site's settings: the
 * session, the log, the proposals, the backups, the reports data. Templates
 * it created stay (they are the user's content now), as do uploaded images.
 * Application Passwords are the user's own (approved on WordPress's screen,
 * revoked on their profile): the plugin doesn't touch them, so the Session
 * tab and the readme ask the user to revoke them before deactivating.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'nbai_reports', 'nbai_reports_pending', 'nbai_reports_history', 'nbai_reports_notify', 'nbai_reports_state', 'nbai_reports_consents', 'nbai_session', 'nbai_log', 'nbai_globals_backup', 'nbai_theme_backup', 'nbai_proposals', 'nbai_placeholder', 'nbai_pro_backups' ) as $nbai_option ) {
	delete_option( $nbai_option );
}
foreach ( get_posts(
	array(
		'post_type'      => 'nbai_backup',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
) as $nbai_backup ) {
	wp_delete_post( $nbai_backup, true );
}
delete_post_meta_by_key( '_nbai_backup_session' );
// Permissions given to Claude on templates and custom modules end with the plugin.
delete_post_meta_by_key( '_nbai_allowed' );
wp_clear_scheduled_hook( 'nbai_cleanup' );
wp_clear_scheduled_hook( 'nbai_reports_send' );
