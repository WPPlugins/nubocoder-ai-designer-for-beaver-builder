<?php
/**
 * What a proposal changes, for the admin who applies it: grouped like the
 * place where the user would change it by hand (BB Global Styles groups, the
 * Customizer's sections), with readable names, the value on the site now and
 * the proposed one, per device. Only what differs is listed.
 *
 * Shape of view():
 *   [ 'groups' => [ [ 'title', 'rows' => [ [ 'label', 'values' => [ [ 'device', 'before', 'after' ] ] ] ] ] ],
 *     'changes' => n, 'same' => n ]
 * or null for kinds shown as their plain plan (custom modules, restores).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Proposal_View {

	/** @return array|null See the class comment. */
	public static function view( array $p ): ?array {
		try {
			switch ( $p['kind'] ) {
				case 'globals':
					return self::finish( self::globals( (array) ( $p['payload']['globals'] ?? array() ) ) );
				case 'theme':
					return self::finish( self::theme( (array) ( $p['payload']['site'] ?? array() ) ) );
			}
		} catch ( Throwable $e ) {
			return null; // Unreadable here: the admin still sees the plan and the exact JSON.
		}
		return null;
	}

	// ── Site defaults (BB Global Styles) ──────────────────────────────────

	/** Device of a "globals" group suffix. */
	private static function globals_devices(): array {
		return array(
			''    => '',
			'@lg' => __( 'Large screens', 'nubocoder-ai-designer-for-beaver-builder' ),
			'@md' => __( 'Tablet', 'nubocoder-ai-designer-for-beaver-builder' ),
			'@sm' => __( 'Phone', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
	}

	private static function globals_groups(): array {
		return array(
			'text'     => __( 'Text', 'nubocoder-ai-designer-for-beaver-builder' ),
			'headings' => __( 'All headings', 'nubocoder-ai-designer-for-beaver-builder' ),
			'h1'       => __( 'Heading H1', 'nubocoder-ai-designer-for-beaver-builder' ),
			'h2'       => __( 'Heading H2', 'nubocoder-ai-designer-for-beaver-builder' ),
			'h3'       => __( 'Heading H3', 'nubocoder-ai-designer-for-beaver-builder' ),
			'h4'       => __( 'Heading H4', 'nubocoder-ai-designer-for-beaver-builder' ),
			'h5'       => __( 'Heading H5', 'nubocoder-ai-designer-for-beaver-builder' ),
			'h6'       => __( 'Heading H6', 'nubocoder-ai-designer-for-beaver-builder' ),
			'link'     => __( 'Links', 'nubocoder-ai-designer-for-beaver-builder' ),
			'button'   => __( 'Buttons', 'nubocoder-ai-designer-for-beaver-builder' ),
			'layout'   => __( 'Layout', 'nubocoder-ai-designer-for-beaver-builder' ),
			'palette'  => __( 'Global colors', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
	}

	private static function globals_labels(): array {
		return array(
			'font.family'         => __( 'Font', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.weight'         => __( 'Weight', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.size'           => __( 'Size', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.line_height'    => __( 'Line height', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.letter_spacing' => __( 'Letter spacing', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.transform'      => __( 'Capitals', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.decoration'     => __( 'Underline', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.style'          => __( 'Italic', 'nubocoder-ai-designer-for-beaver-builder' ),
			'font.align'          => __( 'Alignment', 'nubocoder-ai-designer-for-beaver-builder' ),
			'color'               => __( 'Color', 'nubocoder-ai-designer-for-beaver-builder' ),
			'hover_color'         => __( 'Color on hover', 'nubocoder-ai-designer-for-beaver-builder' ),
			'bg'                  => __( 'Background', 'nubocoder-ai-designer-for-beaver-builder' ),
			'hover_bg'            => __( 'Background on hover', 'nubocoder-ai-designer-for-beaver-builder' ),
			'padding'             => __( 'Padding', 'nubocoder-ai-designer-for-beaver-builder' ),
			'radius'              => __( 'Corner radius', 'nubocoder-ai-designer-for-beaver-builder' ),
			'border'              => __( 'Border', 'nubocoder-ai-designer-for-beaver-builder' ),
			'row_width'           => __( 'Row width', 'nubocoder-ai-designer-for-beaver-builder' ),
			'content'             => __( 'Row content', 'nubocoder-ai-designer-for-beaver-builder' ),
			'content_width'       => __( 'Content width', 'nubocoder-ai-designer-for-beaver-builder' ),
			'row_padding'         => __( 'Row padding', 'nubocoder-ai-designer-for-beaver-builder' ),
			'module_margin'       => __( 'Space around modules', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
	}

	private static function globals( array $globals ): array {
		$now     = NBAI_Globals_Export::read( true );
		$devices = self::globals_devices();
		$labels  = self::globals_labels();
		$groups  = array();
		foreach ( self::globals_groups() as $group => $title ) {
			$rows = array();
			foreach ( $devices as $sfx => $device ) {
				if ( ! isset( $globals[ $group . $sfx ] ) || ! is_array( $globals[ $group . $sfx ] ) ) {
					continue;
				}
				$before = self::flat( (array) ( $now[ $group . $sfx ] ?? array() ) );
				foreach ( self::flat( $globals[ $group . $sfx ] ) as $path => $after ) {
					// A palette entry is a color by its own name; any other path has a fixed label.
					$label                      = 'palette' === $group ? (string) $path : ( $labels[ $path ] ?? self::humanize( (string) $path ) );
					$rows[ $label ]['label']    = $label;
					$rows[ $label ]['values'][] = array(
						'device' => $device,
						'before' => $before[ $path ] ?? null,
						'after'  => $after,
					);
				}
			}
			if ( $rows ) {
				$groups[] = array(
					'title' => $title,
					'rows'  => array_values( $rows ),
				);
			}
		}
		return $groups;
	}

	/** { font: { size: 1 } } → [ 'font.size' => 1 ]. */
	private static function flat( array $value, string $prefix = '' ): array {
		$out = array();
		foreach ( $value as $k => $v ) {
			$path = '' === $prefix ? (string) $k : "{$prefix}.{$k}";
			if ( is_array( $v ) && $v && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
				$out += self::flat( $v, $path );
			} else {
				$out[ $path ] = $v;
			}
		}
		return $out;
	}

	// ── Header and footer (Beaver Builder Theme) ──────────────────────────

	private static function theme( array $site ): array {
		$where    = self::customizer_map();
		$defaults = FLCustomizer::_get_default_mods();
		$devices  = array(
			''        => '',
			'_medium' => __( 'Tablet', 'nubocoder-ai-designer-for-beaver-builder' ),
			'_mobile' => __( 'Phone', 'nubocoder-ai-designer-for-beaver-builder' ),
		);
		$other    = __( 'Other options', 'nubocoder-ai-designer-for-beaver-builder' );
		$by_group = array();
		foreach ( (array) ( $site['mods'] ?? array() ) as $key => $after ) {
			$base                        = (string) preg_replace( '/_(medium|mobile)$/', '', (string) $key );
			$sfx                         = substr( (string) $key, strlen( $base ) );
			$place                       = $where[ $base ] ?? array( 9999, $other, self::humanize( preg_replace( '/^fl-/', '', $base ) ) );
			$group                       = $place[1];
			$label                       = $place[2];
			$before                      = get_theme_mod( (string) $key, $defaults[ $key ] ?? ( '' === $sfx ? null : get_theme_mod( $base, $defaults[ $base ] ?? null ) ) );
			$by_group[ $group ]['order'] = $place[0];
			$by_group[ $group ]['rows'][ $label ]['label']    = $label;
			$by_group[ $group ]['rows'][ $label ]['values'][] = array(
				'device' => $devices[ $sfx ] ?? '',
				'before' => $before,
				'after'  => $after,
			);
		}
		uasort( $by_group, fn( $a, $b ) => $a['order'] <=> $b['order'] );
		$groups = array();
		foreach ( $by_group as $title => $g ) {
			$groups[] = array(
				'title' => $title,
				'rows'  => array_values( $g['rows'] ),
			);
		}

		$rows = array();
		foreach ( (array) ( $site['menus'] ?? array() ) as $m ) {
			$menu = wp_get_nav_menu_object( $m['name'] );
			/* translators: %s: menu name. */
			$label  = sprintf( __( 'Menu "%s"', 'nubocoder-ai-designer-for-beaver-builder' ), $m['name'] );
			$after  = self::items_text( $m['items'] ?? array() );
			$before = $menu ? self::items_text( array_map( fn( $i ) => array( 'title' => $i->title ), array_filter( (array) wp_get_nav_menu_items( $menu->term_id ), fn( $i ) => ! $i->menu_item_parent ) ) ) : null;
			$where_ = array(
				'header' => __( 'header', 'nubocoder-ai-designer-for-beaver-builder' ),
				'footer' => __( 'footer bar', 'nubocoder-ai-designer-for-beaver-builder' ),
				'bar'    => __( 'top bar', 'nubocoder-ai-designer-for-beaver-builder' ),
			);
			if ( ! empty( $m['location'] ) ) {
				/* translators: 1: the menu's links, 2: where it shows (header, footer bar, top bar). */
				$after = sprintf( __( '%1$s — shown in the %2$s', 'nubocoder-ai-designer-for-beaver-builder' ), $after, $where_[ $m['location'] ] ?? $m['location'] );
				if ( $menu && (int) ( get_nav_menu_locations()[ $m['location'] ] ?? 0 ) === (int) $menu->term_id ) {
					/* translators: 1: the menu's links, 2: where it shows (header, footer bar, top bar). */
					$before = sprintf( __( '%1$s — shown in the %2$s', 'nubocoder-ai-designer-for-beaver-builder' ), $before, $where_[ $m['location'] ] ?? $m['location'] );
				}
			}
			$rows[] = array(
				'label'  => $label,
				'plain'  => true,
				'values' => array(
					array(
						'device' => '',
						'before' => $before ?? __( 'new menu', 'nubocoder-ai-designer-for-beaver-builder' ),
						'after'  => $after,
					),
				),
			);
		}
		if ( isset( $site['footer_columns'] ) ) {
			$titles = array_map( fn( $c ) => (string) ( $c['title'] ?? ( isset( $c['html'] ) ? __( 'Text block', 'nubocoder-ai-designer-for-beaver-builder' ) : '' ) ), (array) $site['footer_columns'] );
			$rows[] = array(
				'label'  => __( 'Footer widget columns', 'nubocoder-ai-designer-for-beaver-builder' ),
				'plain'  => true,
				'values' => array(
					array(
						'device' => '',
						'before' => __( 'the widgets there now (moved to Inactive widgets, not deleted)', 'nubocoder-ai-designer-for-beaver-builder' ),
						'after'  => implode( ' · ', $titles ),
					),
				),
			);
		}
		if ( $rows ) {
			$groups[] = array(
				'title' => __( 'Menus and footer widgets', 'nubocoder-ai-designer-for-beaver-builder' ),
				'rows'  => $rows,
			);
		}
		return $groups;
	}

	/**
	 * Theme option id => [ order, "Panel › Section", label ] from the theme's
	 * Customizer panels (private in FLCustomizer; empty when unreadable).
	 */
	private static function customizer_map(): array {
		try {
			$panels = ( new ReflectionProperty( 'FLCustomizer', '_panels' ) )->getValue();
		} catch ( ReflectionException $e ) {
			return array();
		}
		$map   = array();
		$order = 0;
		foreach ( (array) $panels as $panel ) {
			foreach ( $panel['sections'] ?? array() as $section ) {
				++$order;
				$title = trim( ( $panel['title'] ?? '' ) . ' › ' . ( $section['title'] ?? '' ), ' ›' );
				foreach ( $section['options'] ?? array() as $id => $option ) {
					$label = $option['control']['label'] ?? '';
					if ( '' !== $label ) {
						$map[ $id ] = array( $order, $title, wp_strip_all_tags( (string) $label ) );
					}
				}
			}
		}
		return $map;
	}

	private static function items_text( array $items ): string {
		$titles = array_map( fn( $i ) => (string) ( $i['title'] ?? '' ), $items );
		return implode( ' · ', array_filter( $titles, 'strlen' ) );
	}

	// ── Shared ────────────────────────────────────────────────────────────

	/** Drops values equal to the site's, then groups left empty; counts both. */
	private static function finish( array $groups ): array {
		$changes = 0;
		$same    = 0;
		foreach ( $groups as $g => $group ) {
			foreach ( $group['rows'] as $r => $row ) {
				foreach ( $row['values'] as $v => $value ) {
					if ( self::same( $value['before'], $value['after'] ) ) {
						unset( $groups[ $g ]['rows'][ $r ]['values'][ $v ] );
						++$same;
					} else {
						++$changes;
					}
				}
				if ( ! $groups[ $g ]['rows'][ $r ]['values'] ) {
					unset( $groups[ $g ]['rows'][ $r ] );
				} else {
					$groups[ $g ]['rows'][ $r ]['values'] = array_values( $groups[ $g ]['rows'][ $r ]['values'] );
				}
			}
			if ( ! $groups[ $g ]['rows'] ) {
				unset( $groups[ $g ] );
			} else {
				$groups[ $g ]['rows'] = array_values( $groups[ $g ]['rows'] );
			}
		}
		return array(
			'groups'  => array_values( $groups ),
			'changes' => $changes,
			'same'    => $same,
		);
	}

	private static function same( $a, $b ): bool {
		return null !== $a && self::text( $a ) === self::text( $b );
	}

	/** A value as the admin reads it (numbers without float noise, colors lowercase). */
	public static function text( $v ): string {
		if ( null === $v ) {
			return '';
		}
		if ( is_bool( $v ) ) {
			return $v ? 'yes' : 'no';
		}
		if ( is_float( $v ) || ( is_string( $v ) && is_numeric( $v ) && str_contains( $v, '.' ) ) ) {
			return rtrim( rtrim( number_format( (float) $v, 4, '.', '' ), '0' ), '.' );
		}
		if ( is_array( $v ) ) {
			return (string) wp_json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		$v = trim( (string) $v );
		return preg_match( '/^#[0-9a-f]{3,8}$/i', $v ) ? strtolower( $v ) : $v;
	}

	/** Whether a value is a color the admin should see as a swatch. */
	public static function is_color( string $v ): bool {
		return (bool) preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([\d.,%\s\/]+\))$/i', $v );
	}

	private static function humanize( string $key ): string {
		return ucfirst( str_replace( array( '.', '_', '-' ), array( ' › ', ' ', ' ' ), $key ) );
	}
}
