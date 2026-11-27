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
 * The single server-side add-to-cart every storefront transport ends in.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Support\Logger;
use WC_Product;

/**
 * Adds a staged design to the cart, for the transports that do not post the theme's form.
 *
 * The storefront has three ways to get a personalized line into the cart, and the plugin
 * picks between them at runtime:
 *
 * 1. **The theme's own add-to-cart form**, with the design reference as a hidden input. This
 *    is preferred, because a real form post is what *other* add-to-cart extensions need in
 *    order to see their own fields. It does not come through this class at all — WooCommerce
 *    handles the add and {@see Cart_Item_Data} attaches the design.
 * 2. **The Store API**, for block contexts where no usable form exists.
 * 3. **This plugin's own endpoint**, for classic contexts where no usable form exists:
 *    page builders, quick views, fully custom templates.
 *
 * Transports 2 and 3 both land here, so there is one server-side add and three ways of
 * asking for it. That matters for the next ten years more than which one is in use today:
 * the block editor's internals are not a contract, and plenty of classic themes never render
 * a standard `form.cart` either.
 */
final class Cart_Bridge {

	/**
	 * Staged designs.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Cart line writer.
	 *
	 * @var Cart_Item_Data
	 */
	private Cart_Item_Data $items;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the bridge.
	 *
	 * @param Design_Session $designs Staged designs.
	 * @param Cart_Item_Data $items   Cart line writer.
	 * @param Logger         $logger  Debug logger.
	 */
	public function __construct( Design_Session $designs, Cart_Item_Data $items, Logger $logger ) {
		$this->designs = $designs;
		$this->items   = $items;
		$this->logger  = $logger;
	}

	/**
	 * Adds the design behind a reference to the cart.
	 *
	 * @param string                $ref        Design reference.
	 * @param int                   $quantity   Quantity, from the shop's own quantity field.
	 * @param array<string, string> $attributes Variation attributes, for variable products.
	 * @return string The new cart item key.
	 * @throws Cart_Exception When the design, the product or the cart is not usable.
	 */
	public function add( string $ref, int $quantity, array $attributes = array() ): string {
		$design = $this->designs->get( $ref );

		if ( null === $design ) {
			throw new Cart_Exception(
				esc_html__( 'This design is no longer available. Please personalize the product again.', 'printess-editor' )
			);
		}

		$cart = $this->cart();

		$product_id   = (int) $design['product_id'];
		$variation_id = (int) $design['variation_id'];
		$quantity     = max( 1, $quantity );

		$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );

		if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			throw new Cart_Exception(
				esc_html__( 'This product cannot be added to the cart right now.', 'printess-editor' )
			);
		}

		$this->items->set_pending_ref( $ref );

		try {
			$key = $cart->add_to_cart( $product_id, $quantity, $variation_id, $attributes );
		} finally {
			// Whatever happens, the next add must not inherit this one's design.
			$this->items->set_pending_ref( '' );
		}

		if ( ! is_string( $key ) || '' === $key ) {
			throw new Cart_Exception( esc_html( self::refusal_reason() ) );
		}

		$this->logger->debug(
			'Added a personalized line through the cart bridge.',
			array(
				'product' => $product_id,
				'key'     => $key,
			)
		);

		return $key;
	}

	/**
	 * Returns the live cart.
	 *
	 * @return \WC_Cart
	 * @throws Cart_Exception When there is no cart on this request.
	 */
	private function cart(): \WC_Cart {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart instanceof \WC_Cart ) {
			throw new Cart_Exception(
				esc_html__( 'The cart is not available on this request.', 'printess-editor' )
			);
		}

		return $cart;
	}

	/**
	 * Returns the reason WooCommerce refused the add.
	 *
	 * `add_to_cart()` reports failures as notices rather than as a return value or an
	 * exception, so the real reason — out of stock, a required variation attribute missing,
	 * a limit from another extension — is only there. Taking it is much more useful to the
	 * shopper than a generic failure, and it also clears a notice that would otherwise
	 * surface later on an unrelated page. Shared with {@see Cart_Line_Editor}, whose
	 * replacement add is refused the same way.
	 *
	 * @return string
	 */
	public static function refusal_reason(): string {
		$fallback = __( 'This product could not be added to the cart.', 'printess-editor' );

		if ( ! function_exists( 'wc_get_notices' ) ) {
			return $fallback;
		}

		$notices = wc_get_notices( 'error' );

		if ( empty( $notices ) ) {
			return $fallback;
		}

		wc_clear_notices();

		$first = reset( $notices );
		$text  = is_array( $first ) ? (string) ( $first['notice'] ?? '' ) : (string) $first;
		$text  = trim( wp_strip_all_tags( $text ) );

		return '' !== $text ? $text : $fallback;
	}
}
