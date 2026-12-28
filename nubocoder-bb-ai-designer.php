<?php
/**
 * Plugin Name:       NuboCoder AI Designer for Beaver Builder
 * Plugin URI:        https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/
 * Description:       Lets your own AI agent build a design (HTML/CSS) as Beaver Builder templates on this site, and change them later. Works with the companion Skill.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            César Siancas
 * Author URI:        https://cesarsiancas.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nubocoder-ai-designer-for-beaver-builder
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

define( 'NBAI_VERSION', '1.0.0' );
define( 'NBAI_FILE', __FILE__ );
define( 'NBAI_DIR', __DIR__ );
define( 'NBAI_SLUG', 'nubocoder-ai-designer-for-beaver-builder' );

// Classes and enums: includes/class-nbai-<name>.php (NBAI_Name).
spl_autoload_register(
	static function ( string $class_name ): void {
		if ( 0 !== strpos( $class_name, 'NBAI_' ) ) {
			return;
		}
		$file = NBAI_DIR . '/includes/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

NBAI_Plugin::init();

register_activation_hook( __FILE__, array( 'NBAI_Access', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NBAI_Access', 'deactivate' ) );
