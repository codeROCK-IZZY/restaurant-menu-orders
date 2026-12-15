<?php
/**
 * Admin screens.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Settings, today's orders, and the price box on menu items.
 */
final class Admin {

	public const CAP = 'rmo_manage_orders';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menus' ) );
		add_action( 'admin_init', array( self::class, 'settings' ) );
		add_action( 'admin_post_rmo_status', array( self::class, 'update_status' ) );
		add_action( 'add_meta_boxes_' . Menu::TYPE, array( self::class, 'meta_box' ) );
		add_action( 'save_post_' . Menu::TYPE, array( self::class, 'save_meta' ) );
		add_action( Menu::SECTION . '_add_form_fields', array( self::class, 'section_order_field' ) );
		add_action( Menu::SECTION . '_edit_form_fields', array( self::class, 'section_order_field' ) );
		add_action( 'created_' . Menu::SECTION, array( self::class, 'save_section_order' ) );
		add_action( 'edited_' . Menu::SECTION, array( self::class, 'save_section_order' ) );
	}

	/**
	 * Menu pages.
	 */
	public static function menus(): void {
		add_submenu_page( 'edit.php?post_type=' . Menu::TYPE, __( 'Pickup orders', 'restaurant-menu-orders' ), __( 'Pickup orders', 'restaurant-menu-orders' ), self::CAP, 'rmo-orders', array( self::class, 'orders_page' ) );
		add_submenu_page( 'edit.php?post_type=' . Menu::TYPE, __( 'Restaurant settings', 'restaurant-menu-orders' ), __( 'Settings', 'restaurant-menu-orders' ), 'manage_options', 'rmo-settings', array( self::class, 'settings_page' ) );
	}

	/**
	 * Register the option.
	 */
	public static function settings(): void {
		register_setting(
			'rmo',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Settings page.
	 */
	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = Settings::all();
		$o    = Settings::OPTION;
		$text = static function ( string $key, string $label ) use ( $s, $o ): void {
			printf(
				'<tr><th scope="row"><label for="rmo-%1$s">%2$s</label></th><td><input class="regular-text" id="rmo-%1$s" name="%3$s[%1$s]" value="%4$s"></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $o ),
				esc_attr( (string) $s[ $key ] )
			);
		};
		echo '<div class="wrap"><h1>' . esc_html__( 'Restaurant settings', 'restaurant-menu-orders' ) . '</h1>';
		settings_errors( Settings::OPTION );
		echo '<form method="post" action="options.php">';
		settings_fields( 'rmo' );
		echo '<h2>' . esc_html__( 'Restaurant', 'restaurant-menu-orders' ) . '</h2><table class="form-table">';
		$text( 'name', __( 'Name', 'restaurant-menu-orders' ) );
		$text( 'phone', __( 'Phone', 'restaurant-menu-orders' ) );
		$text( 'street', __( 'Street address', 'restaurant-menu-orders' ) );
		$text( 'city', __( 'City', 'restaurant-menu-orders' ) );
		$text( 'region', __( 'State or region', 'restaurant-menu-orders' ) );
		$text( 'postal_code', __( 'Postal code', 'restaurant-menu-orders' ) );
		$text( 'cuisine', __( 'Cuisine', 'restaurant-menu-orders' ) );
		echo '</table><h2>' . esc_html__( 'Opening hours', 'restaurant-menu-orders' ) . '</h2><table class="form-table">';
		printf(
			'<tr><th scope="row"><label for="rmo-timezone">%s</label></th><td><select id="rmo-timezone" name="%s[timezone]">%s</select></td></tr>',
			esc_html__( 'Timezone', 'restaurant-menu-orders' ),
			esc_attr( $o ),
			wp_timezone_choice( (string) $s['timezone'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated options.
		);
		printf(
			'<tr><th scope="row"><label for="rmo-hours">%s</label></th><td><textarea id="rmo-hours" class="large-text code" rows="8" name="%s[hours]">%s</textarea><p class="description">%s</p></td></tr>',
			esc_html__( 'Weekly hours', 'restaurant-menu-orders' ),
			esc_attr( $o ),
			esc_textarea( (string) $s['hours'] ),
			esc_html__( 'One line per day, for example "fri: 11:00-14:00, 17:00-02:00" or "mon: closed". A range that ends after midnight belongs to the day it opens.', 'restaurant-menu-orders' )
		);
		printf(
			'<tr><th scope="row"><label for="rmo-exceptions">%s</label></th><td><textarea id="rmo-exceptions" class="large-text code" rows="4" name="%s[exceptions]">%s</textarea><p class="description">%s</p></td></tr>',
			esc_html__( 'Holidays and special hours', 'restaurant-menu-orders' ),
			esc_attr( $o ),
			esc_textarea( (string) $s['exceptions'] ),
			esc_html__( 'For example "2026-12-25: closed" or "2026-12-31: 17:00-01:00".', 'restaurant-menu-orders' )
		);
		echo '</table><h2>' . esc_html__( 'Pickup ordering', 'restaurant-menu-orders' ) . '</h2><table class="form-table">';
		printf(
			'<tr><th scope="row">%s</th><td><label><input type="checkbox" name="%s[ordering_enabled]" value="1" %s> %s</label></td></tr>',
			esc_html__( 'Online ordering', 'restaurant-menu-orders' ),
			esc_attr( $o ),
			checked( (bool) $s['ordering_enabled'], true, false ),
			esc_html__( 'Accept pickup orders', 'restaurant-menu-orders' )
		);
		$text( 'capacity', __( 'Orders per pickup slot', 'restaurant-menu-orders' ) );
		$text( 'slot_minutes', __( 'Slot length (minutes)', 'restaurant-menu-orders' ) );
		$text( 'lead_minutes', __( 'Preparation time before the first slot (minutes)', 'restaurant-menu-orders' ) );
		printf(
			'<tr><th scope="row"><label for="rmo-tax">%s</label></th><td><input id="rmo-tax" name="%s[tax_rate]" value="%s" inputmode="decimal"> %%</td></tr>',
			esc_html__( 'Sales tax', 'restaurant-menu-orders' ),
			esc_attr( $o ),
			esc_attr( (string) round( (float) $s['tax_rate'] * 100, 4 ) )
		);
		$text( 'currency', __( 'Currency code', 'restaurant-menu-orders' ) );
		$text( 'symbol', __( 'Currency symbol', 'restaurant-menu-orders' ) );
		$text( 'notify_email', __( 'Send new orders to', 'restaurant-menu-orders' ) );
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Today's orders, grouped by pickup time.
	 */
	public static function orders_page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s      = Settings::all();
		$tz     = Settings::hours()?->timezone() ?? new DateTimeZone( 'UTC' );
		$today  = new DateTimeImmutable( 'now', $tz );
		$orders = Orders::for_day( $today );
		echo '<div class="wrap"><h1>' . esc_html__( 'Pickup orders today', 'restaurant-menu-orders' ) . '</h1>';
		if ( ! $orders ) {
			echo '<p>' . esc_html__( 'No pickup orders for today yet.', 'restaurant-menu-orders' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Pickup', 'restaurant-menu-orders' ) . '</th><th>' . esc_html__( 'Code', 'restaurant-menu-orders' ) . '</th><th>' . esc_html__( 'Customer', 'restaurant-menu-orders' ) . '</th><th>' . esc_html__( 'Items', 'restaurant-menu-orders' ) . '</th><th>' . esc_html__( 'Total', 'restaurant-menu-orders' ) . '</th><th>' . esc_html__( 'Status', 'restaurant-menu-orders' ) . '</th></tr></thead><tbody>';
		foreach ( $orders as $order ) {
			$lines = json_decode( $order['lines_json'], true );
			$items = is_array( $lines ) ? implode( ', ', array_map( static fn( $l ) => $l['qty'] . ' x ' . $l['name'], $lines ) ) : '';
			echo '<tr><td>' . esc_html( ( new DateTimeImmutable( $order['slot_start'], new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'g:i A' ) ) . '</td>';
			echo '<td><strong>' . esc_html( $order['code'] ) . '</strong></td>';
			echo '<td>' . esc_html( $order['customer_name'] . ', ' . $order['phone'] ) . ( '' !== $order['notes'] ? '<br><em>' . esc_html( $order['notes'] ) . '</em>' : '' ) . '</td>';
			echo '<td>' . esc_html( $items ) . '</td><td>' . esc_html( Pricing::format( (int) $order['total'], (string) $s['symbol'] ) ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'rmo_status_' . $order['id'] );
			echo '<input type="hidden" name="action" value="rmo_status"><input type="hidden" name="id" value="' . esc_attr( $order['id'] ) . '">';
			echo '<select name="status" aria-label="' . esc_attr__( 'Order status', 'restaurant-menu-orders' ) . '">';
			foreach ( Orders::STATUSES as $st ) {
				echo '<option value="' . esc_attr( $st ) . '"' . selected( $order['status'], $st, false ) . '>' . esc_html( ucfirst( str_replace( '_', ' ', $st ) ) ) . '</option>';
			}
			echo '</select> <button class="button">' . esc_html__( 'Update', 'restaurant-menu-orders' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Handle the status form.
	 */
	public static function update_status(): void {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'rmo_status_' . $id ); // Dies on a bad nonce.
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'restaurant-menu-orders' ), 403 );
		}
		Orders::set_status( $id, isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '' );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Menu::TYPE . '&page=rmo-orders' ) );
		exit;
	}

	/**
	 * "Position" field on menu sections, so the restaurant controls the section order.
	 *
	 * @param \WP_Term|string $term Term being edited, or the taxonomy name on the add screen.
	 */
	public static function section_order_field( $term ): void {
		$value = $term instanceof \WP_Term ? (int) get_term_meta( $term->term_id, 'order', true ) : 0;
		wp_nonce_field( 'rmo_section_order', 'rmo_section_nonce' );
		printf(
			'<div class="form-field"><label for="rmo-order">%s</label><input id="rmo-order" name="rmo_order" type="number" min="0" value="%d"><p>%s</p></div>',
			esc_html__( 'Position', 'restaurant-menu-orders' ),
			absint( $value ),
			esc_html__( 'Lower numbers appear first on the menu.', 'restaurant-menu-orders' )
		);
	}

	/**
	 * Save the section position.
	 *
	 * @param int $term_id Term id.
	 */
	public static function save_section_order( int $term_id ): void {
		if ( ! isset( $_POST['rmo_section_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rmo_section_nonce'] ) ), 'rmo_section_order' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		update_term_meta( $term_id, 'order', isset( $_POST['rmo_order'] ) ? absint( $_POST['rmo_order'] ) : 0 );
	}

	/**
	 * Price, sold-out and allergen box on the item screen.
	 */
	public static function meta_box(): void {
		add_meta_box(
			'rmo-item',
			__( 'Price and availability', 'restaurant-menu-orders' ),
			static function ( \WP_Post $post ): void {
				wp_nonce_field( 'rmo_item', 'rmo_item_nonce' );
				$price = (int) get_post_meta( $post->ID, 'rmo_price_cents', true );
				printf(
					'<p><label>%s<br><input name="rmo_price" inputmode="decimal" value="%s"></label></p><p><label><input type="checkbox" name="rmo_sold_out" value="1" %s> %s</label></p><p><label>%s<br><input class="widefat" name="rmo_allergens" value="%s"></label></p>',
					esc_html__( 'Price', 'restaurant-menu-orders' ),
					esc_attr( $price ? number_format( $price / 100, 2, '.', '' ) : '' ),
					checked( (bool) get_post_meta( $post->ID, 'rmo_sold_out', true ), true, false ),
					esc_html__( 'Sold out', 'restaurant-menu-orders' ),
					esc_html__( 'Allergens', 'restaurant-menu-orders' ),
					esc_attr( (string) get_post_meta( $post->ID, 'rmo_allergens', true ) )
				);
			},
			Menu::TYPE,
			'side'
		);
	}

	/**
	 * Save the box. Prices are entered in currency units and stored in cents.
	 *
	 * @param int $post_id Post id.
	 */
	public static function save_meta( int $post_id ): void {
		if ( ! isset( $_POST['rmo_item_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rmo_item_nonce'] ) ), 'rmo_item' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['rmo_price'] ) ? sanitize_text_field( wp_unslash( $_POST['rmo_price'] ) ) : '';
		update_post_meta( $post_id, 'rmo_price_cents', self::to_cents( $raw ) );
		update_post_meta( $post_id, 'rmo_sold_out', ! empty( $_POST['rmo_sold_out'] ) );
		update_post_meta( $post_id, 'rmo_allergens', isset( $_POST['rmo_allergens'] ) ? sanitize_text_field( wp_unslash( $_POST['rmo_allergens'] ) ) : '' );
	}

	/**
	 * "12.5" => 1250, "$9" => 900. String arithmetic, so no floating-point rounding.
	 *
	 * @param string $raw Input.
	 */
	public static function to_cents( string $raw ): int {
		$clean = preg_replace( '/[^0-9.]/', '', $raw ) ?? '';
		if ( ! preg_match( '/^(\d{0,7})(?:\.(\d{0,2}))?$/', $clean, $m ) ) {
			return 0;
		}
		return (int) ( '' === $m[1] ? 0 : $m[1] ) * 100 + (int) str_pad( $m[2] ?? '', 2, '0' );
	}
}
