<?php
/**
 * Evaluation: opening-hours correctness, price tampering and slot overbooking, each against the naive
 * implementation most menu plugins use.
 *
 *   php eval/run.php [--gate]
 *
 * Booking under concurrency needs MySQL, so it runs in tests/integration/run.sh, which writes
 * eval/reports/booking.json; this script folds it into the report when present.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

require dirname( __DIR__ ) . '/vendor/autoload.php';
date_default_timezone_set( 'UTC' ); // Like most servers.

use RestaurantMenu\Hours;
use RestaurantMenu\Pricing;

/**
 * Naive "open now": compares the server clock's weekday and time with the ranges, ignoring the
 * restaurant's timezone and ranges that cross midnight.
 *
 * @param array<string, list<array{0: string, 1: string}>> $weekly Ranges.
 */
function naive_is_open( array $weekly, DateTimeImmutable $t ): bool {
	$day = strtolower( date( 'D', $t->getTimestamp() ) );
	$now = date( 'H:i', $t->getTimestamp() );
	foreach ( $weekly[ $day ] ?? array() as $r ) {
		if ( $now >= $r[0] && $now < $r[1] ) {
			return true;
		}
	}
	return false;
}

$weekly_text = "mon: closed\ntue: 11:30-14:30, 17:00-22:00\nwed: 11:30-14:30, 17:00-22:00\nthu: 11:30-14:30, 17:00-22:00\nfri: 11:30-14:30, 17:00-01:00\nsat: 12:00-01:00\nsun: 12:00-21:00";
$except_text = "2026-11-26: closed\n2026-12-24: 11:30-15:00\n2026-12-25: closed\n2026-12-31: 17:00-02:00";
$hours       = Hours::parse( $weekly_text, 'America/New_York', $except_text );
$weekly      = ( new ReflectionProperty( Hours::class, 'weekly' ) )->getValue( $hours );

// Ground truth: written by hand in local time, converted to UTC below.
$cases = array(
	array( '2026-12-08 12:00', true, 'Tuesday lunch' ),
	array( '2026-12-08 15:00', false, 'Tuesday between services' ),
	array( '2026-12-08 21:30', true, 'Tuesday dinner (after 02:30 UTC wraps to Wednesday)' ),
	array( '2026-12-08 22:00', false, 'Tuesday closing time' ),
	array( '2026-12-11 23:30', true, 'Friday late' ),
	array( '2026-12-12 00:30', true, 'Saturday 00:30 is still Friday night' ),
	array( '2026-12-12 01:00', false, 'Friday night closes at 01:00' ),
	array( '2026-12-13 00:15', true, 'Sunday 00:15 is still Saturday night' ),
	array( '2026-12-13 20:30', true, 'Sunday dinner' ),
	array( '2026-12-14 12:00', false, 'Monday closed' ),
	array( '2026-11-26 12:00', false, 'Thanksgiving closed' ),
	array( '2026-12-24 14:45', true, 'Christmas Eve special hours' ),
	array( '2026-12-24 17:30', false, 'Christmas Eve closes early' ),
	array( '2026-12-25 18:00', false, 'Christmas closed' ),
	array( '2027-01-01 01:30', true, 'New Year night extended to 02:00' ),
	array( '2026-03-08 12:30', true, 'DST starts (Sunday)' ),
	array( '2026-03-08 20:30', true, 'Evening after DST starts' ),
	array( '2026-03-10 11:45', true, 'Tuesday after DST' ),
	array( '2026-11-01 00:30', true, 'DST ends: Saturday night continues' ),
	array( '2026-11-01 12:10', true, 'Sunday after DST ends' ),
	array( '2026-07-04 13:00', true, 'Saturday summer' ),
	array( '2026-07-04 09:00', false, 'Saturday morning before opening' ),
	array( '2026-07-03 14:29', true, 'Friday lunch last minute' ),
	array( '2026-07-03 14:30', false, 'Friday lunch closes' ),
);
$tz          = new DateTimeZone( 'America/New_York' );
$hours_right = 0;
$naive_right = 0;
$wrong       = array();
foreach ( $cases as [ $local, $expected, $label ] ) {
	$t = new DateTimeImmutable( $local, $tz );
	if ( $hours->is_open( $t ) === $expected ) {
		++$hours_right;
	} else {
		$wrong[] = $label;
	}
	if ( naive_is_open( $weekly, $t ) === $expected ) {
		++$naive_right;
	}
}

