<?php
/**
 * Pickup slots.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RestaurantMenu\Hours;
use RestaurantMenu\Slots;

final class SlotsTest extends TestCase {

	public function test_slots_respect_lead_time_and_closing(): void {
		$hours = Hours::parse( 'tue: 17:00-18:00', 'America/New_York' );
		$slots = new Slots( $hours, 15, 20, 5 );
		// Tuesday 16:50 local. First slot needs 20 minutes: 17:15 is the first start >= 17:10.
		$now  = new DateTimeImmutable( '2026-12-08T21:50:00Z' );
		$list = array_map( static fn( $s ) => $s->setTimezone( $hours->timezone() )->format( 'H:i' ), $slots->available( $now, 24 ) );
		$this->assertSame( array( '17:15', '17:30', '17:45' ), $list ); // 18:00 would end after closing
	}

	public function test_overnight_slots_cross_midnight(): void {
		$hours = Hours::parse( 'fri: 23:00-01:00', 'Europe/London' );
		$slots = new Slots( $hours, 30, 0, 5 );
		$now   = new DateTimeImmutable( '2026-12-11T22:00:00Z' );
		$this->assertCount( 4, $slots->available( $now, 6 ) );
	}

	public function test_only_offered_slots_are_accepted(): void {
		$hours = Hours::parse( 'tue: 17:00-18:00', 'America/New_York' );
		$slots = new Slots( $hours, 15, 0, 5 );
		$now   = new DateTimeImmutable( '2026-12-08T21:00:00Z' );
		$this->assertTrue( $slots->is_offered( new DateTimeImmutable( '2026-12-08T17:15:00-05:00' ), $now ) );
		$this->assertFalse( $slots->is_offered( new DateTimeImmutable( '2026-12-08T17:20:00-05:00' ), $now ) );
		$this->assertFalse( $slots->is_offered( new DateTimeImmutable( '2026-12-08T03:00:00-05:00' ), $now ) );
	}
}
