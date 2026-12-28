<?php
/**
 * Site-wide changes the agent proposes and the admin applies.
 *
 * The API only creates and changes content (templates, components, media).
 * Changes that reach the whole site (site defaults, the theme's header and
 * footer, custom modules) are stored here as proposals: the admin reviews
 * each one on Tools → BB AI Designer → Changes to apply and clicks Apply
 * (nonce and manage_options checked by NBAI_Admin), and the agent reads the
 * outcome with GET /proposals/{id}. Nothing site-wide is ever written from a
 * request of the agent.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Proposals {

	const OPTION = 'nbai_proposals';

	/** Proposals kept (pending first; done ones are dropped oldest first). */
	const MAX = 30;

	/** Kind => label for the admin. */
	public static function kinds(): array {
		return array(
			'globals'         => __( 'Site defaults (Beaver Builder Global Styles, colors, layout)', 'nubocoder-ai-designer-for-beaver-builder' ),
			'globals_restore' => __( 'Restore the previous site defaults', 'nubocoder-ai-designer-for-beaver-builder' ),
			'theme'           => __( 'Header and footer (Beaver Builder Theme)', 'nubocoder-ai-designer-for-beaver-builder' ),
			'theme_restore'   => __( 'Restore the previous header and footer', 'nubocoder-ai-designer-for-beaver-builder' ),
			'module_create'   => __( 'New custom module (Simple Module Creator)', 'nubocoder-ai-designer-for-beaver-builder' ),
			'module_update'   => __( 'Change a custom module (Simple Module Creator)', 'nubocoder-ai-designer-for-beaver-builder' ),
			'module_restore'  => __( 'Restore a custom module from its backup', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
	}

	/**
	 * Stores a proposal and answers what the agent tells the user.
	 *
	 * @param string   $kind    One of kinds().
	 * @param array    $payload What apply() needs (already checked).
	 * @param string[] $plan    What it changes, one line each, for the admin.
	 * @param string[] $fonts   Google Fonts stylesheets it would download (asks for consent).
	 * @return array The API answer.
	 */
	public static function add( string $kind, array $payload, array $plan, array $fonts = array() ): array {
		$all        = self::all();
		$id         = strtolower( wp_generate_password( 10, false ) );
		$all[ $id ] = array(
			'id'      => $id,
			'kind'    => $kind,
			'payload' => $payload,
			'plan'    => array_values( $plan ),
			'fonts'   => array_values( $fonts ),
			'status'  => 'pending',
			'created' => time(),
			'session' => NBAI_Access::session_id(),
			'result'  => null,
		);
		self::save( $all );
		NBAI_Log::add( NBAI_Log_Action::Proposal, null, 'Proposed: ' . self::kinds()[ $kind ] . " ({$id})" );
		return array(
			'proposal'  => $id,
			'status'    => 'pending',
			'changes'   => $plan,
			'apply_url' => NBAI_Admin::url( 'proposals' ),
			'note'      => 'Nothing changed yet. Site-wide changes are applied by the admin: give the user apply_url (Tools → BB AI Designer → Changes to apply) to review and click Apply, then check GET /proposals/' . $id . '.',
		);
	}

	/** @return array[] All proposals by id. */
	public static function all(): array {
		$all = get_option( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/** @return array[] Pending proposals, oldest first. */
	public static function pending(): array {
		return array_values( array_filter( self::all(), fn( $p ) => 'pending' === $p['status'] ) );
	}

	/** @return array[] { id, kind, created } of the pending ones (for GET /environment). */
	public static function pending_summary(): array {
		return array_map(
			fn( $p ) => array(
				'id'      => $p['id'],
				'kind'    => $p['kind'],
				'created' => gmdate( 'c', $p['created'] ),
			),
			self::pending()
		);
	}

	/** What the agent sees of one proposal (GET /proposals/{id}). */
	public static function public_view( array $p ): array {
		return array(
			'id'      => $p['id'],
			'kind'    => $p['kind'],
			'status'  => $p['status'],
			'changes' => $p['plan'],
			'result'  => $p['result'],
		);
	}

	/**
	 * Applies a pending proposal, as the admin (called from the admin screen
	 * after its nonce and capability checks).
	 *
	 * @param string $id       Proposal id.
	 * @param bool   $fonts_ok The admin ticked the Google Fonts download.
	 * @return string A message for the admin.
	 */
	public static function apply( string $id, bool $fonts_ok ): string {
		$p = self::get( $id );
		if ( ! $p || 'pending' !== $p['status'] ) {
			throw new RuntimeException( __( 'This change is no longer waiting to be applied.', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		try {
			$result = self::run( $p['kind'], $p['payload'], $fonts_ok );
			self::finish( $id, 'applied', $result );
			NBAI_Log::add( self::log_action( $p['kind'] ), $result['id'] ?? null, 'Applied by an admin: ' . self::kinds()[ $p['kind'] ] . " ({$id})" );
			return __( 'Applied.', 'nubocoder-ai-designer-for-beaver-builder' ) . ( ! empty( $p['fonts'] ) && ! $fonts_ok ? ' ' . __( 'The fonts were not downloaded: the pages use a fallback font until you install them.', 'nubocoder-ai-designer-for-beaver-builder' ) : '' );
		} catch ( Exception $e ) {
			self::finish( $id, 'failed', array( 'error' => $e->getMessage() ) );
			/* translators: %s: error message. */
			return sprintf( __( 'Not applied: %s', 'nubocoder-ai-designer-for-beaver-builder' ), $e->getMessage() );
		}
	}

	public static function discard( string $id ): void {
		$p = self::get( $id );
		if ( $p && 'pending' === $p['status'] ) {
			self::finish( $id, 'discarded', null );
			NBAI_Log::add( NBAI_Log_Action::Proposal, null, 'Discarded by an admin: ' . self::kinds()[ $p['kind'] ] . " ({$id})" );
		}
	}

	/** The change itself (the same code the API ran before proposals). */
	private static function run( string $kind, array $payload, bool $fonts_ok ): array {
		switch ( $kind ) {
			case 'globals':
				$g = $payload['globals'];
				if ( ! $fonts_ok ) {
					unset( $g['fonts'] );
				}
				update_option( 'nbai_globals_backup', NBAI_Globals::snapshot(), false );
				$changes = NBAI_Globals::write( $g, ! empty( $payload['replace'] ), ! empty( $payload['update_palette'] ) );
				if ( method_exists( 'FLBuilderFontFamilies', 'clear_wp_library_cache' ) ) {
					FLBuilderFontFamilies::clear_wp_library_cache(); // Fonts this write installed.
				}
				$unknown = NBAI_Fonts::unknown_in( FLBuilderGlobalStyles::get_settings( false ) );
				return array(
					'changes'  => $changes,
					'warnings' => $unknown ? array( NBAI_Fonts::warning( $unknown ) ) : array(),
				);
			case 'globals_restore':
				$snap = get_option( 'nbai_globals_backup' );
				if ( ! $snap ) {
					throw new RuntimeException( 'No saved site defaults to restore.' );
				}
				NBAI_Globals::restore( $snap );
				return array( 'restored' => true );
			case 'theme':
				self::need( NBAI_Theme_Site::available(), 'The site\'s theme is no longer the Beaver Builder Theme.' );
				$plan = NBAI_Theme_Site::plan( $payload['site'] );
				NBAI_Theme_Site::snapshot();
				try {
					NBAI_Theme_Site::write( $payload['site'] );
				} catch ( Exception $e ) {
					NBAI_Theme_Site::restore(); // Back to how it was (the snapshot just taken or the session's first).
					throw $e;
				}
				return array( 'changes' => $plan );
			case 'theme_restore':
				self::need( NBAI_Theme_Site::available(), 'The site\'s theme is no longer the Beaver Builder Theme.' );
				NBAI_Theme_Site::restore();
				return array( 'restored' => true );
			case 'module_create':
				self::need( NBAI_Smc::available(), 'Simple Module Creator is not active.' );
				$args           = $payload['args'];
				$args['status'] = 'publish';
				$saved          = NBAI_Smc::save( 0, $args );
				update_post_meta( $saved['id'], NBAI_Owner::META, 1 );
				NBAI_Backups::created( $saved['id'] );
				$m = NBAI_Smc::get( $saved['id'] );
				return array(
					'id'         => $saved['id'],
					'class_name' => $m['class_name'],
					'warnings'   => $saved['warnings'],
				);
			case 'module_update':
				self::need( NBAI_Smc::available(), 'Simple Module Creator is not active.' );
				$id     = (int) $payload['id'];
				$backup = NBAI_Backups::save( $id, 'module change' );
				try {
					$saved = NBAI_Smc::save( $id, $payload['args'] );
				} catch ( Exception $e ) {
					NBAI_Backups::drop( $backup );
					throw $e;
				}
				NBAI_Backups::done( $id );
				return array(
					'id'       => $id,
					'warnings' => $saved['warnings'],
					'backup'   => $backup ? $backup : null,
				);
			case 'module_restore':
				self::need( NBAI_Smc::available(), 'Simple Module Creator is not active.' );
				NBAI_Backups::restore( (int) $payload['id'], (int) $payload['backup'] );
				return array( 'id' => (int) $payload['id'] );
		}
		throw new RuntimeException( "Unknown change {$kind}." );
	}

	private static function need( bool $ok, string $message ): void {
		if ( ! $ok ) {
			throw new RuntimeException( $message );
		}
	}

	private static function log_action( string $kind ): NBAI_Log_Action {
		if ( 0 === strpos( $kind, 'globals' ) ) {
			return NBAI_Log_Action::Globals;
		}
		if ( 0 === strpos( $kind, 'theme' ) ) {
			return NBAI_Log_Action::Theme;
		}
		return 'module_restore' === $kind ? NBAI_Log_Action::Restore : NBAI_Log_Action::Module;
	}

	private static function finish( string $id, string $status, ?array $result ): void {
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			$all[ $id ]['status'] = $status;
			$all[ $id ]['result'] = $result;
			$all[ $id ]['done']   = time();
			self::save( $all );
		}
	}

	/** Keeps every pending one and the latest done ones, up to MAX. */
	private static function save( array $all ): void {
		$done = array_filter( $all, fn( $p ) => 'pending' !== $p['status'] );
		uasort( $done, fn( $a, $b ) => ( $b['done'] ?? 0 ) <=> ( $a['done'] ?? 0 ) );
		foreach ( array_slice( array_keys( $done ), max( 0, self::MAX - ( count( $all ) - count( $done ) ) ) ) as $old ) {
			unset( $all[ $old ] );
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Readable lines for a site defaults proposal: each group's values,
	 * flattened ("buttons.radius: 8px").
	 */
	public static function describe_globals( array $globals ): array {
		$lines = array();
		$flat  = function ( $value, string $path ) use ( &$flat, &$lines ) {
			if ( is_array( $value ) && $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
				foreach ( $value as $k => $v ) {
					$flat( $v, '' === $path ? (string) $k : "{$path}.{$k}" );
				}
				return;
			}
			$lines[] = $path . ': ' . ( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
		};
		foreach ( $globals as $group => $value ) {
			if ( 'fonts' === $group ) {
				continue; // Listed apart, with the consent.
			}
			$flat( $value, (string) $group );
		}
		return $lines;
	}
}
