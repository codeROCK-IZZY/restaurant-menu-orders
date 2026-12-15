<?php
/**
 * Test-site only: allows the naive booking mode and lifts the rate limit so one machine can send many
 * orders. Never install this on a real site.
 *
 * @package RestaurantMenu
 */

define( 'RMO_EVALUATION', true );
add_filter( 'rmo_rate_limit', static fn() => 100000 );
