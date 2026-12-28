<?php
/**
 * Custom fonts for designs that use a family outside Google and system fonts.
 *
 * BB knows three sources (FLBuilderFonts::is_known_family()): system, Google
 * and the WordPress Font Library. A library font must be installed (the
 * wp_font_family / wp_font_face posts) and activated (listed in the user's
 * global styles, settings.typography.fontFamilies.custom), which is what the
 * Site Editor's Fonts panel does. BB then prints its @font-face on pages
 * that use it.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.
class NBAI_Fonts {

	/** CSS generic families: always there. */
	const GENERIC = array( 'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', 'ui-serif', 'ui-sans-serif', 'ui-monospace', 'ui-rounded', 'inherit', 'initial', 'unset' );

	/** A family BB can load or the browser always has (Google, system, Font Library, generic). */
	public static function known( string $family ): bool {
		$family = trim( $family );
		if ( '' === $family || 'Default' === $family || in_array( strtolower( $family ), self::GENERIC, true ) ) {
			return true;
		}
		return ! class_exists( 'FLBuilderFonts' ) || ! method_exists( 'FLBuilderFonts', 'is_known_family' ) || FLBuilderFonts::is_known_family( $family );
	}

	/**
	 * Families a layout tree (or any settings) uses that BB doesn't know: the
	 * page would show a fallback.
	 *
	 * @param mixed $settings Expanded IR, layout settings or global styles.
	 * @return string[]
	 */
	public static function unknown_in( $settings ): array {
		return array_values( array_filter( self::families_in( $settings ), fn( $f ) => ! self::known( $f ) ) );
	}

	/**
	 * Every font family named in settings (`font_family` keys, at any depth).
	 *
	 * @param mixed $settings Expanded IR, layout data or global styles.
	 * @return string[]
	 */
	public static function families_in( $settings ): array {
		$found = array();
		$walk  = function ( $v ) use ( &$walk, &$found ) {
			if ( is_object( $v ) ) {
				$v = get_object_vars( $v );
			}
			if ( ! is_array( $v ) ) {
				return;
			}
			foreach ( $v as $k => $x ) {
				if ( 'font_family' === $k && is_string( $x ) && '' !== trim( $x ) && 'Default' !== $x ) {
					$found[ $x ] = true;
				} else {
					$walk( $x );
				}
			}
		};
		$walk( $settings );
		return array_keys( $found );
	}

	/** The warning a write gives for those families. */
	public static function warning( array $families ): string {
		return 'Font ' . implode( ', ', array_map( fn( $f ) => "\"{$f}\"", $families ) ) . ' is not a Google Font and the site doesn\'t have it: pages show a fallback font. Tell the user (`references/css.md`, "A font that isn\'t a Google Font") and use a similar Google Font until it is registered.';
	}

	/** Families the site added beyond Google's and BB's own system list (BB filter, Font Library). */
	public static function custom(): array {
		if ( ! class_exists( 'FLBuilderFontFamilies' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Beaver Builder's own filters: the fonts BB offers.
		$system = array_diff_key( (array) apply_filters( 'fl_builder_font_families_system', FLBuilderFontFamilies::$system ), FLBuilderFontFamilies::$system );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$wp  = (array) apply_filters( 'fl_builder_font_families_wp', FLBuilderFontFamilies::wp_library() );
		$out = array();
		foreach ( array(
			'registered'   => $system,
			'font_library' => $wp,
		) as $source => $list ) {
			foreach ( $list as $family => $f ) {
				$out[] = array(
					'family'  => $family,
					'source'  => $source,
					'weights' => isset( $f['weights'] ) ? array_values( (array) $f['weights'] ) : array(),
				);
			}
		}
		return $out;
	}

	/**
	 * Installs and activates a font file.
	 *
	 * @param string $file   Local font file (otf, ttf, woff, woff2).
	 * @param string $family Family name used in designs and typography settings.
	 * @param string $weight CSS weight or range ("400", "100 900").
	 * @param string $style  normal or italic.
	 * @return string Public URL of the font file.
	 */
	public static function install( $file, $family, $weight = '400', $style = 'normal' ) {
		if ( ! is_readable( $file ) ) {
			throw new RuntimeException( "Cannot read {$file}." );
		}
		$slug = sanitize_title( $family );
		$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$up   = wp_get_upload_dir();
		$sub  = NBAI_SLUG . '/fonts';
		$dir  = "{$up['basedir']}/{$sub}";
		wp_mkdir_p( $dir );
		$name = "{$slug}-" . sanitize_title( $weight ) . "-{$style}.{$ext}";
		if ( ! copy( $file, "{$dir}/{$name}" ) ) {
			throw new RuntimeException( "Cannot write {$dir}/{$name}." );
		}
		$url = "{$up['baseurl']}/{$sub}/{$name}";

		$face = array(
			'fontFamily' => $family,
			'fontWeight' => $weight,
			'fontStyle'  => $style,
			'src'        => array( $url ),
		);

		self::install_in_library( $family, $slug, $face );
		self::activate( $family, $slug, $face );
		return $url;
	}

	/** The families a Google Fonts css2 URL asks for ("Inter, Fraunces"), for the admin. */
	public static function families_of( string $css_url ): string {
		$query = (string) wp_parse_url( html_entity_decode( $css_url ), PHP_URL_QUERY );
		preg_match_all( '/(?:^|&)family=([^&:]+)/', $query, $m );
		$names = array_map( fn( $f ) => str_replace( '+', ' ', rawurldecode( $f ) ), $m[1] );
		return $names ? implode( ', ', $names ) : $css_url;
	}

	/**
	 * Installs the families of a Google Fonts css2 stylesheet (latin subset).
	 * Faces of one family and style that share a file (a variable font) are
	 * installed once, with their weights as a range.
	 *
	 * @return string[] One line per installed face.
	 */
	public static function install_google( $css_url ) {
		$css_url = html_entity_decode( (string) $css_url );
		if ( ! preg_match( '#^https://fonts\.googleapis\.com/css2\?[^\s]*$#', $css_url ) ) {
			throw new RuntimeException( 'Expected a https://fonts.googleapis.com/css2?… URL.' );
		}
		// A modern browser's user agent: Google then serves woff2 variable files.
		$response = wp_safe_remote_get(
			$css_url,
			array(
				'user-agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
				'timeout'    => 30,
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			throw new RuntimeException( 'Google Fonts stylesheet not loaded: ' . ( is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response ) ) );
		}
		preg_match_all( '#/\*\s*latin\s*\*/\s*@font-face\s*\{([^}]*)\}#', wp_remote_retrieve_body( $response ), $blocks );
		$faces = array();
		foreach ( $blocks[1] as $block ) {
			$get = function ( $prop ) use ( $block ) {
				return preg_match( '/' . $prop . ':\s*([^;]+);/', $block, $m ) ? trim( $m[1], " '\"" ) : '';
			};
			// Only Google's font host: the stylesheet's URLs are downloaded to this server.
			if ( ! preg_match( '#url\((https://fonts\.gstatic\.com/[^)\s]+)\)#', $block, $u ) ) {
				continue;
			}
			$key                        = $get( 'font-family' ) . '|' . $get( 'font-style' ) . '|' . $u[1];
			$faces[ $key ]['weights'][] = (int) $get( 'font-weight' );
		}
		if ( ! $faces ) {
			throw new RuntimeException( 'No latin faces in the stylesheet.' );
		}
		$out = array();
		foreach ( $faces as $key => $face ) {
			list( $family, $style, $url ) = explode( '|', $key );
			$weight                       = min( $face['weights'] ) === max( $face['weights'] ) ? (string) $face['weights'][0] : min( $face['weights'] ) . ' ' . max( $face['weights'] );
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$tmp = download_url( $url );
			if ( is_wp_error( $tmp ) ) {
				throw new RuntimeException( "{$family}: {$url} not downloaded: " . $tmp->get_error_message() );
			}
			$file = $tmp . '.woff2';
			rename( $tmp, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- a downloaded temp file moved inside uploads.
			try {
				self::install( $file, $family, $weight, $style ? $style : 'normal' );
			} finally {
				wp_delete_file( $file );
			}
			$out[] = "{$family} {$style} {$weight}";
		}
		return $out;
	}

	/**
	 * The Font Library posts, through the same REST routes the Site Editor uses.
	 */
	private static function install_in_library( $family, $slug, array $face ) {
		$existing = get_posts(
			array(
				'post_type'   => 'wp_font_family',
				'name'        => $slug,
				'numberposts' => 1,
				'post_status' => 'any',
			)
		);
		if ( $existing ) {
			$family_id = $existing[0]->ID;
		} else {
			$request = new WP_REST_Request( 'POST', '/wp/v2/font-families' );
			$request->set_param(
				'font_family_settings',
				wp_json_encode(
					array(
						'name'       => $family,
						'slug'       => $slug,
						'fontFamily' => "{$family}, sans-serif",
					)
				)
			);
			$response = NBAI_Access::internal_request( $request );
			if ( 201 !== $response->get_status() ) {
				throw new RuntimeException( 'Font family not created: ' . wp_json_encode( $response->get_data() ) );
			}
			$family_id = $response->get_data()['id'];
		}

		$request = new WP_REST_Request( 'POST', "/wp/v2/font-families/{$family_id}/font-faces" );
		$request->set_param( 'font_face_settings', wp_json_encode( array_merge( $face, array( 'src' => $face['src'][0] ) ) ) );
		$response = NBAI_Access::internal_request( $request );
		// 400 with "font_face_exists" means it's already there: fine.
		if ( 201 !== $response->get_status() && 'rest_duplicate_font_face' !== ( $response->get_data()['code'] ?? '' ) ) {
			throw new RuntimeException( 'Font face not created: ' . wp_json_encode( $response->get_data() ) );
		}
	}

	/**
	 * Lists the family in the user's global styles, replacing an earlier entry.
	 */
	private static function activate( $family, $slug, array $face ) {
		$post  = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		$data  = json_decode( get_post_field( 'post_content', $post['ID'] ), true );
		$data  = is_array( $data ) ? $data : array();
		$data += array(
			'version'                     => 3,
			'isGlobalStylesUserThemeJSON' => true,
		);

		$custom = isset( $data['settings']['typography']['fontFamilies']['custom'] ) ? $data['settings']['typography']['fontFamilies']['custom'] : array();
		$faces  = array();
		foreach ( $custom as $i => $entry ) {
			if ( isset( $entry['slug'] ) && $slug === $entry['slug'] ) {
				$faces = isset( $entry['fontFace'] ) ? $entry['fontFace'] : array();
				unset( $custom[ $i ] );
			}
		}
		// Keep other weights/styles of the same family.
		$faces    = array_values(
			array_filter(
				$faces,
				function ( $f ) use ( $face ) {
					return $f['fontWeight'] !== $face['fontWeight'] || $f['fontStyle'] !== $face['fontStyle'];
				}
			)
		);
		$faces[]  = $face;
		$custom[] = array(
			'name'       => $family,
			'slug'       => $slug,
			'fontFamily' => "{$family}, sans-serif",
			'fontFace'   => $faces,
		);
		$data['settings']['typography']['fontFamilies']['custom'] = array_values( $custom );

		wp_update_post(
			array(
				'ID'           => $post['ID'],
				'post_content' => wp_slash( wp_json_encode( $data ) ),
			)
		);
	}
}
