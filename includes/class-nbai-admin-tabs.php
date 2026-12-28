<?php
/**
 * The tabs of Tools → BB AI Designer (NBAI_Admin draws the frame and handles
 * the forms): session, changes to apply, templates, custom modules, log and
 * cleanup.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Admin_Tabs {

	/**
	 * Site-wide changes Claude proposed (NBAI_Proposals): each with what it
	 * changes, Apply and Discard; then the latest done ones.
	 */
	public static function proposals(): void {
		$kinds   = NBAI_Proposals::kinds();
		$pending = NBAI_Proposals::pending();
		?>
		<p><?php esc_html_e( 'Claude builds and changes templates on its own, but it never changes your whole site by itself. Changes that reach every page (site defaults, the theme\'s header and footer, custom modules) wait here until you apply them.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
		<?php if ( ! $pending ) : ?>
			<p><strong><?php esc_html_e( 'Nothing waiting.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong></p>
		<?php endif; ?>
		<?php foreach ( $pending as $p ) : ?>
			<div class="nbai-w900 card nbai-proposal">
				<h2 class="nbai-mt0"><?php echo esc_html( $kinds[ $p['kind'] ] ?? $p['kind'] ); ?></h2>
				<p class="description">
					<?php
					/* translators: %s: date and time. */
					printf( esc_html__( 'Proposed %s.', 'nubocoder-ai-designer-for-beaver-builder' ), esc_html( NBAI_Admin::when( (int) $p['created'] ) ) );
					?>
				</p>
				<?php $view = NBAI_Proposal_View::view( $p ); ?>
				<?php if ( null !== $view ) : ?>
					<?php self::proposal_changes( $view ); ?>
				<?php else : ?>
					<ul class="nbai-proposal__plan">
						<?php foreach ( array_slice( $p['plan'], 0, 80 ) as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
						<?php if ( count( $p['plan'] ) > 80 ) : ?>
							<li><?php echo esc_html( sprintf( '… +%d', count( $p['plan'] ) - 80 ) ); ?></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
				<details><summary><?php esc_html_e( 'Exactly what would be written', 'nubocoder-ai-designer-for-beaver-builder' ); ?></summary>
					<pre class="nbai-scrollbox-300"><?php echo esc_html( (string) wp_json_encode( $p['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
				</details>
				<form method="post">
					<?php wp_nonce_field( 'nbai_session' ); ?>
					<input type="hidden" name="proposal" value="<?php echo esc_attr( $p['id'] ); ?>">
					<?php if ( ! empty( $p['fonts'] ) ) : ?>
						<p><label><input type="checkbox" name="fonts_ok" value="1">
							<?php esc_html_e( 'Also download these fonts from Google Fonts (fonts.googleapis.com and fonts.gstatic.com) and install them on this site. Google receives this site\'s address with the request.', 'nubocoder-ai-designer-for-beaver-builder' ); ?>
						</label></p>
						<ul class="nbai-disc">
							<?php foreach ( $p['fonts'] as $url ) : ?>
								<li><code><?php echo esc_html( NBAI_Fonts::families_of( (string) $url ) ); ?></code></li>
							<?php endforeach; ?>
						</ul>
						<p class="description"><?php esc_html_e( 'Unticked: the defaults are applied without the fonts, and pages use a fallback font until you install them yourself.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
					<?php endif; ?>
					<p>
						<button class="button button-primary" name="nbai_action" value="proposal_apply"><?php esc_html_e( 'Apply', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
						<button class="button" name="nbai_action" value="proposal_discard"><?php esc_html_e( 'Discard', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
					</p>
				</form>
			</div>
		<?php endforeach; ?>
		<?php
		$done = array_filter( NBAI_Proposals::all(), fn( $p ) => 'pending' !== $p['status'] );
		uasort( $done, fn( $a, $b ) => ( $b['done'] ?? 0 ) <=> ( $a['done'] ?? 0 ) );
		if ( ! $done ) {
			return;
		}
		$labels = array(
			'applied'   => __( 'Applied', 'nubocoder-ai-designer-for-beaver-builder' ),
			'discarded' => __( 'Discarded', 'nubocoder-ai-designer-for-beaver-builder' ),
			'failed'    => __( 'Failed', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
		?>
		<h2><?php esc_html_e( 'Done', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<table class="nbai-w900 widefat striped"><tbody>
			<?php foreach ( array_slice( $done, 0, 15 ) as $p ) : ?>
				<tr>
					<td class="nbai-col-200"><?php echo esc_html( NBAI_Admin::when( (int) ( $p['done'] ?? $p['created'] ) ) ); ?></td>
					<td><?php echo esc_html( $kinds[ $p['kind'] ] ?? $p['kind'] ); ?></td>
					<td class="nbai-col-120"><?php echo esc_html( $labels[ $p['status'] ] ?? $p['status'] ); ?><?php echo isset( $p['result']['error'] ) ? '<br><span class="nbai-red">' . esc_html( $p['result']['error'] ) . '</span>' : ''; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody></table>
		<?php
	}

	/**
	 * A proposal's changes as NBAI_Proposal_View groups them: one folding
	 * table per group (open when the whole proposal is short).
	 */
	private static function proposal_changes( array $view ): void {
		if ( ! $view['changes'] ) {
			echo '<p><strong>' . esc_html__( 'The site already has every value of this proposal: applying it changes nothing.', 'nubocoder-ai-designer-for-beaver-builder' ) . '</strong></p>';
			return;
		}
		$open = $view['changes'] <= 15;
		?>
		<p class="nbai-proposal__count">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of values, 2: number of groups. */
					_n( '%1$d value changes, in %2$d group.', '%1$d values change, in %2$d groups.', $view['changes'], 'nubocoder-ai-designer-for-beaver-builder' ),
					$view['changes'],
					count( $view['groups'] )
				)
			);
			if ( $view['same'] ) {
				echo ' ' . esc_html(
					sprintf(
						/* translators: %d: number of values. */
						_n( '%d more is already as proposed (not listed).', '%d more are already as proposed (not listed).', $view['same'], 'nubocoder-ai-designer-for-beaver-builder' ),
						$view['same']
					)
				);
			}
			if ( ! $open ) {
				echo ' ' . esc_html__( 'Open a group to see its values.', 'nubocoder-ai-designer-for-beaver-builder' );
			}
			?>
		</p>
		<?php foreach ( $view['groups'] as $group ) : ?>
			<?php $count = array_sum( array_map( fn( $r ) => count( $r['values'] ), $group['rows'] ) ); ?>
			<details class="nbai-proposal__group" <?php echo $open ? 'open' : ''; ?>>
				<summary><strong><?php echo esc_html( $group['title'] ); ?></strong>
					<span class="nbai-proposal__n">
						<?php
						/* translators: %d: number of values. */
						echo esc_html( sprintf( _n( '%d change', '%d changes', $count, 'nubocoder-ai-designer-for-beaver-builder' ), $count ) );
						?>
					</span>
				</summary>
				<table class="widefat nbai-proposal__table">
					<thead><tr>
						<th><?php esc_html_e( 'Setting', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
						<th><?php esc_html_e( 'Now', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
						<th aria-hidden="true"></th>
						<th><?php esc_html_e( 'Proposed', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $group['rows'] as $row ) : ?>
						<?php foreach ( $row['values'] as $i => $v ) : ?>
							<tr<?php echo $i ? ' class="nbai-proposal__more"' : ''; ?>>
								<td>
									<?php if ( ! $i ) : ?>
										<strong><?php echo esc_html( $row['label'] ); ?></strong>
									<?php endif; ?>
									<?php if ( '' !== $v['device'] || count( $row['values'] ) > 1 ) : ?>
										<span class="nbai-proposal__device"><?php echo esc_html( '' !== $v['device'] ? $v['device'] : __( 'All screens', 'nubocoder-ai-designer-for-beaver-builder' ) ); ?></span>
									<?php endif; ?>
								</td>
								<td class="nbai-proposal__before"><?php self::proposal_value( $v['before'], ! empty( $row['plain'] ) ); ?></td>
								<td class="nbai-proposal__arrow" aria-hidden="true">→</td>
								<td class="nbai-proposal__after"><?php self::proposal_value( $v['after'], ! empty( $row['plain'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		<?php endforeach; ?>
		<?php
	}

	/** One value: a swatch for colors, "not set" for none, long text cut; $plain: a description, not a value. */
	private static function proposal_value( $value, bool $plain = false ): void {
		$text = NBAI_Proposal_View::text( $value );
		if ( $plain ) {
			echo esc_html( $text );
			return;
		}
		if ( '' === $text ) {
			echo '<em class="nbai-proposal__unset">' . esc_html__( 'not set', 'nubocoder-ai-designer-for-beaver-builder' ) . '</em>';
			return;
		}
		if ( NBAI_Proposal_View::is_color( $text ) ) {
			echo '<span class="nbai-proposal__swatch" style="background:' . esc_attr( $text ) . '"></span>';
		}
		$short = mb_strlen( $text ) > 90 ? mb_substr( $text, 0, 90 ) . '…' : $text;
		echo '<code title="' . esc_attr( $text ) . '">' . esc_html( $short ) . '</code>';
	}

	/** The session switch, the one-time prompt, security and the add-ons' settings. */
	public static function session( ?array $opened ): void {
		$session = NBAI_Access::session();
		?>
		<p><?php esc_html_e( 'Your own AI agent (Claude) builds your HTML/CSS designs as Beaver Builder templates on this site, and changes them later on request. It only creates templates and only changes its own: it never writes pages or posts.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>

		<?php NBAI_Admin_Reports::invite(); ?>

		<?php if ( NBAI_Plugin::bb_active() && NBAI_Proposals::pending() ) : ?>
			<div class="notice notice-warning inline"><p><a href="<?php echo esc_url( NBAI_Admin::url( 'proposals' ) ); ?>"><?php esc_html_e( 'Claude proposed changes to your whole site: review and apply them.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Design session', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<?php if ( $session ) : ?>
			<p>
				<strong class="nbai-green"><?php esc_html_e( 'ENABLED', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong> —
				<?php
				/* translators: %s: date and time the session ends. */
				printf( esc_html__( 'ends %s (or when Claude closes it).', 'nubocoder-ai-designer-for-beaver-builder' ), esc_html( NBAI_Admin::when( (int) $session['expires'] ) ) );
				?>
			</p>
		<?php else : ?>
			<p><strong><?php esc_html_e( 'DISABLED', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong> — <?php esc_html_e( 'the API answers nothing until you enable a session.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'nbai_session' ); ?>
			<?php if ( $session ) : ?>
				<button class="button" name="nbai_action" value="enable"><?php esc_html_e( 'New key (ends the current session)', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
				<button class="button button-primary" name="nbai_action" value="disable"><?php esc_html_e( 'DISABLE', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
			<?php elseif ( ! NBAI_Plugin::bb_active() ) : ?>
				<p class="description"><?php esc_html_e( 'Activate Beaver Builder to enable a session.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
			<?php else : ?>
				<button class="button button-primary" name="nbai_action" value="enable"><?php esc_html_e( 'ENABLE for 24 hours', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
			<?php endif; ?>
		</form>
		<?php if ( NBAI_Plugin::bb_active() ) : ?>
			<p class="description nbai-w900 nbai-mt1"><?php esc_html_e( 'ENABLE opens WordPress\'s own Authorize Application screen. Approve it to create an Application Password for your account, then you come back here to copy the text for Claude. Claude works as you, but that password only works with this plugin\'s API, and only while a session is open.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
			<p class="description nbai-w900"><?php esc_html_e( 'Old ones do nothing while this plugin is active. Revoke them when you no longer need them, and before you deactivate the plugin (WordPress would then accept them anywhere):', 'nubocoder-ai-designer-for-beaver-builder' ); ?>
				<a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'your Application Passwords', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a>.</p>
		<?php endif; ?>

		<?php if ( $opened ) : ?>
			<h2><?php esc_html_e( 'Paste this into Claude', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
			<p><strong><?php esc_html_e( 'Copy it now: the password and the key are shown only once.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong> <?php esc_html_e( 'Treat it like a password: anyone with it can build templates on this site, as you, until the session ends.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
			<textarea readonly rows="14" class="large-text code nbai-prompt"><?php echo esc_textarea( NBAI_Admin::prompt( $opened ) ); ?></textarea>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Security', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Claude can only build and change templates. It sends no code: the plugin refuses CSS and JavaScript, and cleans everything else first (no scripts, event attributes or javascript: links reach your templates; inline styles keep only what WordPress allows in posts). CSS a design needs goes in a file on your computer that you paste in Appearance → Customize → Additional CSS. Changes to your whole site wait in Changes to apply until you apply them.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>

		<?php
		do_action( 'nbai_admin_settings' );
		NBAI_Admin_Reports::pro_banner();
	}

	/**
	 * The filter bar of a list tab: date range, plus the tab's own fields.
	 *
	 * @param string   $tab   templates or log.
	 * @param callable $extra Prints the tab's own fields.
	 */
	private static function filters( string $tab, callable $extra ): void {
		?>
		<form method="get" class="nbai-filters-bar nbai-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( NBAI_Admin::PAGE ); ?>">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php $extra(); ?>
			<label><?php esc_html_e( 'From', 'nubocoder-ai-designer-for-beaver-builder' ); ?> <input type="date" name="from" value="<?php echo esc_attr( NBAI_Admin::date_arg( 'from' ) ); ?>"></label>
			<label><?php esc_html_e( 'To', 'nubocoder-ai-designer-for-beaver-builder' ); ?> <input type="date" name="to" value="<?php echo esc_attr( NBAI_Admin::date_arg( 'to' ) ); ?>"></label>
			<button class="button"><?php esc_html_e( 'Filter', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
			<a class="button-link" href="<?php echo esc_url( NBAI_Admin::url( $tab ) ); ?>"><?php esc_html_e( 'Reset', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a>
		</form>
		<?php
	}

	/**
	 * Page links under a list ("N items" and the pages).
	 *
	 * @param int    $total Items in all.
	 * @param int    $pages Pages.
	 * @param string $arg   The query arg of this list's page (two lists on one tab need two).
	 */
	public static function pagination( int $total, int $pages, string $arg = 'paged' ): void {
		?>
		<div class="nbai-w960 tablenav bottom"><div class="tablenav-pages">
			<span class="displaying-num">
				<?php
				/* translators: %s: number of items. */
				echo esc_html( sprintf( _n( '%s item', '%s items', $total, 'nubocoder-ai-designer-for-beaver-builder' ), number_format_i18n( $total ) ) );
				?>
			</span>
			<?php
			if ( $pages > 1 ) {
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( $arg, '%#%' ),
							'format'  => '',
							'current' => max( 1, absint( NBAI_Admin::arg( $arg ) ) ),
							'total'   => $pages,
						)
					)
				);
			}
			?>
		</div></div>
		<?php
	}

	/** Templates: the plugin's own (with backups) and the others, which the admin may allow one by one. */
	public static function templates(): void {
		$search = NBAI_Admin::arg( 's' );
		$from   = NBAI_Admin::date_arg( 'from' );
		$to     = NBAI_Admin::date_arg( 'to' );
		$args   = array(
			'post_type'      => 'fl-builder-template',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => NBAI_Admin::PER_PAGE,
			'paged'          => NBAI_Admin::paged(),
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( $from || $to ) {
			$args['date_query'] = array(
				array_filter(
					array(
						'column'    => 'post_modified',
						'after'     => $from,
						'before'    => $to,
						'inclusive' => true,
					)
				),
			);
		}
		$query = new WP_Query( $args );
		?>
		<p><?php esc_html_e( 'Claude may change the templates it created. It may change another one only if you allow it here.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
		<?php
		self::filters(
			'templates',
			function () use ( $search ) {
				?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search templates', 'nubocoder-ai-designer-for-beaver-builder' ); ?>">
				<?php
			}
		);
		?>
		<table class="nbai-w960 widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Template', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Modified', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Claude', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Backups', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $query->posts ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No templates found.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $query->posts as $p ) : ?>
				<?php
				$own     = NBAI_Owner::is_own( $p->ID );
				$allowed = NBAI_Owner::is_allowed( $p->ID );
				$backups = $own || $allowed ? NBAI_Backups::of( $p->ID ) : array();
				?>
				<tr>
					<td><a href="<?php echo esc_url( FLBuilderModel::get_edit_url( $p->ID ) ); ?>"><?php echo esc_html( $p->post_title ); ?></a> <span class="nbai-muted">#<?php echo (int) $p->ID; ?></span></td>
					<td class="nbai-nowrap"><?php echo esc_html( NBAI_Admin::when( (int) get_post_modified_time( 'U', true, $p ) ) ); ?></td>
					<?php self::claude_cells( (int) $p->ID, (bool) $own, $allowed, $backups ); ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::pagination( (int) $query->found_posts, (int) $query->max_num_pages );
	}

	/**
	 * The "Claude" and "Backups" cells of a templates or modules row: who may
	 * change it (created it / allow toggle) and its restore buttons.
	 *
	 * @param array[] $backups NBAI_Backups::of().
	 */
	private static function claude_cells( int $id, bool $own, bool $allowed, array $backups ): void {
		?>
		<td>
			<?php if ( $own ) : ?>
				<?php esc_html_e( 'created it', 'nubocoder-ai-designer-for-beaver-builder' ); ?>
			<?php else : ?>
				<form method="post" class="nbai-inline">
					<?php wp_nonce_field( 'nbai_session' ); ?>
					<input type="hidden" name="template" value="<?php echo (int) $id; ?>">
					<button class="button button-small" name="nbai_action" value="<?php echo $allowed ? 'disallow' : 'allow'; ?>"><?php echo $allowed ? esc_html__( 'Allowed — withdraw', 'nubocoder-ai-designer-for-beaver-builder' ) : esc_html__( 'Allow changes', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
				</form>
			<?php endif; ?>
		</td>
		<td>
			<?php foreach ( $backups as $b ) : ?>
				<form method="post" class="nbai-inline">
					<?php wp_nonce_field( 'nbai_session' ); ?>
					<input type="hidden" name="template" value="<?php echo (int) $id; ?>">
					<input type="hidden" name="backup" value="<?php echo (int) $b['id']; ?>">
					<button class="button button-small" name="nbai_action" value="restore" title="<?php echo esc_attr( $b['title'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: date. */ __( 'Restore %s', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Admin::when( (int) strtotime( $b['date'] . ' UTC' ) ) ) ); ?></button>
				</form>
			<?php endforeach; ?>
		</td>
		<?php
	}

	/** Simple Module Creator modules: Claude may change the ones it created, or the ones allowed here. */
	public static function modules(): void {
		$modules = NBAI_Smc::modules();
		?>
		<p><?php esc_html_e( 'Simple Module Creator modules on this site. Claude can place any of them in templates; it may change the ones it created, and another one only if you allow it here. Deleting modules is done in Simple Module Creator.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Module', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Type in layouts', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Claude', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Backups', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $modules ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No modules found.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $modules as $m ) : ?>
				<?php
				$allowed = NBAI_Owner::is_allowed( $m['id'], NBAI_Smc::POST_TYPE );
				$backups = $m['own'] || $allowed ? NBAI_Backups::of( $m['id'] ) : array();
				?>
				<tr>
					<td><a href="<?php echo esc_url( (string) get_edit_post_link( $m['id'] ) ); ?>"><?php echo esc_html( $m['title'] ); ?></a> <span class="nbai-muted">#<?php echo (int) $m['id']; ?></span></td>
					<td><code><?php echo esc_html( $m['class_name'] ); ?></code></td>
					<?php self::claude_cells( (int) $m['id'], (bool) $m['own'], $allowed, $backups ); ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	public static function log(): void {
		$action = NBAI_Log_Action::tryFrom( NBAI_Admin::arg( 'log_action' ) );
		$found  = NBAI_Log::find( $action, NBAI_Admin::date_arg( 'from' ), NBAI_Admin::date_arg( 'to' ) );
		$total  = count( $found );
		$rows   = array_slice( $found, ( NBAI_Admin::paged() - 1 ) * NBAI_Admin::PER_PAGE, NBAI_Admin::PER_PAGE );
		?>
		<p>
			<?php
			/* translators: %d: number of log lines kept. */
			echo esc_html( sprintf( __( 'One line per change Claude made through the API. The newest %d are kept.', 'nubocoder-ai-designer-for-beaver-builder' ), NBAI_Log::KEEP ) );
			?>
		</p>
		<?php
		self::filters(
			'log',
			function () use ( $action ) {
				?>
				<select name="log_action">
					<option value=""><?php esc_html_e( 'All actions', 'nubocoder-ai-designer-for-beaver-builder' ); ?></option>
					<?php foreach ( NBAI_Log_Action::cases() as $case ) : ?>
						<option value="<?php echo esc_attr( $case->value ); ?>" <?php selected( $action?->value, $case->value ); ?>><?php echo esc_html( $case->value ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
			}
		);
		?>
		<table class="nbai-w960 widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Date', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Action', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Target', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
				<th><?php esc_html_e( 'Summary', 'nubocoder-ai-designer-for-beaver-builder' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No log lines found.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $e ) : ?>
				<tr>
					<td class="nbai-nowrap"><?php echo esc_html( NBAI_Admin::when( (int) $e['time'] ) ); ?></td>
					<td><?php echo esc_html( $e['action'] ); ?></td>
					<td><?php echo esc_html( $e['target'] ? '#' . $e['target'] : '' ); ?></td>
					<td><?php echo esc_html( $e['summary'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::pagination( $total, (int) ceil( $total / NBAI_Admin::PER_PAGE ) );
	}

	/** What the Cleanup tab can delete: key => [ count, title, what is lost ]. */
	private static function cleanup_items(): array {
		return array(
			'log'     => array(
				NBAI_Log::count(),
				__( 'Delete the whole log', 'nubocoder-ai-designer-for-beaver-builder' ),
				__( 'Every line of the log: the record of what Claude built, changed, restored and deleted on this site.', 'nubocoder-ai-designer-for-beaver-builder' ),
			),
			'reports' => array(
				NBAI_Reports::count(),
				__( 'Delete all reports', 'nubocoder-ai-designer-for-beaver-builder' ),
				__( 'Every problem and improvement report kept on this site, waiting or already sent, and the history of sends. Your reports choice and the record of your consent stay.', 'nubocoder-ai-designer-for-beaver-builder' ),
			),
			'backups' => array(
				NBAI_Backups::count(),
				__( 'Delete all backups', 'nubocoder-ai-designer-for-beaver-builder' ),
				__( 'Every backup of every template. You will no longer be able to restore any template to how it was before a change by Claude.', 'nubocoder-ai-designer-for-beaver-builder' ),
			),
		);
	}

	/** Cleanup: delete the whole log or all backups, each behind a second confirmation screen. */
	public static function cleanup(): void {
		$items   = self::cleanup_items();
		$cleared = NBAI_Admin::arg( 'cleared' );
		$confirm = NBAI_Admin::arg( 'confirm' );

		if ( isset( $items[ $cleared ] ) ) {
			$n    = absint( NBAI_Admin::arg( 'n' ) );
			$done = array(
				/* translators: %d: number of log lines. */
				'log'     => sprintf( _n( 'Deleted %d log line.', 'Deleted %d log lines.', $n, 'nubocoder-ai-designer-for-beaver-builder' ), $n ),
				/* translators: %d: number of reports. */
				'reports' => sprintf( _n( 'Deleted %d report.', 'Deleted %d reports.', $n, 'nubocoder-ai-designer-for-beaver-builder' ), $n ),
				/* translators: %d: number of backups. */
				'backups' => sprintf( _n( 'Deleted %d backup.', 'Deleted %d backups.', $n, 'nubocoder-ai-designer-for-beaver-builder' ), $n ),
			);
			echo '<div class="notice notice-success"><p>' . esc_html( $done[ $cleared ] ) . '</p></div>';
		}

		if ( isset( $items[ $confirm ] ) && $items[ $confirm ][0] ) {
			list( $count, $title, $lost ) = $items[ $confirm ];
			?>
			<div class="nbai-danger-box">
				<h2 class="nbai-mt0 nbai-red"><?php echo esc_html( $title ); ?> — <?php esc_html_e( 'are you sure?', 'nubocoder-ai-designer-for-beaver-builder' ); ?></h2>
				<p><strong><?php esc_html_e( 'This cannot be undone.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></strong> <?php esc_html_e( 'What is deleted here is gone for good: there is no trash, no backup of it and no way to get it back.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
				<p>
					<?php
					/* translators: %s: number of items. */
					echo esc_html( sprintf( __( 'You are about to delete %s:', 'nubocoder-ai-designer-for-beaver-builder' ), number_format_i18n( $count ) ) ) . ' ' . esc_html( $lost );
					?>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'nbai_session' ); ?>
					<input type="hidden" name="nbai_action" value="<?php echo esc_attr( 'clear_' . $confirm ); ?>">
					<p><label><input type="checkbox" name="nbai_understood" value="1" required> <?php esc_html_e( 'I understand that this is permanent and cannot be undone.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></label></p>
					<p>
						<button class="nbai-button-danger button button-primary"><?php esc_html_e( 'Yes, delete permanently', 'nubocoder-ai-designer-for-beaver-builder' ); ?></button>
						<a class="button" href="<?php echo esc_url( NBAI_Admin::url( 'cleanup' ) ); ?>"><?php esc_html_e( 'Cancel', 'nubocoder-ai-designer-for-beaver-builder' ); ?></a>
					</p>
				</form>
			</div>
			<?php
			return;
		}
		?>
		<p><?php esc_html_e( 'Free up space if you no longer need the log, the reports or the backups. Your templates themselves are not touched.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></p>
		<?php foreach ( $items as $key => list( $count, $title, $lost ) ) : ?>
			<div class="nbai-w640 card">
				<h2 class="title"><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $lost ); ?></p>
				<p>
					<?php
					/* translators: %s: number of items. */
					echo esc_html( sprintf( __( 'Stored now: %s.', 'nubocoder-ai-designer-for-beaver-builder' ), number_format_i18n( $count ) ) );
					?>
				</p>
				<?php if ( $count ) : ?>
					<p><a class="nbai-button-danger-outline button" href="<?php echo esc_url( add_query_arg( 'confirm', $key, NBAI_Admin::url( 'cleanup' ) ) ); ?>"><?php echo esc_html( $title ); ?>…</a></p>
				<?php else : ?>
					<p><em><?php esc_html_e( 'Nothing to delete.', 'nubocoder-ai-designer-for-beaver-builder' ); ?></em></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<?php
	}
}
