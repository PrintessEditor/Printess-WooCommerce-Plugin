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
 * Lists the newest cart items first, when the shop wants that.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use WC_Cart;

/**
 * Keeps the cart in "newest first" order, or in the order items were added (the setting).
 *
 * Every cart rendering — the classic cart and mini-cart, the Cart, Checkout and Mini-Cart blocks
 * through the Store API, the checkout review and the order the checkout creates — lists the
 * lines in the order WooCommerce keeps them in. So the cart's own order is changed, not any one
 * of those views, and no template or block is touched.
 *
 * Each line carries the time it was added ({@see self::ADDED_AT}), and the lines are sorted by it
 * whenever the cart is loaded and after every add. Sorting from a stored time rather than moving
 * a new line to the top keeps the order right after the setting is switched either way, and for
 * carts that were filled before it was.
 *
 * Three details decide how it behaves:
 *
 * - **The time is added after the line's key is computed** (`woocommerce_add_cart_item`), so it
 *   is not part of the key. Version 1 put its date into the cart item data, which made every add
 *   of an identical product a separate line instead of raising the quantity.
 * - **Lines added in the same request share one time**, and equal times keep their order. A
 *   product bundle that adds its parts right after the parent stays together, parent first.
 * - **A line that is only changed keeps its time**: raising the quantity of a line already in
 *   the cart, and editing a design (step 05 clones the line with everything it carries), leave
 *   it where it is.
 *
 * Lines from before this existed have no time and count as the oldest, in their own order. A
 * cart from version 1 carries its `printess_date_added`, which is read as a fallback.
 */
final class Cart_Sorter {

	/**
	 * Cart line field holding when the line was added, as a Unix time with microseconds.
	 */
	public const ADDED_AT = 'printess-added-at';

	/**
	 * Version 1's field for the same, `Y-m-d H:i:s` in UTC.
	 */
	private const V1_ADDED_AT = 'printess_date_added';

	/**
	 * Plugin settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * The one time every line added on this request gets.
	 *
	 * @var float|null
	 */
	private ?float $request_time = null;

	/**
	 * Builds the sorter.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_add_cart_item', array( $this, 'stamp' ), 1 );
		add_filter( 'woocommerce_cart_contents_changed', array( $this, 'sort_contents' ), 99 );
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'sort_cart' ), 5 );
	}

	/**
	 * Gives a new cart line the time it was added, unless it carries one already.
	 *
	 * A line cloned from another (an edited design) carries the original's time and keeps it.
	 *
	 * @param mixed $item Cart line being added, key already computed.
	 * @return mixed
	 */
	public function stamp( $item ) {
		if ( is_array( $item ) && ! isset( $item[ self::ADDED_AT ] ) ) {
			$item[ self::ADDED_AT ] = $this->now();
		}

		return $item;
	}

	/**
	 * Sorts the cart's lines after an add.
	 *
	 * @param mixed $contents Cart contents.
	 * @return mixed
	 */
	public function sort_contents( $contents ) {
		return is_array( $contents ) ? $this->sorted( $contents ) : $contents;
	}

	/**
	 * Sorts the cart's lines once they are loaded from the session.
	 *
	 * WooCommerce saves the new order with the next totals calculation, which every cart page
	 * and Store API response runs; until then each load sorts again, to the same result.
	 *
	 * @param mixed $cart Cart.
	 * @return void
	 */
	public function sort_cart( $cart ): void {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		$contents = $cart->get_cart_contents();
		$sorted   = $this->sorted( $contents );

		if ( array_keys( $sorted ) !== array_keys( $contents ) ) {
			$cart->set_cart_contents( $sorted );
		}
	}

	/**
	 * Returns the lines in the order the setting asks for.
	 *
	 * Newest first when it is on; otherwise oldest first, which is the order they were added in
	 * and puts a cart back the way WooCommerce lists it after the setting is switched off. Equal
	 * times keep their order.
	 *
	 * @param array<string, mixed> $contents Cart contents, keyed by line.
	 * @return array<string, mixed>
	 */
	public function sorted( array $contents ): array {
		if ( count( $contents ) < 2 ) {
			return $contents;
		}

		$newest_first = (bool) $this->settings->get( Defaults::NEWEST_CART_ITEMS_FIRST );
		$rows         = array();
		$position     = 0;

		foreach ( $contents as $key => $item ) {
			$rows[] = array(
				'key'      => $key,
				'time'     => is_array( $item ) ? self::added_at( $item ) : 0.0,
				'position' => $position++,
			);
		}

		usort(
			$rows,
			static function ( array $a, array $b ) use ( $newest_first ): int {
				$by_time = $newest_first ? $b['time'] <=> $a['time'] : $a['time'] <=> $b['time'];

				return 0 !== $by_time ? $by_time : $a['position'] <=> $b['position'];
			}
		);

		$sorted = array();

		foreach ( $rows as $row ) {
			$sorted[ $row['key'] ] = $contents[ $row['key'] ];
		}

		return $sorted;
	}

	/**
	 * When a line was added, or 0 when it does not say.
	 *
	 * @param array<string, mixed> $item Cart line.
	 * @return float
	 */
	public static function added_at( array $item ): float {
		if ( isset( $item[ self::ADDED_AT ] ) && is_numeric( $item[ self::ADDED_AT ] ) ) {
			return (float) $item[ self::ADDED_AT ];
		}

		if ( isset( $item[ self::V1_ADDED_AT ] ) && is_string( $item[ self::V1_ADDED_AT ] ) ) {
			$time = strtotime( $item[ self::V1_ADDED_AT ] . ' UTC' );

			return false === $time ? 0.0 : (float) $time;
		}

		return 0.0;
	}

	/**
	 * The time for lines added on this request.
	 *
	 * @return float
	 */
	private function now(): float {
		if ( null === $this->request_time ) {
			$this->request_time = microtime( true );
		}

		return $this->request_time;
	}
}
