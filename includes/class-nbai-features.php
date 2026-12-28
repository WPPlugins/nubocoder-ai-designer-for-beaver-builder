<?php
/**
 * The feature registry: every feature (free or from an add-on) registers
 * itself here instead of being switched on and off by plan checks.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Features {

	/** @var array<string, array{label: string, source: string}> */
	private static array $features = array();

	/** Lets this plugin and add-ons register their features. */
	public static function boot(): void {
		self::$features = array();
		self::add( 'build', 'Design → BB templates (IR)', 'core' );
		self::add( 'patch', 'Changes to existing templates (outline, patch)', 'core' );
		self::add( 'globals', 'Site defaults from a design', 'core' );
		self::add( 'components-insert', 'Insert existing components', 'core' );
		self::add( 'components', 'Create and change components', 'core' );
		self::add( 'custom-modules', 'Create and change Simple Module Creator modules (needs Simple Module Creator)', 'core' );
		self::add( 'site-header-footer', 'Site header and footer from the design (needs the Beaver Builder Theme)', 'core' );
		self::add( 'skill-mobile', 'Phone layout for a desktop-only design', 'core' );
		self::add( 'backup', 'Backup before each session\'s first change', 'core' );
		do_action( 'nbai_register_features' );
	}

	/** Registers a feature. Add-ons call this from `nbai_register_features`. */
	public static function add( string $id, string $label, string $source = 'core' ): void {
		self::$features[ $id ] = array(
			'label'  => $label,
			'source' => $source,
		);
	}

	public static function has( string $id ): bool {
		return isset( self::$features[ $id ] );
	}

	/** @return array id => array( 'label', 'source' ) */
	public static function all(): array {
		return self::$features;
	}
}