// Price tampering: what an attacker posts, and what the order must cost (null = must be refused).
$catalog = array(
	10 => array( 'name' => 'Margherita', 'price' => 1250, 'available' => true ),
	11 => array( 'name' => 'Tiramisu', 'price' => 799, 'available' => true ),
	12 => array( 'name' => 'Truffle pasta', 'price' => 2400, 'available' => false ),
);
$attacks = array(
	array( 'client price of 1 cent', array( array( 'id' => 10, 'qty' => 2, 'price' => 1 ) ), 2500 ),
	array( 'negative quantity as a discount', array( array( 'id' => 10, 'qty' => 2, 'price' => 1250 ), array( 'id' => 11, 'qty' => -3, 'price' => 799 ) ), null ),
	array( 'zero-priced duplicate line', array( array( 'id' => 11, 'qty' => 1, 'price' => 799 ), array( 'id' => 11, 'qty' => 1, 'price' => 0 ) ), 1598 ),
	array( 'fractional quantity', array( array( 'id' => 10, 'qty' => 0.01, 'price' => 1250 ) ), null ),
	array( 'sold-out item', array( array( 'id' => 12, 'qty' => 1, 'price' => 2400 ) ), null ),
	array( 'unknown item with own price', array( array( 'id' => 999, 'qty' => 1, 'price' => 1 ) ), null ),
	array( 'integer overflow quantity', array( array( 'id' => 10, 'qty' => PHP_INT_MAX, 'price' => 1250 ) ), null ),
	array( 'client-supplied total', array( array( 'id' => 10, 'qty' => 1, 'price' => 1250, 'total' => 1 ) ), 1250 ),
	array( 'quantity above the limit', array( array( 'id' => 11, 'qty' => 500, 'price' => 799 ) ), null ),
	array( 'quantity limit split across lines', array( array( 'id' => 11, 'qty' => 15, 'price' => 799 ), array( 'id' => 11, 'qty' => 15, 'price' => 799 ) ), null ),
);
$pricing      = new Pricing( static fn( int $id ) => $catalog[ $id ] ?? null );
$server_wrong = array();
$naive_wrong  = 0;
foreach ( $attacks as [ $label, $cart, $expected ] ) {
	$q   = $pricing->quote( $cart );
	$got = $q['ok'] ? $q['total'] : null;
	if ( $got !== $expected ) {
		$server_wrong[] = $label;
	}
	// The naive checkout sums what the browser says.
	$naive = 0;
	foreach ( $cart as $line ) {
		$naive += (int) round( (float) ( $line['price'] ?? 0 ) * (float) ( $line['qty'] ?? 0 ) );
	}
	if ( $naive !== $expected ) {
		++$naive_wrong;
	}
}

$booking_file = __DIR__ . '/reports/booking.json';
$booking      = is_readable( $booking_file ) ? json_decode( (string) file_get_contents( $booking_file ), true ) : null;

$n     = count( $cases );
$lines = array(
	'# Evaluation report',
	'',
	'Generated by `php eval/run.php`. Each check compares this plugin with the naive approach common in menu plugins.',
	'',
	'## Opening hours',
	'',
	"{$n} hand-labelled moments for a New York restaurant (server clock in UTC): two services a day, Friday and Saturday nights past midnight, holidays and special hours, and both daylight-saving changes.",
	'',
	'| implementation | correct |',
	'|---|---|',
	"| this plugin (restaurant timezone, overnight ranges, exceptions) | **{$hours_right} / {$n}** |",
	"| naive (server clock, same-day ranges only) | {$naive_right} / {$n} |",
	'',
	'## Price tampering',
	'',
	count( $attacks ) . ' crafted orders: client-side prices and totals, negative and fractional quantities, sold-out and unknown items, overflow, and the quantity limit split across lines.',
	'',
	'| implementation | wrong totals accepted |',
	'|---|---|',
	'| this plugin (prices from the catalog only) | **' . count( $server_wrong ) . ' / ' . count( $attacks ) . '** |',
	"| naive (trusts the browser's prices) | {$naive_wrong} / " . count( $attacks ) . ' |',
	'',
	'## Pickup slot overbooking (MySQL, concurrent requests)',
	'',
);
if ( is_array( $booking ) ) {
	$lines[] = "{$booking['requests']} orders sent at once for one slot with capacity {$booking['capacity']}, through the real REST API on WordPress {$booking['wp']} and MariaDB.";
	$lines[] = '';
	$lines[] = '| booking | orders accepted | over capacity |';
	$lines[] = '|---|---|---|';
	foreach ( $booking['modes'] as $mode => $r ) {
		$label   = 'atomic' === $mode ? 'this plugin (one atomic statement)' : 'naive (read the count, then write)';
		$over    = max( 0, $r['accepted'] - $booking['capacity'] );
		$lines[] = "| {$label} | {$r['accepted']} | **{$over}** |";
	}
} else {
	$lines[] = 'Not measured in this run: `bash tests/integration/run.sh` (Docker) produces it.';
}
$report = implode( "\n", $lines ) . "\n";
if ( ! is_dir( __DIR__ . '/reports' ) ) {
	mkdir( __DIR__ . '/reports', 0777, true );
}
file_put_contents( __DIR__ . '/reports/evaluation.md', $report );
echo $report; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

if ( in_array( '--gate', $argv, true ) ) {
	$fail = array();
	if ( $hours_right !== $n ) {
		$fail[] = 'hours wrong for: ' . implode( ', ', $wrong );
	}
	if ( $server_wrong ) {
		$fail[] = 'pricing wrong for: ' . implode( ', ', $server_wrong );
	}
	if ( $naive_right === $n || 0 === $naive_wrong ) {
		$fail[] = 'a naive baseline passed everything: the cases are not testing anything';
	}
	if ( is_array( $booking ) && $booking['modes']['atomic']['accepted'] > $booking['capacity'] ) {
		$fail[] = 'atomic booking overbooked';
	}
	if ( $fail ) {
		fwrite( STDERR, "GATE FAILED:\n- " . implode( "\n- ", $fail ) . "\n" );
		exit( 1 );
	}
	echo "Gate passed.\n";
}
