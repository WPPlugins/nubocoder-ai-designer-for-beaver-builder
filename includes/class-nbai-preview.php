<?php
/**
 * Preview links: a template (or one of its backups) rendered alone on a blank
 * page, for the session only, so the Skill's client tools can measure it and
 * the user can look at it. With `measure=1` it serves a page that loads the
 * preview in a frame at `width` and measures it (assets/measure-core.js) into <pre id="nbai-out">,
 * which headless Chrome reads with --dump-dom.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Preview {

	const PARAM = 'nbai_preview';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'render' ), 0 );
	}

	/** The preview URL of a template or a backup (valid while this session is open). */
	public static function url( $id, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					self::PARAM => $id,
					'nbai_t'    => self::token( $id ),
				),
				$args
			),
			home_url( '/' )
		);
	}

	private static function token( $id ) {
		$s = NBAI_Access::session();
		return $s ? substr( hash_hmac( 'sha256', 'preview|' . $id, $s['key_hash'] ), 0, 32 ) : '';
	}

	public static function render() {
		if ( ! isset( $_GET[ self::PARAM ], $_GET['nbai_t'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id    = absint( $_GET[ self::PARAM ] ); // phpcs:ignore WordPress.Security.NonceVerification
		$token = sanitize_text_field( wp_unslash( $_GET['nbai_t'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$valid = $token && hash_equals( self::token( $id ), $token );
		$post  = get_post( $id );
		if ( $valid && $post && NBAI_Backups::TYPE === $post->post_type ) {
			$valid = NBAI_Owner::can_edit( $post->post_parent );
		} elseif ( $valid ) {
			$valid = 'fl-builder-template' === get_post_type( $id );
		}
		if ( ! $valid ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! empty( $_GET['measure'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::measure_page( $id );
			exit;
		}

		$render = $id;
		$temp   = 0;
		if ( NBAI_Backups::TYPE === $post->post_type ) {
			// A backup renders through a temporary copy of its state, deleted right after.
			$temp   = self::backup_copy( $id );
			$render = $temp;
		}
		FLBuilder::enqueue_layout_styles_scripts_by_id( $render );
		wp_register_style( 'nbai-preview', false, array(), NBAI_VERSION );
		wp_enqueue_style( 'nbai-preview' );
		wp_add_inline_style( 'nbai-preview', 'html { margin-top: 0 !important; } #wpadminbar { display: none; } #nbai-out { display: none; }' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( get_the_title( $id ) ); ?></title>
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'nbai-preview' ); ?>>
		<?php FLBuilder::render_content_by_id( $render ); ?>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
		if ( $temp ) {
			wp_delete_post( $temp, true );
		}
		exit;
	}

	/**
	 * The measuring page: the preview in a same-origin frame at the asked
	 * width and viewport height (a browser window can't be narrower than
	 * ~500px), measured by assets/measure-core.js, the result in
	 * <pre id="nbai-out"> for headless Chrome's --dump-dom.
	 */
	private static function measure_page( $id ) {
		$width = isset( $_GET['width'] ) ? max( 200, min( 3000, absint( $_GET['width'] ) ) ) : 1195; // phpcs:ignore WordPress.Security.NonceVerification
		$vh    = isset( $_GET['vh'] ) ? max( 300, min( 5000, absint( $_GET['vh'] ) ) ) : 1000; // phpcs:ignore WordPress.Security.NonceVerification
		$src   = self::url( $id );
		$ver   = static fn( string $file ): string => (string) filemtime( NBAI_DIR . '/assets/' . $file );
		wp_register_script( 'nbai-measure-core', plugins_url( 'assets/measure-core.js', NBAI_FILE ), array(), $ver( 'measure-core.js' ), false );
		wp_register_script( 'nbai-measure-page', plugins_url( 'assets/measure-page.js', NBAI_FILE ), array( 'nbai-measure-core' ), $ver( 'measure-page.js' ), false );
		wp_add_inline_script(
			'nbai-measure-page',
			'var NBAIMeasurePage = ' . wp_json_encode(
				array(
					'width'   => $width,
					'vh'      => $vh,
					'src'     => $src,
					// Named in the layout but BB doesn't know them: it writes no CSS for them.
					'unknown' => NBAI_Fonts::unknown_in( FLBuilderModel::get_layout_data( 'published', $id ) ),
				)
			) . ';',
			'before'
		);
		wp_register_style( 'nbai-measure-page', plugins_url( 'assets/measure-page.css', NBAI_FILE ), array(), $ver( 'measure-page.css' ) );
		// A standalone page (no theme, no wp_head): only its own registered assets are printed.
		?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">
		<?php wp_print_styles( 'nbai-measure-page' ); ?>
</head>
<body><pre id="nbai-out">pending</pre>
		<?php wp_print_scripts( 'nbai-measure-page' ); ?>
</body></html>
		<?php
	}

	/** A draft template holding a backup's state, to render it. */
	private static function backup_copy( $backup_id ) {
		$state = NBAI_Backups::state( $backup_id );
		$tmp   = wp_insert_post(
			array(
				'post_type'   => 'fl-builder-template',
				'post_status' => 'draft',
				'post_title'  => 'nbai backup preview',
			)
		);
		if ( is_array( $state ) && $tmp ) {
			NBAI_Templates::put( $state, $tmp );
		}
		return $tmp;
	}
}
