<?php
/**
 * The site's header and footer drawn by the Beaver Builder Theme: its
 * Customizer options (theme mods), WordPress menus, the four footer widget
 * columns. Read, check, write, and a
 * snapshot taken once per session before the first write (restore puts the
 * site back). Beaver Builder Theme only (knowledge: bb-theme-header-footer.md).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

class NBAI_Theme_Site {

	const BACKUP     = 'nbai_theme_backup';
	const OWN        = '_nbai_created'; // Term meta on menus this plugin made.
	const WIDGET_KEY = '_nbai';         // Key inside the widget instances this plugin made.
	const MAX_ITEMS  = 60;
	const COLUMNS    = array( 'footer-col', 'footer-col-2', 'footer-col-3', 'footer-col-4' );
	const LOCATIONS  = array( 'header', 'footer', 'bar' );

	/** Theme mod groups the agent may set: header, footer, menus, typography, layout, buttons, social links. */
	const MOD_PREFIX = '/^fl-(layout|content|scroll|mobile|medium|body|accent|heading|title|h[1-6]|button|social|topbar|header|inline|vertical|fixed|logo|hide|nav|sticky|hamburger|footer)-/';

	/** Printed raw by the theme: cleaned as post HTML. */
	const HTML_MODS = '/^fl-(logo-text|header-content-text|topbar-col[12]-text|footer-col[12]-text)$/';

	public static function available(): bool {
		return 'bb-theme' === get_template() && class_exists( 'FLCustomizer' );
	}

	/** The current header/footer state, in the shape PUT /theme takes (+ the theme's defaults for unset mods are left out). */
	public static function read(): array {
		$mods = array();
		foreach ( self::allowed_mods() as $key ) {
			$v = get_theme_mod( $key, null );
			if ( null !== $v ) {
				$mods[ $key ] = $v;
			}
		}
		$locations = (array) get_nav_menu_locations();
		$menus     = array();
		foreach ( wp_get_nav_menus() as $m ) {
			$menus[] = array(
				'name'     => $m->name,
				'location' => array_values( array_keys( $locations, $m->term_id, true ) ),
				'own'      => (bool) get_term_meta( $m->term_id, self::OWN, true ),
				'items'    => self::items( $m->term_id ),
			);
		}
		$columns = array();
		$sw      = (array) get_option( 'sidebars_widgets', array() );
		foreach ( self::COLUMNS as $col ) {
			$columns[] = array_values( (array) ( $sw[ $col ] ?? array() ) );
		}
		return array(
			'theme'          => 'bb-theme',
			'mods'           => $mods,
			'menus'          => $menus,
			'footer_columns' => $columns,
			'css'            => NBAI_Site_Css::status(),
			'backup'         => (bool) get_option( self::BACKUP ),
		);
	}

	/**
	 * Checks a "site" object and returns it cleaned; throws on the first problem.
	 * Writes nothing.
	 */
	public static function check( $site ): array {
		if ( ! is_array( $site ) || ! $site ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"site" must be an object with mods, menus and/or footer_columns.' );
		}
		if ( isset( $site['css'] ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, 'site.css: ' . NBAI_Sanitizer::NO_CODE );
		}
		$extra = array_diff( array_keys( $site ), array( 'mods', 'menus', 'footer_columns' ) );
		if ( $extra ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, 'Unknown keys in "site": ' . implode( ', ', $extra ) . '.' );
		}
		$out = array();
		if ( isset( $site['mods'] ) ) {
			$out['mods'] = self::check_mods( $site['mods'] );
		}
		if ( isset( $site['menus'] ) ) {
			$out['menus'] = self::check_menus( $site['menus'] );
		}
		if ( isset( $site['footer_columns'] ) ) {
			$names                 = array_column( $out['menus'] ?? array(), 'name' );
			$out['footer_columns'] = self::check_columns( $site['footer_columns'], $names );
		}
		return $out;
	}

	/** What a write would change (for the dry run and the log). */
	public static function plan( array $site ): array {
		$plan = array();
		foreach ( $site['mods'] ?? array() as $key => $value ) {
			$old = get_theme_mod( $key, null );
			if ( (string) $old !== (string) $value ) {
				$plan[] = "mod {$key}: " . self::short( $old ) . ' → ' . self::short( $value );
			}
		}
		foreach ( $site['menus'] ?? array() as $m ) {
			$plan[] = ( wp_get_nav_menu_object( $m['name'] ) ? 'menu replaced' : 'menu created' ) . " \"{$m['name']}\" (" . self::count_items( $m['items'] ) . ' items' . ( $m['location'] ? ", location {$m['location']}" : '' ) . ')';
		}
		if ( isset( $site['footer_columns'] ) ) {
			$plan[] = 'footer widget columns: ' . count( $site['footer_columns'] ) . ' (the previous widgets there move to Inactive widgets)';
		}
		return $plan;
	}

	/** Writes a checked "site" (after snapshot()). */
	public static function write( array $site ): void {
		foreach ( $site['menus'] ?? array() as $m ) {
			self::write_menu( $m );
		}
		foreach ( $site['mods'] ?? array() as $key => $value ) {
			set_theme_mod( $key, $value );
		}
		if ( isset( $site['footer_columns'] ) ) {
			self::write_columns( $site['footer_columns'] );
		}
		self::refresh();
	}

	/**
	 * Saves what a write can change, once per design session (later writes in
	 * the same session keep the first snapshot). Returns whether one was taken.
	 */
	public static function snapshot(): bool {
		$session = NBAI_Access::session_id();
		$old     = get_option( self::BACKUP );
		if ( is_array( $old ) && '' !== $session && ( $old['session'] ?? '' ) === $session ) {
			return false;
		}
		$own = array();
		foreach ( self::own_menus() as $m ) {
			$own[ $m->term_id ] = self::items( $m->term_id );
		}
		update_option(
			self::BACKUP,
			array(
				'session'         => $session,
				'time'            => time(),
				'theme_mods'      => get_option( 'theme_mods_' . get_stylesheet() ),
				'sidebars'        => get_option( 'sidebars_widgets' ),
				'widget_block'    => get_option( 'widget_block' ),
				'widget_nav_menu' => get_option( 'widget_nav_menu' ),
				'menus'           => $own,
			),
			false
		);
		return true;
	}

	/** Puts back the snapshot: theme mods, widgets, and this plugin's menus (menus made after it are deleted). */
	public static function restore(): void {
		$snap = get_option( self::BACKUP );
		if ( ! is_array( $snap ) ) {
			throw new NBAI_Http_Error( NBAI_Error::NoBackup, 'No saved header/footer state to restore.' );
		}
		foreach ( self::own_menus() as $m ) {
			if ( ! isset( $snap['menus'][ $m->term_id ] ) ) {
				wp_delete_nav_menu( $m->term_id );
			} else {
				self::replace_items( $m->term_id, $snap['menus'][ $m->term_id ] );
			}
		}
		foreach ( array(
			'theme_mods'      => 'theme_mods_' . get_stylesheet(),
			'sidebars'        => 'sidebars_widgets',
			'widget_block'    => 'widget_block',
			'widget_nav_menu' => 'widget_nav_menu',
		) as $k => $option ) {
			if ( false === $snap[ $k ] ) {
				delete_option( $option );
			} else {
				update_option( $option, $snap[ $k ] );
			}
		}
		self::refresh();
	}

	// ── Checks ────────────────────────────────────────────────────────────

	/** @return string[] The theme's own option names the agent may set. */
	public static function allowed_mods(): array {
		return array_values(
			array_filter(
				array_keys( FLCustomizer::_get_default_mods() ),
				static fn( $k ) => preg_match( self::MOD_PREFIX, $k ) && ! preg_match( '/-code$/', $k )
			)
		);
	}

	/**
	 * The allowed options that take one of a list of values (select and radio
	 * controls), as name => values. Read from the theme's panel data (private
	 * in FLCustomizer); empty when it can't be read, then values aren't checked.
	 */
	public static function choices(): array {
		try {
			$panels = ( new ReflectionProperty( 'FLCustomizer', '_panels' ) )->getValue();
		} catch ( ReflectionException $e ) {
			return array();
		}
		$allowed = array_flip( self::allowed_mods() );
		$out     = array();
		foreach ( (array) $panels as $panel ) {
			foreach ( $panel['sections'] ?? array() as $section ) {
				foreach ( $section['options'] ?? array() as $id => $option ) {
					$list = $option['control']['choices'] ?? null;
					$type = $option['control']['type'] ?? '';
					if ( ! in_array( $type, array( 'select', 'radio' ), true ) || ! is_array( $list ) || ! $list ) {
						continue;
					}
					$keys = array_map( 'strval', array_keys( $list ) );
					foreach ( array( '', '_medium', '_mobile' ) as $sfx ) {
						if ( isset( $allowed[ $id . $sfx ] ) ) {
							$out[ $id . $sfx ] = $keys;
						}
					}
				}
			}
		}
		return $out;
	}

	private static function check_mods( $mods ): array {
		if ( ! is_array( $mods ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"mods" must be an object of theme option names (fl-…) and values.' );
		}
		$allowed = array_flip( self::allowed_mods() );
		$choices = self::choices();
		$out     = array();
		foreach ( $mods as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $allowed[ $key ] ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "\"{$key}\" is not a Beaver Builder Theme header, footer, layout or typography option (GET /theme lists the set ones; menus go in \"menus\")." );
			}
			if ( ! is_scalar( $value ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "\"{$key}\" must be a string or number." );
			}
			$value = (string) $value;
			if ( isset( $choices[ $key ] ) && ! in_array( $value, $choices[ $key ], true ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "\"{$key}\" must be one of: " . implode( ', ', $choices[ $key ] ) . '.' );
			}
			if ( preg_match( self::HTML_MODS, $key ) ) {
				$value = wp_kses_post( $value );
			} elseif ( preg_match( '/(-image|header-logo)(-retina)?$/', $key ) ) {
				$value = esc_url_raw( $value );
			} elseif ( str_contains( $key, 'color' ) && '' !== $value && ! preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value ) ) {
				// The theme compiles its colors with LESS as hex ("#" + value): rgba() breaks its whole stylesheet.
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "\"{$key}\" must be a hex color (#1f2933): the theme takes no rgba() or transparency; blend a translucent color with the background it sits on." );
			} else {
				$value = sanitize_text_field( $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	private static function check_menus( $menus ): array {
		if ( ! is_array( $menus ) || ! array_is_list( $menus ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"menus" must be a list of { name, location?, items }.' );
		}
		$out = array();
		foreach ( $menus as $m ) {
			$m    = is_array( $m ) ? $m : array();
			$name = sanitize_text_field( (string) ( $m['name'] ?? '' ) );
			if ( '' === $name || ! isset( $m['items'] ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, 'Each menu needs "name" and "items".' );
			}
			$loc = isset( $m['location'] ) ? (string) $m['location'] : '';
			if ( '' !== $loc && ! in_array( $loc, self::LOCATIONS, true ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "Menu \"{$name}\": location must be one of " . implode( ', ', self::LOCATIONS ) . '.' );
			}
			$existing = wp_get_nav_menu_object( $name );
			if ( $existing && ! get_term_meta( $existing->term_id, self::OWN, true ) ) {
				throw new NBAI_Http_Error( NBAI_Error::NotAllowed, "The menu \"{$name}\" is the user's: use another name (this plugin only changes menus it made)." );
			}
			$count = 0;
			$out[] = array(
				'name'     => $name,
				'location' => $loc,
				'items'    => self::check_items( $m['items'], $name, 1, $count ),
			);
		}
		return $out;
	}

	private static function check_items( $items, string $menu, int $depth, int &$count ): array {
		if ( ! is_array( $items ) || ! array_is_list( $items ) ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, "Menu \"{$menu}\": \"items\" must be a list of { title, url, classes?, children? }." );
		}
		if ( $depth > 3 ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, "Menu \"{$menu}\": at most 3 levels." );
		}
		$out = array();
		foreach ( $items as $it ) {
			$it = is_array( $it ) ? $it : array();
			if ( ++$count > self::MAX_ITEMS ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "Menu \"{$menu}\": at most " . self::MAX_ITEMS . ' items.' );
			}
			$title = sanitize_text_field( (string) ( $it['title'] ?? '' ) );
			$url   = esc_url_raw( (string) ( $it['url'] ?? '' ), array( 'http', 'https', 'mailto', 'tel' ) );
			if ( '' === $title || '' === $url ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "Menu \"{$menu}\": each item needs a title and a url (http(s), mailto, tel, a path or #anchor)." );
			}
			$classes = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) ( $it['classes'] ?? '' ) ) ) ) );
			$row     = array(
				'title'   => $title,
				'url'     => $url,
				'classes' => $classes,
			);
			if ( ! empty( $it['children'] ) ) {
				$row['children'] = self::check_items( $it['children'], $menu, $depth + 1, $count );
			}
			$out[] = $row;
		}
		return $out;
	}

	/** Up to 4 columns: { html } (a Custom HTML block) or { title?, menu } (a Navigation Menu widget). */
	private static function check_columns( $cols, array $new_menus ): array {
		if ( ! is_array( $cols ) || ! array_is_list( $cols ) || count( $cols ) > 4 ) {
			throw new NBAI_Http_Error( NBAI_Error::Invalid, '"footer_columns" must be a list of up to 4 columns: { html } or { title?, menu }.' );
		}
		$out = array();
		foreach ( $cols as $i => $c ) {
			$c = is_array( $c ) ? $c : array();
			if ( isset( $c['html'] ) ) {
				$out[] = array( 'html' => wp_kses_post( (string) $c['html'] ) );
			} elseif ( isset( $c['menu'] ) ) {
				$menu = sanitize_text_field( (string) $c['menu'] );
				if ( ! in_array( $menu, $new_menus, true ) && ! wp_get_nav_menu_object( $menu ) ) {
					throw new NBAI_Http_Error( NBAI_Error::Invalid, 'Footer column ' . ( $i + 1 ) . ": no menu \"{$menu}\" (add it to \"menus\")." );
				}
				$out[] = array(
					'title' => sanitize_text_field( (string) ( $c['title'] ?? '' ) ),
					'menu'  => $menu,
				);
			} else {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, 'Footer column ' . ( $i + 1 ) . ': needs "html" or "menu".' );
			}
		}
		return $out;
	}

	// ── Writes ────────────────────────────────────────────────────────────

	private static function write_menu( array $m ): void {
		$obj = wp_get_nav_menu_object( $m['name'] );
		$id  = $obj ? $obj->term_id : wp_create_nav_menu( $m['name'] );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( 'Menu "' . $m['name'] . '": ' . $id->get_error_message() );
		}
		update_term_meta( $id, self::OWN, 1 );
		self::replace_items( $id, $m['items'] );
		if ( $m['location'] ) {
			$locations                   = (array) get_theme_mod( 'nav_menu_locations', array() );
			$locations[ $m['location'] ] = $id;
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	private static function replace_items( int $menu_id, array $items ): void {
		foreach ( (array) wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) as $old ) {
			wp_delete_post( $old->ID, true );
		}
		$pos = 0;
		self::add_items( $menu_id, $items, 0, $pos );
	}

	private static function add_items( int $menu_id, array $items, int $parent, int &$pos ): void {
		foreach ( $items as $it ) {
			$id = wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-title'     => $it['title'],
					'menu-item-url'       => $it['url'],
					'menu-item-classes'   => $it['classes'] ?? '',
					'menu-item-status'    => 'publish',
					'menu-item-type'      => 'custom',
					'menu-item-parent-id' => $parent,
					'menu-item-position'  => ++$pos,
				)
			);
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( 'Menu item "' . $it['title'] . '": ' . $id->get_error_message() );
			}
			if ( ! empty( $it['children'] ) ) {
				self::add_items( $menu_id, $it['children'], $id, $pos );
			}
		}
	}

	/** A menu's items as a tree: { title, url, classes, children? }. */
	private static function items( int $menu_id ): array {
		$by_parent = array();
		foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $it ) {
			$by_parent[ (int) $it->menu_item_parent ][] = $it;
		}
		$tree = static function ( int $parent ) use ( &$tree, $by_parent ) {
			$out = array();
			foreach ( $by_parent[ $parent ] ?? array() as $it ) {
				$row  = array(
					'title'   => $it->title,
					'url'     => $it->url,
					'classes' => trim( implode( ' ', array_filter( (array) $it->classes ) ) ),
				);
				$kids = $tree( (int) $it->ID );
				if ( $kids ) {
					$row['children'] = $kids;
				}
				$out[] = $row;
			}
			return $out;
		};
		return $tree( 0 );
	}

	/** @return WP_Term[] */
	private static function own_menus(): array {
		return array_values( array_filter( wp_get_nav_menus(), static fn( $m ) => (bool) get_term_meta( $m->term_id, self::OWN, true ) ) );
	}

	/** Replaces the four footer columns: this plugin's old widgets are deleted, the user's move to Inactive widgets. */
	private static function write_columns( array $cols ): void {
		$sw     = (array) get_option( 'sidebars_widgets', array() );
		$stores = array(
			'block'    => (array) get_option( 'widget_block', array() ),
			'nav_menu' => (array) get_option( 'widget_nav_menu', array() ),
		);
		foreach ( self::COLUMNS as $col ) {
			foreach ( (array) ( $sw[ $col ] ?? array() ) as $widget ) {
				if ( preg_match( '/^(block|nav_menu)-(\d+)$/', $widget, $w ) && ! empty( $stores[ $w[1] ][ (int) $w[2] ][ self::WIDGET_KEY ] ) ) {
					unset( $stores[ $w[1] ][ (int) $w[2] ] );
				} else {
					$sw['wp_inactive_widgets'][] = $widget;
				}
			}
			$sw[ $col ] = array();
		}
		foreach ( $cols as $i => $c ) {
			if ( isset( $c['html'] ) ) {
				$type     = 'block';
				$instance = array( 'content' => "<!-- wp:html -->\n" . $c['html'] . "\n<!-- /wp:html -->" );
			} else {
				$type     = 'nav_menu';
				$instance = array(
					'title'    => $c['title'],
					'nav_menu' => wp_get_nav_menu_object( $c['menu'] )->term_id,
				);
			}
			$instance[ self::WIDGET_KEY ] = 1;
			$n                            = max( array_merge( array( 1 ), array_filter( array_keys( $stores[ $type ] ), 'is_int' ) ) ) + 1;
			$stores[ $type ][ $n ]        = $instance;
			$sw[ self::COLUMNS[ $i ] ]    = array( "{$type}-{$n}" );
		}
		foreach ( $stores as $type => $store ) {
			$store['_multiwidget'] = 1;
			update_option( "widget_{$type}", $store );
		}
		update_option( 'sidebars_widgets', $sw );
	}

	/** The theme compiles its options into a skin CSS file: rebuild it. */
	private static function refresh(): void {
		if ( method_exists( 'FLCustomizer', 'refresh_css' ) ) {
			$compiled = FLCustomizer::refresh_css();
			if ( false === $compiled || is_wp_error( $compiled ) ) {
				throw new RuntimeException( 'The theme could not compile its stylesheet with these options' . ( is_wp_error( $compiled ) ? ': ' . $compiled->get_error_message() : '' ) . '.' );
			}
		}
	}

	private static function count_items( array $items ): int {
		$n = 0;
		foreach ( $items as $it ) {
			$n += 1 + self::count_items( $it['children'] ?? array() );
		}
		return $n;
	}

	private static function short( $v ): string {
		if ( null === $v ) {
			return '(default)';
		}
		$v = (string) $v;
		return strlen( $v ) > 40 ? substr( $v, 0, 37 ) . '…' : $v;
	}
}
