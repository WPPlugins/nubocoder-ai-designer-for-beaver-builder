<?php
/**
 * Tools → BB AI Designer: the Reports tab (opt-in, fields sent, preview,
 * pending items, history), the first-time invitation on the Session tab,
 * and their form actions (NBAI_Admin::handle() hands them over).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Admin_Reports {

	/** Rows per page on this tab's lists. */
	const PER_PAGE = 10;

	/** The form actions of this tab. */
	const ACTIONS = array( 'reports_save', 'reports_dismiss', 'reports_notify', 'reports_subscribe', 'reports_send', 'reports_delete', 'reports_clear_history' );

	/** Labels and reasons of the fields, in the order shown (required ones first). */
	private static function fields(): array {
		return array(
			'reports'  => array( __( 'The reports: plugin errors, problems and improvements', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'what you are helping us with', 'nubocoder-ai-designer-for-beaver-builder' ), true ),
			'versions' => array( __( 'Versions: this plugin (and its add-on, if installed), WordPress, PHP, Beaver Builder (Lite/Pro)', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'most problems depend on them', 'nubocoder-ai-designer-for-beaver-builder' ), true ),
			'site_id'  => array( __( 'An identifier generated from this site\'s domain (it does not contain the address)', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'groups this site\'s reports; the address itself is sent only if you tick "Site address" below', 'nubocoder-ai-designer-for-beaver-builder' ), true ),
			'install'  => array( __( 'Installation type: LOCAL, STG (staging) or PRD (production)', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'a problem on a test copy weighs differently from one on a live site; no address needed', 'nubocoder-ai-designer-for-beaver-builder' ), false ),
			'url'      => array( __( 'Site address (URL)', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'lets us look at the site or answer you', 'nubocoder-ai-designer-for-beaver-builder' ), false ),
			'plugins'  => array( __( 'Active plugins with their versions', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'to find conflicts with other plugins', 'nubocoder-ai-designer-for-beaver-builder' ), false ),
			'theme'    => array( __( 'Theme and parent theme with versions; Beaver Builder Theme and Themer', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'conflicts, header and footer', 'nubocoder-ai-designer-for-beaver-builder' ), false ),
			'server'   => array( __( 'Server: database, web server, PHP memory limit and time limit', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'timeouts and memory errors', 'nubocoder-ai-designer-for-beaver-builder' ), false ),
			'site'     => array( __( 'Site language and whether it is a multisite network', 'nubocoder-ai-designer-for-beaver-builder' ), __( 'translations, network sites', 'nubocoder-ai-designer-for-beaver-builder' ), false ),
		);
	}

	private static function invitation(): string {
		return __( 'Help us shape the next versions with your feedback. If a Pro version launches, you will get a special discount.', 'nubocoder-ai-designer-for-beaver-builder' );
	}

	/**
	 * A form action of this tab (capability and nonce already checked).
	 *
	 * @return string|null A message for the admin.
	 */
	public static function handle( string $action ): ?string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- NBAI_Admin::handle() checked the nonce.
		switch ( $action ) {
			case 'reports_save':
				$fields  = isset( $_POST['reports_fields'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['reports_fields'] ) ) : array();
				$install = isset( $_POST['reports_install'] ) ? sanitize_key( wp_unslash( $_POST['reports_install'] ) ) : '';
				// The invitation on the Session tab saves only the switch: keep the fields chosen before.
				if ( ! empty( $_POST['reports_short'] ) ) {
					// The invitation shows the default fields; it approves those (or keeps an earlier choice).
					$fields  = NBAI_Reports::settings()['consent'] ? NBAI_Reports::fields() : NBAI_Reports::DEFAULTS;
					$install = NBAI_Reports::settings()['install'];
				}
				NBAI_Reports::save( ! empty( $_POST['reports_enabled'] ), $fields, $install );
				return __( 'Saved.', 'nubocoder-ai-designer-for-beaver-builder' );
			case 'reports_dismiss':
				NBAI_Reports::dismiss();
				return null;
			case 'reports_notify':
				try {
					NBAI_Reports::save_notify(
						! empty( $_POST['notify_on'] ),
						isset( $_POST['notify_source'] ) ? sanitize_key( wp_unslash( $_POST['notify_source'] ) ) : 'admin',
						isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : ''
					);
				} catch ( InvalidArgumentException $e ) {
					return $e->getMessage();
				}
				return __( 'Saved.', 'nubocoder-ai-designer-for-beaver-builder' );
			case 'reports_subscribe':
				if ( empty( $_POST['pro_agree'] ) ) {
					return __( 'Tick the box to agree, then send.', 'nubocoder-ai-designer-for-beaver-builder' );
				}
				$custom = isset( $_POST['pro_source'] ) && 'custom' === $_POST['pro_source'];
				return NBAI_Reports::subscribe( $custom && isset( $_POST['pro_email'] ) ? sanitize_email( wp_unslash( $_POST['pro_email'] ) ) : (string) get_option( 'admin_email' ) )[1];
			case 'reports_send':
				return NBAI_Reports::send( true );
			case 'reports_delete':
				NBAI_Reports::delete( isset( $_POST['item'] ) ? sanitize_text_field( wp_unslash( $_POST['item'] ) ) : '' );
				return __( 'Deleted.', 'nubocoder-ai-designer-for-beaver-builder' );
			case 'reports_clear_history':
				/* translators: %d: number of sends removed from the history. */
				return sprintf( __( 'History cleared (%d sends).', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Reports::clear_history() );
		}
		// phpcs:enable
		return null;
	}

	/** On the Session tab: the invitation until the admin chooses, then one line. */
	public static function invite(): void {
		$s = NBAI_Reports::settings();
		if ( $s['decided'] || $s['dismissed'] ) {
			echo '<p>' . esc_html( $s['enabled'] ? __( 'Problem and improvement reports: on (sent weekly).', 'nubocoder-ai-designer-for-beaver-builder' ) : __( 'Problem and improvement reports: off.', 'nubocoder-ai-designer-for-beaver-builder' ) )
				. ' <a href="' . esc_url( NBAI_Admin::url( 'reports' ) ) . '">' . esc_html__( 'Change', 'nubocoder-ai-designer-for-beaver-builder' ) . '</a></p>';
			return;
		}
		?>
		<div class="nbai-info-box card">
			<h2 class="title"><?php echo esc_html( self::invitation() ); ?></h2>
			<p><?php esc_html_e( 'When something fails, or when you ask Claude to report a problem or an improvement, it is kept here and sent to us once a week in one report, with: the versions of this plugin, WordPress, PHP and Beaver Builder; an identifier generated from this site\'s domain; whether it is a local, staging or live site; the theme; the server (database, PHP limits); the site language. Your site address and plugin list only if you tick them on the Reports tab. Never your content, designs, users or passwords.', 'nubocoder-ai-designer-for-beaver-builder' ); ?>
				<a href="<?php echo esc_url( NBAI_Admin::url( 'reports' ) ); ?>"><?php esc_html_e( 'See exactly what is sent', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a></p>
			<form method="post">
				<?php wp_nonce_field( 'nbai_session' ); ?>
				<input type="hidden" name="nbai_action" value="reports_save">
				<input type="hidden" name="reports_short" value="1">
				<p><label><input type="checkbox" name="reports_enabled" value="1"> <?php esc_html_e( 'Yes, send problem and improvement reports weekly', 'nubocoder-ai-designer-for-beaver-builder' ); ?></label></p>
				<button class="button button-primary"><?php esc_html_e( 'Save my choice', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
				<button class="nbai-ml12 button-link" name="nbai_action" value="reports_dismiss"><?php esc_html_e( 'Not now', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
			</form>
		</div>
		<?php
	}

	/** The Pro launch list banner at the foot of the Session tab: links to the form on the Reports tab. */
	public static function pro_banner(): void {
		?>
		<div class="nbai-banner">
			<div class="nbai-banner__body">
				<p class="nbai-banner__eyebrow"><?php esc_html_e( 'Pro version coming', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
				<p class="nbai-banner__title"><?php esc_html_e( 'Join our list and we will let you know when the Pro version launches.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
				<p class="nbai-banner__text"><?php esc_html_e( 'If you have sent reports or improvements for the plugin, you also get an early bird discount.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
			</div>
			<a class="nbai-banner__button button button-primary button-hero" href="<?php echo esc_url( NBAI_Admin::url( 'reports' ) . '#nbai-pro-list' ); ?>"><?php esc_html_e( 'Join the list', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a>
		</div>
		<?php
	}

	/** The Reports tab. */
	public static function tab(): void {
		$s        = NBAI_Reports::settings();
		$pending  = NBAI_Reports::pending();
		$history  = NBAI_Reports::history();
		$approved = NBAI_Reports::fields();
		$new      = NBAI_Reports::new_fields();
		?>
		<?php if ( NBAI_Reports::unapproved() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This version of the plugin sends new information (marked "new" below). The weekly send is paused until you review it and save.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p></div>
		<?php endif; ?>
		<p><strong><?php echo esc_html( self::invitation() ); ?></strong></p>
		<p><?php esc_html_e( 'This plugin keeps its own errors, and Claude adds the problems it hits and the improvements you ask for ("report this problem", "report this improvement"). Once a week everything waiting is sent to NuboCoder in one report. Nothing is kept or sent while this is off.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>

		<form method="post">
			<?php wp_nonce_field( 'nbai_session' ); ?>
			<input type="hidden" name="nbai_action" value="reports_save">
			<p><label><input type="checkbox" name="reports_enabled" value="1" <?php checked( $s['enabled'] ); ?>> <strong><?php esc_html_e( 'Send problem and improvement reports weekly', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong></label></p>
			<h2><?php esc_html_e( 'What is sent', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
			<table class="nbai-w900 widefat striped">
				<tbody>
				<?php foreach ( self::fields() as $key => list( $label, $why, $required ) ) : ?>
					<tr>
						<td class="nbai-col-28">
							<?php if ( $required ) : ?>
								<input type="checkbox" checked disabled>
							<?php else : ?>
								<input type="checkbox" name="reports_fields[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $s['consent'] ? $approved : NBAI_Reports::DEFAULTS, true ) ); ?>>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $label ); ?><?php echo $required ? ' <em>(' . esc_html__( 'required', 'nubocoder-ai-designer-for-beaver-builder' ) . ')</em>' : ''; ?>
							<?php echo in_array( $key, $new, true ) ? ' <strong class="nbai-orange">' . esc_html__( 'new', 'nubocoder-ai-designer-for-beaver-builder' ) . '</strong>' : ''; ?></td>
						<td class="nbai-muted"><?php echo esc_html( $why ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><label><?php esc_html_e( 'This installation is:', 'nubocoder-ai-designer-for-beaver-builder' ); ?>
				<select name="reports_install">
					<?php
					$names    = array(
						'local'      => 'LOCAL',
						'staging'    => 'STG',
						'production' => 'PRD',
					);
					$detected = NBAI_Reports::detected_install();
					?>
					<option value="">
						<?php
						/* translators: %s: LOCAL, STG or PRD. */
						echo esc_html( sprintf( __( 'Detect it (now: %s)', 'nubocoder-ai-designer-for-beaver-builder' ), $names[ $detected ] ) );
						?>
					</option>
					<?php foreach ( $names as $value => $name ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['install'], $value ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select></label></p>
			<p class="description"><?php esc_html_e( 'Never sent: your pages and templates, your designs and images, users and their emails, keys and passwords.', 'nubocoder-ai-designer-for-beaver-builder' ); ?> <a href="<?php echo esc_url( NBAI_Reports::PRIVACY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a></p>
			<p><button class="button button-primary"><?php esc_html_e( 'Save', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button></p>
		</form>
		<?php
		$consents = NBAI_Reports::consents();
		if ( $s['consent'] ) {
			/* translators: %s: date and time. */
			echo '<p class="nbai-muted">' . esc_html( sprintf( __( 'You approved what is ticked above on %s. Only that is sent.', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Admin::when( (int) $s['consent']['time'] ) ) ) . '</p>';
		}
		if ( $consents ) :
			$cpage = self::page( 'cpaged', count( $consents ) );
			?>
			<details class="nbai-w900" <?php echo NBAI_Admin::arg( 'cpaged' ) ? 'open' : ''; ?>><summary><?php esc_html_e( 'Your choices over time', 'nubocoder-ai-designer-for-beaver-builder' ); ?></summary>
				<table class="widefat striped"><tbody>
				<?php foreach ( array_slice( $consents, ( $cpage - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $c ) : ?>
					<tr><td class="nbai-col-200"><?php echo esc_html( NBAI_Admin::when( (int) $c['time'] ) ); ?></td>
						<td><?php echo esc_html( ( isset( $c['what'] ) && 'reports' !== $c['what'] ? __( 'Email about my reports', 'nubocoder-ai-designer-for-beaver-builder' ) . ' — ' : '' ) . ( $c['enabled'] ? __( 'On', 'nubocoder-ai-designer-for-beaver-builder' ) . ': ' . implode( ', ', $c['fields'] ) : __( 'Off', 'nubocoder-ai-designer-for-beaver-builder' ) ) ); ?></td>
						<td class="nbai-muted"><?php echo esc_html( 'v' . $c['plugin_version'] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<?php NBAI_Admin_Tabs::pagination( count( $consents ), (int) ceil( count( $consents ) / self::PER_PAGE ), 'cpaged' ); ?>
			</details>
		<?php endif; ?>


		<?php self::notify_form(); ?>

		<?php self::pro_form(); ?>

		<?php
		$status  = NBAI_Admin::arg( 'status' );
		$status  = in_array( $status, array( 'pending', 'rejected', 'sent' ), true ) ? $status : '';
		$all     = NBAI_Reports::all_items( $status );
		$waiting = NBAI_Reports::waiting();
		$counts  = array(
			''         => NBAI_Reports::count(),
			'pending'  => count( $waiting ),
			'rejected' => count( $pending ) - count( $waiting ),
			'sent'     => NBAI_Reports::count() - count( $pending ),
		);
		$names   = array(
			''         => __( 'All', 'nubocoder-ai-designer-for-beaver-builder' ),
			'pending'  => __( 'Waiting', 'nubocoder-ai-designer-for-beaver-builder' ),
			'rejected' => __( 'Refused', 'nubocoder-ai-designer-for-beaver-builder' ),
			'sent'     => __( 'Sent', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
		$rpage   = self::page( 'rpaged', count( $all ) );
		$base    = remove_query_arg( array( 'rpaged', 'status' ) );
		?>
		<h2><?php esc_html_e( 'Your reports', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<?php
		$next = wp_next_scheduled( NBAI_Reports::CRON );
		if ( $s['enabled'] && $next ) {
			/* translators: %s: date and time. */
			echo '<p>' . esc_html( sprintf( __( 'Next weekly send: %s.', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Admin::when( (int) $next ) ) ) . '</p>';
		}
		?>
		<ul class="nbai-float-none subsubsub">
			<?php foreach ( $names as $key => $label ) : ?>
				<li><a href="<?php echo esc_url( $key ? add_query_arg( 'status', $key, $base ) : $base ); ?>" <?php echo $key === $status ? 'class="current"' : ''; ?>><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) $counts[ $key ]; ?>)</span></a><?php echo 'sent' !== $key ? ' |' : ''; ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
		self::items( array_slice( $all, ( $rpage - 1 ) * self::PER_PAGE, self::PER_PAGE ) );
		NBAI_Admin_Tabs::pagination( count( $all ), (int) ceil( count( $all ) / self::PER_PAGE ), 'rpaged' );
		if ( $s['enabled'] && $waiting ) :
			$state = NBAI_Reports::state();
			$wait  = $state['next'] > time();
			?>
			<?php if ( '' !== $state['halted'] ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: %s: the service's reason. */
					echo esc_html( sprintf( __( 'The reports service refused the last send (%s). The weekly send waits until you try again with "Send now".', 'nubocoder-ai-designer-for-beaver-builder' ), $state['halted'] ) );
					?>
				</p></div>
			<?php endif; ?>
			<form method="post"><?php wp_nonce_field( 'nbai_session' ); ?>
				<button class="button" name="nbai_action" value="reports_send" <?php disabled( $wait ); ?>><?php esc_html_e( 'Send now', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
				<?php
				if ( $wait ) {
					/* translators: %s: date and time. */
					echo ' <span class="nbai-muted">' . esc_html( sprintf( __( 'The service takes one send per day. Next possible: %s.', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Admin::when( $state['next'] ) ) ) . '</span>';
				}
				?>
			</form>
			<details class="nbai-mt1"><summary><?php esc_html_e( 'Exactly what the next send contains', 'nubocoder-ai-designer-for-beaver-builder' ); ?></summary>
				<pre class="nbai-scrollbox-400"><?php echo esc_html( (string) wp_json_encode( NBAI_Reports::payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
			</details>
		<?php endif; ?>

		<h2><?php esc_html_e( 'History of sends', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<?php if ( ! $history ) : ?>
			<p><em><?php esc_html_e( 'Nothing sent yet.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></em></p>
		<?php else : ?>
			<?php $spage = self::page( 'spaged', count( $history ) ); ?>
			<table class="nbai-w900 widefat striped"><tbody>
			<?php foreach ( array_slice( $history, ( $spage - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $h ) : ?>
				<tr><td class="nbai-col-200"><?php echo esc_html( NBAI_Admin::when( (int) $h['time'] ) ); ?></td>
					<td><?php echo esc_html( $h['result'] ); ?></td>
					<td>
						<?php
						/* translators: %d: number of items. */
						echo esc_html( sprintf( _n( '%d report', '%d reports', (int) $h['count'], 'nubocoder-ai-designer-for-beaver-builder' ), (int) $h['count'] ) );
						?>
					</td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php NBAI_Admin_Tabs::pagination( count( $history ), (int) ceil( count( $history ) / self::PER_PAGE ), 'spaged' ); ?>
			<form method="post"><?php wp_nonce_field( 'nbai_session' ); ?>
				<button class="button" name="nbai_action" value="reports_clear_history" data-nbai-confirm="<?php echo esc_attr__( 'Clear the history of sends, and the sent reports with it? This cannot be undone.', 'nubocoder-ai-designer-for-beaver-builder' ); ?>"><?php esc_html_e( 'Clear history', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button></form>
			<p class="description"><?php esc_html_e( 'Everything at once (waiting reports too): Cleanup tab.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/** The choice of address: the administrator's (shown) or another one. */
	private static function email_choice( string $prefix, string $source, string $email ): void {
		?>
		<p class="nbai-email-choice">
			<label><input type="radio" name="<?php echo esc_attr( $prefix ); ?>_source" value="admin" <?php checked( 'custom' !== $source ); ?>>
				<?php
				/* translators: %s: the administrator's email. */
				echo esc_html( sprintf( __( 'Use the administrator\'s email (%s)', 'nubocoder-ai-designer-for-beaver-builder' ), (string) get_option( 'admin_email' ) ) );
				?>
			</label><br>
			<label><input type="radio" name="<?php echo esc_attr( $prefix ); ?>_source" value="custom" <?php checked( 'custom', $source ); ?>> <?php esc_html_e( 'Use another email:', 'nubocoder-ai-designer-for-beaver-builder' ); ?></label>
			<input type="email" name="<?php echo esc_attr( $prefix ); ?>_email" class="regular-text" value="<?php echo esc_attr( $email ); ?>">
		</p>
		<?php
	}

	/** "Tell me when what I reported is fixed or added" (consent per report). */
	private static function notify_form(): void {
		$n = NBAI_Reports::notify();
		?>
		<h2><?php esc_html_e( 'Hear back about your reports (optional)', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<form method="post" class="nbai-w900 nbai-notify">
			<?php wp_nonce_field( 'nbai_session' ); ?>
			<input type="hidden" name="nbai_action" value="reports_notify">
			<p><label><input type="checkbox" name="notify_on" value="1" <?php checked( $n['on'] ); ?>> <strong><?php esc_html_e( 'Tell me when what I reported is fixed or added', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong></label></p>
			<p class="description"><?php esc_html_e( 'If you leave an email, we write to you only about your reports: when a problem you reported is fixed, or an improvement you asked for is added. The email goes with each report made while this is ticked.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
			<?php self::email_choice( 'notify', $n['source'], $n['email'] ); ?>
			<p class="description"><?php esc_html_e( 'Unticking affects only new reports: the ones already sent keep your email, and we will write to you once when each is resolved.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
			<?php
			if ( $n['on'] ) {
				/* translators: %s: date and time. */
				echo '<p class="nbai-muted">' . esc_html( sprintf( __( 'On since %s.', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Admin::when( $n['since'] ) ) ) . '</p>';
			}
			?>
			<p><button class="button"><?php esc_html_e( 'Save', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button></p>
		</form>
		<?php
	}

	/** The Pro launch list: a clean form; the site keeps nothing. */
	private static function pro_form(): void {
		?>
		<h2 id="nbai-pro-list"><?php esc_html_e( 'If a Pro version launches (optional, separate from the reports)', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<form method="post" class="nbai-w900">
			<?php wp_nonce_field( 'nbai_session' ); ?>
			<input type="hidden" name="nbai_action" value="reports_subscribe">
			<?php self::email_choice( 'pro', 'admin', '' ); ?>
			<p><label><input type="checkbox" name="pro_agree" value="1"> <?php echo esc_html( NBAI_Reports::pro_consent() ); ?></label></p>
			<p class="description"><?php esc_html_e( 'We will send you an email to confirm first. We store your email and this site\'s identifier. This site keeps nothing: to leave the list, use the link in any of our emails.', 'nubocoder-ai-designer-for-beaver-builder' ); ?> <a href="<?php echo esc_url( NBAI_Reports::PRIVACY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a></p>
			<p><button class="button"><?php esc_html_e( 'Join the list', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button></p>
		</form>
		<?php
	}

	/** A report's text: the first ~200 characters, the rest behind "Show more". */
	private static function text( string $text ): void {
		if ( mb_strlen( $text ) <= 220 ) {
			echo esc_html( $text );
			return;
		}
		$cut = mb_substr( $text, 0, 200 );
		$cut = preg_replace( '/\s+\S*$/u', '', $cut ); // End on a whole word.
		echo '<details class="nbai-more"><summary class="nbai-summary"><span class="nbai-cut">' . esc_html( $cut ) . '… <a>' . esc_html__( 'Show more', 'nubocoder-ai-designer-for-beaver-builder' ) . '</a></span>'
			. '<a class="nbai-less">' . esc_html__( 'Show less', 'nubocoder-ai-designer-for-beaver-builder' ) . '</a></summary>'
			. '<div class="nbai-pre-line">' . esc_html( $text ) . '</div></details>';
	}

	/** The current page of a list (1 when out of range). */
	private static function page( string $arg, int $total ): int {
		$p = max( 1, absint( NBAI_Admin::arg( $arg ) ) );
		return $p > max( 1, (int) ceil( $total / self::PER_PAGE ) ) ? 1 : $p;
	}

	private static function items( array $items ): void {
		if ( ! $items ) {
			echo '<p><em>' . esc_html__( 'None.', 'nubocoder-ai-designer-for-beaver-builder' ) . '</em></p>';
			return;
		}
		$kinds = array(
			'error'       => __( 'Error', 'nubocoder-ai-designer-for-beaver-builder' ),
			'problem'     => __( 'Problem', 'nubocoder-ai-designer-for-beaver-builder' ),
			'improvement' => __( 'Improvement', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
		?>
		<table class="nbai-w900 widefat striped">
			<thead><tr><th class="nbai-col-150"><?php esc_html_e( 'Status', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th><th class="nbai-col-120"><?php esc_html_e( 'Kind', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th><th><?php esc_html_e( 'Report', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th><th class="nbai-col-70"></th></tr></thead>
			<tbody>
		<?php foreach ( $items as $i ) : ?>
			<tr>
				<td>
					<?php if ( 'sent' === $i['status'] ) : ?>
						<span class="nbai-green">&#10003; <?php esc_html_e( 'Sent', 'nubocoder-ai-designer-for-beaver-builder' ); ?></span><br><span class="nbai-muted"><?php echo esc_html( NBAI_Admin::when( (int) $i['sent_at'] ) ); ?></span>
					<?php elseif ( 'rejected' === $i['status'] ) : ?>
						<span class="nbai-red"><?php esc_html_e( 'Refused by the service', 'nubocoder-ai-designer-for-beaver-builder' ); ?></span><br><span class="nbai-muted"><?php echo esc_html( $i['rejected'] ); ?></span>
					<?php elseif ( ! empty( $i['last_error'] ) ) : ?>
						<span class="nbai-orange"><?php esc_html_e( 'Not sent yet', 'nubocoder-ai-designer-for-beaver-builder' ); ?></span><br><span class="nbai-muted" title="<?php echo esc_attr( $i['last_error'] ); ?>"><?php esc_html_e( 'retried with the next send', 'nubocoder-ai-designer-for-beaver-builder' ); ?></span>
					<?php else : ?>
						<?php esc_html_e( 'Waiting', 'nubocoder-ai-designer-for-beaver-builder' ); ?>
					<?php endif; ?>
				</td>
				<td><strong><?php echo esc_html( isset( $kinds[ $i['kind'] ] ) ? $kinds[ $i['kind'] ] : $i['kind'] ); ?></strong><br><span class="nbai-muted"><?php echo esc_html( NBAI_Admin::when( (int) $i['time'] ) ); ?></span></td>
				<td class="nbai-wrap-any"><?php self::text( (string) $i['text'] ); ?>
					<?php if ( 'error' === $i['kind'] ) : ?>
						<br><code><?php echo esc_html( $i['route'] ); ?></code>
						<?php
						/* translators: %d: how many times the error happened. */
						echo esc_html( ' ' . sprintf( _n( '%d time', '%d times', (int) $i['count'], 'nubocoder-ai-designer-for-beaver-builder' ), (int) $i['count'] ) );
						?>
					<?php endif; ?>
				</td>
				<td>
					<?php if ( 'sent' !== $i['status'] ) : ?>
						<form method="post"><?php wp_nonce_field( 'nbai_session' ); ?>
							<input type="hidden" name="item" value="<?php echo esc_attr( $i['id'] ); ?>">
							<button class="nbai-red button-link" name="nbai_action" value="reports_delete"><?php esc_html_e( 'Delete', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button></form>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}
}
