<?php
/**
 * Schema.org structured data.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

/**
 * Builds Restaurant + Menu JSON-LD so search engines can show the menu, prices, dietary options and
 * opening hours. Pure function of its inputs, so it is unit-tested without WordPress.
 */
final class Schema {

	/**
	 * Build the JSON-LD graph.
	 *
	 * @param array<string, mixed>                                                                                     $settings Settings.
	 * @param list<array{id: int, name: string, slug: string, description: string, items: list<array<string, mixed>>}> $catalog  Menu.
	 * @param Hours|null                                                                                               $hours    Opening hours.
	 * @param string                                                                                                   $url      Site URL.
	 * @return array<string, mixed>
	 */
	public static function build( array $settings, array $catalog, ?Hours $hours, string $url ): array {
		$sections = array();
		foreach ( $catalog as $section ) {
			$items = array();
			foreach ( $section['items'] as $item ) {
				if ( empty( $item['price'] ) ) {
					continue;
				}
				$entry = array(
					'@type'  => 'MenuItem',
					'name'   => (string) $item['name'],
					'offers' => array(
						'@type'         => 'Offer',
						'price'         => number_format( (int) $item['price'] / 100, 2, '.', '' ),
						'priceCurrency' => (string) $settings['currency'],
						'availability'  => empty( $item['sold_out'] ) ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
					),
				);
				if ( ! empty( $item['description'] ) ) {
					$entry['description'] = (string) $item['description'];
				}
				if ( ! empty( $item['image'] ) ) {
					$entry['image'] = (string) $item['image'];
				}
				$diets = array_values(
					array_filter(
						array_map( static fn( $d ) => Menu::DIETS[ $d ] ?? null, (array) ( $item['diets'] ?? array() ) )
					)
				);
				if ( $diets ) {
					$entry['suitableForDiet'] = 1 === count( $diets ) ? $diets[0] : $diets;
				}
				$items[] = $entry;
			}
			if ( $items ) {
				$sections[] = array(
					'@type'       => 'MenuSection',
					'name'        => $section['name'],
					'hasMenuItem' => $items,
				);
			}
		}
		$restaurant = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Restaurant',
			'@id'      => rtrim( $url, '/' ) . '/#restaurant',
			'name'     => (string) $settings['name'],
			'url'      => $url,
			'hasMenu'  => array(
				'@type'          => 'Menu',
				'hasMenuSection' => $sections,
			),
		);
		if ( ! empty( $settings['cuisine'] ) ) {
			$restaurant['servesCuisine'] = (string) $settings['cuisine'];
		}
		if ( ! empty( $settings['phone'] ) ) {
			$restaurant['telephone'] = (string) $settings['phone'];
		}
		if ( ! empty( $settings['street'] ) ) {
			$restaurant['address'] = array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => (string) $settings['street'],
				'addressLocality' => (string) $settings['city'],
				'addressRegion'   => (string) $settings['region'],
				'postalCode'      => (string) $settings['postal_code'],
				'addressCountry'  => (string) $settings['country'],
			);
		}
		if ( $hours ) {
			$restaurant['openingHoursSpecification'] = $hours->schema();
		}
		return $restaurant;
	}

	/**
	 * The script tag. JSON flags keep "</script>" and similar sequences from breaking out of the tag.
	 *
	 * @param array<string, mixed> $graph JSON-LD.
	 */
	public static function script( array $graph ): string {
		$json = wp_json_encode( $graph, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES );
		return '<script type="application/ld+json">' . $json . '</script>' . "\n";
	}
}
