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
 * Carries the design from the cart line to the order line.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use WC_Order_Item;
use WC_Order_Item_Product;

/**
 * Copies the line-item data contract onto the order at checkout, and reads it back.
 *
 * Nothing else in the plugin reads a design from the cart once an order exists. Production,
 * the order screen, emails, reordering and the merchant's own editing all read the **order
 * line**, which is why this copy has to be exact and unconditional: a cart is a session, and
 * the session is gone long before the order is produced.
 *
 * The keys are version 1's, hyphens and all. They are a wire format rather than an
 * implementation detail — an order placed under version 1 has to stay produceable after the
 * merchant switches, and Printess is already holding callback URLs for jobs in flight.
 */
final class Order_Line_Data {

	/**
	 * Registers the checkout hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'copy_to_order_line' ), 10, 3 );
	}

	/**
	 * Writes the cart line's design onto the order line being created.
	 *
	 * @param WC_Order_Item_Product $item      Order line.
	 * @param string                $cart_key  Cart item key, unused.
	 * @param array<string, mixed>  $cart_item Cart item.
	 * @return void
	 */
	public function copy_to_order_line( $item, $cart_key, $cart_item ): void {
		if ( ! $item instanceof WC_Order_Item_Product || ! is_array( $cart_item ) ) {
			return;
		}

		$save_token = (string) ( $cart_item[ Meta_Keys::CART_SAVE_TOKEN ] ?? '' );

		if ( '' === $save_token ) {
			return;
		}

		foreach ( self::map() as $cart_key_name => $order_key ) {
			if ( ! isset( $cart_item[ $cart_key_name ] ) ) {
				continue;
			}

			$value = $cart_item[ $cart_key_name ];

			/*
			 * Skip values that carry nothing. An empty thumbnail on the line would make the
			 * cart and email templates choose the design image over the product photo and
			 * then render a broken one.
			 */
			if ( '' === $value || array() === $value ) {
				continue;
			}

			$item->add_meta_data( $order_key, $value, true );
		}
	}

	/**
	 * Tells whether an order line carries a design.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return bool
	 */
	public static function is_personalized( WC_Order_Item $item ): bool {
		return '' !== self::save_token( $item );
	}

	/**
	 * Returns an order line's save token.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return string Empty when the line is not personalized.
	 */
	public static function save_token( WC_Order_Item $item ): string {
		return trim( (string) $item->get_meta( Meta_Keys::ORDER_SAVE_TOKEN, true ) );
	}

	/**
	 * Returns an order line's design thumbnail.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return string Empty when the line has none.
	 */
	public static function thumbnail_url( WC_Order_Item $item ): string {
		return trim( (string) $item->get_meta( Meta_Keys::ORDER_THUMBNAIL_URL, true ) );
	}

	/**
	 * Returns an order line's price-relevant form fields.
	 *
	 * Accepts both an object and the JSON string version 1 sometimes wrote, because an order
	 * placed before the switch has to keep working.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array<string, string>
	 */
	public static function form_fields( WC_Order_Item $item ): array {
		$raw = $item->get_meta( Meta_Keys::ORDER_FORM_FIELDS, true );

		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}

		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Cart key to order key, for every field the contract carries.
	 *
	 * @return array<string, string>
	 */
	private static function map(): array {
		return array(
			Meta_Keys::CART_SAVE_TOKEN      => Meta_Keys::ORDER_SAVE_TOKEN,
			Meta_Keys::CART_THUMBNAIL_URL   => Meta_Keys::ORDER_THUMBNAIL_URL,
			Meta_Keys::CART_PAGE_COUNT      => Meta_Keys::ORDER_PAGE_COUNT,
			Meta_Keys::CART_FORM_FIELDS     => Meta_Keys::ORDER_FORM_FIELDS,
			Meta_Keys::CART_PRICE_BREAKDOWN => Meta_Keys::ORDER_PRICE_BREAKDOWN,
			Meta_Keys::CART_SLIM_UI_ITEM    => Meta_Keys::ORDER_SLIM_UI_ITEM,
			Meta_Keys::CART_RECORD_COUNT    => Meta_Keys::ORDER_RECORD_COUNT,
			Meta_Keys::CART_CIRCULATION     => Meta_Keys::ORDER_CIRCULATION,
		);
	}
}
