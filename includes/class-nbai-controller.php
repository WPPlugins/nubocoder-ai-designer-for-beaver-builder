<?php
/**
 * Base of the API's controllers (namespace nbai/v1): each declares its routes
 * and handlers; this registers them behind the design-session check, turns
 * errors into short answers, and holds the checks they share.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

abstract class NBAI_Controller {

	/**
	 * The controller's routes.
	 *
	 * @return array[] Each: array( path, HTTP method, handler method name ).
	 */
	abstract protected static function routes(): array;

	/** Registers the routes; every one needs an open design session. */
	public static function register( string $ns ): void {
		foreach ( static::routes() as list( $path, $method, $handler ) ) {
			register_rest_route(
				$ns,
				$path,
				array(
					'methods'             => $method,
					'callback'            => static::guard( $handler ),
					'permission_callback' => array( 'NBAI_Access', 'check' ),
				)
			);
		}
	}

	/** Runs a handler; failures become one-line API errors, never a PHP error page. */
	protected static function guard( string $handler ): callable {
		$class = static::class;
		return static function ( WP_REST_Request $r ) use ( $class, $handler ) {
			try {
				return rest_ensure_response( call_user_func( array( $class, $handler ), $r ) );
			} catch ( NBAI_Http_Error $e ) {
				return new WP_Error( $e->error->value, self::words( $e->getMessage() ), array_merge( array( 'status' => $e->error->status() ), $e->data ) );
			} catch ( Exception $e ) {
				return new WP_Error( NBAI_Error::Failed->value, self::words( $e->getMessage() ), array( 'status' => NBAI_Error::Failed->status() ) );
			} catch ( Error $e ) {
				// A bug, not bad input: a short answer, the details in the PHP log.
				error_log( 'NuboCoder BB AI Designer: ' . $e ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
				NBAI_Reports::error( $r->get_route(), $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' );
				return new WP_Error( NBAI_Error::Internal->value, 'Internal error.', array( 'status' => NBAI_Error::Internal->status() ) );
			}
		};
	}

	/**
	 * The JSON body, with the required keys checked. Whatever will be written
	 * into templates (an IR, a patch, components) is cleaned here, in one place
	 * for every controller (NBAI_Sanitizer).
	 */
	protected static function params( WP_REST_Request $r, array $required ): array {
		$p = $r->get_json_params();
		$p = is_array( $p ) ? $p : array();
		foreach ( $required as $key ) {
			if ( ! isset( $p[ $key ] ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Missing, "Missing \"{$key}\" in the JSON body." );
			}
		}
		foreach ( array( 'ir', 'patch', 'components' ) as $key ) {
			if ( isset( $p[ $key ] ) ) {
				NBAI_Sanitizer::refuse_code( $p[ $key ], $key );
				$p[ $key ] = NBAI_Sanitizer::clean( $p[ $key ] );
			}
		}
		return $p;
	}
	/** @return array { tree, warnings } */
	protected static function expand( $ir ) {
		if ( ! is_array( $ir ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"ir" must be an object.' );
		}
		$x    = new NBAI_Ir();
		$tree = $x->expand( $ir );
		if ( $x->errors ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, count( $x->errors ) . ' errors in the IR; nothing was written.', array( 'errors' => $x->errors ) );
		}
		$unknown = NBAI_Fonts::unknown_in( $tree );
		return array( $tree, $unknown ? array_merge( $x->warnings, array( NBAI_Fonts::warning( $unknown ) ) ) : $x->warnings );
	}
	protected static function fits( $type, array $tree ) {
		if ( ! NBAI_Template_Type::tryFrom( (string) $type ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"as" must be one of: ' . implode( ', ', NBAI_Template_Type::values() ) );
		}
		$error = NBAI_Templates::check( $type, $tree );
		if ( $error ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, $error );
		}
	}
	protected static function editable( $id ) {
		$ok = NBAI_Owner::check( $id );
		if ( is_wp_error( $ok ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NotAllowed, $ok->get_error_message() );
		}
		return $id;
	}
	/** Any BB template can be read (to reuse it); pages and posts can't. */
	protected static function readable( $id ) {
		if ( 'fl-builder-template' !== get_post_type( $id ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NotTemplate, "{$id} is not a BB template." );
		}
		return $id;
	}
	/** A query-string value as plain text, or null. */
	protected static function query( WP_REST_Request $r, string $key ): ?string {
		$v = $r->get_param( $key );
		return is_scalar( $v ) && '' !== (string) $v ? sanitize_text_field( (string) $v ) : null;
	}

	/** The engine's messages in the plugin's words (it was a command-line tool first). */
	protected static function words( $message ) {
		return str_replace( array( 'by bbgen', 'bbgen', '--update-palette', '`wp bbgen patch`' ), array( 'by this plugin', 'this plugin', 'update_palette', 'the patch API' ), $message );
	}
}
