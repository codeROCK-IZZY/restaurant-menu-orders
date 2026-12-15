<?php
/**
 * Server-side pricing.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu\Tests;

use PHPUnit\Framework\TestCase;
use RestaurantMenu\Pricing;

final class PricingTest extends TestCase {

	private function pricing(): Pricing {
		$items = array(
			10 => array( 'name' => 'Margherita', 'price' => 1250, 'available' => true ),
			11 => array( 'name' => 'Tiramisu', 'price' => 799, 'available' => true ),
			12 => array( 'name' => 'Truffle pasta', 'price' => 2400, 'available' => false ),
		);
		return new Pricing( static fn( int $id ) => $items[ $id ] ?? null, 0.08875 );
	}

	public function test_prices_from_the_catalog_and_ignores_client_prices(): void {
		$q = $this->pricing()->quote(
			array(
				array( 'id' => 10, 'qty' => 2, 'price' => 1, 'total' => 1 ),
				array( 'id' => '11', 'qty' => '1', 'name' => 'Free stuff' ),
			)
		);
		$this->assertTrue( $q['ok'] );
		$this->assertSame( 3299, $q['subtotal'] );
		$this->assertSame( 293, $q['tax'] ); // 3299 * 0.08875 = 292.78 -> 293
		$this->assertSame( 3592, $q['total'] );
		$this->assertSame( 'Tiramisu', $q['lines'][1]['name'] );
	}

	public function test_merges_duplicate_lines_before_the_quantity_limit(): void {
		$q = $this->pricing()->quote( array( array( 'id' => 10, 'qty' => 15 ), array( 'id' => 10, 'qty' => 15 ) ) );
		$this->assertFalse( $q['ok'] );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function bad_carts(): array {
		return array(
			'empty'            => array( array() ),
			'not a list'       => array( 'pizza' ),
			'negative qty'     => array( array( array( 'id' => 10, 'qty' => -1 ) ) ),
			'zero qty'         => array( array( array( 'id' => 10, 'qty' => 0 ) ) ),
			'fractional qty'   => array( array( array( 'id' => 10, 'qty' => 0.5 ) ) ),
			'qty as text'      => array( array( array( 'id' => 10, 'qty' => '2; DROP' ) ) ),
			'huge qty'         => array( array( array( 'id' => 10, 'qty' => PHP_INT_MAX ) ) ),
			'unknown item'     => array( array( array( 'id' => 999, 'qty' => 1 ) ) ),
			'sold out'         => array( array( array( 'id' => 12, 'qty' => 1 ) ) ),
			'missing id'       => array( array( array( 'qty' => 1 ) ) ),
			'too many lines'   => array( array_fill( 0, 31, array( 'id' => 10, 'qty' => 1 ) ) ),
		);
	}

	/**
	 * @param mixed $cart Cart.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'bad_carts' )]
	public function test_rejects_bad_carts( $cart ): void {
		$q = $this->pricing()->quote( $cart );
		$this->assertFalse( $q['ok'] );
		$this->assertSame( 0, $q['total'] );
		$this->assertNotEmpty( $q['errors'] );
	}

	public function test_format(): void {
		$this->assertSame( '$12.50', Pricing::format( 1250 ) );
		$this->assertSame( '$1,234.05', Pricing::format( 123405 ) );
	}
}
