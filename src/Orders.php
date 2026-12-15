<?php
/**
 * Order storage.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Orders live in their own table: they are transactional records, not content.
 */
final class Orders {

	public const STATUSES = array( 'new', 'preparing', 'ready', 'picked_up', 'cancelled' );

	/**
	 * Create or upgrade the tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rmo_slots (
				slot_start datetime NOT NULL,
				booked int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (slot_start)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rmo_orders (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				code varchar(12) NOT NULL,
				created_at datetime NOT NULL,
				slot_start datetime NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'new',
				customer_name varchar(80) NOT NULL,
				phone varchar(30) NOT NULL,
				email varchar(190) NOT NULL DEFAULT '',
				notes text NOT NULL,
				lines_json longtext NOT NULL,
				subtotal int unsigned NOT NULL,
				tax int unsigned NOT NULL,
				total int unsigned NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code),
				KEY slot_start (slot_start)
			) $charset;"
		);
		update_option( 'rmo_db_version', '1' );
	}

	/**
	 * Save an order. Returns its public code, or null on failure.
	 *
	 * @param array<string, mixed> $o Validated order.
	 */
	public static function create( array $o ): ?string {
		global $wpdb;
		for ( $i = 0; $i < 3; $i++ ) {
			$code = strtoupper( substr( str_replace( array( '0', 'O', '1', 'I' ), '', bin2hex( random_bytes( 8 ) ) ), 0, 6 ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$ok = $wpdb->insert(
				$wpdb->prefix . 'rmo_orders',
				array(
					'code'          => $code,
					'created_at'    => gmdate( 'Y-m-d H:i:s' ),
					'slot_start'    => $o['slot']->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
					'status'        => 'new',
					'customer_name' => $o['name'],
					'phone'         => $o['phone'],
					'email'         => $o['email'],
					'notes'         => $o['notes'],
					'lines_json'    => wp_json_encode( $o['quote']['lines'] ),
					'subtotal'      => $o['quote']['subtotal'],
					'tax'           => $o['quote']['tax'],
					'total'         => $o['quote']['total'],
				),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d' )
			);
			if ( $ok ) {
				return $code;
			}
		}
		return null;
	}

	/**
	 * Orders for a local date, by pickup time.
	 *
	 * @param DateTimeImmutable $day Local date.
	 * @return list<array{id: string, code: string, slot_start: string, status: string, customer_name: string, phone: string, notes: string, lines_json: string, total: string}>
	 */
	public static function for_day( DateTimeImmutable $day ): array {
		global $wpdb;
		$start = $day->setTime( 0, 0 )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$end   = $day->setTime( 0, 0 )->modify( '+1 day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$sql  = $wpdb->prepare( 'SELECT id, code, slot_start, status, customer_name, phone, notes, lines_json, total FROM %i WHERE slot_start >= %s AND slot_start < %s ORDER BY slot_start, id', $wpdb->prefix . 'rmo_orders', $start, $end );
		$rows = null === $sql ? null : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		/** Rows as returned with ARRAY_A. @var list<array{id: string, code: string, slot_start: string, status: string, customer_name: string, phone: string, notes: string, lines_json: string, total: string}> $rows */
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Change an order's status. Cancelling gives the slot place back.
	 *
	 * @param int    $id     Order id.
	 * @param string $status New status.
	 */
	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$order = $wpdb->get_row( $wpdb->prepare( "SELECT status, slot_start FROM {$wpdb->prefix}rmo_orders WHERE id = %d", $id ) );
		if ( ! $order ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->prefix . 'rmo_orders', array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		if ( 'cancelled' === $status && 'cancelled' !== $order->status ) {
			$s = Settings::all();
			( new SlotBooker( $wpdb, (int) $s['capacity'] ) )->release( new DateTimeImmutable( $order->slot_start, new DateTimeZone( 'UTC' ) ) );
		}
		return true;
	}
}
