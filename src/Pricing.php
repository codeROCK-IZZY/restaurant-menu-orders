<?php
/**
 * Server-side order pricing.
 *
 * @package RestaurantMenu
 */

declare(strict_types=1);

namespace RestaurantMenu;

/**
 * Prices a cart from the catalog only. Anything the browser sends about prices, totals or names is
 * ignored: the client sends item ids and quantities, nothing else is trusted.
 */
final class Pricing {

	public const MAX_LINES    = 30;
	public const MAX_QUANTITY = 20;

	/**
	 * Catalog lookup: id => ['name' => string, 'price' => int cents, 'available' => bool], or null.
	 *
	 * @var callable(int): (array{name: string, price: int, available: bool}|null)
	 */
	private $catalog;

	/**
	 * Constructor.
	 *
	 * @param callable(int): (array{name: string, price: int, available: bool}|null) $catalog  Lookup.
	 * @param float                                                                  $tax_rate Sales tax, e.g. 0.08875.
	 * @throws \InvalidArgumentException If the tax rate is out of range.
	 */
	public function __construct( callable $catalog, private float $tax_rate = 0.0 ) {
		$this->catalog = $catalog;
		if ( $tax_rate < 0 || $tax_rate > 0.5 ) {
			throw new \InvalidArgumentException( 'Tax rate must be between 0 and 0.5.' );
		}
	}

	/**
	 * Quote a cart.
	 *
	 * @param mixed $lines Untrusted input: a list of ['id' => int, 'qty' => int].
	 * @return array{ok: bool, errors: list<string>, lines: list<array{id: int, name: string, qty: int, unit: int, total: int}>, subtotal: int, tax: int, total: int}
	 */
	public function quote( $lines ): array {
		$errors = array();
		$merged = array();
		if ( ! is_array( $lines ) || array() === $lines ) {
			return self::fail( array( 'The order is empty.' ) );
		}
		if ( count( $lines ) > self::MAX_LINES ) {
			return self::fail( array( 'Too many lines in one order.' ) );
		}
		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				$errors[] = 'Malformed line.';
				continue;
			}
			$id  = $line['id'] ?? null;
			$qty = $line['qty'] ?? null;
			if ( ! is_int( $id ) && ! ( is_string( $id ) && ctype_digit( $id ) ) ) {
				$errors[] = 'Every line needs an item id.';
				continue;
			}
			if ( ! is_int( $qty ) && ! ( is_string( $qty ) && ctype_digit( $qty ) ) ) {
				$errors[] = 'Quantities must be whole numbers.';
				continue;
			}
			$id            = (int) $id;
			$merged[ $id ] = ( $merged[ $id ] ?? 0 ) + (int) $qty;
		}
		$out      = array();
		$subtotal = 0;
		foreach ( $merged as $id => $qty ) {
			if ( $qty < 1 || $qty > self::MAX_QUANTITY ) {
				$errors[] = sprintf( 'Quantity for item %d must be between 1 and %d.', $id, self::MAX_QUANTITY );
				continue;
			}
			$item = ( $this->catalog )( $id );
			if ( null === $item ) {
				$errors[] = sprintf( 'Item %d is not on the menu.', $id );
				continue;
			}
			if ( ! $item['available'] ) {
				$errors[] = sprintf( '%s is sold out.', $item['name'] );
				continue;
			}
			$total     = $item['price'] * $qty;
			$subtotal += $total;
			$out[]     = array(
				'id'    => $id,
				'name'  => $item['name'],
				'qty'   => $qty,
				'unit'  => $item['price'],
				'total' => $total,
			);
		}
		if ( $errors ) {
			return self::fail( $errors );
		}
		// Tax on the order subtotal, rounded half up to the cent.
		$tax = (int) round( $subtotal * $this->tax_rate, 0, PHP_ROUND_HALF_UP );
		return array(
			'ok'       => true,
			'errors'   => array(),
			'lines'    => $out,
			'subtotal' => $subtotal,
			'tax'      => $tax,
			'total'    => $subtotal + $tax,
		);
	}

	/**
	 * A failed quote.
	 *
	 * @param string[] $errors Errors.
	 * @return array{ok: bool, errors: list<string>, lines: list<array{id: int, name: string, qty: int, unit: int, total: int}>, subtotal: int, tax: int, total: int}
	 */
	private static function fail( array $errors ): array {
		return array(
			'ok'       => false,
			'errors'   => array_values( array_unique( $errors ) ),
			'lines'    => array(),
			'subtotal' => 0,
			'tax'      => 0,
			'total'    => 0,
		);
	}

	/**
	 * Format cents for display, e.g. 1250 => "$12.50".
	 *
	 * @param int    $cents  Amount in cents.
	 * @param string $symbol Currency symbol.
	 */
	public static function format( int $cents, string $symbol = '$' ): string {
		return ( $cents < 0 ? '-' : '' ) . $symbol . number_format( abs( $cents ) / 100, 2 );
	}
}
