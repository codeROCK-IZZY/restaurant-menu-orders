<?php
/**
 * Pickup slots and capacity.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Generates pickup slots inside opening hours and books them without overbooking.
 */
final class Slots {

	/**
	 * Constructor.
	 *
	 * @param Hours $hours        Opening hours.
	 * @param int   $slot_minutes Slot length.
	 * @param int   $lead_minutes Minimum preparation time before the first slot.
	 * @param int   $capacity     Orders per slot.
	 * @throws \InvalidArgumentException On invalid settings.
	 */
	public function __construct(
		private Hours $hours,
		private int $slot_minutes = 15,
		private int $lead_minutes = 20,
		private int $capacity = 5
	) {
		if ( $slot_minutes < 5 || $slot_minutes > 120 || $lead_minutes < 0 || $capacity < 1 ) {
			throw new \InvalidArgumentException( 'Invalid slot settings.' );
		}
	}

	/**
	 * The slot capacity.
	 */
	public function capacity(): int {
		return $this->capacity;
	}

	/**
	 * Slots (start times, UTC) from now + lead time for the next `$hours_ahead` hours. A slot must end
	 * before closing time.
	 *
	 * @param DateTimeImmutable $now         Current moment.
	 * @param int               $hours_ahead How far ahead.
	 * @return list<DateTimeImmutable>
	 */
	public function available( DateTimeImmutable $now, int $hours_ahead = 24 ): array {
		$earliest = $now->add( new DateInterval( 'PT' . $this->lead_minutes . 'M' ) );
		$until    = $now->add( new DateInterval( 'PT' . $hours_ahead . 'H' ) );
		$step     = new DateInterval( 'PT' . $this->slot_minutes . 'M' );
		$local    = $now->setTimezone( $this->hours->timezone() );
		$out      = array();
		$days     = (int) ceil( $hours_ahead / 24 );
		for ( $d = -1; $d <= $days; $d++ ) {
			foreach ( $this->hours->intervals_for( $local->modify( "$d day" ) ) as $iv ) {
				$s = $iv[0];
				while ( $s->add( $step ) <= $iv[1] ) {
					if ( $s >= $earliest && $s < $until ) {
						$out[ $s->getTimestamp() ] = $s->setTimezone( new DateTimeZone( 'UTC' ) );
					}
					$s = $s->add( $step );
				}
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Whether a requested slot (any timezone) is one of the offered slots.
	 *
	 * @param DateTimeImmutable $slot Requested slot.
	 * @param DateTimeImmutable $now  Current moment.
	 */
	public function is_offered( DateTimeImmutable $slot, DateTimeImmutable $now ): bool {
		foreach ( $this->available( $now, 72 ) as $s ) {
			if ( $s->getTimestamp() === $slot->getTimestamp() ) {
				return true;
			}
		}
		return false;
	}
}
