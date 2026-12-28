<?php
/**
 * Proposals of site-wide changes (NBAI_Proposals): the agent checks whether
 * the admin applied them. Proposals are made by the routes that used to write
 * site-wide (PUT /globals, PUT /theme, POST /modules…); only the admin applies
 * them, in wp-admin.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Proposals_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/proposals', 'GET', 'proposals' ),
			array( '/proposals/(?P<id>[a-z0-9]+)', 'GET', 'proposal' ),
		);
	}

	/** GET /proposals: the pending ones. */
	public static function proposals(): array {
		return array(
			'pending'   => array_map( array( 'NBAI_Proposals', 'public_view' ), NBAI_Proposals::pending() ),
			'apply_url' => NBAI_Admin::url( 'proposals' ),
		);
	}

	/** GET /proposals/{id}: pending, applied (with its result), failed or discarded. */
	public static function proposal( WP_REST_Request $r ): array {
		$p = NBAI_Proposals::get( (string) $r['id'] );
		if ( ! $p ) {
			throw new NBAI_Http_Error( NBAI_Error::Missing, 'No proposal ' . sanitize_key( (string) $r['id'] ) . '.' );
		}
		return NBAI_Proposals::public_view( $p );
	}
}
