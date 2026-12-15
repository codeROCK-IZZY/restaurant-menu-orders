<?php
/**
 * Plugin Name:       Restaurant Menu & Pickup Orders
 * Description:       Menus with Schema.org markup, timezone-correct opening hours, and pickup ordering with server-side pricing and slot capacity that cannot be overbooked.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Israel Rocklyn
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       restaurant-menu-orders
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';
const FILE    = __FILE__;

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( str_starts_with( $class_name, __NAMESPACE__ . '\\' ) ) {
			$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( __NAMESPACE__ ) + 1 ) ) . '.php';
			if ( is_readable( $path ) ) {
				require $path;
			}
		}
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		Orders::install();
		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			get_role( $role_name )?->add_cap( Admin::CAP );
		}
		Menu::register();
		flush_rewrite_rules();
	}
);

add_action(
	'init',
	static function (): void {
		Menu::register();
		register_block_type( __DIR__ . '/blocks/menu' );
		register_block_type( __DIR__ . '/blocks/order' );
		if ( get_option( 'rmo_db_version' ) !== '1' ) {
			Orders::install();
		}
	}
);
add_action( 'rest_api_init', array( Rest::class, 'register' ) );
add_action(
	'wp_head',
	static function (): void {
		if ( is_front_page() || ( is_singular() && has_block( 'restaurant-menu/menu' ) ) ) {
			echo Schema::script( Schema::build( Settings::all(), Menu::catalog(), Settings::hours(), home_url( '/' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with HEX flags.
		}
	}
);
if ( is_admin() ) {
	Admin::register();
}
