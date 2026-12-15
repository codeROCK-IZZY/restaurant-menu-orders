<?php
/**
 * REST API.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

use DateTimeImmutable;
use DateTimeZone;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Public endpoints for the menu, pickup slots, quotes and orders.
 *
 *   GET  /restaurant-menu/v1/menu
 *   GET  /restaurant-menu/v1/slots
 *   POST /restaurant-menu/v1/quote    {items: [{id, qty}]}
 *   POST /restaurant-menu/v1/orders   {items, slot, name, phone, email?, notes?, website (honeypot)}
 */
final class Rest {

	public const NS             = 'restaurant-menu/v1';
	private const RATE_LIMIT    = 5;
	private const RATE_WINDOW_S = 600;

	/**
	 * Register routes.
	 */
	public static function register(): void {
		register_rest_route(
			self::NS,
			'/menu',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static fn() => new WP_REST_Response( Menu::catalog() ),
			)
		);
		register_rest_route(
			self::NS,
			'/slots',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'slots' ),
			)
		);
		register_rest_route(
			self::NS,
			'/quote',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static fn( WP_REST_Request $r ) => new WP_REST_Response( Settings::pricing()->quote( $r->get_param( 'items' ) ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'create_order' ),
			)
		);
	}

	/**
	 * Available pickup slots with remaining places.
	 */
	public static function slots(): WP_REST_Response {
		global $wpdb;
		$slots = Settings::slots();
		if ( ! $slots || ! Settings::all()['ordering_enabled'] ) {
			return new WP_REST_Response( array() );
		}
		$booker = new SlotBooker( $wpdb, $slots->capacity() );
		$tz     = Settings::hours()?->timezone() ?? new DateTimeZone( 'UTC' );
		$out    = array();
		foreach ( $slots->available( new DateTimeImmutable( 'now' ), 24 ) as $s ) {
			$left = $slots->capacity() - $booker->booked( $s );
			if ( $left > 0 ) {
				$out[] = array(
					'start' => $s->format( DATE_ATOM ),
					'label' => $s->setTimezone( $tz )->format( 'D g:i A' ),
					'left'  => $left,
				);
			}
		}
		return new WP_REST_Response( $out );
	}

	/**
	 * Place a pickup order.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_order( WP_REST_Request $r ) {
		global $wpdb;
		$settings = Settings::all();
		if ( ! $settings['ordering_enabled'] ) {
			return new WP_Error( 'rmo_closed', __( 'Online ordering is turned off.', 'restaurant-menu-orders' ), array( 'status' => 403 ) );
		}
		// Anonymous REST requests are not nonce-checked by WordPress, so check explicitly (CSRF).
		if ( ! wp_verify_nonce( (string) $r->get_header( 'x_wp_nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'rmo_nonce', __( 'Please reload the page and try again.', 'restaurant-menu-orders' ), array( 'status' => 403 ) );
		}
		if ( '' !== trim( (string) $r->get_param( 'website' ) ) ) {
			// Honeypot filled in: pretend success, store nothing.
			return new WP_REST_Response( array( 'code' => 'THANKS' ), 201 );
		}
		if ( ! self::within_rate_limit() ) {
			return new WP_Error( 'rmo_rate', __( 'Too many orders from this connection. Please call us.', 'restaurant-menu-orders' ), array( 'status' => 429 ) );
		}

		$name  = sanitize_text_field( (string) $r->get_param( 'name' ) );
		$phone = preg_replace( '/[^0-9+]/', '', (string) $r->get_param( 'phone' ) ) ?? '';
		$email = sanitize_email( (string) $r->get_param( 'email' ) );
		$notes = sanitize_textarea_field( (string) $r->get_param( 'notes' ) );
		$errs  = array();
		if ( '' === $name || mb_strlen( $name ) > 80 ) {
			$errs[] = __( 'Please enter your name.', 'restaurant-menu-orders' );
		}
		if ( strlen( $phone ) < 7 || strlen( $phone ) > 20 ) {
			$errs[] = __( 'Please enter a phone number we can call.', 'restaurant-menu-orders' );
		}
		if ( '' !== (string) $r->get_param( 'email' ) && ! is_email( $email ) ) {
			$errs[] = __( 'That email address does not look right.', 'restaurant-menu-orders' );
		}
		if ( mb_strlen( $notes ) > 500 ) {
			$errs[] = __( 'Notes can be at most 500 characters.', 'restaurant-menu-orders' );
		}
		$quote = Settings::pricing()->quote( $r->get_param( 'items' ) );
		if ( ! $quote['ok'] ) {
			$errs = array_merge( $errs, $quote['errors'] );
		}
		$slots = Settings::slots();
		try {
			$slot = new DateTimeImmutable( (string) $r->get_param( 'slot' ) );
		} catch ( \Exception $e ) {
			$slot = null;
		}
		if ( ! $slots || ! $slot || ! $slots->is_offered( $slot, new DateTimeImmutable( 'now' ) ) ) {
			$errs[] = __( 'Please choose one of the pickup times shown.', 'restaurant-menu-orders' );
		}
		if ( $errs || null === $slots || null === $slot ) {
			return new WP_Error( 'rmo_invalid', implode( ' ', $errs ), array( 'status' => 422 ) );
		}

		$mode   = defined( 'RMO_EVALUATION' ) ? (string) get_option( 'rmo_booking_mode', 'atomic' ) : 'atomic';
		$booker = new SlotBooker( $wpdb, $slots->capacity(), $mode );
		if ( ! $booker->book( $slot ) ) {
			return new WP_Error( 'rmo_full', __( 'That pickup time just filled up. Please choose another.', 'restaurant-menu-orders' ), array( 'status' => 409 ) );
		}
		$code = Orders::create(
			array(
				'slot'  => $slot,
				'name'  => $name,
				'phone' => $phone,
				'email' => $email,
				'notes' => $notes,
				'quote' => $quote,
			)
		);
		if ( null === $code ) {
			$booker->release( $slot );
			return new WP_Error( 'rmo_save', __( 'We could not save your order. Please call us.', 'restaurant-menu-orders' ), array( 'status' => 500 ) );
		}
		self::notify( $code, $slot, $name, $phone, $quote, $notes, $settings );
		return new WP_REST_Response(
			array(
				'code'   => $code,
				'total'  => $quote['total'],
				'pickup' => $slot->setTimezone( Settings::hours()?->timezone() ?? new DateTimeZone( 'UTC' ) )->format( 'D g:i A' ),
			),
			201
		);
	}

	/**
	 * Per-IP rate limit, stored as a transient keyed by a hash of the address.
	 */
	private static function within_rate_limit(): bool {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'rmo_rl_' . substr( hash( 'sha256', $ip . wp_salt( 'nonce' ) ), 0, 20 );
		$count = (int) get_transient( $key );
		if ( $count >= (int) apply_filters( 'rmo_rate_limit', self::RATE_LIMIT ) ) {
			return false;
		}
		set_transient( $key, $count + 1, self::RATE_WINDOW_S );
		return true;
	}

	/**
	 * Email the kitchen.
	 *
	 * @param string               $code     Order code.
	 * @param DateTimeImmutable    $slot     Pickup.
	 * @param string               $name     Customer.
	 * @param string               $phone    Phone.
	 * @param array<string, mixed> $quote    Priced order.
	 * @param string               $notes    Notes.
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function notify( string $code, DateTimeImmutable $slot, string $name, string $phone, array $quote, string $notes, array $settings ): void {
		$tz    = Settings::hours()?->timezone() ?? new DateTimeZone( 'UTC' );
		$lines = array_map(
			static fn( $l ) => sprintf( '%d x %s  %s', $l['qty'], $l['name'], Pricing::format( $l['total'], (string) $settings['symbol'] ) ),
			$quote['lines']
		);
		$body  = sprintf(
			"Order %s for pickup %s\n\n%s\n\nTotal %s\n\nCustomer: %s, %s\nNotes: %s\n",
			$code,
			$slot->setTimezone( $tz )->format( 'l g:i A' ),
			implode( "\n", $lines ),
			Pricing::format( (int) $quote['total'], (string) $settings['symbol'] ),
			$name,
			$phone,
			'' === $notes ? '-' : $notes
		);
		wp_mail( (string) $settings['notify_email'], "New pickup order $code", $body );
	}
}
