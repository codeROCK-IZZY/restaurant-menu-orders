<?php
/**
 * Settings with defaults, and the objects built from them.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

/**
 * Reads the plugin option and builds the domain objects.
 */
final class Settings {

	public const OPTION = 'rmo_settings';

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'name'             => get_bloginfo( 'name' ),
			'phone'            => '',
			'street'           => '',
			'city'             => '',
			'region'           => '',
			'postal_code'      => '',
			'country'          => 'US',
			'cuisine'          => '',
			'timezone'         => wp_timezone_string(),
			'hours'            => "mon: 11:00-22:00\ntue: 11:00-22:00\nwed: 11:00-22:00\nthu: 11:00-22:00\nfri: 11:00-23:00\nsat: 11:00-23:00\nsun: 12:00-21:00",
			'exceptions'       => '',
			'currency'         => 'USD',
			'symbol'           => '$',
			'tax_rate'         => 0.0,
			'ordering_enabled' => true,
			'slot_minutes'     => 15,
			'lead_minutes'     => 20,
			'capacity'         => 5,
			'notify_email'     => get_option( 'admin_email' ),
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Opening hours, or null if the saved text cannot be read.
	 */
	public static function hours(): ?Hours {
		$s  = self::all();
		$tz = (string) $s['timezone'];
		if ( '' === $tz || str_starts_with( $tz, '+' ) || str_starts_with( $tz, '-' ) ) {
			$tz = 'UTC';
		}
		try {
			return Hours::parse( (string) $s['hours'], $tz, (string) $s['exceptions'] );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Pickup slots, or null without valid hours.
	 */
	public static function slots(): ?Slots {
		$hours = self::hours();
		if ( ! $hours ) {
			return null;
		}
		$s = self::all();
		return new Slots( $hours, (int) $s['slot_minutes'], (int) $s['lead_minutes'], (int) $s['capacity'] );
	}

	/**
	 * Pricing against the published menu.
	 */
	public static function pricing(): Pricing {
		return new Pricing( array( Menu::class, 'lookup' ), (float) self::all()['tax_rate'] );
	}

	/**
	 * Sanitize the settings form.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$in  = is_array( $input ) ? $input : array();
		$out = self::all();
		foreach ( array( 'name', 'phone', 'street', 'city', 'region', 'postal_code', 'country', 'cuisine', 'currency', 'symbol' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( wp_unslash( (string) $in[ $k ] ) );
			}
		}
		foreach ( array( 'hours', 'exceptions' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = sanitize_textarea_field( wp_unslash( (string) $in[ $k ] ) );
			}
		}
		if ( isset( $in['timezone'] ) && in_array( $in['timezone'], timezone_identifiers_list(), true ) ) {
			$out['timezone'] = $in['timezone'];
		}
		$out['tax_rate']         = isset( $in['tax_rate'] ) ? max( 0.0, min( 0.5, (float) $in['tax_rate'] / 100 ) ) : $out['tax_rate'];
		$out['ordering_enabled'] = ! empty( $in['ordering_enabled'] );
		foreach ( array(
			'slot_minutes' => array( 5, 120 ),
			'lead_minutes' => array( 0, 240 ),
			'capacity'     => array( 1, 100 ),
		) as $k => $range ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = max( $range[0], min( $range[1], (int) $in[ $k ] ) );
			}
		}
		if ( isset( $in['notify_email'] ) && is_email( $in['notify_email'] ) ) {
			$out['notify_email'] = sanitize_email( $in['notify_email'] );
		}
		try {
			Hours::parse( (string) $out['hours'], '' === (string) $out['timezone'] ? 'UTC' : (string) $out['timezone'], (string) $out['exceptions'] );
		} catch ( \Exception $e ) {
			add_settings_error( self::OPTION, 'rmo_hours', esc_html( $e->getMessage() ) );
			$out['hours']      = self::all()['hours'];
			$out['exceptions'] = self::all()['exceptions'];
		}
		return $out;
	}
}
