<?php
/**
 * The site's CSS block for the designs, as the user pasted it in Appearance →
 * Customize → Additional CSS. The plugin never writes it (the Skill keeps the
 * file on the user's computer and the user pastes it): it only reads it, so
 * the agent knows whether the block is there and which revision.
 *
 * Block: from "/* BEGIN NuboCoder AI Designer — <site> — rev <n> — <date>"
 * to "/* END NuboCoder AI Designer *\/".
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

final class NBAI_Site_Css {

	const BEGIN = '/* BEGIN NuboCoder AI Designer';
	const END   = '/* END NuboCoder AI Designer */';

	/** @return array { pasted, rev, date, bytes } of the block in Additional CSS. */
	public static function status(): array {
		$block = self::block();
		$rev   = null;
		$date  = null;
		if ( '' !== $block && preg_match( '/rev\s+(\d+)\s+—\s+(\d{4}-\d{2}-\d{2})/u', strtok( $block, "\n" ), $m ) ) {
			$rev  = (int) $m[1];
			$date = $m[2];
		}
		return array(
			'pasted' => '' !== $block,
			'rev'    => $rev,
			'date'   => $date,
			'bytes'  => strlen( $block ),
		);
	}

	/** The block as pasted (BEGIN to END), or ''. */
	public static function block(): string {
		$all   = function_exists( 'wp_get_custom_css' ) ? (string) wp_get_custom_css() : '';
		$start = strpos( $all, self::BEGIN );
		if ( false === $start ) {
			return '';
		}
		$end = strpos( $all, self::END, $start );
		return false === $end ? substr( $all, $start ) : substr( $all, $start, $end - $start + strlen( self::END ) );
	}
}
