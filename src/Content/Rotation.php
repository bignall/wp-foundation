<?php
/**
 * Picks what to feature next from a list, so nothing repeats too soon.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Content;

/**
 * Never-shared candidates come first (in the order given); after that, the one shared longest
 * ago, as long as that was at least $avoidDays ago.
 */
final class Rotation {

	/**
	 * @param list<int>       $candidates IDs that may be picked, in order of preference.
	 * @param array<int, int> $lastShared ID => when it was last shared (Unix time).
	 * @param int             $avoidDays  Don't pick anything shared in the last this many days.
	 * @param int|null        $now        Current time (for tests).
	 * @return int|null The ID to share next, or null when everything was shared too recently.
	 */
	public static function pick( array $candidates, array $lastShared, int $avoidDays = 30, ?int $now = null ): ?int {
		$now    = $now ?? time();
		$cutoff = $now - max( 0, $avoidDays ) * DAY_IN_SECONDS;
		$oldest = null;
		$when   = PHP_INT_MAX;
		foreach ( $candidates as $id ) {
			$id   = (int) $id;
			$last = (int) ( $lastShared[ $id ] ?? 0 );
			if ( 0 === $last ) {
				return $id;
			}
			if ( $last <= $cutoff && $last < $when ) {
				$oldest = $id;
				$when   = $last;
			}
		}
		return $oldest;
	}
}
