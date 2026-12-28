<?php
/**
 * Backups (PLAN-PLUGIN §4): hidden copies in an internal post type, never in
 * BB's template library. One per template per design session: the state before
 * the session's first change, so an agent's fix-up passes don't push it out.
 * A template created in the session has none (undo = delete it). One kept per
 * template in the free plugin; the add-on raises the limit through
 * `nbai_backup_limit`. The oldest are pruned.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Backups {

	const TYPE  = 'nbai_backup';
	const STATE = '_nbai_state';

	/** On a template: the session that already has its backup (or created it). */
	const SESSION = '_nbai_backup_session';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
			)
		);
	}

	public static function limit() {
		return max( 1, (int) apply_filters( 'nbai_backup_limit', 1 ) );
	}

	/**
	 * Saves a template's current state before a change, unless this session
	 * already did (or created the template). A restore passes $always: it can
	 * be undone even late in a session.
	 *
	 * @return int Backup id, or 0 when none was needed.
	 */
	public static function save( $template_id, $reason = '', $always = false ) {
		$session = NBAI_Access::session_id();
		if ( ! $always && '' !== $session && get_post_meta( $template_id, self::SESSION, true ) === $session ) {
			return 0;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_parent' => $template_id,
				'post_title'  => get_the_title( $template_id ) . ( $reason ? " — before {$reason}" : '' ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
		// Layout data holds objects with any text (backslashes included): stored
		// as base64 of PHP's serialization so meta slashing can't alter it.
		update_post_meta( $id, self::STATE, base64_encode( serialize( self::current( $template_id ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return $id;
	}

	/**
	 * After the change worked: this session has its backup now; drops the
	 * backups beyond the limit (oldest first).
	 */
	public static function done( $template_id ) {
		self::created( $template_id );
		self::prune( $template_id );
	}

	/** A template or component this session created: nothing to back up in it. */
	public static function created( $template_id ) {
		$session = NBAI_Access::session_id();
		if ( '' !== $session ) {
			update_post_meta( $template_id, self::SESSION, $session );
		}
	}

	/** After the change failed: deletes its backup (0: none was taken); the older ones stay. */
	public static function drop( $backup_id ) {
		if ( $backup_id ) {
			wp_delete_post( $backup_id, true );
		}
	}

	/** @return array[] { id, date, title }, newest first. */
	public static function of( $template_id ) {
		$out = array();
		foreach ( self::posts( $template_id ) as $p ) {
			$out[] = array(
				'id'    => $p->ID,
				'date'  => $p->post_date_gmt,
				'title' => $p->post_title,
			);
		}
		return $out;
	}

	/**
	 * Puts a template back as a backup holds it. The current state is backed
	 * up first, so a restore can be undone too.
	 */
	public static function restore( $template_id, $backup_id ) {
		$b = get_post( $backup_id );
		if ( ! $b || self::TYPE !== $b->post_type || (int) $b->post_parent !== (int) $template_id ) {
			throw new RuntimeException( "Backup {$backup_id} is not a backup of template {$template_id}" );
		}
		$state = self::state( $backup_id );
		if ( ! $state ) {
			throw new RuntimeException( "Backup {$backup_id} is empty" );
		}
		$before = self::save( $template_id, 'restore', true );
		try {
			if ( NBAI_Smc::POST_TYPE === get_post_type( $template_id ) ) {
				NBAI_Smc::put( (int) $template_id, $state );
			} else {
				NBAI_Templates::put( $state, $template_id );
			}
		} catch ( Exception $e ) {
			self::drop( $before );
			throw $e;
		}
		self::done( $template_id );
	}

	/**
	 * What a backup holds (NBAI_Templates::state() of the template then).
	 * Only plain objects are revived: BB's layout data is stdClass throughout.
	 *
	 * @return array|null
	 */
	public static function state( $backup_id ) {
		$raw   = base64_decode( (string) get_post_meta( $backup_id, self::STATE, true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$state = false === $raw ? false : unserialize( $raw, array( 'allowed_classes' => array( 'stdClass' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return is_array( $state ) ? $state : null;
	}

	private static function posts( $template_id ) {
		return get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'post_parent'    => $template_id,
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
	}

	/** What to keep: a template's layout state, or an SMC module's snapshot. */
	private static function current( $id ) {
		return NBAI_Smc::POST_TYPE === get_post_type( $id ) ? NBAI_Smc::snapshot( (int) $id ) : NBAI_Templates::state( $id );
	}

	private static function prune( $template_id ) {
		foreach ( array_slice( self::posts( $template_id ), self::limit() ) as $old ) {
			wp_delete_post( $old->ID, true );
		}
	}

	/** @return int Backups of all templates. */
	public static function count() {
		return (int) wp_count_posts( self::TYPE )->private;
	}

	/** Deletes every backup of every template (Cleanup tab). @return int Backups deleted. */
	public static function clear_all() {
		$n = 0;
		do {
			$ids = get_posts(
				array(
					'post_type'      => self::TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 100,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				$n += wp_delete_post( $id, true ) ? 1 : 0;
			}
		} while ( $ids );
		return $n;
	}
}
