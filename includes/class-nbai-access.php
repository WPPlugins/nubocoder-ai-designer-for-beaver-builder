<?php
/**
 * Who may call the API, and when: the design session (24 h, opened by an
 * administrator, closed by them, by the agent or by time).
 *
 * The plugin creates no user and logs nobody in. The administrator approves
 * an Application Password for their own account on WordPress's own screen
 * (Users → Authorize Application, opened from ENABLE), and WordPress itself
 * authenticates every request with it. This class only says when a request
 * may go on:
 * - every API request also needs the session key in the `X-NBAI-Session`
 *   header (only a hash of the key is stored) and must come from the
 *   administrator who opened the session, who must still be one;
 * - the Application Password approved for this plugin (its app id) works only
 *   on this plugin's routes and only while a session is open: anywhere else,
 *   WordPress's own login refuses it.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Access {

	const OPTION = 'nbai_session';
	const HEADER = 'X-NBAI-Session';
	const HOURS  = 24;
	const CRON   = 'nbai_cleanup';

	/** The app id of the Application Passwords approved for this plugin (WordPress stores it with each one). */
	const APP_ID = 'acbba76a-3677-4f39-8001-44dfdf93dd75';

	/** Their name prefix on the user's profile (the date is added: one per session). */
	const APP_NAME = 'NuboCoder AI Designer';

	/**
	 * True when WordPress authenticated this request with an Application
	 * Password on this plugin's routes and the session checks passed
	 * (on_authenticated()).
	 *
	 * @var bool
	 */
	public static $verified = false;

	/**
	 * True while this plugin's own code dispatches a core REST route
	 * internally (internal_request()), which only_our_routes() lets through.
	 *
	 * @var bool
	 */
	private static $internal = false;

	/** Hooks into WordPress's own Application Password login and the REST API. */
	public static function init() {
		add_filter( 'application_password_is_api_request', array( __CLASS__, 'is_api_request_filter' ) );
		add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'password_errors' ), 10, 3 );
		add_action( 'application_password_did_authenticate', array( __CLASS__, 'on_authenticated' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'only_our_routes' ), 10, 3 );
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		// A verified request that turns out not to be served by the REST API stops here.
		foreach ( array( 'admin_init', 'wp', 'login_init' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'stop_outside_rest' ), 0 );
		}
	}

	/**
	 * Whether this request is addressed to this plugin's REST namespace: the
	 * front controller (index.php) with the REST path (`/wp-json/nbai/v1/…`)
	 * or the plain-permalink form (`?rest_route=/nbai/v1/…`). Nothing else
	 * (admin-ajax.php, admin-post.php, xmlrpc.php, front-end pages…) ever is.
	 */
	private static function is_api_request() {
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		if ( 'index.php' !== basename( $script ) ) {
			return false;
		}
		$ns = '/' . NBAI_Rest::NS . '/';
		if ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return 0 === strpos( '/' . ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' ), rtrim( $ns, '/' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		return 0 === strpos( rawurldecode( $path ), $home . '/' . rest_get_url_prefix() . rtrim( $ns, '/' ) );
	}

	/**
	 * WordPress decides who the user is before `init`, before the REST API
	 * marks the request as one (its own note: "may happen too early"). On
	 * this plugin's routes, tell it the request is an API one, so it reads the
	 * Application Password then and Beaver Builder builds its settings forms
	 * for that user.
	 *
	 * @param bool $is_api Whether WordPress already sees an API request.
	 * @return bool
	 */
	public static function is_api_request_filter( $is_api ) {
		return $is_api || self::is_api_request();
	}

	/** The session key sent with this request ('' without one). */
	private static function header_key(): string {
		return isset( $_SERVER['HTTP_X_NBAI_SESSION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_NBAI_SESSION'] ) ) : '';
	}

	/**
	 * Whether a request by this user with this key may use the open session:
	 * the right key, sent by the administrator who opened the session, who is
	 * still one.
	 */
	private static function session_allows( int $user_id, string $key ): bool {
		$s = self::session();
		if ( ! $s || '' === $key || ! hash_equals( $s['key_hash'], self::hash( $key ) ) ) {
			return false;
		}
		return $user_id > 0 && (int) $s['opened_by'] === $user_id && user_can( $user_id, 'manage_options' );
	}

	/**
	 * WordPress's own check of an Application Password: the one approved for
	 * this plugin (its app id) is refused outside this plugin's routes and
	 * outside an open session. Other Application Passwords are left alone.
	 *
	 * @param WP_Error $error Errors WordPress collects (adding one refuses the login).
	 * @param WP_User  $user  The user the password belongs to.
	 * @param array    $item  The Application Password's details.
	 */
	public static function password_errors( $error, $user, $item ) {
		if ( ! $error instanceof WP_Error || ! is_array( $item ) || self::APP_ID !== ( $item['app_id'] ?? '' ) ) {
			return;
		}
		if ( ! self::is_api_request() ) {
			$error->add( 'nbai_only_api', __( 'This Application Password only works with the BB AI Designer API.', 'nubocoder-ai-designer-for-beaver-builder' ), array( 'status' => 403 ) );
		} elseif ( ! $user instanceof WP_User || ! self::session_allows( $user->ID, self::header_key() ) ) {
			$error->add( 'nbai_no_session', __( 'No active design session.', 'nubocoder-ai-designer-for-beaver-builder' ), array( 'status' => 403 ) );
		}
	}

	/**
	 * After WordPress logged a request in with an Application Password: on this
	 * plugin's routes, with the session's key, from its administrator, the
	 * request is a design-session one ($verified).
	 *
	 * @param WP_User $user The user WordPress logged in.
	 */
	public static function on_authenticated( $user ) {
		if ( ! $user instanceof WP_User || ! self::is_api_request() || ! self::session_allows( $user->ID, self::header_key() ) ) {
			return;
		}
		self::$verified = true;
		self::open_bb_forms( $user->ID );
	}

	/** A verified request must be a REST one: anything else ends with a 403. */
	public static function stop_outside_rest() {
		if ( self::$verified && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			self::$verified = false;
			wp_die( esc_html__( 'Not allowed.', 'nubocoder-ai-designer-for-beaver-builder' ), '', array( 'response' => 403 ) );
		}
	}

	/** On activation: the cleanup job. */
	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON );
		}
	}

	/** On deactivation: close the session and stop the cleanup job. */
	public static function deactivate() {
		self::close();
		wp_clear_scheduled_hook( self::CRON );
		NBAI_Reports::deactivate();
	}

	/**
	 * Beaver Builder builds its settings forms for the current user, and the
	 * layouts need two of its fields that a site may keep from some users: a
	 * row's content width (BB's "unrestricted editing") and a node's CSS
	 * field, which holds the CSS this plugin writes itself from style keys
	 * (never the request's; on multisite only super admins see it). Only
	 * those two open, only for this request's user while it is verified: no
	 * WordPress capability is given, and BB's JS field stays closed.
	 */
	private static function open_bb_forms( int $user_id ): void {
		add_filter(
			'fl_builder_user_access_current_user_can',
			static function ( $can, $key, $user ) use ( $user_id ) {
				return $can || ( self::$verified && $user instanceof WP_User && $user_id === $user->ID && in_array( $key, array( 'builder_access', 'unrestricted_editing' ), true ) );
			},
			10,
			3
		);
		add_filter(
			'fl_builder_register_settings_form',
			static function ( $form, $slug ) {
				if ( ! self::$verified || ! class_exists( 'FLBuilderNodeCodeSettings' ) ) {
					return $form;
				}
				if ( ( 'row' === $slug || 'col' === $slug ) && ! isset( $form['tabs']['advanced']['sections']['bb_css_code'] ) ) {
					$form['tabs']['advanced']['sections']['bb_css_code'] = FLBuilderNodeCodeSettings::get_css_field_config();
				} elseif ( 'module_advanced' === $slug && ! isset( $form['sections']['bb_css_code'] ) ) {
					$form['sections']['bb_css_code'] = FLBuilderNodeCodeSettings::get_css_field_config();
				}
				return $form;
			},
			11,
			2
		);
	}

	/**
	 * Dispatches a core REST request from this plugin's own code (e.g. the
	 * Font Library routes), which only_our_routes() would otherwise refuse.
	 * Only server-built requests go through here, never client input.
	 *
	 * @param WP_REST_Request $request The request to dispatch.
	 * @return WP_REST_Response
	 */
	public static function internal_request( WP_REST_Request $request ) {
		self::$internal = true;
		try {
			return rest_do_request( $request );
		} finally {
			self::$internal = false;
		}
	}

	/** A design-session request may only call this plugin's routes. */
	public static function only_our_routes( $result, $server, $request ) {
		if ( self::$internal || ! self::$verified ) {
			return $result;
		}
		if ( 0 !== strpos( $request->get_route(), '/' . NBAI_Rest::NS ) ) {
			return new WP_Error( 'nbai_forbidden', __( 'Not allowed.', 'nubocoder-ai-designer-for-beaver-builder' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	/** @return array|null The open session (not expired), or null. */
	public static function session() {
		$s = get_option( self::OPTION );
		if ( ! is_array( $s ) || empty( $s['expires'] ) ) {
			return null;
		}
		if ( time() >= (int) $s['expires'] ) {
			self::close();
			return null;
		}
		return $s;
	}

	/**
	 * The open session's id ('' with none): backups are taken once per template
	 * per session (NBAI_Backups). Sessions opened before ids existed use their
	 * start time.
	 */
	public static function session_id(): string {
		$s = self::session();
		if ( ! $s ) {
			return '';
		}
		return isset( $s['id'] ) ? (string) $s['id'] : 'opened-' . (int) $s['opened_at'];
	}

	/**
	 * Where ENABLE sends the administrator: WordPress's own screen to approve
	 * an Application Password for this plugin, which comes back to $back
	 * (with the password, as WordPress does for any application) or, when
	 * refused, to $back with `success=false`.
	 *
	 * @param string $back The admin URL to come back to.
	 */
	public static function authorize_url( string $back ): string {
		return add_query_arg(
			array(
				'app_name'    => rawurlencode( self::APP_NAME . ' ' . wp_date( 'Y-m-d H:i' ) ),
				'app_id'      => self::APP_ID,
				'success_url' => rawurlencode( $back ),
			),
			admin_url( 'authorize-application.php' )
		);
	}

	/**
	 * Opens a design session for the current administrator (closing any open
	 * one): a new key, valid for 24 hours. Returns it once.
	 *
	 * @return array { key, user, expires }
	 */
	public static function open() {
		$user = wp_get_current_user();
		if ( ! $user->exists() || ! user_can( $user, 'manage_options' ) ) {
			throw new RuntimeException( __( 'Only an administrator can open a design session.', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		if ( ! wp_is_application_passwords_available() ) {
			throw new RuntimeException( __( 'Application Passwords are not available on this site (WordPress needs HTTPS for them, or a local environment).', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		self::close();
		$key     = wp_generate_password( 40, false );
		$expires = time() + self::HOURS * HOUR_IN_SECONDS;
		update_option(
			self::OPTION,
			array(
				'id'        => wp_generate_uuid4(),
				'key_hash'  => self::hash( $key ),
				'expires'   => $expires,
				'opened_by' => $user->ID,
				'opened_at' => time(),
			),
			false
		);
		return array(
			'key'     => $key,
			'user'    => $user->user_login,
			'expires' => $expires,
		);
	}

	/**
	 * Closes the session: forgets the key. The Application Password stays on
	 * the user's profile (theirs to revoke), but without a session WordPress
	 * refuses it (password_errors()).
	 */
	public static function close() {
		$s = get_option( self::OPTION );
		delete_option( self::OPTION );
		return is_array( $s );
	}

	/** Cron: closes an expired session (requests check the time themselves; this only cleans up). */
	public static function cleanup() {
		self::session();
	}

	/**
	 * Permission check for every API route: an open session, its key, and
	 * the administrator who opened it (still one). Any failure gives the same
	 * answer, with no hints.
	 *
	 * @return true|WP_Error
	 */
	public static function check( WP_REST_Request $request ) {
		if ( self::$verified && self::session() ) {
			return true;
		}
		if ( ! self::session_allows( get_current_user_id(), (string) $request->get_header( self::HEADER ) ) ) {
			return new WP_Error( 'nbai_no_session', __( 'No active design session.', 'nubocoder-ai-designer-for-beaver-builder' ), array( 'status' => 403 ) );
		}
		return true;
	}

	private static function hash( $key ) {
		return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
	}
}
