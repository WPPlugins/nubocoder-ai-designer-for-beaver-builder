<?php
/**
 * Simple Module Creator modules: read and list them (any plan; placing them in
 * templates is the IR's job); creating and changing them are proposals the
 * admin applies (NBAI_Proposals), without CSS (it goes in the site's block).
 * Only the admin deletes modules (in SMC's own screen): no delete route.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Modules_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/modules', 'GET', 'modules' ),
			array( '/modules', 'POST', 'create' ),
			array( '/modules/(?P<id>\d+)', 'GET', 'module' ),
			array( '/modules/(?P<id>\d+)', 'POST', 'update' ),
			array( '/modules/(?P<id>\d+)/backups', 'GET', 'backups' ),
			array( '/modules/(?P<id>\d+)/restore', 'POST', 'restore' ),
		);
	}

	/** GET /modules: every SMC module on the site (as env → custom_modules). */
	public static function modules() {
		self::need_smc();
		return array( 'modules' => NBAI_Smc::modules() );
	}

	/** GET /modules/{id}: one module whole (fields, front, css), plus where it is used. */
	public static function module( WP_REST_Request $r ) {
		$m            = self::find( (int) $r['id'] );
		$m['own']     = NBAI_Owner::can_edit( (int) $m['id'], NBAI_Smc::POST_TYPE );
		$m['used_on'] = NBAI_Impact::describe( NBAI_Smc::usage( $m['class_name'] ) );
		return $m;
	}

	/**
	 * POST /modules { title, fields, front, dry_run? }: a new module, proposed
	 * (the admin applies it). Its CSS goes in the site's CSS block
	 * (Additional CSS), under the module's class: this plugin sends no CSS.
	 */
	public static function create( WP_REST_Request $r ) {
		self::need_pro();
		$p      = self::params( $r, array( 'title', 'fields', 'front' ) );
		$args   = self::args( $p );
		$fields = NBAI_Smc::config_fields( $args['builder_config'] );
		if ( ! empty( $p['dry_run'] ) ) {
			return array(
				'dry_run' => true,
				'action'  => 'create',
				'fields'  => $fields,
			);
		}
		return NBAI_Proposals::add(
			'module_create',
			array( 'args' => $args ),
			array(
				'New module "' . $args['title'] . '"',
				'Fields: ' . implode( ', ', array_map( fn( $name, $type ) => "{$name} ({$type})", array_keys( $fields ), $fields ) ),
			)
		) + array( 'place' => 'Once applied, GET /proposals/{id} gives its class_name: in the IR, { "type": "<class_name>", <field>: <value>, … }.' );
	}

	/** POST /modules/{id} { title?, fields?, front?, dry_run? }: a change, proposed (the admin applies it). */
	public static function update( WP_REST_Request $r ) {
		self::need_pro();
		$id     = (int) $r['id'];
		$old    = self::editable_module( $id );
		$p      = self::params( $r, array() );
		$args   = self::args( $p );
		$impact = self::impact( $old, $args );
		if ( ! empty( $p['dry_run'] ) ) {
			return array(
				'dry_run' => true,
				'action'  => 'change',
				'impact'  => $impact,
			);
		}
		$plan = array( 'Change module ' . $old['class_name'] . ': ' . implode( ', ', array_keys( $args ) ) );
		if ( $impact['pages'] ) {
			$plan[] = 'Used on ' . count( $impact['pages'] ) . ' pages/templates: they change too';
		}
		if ( $impact['dropped'] ) {
			$plan[] = 'Values lost in those pages: ' . implode( ', ', $impact['dropped'] );
		}
		return NBAI_Proposals::add(
			'module_update',
			array(
				'id'   => $id,
				'args' => $args,
			),
			$plan
		) + array( 'impact' => $impact );
	}

	/** GET /modules/{id}/backups. */
	public static function backups( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		self::find( $id );
		return array( 'backups' => NBAI_Backups::of( $id ) );
	}

	/** POST /modules/{id}/restore { backup }: proposed (the admin applies it). */
	public static function restore( WP_REST_Request $r ) {
		self::need_pro();
		$id = (int) $r['id'];
		$m  = self::editable_module( $id );
		$p  = self::params( $r, array( 'backup' ) );
		return NBAI_Proposals::add(
			'module_restore',
			array(
				'id'     => $id,
				'backup' => (int) $p['backup'],
			),
			array( 'Module ' . $m['class_name'] . ' back to its backup ' . (int) $p['backup'] )
		);
	}

	private static function need_smc(): void {
		if ( ! NBAI_Smc::available() ) {
			throw new NBAI_Http_Error( NBAI_Error::NoSmc, 'Needs NuboCoder BB Simple Module Creator 2.1 or newer, active (API 1.x). Ask the user to install or update it.' );
		}
	}

	private static function need_pro(): void {
		self::need_smc();
	}

	private static function find( int $id ): array {
		self::need_smc();
		$m = NBAI_Smc::get( $id );
		if ( ! $m ) {
			throw new NBAI_Http_Error( NBAI_Error::Missing, "No Simple Module Creator module {$id}." );
		}
		return $m;
	}

	/** A module Claude may change (it created it, or the admin allowed it). */
	private static function editable_module( int $id ): array {
		$m = self::find( $id );
		if ( ! NBAI_Owner::can_edit( $id, NBAI_Smc::POST_TYPE ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NotAllowed, sprintf( 'Module %d is not one this plugin created or one the admin allowed (Tools → BB AI Designer → Custom modules).', $id ) );
		}
		return $m;
	}

	/** The request as SMC's args, cleaned like everything else written into layouts. */
	private static function args( array $p ): array {
		$args = array();
		if ( isset( $p['title'] ) ) {
			$args['title'] = sanitize_text_field( (string) $p['title'] );
		}
		if ( isset( $p['fields'] ) ) {
			$args['builder_config'] = NBAI_Smc::builder_config( $p['fields'] );
		}
		if ( isset( $p['front'] ) ) {
			$args['front'] = NBAI_Sanitizer::html( (string) $p['front'] );
		}
		foreach ( array( 'css', 'css_responsive' ) as $key ) {
			if ( isset( $p[ $key ] ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "{$key}: " . NBAI_Sanitizer::NO_CODE );
			}
		}
		return $args;
	}


	/**
	 * Who a change reaches: pages and templates using the module (but the
	 * templates this session made), and the fields it drops or retypes.
	 */
	private static function impact( array $old, array $args ): array {
		$session = NBAI_Access::session_id();
		$pages   = array();
		foreach ( NBAI_Smc::usage( $old['class_name'] ) as $pid ) {
			$mine = NBAI_Owner::is_own( $pid ) && '' !== $session && get_post_meta( $pid, NBAI_Backups::SESSION, true ) === $session;
			if ( ! $mine ) {
				$pages[] = $pid;
			}
		}
		$dropped = array();
		if ( isset( $args['builder_config'] ) ) {
			$before = NBAI_Smc::fields( $old['definition'] );
			$after  = NBAI_Smc::config_fields( $args['builder_config'] );
			foreach ( $before as $name => $type ) {
				if ( ! isset( $after[ $name ] ) ) {
					$dropped[] = "\"{$name}\" (removed)";
				} elseif ( $after[ $name ] !== $type ) {
					$dropped[] = "\"{$name}\" ({$type} → {$after[ $name ]})";
				}
			}
		}
		return array(
			'pages'   => NBAI_Impact::describe( $pages ),
			'dropped' => $dropped,
		);
	}
}
