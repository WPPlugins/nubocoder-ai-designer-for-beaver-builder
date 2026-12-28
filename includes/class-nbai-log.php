<?php
/**
 * The log (PLAN-PLUGIN §4): one line per change made through the API, kept
 * after the session ends. The newest 300 are kept.
 *
 * @package NuboCoder_BB_AI_Designer
 */

defined( 'ABSPATH' ) || exit;

class NBAI_Log {

	const OPTION = 'nbai_log';
	const KEEP   = 300;

	/**
	 * @param NBAI_Log_Action $action  What was done.
	 * @param int|null        $target  Template or attachment id.
	 * @param string          $summary Short, readable.
	 */
	public static function add( NBAI_Log_Action $action, ?int $target, string $summary ): void {
		$log     = get_option( self::OPTION, array() );
		$session = get_option( NBAI_Access::OPTION );
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'session' => is_array( $session ) ? (int) $session['opened_at'] : 0,
				'action'  => $action->value,
				'target'  => $target,
				'summary' => mb_substr( $summary, 0, 300 ),
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::KEEP ), false );
	}

	/** @return array[] Newest first. */
	public static function recent( int $n = 50 ): array {
		return array_slice( get_option( self::OPTION, array() ), 0, $n );
	}

	/**
	 * The lines matching the filters, newest first.
	 *
	 * @param NBAI_Log_Action|null $action Only this action (null: all).
	 * @param string               $from   Y-m-d, site time zone ('' : no lower bound).
	 * @param string               $to     Y-m-d, inclusive ('' : no upper bound).
	 * @return array[]
	 */
	public static function find( ?NBAI_Log_Action $action = null, string $from = '', string $to = '' ): array {
		$tz    = wp_timezone();
		$start = $from ? ( new DateTimeImmutable( $from, $tz ) )->getTimestamp() : null;
		$end   = $to ? ( new DateTimeImmutable( $to, $tz ) )->modify( '+1 day' )->getTimestamp() : null;
		return array_values(
			array_filter(
				get_option( self::OPTION, array() ),
				static function ( $e ) use ( $action, $start, $end ) {
					return ( ! $action || $action->value === $e['action'] )
						&& ( null === $start || $e['time'] >= $start )
						&& ( null === $end || $e['time'] < $end );
				}
			)
		);
	}

	public static function count(): int {
		return count( get_option( self::OPTION, array() ) );
	}

	/** Deletes every line (Tools → BB AI Designer → Cleanup). @return int Lines deleted. */
	public static function clear(): int {
		$n = self::count();
		delete_option( self::OPTION );
		return $n;
	}
}
