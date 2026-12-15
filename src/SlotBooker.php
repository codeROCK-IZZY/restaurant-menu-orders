<?php
/**
 * Atomic slot capacity.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Books pickup slots so that a slot never takes more orders than its capacity, even when many customers
 * order at the same moment.
 *
 * One statement does the check and the increment under the row lock:
 *   INSERT ... ON DUPLICATE KEY UPDATE booked = IF(booked < cap, booked + 1, booked)
 * MySQL reports 1 affected row for a new slot, 2 when the counter went up, and 0 when the slot was full.
 *
 * The 'naive' mode (read the count, then write count + 1) exists only for the evaluation, to measure the
 * overbooking it causes. It can be selected only when RMO_EVALUATION is defined.
 */
final class SlotBooker {

	/**
	 * Constructor.
	 *
	 * @param \wpdb  $db       Database.
	 * @param int    $capacity Orders per slot.
	 * @param string $mode     'atomic' or 'naive'.
	 */
	public function __construct( private \wpdb $db, private int $capacity, private string $mode = 'atomic' ) {
		if ( 'naive' === $mode && ! defined( 'RMO_EVALUATION' ) ) {
			$this->mode = 'atomic';
		}
	}

	/**
	 * Slot key in UTC.
	 *
	 * @param DateTimeImmutable $slot Slot start.
	 */
	private static function key( DateTimeImmutable $slot ): string {
		return $slot->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Take one place in a slot. Returns false if the slot is full.
	 *
	 * @param DateTimeImmutable $slot Slot start.
	 */
	public function book( DateTimeImmutable $slot ): bool {
		$table = $this->db->prefix . 'rmo_slots';
		$key   = self::key( $slot );
		if ( 'naive' === $this->mode ) {
			$booked = $this->booked( $slot );
			if ( $booked >= $this->capacity ) {
				return false;
			}
			$sql = $this->db->prepare( 'INSERT INTO %i (slot_start, booked) VALUES (%s, %d) ON DUPLICATE KEY UPDATE booked = %d', $table, $key, $booked + 1, $booked + 1 );
			if ( null !== $sql ) {
				$this->db->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			}
			return true;
		}
		$sql = $this->db->prepare(
			'INSERT INTO %i (slot_start, booked) VALUES (%s, 1) ON DUPLICATE KEY UPDATE booked = IF(booked < %d, booked + 1, booked)',
			$table,
			$key,
			$this->capacity
		);
		if ( null === $sql ) {
			return false;
		}
		$rows = $this->db->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		return is_int( $rows ) && $rows > 0;
	}

	/**
	 * Give a place back (order cancelled, or saving the order failed).
	 *
	 * @param DateTimeImmutable $slot Slot start.
	 */
	public function release( DateTimeImmutable $slot ): void {
		$sql = $this->db->prepare( 'UPDATE %i SET booked = GREATEST(booked - 1, 0) WHERE slot_start = %s', $this->db->prefix . 'rmo_slots', self::key( $slot ) );
		if ( null !== $sql ) {
			$this->db->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		}
	}

	/**
	 * Places taken in a slot.
	 *
	 * @param DateTimeImmutable $slot Slot start.
	 */
	public function booked( DateTimeImmutable $slot ): int {
		$sql = $this->db->prepare( 'SELECT booked FROM %i WHERE slot_start = %s', $this->db->prefix . 'rmo_slots', self::key( $slot ) );
		return null === $sql ? 0 : (int) $this->db->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	}
}
