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
 * Charges a design's surcharge in the cart, and previews it for the editor.
 */

namespace Printess\EditorV2\Pricing;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Cart\Circulation;
use Printess\EditorV2\Cart\Design_Session;
use Printess\EditorV2\Compat\Multilingual;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WC_Cart;
use WC_Product;

/**
 * Applies {@see Price_Calculator} to cart lines, and answers the editor's price preview.
 *
 * - **The cart computes, the browser never says.** On every totals calculation each
 *   personalized line is priced from its product's configuration, its page count and its
 *   price relevant form fields. A price the browser sends is never read (pitfall P14).
 * - **On top of the product's own price, before discounts.** The surcharge is added to the line
 *   product's price in `woocommerce_before_calculate_totals`, so coupons, taxes and the shop's
 *   rounding all apply to it as to any price. Priority 20, after the common pricing extensions
 *   at 10 have set the price this one builds on.
 * - **Idempotent within a request.** Totals are calculated several times per request, on the
 *   same product objects. What this class last set is remembered per object: if the price is
 *   still that, the surcharge is taken off before it is added again; if something else has set
 *   a new price since (a quantity tier, say), that price is the new base.
 * - **Circulation multiplies the whole item (W139).** A line with prints (`printess-circulation`)
 *   costs the product's price with its surcharges, times the prints: every print is an item.
 * - **Display amounts follow the shop's tax display.** The breakdown keeps the configured
 *   amounts and, beside them, what the shopper sees (`displayPageSurcharge`, `displayPrice`),
 *   which is also what the order keeps.
 */
final class Cart_Pricing {

	/**
	 * Price configurations.
	 *
	 * @var Price_Config
	 */
	private Price_Config $configs;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * What this class last set on each line product, by object id: the price, and the product's
	 * own price it was worked out from.
	 *
	 * @var array<int, array{price: float, base: float}>
	 */
	private array $applied = array();

	/**
	 * Builds the pricing.
	 *
	 * @param Price_Config $configs Price configurations.
	 * @param Logger       $logger  Debug logger.
	 */
	public function __construct( Price_Config $configs, Logger $logger ) {
		$this->configs = $configs;
		$this->logger  = $logger;
	}

	/**
	 * Registers the cart hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply' ), 20 );
	}

	/**
	 * Prices every personalized line.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return void
	 */
	public function apply( $cart ): void {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		foreach ( $cart->get_cart() as $key => $item ) {
			try {
				$this->price_line( $cart, (string) $key, $item );
			} catch ( Throwable $error ) {
				// The line keeps the product's own price; the cart must keep working.
				$this->logger->error(
					'A design surcharge could not be calculated.',
					array(
						'line'  => $key,
						'error' => $error->getMessage(),
					)
				);
			}
		}
	}

	/**
	 * The breakdown for one unit of a design of this product, or null when nothing is charged.
	 *
	 * `"0"` pages and `{}` fields are nothing to price, and neither is a product without a
	 * price configuration.
	 *
	 * @param WC_Product           $product    Product or variation the line is for.
	 * @param int                  $page_count Page count.
	 * @param array<string,string> $fields     Price relevant form fields.
	 * @return array<string, mixed>|null
	 */
	public function breakdown_for( WC_Product $product, int $page_count, array $fields ): ?array {
		if ( $page_count <= 0 && array() === $fields ) {
			return null;
		}

		$config = $this->configs->for_product( $product->get_id() );

		if ( ! Price_Config::is_active( $config ) ) {
			return null;
		}

		$breakdown = Price_Calculator::calculate( $config, $page_count, $fields, Multilingual::current_language(), Multilingual::default_language() );

		$breakdown['displayPageSurcharge'] = $this->to_display( $product, (float) $breakdown['pageSurcharge'] );

		foreach ( $breakdown['ruleSurcharges'] as $index => $rule ) {
			$breakdown['ruleSurcharges'][ $index ]['displayPrice'] = $this->to_display( $product, (float) $rule['price'] );
		}

		return $breakdown;
	}

