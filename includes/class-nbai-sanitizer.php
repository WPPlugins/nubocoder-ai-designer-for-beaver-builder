<?php
/**
 * Cleans what the agent sends before it is written. The agent reads design
 * files that may come from anyone; a design could carry instructions to plant
 * a script in a template, which Beaver Builder would store as written (the
 * request runs as the admin who opened the session) and run for every visitor
 * and editor. So every text in an IR or a patch loses: <script>, <iframe>, <object>, <embed>
 * and <base> elements, <style> elements, on…= event attributes and
 * javascript:/vbscript: URLs; a `style` attribute keeps only what WordPress's
 * own filter for post content allows (safecss_filter_attr()).
 *
 * Code is never accepted at all (refuse_code()): no CSS or JS of the user's
 * own reaches a template (WordPress.org's rule on arbitrary code). Styles come
 * from the IR's style keys, which the plugin turns into CSS itself; what they
 * can't express goes in the user's own Additional CSS (the Skill writes it).
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go to the REST API as JSON, or are escaped where the admin screen shows them.

final class NBAI_Sanitizer {

	/** Keys holding node CSS (printed inside a <style> element). */
	const CSS_KEYS = array( 'css', 'bb_css_code' );

	/** BB settings that hold code: never accepted from a request. */
	const CODE_SETTINGS = array( 'bb_css_code', 'bb_js_code' );

	/** The answer for any code in a request. */
	const NO_CODE = 'For security this plugin does not accept CSS or JS code. Use the style keys (they cover hover, flex, position, text-wrap, clip, dividers…); for anything else give the node a "class" (nbai-…) and put the CSS in the site\'s CSS file for the Customizer (Skill: references/css.md).';

	/**
	 * Refuses a request carrying code: a `css` key anywhere (a node's style,
	 * a patch's `to`, a raw setting such as a layered background's computed
	 * CSS) or BB's code settings.
	 *
	 * @param mixed  $data The IR, patch or components map.
	 * @param string $path Where, for the message.
	 * @throws NBAI_Http_Error On the first piece of code found.
	 */
	public static function refuse_code( $data, string $path ): void {
		if ( ! is_array( $data ) ) {
			return;
		}
		foreach ( $data as $k => $v ) {
			$here = $path . '.' . $k;
			if ( 'kept' === $k ) {
				if ( ! self::verify_kept( $v ) ) {
					throw new NBAI_Http_Error( NBAI_Error::Invalid, "{$here}: changed. \"kept\" carries code already on the site (from export), signed: send it back exactly as export gave it, or leave it out to drop that code." );
				}
				continue;
			}
			if ( is_string( $k ) && ( 'css' === $k || in_array( $k, self::CODE_SETTINGS, true ) ) ) {
				throw new NBAI_Http_Error( NBAI_Error::Invalid, "{$here}: " . self::NO_CODE );
			}
			self::refuse_code( $v, $here );
		}
	}

	/**
	 * Cleans every string in an IR, a patch or a components map.
	 *
	 * @param mixed $data
	 * @return mixed The same structure, cleaned.
	 */
	public static function clean( $data ) {
		return self::walk( $data, '' );
	}

	private static function walk( $data, string $key ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $k => $v ) {
				$data[ $k ] = self::walk( $v, is_string( $k ) ? $k : $key );
			}
			return $data;
		}
		if ( ! is_string( $data ) ) {
			return $data;
		}
		return in_array( $key, self::CSS_KEYS, true ) ? self::css( $data ) : self::html( $data );
	}

	/**
	 * Takes the settings that hold code out of an exported node's settings:
	 * BB's code settings and any value with a `css` inside (a layered
	 * background). They come back signed (`kept`), so a node can be moved or
	 * replaced with the code it already has, but no new code gets in.
	 *
	 * @param array $settings Exported settings; the code ones are removed.
	 * @return array|null { code, sig } or null when there is none.
	 */
	public static function split_code( array &$settings ): ?array {
		$code = array();
		foreach ( $settings as $key => $value ) {
			if ( in_array( $key, self::CODE_SETTINGS, true ) || ( is_array( $value ) && self::has_css_key( $value ) ) ) {
				$code[ $key ] = $value;
				unset( $settings[ $key ] );
			}
		}
		if ( ! $code ) {
			return null;
		}
		return array(
			'code' => $code,
			'sig'  => self::sign( $code ),
		);
	}

	/** Whether a `kept` value is exactly what export signed. */
	public static function verify_kept( $kept ): bool {
		return is_array( $kept ) && isset( $kept['code'], $kept['sig'] ) && is_array( $kept['code'] ) && is_string( $kept['sig'] )
			&& 2 === count( $kept ) && hash_equals( self::sign( $kept['code'] ), $kept['sig'] );
	}

	private static function sign( array $code ): string {
		return hash_hmac( 'sha256', 'kept|' . wp_json_encode( $code ), wp_salt( 'auth' ) );
	}

	private static function has_css_key( array $value ): bool {
		foreach ( $value as $k => $v ) {
			if ( 'css' === $k || ( is_array( $v ) && self::has_css_key( $v ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Elements removed with their content. */
	const DROP_ELEMENTS = 'script|style|iframe|object|embed|frame|frameset|noscript|template';

	/**
	 * Tags removed wherever they are left (stray or unclosed). SVG animation
	 * elements too: they can set an attribute (a link's href) to any value.
	 */
	const DROP_TAGS = 'script|style|iframe|object|embed|base|frame|frameset|meta|link|noscript|template|animate|animatemotion|animatetransform|set|handler|listener';

	/** Attributes holding a URL a browser may follow or load. */
	const URL_ATTRIBUTES = array( 'href', 'src', 'action', 'formaction', 'xlink:href', 'data', 'poster', 'background' );

	/** HTML and plain values: no executable elements, handlers or script URLs. */
	public static function html( string $value ): string {
		if ( false === strpbrk( $value, '<:=' ) ) {
			return $value;
		}
		// Whole elements with their content, then stray tags, until nothing is
		// left to remove (a removal must not join the halves of another tag).
		do {
			$before = $value;
			$value  = preg_replace( '#<(' . self::DROP_ELEMENTS . ')\b[^>]*>.*?</\1\s*>#is', '', $value );
			$value  = preg_replace( '#</?(' . self::DROP_TAGS . ')\b[^>]*>#i', '', $value );
		} while ( $value !== $before );
		$value = self::attributes( $value );
		// Script URLs as a whole value (a link setting) or in plain text.
		if ( self::is_script_url( $value ) ) {
			$lead  = strspn( $value, " \t\n\r\0\x0B" );
			$value = substr( $value, 0, $lead ) . 'blocked:' . substr( $value, strpos( $value, ':' ) + 1 );
		}
		return preg_replace( '#(?:java|vb)script\s*:#i', 'blocked:', $value );
	}

	/**
	 * Event handlers and script URLs in attributes, read as a browser reads
	 * them (WordPress's HTML tokenizer: any separator, quoted `>`, entities).
	 * Inline `style` attributes keep only the properties and values WordPress
	 * allows in post content for users without unfiltered_html
	 * (safecss_filter_attr()): no free CSS, as in the rest of the plugin.
	 */
	private static function attributes( string $html ): string {
		if ( false === strpos( $html, '<' ) ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			foreach ( (array) $tags->get_attribute_names_with_prefix( 'on' ) as $name ) {
				$tags->remove_attribute( $name );
			}
			$tags->remove_attribute( 'srcdoc' );
			$style = $tags->get_attribute( 'style' );
			if ( null !== $style ) {
				$style = is_string( $style ) ? safecss_filter_attr( self::hex_colors( $style ) ) : '';
				if ( '' === $style ) {
					$tags->remove_attribute( 'style' );
				} else {
					$tags->set_attribute( 'style', $style );
				}
			}
			foreach ( self::URL_ATTRIBUTES as $name ) {
				$url = $tags->get_attribute( $name );
				if ( is_string( $url ) && self::is_script_url( $url ) ) {
					$tags->remove_attribute( $name );
				}
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Color functions in an inline style → the same colors as hex, which
	 * WordPress's filter keeps (it drops rgb()/rgba()/hsl() whole
	 * declarations). Anything else is left for the filter to judge.
	 */
	private static function hex_colors( string $style ): string {
		return (string) preg_replace_callback(
			'/\b(?:rgba?|hsla?)\([^()]*\)/i',
			static function ( $m ) {
				return NBAI_Css_Value::to_hex( $m[0] ) ?? $m[0];
			},
			$style
		);
	}

	/**
	 * Whether a URL runs code when followed: javascript:, vbscript: or a
	 * non-image data: URL, also with the spaces and control characters a
	 * browser ignores inside the scheme.
	 */
	private static function is_script_url( string $url ): bool {
		$url = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', $url ) );
		return (bool) preg_match( '#^(?:javascript:|vbscript:|data:(?!image/))#', $url );
	}

	/** Node CSS: never leaves its <style> element, no script URLs. */
	public static function css( string $value ): string {
		$value = preg_replace( '#<\s*/?\s*(style|script)#i', '', $value );
		return preg_replace( '#(?:java|vb)script\s*:#i', 'blocked:', $value );
	}
}
