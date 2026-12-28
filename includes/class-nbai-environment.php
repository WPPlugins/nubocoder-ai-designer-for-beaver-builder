<?php
/**
 * What the Skill needs to know before working, in one compact answer:
 * versions and compatibility, what this BB can do, the active features, the
 * site's defaults, palette and components, menus, existing headers/footers,
 * the plugin's own templates and César's companion plugins.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Environment {

	/** BB versions (major.minor) the plugin was tested on. */
	const TESTED_BB = array( '2.12' );

	/** Oldest BB the plugin supports (Box module). */
	const MIN_BB = '2.8';

	public static function report() {
		$session = NBAI_Access::session();
		$report  = array(
			'plugin'         => array(
				'version'  => NBAI_VERSION,
				// The measuring scripts the Skill's client tool loads (the folder follows the plugin's slug).
				'assets'   => plugins_url( 'assets/', NBAI_FILE ),
				'features' => array_map(
					function ( $f ) {
						return $f['label'] . ( 'core' === $f['source'] ? '' : ' (' . $f['source'] . ')' );
					},
					NBAI_Features::all()
				),
			),
			'session'        => array( 'expires' => $session ? gmdate( 'c', $session['expires'] ) : null ),
			'site'           => array(
				'url'       => home_url( '/' ),
				'wordpress' => get_bloginfo( 'version' ),
				'php'       => PHP_VERSION,
				'theme'     => get_stylesheet(),
				'parent'    => get_template() !== get_stylesheet() ? get_template() : null,
			),
			'beaver_builder' => self::bb(),
			'globals'        => class_exists( 'FLBuilderGlobalStyles' ) ? NBAI_Globals_Export::read() : null,
			'components'     => self::components(),
			'menus'          => self::menus(),
			'header_footer'  => self::header_footer(),
			// The design CSS block the user pasted in Additional CSS (GET /site-css has it whole).
			'site_css'       => NBAI_Site_Css::status(),
			// Site-wide changes waiting for the admin's Apply (Tools → BB AI Designer → Changes to apply).
			'proposals'      => NBAI_Proposals::pending_summary(),
			// Custom families BB can use (beyond Google and its system list).
			'fonts'          => NBAI_Fonts::custom(),
			// Problem/improvement reports: on only if the admin opted in (POST /feedback).
			'reports'        => NBAI_Reports::enabled(),
			'templates'      => self::own_templates(),
			'companions'     => self::companions(),
		);
		// SMC modules: all of them (reading is harmless; reusing beats duplicating), own ones marked.
		if ( NBAI_Smc::available() ) {
			$report['custom_modules'] = NBAI_Smc::modules();
		}
		return $report;
	}

	/** Version, edition, compatibility and what this BB can build. */
	private static function bb() {
		$version = defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : null;
		$minor   = $version ? implode( '.', array_slice( explode( '.', $version ), 0, 2 ) ) : null;
		if ( ! $version ) {
			$status = 'missing';
		} elseif ( version_compare( $version, self::MIN_BB, '<' ) ) {
			$status = 'older than supported';
		} elseif ( in_array( $minor, self::TESTED_BB, true ) ) {
			$status = 'tested';
		} else {
			$status = version_compare( $minor, end( self::TESTED_BB ), '>' ) ? 'newer than tested' : 'untested';
		}
		$modules = class_exists( 'FLBuilderModel' ) ? array_keys( FLBuilderModel::$modules ) : array();
		return array(
			'version'  => $version,
			'edition'  => defined( 'FL_BUILDER_LITE' ) && FL_BUILDER_LITE ? 'lite' : 'pro',
			'status'   => $status,
			'tested'   => self::TESTED_BB,
			'modules'  => $modules,
			'supports' => array(
				'box'           => in_array( 'box', $modules, true ),
				'components'    => $version && version_compare( $version, '2.10', '>=' ),
				'global_styles' => class_exists( 'FLBuilderGlobalStyles' ),
				'themer'        => class_exists( 'FLThemeBuilderLoader' ),
			),
		);
	}

	/** The site's components: name, type, fields, how many pages/templates use each (once per request). */
	private static function components() {
		static $memo = null;
		if ( null !== $memo ) {
			return $memo;
		}
		if ( ! class_exists( 'FLBuilderModel' ) ) {
			return array();
		}
		$memo = array_values(
			array_map(
				function ( $c ) {
					return array(
						'name'   => $c['name'],
						'title'  => $c['title'],
						'type'   => $c['type'],
						'fields' => array_keys( (array) $c['fields'] ),
						'pages'  => count( (array) $c['used'] ),
					);
				},
				NBAI_Components::all()
			)
		);
		return $memo;
	}

	/** WordPress menus and the theme locations they fill. */
	private static function menus() {
		$locations = array();
		foreach ( get_nav_menu_locations() as $location => $menu_id ) {
			$locations[ $menu_id ][] = $location;
		}
		return array_map(
			function ( $m ) use ( $locations ) {
				return array(
					'id'        => $m->term_id,
					'name'      => $m->name,
					'slug'      => $m->slug,
					'items'     => (int) $m->count,
					'locations' => isset( $locations[ $m->term_id ] ) ? $locations[ $m->term_id ] : array(),
				);
			},
			wp_get_nav_menus()
		);
	}

	/** Headers and footers the site already has: the BB Theme's own, Themer layouts and row components named like one. */
	private static function header_footer() {
		$out = array();
		// The Beaver Builder Theme draws a site-wide header and footer from its Customizer options
		// (knowledge: bb-theme-header-footer.md); the Skill's theme-header-footer reference reads this.
		if ( 'bb-theme' === get_template() ) {
			$locations = (array) get_nav_menu_locations();
			$out[]     = array(
				'source'         => 'bb-theme',
				'header'         => (string) get_theme_mod( 'fl-header-layout', 'right' ),
				'header_menu'    => ! empty( $locations['header'] ),
				'footer_widgets' => (string) get_theme_mod( 'fl-footer-widgets-display', 'all' ),
				'footer'         => (string) get_theme_mod( 'fl-footer-layout', '1-col' ),
			);
		}
		if ( post_type_exists( 'fl-theme-layout' ) ) {
			foreach ( get_posts(
				array(
					'post_type'      => 'fl-theme-layout',
					'post_status'    => 'publish',
					'posts_per_page' => 20,
					'meta_key'       => '_fl_theme_layout_type', // phpcs:ignore WordPress.DB.SlowDBQuery -- a few Themer layouts, read once per environment call.
					'meta_value'     => array( 'header', 'footer' ), // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_compare'   => 'IN',
				)
			) as $p ) {
				$out[] = array(
					'source' => 'themer',
					'type'   => get_post_meta( $p->ID, '_fl_theme_layout_type', true ),
					'id'     => $p->ID,
					'title'  => $p->post_title,
				);
			}
		}
		foreach ( self::components() as $c ) {
			if ( 'row' === $c['type'] && preg_match( '/header|footer|nav/i', $c['name'] . ' ' . $c['title'] ) ) {
				$out[] = array(
					'source' => 'component',
					'name'   => $c['name'],
					'title'  => $c['title'],
				);
			}
		}
		return $out;
	}

	/** Templates this plugin created: id, title, type. */
	private static function own_templates() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'fl-builder-template',
				'post_status'    => 'any',
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one bounded list (newest first) for the agent.
				'meta_key'       => NBAI_Owner::META, // phpcs:ignore WordPress.DB.SlowDBQuery -- the plugin's own templates, read once per environment call.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		) as $p ) {
			$out[] = array(
				'id'    => $p->ID,
				'title' => $p->post_title,
				'type'  => get_post_meta( $p->ID, '_fl_builder_template_type', true ),
			);
		}
		return $out;
	}

	/** César's companion plugins (§2b): installed, active, version. */
	private static function companions() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			$slug = dirname( $file );
			if ( in_array( $slug, array( 'nubocoder-beaver-builder-carousel', 'nubocoder-beaver-builder-simple-module-creator' ), true ) ) {
				$out[ $slug ] = array(
					'active'  => is_plugin_active( $file ),
					'version' => $data['Version'],
				);
				if ( 'nubocoder-beaver-builder-simple-module-creator' === $slug ) {
					$out[ $slug ]['api'] = NBAI_Smc::api_version();
				}
			}
		}
		return (object) $out;
	}
}
