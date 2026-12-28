<?php
/**
 * What a log line records.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

enum NBAI_Log_Action: string {

	case Build      = 'build';
	case Rewrite    = 'rewrite';
	case Patch      = 'patch';
	case Components = 'components';
	case Module     = 'module';
	case Globals    = 'globals';
	case Theme      = 'theme';
	case Media      = 'media';
	case Restore    = 'restore';
	case Delete     = 'delete';
	case Cleanup    = 'cleanup';
	case Proposal   = 'proposal';
}
