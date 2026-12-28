<?php
/**
 * Comparing measurements (taken by the client tools in the user's browser) and BB's settings schema per node type.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Measure_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/compare', 'POST', 'compare' ),
			array( '/schema/(?P<type>[a-z0-9_-]+)', 'GET', 'schema' ),
		);
	}

	/**
	 * POST /compare { design, page, tolerance?, max? }: both are
	 * NBAIMeasure.fingerprint() results ({ height, items }) taken at the same
	 * width by the client tools.
	 */
	public static function compare( WP_REST_Request $r ) {
		$p         = self::params( $r, array( 'design', 'page' ) );
		$tolerance = isset( $p['tolerance'] ) ? (int) $p['tolerance'] : 2;
		$diff      = NBAI_Match::diff(
			array(
				'design' => $p['design'],
				'page'   => $p['page'],
			),
			$tolerance
		);
		$width     = isset( $p['width'] ) ? (int) $p['width'] : 0;
		return array(
			'summary' => NBAI_Match::summary( $diff, $width, $tolerance ),
			'lines'   => NBAI_Match::brief( $diff, isset( $p['max'] ) ? (int) $p['max'] : 25, $tolerance ),
			'counts'  => array_intersect_key( $diff, array_flip( array( 'ok', 'off', 'missing', 'extra', 'max_delta', 'height_design', 'height_page' ) ) ) + array( 'moved' => NBAI_Match::moved_count( $diff, $tolerance ) ),
		);
	}
	/** GET /schema/{type}: a node's BB settings (row, column or a module type): key → type/options/default. */
	public static function schema( WP_REST_Request $r ) {
		$all = NBAI_Schema::all();
		if ( ! isset( $all[ $r['type'] ] ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoType, 'No such node type. Types: ' . implode( ', ', array_keys( $all ) ) );
		}
		return $all[ $r['type'] ];
	}
}
