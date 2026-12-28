<?php
/**
 * POST /feedback: the agent adds a problem or an improvement to the site's
 * weekly report (only if the admin opted in; NBAI_Reports).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Reports_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/feedback', 'POST', 'feedback' ),
		);
	}

	/** POST /feedback { kind: problem|improvement, text } */
	public static function feedback( WP_REST_Request $r ) {
		$p = self::params( $r, array( 'kind', 'text' ) );
		try {
			$queued = NBAI_Reports::add( (string) $p['kind'], (string) $p['text'] );
		} catch ( InvalidArgumentException $e ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, $e->getMessage() );
		}
		return $queued
			? array(
				'queued' => true,
				'note'   => 'Added to this site\'s weekly report.',
			)
			: array(
				'queued' => false,
				'note'   => 'Reports are off on this site: nothing was kept. The admin can turn them on in Tools → BB AI Designer → Reports.',
			);
	}
}
