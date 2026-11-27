<?php
/**
 * The MIT License (MIT)
 *
 * Copyright (c) 2026 Printess GmbH & Co. KG
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
 * THE SOFTWARE.
 *
 * Modification is permitted under the terms above. Printess GmbH & Co. KG
 * supports only the official releases of this plugin and does not provide
 * support for modified copies.
 *
 * @package PrintessEditorV2
 */

/**
 * "Record count is quantity": a design's data-table record count is its cart line's quantity.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use WC_Cart;

/**
 * Makes a line's quantity its design's record count, and keeps it there.
 *
 * Version 1's product setting "Record count is quantity" (`printess_use_record_count_as_quantity`).
 * The editor reports how many records the design's data table holds (`pureRecordsCount`); the
 * storefront sends it with the design, and Design_Session keeps it only for a product set to use
 * it. The line then carries `printess-record-count`.
 *
 * Version 1 set the product page's quantity field from the count and left the rest to the theme
 * ("hide the quantity selector in the cart"), so a shopper could still change it. Here the server
 * owns the quantity:
 * - after any add (form post, Store API, the edit page, a reorder, a saved design) it is the count;
 * - the classic cart shows the count instead of a quantity field, through WooCommerce's own
 *   `woocommerce_cart_item_quantity`;
 * - the Cart and Mini-Cart blocks get the line as not editable, with the count as minimum and
 *   maximum, so they show no selector and the Store API refuses another quantity;
 * - any other change (a theme's own cart, an old form) is put back to the count.
 * Theme-independent except for a theme that renders its classic cart without WooCommerce's filter;
 * even there the quantity cannot change.
 */
final class Record_Quantity {

	/**
	 * Hooks it in.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before WooCommerce's own totals (priority 20), so they are computed with the count.
		add_action( 'woocommerce_add_to_cart', array( $this, 'after_add' ), 10, 1 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'after_update' ), 10, 4 );
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'classic_quantity' ), 20, 3 );

		foreach ( array( 'editable', 'minimum', 'maximum' ) as $limit ) {
			add_filter( 'woocommerce_store_api_product_quantity_' . $limit, array( $this, 'block_' . $limit ), 20, 3 );
		}
	}

	/**
	 * A line's record count, or 0 when the line does not use one.
	 *
	 * @param mixed $item Cart line.
	 * @return int
	 */
	public static function count( $item ): int {
		return is_array( $item ) ? max( 0, (int) ( $item[ Meta_Keys::CART_RECORD_COUNT ] ?? 0 ) ) : 0;
	}

	/**
	 * After an add: the line's quantity is its record count.
	 *
	 * @param string $key Cart item key.
	 * @return void
	 */
	public function after_add( $key ): void {
		$this->pin( WC()->cart ?? null, (string) $key );
	}

	/**
	 * After a quantity change: back to the record count.
	 *
	 * @param string  $key      Cart item key.
	 * @param int     $quantity New quantity.
	 * @param int     $previous Old quantity.
	 * @param WC_Cart $cart     Cart.
	 * @return void
	 */
	public function after_update( $key, $quantity, $previous, $cart ): void {
		$this->pin( $cart, (string) $key );
	}

	/**
	 * Sets a line's quantity to its record count, without firing quantity hooks again.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @param string       $key  Cart item key.
	 * @return void
	 */
	private function pin( $cart, string $key ): void {
		if ( ! $cart instanceof WC_Cart || ! isset( $cart->cart_contents[ $key ] ) ) {
			return;
		}

		$count = self::count( $cart->cart_contents[ $key ] );

		if ( $count > 0 && (int) $cart->cart_contents[ $key ]['quantity'] !== $count ) {
			$cart->cart_contents[ $key ]['quantity'] = $count;
		}
	}

	/**
	 * Classic cart: the count, as text, where the quantity field would be.
	 *
	 * The hidden field keeps "Update cart" posting the same quantity.
	 *
	 * @param string $html Quantity field.
	 * @param string $key  Cart item key.
	 * @param mixed  $item Cart line.
	 * @return string
	 */
	public function classic_quantity( $html, $key, $item = null ) {
		$count = self::count( $item );

		if ( 0 === $count ) {
			return $html;
		}

		return sprintf(
			'<span class="printess-record-quantity">%1$d</span><input type="hidden" name="cart[%2$s][qty]" value="%1$d" />',
			$count,
			esc_attr( (string) $key )
		);
	}

	/**
	 * Cart and Mini-Cart blocks: a record-count line's quantity is not editable.
	 *
	 * @param mixed $value   WooCommerce's value.
	 * @param mixed $product Product.
	 * @param mixed $item    Cart line, null on a product page.
	 * @return mixed
	 */
	public function block_editable( $value, $product = null, $item = null ) {
		return self::count( $item ) > 0 ? false : $value;
	}

	/**
	 * Cart and Mini-Cart blocks: the minimum is the count.
	 *
	 * @param mixed $value   WooCommerce's value.
	 * @param mixed $product Product.
	 * @param mixed $item    Cart line.
	 * @return mixed
	 */
	public function block_minimum( $value, $product = null, $item = null ) {
		$count = self::count( $item );

		return $count > 0 ? $count : $value;
	}

	/**
	 * Cart and Mini-Cart blocks: the maximum is the count.
	 *
	 * @param mixed $value   WooCommerce's value.
	 * @param mixed $product Product.
	 * @param mixed $item    Cart line.
	 * @return mixed
	 */
	public function block_maximum( $value, $product = null, $item = null ) {
		$count = self::count( $item );

		return $count > 0 ? $count : $value;
	}
}
