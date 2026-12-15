<?php
/**
 * Structured data.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use RestaurantMenu\Admin;
use RestaurantMenu\Hours;
use RestaurantMenu\Schema;

final class SchemaTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @return array<string, mixed>
	 */
	private function graph(): array {
		$catalog = array(
			array(
				'id'          => 1,
				'name'        => 'Pizza',
				'slug'        => 'pizza',
				'description' => '',
				'items'       => array(
					array( 'id' => 10, 'name' => 'Margherita', 'description' => 'Tomato, basil', 'price' => 1250, 'sold_out' => false, 'diets' => array( 'vegetarian' ), 'image' => '' ),
					array( 'id' => 11, 'name' => 'Marinara', 'description' => '', 'price' => 1100, 'sold_out' => true, 'diets' => array( 'vegan', 'vegetarian' ), 'image' => '' ),
					array( 'id' => 12, 'name' => 'Draft', 'description' => '', 'price' => 0, 'sold_out' => false, 'diets' => array(), 'image' => '' ),
				),
			),
		);
		$settings = array( 'name' => 'Trattoria', 'currency' => 'USD', 'cuisine' => 'Italian', 'phone' => '+1 555 0100', 'street' => '1 Main St', 'city' => 'Houston', 'region' => 'TX', 'postal_code' => '77002', 'country' => 'US' );
		return Schema::build( $settings, $catalog, Hours::parse( 'mon: 11:00-22:00', 'America/Chicago' ), 'https://example.test/' );
	}

	public function test_menu_items_have_offers_and_diets(): void {
		$items = $this->graph()['hasMenu']['hasMenuSection'][0]['hasMenuItem'];
		$this->assertCount( 2, $items, 'items without a price are left out' );
		$this->assertSame( array( '@type' => 'Offer', 'price' => '12.50', 'priceCurrency' => 'USD', 'availability' => 'https://schema.org/InStock' ), $items[0]['offers'] );
		$this->assertSame( 'https://schema.org/VegetarianDiet', $items[0]['suitableForDiet'] );
		$this->assertSame( 'https://schema.org/SoldOut', $items[1]['offers']['availability'] );
		$this->assertSame( array( 'https://schema.org/VeganDiet', 'https://schema.org/VegetarianDiet' ), $items[1]['suitableForDiet'] );
	}

	public function test_restaurant_fields(): void {
		$g = $this->graph();
		$this->assertSame( 'Restaurant', $g['@type'] );
		$this->assertSame( 'Houston', $g['address']['addressLocality'] );
		$this->assertSame( 'Italian', $g['servesCuisine'] );
		$this->assertNotEmpty( $g['openingHoursSpecification'] );
	}

	public function test_script_tag_cannot_be_broken_out_of(): void {
		$html = Schema::script( array( 'name' => '</script><script>alert(1)</script>' ) );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
	}

	public function test_price_entry_parsing(): void {
		$this->assertSame( 1250, Admin::to_cents( '12.5' ) );
		$this->assertSame( 900, Admin::to_cents( '$9' ) );
		$this->assertSame( 1999, Admin::to_cents( '19.99' ) );
		$this->assertSame( 0, Admin::to_cents( '1.2.3' ) );
		$this->assertSame( 5, Admin::to_cents( '.05' ) );
	}
}
