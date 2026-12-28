<?php
/**
 * The admin screen (Tools → BB AI Designer): its menu entry, its form actions
 * and the page frame; each tab's content is NBAI_Admin_Tabs. One ENABLE /
 * DISABLE switch for the design session. ENABLE sends the administrator to
 * WordPress's own screen to approve an Application Password for their account,
 * then shows, once, a ready-to-paste prompt for the user's Claude with the
 * site, their user name, that password and the session key.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Admin {

	const PAGE = 'nbai-designer';

	/** Where the Skill is installed from (Claude Code plugin marketplace on GitHub). */
	const SKILL_REPO = 'melkor1985/bb-ai-designer-skill';

	/** Rows per page on the Templates and Log tabs. */
	const PER_PAGE = 20;

	/** Minutes the ENABLE round trip (WordPress's Authorize Application screen) may take. */
	const CONNECT_MINUTES = 15;

	/** @var array|null The session opened in this request (its secrets are shown once). */
	private static ?array $opened = null;

	private static ?string $error = null;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu(): void {
		$hook = add_management_page(
			__( 'BB AI Designer', 'nubocoder-ai-designer-for-beaver-builder' ),
			__( 'BB AI Designer', 'nubocoder-ai-designer-for-beaver-builder' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'handle' ) );
			add_action(
				'admin_enqueue_scripts',
				static function ( string $current ) use ( $hook ): void {
					if ( $current === $hook ) {
						wp_enqueue_style( 'nbai-admin', plugins_url( 'assets/admin.css', NBAI_FILE ), array(), (string) filemtime( NBAI_DIR . '/assets/admin.css' ) );
						wp_enqueue_script( 'nbai-admin', plugins_url( 'assets/admin.js', NBAI_FILE ), array(), (string) filemtime( NBAI_DIR . '/assets/admin.js' ), true );
					}
				}
			);
		}
	}

	/** The screen's actions, before any output (capability and nonce checked). */
	public static function handle(): void {
		// Add-ons process their own forms on this screen here (and redirect).
		do_action( 'nbai_admin_handle' );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'get' === $method && isset( $_GET['nbai_connect'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- connected() checks its one-time token.
			self::connected();
			return;
		}
		if ( 'post' !== $method || empty( $_POST['nbai_action'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'nubocoder-ai-designer-for-beaver-builder' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nbai_session' );
		$action   = sanitize_key( wp_unslash( $_POST['nbai_action'] ) );
		$template = isset( $_POST['template'] ) ? absint( $_POST['template'] ) : 0;
		if ( in_array( $action, NBAI_Admin_Reports::ACTIONS, true ) ) {
			// Shown once after the redirect.
			set_transient( 'nbai_notice_' . get_current_user_id(), (string) NBAI_Admin_Reports::handle( $action ), MINUTE_IN_SECONDS );
			wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url( 'reports' ) );
			exit;
		}
		if ( ! NBAI_Plugin::bb_active() && ! in_array( $action, array( 'disable' ), true ) ) {
			self::$error = __( 'Beaver Builder is not active: activate it first.', 'nubocoder-ai-designer-for-beaver-builder' );
			return;
		}
		try {
			switch ( $action ) {
				case 'enable':
					self::connect();
					exit;
				case 'disable':
					NBAI_Access::close();
					break;
				case 'proposal_apply':
				case 'proposal_discard':
					$proposal = isset( $_POST['proposal'] ) ? sanitize_key( wp_unslash( $_POST['proposal'] ) ) : '';
					if ( 'proposal_apply' === $action ) {
						$message = NBAI_Proposals::apply( $proposal, ! empty( $_POST['fonts_ok'] ) );
					} else {
						NBAI_Proposals::discard( $proposal );
						$message = __( 'Discarded: nothing changed.', 'nubocoder-ai-designer-for-beaver-builder' );
					}
					set_transient( 'nbai_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
					wp_safe_redirect( self::url( 'proposals' ) );
					exit;
				case 'allow':
				case 'disallow':
					NBAI_Owner::allow( $template, 'allow' === $action );
					break;
				case 'restore':
					$backup = isset( $_POST['backup'] ) ? absint( $_POST['backup'] ) : 0;
					if ( NBAI_Owner::can_edit( $template, (string) get_post_type( $template ) ) ) {
						NBAI_Backups::restore( $template, $backup );
						NBAI_Log::add( NBAI_Log_Action::Restore, $template, "Restored from backup {$backup} by an admin" );
					}
					break;
				case 'clear_log':
				case 'clear_reports':
				case 'clear_backups':
					if ( empty( $_POST['nbai_understood'] ) ) {
						throw new RuntimeException( __( 'Nothing was deleted: tick the box to confirm that you understand it cannot be undone.', 'nubocoder-ai-designer-for-beaver-builder' ) );
					}
					if ( 'clear_log' === $action ) {
						$n = NBAI_Log::clear();
					} elseif ( 'clear_reports' === $action ) {
						$n = NBAI_Reports::clear_all();
					} else {
						$n = NBAI_Backups::clear_all();
						NBAI_Log::add( NBAI_Log_Action::Cleanup, null, "All backups deleted by an admin ({$n})" );
					}
					wp_safe_redirect(
						add_query_arg(
							array(
								'cleared' => substr( $action, 6 ),
								'n'       => $n,
							),
							self::url( 'cleanup' )
						)
					);
					exit;
				default:
					return;
			}
		} catch ( Exception $e ) {
			self::$error = $e->getMessage();
			return;
		}
		// Post/redirect/get: a reload doesn't repeat the action.
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url() );
		exit;
	}

	/**
	 * ENABLE: to WordPress's own Authorize Application screen, where the
	 * administrator approves (or not) an Application Password for their own
	 * account. It comes back to connected() with a one-time token (this
	 * user's, for a few minutes), so a reload or an old link opens nothing.
	 */
	private static function connect(): void {
		if ( ! wp_is_application_passwords_available_for_user( wp_get_current_user() ) ) {
			throw new RuntimeException( __( 'Application Passwords are not available for your account on this site (WordPress needs HTTPS for them, or a local environment, and no plugin may turn them off).', 'nubocoder-ai-designer-for-beaver-builder' ) );
		}
		$token = wp_generate_password( 32, false );
		set_transient( 'nbai_connect_' . get_current_user_id(), wp_hash( $token ), self::CONNECT_MINUTES * MINUTE_IN_SECONDS );
		wp_safe_redirect( NBAI_Access::authorize_url( add_query_arg( 'nbai_connect', $token, self::url() ) ) );
	}

	/**
	 * Back from WordPress's Authorize Application screen: with the token, the
	 * user's approval and their new Application Password (WordPress adds
	 * `user_login` and `password` to the address), the session opens and the
	 * prompt is shown once. The password is not stored.
	 */
	private static function connected(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'nubocoder-ai-designer-for-beaver-builder' ), '', array( 'response' => 403 ) );
		}
		$name  = 'nbai_connect_' . get_current_user_id();
		$saved = get_transient( $name );
		delete_transient( $name );
		$token = self::arg( 'nbai_connect' ); // This round trip's nonce.
		if ( ! is_string( $saved ) || '' === $token || ! hash_equals( $saved, wp_hash( $token ) ) ) {
			self::$error = __( 'This link was already used or is too old: press ENABLE again.', 'nubocoder-ai-designer-for-beaver-builder' );
			return;
		}
		if ( 'false' === self::arg( 'success' ) ) {
			self::$error = __( 'You did not approve the Application Password, so no session was opened.', 'nubocoder-ai-designer-for-beaver-builder' );
			return;
		}
		$login    = sanitize_user( self::arg( 'user_login' ) );
		$password = (string) preg_replace( '/[^A-Za-z0-9]/', '', self::arg( 'password' ) );
		if ( sanitize_user( wp_get_current_user()->user_login ) !== $login || strlen( $password ) < 24 ) {
			self::$error = __( 'WordPress did not send back the Application Password: press ENABLE again.', 'nubocoder-ai-designer-for-beaver-builder' );
			return;
		}
		if ( ! NBAI_Plugin::bb_active() ) {
			self::$error = __( 'Beaver Builder is not active: activate it first.', 'nubocoder-ai-designer-for-beaver-builder' );
			return;
		}
		try {
			self::$opened = NBAI_Access::open() + array( 'app_password' => trim( chunk_split( $password, 4, ' ' ) ) );
		} catch ( Exception $e ) {
			self::$error = $e->getMessage();
		}
	}

	/** Whether this request is the plugin's own admin screen. */
	public static function on_screen(): bool {
		return isset( $_GET['page'] ) && self::PAGE === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
	}

	/** @return string The tab shown: session, templates or log. */
	private static function tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! NBAI_Plugin::bb_active() ) {
			// Templates, modules and backups need Beaver Builder's classes and post types.
			return in_array( $tab, array( 'log', 'reports' ), true ) ? $tab : 'session';
		}
		$tabs = array( 'proposals', 'templates', 'log', 'cleanup', 'reports' );
		if ( NBAI_Smc::available() ) {
			$tabs[] = 'modules';
		}
		return in_array( $tab, $tabs, true ) ? $tab : 'session';
	}

	/** A GET filter value, sanitized as text ('' if absent). */
	public static function arg( string $key ): string {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** A GET date filter: Y-m-d or ''. */
	public static function date_arg( string $key ): string {
		$d = self::arg( $key );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
	}

	public static function paged(): int {
		return max( 1, absint( self::arg( 'paged' ) ) );
	}

	/** A timestamp in the site's own date and time format (localized month names). */
	public static function when( int $timestamp ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	public static function url( string $tab = 'session' ): string {
		$args = array( 'page' => self::PAGE );
		if ( 'session' !== $tab ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'tools.php' ) );
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab     = self::tab();
		$pending = count( NBAI_Proposals::pending() );
		$tabs    = array(
			'session'   => __( 'Session', 'nubocoder-ai-designer-for-beaver-builder' ),
			/* translators: %d: number of changes waiting. */
			'proposals' => $pending ? sprintf( __( 'Changes to apply (%d)', 'nubocoder-ai-designer-for-beaver-builder' ), $pending ) : __( 'Changes to apply', 'nubocoder-ai-designer-for-beaver-builder' ),
			'templates' => __( 'Templates', 'nubocoder-ai-designer-for-beaver-builder' ),
			'log'       => __( 'Log', 'nubocoder-ai-designer-for-beaver-builder' ),
			'cleanup'   => __( 'Cleanup', 'nubocoder-ai-designer-for-beaver-builder' ),
			'reports'   => __( 'Reports', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
		if ( ! NBAI_Plugin::bb_active() ) {
			$tabs = array_intersect_key( $tabs, array_flip( array( 'session', 'log', 'reports' ) ) );
		} elseif ( NBAI_Smc::available() ) {
			$tabs = array_slice( $tabs, 0, 3, true ) + array( 'modules' => __( 'Custom modules', 'nubocoder-ai-designer-for-beaver-builder' ) ) + array_slice( $tabs, 3, null, true );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'BB AI Designer', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h1>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			$notice = get_transient( 'nbai_notice_' . get_current_user_id() );
			if ( $notice ) {
				delete_transient( 'nbai_notice_' . get_current_user_id() );
				echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
			}
			?>
			<?php if ( ! NBAI_Plugin::bb_active() ) : ?>
				<div class="notice notice-error"><p><strong><?php esc_html_e( 'Beaver Builder is not active.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong> <?php esc_html_e( 'Claude can\'t build or change anything until you activate Beaver Builder (Lite or Pro): the design API is off. The log and the reports are still here.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p></div>
			<?php endif; ?>
			<?php if ( self::$error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( self::$error ); ?></p></div>
			<?php endif; ?>

			<?php
			if ( 'proposals' === $tab ) {
				NBAI_Admin_Tabs::proposals();
			} elseif ( 'templates' === $tab ) {
				NBAI_Admin_Tabs::templates();
			} elseif ( 'modules' === $tab ) {
				NBAI_Admin_Tabs::modules();
			} elseif ( 'log' === $tab ) {
				NBAI_Admin_Tabs::log();
			} elseif ( 'cleanup' === $tab ) {
				NBAI_Admin_Tabs::cleanup();
			} elseif ( 'reports' === $tab ) {
				NBAI_Admin_Reports::tab();
			} else {
				NBAI_Admin_Tabs::session( self::$opened );
			}
			?>

			<p class="nbai-credit">
				<?php
				printf(
					/* translators: %s: author link. */
					esc_html__( 'Made by %s.', 'nubocoder-ai-designer-for-beaver-builder' ),
					'<a href="https://cesarsiancas.com" target="_blank" rel="noopener">César Siancas</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/** The text the user pastes into Claude to start working on this site. */
	public static function prompt( array $s ) {
		return implode(
			"\n",
			array(
				'Use the NuboCoder BB AI Designer Skill to work on my Beaver Builder site.',
				'',
				'Site: ' . home_url( '/' ),
				'API: ' . rest_url( NBAI_Rest::NS ),
				'User: ' . $s['user'],
				'Application password: ' . $s['app_password'],
				'Session key (header ' . NBAI_Access::HEADER . '): ' . $s['key'],
				'Session ends: ' . gmdate( 'Y-m-d H:i', $s['expires'] ) . ' UTC',
				'',
				"Don't have the Skill yet? In Claude Code run:",
				'  /plugin marketplace add ' . self::SKILL_REPO,
				'  /plugin install nubocoder-bb-ai-designer@' . basename( self::SKILL_REPO ),
				'Then start with GET /environment.',
			)
		);
	}
}
