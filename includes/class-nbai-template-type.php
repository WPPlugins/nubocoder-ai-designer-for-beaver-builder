<?php
/**
 * What a template holds (PLAN-PLUGIN §0): a whole layout, one row (a
 * section), one column or one module.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

enum NBAI_Template_Type: string {

	case Layout = 'layout';
	case Row    = 'row';
	case Column = 'column';
	case Module = 'module';

	/** @return string[] */
	public static function values(): array {
		return array_column( self::cases(), 'value' );
	}
}
