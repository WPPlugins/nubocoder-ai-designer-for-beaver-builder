<?php
/**
 * Imports images into the media library, marked as the plugin's content.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Media {

	/**
	 * Imports a local file (an upload's temp file, or one this plugin made)
	 * into the media library, marked as the plugin's content. No URLs: the
	 * plugin never fetches images from addresses given to it.
	 *
	 * @return int Attachment id.
	 */
	public static function import( $source, $name = null, $filename = null ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( ! is_file( $source ) ) {
			throw new RuntimeException( 'Image file not found.' );
		}
		// media_handle_sideload() moves the file; work on a copy.
		$tmp = wp_tempnam( basename( $source ) );
		copy( $source, $tmp );

		$filename = sanitize_file_name( $filename ? $filename : basename( $source ) );
		$id       = media_handle_sideload(
			array(
				'name'     => $filename,
				'tmp_name' => $tmp,
			),
			0,
			$name
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( "Import failed for {$filename}: " . $id->get_error_message() );
		}
		if ( $name ) {
			wp_update_post(
				array(
					'ID'        => $id,
					'post_name' => $name,
				)
			);
		}
		NBAI_Owner::mark( $id );
		return (int) $id;
	}

	/** Marks an attachment as the thumbnail the plugin made for a template. */
	const THUMB_OF = '_nbai_thumbnail_of';

	/**
	 * Sets a template's featured image (BB shows it in its Saved templates)
	 * from an image file; the thumbnail the plugin made before is deleted.
	 *
	 * @return int Attachment id.
	 */
	public static function set_thumbnail( int $template_id, string $file, string $filename ): int {
		$old = (int) get_post_thumbnail_id( $template_id );
		$id  = self::import( $file, 'nbai-thumbnail-' . $template_id, $filename );
		update_post_meta( $id, self::THUMB_OF, $template_id );
		set_post_thumbnail( $template_id, $id );
		if ( $old && (int) get_post_meta( $old, self::THUMB_OF, true ) === $template_id ) {
			wp_delete_attachment( $old, true );
		}
		return $id;
	}

	/** A template deleted for good: its plugin-made thumbnail goes too (before_delete_post). */
	public static function drop_thumbnail( $post_id ) {
		if ( 'fl-builder-template' !== get_post_type( $post_id ) ) {
			return;
		}
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb && (int) get_post_meta( $thumb, self::THUMB_OF, true ) === (int) $post_id ) {
			wp_delete_attachment( $thumb, true );
		}
	}
}
