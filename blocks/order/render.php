<?php
/**
 * Server render for the pickup order form. Prices shown here are for display only: the server prices
 * the order again from the catalog when it is placed.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

use RestaurantMenu\Menu;
use RestaurantMenu\Pricing;
use RestaurantMenu\Settings;

defined( 'ABSPATH' ) || exit;

$rmo_settings = Settings::all();
if ( ! $rmo_settings['ordering_enabled'] ) {
	echo '<p>' . esc_html__( 'Online ordering is not available right now. Please call us.', 'restaurant-menu-orders' ) . '</p>';
	return;
}
$rmo_config = array(
	'root'   => esc_url_raw( rest_url( 'restaurant-menu/v1/' ) ),
	'nonce'  => wp_create_nonce( 'wp_rest' ),
	'symbol' => (string) $rmo_settings['symbol'],
);
?>
<form <?php echo get_block_wrapper_attributes( array( 'class' => 'rmo-order' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-rmo='<?php echo wp_json_encode( $rmo_config, JSON_HEX_APOS ); ?>' novalidate>
	<?php foreach ( Menu::catalog() as $rmo_section ) : ?>
		<fieldset class="rmo-order-section">
			<legend><?php echo esc_html( $rmo_section['name'] ); ?></legend>
			<?php foreach ( $rmo_section['items'] as $rmo_item ) : ?>
				<?php
				if ( $rmo_item['sold_out'] || $rmo_item['price'] <= 0 ) {
					continue; }
				?>
				<label class="rmo-order-line">
					<span><?php echo esc_html( $rmo_item['name'] ); ?> <small><?php echo esc_html( Pricing::format( (int) $rmo_item['price'], (string) $rmo_settings['symbol'] ) ); ?></small></span>
					<input type="number" min="0" max="<?php echo esc_attr( (string) Pricing::MAX_QUANTITY ); ?>" value="0" inputmode="numeric" data-id="<?php echo esc_attr( (string) $rmo_item['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: item name */ __( 'Quantity of %s', 'restaurant-menu-orders' ), $rmo_item['name'] ) ); ?>">
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>
	<p class="rmo-total" aria-live="polite"></p>
	<label><?php esc_html_e( 'Pickup time', 'restaurant-menu-orders' ); ?> <select name="slot" required><option value=""><?php esc_html_e( 'Loading times...', 'restaurant-menu-orders' ); ?></option></select></label>
	<label><?php esc_html_e( 'Name', 'restaurant-menu-orders' ); ?> <input name="name" autocomplete="name" required maxlength="80"></label>
	<label><?php esc_html_e( 'Phone', 'restaurant-menu-orders' ); ?> <input name="phone" type="tel" autocomplete="tel" required></label>
	<label><?php esc_html_e( 'Email (optional)', 'restaurant-menu-orders' ); ?> <input name="email" type="email" autocomplete="email"></label>
	<label><?php esc_html_e( 'Notes for the kitchen (optional)', 'restaurant-menu-orders' ); ?> <textarea name="notes" maxlength="500" rows="2"></textarea></label>
	<p class="rmo-hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></p>
	<button type="submit" class="wp-element-button"><?php esc_html_e( 'Place pickup order', 'restaurant-menu-orders' ); ?></button>
	<p class="rmo-message" role="status"></p>
</form>
