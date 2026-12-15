<?php
/**
 * Remove the plugin's tables and options. Menu items (posts) are kept: they are the restaurant's content.
 *
 * @package RestaurantMenu
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i, %i', $wpdb->prefix . 'rmo_orders', $wpdb->prefix . 'rmo_slots' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
delete_option( 'rmo_settings' );
delete_option( 'rmo_db_version' );
delete_option( 'rmo_booking_mode' );
foreach ( array( 'administrator', 'editor' ) as $rmo_role ) {
	get_role( $rmo_role )?->remove_cap( 'rmo_manage_orders' );
}
