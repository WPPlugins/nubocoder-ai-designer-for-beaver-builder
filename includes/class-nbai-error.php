<?php
/**
 * The API's error codes, each with its HTTP status. Answers are one line:
 * the code tells the Skill what to do (ask the user, ask for a
 * new session…), the message says why.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

enum NBAI_Error: string {

	case Missing       = 'nbai_missing';
	case Invalid       = 'nbai_invalid';
	case NotAllowed    = 'nbai_not_allowed';
	case NotTemplate   = 'nbai_not_template';
	case NotRewritable = 'nbai_not_rewritable';
	case InUse         = 'nbai_in_use';
	case Confirm       = 'nbai_confirm';
	case Palette       = 'nbai_palette';
	case NoFile        = 'nbai_no_file';
	case TooBig        = 'nbai_too_big';
	case NotImage      = 'nbai_not_image';
	case NoBackup      = 'nbai_no_backup';
	case NoType        = 'nbai_no_type';
	case NoChapter     = 'nbai_no_chapter';
	case NoSmc         = 'nbai_no_smc';
	case NoTheme       = 'nbai_no_theme';
	case Failed        = 'nbai_failed';
	case Internal      = 'nbai_error';

	/** The HTTP status this error answers with. */
	public function status(): int {
		return match ( $this ) {
			self::NotAllowed                                              => 403,
			self::NotTemplate, self::NoBackup, self::NoType, self::NoChapter => 404,
			self::NotRewritable, self::InUse, self::Confirm, self::Palette, self::NoSmc, self::NoTheme => 409,
			self::TooBig                                                  => 413,
			self::NotImage                                                => 415,
			self::Internal                                                => 500,
			default                                                       => 400,
		};
	}
}
