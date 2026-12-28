<?php
/**
 * Images: the design's own (multipart, images only, max 5 MB) and one generic placeholder.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Media_Controller extends NBAI_Controller {

	/** Largest upload, in bytes (5 MB). */
	const MAX_UPLOAD = 5242880;

	/** Raster images only: an SVG can carry scripts, even where a site allows SVG uploads. */
	const IMAGE_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' );

	protected static function routes(): array {
		return array(
			array( '/media', 'POST', 'media' ),
			array( '/media/placeholder', 'POST', 'placeholder' ),
		);
	}

	/** POST /media: a multipart `file` (an image, max 5 MB); optional `name` (the slug) and `alt` (the Media Library alt text). */
	public static function media( WP_REST_Request $r ) {
		$f    = self::uploaded_image( $r );
		$name = self::query( $r, 'name' );
		$name = $name ? sanitize_title( $name ) : null;
		$id   = NBAI_Media::import( $f['tmp_name'], $name, $f['name'] );
		$alt  = self::query( $r, 'alt' );
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
		NBAI_Log::add( NBAI_Log_Action::Media, $id, 'Uploaded ' . sanitize_file_name( $f['name'] ) );
		return self::media_answer( $id );
	}
	/**
	 * The request's multipart `file`, checked: a raster image of 5 MB at most.
	 *
	 * @return array The file entry (name, tmp_name, size…).
	 */
	public static function uploaded_image( WP_REST_Request $r ): array {
		$files = $r->get_file_params();
		if ( empty( $files['file']['tmp_name'] ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoFile, 'Send the image as a multipart field named "file".' );
		}
		$f = $files['file'];
		if ( (int) $f['size'] > self::MAX_UPLOAD ) {
			throw new NBAI_Http_Error( NBAI_Error::TooBig, 'Images are limited to 5 MB: use the placeholder (POST /media/placeholder) and list it in the report.' );
		}
		$check = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'] );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], self::IMAGE_TYPES, true ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NotImage, 'Only JPEG, PNG, GIF, WebP or AVIF images can be uploaded.' );
		}
		return $f;
	}
	/** POST /media/placeholder: one generic placeholder image, created once and reused. */
	public static function placeholder() {
		$id = (int) get_option( 'nbai_placeholder' );
		if ( ! $id || ! get_post( $id ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$file = wp_tempnam( 'nbai-placeholder.png' );
			$img  = imagecreatetruecolor( 1200, 800 );
			imagefill( $img, 0, 0, imagecolorallocate( $img, 226, 232, 240 ) );
			$ink = imagecolorallocate( $img, 100, 116, 139 );
			imagerectangle( $img, 0, 0, 1199, 799, $ink );
			imageline( $img, 0, 0, 1199, 799, $ink );
			imageline( $img, 0, 799, 1199, 0, $ink );
			imagestring( $img, 5, 540, 392, 'IMAGE', $ink );
			imagepng( $img, $file );
			imagedestroy( $img );
			$id = NBAI_Media::import( $file, 'nbai-placeholder', 'nbai-placeholder.png' );
			wp_delete_file( $file );
			update_option( 'nbai_placeholder', $id, false );
		}
		return self::media_answer( $id );
	}
	private static function media_answer( $id ) {
		$p = get_post( $id );
		return array(
			'id'    => $id,
			'image' => '@image:' . $p->post_name,
			'url'   => wp_get_attachment_url( $id ),
			'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}
}
