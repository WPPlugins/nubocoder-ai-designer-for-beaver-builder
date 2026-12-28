<?php
/**
 * An API error raised inside a handler: an NBAI_Error code, a message and
 * extra data for the answer (validation errors, what a confirm would change…).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Http_Error extends Exception {

	public function __construct( public readonly NBAI_Error $error, string $message, public readonly array $data = array() ) {
		parent::__construct( $message );
	}

	public function to_wp_error(): WP_Error {
		return new WP_Error( $this->error->value, $this->getMessage(), array_merge( array( 'status' => $this->error->status() ), $this->data ) );
	}
}
