<?php
/**
 * Server render for the menu block.
 *
 * @package RestaurantMenu
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare(strict_types=1);

use RestaurantMenu\Menu;
use RestaurantMenu\Pricing;
use RestaurantMenu\Settings;

defined( 'ABSPATH' ) || exit;

$rmo_catalog  = Menu::catalog();
$rmo_settings = Settings::all();
$rmo_hours    = Settings::hours();
$rmo_diets    = array();
foreach ( $rmo_catalog as $rmo_section ) {
	foreach ( $rmo_section['items'] as $rmo_item ) {
		foreach ( $rmo_item['diets'] as $rmo_d ) {
			$rmo_diets[ $rmo_d ] = true;
		}
	}
}
ksort( $rmo_diets );
wp_interactivity_state( 'restaurant-menu', array( 'diet' => '' ) );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'rmo-menu' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-wp-interactive="restaurant-menu">
	<?php if ( ! empty( $attributes['showStatus'] ) && $rmo_hours ) : ?>
		<?php $rmo_open = $rmo_hours->is_open( new DateTimeImmutable( 'now' ) ); ?>
		<p class="rmo-status <?php echo $rmo_open ? 'is-open' : 'is-closed'; ?>"><?php echo esc_html( $rmo_hours->status( new DateTimeImmutable( 'now' ) ) ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showFilters'] ) && $rmo_diets ) : ?>
		<div class="rmo-filters" role="group" aria-label="<?php esc_attr_e( 'Filter by dietary need', 'restaurant-menu-orders' ); ?>">
			<?php foreach ( array_keys( $rmo_diets ) as $rmo_slug ) : ?>
				<button type="button" class="rmo-filter" data-wp-context='<?php echo wp_json_encode( array( 'slug' => $rmo_slug ), JSON_HEX_APOS ); ?>' data-wp-on--click="actions.toggle" data-wp-bind--aria-pressed="state.isActive"><?php echo esc_html( ucwords( str_replace( '-', ' ', (string) $rmo_slug ) ) ); ?></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( ! $rmo_catalog ) : ?>
		<p><?php esc_html_e( 'The menu is being updated. Please check back soon.', 'restaurant-menu-orders' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $rmo_catalog as $rmo_section ) : ?>
		<section class="rmo-section" aria-labelledby="rmo-<?php echo esc_attr( $rmo_section['slug'] ); ?>">
			<h2 id="rmo-<?php echo esc_attr( $rmo_section['slug'] ); ?>"><?php echo esc_html( $rmo_section['name'] ); ?></h2>
			<?php if ( $rmo_section['description'] ) : ?>
				<p class="rmo-section-note"><?php echo esc_html( $rmo_section['description'] ); ?></p>
			<?php endif; ?>
			<ul class="rmo-items">
				<?php foreach ( $rmo_section['items'] as $rmo_item ) : ?>
					<li class="rmo-item<?php echo $rmo_item['sold_out'] ? ' is-sold-out' : ''; ?>" data-wp-context='<?php echo wp_json_encode( array( 'diets' => array_values( $rmo_item['diets'] ) ), JSON_HEX_APOS ); ?>' data-wp-bind--hidden="state.isHidden">
						<div class="rmo-item-head">
							<span class="rmo-name"><?php echo esc_html( $rmo_item['name'] ); ?></span>
							<span class="rmo-price"><?php echo $rmo_item['sold_out'] ? esc_html__( 'Sold out', 'restaurant-menu-orders' ) : esc_html( Pricing::format( (int) $rmo_item['price'], (string) $rmo_settings['symbol'] ) ); ?></span>
						</div>
						<?php if ( $rmo_item['description'] ) : ?>
							<p class="rmo-desc"><?php echo esc_html( $rmo_item['description'] ); ?></p>
						<?php endif; ?>
						<?php if ( $rmo_item['diets'] || $rmo_item['allergens'] ) : ?>
							<p class="rmo-tags">
								<?php echo esc_html( implode( ' · ', array_map( static fn( $d ) => ucwords( str_replace( '-', ' ', (string) $d ) ), $rmo_item['diets'] ) ) ); ?>
								<?php if ( $rmo_item['allergens'] ) : ?>
									<span class="rmo-allergens"><?php echo esc_html( sprintf( /* translators: %s: allergens */ __( 'Contains: %s', 'restaurant-menu-orders' ), $rmo_item['allergens'] ) ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
</div>
