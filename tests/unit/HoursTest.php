<?php
/**
 * Opening hours.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RestaurantMenu\Hours;

final class HoursTest extends TestCase {

	private function bar(): Hours {
		return Hours::parse(
			"mon: closed\ntue: 17:00-23:00\nwed: 17:00-23:00\nthu: 17:00-23:00\nfri: 17:00-02:00\nsat: 12:00-15:00, 17:00-02:00\nsun: 12:00-21:00",
			'America/New_York',
			"2026-12-25: closed\n2026-12-31: 17:00-03:00"
		);
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function moments(): array {
		return array(
			'tue 18:00 local is 23:00 UTC'               => array( '2026-12-08T23:00:00Z', true ),
			'tue 16:59 local'                            => array( '2026-12-08T21:59:00Z', false ),
			'tue 23:00 local closes exactly'             => array( '2026-12-09T04:00:00Z', false ),
			'sat 01:30 local is still friday night'      => array( '2026-12-12T06:30:00Z', true ),
			'sat 02:00 local just closed'                => array( '2026-12-12T07:00:00Z', false ),
			'sat between lunch and dinner'               => array( '2026-12-12T21:00:00Z', false ),
			'monday closed all day'                      => array( '2026-12-07T22:00:00Z', false ),
			'christmas friday is closed'                 => array( '2026-12-25T23:00:00Z', false ),
			'new year eve special until 3am'             => array( '2027-01-01T07:30:00Z', true ),
			'spring forward: sun 20:00 EDT'              => array( '2026-03-09T00:00:00Z', true ),
			'fall back: sat 01:30 EDT after fri open'    => array( '2026-10-31T05:30:00Z', true ),
			'fall back night: sun 01:30 EST, sat open'   => array( '2026-11-01T06:30:00Z', true ),
			'fall back night: sun 02:30 EST is closed'   => array( '2026-11-01T07:30:00Z', false ),
		);
	}

	#[DataProvider( 'moments' )]
	public function test_open_at( string $utc, bool $open ): void {
		$this->assertSame( $open, $this->bar()->is_open( new DateTimeImmutable( $utc ) ) );
	}

	public function test_status_text(): void {
		$h = $this->bar();
		$this->assertSame( 'Open until 2:00', $h->status( new DateTimeImmutable( '2026-12-12T03:00:00Z' ) ) );
		$this->assertSame( 'Closed. Opens Tue 17:00', $h->status( new DateTimeImmutable( '2026-12-07T15:00:00Z' ) ) );
		$this->assertSame( 'Closed. Opens at 17:00', $h->status( new DateTimeImmutable( '2026-12-08T15:00:00Z' ) ) );
	}

	public function test_schema_lists_weekly_hours_and_closures(): void {
		$spec = $this->bar()->schema();
		$this->assertContains(
			array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/Friday', 'opens' => '17:00', 'closes' => '02:00' ),
			$spec
		);
		$this->assertContains(
			array( '@type' => 'OpeningHoursSpecification', 'validFrom' => '2026-12-25', 'validThrough' => '2026-12-25', 'opens' => '00:00', 'closes' => '00:00' ),
			$spec
		);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function bad(): array {
		return array(
			'unknown day'   => array( 'xyz: 10:00-12:00' ),
			'bad time'      => array( 'mon: 25:00-26:00' ),
			'empty range'   => array( 'mon: 10:00-10:00' ),
			'garbage'       => array( 'monday open late' ),
		);
	}

	#[DataProvider( 'bad' )]
	public function test_rejects_bad_input( string $text ): void {
		$this->expectException( InvalidArgumentException::class );
		Hours::parse( $text, 'UTC' );
	}
}
