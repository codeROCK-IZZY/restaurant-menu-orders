<?php
/**
 * Opening hours in the restaurant's own timezone.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain-text messages; escaped where displayed (Settings::sanitize).

/**
 * Weekly opening hours with date exceptions, evaluated in the restaurant's timezone.
 *
 * Handles what naive implementations get wrong: the server running in UTC while the restaurant is not,
 * ranges that cross midnight ("18:00-02:00" belongs to the day it opens), daylight-saving changes, and
 * holiday closures or special hours.
 */
final class Hours {

	private const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	/**
	 * Weekly ranges per day, e.g. ['mon' => [['11:00', '14:00'], ['17:00', '22:00']]].
	 *
	 * @var array<string, list<array{0: string, 1: string}>>
	 */
	private array $weekly;

	/**
	 * Date exceptions: 'Y-m-d' => list of ranges (empty list = closed all day).
	 *
	 * @var array<string, list<array{0: string, 1: string}>>
	 */
	private array $exceptions;

	/**
	 * The restaurant's timezone.
	 *
	 * @var DateTimeZone
	 */
	private DateTimeZone $tz;

	/**
	 * Constructor.
	 *
	 * @param array<string, list<array{0: string, 1: string}>> $weekly     Weekly ranges.
	 * @param string                                           $timezone   IANA timezone, e.g. America/New_York.
	 * @param array<string, list<array{0: string, 1: string}>> $exceptions Date exceptions.
	 * @throws InvalidArgumentException On malformed input.
	 */
	public function __construct( array $weekly, string $timezone, array $exceptions = array() ) {
		$this->tz = new DateTimeZone( $timezone );
		foreach ( $weekly as $day => $ranges ) {
			if ( ! in_array( $day, self::DAYS, true ) ) {
				throw new InvalidArgumentException( "Unknown day '$day'." );
			}
			self::check_ranges( $ranges );
		}
		foreach ( $exceptions as $date => $ranges ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
				throw new InvalidArgumentException( "Bad exception date '$date'." );
			}
			self::check_ranges( $ranges );
		}
		$this->weekly     = $weekly;
		$this->exceptions = $exceptions;
	}

	/**
	 * Parse the settings format: one line per day, "mon: 11:00-14:00, 17:00-22:00", "sun: closed".
	 *
	 * @param string $text     Weekly hours text.
	 * @param string $timezone IANA timezone.
	 * @param string $except   Exceptions text: "2026-12-25: closed" or "2026-12-31: 17:00-01:00".
	 * @return self
	 * @throws InvalidArgumentException On malformed input.
	 */
	public static function parse( string $text, string $timezone, string $except = '' ): self {
		return new self( self::parse_lines( $text, true ), $timezone, self::parse_lines( $except, false ) );
	}

	/**
	 * Parse "key: ranges" lines.
	 *
	 * @param string $text Text.
	 * @param bool   $days Whether keys are weekdays (else dates).
	 * @return array<string, list<array{0: string, 1: string}>>
	 * @throws InvalidArgumentException On malformed input.
	 */
	private static function parse_lines( string $text, bool $days ): array {
		$out   = array();
		$split = preg_split( '/\R/', trim( $text ) );
		foreach ( false === $split ? array() : $split as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^([a-z]{3}|\d{4}-\d{2}-\d{2})\s*:\s*(.+)$/i', $line, $m ) ) {
				throw new InvalidArgumentException( "Cannot read hours line '$line'." );
			}
			$key = $days ? strtolower( substr( $m[1], 0, 3 ) ) : $m[1];
			if ( 'closed' === strtolower( trim( $m[2] ) ) ) {
				$out[ $key ] = array();
				continue;
			}
			$ranges = array();
			foreach ( explode( ',', $m[2] ) as $part ) {
				if ( ! preg_match( '/^\s*(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})\s*$/', $part, $r ) ) {
					throw new InvalidArgumentException( "Cannot read range '$part'." );
				}
				$ranges[] = array( str_pad( $r[1], 5, '0', STR_PAD_LEFT ), str_pad( $r[2], 5, '0', STR_PAD_LEFT ) );
			}
			$out[ $key ] = $ranges;
		}
		return $out;
	}

	/**
	 * Validate ranges.
	 *
	 * @param mixed $ranges Ranges.
	 * @throws InvalidArgumentException On malformed ranges.
	 */
	private static function check_ranges( $ranges ): void {
		if ( ! is_array( $ranges ) ) {
			throw new InvalidArgumentException( 'Ranges must be a list.' );
		}
		foreach ( $ranges as $r ) {
			if ( ! is_array( $r ) || 2 !== count( $r ) ) {
				throw new InvalidArgumentException( 'Each range needs an opening and a closing time.' );
			}
			foreach ( $r as $t ) {
				if ( ! is_string( $t ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $t ) ) {
					throw new InvalidArgumentException( "Bad time '" . ( is_string( $t ) ? $t : '?' ) . "'." );
				}
			}
			if ( $r[0] === $r[1] ) {
				throw new InvalidArgumentException( 'A range cannot open and close at the same time.' );
			}
		}
	}

	/**
	 * The timezone.
	 */
	public function timezone(): DateTimeZone {
		return $this->tz;
	}

	/**
	 * Concrete open intervals that start on a local calendar date. Overnight ranges end the next day.
	 *
	 * @param DateTimeImmutable $day Any time on that local date.
	 * @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>
	 */
	public function intervals_for( DateTimeImmutable $day ): array {
		$local  = $day->setTimezone( $this->tz );
		$date   = $local->format( 'Y-m-d' );
		$ranges = $this->exceptions[ $date ] ?? ( $this->weekly[ self::DAYS[ (int) $local->format( 'N' ) - 1 ] ] ?? array() );
		$out    = array();
		foreach ( $ranges as $r ) {
			$open  = new DateTimeImmutable( "$date {$r[0]}", $this->tz );
			$close = new DateTimeImmutable( "$date {$r[1]}", $this->tz );
			if ( $r[1] <= $r[0] ) {
				$close = new DateTimeImmutable( $local->modify( '+1 day' )->format( 'Y-m-d' ) . " {$r[1]}", $this->tz );
			}
			$out[] = array( $open, $close );
		}
		return $out;
	}

	/**
	 * Whether the restaurant is open at a moment (any timezone).
	 *
	 * @param DateTimeImmutable $t Moment.
	 */
	public function is_open( DateTimeImmutable $t ): bool {
		return null !== $this->current_interval( $t );
	}

	/**
	 * The interval containing the moment, checking the previous day for overnight ranges.
	 *
	 * @param DateTimeImmutable $t Moment.
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
	 */
	public function current_interval( DateTimeImmutable $t ): ?array {
		$local = $t->setTimezone( $this->tz );
		foreach ( array( $local->modify( '-1 day' ), $local ) as $day ) {
			foreach ( $this->intervals_for( $day ) as $iv ) {
				if ( $iv[0] <= $t && $t < $iv[1] ) {
					return $iv;
				}
			}
		}
		return null;
	}

	/**
	 * The next opening at or after a moment, looking ahead up to 14 days.
	 *
	 * @param DateTimeImmutable $t Moment.
	 */
	public function next_open( DateTimeImmutable $t ): ?DateTimeImmutable {
		$local = $t->setTimezone( $this->tz );
		for ( $i = 0; $i <= 14; $i++ ) {
			foreach ( $this->intervals_for( $local->modify( "+$i day" ) ) as $iv ) {
				if ( $iv[0] >= $t ) {
					return $iv[0];
				}
			}
		}
		return null;
	}

	/**
	 * A short status for the site header, e.g. "Open until 22:00" or "Closed. Opens Tue 11:00".
	 *
	 * @param DateTimeImmutable $t Moment.
	 */
	public function status( DateTimeImmutable $t ): string {
		$iv = $this->current_interval( $t );
		if ( $iv ) {
			return 'Open until ' . $iv[1]->format( 'G:i' );
		}
		$next = $this->next_open( $t );
		if ( ! $next ) {
			return 'Closed';
		}
		$same_day = $next->format( 'Y-m-d' ) === $t->setTimezone( $this->tz )->format( 'Y-m-d' );
		return 'Closed. Opens ' . ( $same_day ? 'at ' : $next->format( 'D' ) . ' ' ) . $next->format( 'G:i' );
	}

	/**
	 * Schema.org openingHoursSpecification for the weekly hours plus upcoming exceptions.
	 *
	 * @return list<array<string, string>>
	 */
	public function schema(): array {
		$names = array(
			'mon' => 'Monday',
			'tue' => 'Tuesday',
			'wed' => 'Wednesday',
			'thu' => 'Thursday',
			'fri' => 'Friday',
			'sat' => 'Saturday',
			'sun' => 'Sunday',
		);
		$out   = array();
		foreach ( $this->weekly as $day => $ranges ) {
			foreach ( $ranges as $r ) {
				$out[] = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => 'https://schema.org/' . $names[ $day ],
					'opens'     => $r[0],
					'closes'    => $r[1],
				);
			}
		}
		foreach ( $this->exceptions as $date => $ranges ) {
			if ( array() === $ranges ) {
				// Schema.org convention for a closed day: opens and closes at 00:00.
				$out[] = array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => $date,
					'validThrough' => $date,
					'opens'        => '00:00',
					'closes'       => '00:00',
				);
			}
			foreach ( $ranges as $r ) {
				$out[] = array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => $date,
					'validThrough' => $date,
					'opens'        => $r[0],
					'closes'       => $r[1],
				);
			}
		}
		return $out;
	}
}