	/**
	 * What the editor shows: the product's own display price with the surcharge, for one unit.
	 *
	 * The same calculator as the cart, the same tax display. `regular` differs from `display`
	 * only when the product is on sale, so the editor can cross out the old price.
	 *
	 * @param WC_Product $product    Product or variation.
	 * @param mixed      $page_count Page count as sent.
	 * @param mixed      $fields     Form fields as sent.
	 * @return array{productId: int, display: float, regular: float, surcharge: float, breakdown: array<string, mixed>|null}
	 */
	public function preview( WC_Product $product, $page_count, $fields ): array {
		$breakdown = $this->breakdown_for( $product, Design_Session::page_count( $page_count ), Design_Session::form_fields( $fields ) );
		$surcharge = null === $breakdown ? 0.0 : (float) $breakdown['total'];
		$price     = (float) $product->get_price();
		$display   = (float) wc_get_price_to_display( $product, array( 'price' => $price + $surcharge ) );
		$regular   = $display;

		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
			$regular = (float) wc_get_price_to_display( $product, array( 'price' => (float) $product->get_regular_price() + $surcharge ) );
		}

		return array(
			'productId' => $product->get_id(),
			'display'   => $display,
			'regular'   => $regular,
			'surcharge' => $this->to_display( $product, $surcharge ),
			'breakdown' => $breakdown,
		);
	}

	/**
	 * Prices one line.
	 *
	 * @param WC_Cart              $cart Cart.
	 * @param string               $key  Line key.
	 * @param array<string, mixed> $item Line.
	 * @return void
	 */
	private function price_line( WC_Cart $cart, string $key, array $item ): void {
		$product = $item['data'] ?? null;

		if ( ! $product instanceof WC_Product || ! Cart_Item_Data::is_personalized( $item ) ) {
			return;
		}

		$id      = spl_object_id( $product );
		$current = (float) $product->get_price();
		$last    = $this->applied[ $id ] ?? null;
		$base    = null !== $last && abs( $current - $last['price'] ) < 1e-9 ? $last['base'] : $current;

		$fields = Design_Session::form_fields( $item[ Meta_Keys::CART_FORM_FIELDS ] ?? array() );

		// A version 1 line from before the switch has its item counts instead (W127).
		if ( array() === $fields && isset( $item[ Meta_Keys::CART_V1_ITEM_USAGE ] ) ) {
			$fields = Design_Session::form_fields( $item[ Meta_Keys::CART_V1_ITEM_USAGE ] );
		}

		$breakdown = $this->breakdown_for( $product, (int) ( $item[ Meta_Keys::CART_PAGE_COUNT ] ?? 0 ), $fields );

		$surcharge = null === $breakdown ? 0.0 : (float) $breakdown['total'];

		if ( null === $breakdown ) {
			unset( $cart->cart_contents[ $key ][ Meta_Keys::CART_PRICE_BREAKDOWN ] );
		} else {
			$cart->cart_contents[ $key ][ Meta_Keys::CART_PRICE_BREAKDOWN ] = $breakdown;
		}

		$prints = Circulation::of_line( $item );

		// Untouched when nothing is charged now and nothing was before.
		if ( null === $last && 0.0 === $surcharge && 0 === $prints ) {
			return;
		}

		$product->set_price( ( $base + $surcharge ) * ( $prints > 0 ? $prints : 1 ) );
		$this->applied[ $id ] = array(
			'price' => (float) $product->get_price(),
			'base'  => $base,
		);
	}

	/**
	 * An amount as the shopper sees it, with or without tax as the shop displays prices.
	 *
	 * @param WC_Product $product Product the amount is charged on.
	 * @param float      $amount  Amount as configured.
	 * @return float
	 */
	private function to_display( WC_Product $product, float $amount ): float {
		if ( 0.0 === $amount ) {
			return 0.0;
		}

		$display = (float) wc_get_price_to_display( $product, array( 'price' => abs( $amount ) ) );

		return $amount < 0 ? -$display : $display;
	}
}
