<?php
/**
 * Menu items, sections and dietary tags.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

/**
 * The menu content model: a post type for items, a hierarchical taxonomy for sections and a flat one for
 * dietary tags. Prices are stored in cents.
 */
final class Menu {

	public const TYPE    = 'rmo_item';
	public const SECTION = 'rmo_section';
	public const DIET    = 'rmo_diet';

	/**
	 * Dietary tag slug => Schema.org RestrictedDiet.
	 */
	public const DIETS = array(
		'vegan'       => 'https://schema.org/VeganDiet',
		'vegetarian'  => 'https://schema.org/VegetarianDiet',
		'gluten-free' => 'https://schema.org/GlutenFreeDiet',
		'halal'       => 'https://schema.org/HalalDiet',
		'kosher'      => 'https://schema.org/KosherDiet',
		'low-salt'    => 'https://schema.org/LowSaltDiet',
		'low-lactose' => 'https://schema.org/LowLactoseDiet',
		'diabetic'    => 'https://schema.org/DiabeticDiet',
		'low-fat'     => 'https://schema.org/LowFatDiet',
		'low-calorie' => 'https://schema.org/LowCalorieDiet',
		'hindu'       => 'https://schema.org/HinduDiet',
	);

	/**
	 * Register the content model.
	 */
	public static function register(): void {
		register_post_type(
			self::TYPE,
			array(
				'labels'        => array(
					'name'          => __( 'Menu items', 'restaurant-menu-orders' ),
					'singular_name' => __( 'Menu item', 'restaurant-menu-orders' ),
					'add_new_item'  => __( 'Add menu item', 'restaurant-menu-orders' ),
					'edit_item'     => __( 'Edit menu item', 'restaurant-menu-orders' ),
				),
				'public'        => true,
				'has_archive'   => false,
				'show_in_rest'  => true,
				'menu_icon'     => 'dashicons-food',
				'supports'      => array( 'title', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields' ),
				'rewrite'       => array( 'slug' => 'menu-item' ),
				'menu_position' => 25,
			)
		);
		register_taxonomy(
			self::SECTION,
			self::TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Menu sections', 'restaurant-menu-orders' ),
					'singular_name' => __( 'Menu section', 'restaurant-menu-orders' ),
				),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
			)
		);
		register_taxonomy(
			self::DIET,
			self::TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Dietary tags', 'restaurant-menu-orders' ),
					'singular_name' => __( 'Dietary tag', 'restaurant-menu-orders' ),
				),
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
			)
		);
		$auth = static fn(): bool => current_user_can( 'edit_posts' );
		register_post_meta(
			self::TYPE,
			'rmo_price_cents',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => static fn( $v ): int => max( 0, (int) $v ),
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::TYPE,
			'rmo_sold_out',
			array(
				'type'          => 'boolean',
				'single'        => true,
				'default'       => false,
				'show_in_rest'  => true,
				'auth_callback' => $auth,
			)
		);
		register_post_meta(
			self::TYPE,
			'rmo_allergens',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => $auth,
			)
		);
	}

	/**
	 * One item for pricing, or null if it is not a published menu item.
	 *
	 * @param int $id Post id.
	 * @return array{name: string, price: int, available: bool}|null
	 */
	public static function lookup( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$price = (int) get_post_meta( $id, 'rmo_price_cents', true );
		return array(
			'name'      => get_the_title( $post ),
			'price'     => $price,
			'available' => $price > 0 && ! get_post_meta( $id, 'rmo_sold_out', true ),
		);
	}

	/**
	 * The published menu grouped by section, in section order then item order.
	 *
	 * @return list<array{id: int, name: string, slug: string, description: string, items: list<array<string, mixed>>}>
	 */
	public static function catalog(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage -- a whole menu on one page; bounded by the restaurant's item count.
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'  => true,
			)
		);
		update_object_term_cache( wp_list_pluck( $posts, 'ID' ), self::TYPE );
		$sections = array();
		$order    = array();
		foreach ( $posts as $p ) {
			$terms = get_the_terms( $p, self::SECTION );
			$term  = is_array( $terms ) && $terms ? $terms[0] : null;
			$key   = $term ? $term->term_id : 0;
			if ( ! isset( $sections[ $key ] ) ) {
				$sections[ $key ] = array(
					'id'          => $key,
					'name'        => $term ? $term->name : __( 'Menu', 'restaurant-menu-orders' ),
					'slug'        => $term ? $term->slug : 'menu',
					'description' => $term ? $term->description : '',
					'items'       => array(),
				);
				$order[ $key ]    = $term ? (int) get_term_meta( $term->term_id, 'order', true ) * 100000 + $term->term_id : PHP_INT_MAX;
			}
			$diets                       = get_the_terms( $p, self::DIET );
			$sections[ $key ]['items'][] = array(
				'id'          => $p->ID,
				'name'        => get_the_title( $p ),
				'description' => wp_strip_all_tags( get_the_excerpt( $p ) ),
				'price'       => (int) get_post_meta( $p->ID, 'rmo_price_cents', true ),
				'sold_out'    => (bool) get_post_meta( $p->ID, 'rmo_sold_out', true ),
				'allergens'   => (string) get_post_meta( $p->ID, 'rmo_allergens', true ),
				'diets'       => is_array( $diets ) ? wp_list_pluck( $diets, 'slug' ) : array(),
				'image'       => get_the_post_thumbnail_url( $p, 'medium' ) ? get_the_post_thumbnail_url( $p, 'medium' ) : '',
			);
		}
		uksort( $sections, static fn( $a, $b ): int => $order[ $a ] <=> $order[ $b ] );
		return array_values( $sections );
	}
}
