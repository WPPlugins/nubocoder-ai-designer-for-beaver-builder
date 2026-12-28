<?php
/**
 * Skill chapters and client tools: the plugin's own (skill/*.md) and those
 * other code adds (`nbai_skill_chapters`, `nbai_skill_files`).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Skill_Controller extends NBAI_Controller {

	protected static function routes(): array {
		return array(
			array( '/skill', 'GET', 'chapters' ),
			array( '/skill/(?P<name>[a-z0-9_-]+)', 'GET', 'chapter' ),
			array( '/skill/file/(?P<name>[a-z0-9_.-]+)', 'GET', 'skill_file' ),
		);
	}

	/** @return array name => array( 'title', 'file' ) */
	private static function chapter_list() {
		$own = array(
			'mobile' => array(
				'title' => 'Phone layout for a desktop-only design',
				'file'  => NBAI_DIR . '/skill/mobile.md',
			),
		);
		return (array) apply_filters( 'nbai_skill_chapters', $own );
	}
	public static function chapters() {
		return array_map(
			function ( $c ) {
				return $c['title'];
			},
			self::chapter_list()
		);
	}
	public static function chapter( WP_REST_Request $r ) {
		$list = self::chapter_list();
		if ( ! isset( $list[ $r['name'] ] ) || ! is_readable( $list[ $r['name'] ]['file'] ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoChapter, 'No such chapter on this site.' );
		}
		return array(
			'name' => $r['name'],
			'text' => file_get_contents( $list[ $r['name'] ]['file'] ), // phpcs:ignore WordPress.WP.AlternativeFunctions
		);
	}
	/** GET /skill/file/{name}: a client tool a chapter needs (registered by add-ons through `nbai_skill_files`). */
	public static function skill_file( WP_REST_Request $r ) {
		$files = (array) apply_filters( 'nbai_skill_files', array() );
		if ( ! isset( $files[ $r['name'] ] ) || ! is_readable( $files[ $r['name'] ] ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoFile, 'No such tool on this site.' );
		}
		return array(
			'name' => $r['name'],
			'text' => file_get_contents( $files[ $r['name'] ] ), // phpcs:ignore WordPress.WP.AlternativeFunctions
		);
	}
}
