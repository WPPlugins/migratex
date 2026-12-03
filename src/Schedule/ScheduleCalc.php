<?php

namespace MigrateX\Schedule;

/**
 * When the next scheduled backup is due. Pure arithmetic on a clock and a time zone: no WordPress,
 * no database, so every case (month ends, daylight saving, the moment itself) can be tested directly.
 *
 * Times are wall-clock times in the site's time zone ("every day at 02:00" stays at 02:00 when the
 * clocks change), and the answer is always strictly later than "now", so a run that starts at its
 * own scheduled second cannot be asked to run again at that same second.
 */
final class ScheduleCalc {

	public const DAILY   = 'daily';
	public const WEEKLY  = 'weekly';
	public const MONTHLY = 'monthly';

	/**
	 * @return string[]
	 */
	public static function frequencies(): array {
		return array( self::DAILY, self::WEEKLY, self::MONTHLY );
	}

	/**
	 * @param string        $frequency daily, weekly or monthly.
	 * @param int           $hour      0-23
	 * @param int           $minute    0-59
	 * @param int           $weekday   0 (Sunday) to 6 (Saturday); weekly only.
	 * @param int           $monthday  1-31; monthly only. A month without that day (31 in April) runs on its last day.
	 * @param int           $from      Unix time "now".
	 * @param \DateTimeZone $zone      The site's time zone.
	 * @return int Unix time of the next run, always greater than $from.
	 */
	public static function nextRun( string $frequency, int $hour, int $minute, int $weekday, int $monthday, int $from, \DateTimeZone $zone ): int {
		$hour     = max( 0, min( 23, $hour ) );
		$minute   = max( 0, min( 59, $minute ) );
		$weekday  = max( 0, min( 6, $weekday ) );
		$monthday = max( 1, min( 31, $monthday ) );

		$now = ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( $zone );

		switch ( $frequency ) {
			case self::WEEKLY:
				$ahead     = ( $weekday - (int) $now->format( 'w' ) + 7 ) % 7;
				$candidate = $now->modify( '+' . $ahead . ' days' )->setTime( $hour, $minute, 0 );
				if ( $candidate->getTimestamp() <= $from ) {
					$candidate = $candidate->modify( '+7 days' )->setTime( $hour, $minute, 0 );
				}

				return $candidate->getTimestamp();

			case self::MONTHLY:
				$first = $now->modify( 'first day of this month' );
				for ( $i = 0; $i < 3; $i++ ) {
					$month     = $first->modify( '+' . $i . ' months' );
					$day       = min( $monthday, (int) $month->format( 't' ) );
					$candidate = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), $day )->setTime( $hour, $minute, 0 );
					if ( $candidate->getTimestamp() > $from ) {
						return $candidate->getTimestamp();
					}
				}

				return $from + 30 * 86400; // unreachable: three months always contain a later day.

			case self::DAILY:
			default:
				$candidate = $now->setTime( $hour, $minute, 0 );
				if ( $candidate->getTimestamp() <= $from ) {
					$candidate = $candidate->modify( '+1 day' )->setTime( $hour, $minute, 0 );
				}

				return $candidate->getTimestamp();
		}
	}
}
