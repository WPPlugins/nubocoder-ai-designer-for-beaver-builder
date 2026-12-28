<?php
/**
 * Problem and improvement reports (opt-in): the plugin's own internal
 * errors and what the agent reports (problems it hit, improvements the user
 * asked for) are kept here and sent once a week to the reports service, with
 * the technical fields the admin ticked. Nothing is collected or sent before
 * the admin opts in (PLAN-PLUGIN §9; the service: docs/BACKEND-SPEC-v2.md).
 *
 * Also the Pro launch list: one call, nothing kept on the site (the service
 * confirms the address by email and handles unsubscribes).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Reports {

	/** The service (filter `nbai_reports_service`; empty = closed: reports only queue). */
	const SERVICE = 'https://backend.cesarsiancas.com';

	/** This plugin's id at the service (its WordPress.org slug). */
	const PROJECT = 'nubocoder-bb-ai-designer';

	/** What the service does with what it receives. */
	const PRIVACY_URL = 'https://cesarsiancas.com/plugins/nubocoder-bb-ai-designer/privacy/';

	/** The Pro launch list at the service. */
	const CAMPAIGN = 'pro-launch';

	const SETTINGS = 'nbai_reports';
	const PENDING  = 'nbai_reports_pending';
	const HISTORY  = 'nbai_reports_history';
	const CRON     = 'nbai_reports_send';

	/** { next: when the service accepts the next send, halted: why it refused the last one ('' = not) }. */
	const STATE = 'nbai_reports_state';

	/** "Tell me when what I reported is fixed": { on, source: admin|custom, email, since }. */
	const NOTIFY = 'nbai_reports_notify';

	/** Every change of the admin's choices, with its date (newest first, last 50). */
	const CONSENTS = 'nbai_reports_consents';

	/** Items kept waiting at most (the oldest go first); also the service's limit per send. */
	const MAX_PENDING = 200;

	/** Plugins listed at most (the service's limit). */
	const MAX_PLUGINS = 300;

	/** Largest body sent, in bytes (the service takes 512 KB): the rest waits for the next send. */
	const MAX_BODY = 400000;

	/** Weeks of history kept. */
	const HISTORY_WEEKS = 12;

	/** Longest report text, in characters (errors: 500). */
	const MAX_TEXT = 2000;

	/**
	 * Fields every report needs. A send carries only what the admin's consent
	 * lists: a field added here in a later version pauses the weekly send
	 * until the admin approves it again.
	 */
	const REQUIRED = array( 'reports', 'versions', 'site_id' );

	/** Fields the admin may add; a field added in a later version stays out until ticked. */
	const OPTIONAL = array( 'install', 'theme', 'server', 'site', 'url', 'plugins' );

	/** Ticked on the first opt-in (technical, not personal); the address and the plugin list are not. */
	const DEFAULTS = array( 'install', 'theme', 'server', 'site' );

	/** Installation types (the admin can set it; else detected). */
	const INSTALLS = array( 'local', 'staging', 'production' );

	public static function init(): void {
		add_action( self::CRON, array( __CLASS__, 'weekly' ) );
	}

	/** A service address ('' while the service is closed, e.g. on a development copy). */
	private static function url( string $path ): string {
		$base = rtrim( (string) apply_filters( 'nbai_reports_service', self::SERVICE ), '/' );
		return '' === $base ? '' : $base . $path;
	}

	/**
	 * The site's identifier: made from its domain, the same in every NuboCoder
	 * plugin. It does not contain the address; the URL itself is sent only if ticked.
	 */
	public static function site_id( string $url = '' ): string {
		$h = substr( hash( 'sha256', self::normalize( '' === $url ? home_url( '/' ) : $url ) ), 0, 32 );
		return substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-' . substr( $h, 12, 4 ) . '-' . substr( $h, 16, 4 ) . '-' . substr( $h, 20 );
	}

	/** `https://www.Example.com:443/blog/` → `example.com/blog` (http/https and www don't change the id). */
	public static function normalize( string $url ): string {
		$url = strtolower( trim( $url ) );
		$url = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $url );
		$url = (string) preg_replace( '#[?\#].*$#', '', $url );
		$url = (string) preg_replace( '#^www\.#', '', $url );
		$url = (string) preg_replace( '#:(80|443)(?=/|$)#', '', $url );
		return rtrim( $url, '/' );
	}

	/** LOCAL / STG / PRD: the admin's choice, else WordPress's environment type and the domain. */
	public static function install_type(): string {
		$set = self::settings()['install'];
		if ( in_array( $set, self::INSTALLS, true ) ) {
			return $set;
		}
		return self::detected_install();
	}

	public static function detected_install(): string {
		$env  = wp_get_environment_type();
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( 'local' === $env || 'development' === $env || preg_match( '/(^localhost$|^127\.|\.(local|test|localhost|invalid)$)/', $host ) ) {
			return 'local';
		}
		if ( 'staging' === $env || preg_match( '/(^|[.-])(staging|stg|stage|dev|test|qa|preview)[.-]/', $host ) ) {
			return 'staging';
		}
		return 'production';
	}

	/**
	 * The admin's choice. `consent` is what they approved and when:
	 * { time, fields, plugin_version } (null while reports are off).
	 *
	 * @return array{decided: bool, dismissed: bool, enabled: bool, install: string, consent: ?array}
	 */
	public static function settings(): array {
		$s = get_option( self::SETTINGS );
		$s = is_array( $s ) ? $s : array();
		return array(
			'decided'   => ! empty( $s['decided'] ),
			'dismissed' => ! empty( $s['dismissed'] ),
			'enabled'   => ! empty( $s['enabled'] ) && ! empty( $s['consent'] ),
			'install'   => isset( $s['install'] ) ? (string) $s['install'] : '',
			'consent'   => isset( $s['consent'] ) && is_array( $s['consent'] ) ? $s['consent'] : null,
		);
	}

	/** "Not now" on the invitation: it folds into one line until the admin decides. */
	public static function dismiss(): void {
		$s              = get_option( self::SETTINGS );
		$s              = is_array( $s ) ? $s : array();
		$s['dismissed'] = true;
		update_option( self::SETTINGS, $s, false );
	}

	public static function enabled(): bool {
		return self::settings()['enabled'];
	}

	/** @return string[] The fields the admin approved (only those are ever sent). */
	public static function fields(): array {
		$c = self::settings()['consent'];
		return $c ? array_values( array_intersect( array_merge( self::REQUIRED, self::OPTIONAL ), (array) $c['fields'] ) ) : array();
	}

	/** @return string[] Required fields the approval doesn't cover yet (added by a newer version): the weekly send waits. */
	public static function unapproved(): array {
		return self::enabled() ? array_values( array_diff( self::REQUIRED, self::fields() ) ) : array();
	}

	/** @return string[] Fields this version has that the admin was never shown (labelled "new"). */
	public static function new_fields(): array {
		$c = self::settings()['consent'];
		return $c && isset( $c['offered'] ) ? array_values( array_diff( array_merge( self::REQUIRED, self::OPTIONAL ), (array) $c['offered'] ) ) : array();
	}

	/** @return array[] { time, what, enabled, fields, plugin_version, by }, newest first. */
	public static function consents(): array {
		$c = get_option( self::CONSENTS );
		return is_array( $c ) ? $c : array();
	}

	private static function log_consent( string $what, bool $on, array $fields ): void {
		$log = self::consents();
		array_unshift(
			$log,
			array(
				'time'           => time(),
				'what'           => $what,
				'enabled'        => $on,
				'fields'         => $fields,
				'plugin_version' => NBAI_VERSION,
				'by'             => get_current_user_id(),
			)
		);
		update_option( self::CONSENTS, array_slice( $log, 0, 50 ), false );
	}

	/**
	 * Saves the admin's choice and records the consent with its date; schedules or stops the weekly send.
	 *
	 * @param bool     $enabled  Send reports.
	 * @param string[] $optional Optional fields ticked.
	 * @param string   $install  local, staging, production, or '' to detect it.
	 */
	public static function save( bool $enabled, array $optional, string $install = '' ): void {
		$optional = array_values( array_intersect( self::OPTIONAL, $optional ) );
		$consent  = $enabled ? array(
			'time'           => time(),
			'fields'         => array_merge( self::REQUIRED, $optional ),
			'offered'        => array_merge( self::REQUIRED, self::OPTIONAL ), // What the screen showed: anything later is new.
			'plugin_version' => NBAI_VERSION,
		) : null;
		update_option(
			self::SETTINGS,
			array(
				'decided' => true,
				'enabled' => $enabled,
				'install' => in_array( $install, self::INSTALLS, true ) ? $install : '', // '' = detect.
				'consent' => $consent,
			),
			false
		);
		self::log_consent( 'reports', $enabled, $consent ? $consent['fields'] : array() );
		if ( $enabled && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', self::CRON );
		} elseif ( ! $enabled ) {
			wp_clear_scheduled_hook( self::CRON );
			delete_option( self::PENDING ); // Nothing waits to be sent once they're off.
		}
	}

	/**
	 * "Tell me when what I reported is fixed or added": the email goes with
	 * each report made while it is on (consent per report). Turning it off
	 * changes only the reports made after; the service keeps the earlier ones'.
	 *
	 * @return array{on: bool, source: string, email: string, since: int}
	 */
	public static function notify(): array {
		$n = get_option( self::NOTIFY );
		$n = is_array( $n ) ? $n : array();
		return array(
			'on'     => ! empty( $n['on'] ),
			'source' => isset( $n['source'] ) && 'custom' === $n['source'] ? 'custom' : 'admin',
			'email'  => isset( $n['email'] ) ? (string) $n['email'] : '',
			'since'  => isset( $n['since'] ) ? (int) $n['since'] : 0,
		);
	}

	/** The address a new report would carry ('' = none). */
	public static function notify_email(): string {
		$n = self::notify();
		if ( ! $n['on'] ) {
			return '';
		}
		$email = 'custom' === $n['source'] ? $n['email'] : (string) get_option( 'admin_email' );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Saves the notification choice; `since` is the date the current address was accepted.
	 *
	 * @throws InvalidArgumentException A custom address that isn't one.
	 */
	public static function save_notify( bool $on, string $source, string $email ): void {
		$old    = self::notify();
		$source = 'custom' === $source ? 'custom' : 'admin';
		$email  = sanitize_email( $email );
		if ( $on && 'custom' === $source && ! is_email( $email ) ) {
			throw new InvalidArgumentException( __( 'Enter a valid email, or use the administrator\'s.', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		$same = $old['on'] && $old['source'] === $source && ( 'admin' === $source || $old['email'] === $email );
		update_option(
			self::NOTIFY,
			array(
				'on'     => $on,
				'source' => $source,
				'email'  => 'custom' === $source ? $email : '',
				'since'  => $on ? ( $same ? $old['since'] : time() ) : 0,
			),
			false
		);
		if ( $on !== $old['on'] || ( $on && ! $same ) ) {
			self::log_consent( 'notify', $on, $on ? array( 'custom' === $source ? 'other email' : 'admin email' ) : array() );
		}
	}

	/** Versions at the moment an item happens (the site may update during the week). */
	private static function now_versions(): array {
		return array(
			'plugin'         => NBAI_VERSION,
			'beaver_builder' => array( // Same shape as the send's own `versions` (the item's wins when merged).
				'version' => defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : null,
				'edition' => defined( 'FL_BUILDER_LITE' ) && FL_BUILDER_LITE ? 'lite' : 'pro',
			),
			'wordpress'      => get_bloginfo( 'version' ),
		);
	}

	/** The reporter's email with its date, when they asked to hear back (stored on the item: consent per report). */
	private static function stamp( array $item ): array {
		$email = self::notify_email();
		if ( '' !== $email ) {
			$item['email']    = $email;
			$item['email_at'] = self::notify()['since'];
		}
		return $item;
	}

	/**
	 * Adds a problem or an improvement the agent reports (the user's words, or a limit it hit).
	 *
	 * @return bool False when reports are off.
	 */
	public static function add( string $kind, string $text ): bool {
		if ( ! self::enabled() ) {
			return false;
		}
		$text = trim( sanitize_textarea_field( $text ) );
		if ( ! in_array( $kind, array( 'problem', 'improvement' ), true ) || '' === $text ) {
			throw new InvalidArgumentException( '"kind" must be problem or improvement, and "text" must not be empty.' );
		}
		if ( mb_strlen( $text ) > self::MAX_TEXT ) {
			// Refused, not cut: the agent shortens it and nothing is lost silently.
			throw new InvalidArgumentException( sprintf( '"text" is %d characters; the limit is %d. Say it in 1–3 sentences.', mb_strlen( $text ), self::MAX_TEXT ) );
		}
		self::push(
			self::stamp(
				array(
					'id'       => wp_generate_uuid4(),
					'kind'     => $kind,
					'text'     => $text,
					'time'     => time(),
					'versions' => self::now_versions(),
				)
			)
		);
		return true;
	}

	/** An internal error of the plugin (a bug, not bad input): one line per error, with a count. */
	public static function error( string $route, string $message ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$route   = preg_replace( '#/\d+(?=/|$)#', '/{id}', $route ); // Same error on any template = one line.
		$message = mb_substr( wp_strip_all_tags( $message ), 0, 500 );
		$items   = self::pending();
		foreach ( $items as $i => $item ) {
			if ( 'error' === $item['kind'] && empty( $item['rejected'] ) && $item['route'] === $route && $item['text'] === $message ) {
				++$items[ $i ]['count'];
				$items[ $i ]['last'] = time();
				update_option( self::PENDING, $items, false );
				return;
			}
		}
		self::push(
			self::stamp(
				array(
					'id'       => wp_generate_uuid4(),
					'kind'     => 'error',
					'route'    => $route,
					'text'     => $message,
					'count'    => 1,
					'time'     => time(),
					'last'     => time(),
					'versions' => self::now_versions(),
				)
			)
		);
	}

	private static function push( array $item ): void {
		$items   = self::pending();
		$items[] = $item;
		update_option( self::PENDING, array_slice( $items, -self::MAX_PENDING ), false );
	}

	/** @return array[] Items kept on the site, oldest first: waiting, and refused by the service (`rejected`). */
	public static function pending(): array {
		$p = get_option( self::PENDING );
		return is_array( $p ) ? array_values( $p ) : array();
	}

	/** @return array[] The items the next send carries (not the refused ones). */
	public static function waiting(): array {
		return array_values( array_filter( self::pending(), fn( $i ) => empty( $i['rejected'] ) ) );
	}

	public static function delete( string $id ): void {
		update_option( self::PENDING, array_values( array_filter( self::pending(), fn( $i ) => $i['id'] !== $id ) ), false );
	}

	/** @return array[] Sends, newest first: { time, ok, result, items }. */
	public static function history(): array {
		$h = get_option( self::HISTORY );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Every report kept, newest first, with its state: pending (`last_error`
	 * when a send failed and it waits for the next one), rejected (refused by
	 * the service, with the reason; never sent again) or sent (`sent_at`).
	 *
	 * @param string $status '', pending, rejected or sent.
	 * @return array[]
	 */
	public static function all_items( string $status = '' ): array {
		$out = array();
		foreach ( array_reverse( self::pending() ) as $i ) {
			$s = empty( $i['rejected'] ) ? 'pending' : 'rejected';
			if ( '' === $status || $s === $status ) {
				$out[] = $i + array( 'status' => $s );
			}
		}
		if ( '' === $status || 'sent' === $status ) {
			foreach ( self::history() as $h ) {
				foreach ( array_reverse( $h['items'] ) as $i ) {
					$out[] = $i + array(
						'status'  => 'sent',
						'sent_at' => $h['time'],
					);
				}
			}
		}
		return $out;
	}

	/** Reports kept (waiting, refused and sent). */
	public static function count(): int {
		return count( self::all_items() );
	}

	/** Cleanup: every report, waiting or sent, and the history of sends (the consent record stays). */
	public static function clear_all(): int {
		$n = self::count();
		delete_option( self::PENDING );
		delete_option( self::HISTORY );
		return $n;
	}

	public static function clear_history(): int {
		$n = count( self::history() );
		delete_option( self::HISTORY );
		return $n;
	}

	/** @return array{next: int, halted: string} */
	public static function state(): array {
		$s = get_option( self::STATE );
		$s = is_array( $s ) ? $s : array();
		return array(
			'next'   => isset( $s['next'] ) ? (int) $s['next'] : 0,
			'halted' => isset( $s['halted'] ) ? (string) $s['halted'] : '',
		);
	}

	private static function set_state( array $changes ): void {
		update_option( self::STATE, array_merge( self::state(), $changes ), false );
	}

	/**
	 * Exactly what a send carries: the site id, the technical fields the
	 * admin ticked (with the consent itself), and the items.
	 */
	public static function payload( ?array $items = null ): array {
		$fields = self::fields(); // Only what the admin approved.
		$s      = self::settings();
		// The required fields are written unconditionally: send() refuses unless all are approved.
		$tech = array(
			'consent'  => array(
				'time'   => $s['consent'] ? (int) $s['consent']['time'] : null,
				'fields' => $fields,
			),
			'versions' => array(
				'plugin'         => NBAI_VERSION,
				'pro_addon'      => defined( 'NBAI_PRO_VERSION' ) ? NBAI_PRO_VERSION : null,
				'plan'           => defined( 'NBAI_PRO_VERSION' ) ? 'pro' : 'free',
				'wordpress'      => get_bloginfo( 'version' ),
				'php'            => PHP_VERSION,
				'beaver_builder' => array(
					'version' => defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : null,
					'edition' => defined( 'FL_BUILDER_LITE' ) && FL_BUILDER_LITE ? 'lite' : 'pro',
				),
			),
		);
		foreach ( self::OPTIONAL as $field ) {
			if ( in_array( $field, $fields, true ) ) {
				$tech[ $field ] = self::field( $field );
			}
		}
		return array(
			'schema'  => 2,
			'project' => self::PROJECT,
			'site_id' => self::site_id(),
			'tech'    => $tech,
			'items'   => array_map( array( __CLASS__, 'wire' ), null === $items ? self::waiting() : $items ),
		);
	}

	/**
	 * An optional field's value.
	 *
	 * @return mixed
	 */
	private static function field( string $field ) {
		global $wpdb;
		switch ( $field ) {
			case 'install':
				return self::install_type();
			case 'url':
				return home_url( '/' );
			case 'plugins':
				return array_slice( self::plugins(), 0, self::MAX_PLUGINS );
			case 'theme':
				$theme  = wp_get_theme();
				$parent = $theme->parent();
				return array(
					'name'     => $theme->get( 'Name' ),
					'version'  => $theme->get( 'Version' ),
					'parent'   => $parent ? array(
						'name'    => $parent->get( 'Name' ),
						'version' => $parent->get( 'Version' ),
					) : null,
					'bb_theme' => defined( 'FL_THEME_VERSION' ) ? FL_THEME_VERSION : null,
					'themer'   => defined( 'FL_THEME_BUILDER_VERSION' ) ? FL_THEME_BUILDER_VERSION : null,
				);
			case 'server':
				return array(
					'database'           => ( $wpdb->is_mysql ? ( false !== stripos( (string) $wpdb->db_server_info(), 'mariadb' ) ? 'MariaDB ' : 'MySQL ' ) : '' ) . $wpdb->db_version(),
					'web_server'         => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : null,
					'memory_limit'       => ini_get( 'memory_limit' ),
					'max_execution_time' => (int) ini_get( 'max_execution_time' ),
				);
			case 'site':
				return array(
					'language'  => get_locale(),
					'multisite' => is_multisite(),
				);
		}
		return null;
	}

	/** An item as the service reads it. */
	private static function wire( array $i ): array {
		$tech = array( 'versions' => isset( $i['versions'] ) ? $i['versions'] : array() );
		if ( 'error' === $i['kind'] ) {
			$tech += array(
				'route' => $i['route'],
				'count' => (int) $i['count'],
				'last'  => (int) $i['last'],
			);
		}
		$out = array(
			'id'         => $i['id'],
			'type'       => $i['kind'],
			'content'    => $i['text'],
			'created_at' => (int) $i['time'],
			'tech'       => $tech,
		);
		if ( ! empty( $i['email'] ) ) {
			$out['email']            = $i['email'];
			$out['email_consent_at'] = (int) $i['email_at'];
		}
		return $out;
	}

	/** Active plugins (and must-use ones) with their versions: for finding conflicts. */
	private static function plugins(): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all = get_plugins();
		$out = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$out[] = array(
					'name'    => $all[ $file ]['Name'],
					'version' => $all[ $file ]['Version'],
				);
			}
		}
		foreach ( get_mu_plugins() as $p ) {
			$out[] = array(
				'name'    => $p['Name'],
				'version' => $p['Version'],
				'mu'      => true,
			);
		}
		return $out;
	}

	/** The oldest waiting items that fit in one body; the rest go with the next send. */
	private static function fit( array $items ): array {
		$size = strlen( (string) wp_json_encode( self::payload( array() ) ) );
		$out  = array();
		foreach ( $items as $i ) {
			$size += strlen( (string) wp_json_encode( self::wire( $i ) ) ) + 1;
			if ( $out && $size > self::MAX_BODY ) {
				break;
			}
			$out[] = $i;
		}
		return $out;
	}

	/** The weekly event: like "Send now", but it doesn't repeat a send the service refused. */
	public static function weekly(): void {
		self::send( false );
	}

	/**
	 * Sends the waiting items as one report. Sent items move to the history;
	 * items the service refuses stay marked with the reason; on any other
	 * failure they wait for the next send.
	 *
	 * @param bool $manual "Send now" (true) or the weekly event.
	 * @return string What happened, for the admin.
	 */
	public static function send( bool $manual = true ): string {
		if ( ! self::enabled() ) {
			return __( 'Reports are off.', 'nubocoder-ai-designer-for-beaver-builder' );
		}
		if ( self::unapproved() ) {
			return __( 'Not sent: this version of the plugin sends new information that you haven\'t approved yet. Review it on the Reports tab.', 'nubocoder-ai-designer-for-beaver-builder' );
		}
		$state = self::state();
		if ( $state['next'] > time() ) {
			/* translators: %s: date and time. */
			return sprintf( __( 'Not sent: the reports service takes one send per day. Next possible: %s.', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Admin::when( $state['next'] ) );
		}
		if ( ! $manual && '' !== $state['halted'] ) {
			return __( 'Not sent: the reports service refused the last send. Use "Send now" on the Reports tab to try again.', 'nubocoder-ai-designer-for-beaver-builder' );
		}
		$items = self::fit( self::waiting() );
		if ( ! $items ) {
			return __( 'Nothing to send.', 'nubocoder-ai-designer-for-beaver-builder' );
		}
		$url = self::url( '/v1/reports' );
		if ( '' === $url ) {
			return __( 'Not sent: the reports service is not open yet. Your reports stay here and go with the first weekly send.', 'nubocoder-ai-designer-for-beaver-builder' );
		}
		$res  = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( self::payload( $items ) ),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body = is_wp_error( $res ) ? array() : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$body = is_array( $body ) ? $body : array();

		if ( 200 === $code || 201 === $code ) {
			$refused = array();
			foreach ( isset( $body['rejected'] ) ? (array) $body['rejected'] : array() as $r ) {
				if ( is_array( $r ) && isset( $r['id'] ) ) {
					$refused[ (string) $r['id'] ] = isset( $r['error'] ) ? sanitize_text_field( (string) $r['error'] ) : __( 'refused', 'nubocoder-ai-designer-for-beaver-builder' );
				}
			}
			$sent = array_values( array_filter( $items, fn( $i ) => ! isset( $refused[ $i['id'] ] ) ) );
			$ids  = wp_list_pluck( $sent, 'id' );
			$left = array();
			foreach ( self::pending() as $i ) {
				if ( in_array( $i['id'], $ids, true ) ) {
					continue;
				}
				if ( isset( $refused[ $i['id'] ] ) ) {
					$i['rejected'] = $refused[ $i['id'] ];
					unset( $i['last_error'] );
				}
				$left[] = $i;
			}
			update_option( self::PENDING, $left, false );
			self::set_state(
				array(
					'next'   => time() + DAY_IN_SECONDS,
					'halted' => '',
				)
			);
			/* translators: %d: number of reports. */
			$result = sprintf( _n( 'Sent: %d report.', 'Sent: %d reports.', count( $sent ), 'nubocoder-ai-designer-for-beaver-builder' ), count( $sent ) );
			if ( $refused ) {
				/* translators: %d: number of reports. */
				$result .= ' ' . sprintf( _n( '%d refused by the service (see the list).', '%d refused by the service (see the list).', count( $refused ), 'nubocoder-ai-designer-for-beaver-builder' ), count( $refused ) );
			}
			self::remember( true, $result, $sent );
			return $result;
		}

		$reason = self::reason( $code, $body, $res );
		if ( 429 === $code ) {
			$wait = (int) wp_remote_retrieve_header( $res, 'retry-after' );
			self::set_state( array( 'next' => time() + ( $wait > 0 ? $wait : DAY_IN_SECONDS ) ) );
		} elseif ( 400 === $code || 422 === $code ) {
			self::set_state( array( 'halted' => $reason ) ); // A bug on our side: not repeated every week.
		}
		$tried = wp_list_pluck( $items, 'id' );
		$left  = self::pending();
		foreach ( $left as $k => $i ) {
			if ( in_array( $i['id'], $tried, true ) ) {
				$left[ $k ]['last_error'] = $reason;
				$left[ $k ]['last_try']   = time();
			}
		}
		update_option( self::PENDING, $left, false );
		self::remember( false, $reason, $items );
		$reason .= preg_match( '/[.!?]$/', $reason ) ? '' : '.';
		return __( 'Not sent: ', 'nubocoder-ai-designer-for-beaver-builder' ) . $reason . ' ' . __( 'The reports stay here for the next send.', 'nubocoder-ai-designer-for-beaver-builder' );
	}

	/**
	 * Why a call failed, in one line.
	 *
	 * @param array|WP_Error $res The response.
	 */
	private static function reason( int $code, array $body, $res ): string {
		if ( is_wp_error( $res ) ) {
			return $res->get_error_message();
		}
		$said = isset( $body['errors'] ) ? implode( '; ', array_map( 'strval', (array) $body['errors'] ) ) : ( isset( $body['error'] ) ? (string) $body['error'] : '' );
		return sanitize_text_field( "HTTP {$code}" . ( '' !== $said ? ": {$said}" : '' ) );
	}

	private static function remember( bool $ok, string $result, array $items ): void {
		$history = self::history();
		array_unshift(
			$history,
			array(
				'time'   => time(),
				'ok'     => $ok,
				'result' => $result,
				'items'  => $ok ? $items : array(),
				'count'  => count( $items ),
				'fields' => self::fields(), // What this send carried, as approved then.
			)
		);
		$since = time() - self::HISTORY_WEEKS * WEEK_IN_SECONDS;
		update_option( self::HISTORY, array_values( array_filter( $history, fn( $h ) => $h['time'] >= $since ) ), false );
	}

	/** The text the admin agrees to on the Pro list form (sent as the consent evidence). */
	public static function pro_consent(): string {
		return __( 'Write to me only if a Pro version launches, with my early bird discount.', 'nubocoder-ai-designer-for-beaver-builder' );
	}

	/**
	 * Joins the Pro launch list: one call. Nothing is kept on the site; the
	 * service emails a confirmation link, and every email has an unsubscribe link.
	 *
	 * @return array{0: bool, 1: string} Done, and a message for the admin.
	 */
	public static function subscribe( string $email ): array {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return array( false, __( 'Enter a valid email.', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		$url = self::url( '/v1/subscribe' );
		if ( '' === $url ) {
			return array( false, __( 'The list is not open yet. Please try again later.', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		$res  = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'schema'         => 2,
						'project'        => self::PROJECT,
						'campaign'       => self::CAMPAIGN,
						'site_id'        => self::site_id(),
						'email'          => $email,
						'consent_text'   => self::pro_consent(),
						'plugin_version' => NBAI_VERSION,
						'locale'         => get_user_locale(),
					)
				),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			/* translators: %s: email address. */
			return array( true, sprintf( __( 'Done. We sent an email to %s: open it and confirm to join the list.', 'nubocoder-ai-designer-for-beaver-builder' ), $email ) );
		}
		if ( 429 === $code ) {
			return array( false, __( 'Too many tries. Please try again later.', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		if ( 400 === $code || 422 === $code ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			return array( false, self::reason( $code, is_array( $body ) ? $body : array(), $res ) );
		}
		return array( false, __( 'The service did not answer. Please try again later.', 'nubocoder-ai-designer-for-beaver-builder' ) );
	}

	/** Deactivation: no more sends. */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
	}
}
